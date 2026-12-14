<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class LibraryReportController extends Controller
{
    public function demand(Request $request): Response
    {
        $data = $request->validate(['week' => 'nullable|date_format:Y-m-d']);
        $zone = config('library.timezone');
        $week = CarbonImmutable::parse($data['week'] ?? now($zone), $zone)->startOfWeek();
        $from = $week->utc();
        $to = $week->addWeek()->utc();
        $cutoff = min($to, now()->toImmutable());
        $loans = DB::table('loans')->join('copies', 'copies.id', '=', 'loans.copy_id')->whereColumn('copies.title_id', 'titles.id')
            ->where('borrowed_at', '>=', $from)->where('borrowed_at', '<', $to);
        $holds = DB::table('holds')->whereColumn('holds.title_id', 'titles.id');
        $rows = DB::table('titles')->select('titles.*')
            ->selectSub((clone $loans)->selectRaw('COUNT(*)'), 'loans')
            ->selectSub((clone $loans)->where('due_at', '<', $cutoff)->where(fn ($query) => $query->whereNull('returned_at')->orWhereColumn('returned_at', '>', 'due_at'))->selectRaw('COUNT(*)'), 'overdue')
            ->selectSub((clone $holds)->where('created_at', '>=', $from)->where('created_at', '<', $to)->selectRaw('COUNT(*)'), 'holds')
            ->selectSub((clone $holds)->where('created_at', '<=', $cutoff)
                ->where(fn ($query) => $query->whereNull('ready_at')->orWhere('ready_at', '>', $cutoff))
                ->where(fn ($query) => $query->whereNull('closed_at')->orWhere('closed_at', '>', $cutoff))->selectRaw('COUNT(*)'), 'queue')
            ->orderByDesc('holds')->orderBy('title')->orderBy('id')->paginate(20)->withQueryString();
        foreach ($rows as $row) {
            $row->overdue_rate = $row->loans ? round(100 * $row->overdue / $row->loans, 1) : 0;
        }

        return $this->api($request)
            ? response()->json(['week' => $week->toDateString(), 'titles' => $rows])
            : response()->view('library.demand', compact('week', 'rows'));
    }

    public function audit(Request $request): Response
    {
        $entries = DB::table('audit_entries')->leftJoin('users', 'users.id', '=', 'actor_id')
            ->select('audit_entries.*', 'users.name as actor')->orderByDesc('audit_entries.id')->paginate(30);

        return $this->api($request) ? response()->json($entries) : response()->view('library.audit', compact('entries'));
    }
}
