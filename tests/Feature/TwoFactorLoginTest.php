<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_is_logged_in(): void
    {
        $this->post('/register', [
            'name' => 'Alice',
            'email' => 'alice@example.com',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
        ])->assertRedirect('/miners');

        $this->assertAuthenticated();
    }

    public function test_login_without_2fa_goes_straight_in(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/miners');

        $this->assertAuthenticatedAs($user);
    }

    public function test_user_with_2fa_must_provide_a_valid_totp_code(): void
    {
        $secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey();
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => encrypt($secret),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        // Correct password alone is NOT enough.
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        // Wrong code is rejected.
        $this->post('/two-factor-challenge', ['code' => '000000']);
        $this->assertGuest();

        // Valid TOTP code completes the login.
        $this->post('/two-factor-challenge', ['code' => (new Google2FA)->getCurrentOtp($secret)])
            ->assertRedirect('/miners');
        $this->assertAuthenticatedAs($user);
    }
}
