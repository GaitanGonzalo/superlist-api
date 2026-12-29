<?php

namespace App\Actions\Price;

use App\Models\ProductsPricesStores;
use App\Models\Stores;
use App\Services\PriceAnomalyDetector;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RegisterPriceAction
{
    private PriceAnomalyDetector $anomalyDetector;

    public function __construct(?PriceAnomalyDetector $anomalyDetector = null)
    {
        $this->anomalyDetector = $anomalyDetector ?? new PriceAnomalyDetector();
    }

    /**
     * Register product prices at a store enforcing:
     * - Single active valid price per (store_id, product_id)
     * - Immutable historical records (older active rows transition to is_active = false)
     * - Outlier detection with community consensus promotion
     *
     * @param int $userId
     * @param string|int|null $storeIdInput
     * @param array<int, array<string, mixed>> $productList
     * @return array{accepted: int, flagged: int, skipped: int}
     */
    public function execute(int $userId, $storeIdInput, array $productList): array
    {
        $summary = ['accepted' => 0, 'flagged' => 0, 'skipped' => 0];

        if (empty($storeIdInput) || empty($productList)) {
            return $summary;
        }

        $store = Stores::where('id', $storeIdInput)
            ->orWhere('uuid', $storeIdInput)
            ->first();

        if (!$store) {
            Log::warning("RegisterPriceAction: Store not found for input '{$storeIdInput}'. Price logging skipped.");
            return $summary;
        }

        $storeId = (int) $store->id;

        $itemsWithPrices = array_filter($productList, function ($item) {
            return !empty($item['product_id']) && isset($item['price']) && (float) $item['price'] > 0;
        });

        if (empty($itemsWithPrices)) {
            return $summary;
        }

        foreach ($itemsWithPrices as $item) {
            $productId = (int) $item['product_id'];
            $price = round((float) $item['price'], 2);
            $recordedAt = $this->parseRecordedAt($item['recorded_at'] ?? null);

            $outcome = $this->recordSingle($userId, $storeId, $productId, $price, $recordedAt);
            $summary[$outcome]++;
        }

        return $summary;
    }

    /**
     * Process a batch of price reports across multiple stores.
     *
     * @param int $userId
     * @param array<int, array<string, mixed>> $reports
     * @return array{accepted: int, flagged: int, skipped: int}
     */
    public function executeBatch(int $userId, array $reports): array
    {
        $totals = ['accepted' => 0, 'flagged' => 0, 'skipped' => 0];
        $grouped = [];

        foreach ($reports as $report) {
            $storeKey = isset($report['store_id']) ? (string) $report['store_id'] : '';
            if ($storeKey === '') {
                $totals['skipped']++;
                continue;
            }
            $grouped[$storeKey][] = $report;
        }

        foreach ($grouped as $storeIdInput => $storeReports) {
            $res = $this->execute($userId, $storeIdInput, $storeReports);
            $totals['accepted'] += $res['accepted'];
            $totals['flagged'] += $res['flagged'];
            $totals['skipped'] += $res['skipped'];
        }

        return $totals;
    }

    private function recordSingle(
        int $userId,
        int $storeId,
        int $productId,
        float $price,
        Carbon $recordedAt
    ): string {
        return DB::transaction(function () use ($userId, $storeId, $productId, $price, $recordedAt): string {
            // Idempotency guard for batch retries
            $exactDuplicate = ProductsPricesStores::query()
                ->where('store_id', $storeId)
                ->where('product_id', $productId)
                ->where('price', $price)
                ->where('recorded_at', $recordedAt->toDateTimeString())
                ->exists();

            if ($exactDuplicate) {
                return 'skipped';
            }

            $activePrice = ProductsPricesStores::query()
                ->activeValid()
                ->where('store_id', $storeId)
                ->where('product_id', $productId)
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->first();

            $activeDate = $activePrice?->recorded_at ?? $activePrice?->created_at;

            // Skip unchanged active price for same or newer observation
            if (
                $activePrice !== null &&
                abs((float) $activePrice->price - $price) < 0.005 &&
                ($activeDate === null || $recordedAt->greaterThanOrEqualTo($activeDate))
            ) {
                return 'skipped';
            }

            $evaluation = $this->anomalyDetector->evaluate(
                $storeId,
                $productId,
                $price,
                $userId,
                $activePrice
            );

            if ($evaluation['status'] === ProductsPricesStores::STATUS_FLAGGED_OUTLIER) {
                ProductsPricesStores::create([
                    'user_id' => $userId,
                    'store_id' => $storeId,
                    'product_id' => $productId,
                    'price' => $price,
                    'is_active' => false,
                    'recorded_at' => $recordedAt,
                    'validation_status' => ProductsPricesStores::STATUS_FLAGGED_OUTLIER,
                    'anomaly_reason' => $evaluation['reason'],
                ]);

                return 'flagged';
            }

            // Promote any consensus-matching flagged records to valid (inactive)
            if (!empty($evaluation['consensus_ids'])) {
                ProductsPricesStores::query()
                    ->whereIn('id', $evaluation['consensus_ids'])
                    ->update([
                        'validation_status' => ProductsPricesStores::STATUS_VALID,
                        'anomaly_reason' => null,
                    ]);
            }

            $shouldBeActive = $activePrice === null || $activeDate === null || $recordedAt->greaterThanOrEqualTo($activeDate);

            if ($shouldBeActive) {
                ProductsPricesStores::query()
                    ->where('store_id', $storeId)
                    ->where('product_id', $productId)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);
            }

            ProductsPricesStores::create([
                'user_id' => $userId,
                'store_id' => $storeId,
                'product_id' => $productId,
                'price' => $price,
                'is_active' => $shouldBeActive,
                'recorded_at' => $recordedAt,
                'validation_status' => ProductsPricesStores::STATUS_VALID,
                'anomaly_reason' => null,
            ]);

            return 'accepted';
        });
    }

    /**
     * Record a direct audit/corrected price append-only without mutating prior historical rows.
     * Bypasses automatic outlier flagging so authorized auditors/admins can correct erroneous prices.
     *
     * @param int $userId
     * @param string|int $storeIdInput
     * @param int $productId
     * @param float $price
     * @param mixed $recordedAtInput
     * @return ProductsPricesStores|null
     */
    public function recordDirectAuditPrice(
        int $userId,
        $storeIdInput,
        int $productId,
        float $price,
        mixed $recordedAtInput = null
    ): ?ProductsPricesStores {
        $store = Stores::where('id', $storeIdInput)
            ->orWhere('uuid', $storeIdInput)
            ->first();

        if (!$store) {
            return null;
        }

        $storeId = (int) $store->id;
        $roundedPrice = round($price, 2);
        $recordedAt = $this->parseRecordedAt($recordedAtInput);

        return DB::transaction(function () use ($userId, $storeId, $productId, $roundedPrice, $recordedAt): ProductsPricesStores {
            $activePrice = ProductsPricesStores::query()
                ->activeValid()
                ->where('store_id', $storeId)
                ->where('product_id', $productId)
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->first();

            $activeDate = $activePrice?->recorded_at ?? $activePrice?->created_at;
            $shouldBeActive = $activePrice === null || $activeDate === null || $recordedAt->greaterThanOrEqualTo($activeDate);

            if ($shouldBeActive) {
                ProductsPricesStores::query()
                    ->where('store_id', $storeId)
                    ->where('product_id', $productId)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);
            }

            return ProductsPricesStores::create([
                'user_id' => $userId,
                'store_id' => $storeId,
                'product_id' => $productId,
                'price' => $roundedPrice,
                'is_active' => $shouldBeActive,
                'recorded_at' => $recordedAt,
                'validation_status' => ProductsPricesStores::STATUS_VALID,
                'anomaly_reason' => null,
            ]);
        });
    }

    private function parseRecordedAt(mixed $value): Carbon
    {
        if (!empty($value)) {
            try {
                return Carbon::parse((string) $value);
            } catch (\Throwable) {
                // Fallback to now()
            }
        }

        return now();
    }
}
