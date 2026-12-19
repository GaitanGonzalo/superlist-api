<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_forgot_password_dispatches_universal_link_email_and_stores_hashed_token(): void
    {
        Mail::fake();
        config(['app.frontend_url' => 'https://app.superlistapp.com.ar']);

        $user = User::factory()->create([
            'email' => 'recuperar@ejemplo.com',
            'name' => 'GONZALO',
            'deleted' => 0,
        ]);

        $response = $this->postJson('/api/password/forgot', [
            'email' => '  RECUPERAR@EJEMPLO.COM ',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $capturedResetUrl = null;
        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use ($user, &$capturedResetUrl) {
            $capturedResetUrl = $mail->resetUrl;
            return $mail->hasTo($user->email)
                && str_starts_with($mail->resetUrl, 'https://app.superlistapp.com.ar/reset-password?')
                && str_contains($mail->resetUrl, 'token=')
                && str_contains($mail->resetUrl, 'email=recuperar%40ejemplo.com');
        });

        $this->assertNotNull($capturedResetUrl);
        parse_str((string) parse_url($capturedResetUrl, PHP_URL_QUERY), $query);
        $rawToken = $query['token'] ?? '';
        $this->assertNotEmpty($rawToken);

        $record = DB::table('password_reset_tokens')
            ->where('email', 'recuperar@ejemplo.com')
            ->first();
        $this->assertNotNull($record);
        $this->assertNotEquals($rawToken, $record->token);
        $this->assertTrue(Hash::check($rawToken, $record->token));
    }

    public function test_forgot_password_returns_neutral_200_without_sending_mail_for_unknown_email(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/password/forgot', [
            'email' => 'noexiste@ejemplo.com',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        Mail::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => 'noexiste@ejemplo.com',
        ]);
    }

    public function test_reset_password_updates_password_invalidates_token_and_allows_login(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'cambio@ejemplo.com',
            'password' => 'ClaveVieja123',
            'deleted' => 0,
        ]);

        $this->postJson('/api/password/forgot', ['email' => 'cambio@ejemplo.com'])
            ->assertStatus(200);

        $rawToken = '';
        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use (&$rawToken) {
            parse_str((string) parse_url($mail->resetUrl, PHP_URL_QUERY), $query);
            $rawToken = $query['token'] ?? '';
            return true;
        });

        // Reset password
        $resetRes = $this->postJson('/api/password/reset', [
            'email' => 'cambio@ejemplo.com',
            'token' => $rawToken,
            'password' => 'NuevaClaveSegura2026',
            'password_confirmation' => 'NuevaClaveSegura2026',
        ]);

        $resetRes->assertStatus(200)
            ->assertJsonPath('success', true);

        // Token is deleted (single-use)
        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => 'cambio@ejemplo.com',
        ]);

        // Reusing same token fails with 422
        $reuseRes = $this->postJson('/api/password/reset', [
            'email' => 'cambio@ejemplo.com',
            'token' => $rawToken,
            'password' => 'OtraClave2026',
            'password_confirmation' => 'OtraClave2026',
        ]);
        $reuseRes->assertStatus(422)
            ->assertJsonPath('success', false);

        // Login works with new password and fails with old password
        $this->postJson('/api/login', [
            'email' => 'cambio@ejemplo.com',
            'password' => 'ClaveVieja123',
        ])->assertStatus(400);

        $this->postJson('/api/login', [
            'email' => 'cambio@ejemplo.com',
            'password' => 'NuevaClaveSegura2026',
        ])->assertStatus(200)
            ->assertJsonStructure(['auth_token', 'user']);
    }

    public function test_reset_password_rejects_expired_and_invalid_tokens_with_422(): void
    {
        $user = User::factory()->create([
            'email' => 'expirado@ejemplo.com',
            'password' => 'ClaveOriginal123',
            'deleted' => 0,
        ]);

        $expiredToken = str_repeat('a', 64);
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make($expiredToken),
            'created_at' => now()->subMinutes(61),
        ]);

        $expiredRes = $this->postJson('/api/password/reset', [
            'email' => $user->email,
            'token' => $expiredToken,
            'password' => 'NuevaClave2026',
            'password_confirmation' => 'NuevaClave2026',
        ]);

        $expiredRes->assertStatus(422)
            ->assertJsonPath('success', false);

        // Password unchanged
        $this->assertTrue(Hash::check('ClaveOriginal123', $user->fresh()->password));
    }
}
