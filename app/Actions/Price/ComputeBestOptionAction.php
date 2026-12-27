<?php

namespace App\Actions\Price;

use App\Models\ProductsPricesStores;
use App\Models\Stores;
use App\Models\User;

class ComputeBestOptionAction
{
    /**
     * Compute ranked store comparisons using latest immutable prices from products_prices_stores.
     *
     * @param User $user
     * @param array<int, array{product_id: int|null, quantity: int}> $items
     * @param bool $onlyMine
     * @return array<string, mixed>
     */
    public function execute(User $user, array $items, bool $onlyMine = false): array
    {
        $totalItems = count($items);
        $qtyByProduct = [];

        foreach ($items as $item) {
            $pid = isset($item['product_id']) ? (int) $item['product_id'] : 0;
            $qty = isset($item['quantity']) && (int) $item['quantity'] > 0 ? (int) $item['quantity'] : 1;
            if ($pid > 0) {
                $qtyByProduct[$pid] = ($qtyByProduct[$pid] ?? 0) + $qty;
            }
        }

        $catalogedItems = count($qtyByProduct);
        if ($catalogedItems === 0) {
            return [
                'scope' => $onlyMine ? 'only_mine' : 'location',
                'total_items' => $totalItems,
                'cataloged_items' => 0,
                'options' => [],
            ];
        }

        $productIds = array_keys($qtyByProduct);
        $scope = $onlyMine ? 'only_mine' : 'all';
        $allowedStoreIds = null;

        if (!$onlyMine) {
            if (!empty($user->location_id)) {
                $locationStoreIds = Stores::query()
                    ->where('location_id', $user->location_id)
                    ->whereIn('id', function ($q) use ($productIds) {
                        $q->select('store_id')
                            ->from('products_prices_stores')
                            ->where('is_active', true)
                            ->where('validation_status', ProductsPricesStores::STATUS_VALID)
                            ->whereIn('product_id', $productIds)
                            ->distinct();
                    })
                    ->pluck('id')
                    ->all();

                if (!empty($locationStoreIds)) {
                    $allowedStoreIds = $locationStoreIds;
                    $scope = 'location';
                }
            }

            if ($allowedStoreIds === null && !empty($user->state_id)) {
                $stateStoreIds = Stores::query()
                    ->where('state_id', $user->state_id)
                    ->whereIn('id', function ($q) use ($productIds) {
                        $q->select('store_id')
                            ->from('products_prices_stores')
                            ->where('is_active', true)
                            ->where('validation_status', ProductsPricesStores::STATUS_VALID)
                            ->whereIn('product_id', $productIds)
                            ->distinct();
                    })
                    ->pluck('id')
                    ->all();

                if (!empty($stateStoreIds)) {
                    $allowedStoreIds = $stateStoreIds;
                    $scope = 'state';
                }
            }
        }

        if ($onlyMine) {
            $latestIds = ProductsPricesStores::query()
                ->selectRaw('MAX(id) as max_id')
                ->where('user_id', $user->id)
                ->where('validation_status', ProductsPricesStores::STATUS_VALID)
                ->whereIn('product_id', $productIds)
                ->groupBy('store_id', 'product_id')
                ->pluck('max_id')
                ->all();

            if (empty($latestIds)) {
                return [
                    'scope' => $scope,
                    'total_items' => $totalItems,
                    'cataloged_items' => $catalogedItems,
                    'options' => [],
                ];
            }

            $latestRows = ProductsPricesStores::query()
                ->whereIn('id', $latestIds)
                ->with([
                    'store:id,uuid,name,address,location_id,state_id',
                    'product:id,name,ean_code',
                ])
                ->get();
        } else {
            $activeQuery = ProductsPricesStores::query()
                ->activeValid()
                ->whereIn('product_id', $productIds)
                ->with([
                    'store:id,uuid,name,address,location_id,state_id',
                    'product:id,name,ean_code',
                ]);

            if ($allowedStoreIds !== null) {
                $activeQuery->whereIn('store_id', $allowedStoreIds);
            }

            $latestRows = $activeQuery
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->get()
                ->unique(fn ($row) => $row->store_id . ':' . $row->product_id)
                ->values();

            if ($latestRows->isEmpty()) {
                return [
                    'scope' => $scope,
                    'total_items' => $totalItems,
                    'cataloged_items' => $catalogedItems,
                    'options' => [],
                ];
            }
        }

        $byStore = $latestRows->groupBy('store_id');
        $options = [];

        foreach ($byStore as $storeId => $rows) {
            $store = $rows->first()?->store;
            if (!$store) {
                continue;
            }

            $estimatedTotal = 0.0;
            $matchedCount = 0;
            $lastPriceAt = null;
            $itemBreakdowns = [];

            foreach ($rows as $row) {
                $pid = (int) $row->product_id;
                $qty = $qtyByProduct[$pid] ?? 1;
                $unitPrice = (float) $row->price;
                $subtotal = round($unitPrice * $qty, 2);

                $estimatedTotal += $subtotal;
                $matchedCount++;

                $effectiveDate = $row->recorded_at ?? $row->created_at;
                if ($effectiveDate !== null && ($lastPriceAt === null || $effectiveDate->greaterThan($lastPriceAt))) {
                    $lastPriceAt = $effectiveDate;
                }

                $itemBreakdowns[] = [
                    'product_id' => $pid,
                    'product_name' => $row->product?->name ?? '',
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                    'recorded_at' => $effectiveDate?->toIso8601String(),
                ];
            }

            $options[] = [
                'store_id' => (int) $store->id,
                'store_uuid' => $store->uuid,
                'store_name' => $store->name,
                'store_address' => $store->address,
                'estimated_total' => round($estimatedTotal, 2),
                'matched_count' => $matchedCount,
                'total_items' => $totalItems,
                'cataloged_items' => $catalogedItems,
                'is_complete' => $totalItems > 0 && $matchedCount === $totalItems,
                'last_price_at' => $lastPriceAt?->toIso8601String(),
                'items' => $itemBreakdowns,
            ];
        }

        usort($options, function (array $a, array $b) {
            if ($a['is_complete'] !== $b['is_complete']) {
                return $a['is_complete'] ? -1 : 1;
            }
            if ($a['matched_count'] !== $b['matched_count']) {
                return $b['matched_count'] <=> $a['matched_count'];
            }
            if ($a['estimated_total'] !== $b['estimated_total']) {
                return $a['estimated_total'] <=> $b['estimated_total'];
            }
            return strcmp((string) $a['store_name'], (string) $b['store_name']);
        });

        return [
            'scope' => $scope,
            'total_items' => $totalItems,
            'cataloged_items' => $catalogedItems,
            'options' => $options,
        ];
    }
}
