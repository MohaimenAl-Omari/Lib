<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROLES = ['student', 'staff', 'librarian', 'admin'];

    public static function isRetiredDemoEmail(string $email): bool
    {
        $email = strtolower($email);

        return str_ends_with($email, '@demo.example.test') || str_ends_with($email, '@pilot.example.test');
    }

    public static function passwordCheck(string $attribute, string $value, Closure $fail): void
    {
        if (strlen($value) > 72 || str_contains($value, "\0")) {
            $fail(__('Use a password with at most 72 bytes and no null characters.'));
        }
    }

    public function isActive(): bool
    {
        return $this->disabled_at === null && ! self::isRetiredDemoEmail($this->email);
    }

    public function homeRoute(): string
    {
        return match ($this->role) {
            'admin' => 'admin.audit',
            'librarian' => 'desk',
            default => 'catalog',
        };
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
