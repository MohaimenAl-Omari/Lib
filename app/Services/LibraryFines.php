<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

class LibraryFines
{
    public function __construct(private LibraryAudit $audit) {}

    public function settle(int $actor, int $id, string $action, int $amount, string $reason): stdClass
    {
        return DB::transaction(function () use ($actor, $id, $action, $amount, $reason): stdClass {
            $fine = DB::table('fines')->where('id', $id)->firstOrFail();
            $loan = DB::table('loans')->find($fine->loan_id);
            abort_unless($loan->user_id, 404);
            DB::table('users')->lockForUpdate()->find($loan->user_id);
            $this->assess(DB::table('loans')->find($fine->loan_id));
            $fine = DB::table('fines')->find($id);
            abort_if($amount > $fine->assessed_fils - $fine->settled_fils, 409, __('Amount exceeds the unpaid fine.'));
            DB::table('fines')->where('id', $id)->increment('settled_fils', $amount);
            DB::table('fine_transactions')->insert([
                'fine_id' => $id, 'actor_id' => $actor, 'action' => $action,
                'amount_fils' => $amount, 'reason' => $reason, 'created_at' => now(),
            ]);
            $this->audit->record($actor, 'fine.'.$action, 'fine', $id, ['amount_fils' => $amount, 'reason' => $reason]);

            return DB::table('fines')->find($id);
        }, 5);
    }

    public function assess(stdClass $loan): void
    {
        $amount = $this->amount($loan);
        if ($amount > 0) {
            DB::table('fines')->upsert([['loan_id' => $loan->id, 'assessed_fils' => $amount]], ['loan_id'], ['assessed_fils']);
        }
    }

    public function amount(stdClass $loan): int
    {
        $timezone = config('library.timezone');
        $dueDay = CarbonImmutable::parse($loan->due_at)->timezone($timezone)->startOfDay();
        $endDay = CarbonImmutable::parse($loan->returned_at ?? now())->timezone($timezone)->startOfDay();

        return $loan->prior_fine_fils + max(0, (int) $dueDay->diffInDays($endDay)) * $loan->fine_fils;
    }

    public function balance(stdClass $loan): int
    {
        return max(0, $this->amount($loan) - ($loan->settled_fils ?? 0));
    }

    public function isBlocked(int $user): bool
    {
        $settled = DB::table('loans')->join('fines', 'fines.loan_id', '=', 'loans.id')->where('loans.user_id', $user)
            ->whereNotNull('returned_at')->selectRaw('COALESCE(SUM(assessed_fils - settled_fils), 0) AS balance')->first()->balance;

        $open = DB::table('loans')->whereNull('returned_at')->leftJoin('fines', 'fines.loan_id', '=', 'loans.id')
            ->where('loans.user_id', $user)->where(fn (Builder $query) => $query->where('due_at', '<', now())->orWhere('prior_fine_fils', '>', 0))
            ->select('loans.*', 'fines.settled_fils')->get()
            ->sum(fn (stdClass $loan): int => $this->balance($loan));

        return $settled + $open > config('library.fine_block_fils');
    }
}
