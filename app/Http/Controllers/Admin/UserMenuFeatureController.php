<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Control\UpsertUserFeatureAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpsertUserMenuFeatureRequest;
use App\Http\Resources\Control\ControlSubjectResource;
use App\Http\Resources\Menu\MenuGroupResource;
use App\Models\Feature;
use App\Models\MenuGroup;
use App\Models\User;
use App\Models\UserFeature;
use App\Services\Control\FeatureFlagService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

class UserMenuFeatureController extends Controller
{
    public function __construct(
        private readonly FeatureFlagService $featureFlagService,
        private readonly UpsertUserFeatureAction $upsertUserFeatureAction,
    ) {}

    public function index(int $userId): JsonResponse
    {
        $user = User::query()->with('role.permissions')->find($userId);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Usuario no encontrado.',
                'errors' => ['error' => 'Not Found', 'statusCode' => 404],
            ], 404);
        }

        $groups = MenuGroup::query()->orderBy('sort_order')->orderBy('id')->get();
        $features = $this->featureFlagService->evaluateAllForUser($user, null, true);

        return response()->json([
            'success' => true,
            'message' => 'Configuración de menús del usuario obtenida correctamente.',
            'data' => [
                'user' => (new ControlSubjectResource($user))->resolve(),
                'menu_groups' => MenuGroupResource::collection($groups)->resolve(),
                'features' => $features,
            ],
        ]);
    }

    public function upsert(UpsertUserMenuFeatureRequest $request, int $userId, string $featureKey): JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user()?->email ?? ('user:' . $request->user()?->id);

        try {
            $result = $this->upsertUserFeatureAction->execute(
                subjectId: $userId,
                featureKey: $featureKey,
                enabled: (bool) $validated['enabled'],
                expiresAt: $validated['expires_at'] ?? null,
                reason: (string) ($validated['reason'] ?? 'Admin menu override'),
                actor: (string) $actor,
                ipAddress: $request->ip(),
                groupOverrideMode: $validated['group_override_mode'] ?? UserFeature::GROUP_OVERRIDE_INHERIT,
                menuGroupId: array_key_exists('menu_group_id', $validated)
                    ? ($validated['menu_group_id'] !== null ? (int) $validated['menu_group_id'] : null)
                    : null,
                menuOrder: array_key_exists('menu_order', $validated)
                    ? ($validated['menu_order'] !== null ? (int) $validated['menu_order'] : null)
                    : null,
            );
        } catch (ModelNotFoundException $e) {
            $isFeature = $e->getModel() === Feature::class;

            return response()->json([
                'success' => false,
                'message' => $isFeature ? 'Funcionalidad de menú no encontrada.' : 'Usuario no encontrado.',
                'errors' => ['error' => 'Not Found', 'statusCode' => 404],
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Funcionalidad de menú del usuario actualizada correctamente.',
            'data' => $result,
        ]);
    }
}
