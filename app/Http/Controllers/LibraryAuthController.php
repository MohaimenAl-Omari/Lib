<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\UniversitySignIn;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LibraryAuthController extends Controller
{
    public function __construct(private UniversitySignIn $university) {}

    public function start(Request $request): RedirectResponse
    {
        abort_unless(config('library.oidc_issuer'), 503, __('The university test sign-in is unavailable.'));
        $state = Str::random(64);
        $nonce = Str::random(64);
        $verifier = Str::random(96);
        $request->session()->put('oidc', compact('state', 'nonce', 'verifier') + ['expires' => now()->addMinutes(10)->timestamp]);

        return redirect()->away($this->university->endpoint('auth').'?'.http_build_query([
            'client_id' => config('library.oidc_client'), 'redirect_uri' => route('oidc.callback'),
            'ui_locales' => app()->getLocale(), 'response_type' => 'code', 'scope' => 'openid profile email', 'prompt' => 'login',
            'state' => $state, 'nonce' => $nonce, 'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ]));
    }

    public function callback(Request $request): RedirectResponse
    {
        $session = $request->session()->pull('oidc');
        $data = $request->validate(['state' => 'required|string|max:128', 'code' => 'required|string|max:4096']);
        if (! $session || now()->timestamp >= $session['expires'] || ! hash_equals($session['state'], $data['state'])) {
            Log::warning('OIDC callback rejected: invalid state.');
            abort(403, __('Sign-in has expired. Start again.'));
        }
        $id = $this->university->authenticate($data['code'], $session['nonce'], $session['verifier']);

        return $this->signIn($request, $id);
    }

    public function register(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }
        $data = $request->validate([
            'name' => 'required|string|max:180',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => ['bail', 'required', 'string', 'min:8', 'confirmed', User::passwordCheck(...)],
        ]);

        if (User::isRetiredDemoEmail($data['email'])) {
            throw ValidationException::withMessages(['email' => __('Use a non-demo email address.')]);
        }

        try {
            $user = new User($data);
            $user->role = 'student';
            $user->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('This email is already registered.')]);
        }

        return $this->signIn($request, $user->id);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|string|email|max:255', 'password' => 'required|string|max:72']);
        $email = Str::lower($data['email']);

        $user = User::query()->where('email', $email)->first();
        if (! $user?->password || ! $user->isActive() || strlen($data['password']) > 72 || str_contains($data['password'], "\0")
            || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('The email or password is incorrect.')]);
        }

        return $this->signIn($request, $user->id);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function signIn(Request $request, int $id): RedirectResponse
    {
        $user = User::query()->findOrFail($id);
        abort_unless($user->isActive(), 403);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route($user->homeRoute()));
    }
}
