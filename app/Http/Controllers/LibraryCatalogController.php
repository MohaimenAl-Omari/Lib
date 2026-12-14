<?php

namespace App\Http\Controllers;

use App\Services\Circulation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class LibraryCatalogController extends Controller
{
    public function __construct(private Circulation $circulation) {}

    public function catalog(Request $request): Response
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:120', 'author' => 'nullable|string|max:120',
            'subject' => 'nullable|string|max:120', 'isbn' => 'nullable|alpha_dash|max:20',
            'type' => 'nullable|in:book,equipment', 'available' => 'nullable|boolean',
        ]);
        $query = $this->circulation->catalog();
        if ($text = $filters['q'] ?? null) {
            $pattern = '%'.Str::lower($text).'%';
            $query->where(function ($query) use ($pattern): void {
                foreach (['title', 'author', 'subject', 'isbn'] as $column) {
                    $query->orWhereRaw("LOWER(titles.$column) LIKE ?", [$pattern]);
                }
                $query->orWhereExists(DB::table('copies')->selectRaw('1')
                    ->whereColumn('copies.title_id', 'titles.id')->whereNull('withdrawn_at')
                    ->whereRaw('LOWER(copies.barcode) LIKE ?', [$pattern]));
            });
        }
        foreach (['author', 'subject'] as $column) {
            if ($value = $filters[$column] ?? null) {
                $query->whereRaw("LOWER(titles.$column) LIKE ?", ['%'.Str::lower($value).'%']);
            }
        }
        if ($isbn = $filters['isbn'] ?? null) {
            $query->where('titles.isbn', $isbn);
        }
        if ($request->boolean('available')) {
            $query = DB::query()->fromSub($query, 'catalog')->where('available_count', '>', 0);
        }
        $collectionQuery = clone $query;
        if ($type = $filters['type'] ?? null) {
            $query->where('type', $type);
        }
        $titles = $query->orderBy('title')->orderBy('id')->paginate(12)->withQueryString();

        if ($this->api($request)) {
            return response()->json($titles);
        }

        $collection = DB::query()->fromSub($collectionQuery, 'matching_titles')->selectRaw('type, COUNT(*) AS count')->groupBy('type')->pluck('count', 'type');

        return response()->view('library.catalog', compact('titles', 'collection'));
    }

    public function title(Request $request, int $id): Response
    {
        $title = $this->circulation->catalog()->where('titles.id', $id)->firstOrFail();

        $member = $request->user();
        $rule = DB::table('loan_rules')->where('role', $member->role)->where('type', $title->type)->first();
        $copies = $this->circulation->titleCopies($id);
        $hold = $this->circulation->activeHolds($id)->where('user_id', $member->id)->first();

        return response()->view('library.title', compact('title', 'copies', 'rule', 'hold'));
    }
}
