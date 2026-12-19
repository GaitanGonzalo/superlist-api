<?php

namespace App\Http\Controllers;

use App\Actions\Auth\ResetPasswordAction;
use App\Actions\Auth\SendPasswordResetLinkAction;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class PasswordResetController extends Controller
{
    public function forgot(
        ForgotPasswordRequest $request,
        SendPasswordResetLinkAction $action
    ): JsonResponse {
        try {
            $action->execute($request->validated()['email']);

            return response()->json([
                'success' => true,
                'message' => 'Si el correo está registrado, recibirás un enlace de recuperación en los próximos minutos.',
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error sending password reset link: ' . $th->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'No se pudo procesar la solicitud de recuperación en este momento.',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500,
                ],
            ], 500);
        }
    }

    public function reset(
        ResetPasswordRequest $request,
        ResetPasswordAction $action
    ): JsonResponse {
        try {
            $validated = $request->validated();
            $result = $action->execute(
                email: $validated['email'],
                token: $validated['token'],
                newPassword: $validated['password'],
            );

            if (!$result['success']) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'],
                    'errors' => [
                        'token' => [$result['message']],
                    ],
                ], 422);
            }

            return response()->json([
                'success' => true,
                'message' => $result['message'],
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error resetting password: ' . $th->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'No se pudo restablecer la contraseña en este momento.',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500,
                ],
            ], 500);
        }
    }
}
