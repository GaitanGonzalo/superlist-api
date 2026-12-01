<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ReviewProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user !== null && $user->isAdmin();
    }

    protected function failedAuthorization()
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Solo los administradores pueden aprobar o rechazar productos',
            'errors' => [
                'error' => 'Forbidden',
                'statusCode' => 403
            ]
        ], 403));
    }

    public function rules(): array
    {
        return [
            'review_status' => 'required|string|in:approved,rejected',
        ];
    }

    public function messages(): array
    {
        return [
            'review_status.required' => 'El estado de revisión es requerido.',
            'review_status.in' => 'El estado de revisión debe ser approved o rejected.',
        ];
    }
}
