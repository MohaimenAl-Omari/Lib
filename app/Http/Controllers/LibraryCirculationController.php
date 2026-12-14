<?php

namespace App\Http\Controllers;

use App\Services\Circulation;
use App\Services\LibraryFines;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class LibraryCirculationController extends Controller
{
    public function __construct(private Circulation $circulation, private LibraryFines $fines) {}

    public function loans(Request $request): Response
    {
        $loans = $this->circulation->loanHistory($request->user()->id)->orderByDesc('loans.id')->paginate(20)->withQueryString();
        foreach ($loans as $loan) {
            $loan->balance_fils = $this->fines->balance($loan);
        }

        return $this->api($request)
            ? response()->json($loans)
            : response()->view('library.loans', compact('loans'));
    }

    public function holds(Request $request): Response
    {
        $holds = $this->circulation->holdHistory($request->user()->id)->orderByDesc('holds.id')->paginate(20);

        return $this->api($request)
            ? response()->json($holds)
            : response()->view('library.holds', compact('holds'));
    }

    public function borrow(Request $request): Response
    {
        $data = $request->validate(['barcode' => 'required|alpha_dash:ascii|max:64', 'member_id' => 'nullable|integer|exists:users,id']);
        $actor = $request->user();
        if (isset($data['member_id']) && (int) $data['member_id'] !== $actor->id) {
            $this->authorizeRole($request, 'librarian', 'admin');
        }
        $loan = $this->circulation->borrow($actor->id, (int) ($data['member_id'] ?? $actor->id), $data['barcode']);

        $message = __('Copy checked out. Due :date.', ['date' => CarbonImmutable::parse($loan->due_at)->timezone(config('library.timezone'))->isoFormat('LL HH:mm')]);
        if (! $this->api($request) && in_array($actor->role, ['student', 'staff'], true)) {
            return redirect()->route('loans')->with('status', $message);
        }

        return $this->written($request, $loan, $message, 201);
    }

    public function returnCopy(Request $request, int $id): Response
    {
        $this->authorizeRole($request, 'librarian', 'admin');

        return $this->written($request, $this->circulation->returnCopy($request->user()->id, $id), __('Copy returned.'));
    }

    public function returnBarcode(Request $request): Response
    {
        $this->authorizeRole($request, 'librarian', 'admin');
        $data = $request->validate(['barcode' => 'required|alpha_dash:ascii|max:64']);
        $loan = $this->circulation->openLoans()->join('copies', 'copies.id', '=', 'loans.copy_id')
            ->where('copies.barcode', $data['barcode'])->select('loans.id')->firstOrFail();

        return $this->returnCopy($request, $loan->id);
    }

    public function renew(Request $request, int $id): Response
    {
        return $this->written($request, $this->circulation->renew($request->user()->id, $id), __('Loan renewed.'));
    }

    public function placeHold(Request $request): Response
    {
        $data = $request->validate(['title_id' => 'required|integer|exists:titles,id']);
        $hold = $this->circulation->placeHold($request->user()->id, $data['title_id']);

        return $this->api($request) ? response()->json($hold, 201) : redirect()->route('holds')->with('status', __('Hold placed.'));
    }

    public function cancelHold(Request $request, int $id): Response
    {
        $this->circulation->cancelHold($request->user()->id, $id);

        return $this->written($request, ['status' => 'cancelled'], __('Hold cancelled.'));
    }

    public function collect(Request $request, int $id): Response
    {
        $actor = $request->user();
        $query = DB::table('holds')->where('holds.id', $id);
        if (! in_array($actor->role, ['librarian', 'admin'], true)) {
            $query->where('holds.user_id', $actor->id);
        }
        $hold = $query->leftJoin('copies', 'copies.id', '=', 'holds.copy_id')->select('holds.*', 'copies.barcode')->firstOrFail();
        abort_unless($hold->status === 'ready' && $hold->barcode, 409, __('This hold is not ready.'));
        $loan = $this->circulation->borrow($actor->id, $hold->user_id, $hold->barcode, $hold->id);

        return $this->written($request, $loan, __('Hold collected.'), 201);
    }
}
