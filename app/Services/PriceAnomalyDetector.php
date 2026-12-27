<?php

namespace App\Services;

use App\Models\ProductsPricesStores;

class PriceAnomalyDetector
{
    public const MAX_SANE_PRICE = 10000000.0;
    public const MAX_MULTIPLIER = 2.5;
    public const MIN_MULTIPLIER = 0.3;
    public const CONSENSUS_TOLERANCE = 0.15;
    public const CONSENSUS_WINDOW_DAYS = 14;

    /**
     * Evaluate whether an incoming price is valid or an anomalous outlier,
     * checking community consensus (>= 2 distinct users within ±15% in 14 days).
     *
     * @return array{status: string, reason: ?string, consensus_ids: list<int>}
     */
    public function evaluate(
        int $storeId,
        int $productId,
        float $price,
        int $userId,
        ?ProductsPricesStores $activeStorePrice = null
    ): array {
        if ($price <= 0 || $price > self::MAX_SANE_PRICE) {
            return [
                'status' => ProductsPricesStores::STATUS_FLAGGED_OUTLIER,
                'reason' => 'price_out_of_sanity_bounds',
                'consensus_ids' => [],
            ];
        }

        $reference = $this->resolveReferencePrice($storeId, $productId, $activeStorePrice);
        if ($reference === null || $reference <= 0) {
            return [
                'status' => ProductsPricesStores::STATUS_VALID,
                'reason' => null,
                'consensus_ids' => [],
            ];
        }

        $isTooHigh = $price > ($reference * self::MAX_MULTIPLIER);
        $isTooLow = $price < ($reference * self::MIN_MULTIPLIER);

        if (!$isTooHigh && !$isTooLow) {
            return [
                'status' => ProductsPricesStores::STATUS_VALID,
                'reason' => null,
                'consensus_ids' => [],
            ];
        }

        // Check community consensus: another distinct user flagged a concordant price within ±15% in last 14 days
        $since = now()->subDays(self::CONSENSUS_WINDOW_DAYS);
        $recentFlagged = ProductsPricesStores::query()
            ->where('store_id', $storeId)
            ->where('product_id', $productId)
            ->where('validation_status', ProductsPricesStores::STATUS_FLAGGED_OUTLIER)
            ->where('user_id', '!=', $userId)
            ->where('created_at', '>=', $since)
            ->get();

        $consensusIds = [];
        foreach ($recentFlagged as $candidate) {
            $candidatePrice = (float) $candidate->price;
            $maxPrice = max($candidatePrice, $price);
            if ($maxPrice > 0 && (abs($candidatePrice - $price) / $maxPrice) <= self::CONSENSUS_TOLERANCE) {
                $consensusIds[] = (int) $candidate->id;
            }
        }

        if (!empty($consensusIds)) {
            return [
                'status' => ProductsPricesStores::STATUS_VALID,
                'reason' => null,
                'consensus_ids' => $consensusIds,
            ];
        }

        return [
            'status' => ProductsPricesStores::STATUS_FLAGGED_OUTLIER,
            'reason' => $isTooHigh ? 'outlier_too_high' : 'outlier_too_low',
            'consensus_ids' => [],
        ];
    }

    private function resolveReferencePrice(
        int $storeId,
        int $productId,
        ?ProductsPricesStores $activeStorePrice
    ): ?float {
        if ($activeStorePrice !== null && (float) $activeStorePrice->price > 0) {
            return (float) $activeStorePrice->price;
        }

        $otherStorePrices = ProductsPricesStores::query()
            ->activeValid()
            ->where('product_id', $productId)
            ->where('store_id', '!=', $storeId)
            ->pluck('price')
            ->map(fn ($p) => (float) $p)
            ->filter(fn ($p) => $p > 0)
            ->sort()
            ->values()
            ->all();

        $count = count($otherStorePrices);
        if ($count < 2) {
            return null;
        }

        $mid = intdiv($count, 2);
        if ($count % 2 === 1) {
            return $otherStorePrices[$mid];
        }

        return ($otherStorePrices[$mid - 1] + $otherStorePrices[$mid]) / 2.0;
    }
}
