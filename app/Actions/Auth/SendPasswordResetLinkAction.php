<?php

namespace App\Actions\Auth;

use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class SendPasswordResetLinkAction
{
    public const TOKEN_EXPIRATION_MINUTES = 60;

    /**
     * Generate a single-use recovery token and dispatch the reset link email
     * if an active user matches the given email.
     */
    public function execute(string $email): bool
    {
        $normalizedEmail = strtolower(trim($email));

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->where(function ($q) {
                $q->where('deleted', 0)->orWhereNull('deleted');
            })
            ->first();

        if (!$user) {
            return false;
        }

        $plainToken = Str::random(64);
        $canonicalEmail = strtolower(trim($user->email));

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $canonicalEmail],
            [
                'token' => Hash::make($plainToken),
                'created_at' => now(),
            ]
        );

        $frontendBase = rtrim((string) config('app.frontend_url', 'https://app.superlistapp.com.ar'), '/');
        $resetUrl = $frontendBase . '/reset-password?' . http_build_query([
            'token' => $plainToken,
            'email' => $canonicalEmail,
        ]);

        Mail::to($user->email)->send(new PasswordResetMail(
            resetUrl: $resetUrl,
            userName: trim((string) $user->name) !== '' ? $user->name : 'Usuario',
            expiresInMinutes: self::TOKEN_EXPIRATION_MINUTES,
        ));

        return true;
    }
}
