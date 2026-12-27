<?php

namespace App\Http\Controllers\Control;

use App\Actions\Control\UpsertUserFeatureAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Control\ToggleSubjectFeatureRequest;
use App\Http\Resources\Control\ControlFeatureResource;
use App\Http\Resources\Control\ControlSubjectResource;
use App\Models\Feature;
use App\Models\User;
use App\Services\Control\FeatureFlagService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

class FeatureControlController extends Controller
{
    public function __construct(
        private readonly FeatureFlagService $featureFlagService,
        private readonly UpsertUserFeatureAction $upsertUserFeatureAction,
    ) {}

    public function catalog(): JsonResponse
    {
        $features = Feature::query()->with('menuGroup')->orderBy('key')->get();

        return response()->json([
            'success' => true,
            'message' => 'Catálogo de features obtenido correctamente.',
            'data' => ControlFeatureResource::collection($features)->resolve(),
        ]);
    }

    public function subjectFeatures(int $subjectId): JsonResponse
    {
        $user = User::query()->with('latestSubscription')->find($subjectId);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Sujeto no encontrado.',
                'errors' => [
                    'error' => 'Not Found',
                    'statusCode' => 404,
                ],
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Features del sujeto obtenidas correctamente.',
            'data' => [
                'subject' => (new ControlSubjectResource($user))->resolve(),
                'features' => $this->featureFlagService->evaluateAllForUser($user),
            ],
        ]);
    }

    public function toggleSubjectFeature(
        ToggleSubjectFeatureRequest $request,
        int $subjectId,
        string $featureKey,
    ): JsonResponse {
        $validated = $request->validated();
        $actor = (string) $request->attributes->get('control_actor', 'control-panel');

        try {
            $result = $this->upsertUserFeatureAction->execute(
                subjectId: $subjectId,
                featureKey: $featureKey,
                enabled: (bool) $validated['enabled'],
                expiresAt: $validated['expires_at'] ?? null,
                reason: (string) $validated['reason'],
                actor: $actor,
                ipAddress: $request->ip(),
                groupOverrideMode: $validated['group_override_mode'] ?? null,
                menuGroupId: array_key_exists('menu_group_id', $validated)
                    ? ($validated['menu_group_id'] !== null ? (int) $validated['menu_group_id'] : null)
                    : null,
                menuOrder: array_key_exists('menu_order', $validated)
                    ? ($validated['menu_order'] !== null ? (int) $validated['menu_order'] : null)
                    : null,
                menuGroupKey: $validated['menu_group_key'] ?? null,
            );
        } catch (ModelNotFoundException $e) {
            $isFeature = $e->getModel() === Feature::class;

            return response()->json([
                'success' => false,
                'message' => $isFeature ? 'Feature no encontrada en el catálogo.' : 'Sujeto no encontrado.',
                'errors' => [
                    'error' => 'Not Found',
                    'statusCode' => 404,
                ],
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Feature del sujeto actualizada correctamente.',
            'data' => $result,
        ]);
    }
}
