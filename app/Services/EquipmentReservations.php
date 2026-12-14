<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class EquipmentReservations
{
    public function __construct(private Circulation $circulation) {}

    public function book(int $member, int $titleId, string $startsOn, string $endsOn): int
    {
        return DB::transaction(function () use ($member, $titleId, $startsOn, $endsOn): int {
            $title = $this->circulation->lockTitle($titleId);
            abort_unless($title->type === 'equipment', 422, __('Choose an equipment title.'));
            $start = CarbonImmutable::parse($startsOn, config('library.timezone'));
            $end = CarbonImmutable::parse($endsOn, config('library.timezone'))->endOfDay();
            $rule = DB::table('loan_rules')->where('role', 'staff')->where('type', 'equipment')->first();
            abort_unless($rule, 403, __('Equipment reservations are unavailable.'));
            abort_if($start->diffInDays($end) >= $rule->days, 422, __('The reservation exceeds the maximum equipment loan period.'));
            $startsToday = $startsOn === now(config('library.timezone'))->toDateString();
            $loans = $this->circulation->openLoans()->selectRaw('1')->whereColumn('loans.copy_id', 'copies.id')
                ->when(! $startsToday, fn (Builder $query) => $query->where('due_at', '>=', $start->utc()));
            $holds = DB::table('holds')->selectRaw('1')->whereColumn('holds.copy_id', 'copies.id')
                ->where('status', 'ready')->where('expires_at', '>', $start->utc());
            $reservations = DB::table('equipment_reservations')->selectRaw('1')
                ->whereColumn('equipment_reservations.copy_id', 'copies.id')
                ->where('starts_on', '<=', $endsOn)->where('ends_on', '>=', $startsOn);

            $copyId = DB::table('copies')->where('title_id', $title->id)->whereNull('withdrawn_at')
                ->whereNotExists($loans)->whereNotExists($holds)->whereNotExists($reservations)
                ->orderBy('id')->value('id');
            abort_unless($copyId, 409, __('No copy is available for those dates.'));

            return DB::table('equipment_reservations')->insertGetId([
                'copy_id' => $copyId,
                'user_id' => $member,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ]);
        }, 5);
    }

    public function cancel(int $member, int $id): void
    {
        $reservation = DB::table('equipment_reservations')->join('copies', 'copies.id', '=', 'copy_id')
            ->where('equipment_reservations.id', $id)->where('user_id', $member)
            ->select('copies.title_id')->firstOrFail();

        DB::transaction(function () use ($id, $member, $reservation): void {
            $title = $this->circulation->lockTitle($reservation->title_id);
            $deleted = DB::table('equipment_reservations')->where('id', $id)->where('user_id', $member)
                ->where('ends_on', '>=', now(config('library.timezone'))->toDateString())->delete();
            abort_unless($deleted, 409, __('This reservation has ended.'));
            $this->circulation->refreshHolds($title);
        }, 5);
    }
}
