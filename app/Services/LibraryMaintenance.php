<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use stdClass;
use Throwable;

class LibraryMaintenance
{
    public function __construct(private Circulation $circulation, private LibraryFines $fines) {}

    public function fines(): void
    {
        $this->circulation->openLoans()->where('due_at', '<', now())->eachById(function (stdClass $loan): void {
            DB::transaction(function () use ($loan): void {
                DB::table('users')->lockForUpdate()->find($loan->user_id);
                $current = DB::table('loans')->find($loan->id);
                if ($current && ! $current->returned_at) {
                    $this->fines->assess($current);
                }
            }, 5);
        });
    }

    public function queueReminders(): void
    {
        $zone = config('library.timezone');
        $today = now($zone)->startOfDay()->toImmutable();
        $this->circulation->openLoans()->where('due_at', '<', $today->addDays(3)->utc())->whereNotNull('user_id')
            ->eachById(function (stdClass $loan) use ($zone, $today): void {
                $date = CarbonImmutable::parse($loan->due_at)->timezone($zone);
                if ($date->lessThan(now())) {
                    $subject = 'Library loan overdue';
                    $kind = 'overdue';
                } elseif ($date->isSameDay($today->addDays(2))) {
                    $subject = 'Library loan due in two days';
                    $kind = 'due-soon';
                } else {
                    return;
                }
                $this->circulation->notice("$kind:{$loan->id}:{$date->timestamp}", $loan->user_id, $subject,
                    "Loan #{$loan->id} is due ".$date->format('D, M j H:i T').'. See My Loans for details.');
            });
    }

    public function sendNotices(): void
    {
        DB::table('library_notices')->whereNull('sent_at')->eachById(function (stdClass $notice): void {
            try {
                DB::transaction(function () use ($notice): void {
                    $current = DB::table('library_notices')->where('id', $notice->id)->whereNull('sent_at')->lockForUpdate()->first();
                    if (! $current) {
                        return;
                    }
                    $email = DB::table('users')->where('id', $current->user_id)->value('email');
                    if ($email) {
                        Mail::raw($current->message, fn ($message) => $message->to($email)->subject($current->subject));
                        DB::table('library_notices')->where('id', $current->id)->update(['sent_at' => now()]);
                    }
                });
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    public function prune(): void
    {
        $cutoff = now()->subMonthsNoOverflow(12);
        DB::transaction(function () use ($cutoff): void {
            DB::table('loans')->where('returned_at', '<=', $cutoff)->whereNotNull('user_id')->update(['user_id' => null]);
            DB::table('holds')->where('closed_at', '<=', $cutoff)->whereNotNull('user_id')->update(['user_id' => null]);
            DB::table('library_notices')->where('created_at', '<=', $cutoff)->delete();
            DB::table('audit_entries')->where('created_at', '<=', $cutoff)->delete();
            DB::table('fine_transactions')->where('created_at', '<=', $cutoff)->update(['actor_id' => null, 'reason' => 'Archived']);
            DB::table('equipment_reservations')->where('ends_on', '<=', $cutoff->toDateString())->delete();
        }, 5);
    }
}
