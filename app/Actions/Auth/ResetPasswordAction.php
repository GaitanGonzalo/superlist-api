<?php

namespace App\Actions\Auth;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ResetPasswordAction
{
    /**
     * Validate a single-use reset token and update the user's password.
     *
     * @return array{success: bool, message: string}
     */
    public function execute(string $email, string $token, string $newPassword): array
    {
        $canonicalEmail = strtolower(trim($email));

        $record = DB::table('password_reset_tokens')
            ->where('email', $canonicalEmail)
            ->first();

        if (!$record) {
            return [
                'success' => false,
                'message' => 'El enlace de recuperación es inválido o ha expirado. Solicita uno nuevo.',
            ];
        }

        $createdAt = $record->created_at ? Carbon::parse($record->created_at) : null;
        if (
            !$createdAt ||
            $createdAt->addMinutes(SendPasswordResetLinkAction::TOKEN_EXPIRATION_MINUTES)->isPast()
        ) {
            DB::table('password_reset_tokens')->where('email', $canonicalEmail)->delete();

            return [
                'success' => false,
                'message' => 'El enlace de recuperación ha expirado. Solicita uno nuevo.',
            ];
        }

        if (!Hash::check($token, (string) $record->token)) {
            return [
                'success' => false,
                'message' => 'El enlace de recuperación es inválido o ha expirado. Solicita uno nuevo.',
            ];
        }

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$canonicalEmail])
            ->where(function ($q) {
                $q->where('deleted', 0)->orWhereNull('deleted');
            })
            ->first();

        if (!$user) {
            return [
                'success' => false,
                'message' => 'El enlace de recuperación es inválido o ha expirado. Solicita uno nuevo.',
            ];
        }

        DB::transaction(function () use ($user, $newPassword, $canonicalEmail) {
            $user->password = $newPassword; // 'hashed' cast on User hashes automatically
            $user->save();

            DB::table('password_reset_tokens')
                ->where('email', $canonicalEmail)
                ->delete();
        });

        return [
            'success' => true,
            'message' => 'Contraseña actualizada correctamente. Ya puedes iniciar sesión con tu nueva contraseña.',
        ];
    }
}
