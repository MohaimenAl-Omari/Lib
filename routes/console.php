<?php

use App\Models\User;
use App\Services\Circulation;
use App\Services\LibraryMaintenance;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('library:expire-holds', function (Circulation $circulation): void {
    $circulation->expireHolds();
})->purpose('Expire ready holds and advance the queue');

Artisan::command('library:assess-fines', function (LibraryMaintenance $maintenance): void {
    $maintenance->fines();
})->purpose('Reconcile accrued overdue fines');

Artisan::command('library:send-notices', function (LibraryMaintenance $maintenance): void {
    $maintenance->queueReminders();
    $maintenance->sendNotices();
})->purpose('Queue and deliver sandbox email notices');

Artisan::command('library:prune', function (LibraryMaintenance $maintenance): void {
    $maintenance->prune();
})->purpose('Anonymize library history after 12 months');

Schedule::command('library:expire-holds')->hourly()->withoutOverlapping();
Schedule::command('library:assess-fines')->dailyAt('00:15')->timezone(config('library.timezone'))->withoutOverlapping();
Schedule::command('library:send-notices')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('library:prune')->dailyAt('02:00')->timezone(config('library.timezone'))->withoutOverlapping();

Artisan::command('library:create-admin {email} {--name=Library Administrator} {--from-stdin}', function (): int {
    $email = Str::lower(trim($this->argument('email')));
    $password = $this->option('from-stdin') ? rtrim((string) fgets(STDIN), "\r\n") : $this->secret('Administrator password');

    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || User::isRetiredDemoEmail($email)
        || ! is_string($password) || strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        $this->error('Use a valid non-demo email and a password of 12–72 bytes.');

        return 1;
    }

    try {
        $user = new User(['name' => $this->option('name'), 'email' => $email, 'password' => $password]);
        $user->role = 'admin';
        $user->save();
    } catch (UniqueConstraintViolationException) {
        $this->error('An account with that email already exists.');

        return 1;
    }

    $this->info('Administrator account created.');

    return 0;
})->purpose('Create a named administrator without a default password');
