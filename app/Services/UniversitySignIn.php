<?php

namespace App\Services;

use App\Models\User;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class UniversitySignIn
{
    public function authenticate(string $code, string $nonce, string $verifier): int
    {
        try {
            $tokens = Http::asForm()->timeout(8)->withoutRedirecting()->post($this->endpoint('token', true), array_filter([
                'grant_type' => 'authorization_code', 'client_id' => config('library.oidc_client'),
                'client_secret' => config('library.oidc_secret'), 'code' => $code,
                'redirect_uri' => route('oidc.callback'), 'code_verifier' => $verifier,
            ]))->throw()->json();
            $keys = Http::timeout(8)->withoutRedirecting()->get($this->endpoint('certs', true))->throw()->json();
            $keys['keys'] = array_values(array_filter($keys['keys'], fn (array $key): bool => ($key['alg'] ?? null) === 'RS256' && ($key['use'] ?? null) === 'sig'));
            $claims = JWT::decode($tokens['id_token'], JWK::parseKeySet($keys));
            $client = config('library.oidc_client');
            $audience = (array) ($claims->aud ?? []);
            $roles = array_values(array_intersect(['student', 'staff', 'librarian', 'admin'], (array) ($claims->realm_access->roles ?? [])));
            if (($claims->iss ?? null) !== config('library.oidc_issuer')
                || ! in_array($client, $audience, true)
                || ((count($audience) > 1 || isset($claims->azp)) && ($claims->azp ?? null) !== $client)
                || ($claims->nonce ?? null) !== $nonce
                || ! isset($claims->exp, $claims->iat)
                || ! is_string($claims->sub ?? null) || $claims->sub === '' || strlen($claims->sub) > 255
                || ($claims->email_verified ?? false) !== true
                || ! filter_var($claims->email ?? '', FILTER_VALIDATE_EMAIL)
                || count($roles) !== 1) {
                throw new \UnexpectedValueException('Invalid university identity claims.');
            }
        } catch (Throwable $exception) {
            Log::warning('OIDC verification failed.', ['exception_class' => $exception::class]);
            abort(403, __('University sign-in could not be verified.'));
        }

        $email = Str::lower($claims->email);
        abort_if(User::isRetiredDemoEmail($email), 403);

        return DB::transaction(function () use ($claims, $email, $roles): int {
            $user = DB::table('users')->where('oidc_subject', $claims->sub)->lockForUpdate()->first();
            if ($user) {
                abort_if($user->disabled_at, 403);

                return $user->id;
            }

            $attributes = [
                'name' => Str::limit((string) ($claims->name ?? $email), 180, ''), 'email' => $email,
                'role' => $roles[0], 'oidc_subject' => $claims->sub, 'updated_at' => now(),
            ];
            abort_if(DB::table('users')->where('email', $email)->exists(), 403, __('This email is already assigned to a different identity.'));

            return DB::table('users')->insertGetId($attributes + ['created_at' => now()]);
        }, 5);
    }

    public function endpoint(string $endpoint, bool $internal = false): string
    {
        $issuer = $internal ? config('library.oidc_internal_issuer') ?: config('library.oidc_issuer') : config('library.oidc_issuer');

        return rtrim($issuer, '/').'/protocol/openid-connect/'.$endpoint;
    }
}
