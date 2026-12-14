<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LibraryLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_arabic_preference_persists_when_signing_in_and_out(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'private-password']);

        $this->get('/login')->assertSee('lang="en" dir="ltr"', false);
        $selection = $this->from('/login')->post('/language/ar')->assertRedirect('/login');
        $this->withUnencryptedCookie('library_locale', $selection->getCookie('library_locale', false)->getValue());
        $this->get('/login')->assertSee('lang="ar" dir="rtl"', false)->assertSee('تسجيل الدخول');
        $this->post('/login', ['email' => $admin->email, 'password' => 'private-password'])
            ->assertRedirect(route('admin.audit'));
        $this->get(route('admin.audit'))->assertSee('سجل العمليات');
        $this->post('/logout')->assertRedirect('/login');
        $this->get('/login')->assertSee('lang="ar" dir="rtl"', false);
    }
}
