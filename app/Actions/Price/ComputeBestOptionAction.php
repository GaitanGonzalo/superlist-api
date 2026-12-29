<?php

namespace App\Actions\Price;

use App\Models\Products;
use App\Models\ProductsPricesStores;
use App\Models\ShoppingListItem;
use App\Models\Stores;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ComputeBestOptionAction
{
    public const STALE_THRESHOLD_DAYS = 90;

    private const STOPWORDS = [
        'DE', 'DEL', 'LA', 'LAS', 'EL', 'LOS', 'CON', 'SIN', 'EN',
        'POR', 'PARA', 'AL', 'Y', 'E', 'O', 'X', 'UN', 'UNA', 'PAQ', 'PACK',
    ];

    /**
     * Compute ranked store comparisons using latest immutable prices from products_prices_stores,
     * including stale price detection (> 90 days), 2-level substitute matching, and decimal/unit subtotals.
     *
     * @param User $user
     * @param array<int, array{product_id: int|null, quantity?: int|float|string|null, unit?: string|null}> $items
     * @param bool $onlyMine
     * @param bool $includeStale
     * @return array<string, mixed>
     */
    public function execute(
        User $user,
        array $items,
        bool $onlyMine = false,
        bool $includeStale = true
    ): array {
        $totalItems = count($items);
        $requestedLines = [];

        foreach ($items as $item) {
            $pid = isset($item['product_id']) ? (int) $item['product_id'] : 0;
            $qty = isset($item['quantity']) && is_numeric($item['quantity']) && (float) $item['quantity'] > 0
                ? (float) $item['quantity']
                : 1.0;
            $rawUnit = strtolower(trim((string) ($item['unit'] ?? ShoppingListItem::UNIT_UNITS)));
            $unit = in_array($rawUnit, ShoppingListItem::ALLOWED_UNITS, true)
                ? $rawUnit
                : ShoppingListItem::UNIT_UNITS;

            if ($pid > 0) {
                $key = "{$pid}:{$unit}";
                if (!isset($requestedLines[$key])) {
                    $requestedLines[$key] = [
                        'product_id' => $pid,
                        'quantity' => $qty,
                        'unit' => $unit,
                    ];
                } else {
                    $requestedLines[$key]['quantity'] = round($requestedLines[$key]['quantity'] + $qty, 3);
                }
            }
        }

        $catalogedItems = count($requestedLines);
        if ($catalogedItems === 0) {
            return [
                'scope' => $onlyMine ? 'only_mine' : 'location',
                'include_stale' => $includeStale,
                'total_items' => $totalItems,
                'cataloged_items' => 0,
                'options' => [],
            ];
        }

        $requestedProductIds = array_values(array_unique(array_column($requestedLines, 'product_id')));

        /** @var Collection<int, Products> $requestedProducts */
        $requestedProducts = Products::query()
            ->whereIn('id', $requestedProductIds)
            ->get(['id', 'name', 'ean_code', 'subrubro_id', 'rubro_id', 'weight', 'um'])
            ->keyBy('id');

        // Build candidate product pool (exact + taxonomy + token-similar) to avoid N+1 queries
        $candidateProductIds = $this->resolveCandidateProductIds($requestedProductIds, $requestedProducts);

        $now = now();
        $staleCutoff = $now->copy()->subDays(self::STALE_THRESHOLD_DAYS);

        $scope = $onlyMine ? 'only_mine' : 'all';
        $allowedStoreIds = null;

        if (!$onlyMine) {
            if (!empty($user->location_id)) {
                $locationStoreIds = Stores::query()
                    ->where('location_id', $user->location_id)
                    ->whereIn('id', function ($q) use ($candidateProductIds, $includeStale, $staleCutoff) {
                        $q->select('store_id')
                            ->from('products_prices_stores')
                            ->where('is_active', true)
                            ->where('validation_status', ProductsPricesStores::STATUS_VALID)
                            ->whereIn('product_id', $candidateProductIds);
                        if (!$includeStale) {
                            $q->where('recorded_at', '>=', $staleCutoff);
                        }
                        $q->distinct();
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
                    ->whereIn('id', function ($q) use ($candidateProductIds, $includeStale, $staleCutoff) {
                        $q->select('store_id')
                            ->from('products_prices_stores')
                            ->where('is_active', true)
                            ->where('validation_status', ProductsPricesStores::STATUS_VALID)
                            ->whereIn('product_id', $candidateProductIds);
                        if (!$includeStale) {
                            $q->where('recorded_at', '>=', $staleCutoff);
                        }
                        $q->distinct();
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
            $latestQuery = ProductsPricesStores::query()
                ->selectRaw('MAX(id) as max_id')
                ->where('user_id', $user->id)
                ->where('validation_status', ProductsPricesStores::STATUS_VALID)
                ->whereIn('product_id', $candidateProductIds);

            if (!$includeStale) {
                $latestQuery->where('recorded_at', '>=', $staleCutoff);
            }

            $latestIds = $latestQuery
                ->groupBy('store_id', 'product_id')
                ->pluck('max_id')
                ->all();

            if (empty($latestIds)) {
                return [
                    'scope' => $scope,
                    'include_stale' => $includeStale,
                    'total_items' => $totalItems,
                    'cataloged_items' => $catalogedItems,
                    'options' => [],
                ];
            }

            $latestRows = ProductsPricesStores::query()
                ->whereIn('id', $latestIds)
                ->with([
                    'store:id,uuid,name,address,location_id,state_id',
                    'product:id,name,ean_code,subrubro_id,rubro_id,weight,um',
                ])
                ->get();
        } else {
            $activeQuery = ProductsPricesStores::query()
                ->activeValid()
                ->whereIn('product_id', $candidateProductIds)
                ->with([
                    'store:id,uuid,name,address,location_id,state_id',
                    'product:id,name,ean_code,subrubro_id,rubro_id,weight,um',
                ]);

            if (!$includeStale) {
                $activeQuery->where('recorded_at', '>=', $staleCutoff);
            }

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
                    'include_stale' => $includeStale,
                    'total_items' => $totalItems,
                    'cataloged_items' => $catalogedItems,
                    'options' => [],
                ];
            }
        }

        $byStore = $latestRows->groupBy('store_id');
        $options = [];
        $requestedIdSet = array_flip($requestedProductIds);

        foreach ($byStore as $storeId => $rows) {
            $store = $rows->first()?->store;
            if (!$store) {
                continue;
            }

            $rowsByProductId = $rows->keyBy('product_id');
            $estimatedTotal = 0.0;
            $exactMatchedCount = 0;
            $substituteCount = 0;
            $staleCount = 0;
            $lastPriceAt = null;
            $itemBreakdowns = [];
            $usedSubstituteProductIds = [];

            foreach ($requestedLines as $line) {
                $pid = (int) $line['product_id'];
                $qty = (float) $line['quantity'];
                $unit = (string) $line['unit'];
                /** @var Products|null $requestedProduct */
                $requestedProduct = $requestedProducts->get($pid);

                $matchedRow = $rowsByProductId->get($pid);
                $matchLevel = 'exact';
                $isSubstitute = false;

                if ($matchedRow === null && $requestedProduct !== null) {
                    $subMatch = $this->findSubstituteRow(
                        $requestedProduct,
                        $rows,
                        $requestedIdSet,
                        $usedSubstituteProductIds
                    );
                    if ($subMatch !== null) {
                        $matchedRow = $subMatch['row'];
                        $matchLevel = $subMatch['level'];
                        $isSubstitute = true;
                        $usedSubstituteProductIds[(int) $matchedRow->product_id] = true;
                    }
                }

                if ($matchedRow === null) {
                    continue;
                }

                $unitPrice = (float) $matchedRow->price;
                $subtotal = $this->computeSubtotal($unitPrice, $qty, $unit);
                $estimatedTotal += $subtotal;

                if ($isSubstitute) {
                    $substituteCount++;
                } else {
                    $exactMatchedCount++;
                }

                $effectiveDate = $matchedRow->recorded_at ?? $matchedRow->created_at;
                $effectiveCarbon = $effectiveDate instanceof Carbon
                    ? $effectiveDate
                    : ($effectiveDate !== null ? Carbon::parse($effectiveDate) : null);

                $ageDays = $effectiveCarbon !== null
                    ? max(0, (int) $effectiveCarbon->diffInDays($now))
                    : 0;
                $isStale = $ageDays > self::STALE_THRESHOLD_DAYS;
                if ($isStale) {
                    $staleCount++;
                }

                if ($effectiveCarbon !== null && ($lastPriceAt === null || $effectiveCarbon->greaterThan($lastPriceAt))) {
                    $lastPriceAt = $effectiveCarbon;
                }

                $matchedProductName = $matchedRow->product?->name ?? '';
                $requestedProductName = $requestedProduct?->name ?? $matchedProductName;

                $itemBreakdowns[] = [
                    'product_id' => (int) $matchedRow->product_id,
                    'product_name' => $matchedProductName,
                    'requested_product_id' => $pid,
                    'requested_product_name' => $requestedProductName,
                    'substitute_product_id' => $isSubstitute ? (int) $matchedRow->product_id : null,
                    'substitute_product_name' => $isSubstitute ? $matchedProductName : null,
                    'is_substitute' => $isSubstitute,
                    'match_level' => $matchLevel,
                    'quantity' => $qty,
                    'unit' => $unit,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                    'recorded_at' => $effectiveCarbon?->toIso8601String(),
                    'age_days' => $ageDays,
                    'is_stale' => $isStale,
                ];
            }

            $matchedCount = $exactMatchedCount + $substituteCount;
            if ($matchedCount === 0) {
                continue;
            }

            $options[] = [
                'store_id' => (int) $store->id,
                'store_uuid' => $store->uuid,
                'store_name' => $store->name,
                'store_address' => $store->address,
                'estimated_total' => round($estimatedTotal, 2),
                'matched_count' => $matchedCount,
                'exact_matched_count' => $exactMatchedCount,
                'substitute_count' => $substituteCount,
                'stale_count' => $staleCount,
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
            if ($a['exact_matched_count'] !== $b['exact_matched_count']) {
                return $b['exact_matched_count'] <=> $a['exact_matched_count'];
            }
            if ($a['estimated_total'] !== $b['estimated_total']) {
                return $a['estimated_total'] <=> $b['estimated_total'];
            }
            return strcmp((string) $a['store_name'], (string) $b['store_name']);
        });

        return [
            'scope' => $scope,
            'include_stale' => $includeStale,
            'total_items' => $totalItems,
            'cataloged_items' => $catalogedItems,
            'options' => $options,
        ];
    }

    private function computeSubtotal(float $unitPrice, float $quantity, string $unit): float
    {
        if ($unit === ShoppingListItem::UNIT_G) {
            return round($unitPrice * ($quantity / 1000.0), 2);
        }

        return round($unitPrice * $quantity, 2);
    }

    /**
     * @param list<int> $requestedProductIds
     * @param Collection<int, Products> $requestedProducts
     * @return list<int>
     */
    private function resolveCandidateProductIds(array $requestedProductIds, Collection $requestedProducts): array
    {
        $subrubroIds = [];
        $rubroIds = [];
        $primaryTokens = [];

        foreach ($requestedProducts as $product) {
            if (!empty($product->subrubro_id)) {
                $subrubroIds[] = (int) $product->subrubro_id;
            }
            if ($product->rubro_id !== null && $product->rubro_id !== '') {
                $rubroIds[] = (string) $product->rubro_id;
            }
            $tokens = $this->extractMeaningfulTokens((string) $product->name);
            if (!empty($tokens)) {
                $primaryTokens[] = $tokens[0];
            }
        }

        $subrubroIds = array_values(array_unique($subrubroIds));
        $rubroIds = array_values(array_unique($rubroIds));
        $primaryTokens = array_values(array_unique($primaryTokens));

        if (empty($subrubroIds) && empty($rubroIds) && empty($primaryTokens)) {
            return $requestedProductIds;
        }

        $extraIds = Products::query()
            ->where(function ($q) {
                $q->where('deleted', 0)->orWhereNull('deleted');
            })
            ->where(function ($q) use ($subrubroIds, $rubroIds, $primaryTokens) {
                $applied = false;
                if (!empty($subrubroIds)) {
                    $q->whereIn('subrubro_id', $subrubroIds);
                    $applied = true;
                }
                if (!empty($rubroIds)) {
                    if ($applied) {
                        $q->orWhereIn('rubro_id', $rubroIds);
                    } else {
                        $q->whereIn('rubro_id', $rubroIds);
                        $applied = true;
                    }
                }
                foreach ($primaryTokens as $token) {
                    $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $token);
                    if ($applied) {
                        $q->orWhere('name', 'LIKE', "%{$escaped}%");
                    } else {
                        $q->where('name', 'LIKE', "%{$escaped}%");
                        $applied = true;
                    }
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_unique(array_merge($requestedProductIds, $extraIds)));
    }

    /**
     * Find best substitute price row in the same store using 2-level matching:
     * Level 1: same subrubro_id (or rubro_id if no subrubro_id) + weight/unit within +/-25%.
     * Level 2: meaningful product name tokens overlap (>= 2 shared tokens).
     *
     * @param Products $requested
     * @param Collection<int, ProductsPricesStores> $storeRows
     * @param array<int, int> $requestedIdSet
     * @param array<int, bool> $usedSubstituteProductIds
     * @return array{row: ProductsPricesStores, level: string}|null
     */
    private function findSubstituteRow(
        Products $requested,
        Collection $storeRows,
        array $requestedIdSet,
        array $usedSubstituteProductIds
    ): ?array {
        $eligibleCandidates = $storeRows->filter(function (ProductsPricesStores $row) use (
            $requested,
            $requestedIdSet,
            $usedSubstituteProductIds
        ) {
            $cid = (int) $row->product_id;
            if ($cid === (int) $requested->id) {
                return false;
            }
            if (isset($requestedIdSet[$cid]) || isset($usedSubstituteProductIds[$cid])) {
                return false;
            }
            return $row->product !== null;
        });

        if ($eligibleCandidates->isEmpty()) {
            return null;
        }

        // Level 1: Taxonomy (subrubro_id or rubro_id) + compatible weight/unit (+/-25%)
        $hasSubrubro = !empty($requested->subrubro_id);
        $hasRubro = $requested->rubro_id !== null && $requested->rubro_id !== '';

        if ($hasSubrubro || $hasRubro) {
            $taxonomyMatches = [];
            foreach ($eligibleCandidates as $row) {
                $cand = $row->product;
                $taxMatch = $hasSubrubro
                    ? ((int) $cand->subrubro_id === (int) $requested->subrubro_id)
                    : ((string) $cand->rubro_id === (string) $requested->rubro_id);

                if (!$taxMatch) {
                    continue;
                }

                $weightDiffRatio = $this->compareWeightAndUnit($requested, $cand);
                if ($weightDiffRatio === null) {
                    continue;
                }

                $taxonomyMatches[] = [
                    'row' => $row,
                    'weight_diff' => $weightDiffRatio,
                    'price' => (float) $row->price,
                ];
            }

            if (!empty($taxonomyMatches)) {
                usort($taxonomyMatches, function (array $a, array $b) {
                    if ($a['weight_diff'] !== $b['weight_diff']) {
                        return $a['weight_diff'] <=> $b['weight_diff'];
                    }
                    return $a['price'] <=> $b['price'];
                });

                return [
                    'row' => $taxonomyMatches[0]['row'],
                    'level' => 'substitute_taxonomy',
                ];
            }
        }

        // Level 2: Core product name tokens overlap
        $reqTokens = $this->extractMeaningfulTokens((string) $requested->name);
        if (empty($reqTokens)) {
            return null;
        }

        $tokenMatches = [];
        foreach ($eligibleCandidates as $row) {
            $cand = $row->product;
            $candTokens = $this->extractMeaningfulTokens((string) $cand->name);
            if (empty($candTokens)) {
                continue;
            }

            $shared = array_values(array_intersect($reqTokens, $candTokens));
            $sharedCount = count($shared);

            $qualifies = false;
            if ($sharedCount >= 2) {
                $qualifies = true;
            } elseif (
                count($reqTokens) === 1
                && strlen($reqTokens[0]) >= 4
                && $sharedCount === 1
                && ((string) $requested->rubro_id === (string) $cand->rubro_id)
            ) {
                $qualifies = true;
            }

            if (!$qualifies) {
                continue;
            }

            $unionCount = count(array_unique(array_merge($reqTokens, $candTokens)));
            $jaccard = $unionCount > 0 ? $sharedCount / $unionCount : 0.0;

            $tokenMatches[] = [
                'row' => $row,
                'shared_count' => $sharedCount,
                'jaccard' => $jaccard,
                'price' => (float) $row->price,
            ];
        }

        if (!empty($tokenMatches)) {
            usort($tokenMatches, function (array $a, array $b) {
                if ($a['shared_count'] !== $b['shared_count']) {
                    return $b['shared_count'] <=> $a['shared_count'];
                }
                if ($a['jaccard'] !== $b['jaccard']) {
                    return $b['jaccard'] <=> $a['jaccard'];
                }
                return $a['price'] <=> $b['price'];
            });

            return [
                'row' => $tokenMatches[0]['row'],
                'level' => 'substitute_tokens',
            ];
        }

        return null;
    }

    /**
     * Compare weight & unit compatibility within +/-25%.
     * Returns relative difference ratio [0..0.25] when compatible, 0.0 when weight info is absent, or null if incompatible.
     */
    private function compareWeightAndUnit(Products $requested, Products $candidate): ?float
    {
        $rWeight = is_numeric($requested->weight) ? (float) $requested->weight : 0.0;
        $cWeight = is_numeric($candidate->weight) ? (float) $candidate->weight : 0.0;

        if ($rWeight <= 0.0 || $cWeight <= 0.0) {
            return 0.0;
        }

        $rNorm = $this->normalizeWeightToBase($rWeight, $requested->um);
        $cNorm = $this->normalizeWeightToBase($cWeight, $candidate->um);

        if ($rNorm['family'] !== null && $cNorm['family'] !== null && $rNorm['family'] !== $cNorm['family']) {
            return null;
        }

        $baseR = $rNorm['value'];
        $baseC = $cNorm['value'];
        if ($baseR <= 0.0) {
            return 0.0;
        }

        $ratio = abs($baseC - $baseR) / $baseR;
        return $ratio <= 0.25 ? $ratio : null;
    }

    /**
     * @return array{family: string|null, value: float}
     */
    private function normalizeWeightToBase(float $weight, ?string $um): array
    {
        $clean = strtoupper(trim((string) ($um ?? '')));
        return match ($clean) {
            'KG', 'KGS', 'KILO', 'KILOS' => ['family' => 'mass', 'value' => $weight * 1000.0],
            'G', 'GR', 'GRS', 'GRAMO', 'GRAMOS' => ['family' => 'mass', 'value' => $weight],
            'L', 'LT', 'LTS', 'LITRO', 'LITROS' => ['family' => 'volume', 'value' => $weight * 1000.0],
            'ML', 'CC' => ['family' => 'volume', 'value' => $weight],
            'U', 'UN', 'UNI', 'UNID', 'UNIDAD', 'UNIDADES' => ['family' => 'unit', 'value' => $weight],
            default => ['family' => null, 'value' => $weight],
        };
    }

    /**
     * Extract meaningful uppercase tokens from a product name, removing accents, stopwords, and size/unit tokens.
     *
     * @return list<string>
     */
    private function extractMeaningfulTokens(string $name): array
    {
        $upper = mb_strtoupper($name, 'UTF-8');
        $ascii = strtr($upper, [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
        ]);
        $parts = preg_split('/[^A-Z0-9]+/', $ascii) ?: [];
        $tokens = [];

        foreach ($parts as $part) {
            if ($part === '' || strlen($part) < 2) {
                continue;
            }
            if (in_array($part, self::STOPWORDS, true)) {
                continue;
            }
            // Skip pure numbers or numeric+unit tokens like 170G, 1L, 500ML, 250
            if (preg_match('/^\d+(?:\.\d+)?(?:G|GR|GRS|KG|ML|CC|L|LT|LTS|U|UN|UNID|CM|MM|M)?$/', $part)) {
                continue;
            }
            $tokens[] = $part;
        }

        return array_values(array_unique($tokens));
    }
}
