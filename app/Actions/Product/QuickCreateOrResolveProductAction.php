<?php

namespace App\Actions\Product;

use App\Models\Products;
use App\Models\User;
use App\Support\TextNormalizer;
use Illuminate\Database\QueryException;

class QuickCreateOrResolveProductAction
{
    /**
     * Find an existing product by EAN code or create a new one with optional taxonomy.
     *
     * @param User $user
     * @param array<string, mixed> $data
     * @return array{product: Products, existed: bool}
     */
    public function execute(User $user, array $data): array
    {
        $eanCode = trim((string) $data['ean_code']);

        $existing = Products::query()
            ->where('ean_code', $eanCode)
            ->where(function ($q) {
                $q->where('deleted', 0)->orWhereNull('deleted');
            })
            ->first();

        if ($existing) {
            return [
                'product' => $existing,
                'existed' => true,
            ];
        }

        $normalized = TextNormalizer::upperKeys($data, ['name', 'caracteristics', 'um']);

        $payload = [
            'name' => $normalized['name'],
            'ean_code' => $eanCode,
            'user_creator_id' => $user->id,
            'brand_id' => $data['brand_id'] ?? null,
            'products_category_id' => $data['products_category_id'] ?? null,
            'rubro_id' => isset($data['rubro_id']) && $data['rubro_id'] !== '' ? (string) $data['rubro_id'] : null,
            'subrubro_id' => $data['subrubro_id'] ?? null,
            'caracteristics' => $normalized['caracteristics'] ?? null,
            'weight' => isset($data['weight']) && $data['weight'] !== null ? (float) $data['weight'] : 0.0,
            'um' => $normalized['um'] ?? null,
            'deleted' => 0,
        ];

        if ($user->isAdmin()) {
            $payload['review_status'] = Products::REVIEW_APPROVED;
            $payload['reviewed_by'] = $user->id;
            $payload['reviewed_at'] = now();
        } else {
            $payload['review_status'] = Products::REVIEW_PENDING;
            $payload['reviewed_by'] = null;
            $payload['reviewed_at'] = null;
        }

        try {
            $product = Products::create($payload);

            return [
                'product' => $product,
                'existed' => false,
            ];
        } catch (QueryException $e) {
            // Handle concurrent insert race on ean_code gracefully
            $concurrent = Products::query()
                ->where('ean_code', $eanCode)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                })
                ->first();

            if ($concurrent) {
                return [
                    'product' => $concurrent,
                    'existed' => true,
                ];
            }

            throw $e;
        }
    }
}
