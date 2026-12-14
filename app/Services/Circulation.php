<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class Circulation
{
    public function __construct(private LibraryAudit $audit, private LibraryFines $fines) {}

    public function catalog(): Builder
    {
        return DB::table('titles')->select('titles.*')
            ->selectSub(DB::table('copies')->whereColumn('title_id', 'titles.id')->whereNull('withdrawn_at')->selectRaw('COUNT(*)'), 'copy_count')
            ->selectSub(DB::table('holds')->whereColumn('title_id', 'titles.id')->where('status', 'waiting')->selectRaw('COUNT(*)'), 'waiting_count')
            ->selectSub($this->freeCopies()->whereNotExists($this->currentReservations())->whereColumn('copies.title_id', 'titles.id')->selectRaw('COUNT(*)'), 'available_count');
    }

    public function titleCopies(int $titleId): Collection
    {
        $reservations = $this->currentReservations();

        return DB::table('copies')->where('title_id', $titleId)->whereNull('withdrawn_at')
            ->select('copies.barcode')
            ->selectRaw("CASE
                WHEN EXISTS (SELECT 1 FROM loans WHERE loans.copy_id = copies.id AND loans.returned_at IS NULL) THEN 'On loan'
                WHEN EXISTS (SELECT 1 FROM holds WHERE holds.copy_id = copies.id AND holds.status = 'ready') THEN 'Reserved'
                WHEN EXISTS ({$reservations->toSql()}) THEN 'Reserved'
                ELSE 'Available'
            END AS status", $reservations->getBindings())
            ->orderBy('barcode')->get();
    }

    public function borrow(int $actor, int $user, string $barcode, ?int $holdId = null): stdClass
    {
        $copy = DB::table('copies')->where('barcode', $barcode)->firstOrFail();
        $loanId = DB::transaction(function () use ($actor, $user, $copy, $holdId): ?int {
            $title = $this->lockTitle($copy->title_id);
            $this->refreshHolds($title);
            $copy = DB::table('copies')->find($copy->id);
            $member = DB::table('users')->lockForUpdate()->find($user);
            $rule = $this->requireRule($member, $title->type);
            $this->requireEligible($user, $title->type, $rule);
            $ready = DB::table('holds')->where('copy_id', $copy->id)->where('status', 'ready')->first();
            if ($holdId !== null && (! $ready || $ready->id !== $holdId)) {
                return null;
            }
            abort_if($copy->withdrawn_at || $this->openLoans()->where('copy_id', $copy->id)->exists(), 409, __('This copy is unavailable.'));
            abort_if($ready && $ready->user_id !== $user, 409, __('This copy is reserved for another member.'));
            $due = now()->addDays($rule->days);
            abort_if($this->reservationConflict($copy->id, now(), $due, $user), 409, __('This copy has a conflicting equipment reservation.'));
            $id = DB::table('loans')->insertGetId([
                'copy_id' => $copy->id, 'user_id' => $user, 'borrowed_at' => now(),
                'due_at' => $due, 'days' => $rule->days, 'max_renewals' => $rule->renewals,
                'fine_fils' => $rule->fine_fils,
            ]);
            if ($ready) {
                $this->closeHold($ready->id, 'collected', $actor);
                DB::table('holds')->where('id', $ready->id)->update(['copy_id' => $copy->id]);
            }
            $this->audit->record($actor, 'loan.borrowed', 'loan', $id);

            return $id;
        }, 5);

        abort_if($loanId === null, 409, __('This hold is no longer ready for pickup.'));

        return DB::table('loans')->find($loanId);
    }

    public function returnCopy(int $actor, int $loanId): stdClass
    {
        $loan = DB::table('loans')->where('id', $loanId)->firstOrFail();
        $titleId = DB::table('copies')->where('id', $loan->copy_id)->value('title_id');

        return DB::transaction(function () use ($actor, $loanId, $titleId): stdClass {
            $title = $this->lockTitle($titleId);
            $loan = $this->openLoans()->where('id', $loanId)->first();
            abort_unless($loan, 409, __('This loan has already been returned.'));
            if ($loan->user_id) {
                DB::table('users')->lockForUpdate()->find($loan->user_id);
            }
            $loan->returned_at = now();
            DB::table('loans')->where('id', $loanId)->update(['returned_at' => $loan->returned_at]);
            $this->fines->assess($loan);
            $this->audit->record($actor, 'loan.returned', 'loan', $loanId);
            $this->refreshHolds($title);

            return $loan;
        }, 5);
    }

    public function renew(int $user, int $loanId): stdClass
    {
        $loan = DB::table('loans')->where('id', $loanId)->where('user_id', $user)->firstOrFail();
        $titleId = DB::table('copies')->where('id', $loan->copy_id)->value('title_id');

        return DB::transaction(function () use ($user, $loanId, $titleId): stdClass {
            $title = $this->lockTitle($titleId);
            $this->refreshHolds($title);
            $loan = $this->openLoans()->where('id', $loanId)->first();
            abort_unless($loan, 409, __('This loan is closed.'));
            DB::table('users')->lockForUpdate()->find($user);
            $this->requireUnblocked($user);
            abort_if($loan->renewals >= $loan->max_renewals, 409, __('Renewal limit reached.'));
            abort_if($this->activeHolds($titleId)->where('user_id', '!=', $user)->exists(), 409, __('Another member has a hold on this title.'));
            $due = max(now()->toImmutable(), CarbonImmutable::parse($loan->due_at))->addDays($loan->days);
            abort_if($this->reservationConflict($loan->copy_id, now(), $due, $user), 409, __('This copy has a conflicting equipment reservation.'));
            $this->fines->assess($loan);
            DB::table('loans')->where('id', $loanId)->update([
                'due_at' => $due, 'renewals' => $loan->renewals + 1, 'prior_fine_fils' => $this->fines->amount($loan),
            ]);
            $this->audit->record($user, 'loan.renewed', 'loan', $loanId);

            return DB::table('loans')->find($loanId);
        }, 5);
    }

    public function placeHold(int $user, int $titleId): stdClass
    {
        $id = DB::transaction(function () use ($user, $titleId): int {
            $title = $this->lockTitle($titleId);
            $this->refreshHolds($title);
            $member = DB::table('users')->lockForUpdate()->find($user);
            $rule = $this->requireRule($member, $title->type);
            $this->requireEligible($user, $title->type, $rule);
            abort_if($this->activeHolds($titleId)->where('user_id', $user)->exists(), 409, __('You already have an active hold on this title.'));
            abort_unless(DB::table('copies')->where('title_id', $titleId)->whereNull('withdrawn_at')->exists(), 409, __('This title has no circulating copies.'));
            abort_if($title->type !== 'book' && $this->freeCopies()->whereNotExists($this->currentReservations())->where('title_id', $titleId)->exists(), 409, __('A copy is available to borrow.'));
            $id = DB::table('holds')->insertGetId(['title_id' => $titleId, 'user_id' => $user, 'created_at' => now()]);
            $this->audit->record($user, 'hold.placed', 'hold', $id);
            $this->refreshHolds($title);

            return $id;
        }, 5);

        return $this->holdHistory($user)->where('holds.id', $id)->first();
    }

    public function cancelHold(int $user, int $holdId): void
    {
        $hold = DB::table('holds')->where('id', $holdId)->where('user_id', $user)->firstOrFail();
        DB::transaction(function () use ($user, $holdId, $hold): void {
            $title = $this->lockTitle($hold->title_id);
            abort_unless($this->activeHolds($title->id)->where('id', $holdId)->exists(), 409, __('This hold is closed.'));
            $this->closeHold($holdId, 'cancelled', $user);
            $this->refreshHolds($title);
        }, 5);
    }

    public function holdHistory(int $user): Builder
    {
        return DB::table('holds')->join('titles', 'titles.id', '=', 'holds.title_id')
            ->leftJoin('copies', 'copies.id', '=', 'holds.copy_id')
            ->where('holds.user_id', $user)
            ->select('holds.*', 'titles.title', 'copies.barcode')
            ->selectRaw("CASE WHEN holds.status = 'waiting' THEN (SELECT COUNT(*) FROM holds AS preceding WHERE preceding.title_id = holds.title_id AND preceding.status = 'waiting' AND preceding.id <= holds.id) END AS position");
    }

    public function loanHistory(int $user): Builder
    {
        return DB::table('loans')->join('copies', 'copies.id', '=', 'loans.copy_id')
            ->join('titles', 'titles.id', '=', 'copies.title_id')
            ->leftJoin('fines', 'fines.loan_id', '=', 'loans.id')->where('loans.user_id', $user)
            ->select('loans.*', 'copies.barcode', 'titles.title', 'fines.id as fine_id', 'fines.assessed_fils', 'fines.settled_fils');
    }

    public function refreshHolds(stdClass $title): void
    {
        $this->activeHolds($title->id)->where('status', 'ready')->where('expires_at', '<=', now())
            ->eachById(fn (stdClass $hold) => $this->closeHold($hold->id, 'expired', null));
        $copies = $this->freeCopies()->where('title_id', $title->id)->orderBy('id')->get();
        if ($copies->isEmpty()) {
            return;
        }
        $this->activeHolds($title->id)->where('status', 'waiting')->eachById(function (stdClass $hold) use ($title, $copies): bool {
            $member = DB::table('users')->find($hold->user_id);
            $rule = $member && ! $member->disabled_at ? $this->rule($member->role, $title->type) : null;
            if (! $rule || $this->fines->isBlocked($member->id) || $this->openCount($member->id, $title->type) >= $rule->max_open) {
                return true;
            }
            $copy = $copies->first(fn (stdClass $copy): bool => ! $this->reservationConflict($copy->id, now(), now()->addHours(config('library.hold_hours'))->addDays($rule->days), $member->id));
            if (! $copy) {
                return true;
            }
            $copies->forget($copies->search($copy));
            $expiry = now()->addHours(config('library.hold_hours'));
            DB::table('holds')->where('id', $hold->id)->update([
                'status' => 'ready', 'copy_id' => $copy->id, 'ready_at' => now(), 'expires_at' => $expiry,
            ]);
            $this->audit->record(null, 'hold.ready', 'hold', $hold->id);
            $this->notice('ready:'.$hold->id, $hold->user_id, 'Your hold is ready', "Collect {$title->title} by ".$expiry->timezone(config('library.timezone'))->format('D, M j H:i T').'.');

            return $copies->isNotEmpty();
        });
    }

    public function expireHolds(): void
    {
        DB::table('holds')->where(fn (Builder $query) => $query->where('status', 'waiting')
            ->orWhere(fn (Builder $ready) => $ready->where('status', 'ready')->where('expires_at', '<=', now())))
            ->distinct()->pluck('title_id')
            ->each(fn (int $id) => DB::transaction(fn () => $this->refreshHolds($this->lockTitle($id)), 5));
    }

    public function notice(string $key, int $user, string $subject, string $message): void
    {
        DB::table('library_notices')->insertOrIgnore([
            'event_key' => $key, 'user_id' => $user, 'subject' => $subject, 'message' => $message, 'created_at' => now(),
        ]);
    }

    public function lockTitle(int $id): stdClass
    {
        return DB::table('titles')->where('id', $id)->lockForUpdate()->firstOrFail();
    }

    public function activeHolds(int $title): Builder
    {
        return DB::table('holds')->where('title_id', $title)->whereIn('status', ['waiting', 'ready']);
    }

    public function openLoans(): Builder
    {
        return DB::table('loans')->whereNull('returned_at');
    }

    public function reservationConflict(int $copy, mixed $start, mixed $end, int $user): bool
    {
        $startDate = CarbonImmutable::parse($start)->timezone(config('library.timezone'))->toDateString();
        $endDate = CarbonImmutable::parse($end)->timezone(config('library.timezone'))->toDateString();

        return DB::table('equipment_reservations')->where('copy_id', $copy)
            ->where('starts_on', '<=', $endDate)->where('ends_on', '>=', $startDate)
            ->where(fn (Builder $query) => $query->where('user_id', '!=', $user)->orWhere('starts_on', '>', $startDate))
            ->exists();
    }

    private function currentReservations(): Builder
    {
        $today = now(config('library.timezone'))->toDateString();

        return DB::table('equipment_reservations')->selectRaw('1')->whereColumn('copy_id', 'copies.id')
            ->where('starts_on', '<=', $today)->where('ends_on', '>=', $today);
    }

    private function freeCopies(): Builder
    {
        return DB::table('copies')->whereNull('withdrawn_at')
            ->whereNotExists($this->openLoans()->whereColumn('copy_id', 'copies.id')->selectRaw('1'))
            ->whereNotExists(DB::table('holds')->where('status', 'ready')->whereColumn('copy_id', 'copies.id')->selectRaw('1'));
    }

    private function closeHold(int $id, string $status, ?int $actor): void
    {
        DB::table('holds')->where('id', $id)->update(['status' => $status, 'closed_at' => now()]);
        $this->audit->record($actor, 'hold.'.$status, 'hold', $id);
    }

    private function rule(string $role, string $type): ?stdClass
    {
        return DB::table('loan_rules')->where('role', $role)->where('type', $type)->first();
    }

    private function requireRule(stdClass $member, string $type): stdClass
    {
        abort_if($member->disabled_at, 403, __('This borrower account is disabled.'));
        $rule = $this->rule($member->role, $type);
        abort_unless($rule, 403, __('Your membership cannot borrow this item type.'));

        return $rule;
    }

    private function requireEligible(int $user, string $type, stdClass $rule): void
    {
        $this->requireUnblocked($user);
        abort_if($this->openCount($user, $type) >= $rule->max_open, 409, __('Your open loan limit has been reached.'));
    }

    private function openCount(int $user, string $type): int
    {
        return $this->openLoans()->join('copies', 'copies.id', '=', 'loans.copy_id')
            ->join('titles', 'titles.id', '=', 'copies.title_id')->where('loans.user_id', $user)->where('titles.type', $type)->count();
    }

    private function requireUnblocked(int $user): void
    {
        if ($this->fines->isBlocked($user)) {
            throw ValidationException::withMessages(['fines' => __('Unpaid fines exceed the borrowing limit.')]);
        }
    }
}
