<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_positive_correct_credentials_logs_in(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret123')]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ]);

        $response->assertRedirect(route('dashboard.index'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_negative_wrong_password_shows_generic_message(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret123')]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $message = session('errors')->first('email');
        $this->assertStringNotContainsString('tidak ditemukan', $message);
        $this->assertSame('Email atau password salah.', $message);
    }

    public function test_negative_five_consecutive_failures_throttled(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret123')]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);

        $response->assertStatus(429);
    }

    public function test_edge_session_expired_during_upload_redirects_to_login_gracefully(): void
    {
        // Session expiring mid-upload (e.g. a stale multipart POST) must not
        // crash — it redirects back to login so the admin can re-authenticate
        // and retry the upload. Laravel only tracks url.intended for GET
        // requests (replaying a POST file upload isn't meaningful anyway),
        // so what we verify here is that the failure is a clean redirect,
        // not a 500 or a silently swallowed error.
        $response = $this->post('/imports');

        $response->assertRedirect(route('login'));
        $response->assertStatus(302);
    }
}
