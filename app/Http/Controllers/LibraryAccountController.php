<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\LibraryAudit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LibraryAccountController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate(['q' => 'nullable|string|max:120', 'role' => ['nullable', Rule::in(User::ROLES)]]);
        $users = User::query()
            ->when($filters['q'] ?? null, function ($query, string $search): void {
                $pattern = '%'.Str::lower($search).'%';
                $query->where(fn ($query) => $query->whereRaw('LOWER(name) LIKE ?', [$pattern])->orWhereRaw('LOWER(email) LIKE ?', [$pattern]));
            })
            ->when($filters['role'] ?? null, fn ($query, string $role) => $query->where('role', $role))
            ->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();

        return response()->view('library.accounts', compact('users'));
    }

    public function edit(User $user): Response
    {
        return response()->view('library.account-form', compact('user'));
    }

    public function save(Request $request, LibraryAudit $audit, ?User $user = null): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }

        $fields = $request->validate([
            'name' => 'required|string|max:180',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'role' => ['required', Rule::in(User::ROLES)],
            'password' => ['bail', $user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed', User::passwordCheck(...)],
            'active' => 'required|boolean',
        ]);
        if (User::isRetiredDemoEmail($fields['email'])) {
            throw ValidationException::withMessages(['email' => __('Use a non-demo email address.')]);
        }

        $actorId = $request->user()->id;
        try {
            DB::transaction(function () use ($user, $fields, $actorId, $audit): void {
                $accounts = User::query()->whereIn('id', array_unique([$actorId, $user?->id ?? $actorId]))
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $actor = $accounts->get($actorId);
                abort_unless($actor && $actor->role === 'admin' && $actor->isActive(), 403);
                $target = $user ? $accounts->get($user->id) : new User;
                abort_unless($target, 404);
                if ($target->id === $actorId && ($fields['role'] !== 'admin' || ! $fields['active'])) {
                    throw ValidationException::withMessages(['role' => __('You cannot change your own administrator role or disable your account.')]);
                }

                $originalEmail = $target->email;
                $target->fill(['name' => $fields['name'], 'email' => $fields['email']]);
                $target->role = $fields['role'];
                $target->disabled_at = $fields['active'] ? null : ($target->disabled_at ?? now());
                if ($originalEmail !== $target->email) {
                    $target->email_verified_at = null;
                }
                if (! empty($fields['password'])) {
                    $target->password = $fields['password'];
                    $target->remember_token = null;
                }
                $target->save();

                if ($target->disabled_at || ! empty($fields['password'])) {
                    DB::table('sessions')->where('user_id', $target->id)
                        ->when($target->id === $actorId, fn ($query) => $query->where('id', '!=', request()->session()->getId()))
                        ->delete();
                }
                $audit->record($actorId, $user ? 'account.updated' : 'account.created', 'user', $target->id, [
                    'role' => $target->role, 'active' => $target->isActive(),
                ]);
            }, 5);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('This email is already registered.')]);
        }

        return redirect()->route('admin.accounts')->with('status', __('Account saved.'));
    }
}
