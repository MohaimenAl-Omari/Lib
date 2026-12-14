<?php

namespace Tests\Feature;

use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LibraryAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_keycloak_identity_gets_the_signed_role_without_storing_a_password(): void
    {
        config(['library.oidc_issuer' => 'https://identity.example.test/realms/library', 'library.oidc_internal_issuer' => null]);
        $client = config('library.oidc_client');
        $query = $this->start();
        $this->stubIdentity($query['nonce'], $client);
        $this->get('/sso/callback?'.http_build_query(['state' => $query['state'], 'code' => 'example-code']))
            ->assertRedirect(route('desk'));
        $user = User::query()->where('oidc_subject', 'pilot-subject')->firstOrFail();
        $this->assertSame('librarian', $user->role);
        $this->assertNull($user->password);
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_wrong_token_audience_is_rejected(): void
    {
        config(['library.oidc_issuer' => 'https://identity.example.test/realms/library', 'library.oidc_internal_issuer' => null]);
        $query = $this->start();
        $this->stubIdentity($query['nonce'], 'some-other-client');
        $this->get('/sso/callback?'.http_build_query(['state' => $query['state'], 'code' => 'example-code']))
            ->assertForbidden();
        $this->assertDatabaseMissing('users', ['oidc_subject' => 'pilot-subject']);
        $this->assertGuest();
    }

    public function test_callback_rejects_wrong_state_without_contacting_the_identity_provider(): void
    {
        config(['library.oidc_issuer' => 'https://identity.example.test/realms/library', 'library.oidc_internal_issuer' => null]);
        Http::fake();
        $this->start();
        $this->get('/sso/callback?state=invalid&code=example-code')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_legacy_demo_accounts_cannot_sign_in(): void
    {
        User::factory()->create(['email' => 'admin@demo.example.test', 'role' => 'admin', 'password' => 'old-demo-password']);
        $this->post('/login', ['email' => 'admin@demo.example.test', 'password' => 'old-demo-password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_manages_every_role_and_can_disable_or_reenable_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'student']);
        $this->actingAs($student)->get('/admin/accounts')->assertForbidden();
        $this->actingAs($admin)->get('/admin/accounts')->assertOk();

        foreach (User::ROLES as $role) {
            $this->post('/admin/accounts', [
                'name' => ucfirst($role), 'email' => "$role@example.org", 'role' => $role,
                'password' => 'private-password', 'password_confirmation' => 'private-password', 'active' => '1',
            ])->assertRedirect(route('admin.accounts'));
            $this->assertDatabaseHas('users', ['email' => "$role@example.org", 'role' => $role]);
        }

        $staff = User::query()->where('email', 'staff@example.org')->firstOrFail();
        $this->get(route('admin.accounts.edit', $staff))->assertOk();
        $fields = ['name' => 'Updated Staff', 'email' => $staff->email, 'role' => 'librarian', 'active' => '0'];
        $this->put(route('admin.accounts.update', $staff), $fields)->assertRedirect(route('admin.accounts'));
        $this->assertNotNull($staff->refresh()->disabled_at);
        $this->actingAs($staff)->get('/catalog')->assertRedirect('/login');
        $this->post('/login', ['email' => $staff->email, 'password' => 'private-password'])->assertSessionHasErrors('email');

        $this->actingAs($admin)->put(route('admin.accounts.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'student', 'active' => '0',
        ])->assertSessionHasErrors('role');
        $this->put(route('admin.accounts.update', $staff), array_replace($fields, ['active' => '1']))->assertRedirect(route('admin.accounts'));
        $this->post('/logout')->assertRedirect(route('login'));
        $this->post('/login', ['email' => $staff->email, 'password' => 'private-password'])->assertRedirect(route('desk'));
    }

    public function test_a_member_can_register_and_sign_back_in_without_choosing_a_privileged_role(): void
    {
        $this->get('/')->assertSee(route('register'));
        $this->get('/register')->assertOk();

        $registration = [
            'name' => 'New Borrower', 'email' => 'Borrower@gmail.com', 'role' => 'admin',
            'password' => 'member-password', 'password_confirmation' => 'member-password',
        ];
        $this->post('/register', array_replace($registration, ['email' => 'borrower@demo.example.test']))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/register', $registration)->assertRedirect(route('catalog'));
        $user = User::query()->where('email', 'borrower@gmail.com')->firstOrFail();
        $this->assertSame('student', $user->role);
        $this->assertTrue(Hash::check($registration['password'], $user->password));
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->post('/register', $registration)->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $registration['email'], 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => $registration['email'], 'password' => $registration['password']])
            ->assertRedirect(route('catalog'));
        $this->assertAuthenticatedAs($user);
    }

    private function start(): array
    {
        $response = $this->get('/sso/start')->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('S256', $query['code_challenge_method']);

        return $query;
    }

    private function stubIdentity(string $nonce, string $audience): void
    {
        $issuer = config('library.oidc_issuer');
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $public = openssl_pkey_get_details($key)['rsa'];
        $encode = fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $token = JWT::encode([
            'iss' => $issuer, 'sub' => 'pilot-subject', 'aud' => $audience, 'iat' => time() - 2, 'exp' => time() + 60,
            'nonce' => $nonce, 'email' => 'librarian@university.example.test', 'email_verified' => true,
            'realm_access' => ['roles' => ['librarian']], 'name' => 'Pilot Librarian',
        ], $key, 'RS256', 'pilot-key');
        Http::preventStrayRequests();
        Http::fake([
            "$issuer/protocol/openid-connect/token" => Http::response(['id_token' => $token]),
            "$issuer/protocol/openid-connect/certs" => Http::response(['keys' => [[
                'kty' => 'RSA', 'alg' => 'RS256', 'kid' => 'pilot-key', 'use' => 'sig', 'n' => $encode($public['n']), 'e' => $encode($public['e']),
            ]]]),
        ]);
    }
}
