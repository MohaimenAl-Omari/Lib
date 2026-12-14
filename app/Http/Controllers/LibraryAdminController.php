<?php

namespace App\Http\Controllers;

use App\Services\LibraryAudit;
use App\Services\LibraryFines;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class LibraryAdminController extends Controller
{
    public function __construct(private LibraryAudit $audit, private LibraryFines $fines) {}

    public function desk(): Response
    {
        $members = DB::table('users')->whereNull('disabled_at')->whereIn('role', ['student', 'staff'])->orderBy('name')->get(['id', 'name', 'role']);
        $rules = DB::table('loan_rules')->orderBy('role')->orderBy('type')->get();
        $fines = DB::table('fines')->join('loans', 'loans.id', '=', 'fines.loan_id')->join('users', 'users.id', '=', 'loans.user_id')
            ->whereColumn('assessed_fils', '>', 'settled_fils')->orderByDesc('fines.id')->paginate(15, ['fines.*', 'users.name']);
        $titles = DB::table('titles')->orderBy('title')->get(['id', 'title']);

        return response()->view('library.desk', compact('members', 'rules', 'fines', 'titles'));
    }

    public function saveRule(Request $request): Response
    {
        $data = $request->validate([
            'role' => 'required|in:student,staff', 'type' => 'required|in:book,equipment',
            'days' => 'required|integer|min:1|max:365', 'renewals' => 'required|integer|min:0|max:3',
            'max_open' => 'required|integer|min:1|max:100', 'fine_fils' => 'required|integer|min:0|max:100000',
        ]);
        abort_if($data['role'] === 'student' && $data['type'] === 'equipment', 422, __('Student equipment lending is disabled by pilot policy.'));
        DB::transaction(function () use ($request, $data): void {
            $key = ['role' => $data['role'], 'type' => $data['type']];
            $old = DB::table('loan_rules')->where($key)->lockForUpdate()->firstOrFail();
            DB::table('loan_rules')->where('id', $old->id)->update($data);
            $this->audit->record($request->user()->id, 'rule.updated', 'rule', $old->id, ['before' => $old, 'after' => $data]);
        }, 5);

        return $this->written($request, $data, __('Loan rule updated.'));
    }

    public function settle(Request $request, int $id, string $action): Response
    {
        abort_unless(in_array($action, ['pay', 'waive'], true), 404);
        $data = $request->validate(['amount_fils' => 'required|integer|min:1|max:10000000', 'reason' => 'required|string|max:255']);
        $fine = $this->fines->settle($request->user()->id, $id, $action, $data['amount_fils'], $data['reason']);

        return $this->written($request, $fine, __('Fine adjustment recorded.'));
    }
}
