<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFeatureRequest;
use App\Http\Requests\Admin\UpdateFeatureRequest;
use App\Http\Resources\Control\ControlFeatureResource;
use App\Models\Feature;
use App\Services\Control\ControlAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeatureCatalogController extends Controller
{
    public function __construct(
        private readonly ControlAuditService $auditService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Feature::query()->with('menuGroup')->orderBy('menu_order')->orderBy('key');

        if ($request->has('is_menu')) {
            $query->where('is_menu', filter_var($request->query('is_menu'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }

        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $term = '%' . trim((string) $request->query('search')) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('key', 'like', $term)
                    ->orWhere('name', 'like', $term)
                    ->orWhere('description', 'like', $term);
            });
        }

        $features = $query->get();

        return response()->json([
            'success' => true,
            'message' => 'Catálogo de features obtenido correctamente.',
            'data' => ControlFeatureResource::collection($features)->resolve(),
        ]);
    }

    public function store(StoreFeatureRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $feature = Feature::create([
            'key' => $validated['key'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'category' => $validated['category'] ?? null,
            'default_enabled' => (bool) ($validated['default_enabled'] ?? false),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'is_menu' => (bool) ($validated['is_menu'] ?? false),
            'menu_route' => $validated['menu_route'] ?? null,
            'menu_icon' => $validated['menu_icon'] ?? null,
            'menu_group_id' => $validated['menu_group_id'] ?? null,
            'menu_order' => (int) ($validated['menu_order'] ?? 0),
            'required_permission' => $validated['required_permission'] ?? null,
        ]);
        $feature->load('menuGroup');

        $actor = $request->user()?->email ?? ('user:' . $request->user()?->id);
        $this->auditService->record(
            actor: (string) $actor,
            action: 'admin.feature.create',
            targetType: 'feature',
            targetId: $feature->key,
            reason: 'Admin catalog creation',
            ipAddress: $request->ip(),
            metadata: ['feature_id' => $feature->id, 'default_enabled' => $feature->default_enabled],
        );

        return response()->json([
            'success' => true,
            'message' => 'Feature creada correctamente.',
            'data' => (new ControlFeatureResource($feature))->resolve(),
        ], 201);
    }

    public function update(UpdateFeatureRequest $request, string $featureKey): JsonResponse
    {
        $feature = $this->findFeature($featureKey);

        if (!$feature) {
            return response()->json([
                'success' => false,
                'message' => 'Feature no encontrada.',
                'errors' => [
                    'error' => 'Not Found',
                    'statusCode' => 404,
                ],
            ], 404);
        }

        $validated = $request->validated();
        $feature->fill($validated);
        $feature->save();
        $feature->load('menuGroup');

        $actor = $request->user()?->email ?? ('user:' . $request->user()?->id);
        $this->auditService->record(
            actor: (string) $actor,
            action: 'admin.feature.update',
            targetType: 'feature',
            targetId: $feature->key,
            reason: 'Admin catalog update',
            ipAddress: $request->ip(),
            metadata: $validated,
        );

        return response()->json([
            'success' => true,
            'message' => 'Feature actualizada correctamente.',
            'data' => (new ControlFeatureResource($feature))->resolve(),
        ]);
    }

    public function toggle(Request $request, string $featureKey): JsonResponse
    {
        $feature = $this->findFeature($featureKey);

        if (!$feature) {
            return response()->json([
                'success' => false,
                'message' => 'Feature no encontrada.',
                'errors' => [
                    'error' => 'Not Found',
                    'statusCode' => 404,
                ],
            ], 404);
        }

        $validated = $request->validate([
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $newState = array_key_exists('is_active', $validated)
            ? (bool) $validated['is_active']
            : !$feature->is_active;

        $feature->is_active = $newState;
        $feature->save();

        $actor = $request->user()?->email ?? ('user:' . $request->user()?->id);
        $this->auditService->record(
            actor: (string) $actor,
            action: 'admin.feature.toggle',
            targetType: 'feature',
            targetId: $feature->key,
            reason: 'Admin catalog toggle',
            ipAddress: $request->ip(),
            metadata: ['is_active' => $newState],
        );

        return response()->json([
            'success' => true,
            'message' => 'Estado de la feature actualizado correctamente.',
            'data' => (new ControlFeatureResource($feature))->resolve(),
        ]);
    }

    private function findFeature(string $featureKey): ?Feature
    {
        $query = Feature::query()->where('key', $featureKey);
        if (ctype_digit($featureKey)) {
            $query->orWhere('id', (int) $featureKey);
        }

        return $query->first();
    }
}
