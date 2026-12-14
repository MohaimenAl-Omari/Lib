<?php

namespace App\Http\Controllers;

use App\Services\Circulation;
use App\Services\LibraryAudit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class LibraryInventoryController extends Controller
{
    public function __construct(private Circulation $circulation, private LibraryAudit $audit) {}

    public function editTitle(int $id): Response
    {
        $title = DB::table('titles')->where('id', $id)->firstOrFail();
        $copies = DB::table('copies')->where('title_id', $id)->orderBy('barcode')->get();

        return response()->view('library.edit', compact('title', 'copies'));
    }

    public function saveTitle(Request $request, ?int $id = null): Response
    {
        $id ??= $request->validate(['id' => 'nullable|integer|exists:titles,id'])['id'] ?? null;
        $data = $request->validate($this->titleRules($id));
        $id = DB::transaction(function () use ($request, $id, $data): int {
            if ($id) {
                $old = $this->circulation->lockTitle($id);
                abort_if($old->type !== $data['type'] && DB::table('copies')->where('title_id', $id)->exists(), 409, __('Type cannot change after copies are added.'));
                DB::table('titles')->where('id', $id)->update($data);
            } else {
                $id = DB::table('titles')->insertGetId($data);
            }
            $this->audit->record($request->user()->id, 'title.saved', 'title', $id);

            return $id;
        }, 5);

        return $this->written($request, ['id' => $id], __('Title saved.'));
    }

    public function saveCopy(Request $request, int $id): Response
    {
        $data = $request->validate([
            'copy_id' => 'nullable|integer', 'barcode' => ['required', 'alpha_dash:ascii', 'max:64', Rule::unique('copies')->ignore($request->integer('copy_id'))],
            'withdraw' => 'nullable|boolean',
        ]);
        $copyId = DB::transaction(function () use ($request, $id, $data): int {
            $title = $this->circulation->lockTitle($id);
            $copyId = $data['copy_id'] ?? null;
            $fields = ['barcode' => $data['barcode'], 'withdrawn_at' => $request->boolean('withdraw') ? now() : null];
            if ($copyId) {
                DB::table('copies')->where('title_id', $id)->where('id', $copyId)->firstOrFail();
                if ($request->boolean('withdraw')) {
                    abort_if($this->circulation->openLoans()->where('copy_id', $copyId)->exists()
                        || DB::table('holds')->where('copy_id', $copyId)->where('status', 'ready')->exists()
                        || DB::table('equipment_reservations')->where('copy_id', $copyId)->where('ends_on', '>=', now(config('library.timezone'))->toDateString())->exists(), 409, __('This copy has an active loan or reservation.'));
                }
                DB::table('copies')->where('id', $copyId)->update($fields);
            } else {
                $copyId = DB::table('copies')->insertGetId(['title_id' => $id] + $fields);
            }
            $this->audit->record($request->user()->id, 'copy.saved', 'copy', $copyId, ['withdrawn' => $request->boolean('withdraw')]);
            $this->circulation->refreshHolds($title);

            return $copyId;
        }, 5);

        return $this->written($request, ['id' => $copyId], __('Copy saved.'));
    }

    public function import(Request $request): Response
    {
        $request->validate(['catalog' => 'required|file|max:2048']);
        $file = $request->file('catalog')->openFile();
        $file->setCsvControl(',', '"', '');
        $header = $file->fgetcsv();
        if (is_array($header)) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
        }
        if ($header !== ['title', 'author', 'subject', 'isbn', 'type', 'barcode']) {
            throw ValidationException::withMessages(['catalog' => __('Expected header: title,author,subject,isbn,type,barcode.')]);
        }
        $imported = 0;
        $errors = [];
        for ($line = 2; ! $file->eof(); $line++) {
            $row = $file->fgetcsv();
            if ($row === false || $row === [null]) {
                continue;
            }
            if (count($row) !== count($header)) {
                $errors[] = __('Row :line: :message', ['line' => $line, 'message' => __('Expected six fields.')]);

                continue;
            }
            $data = array_combine($header, array_map('trim', $row));
            $data['isbn'] = $data['isbn'] ?: null;
            $rules = $this->titleRules();
            $rules['isbn'] = 'nullable|alpha_dash:ascii|max:20';
            $validator = Validator::make($data, $rules + ['barcode' => 'required|alpha_dash:ascii|max:64|unique:copies']);
            if ($validator->fails()) {
                $errors[] = __('Row :line: :message', ['line' => $line, 'message' => $validator->errors()->first()]);

                continue;
            }

            try {
                DB::transaction(function () use ($data, $request): void {
                    $fields = array_diff_key($data, ['barcode' => true]);
                    $match = DB::table('titles')->where($data['isbn'] ? ['isbn' => $data['isbn']] : $fields)->lockForUpdate()->first();
                    if ($match && $match->type !== $data['type']) {
                        throw ValidationException::withMessages(['catalog' => __('Item type differs from the existing ISBN.')]);
                    }
                    $id = $match?->id ?? DB::table('titles')->insertGetId($fields);
                    $copy = DB::table('copies')->insertGetId(['title_id' => $id, 'barcode' => $data['barcode']]);
                    $this->audit->record($request->user()->id, 'copy.imported', 'copy', $copy);
                    $this->circulation->refreshHolds($this->circulation->lockTitle($id));
                }, 5);
                $imported++;
            } catch (UniqueConstraintViolationException|ValidationException $exception) {
                $errors[] = __('Row :line: :message', ['line' => $line, 'message' => $exception instanceof ValidationException ? $exception->getMessage() : __('Duplicate ISBN or barcode.')]);
            }
        }
        $result = compact('imported', 'errors');

        return $this->api($request) ? response()->json($result) : back()->with('import', $result);
    }

    private function titleRules(?int $id = null): array
    {
        return [
            'title' => 'required|string|max:255', 'author' => 'required|string|max:255',
            'subject' => 'required|string|max:255', 'isbn' => ['nullable', 'alpha_dash:ascii', 'max:20', Rule::unique('titles')->ignore($id)],
            'type' => 'required|in:book,equipment',
        ];
    }
}
