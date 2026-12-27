<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreMenuGroupRequest;
use App\Http\Requests\Admin\UpdateMenuGroupRequest;
use App\Http\Resources\Menu\MenuGroupResource;
use App\Models\Feature;
use App\Models\MenuGroup;
use App\Models\UserFeature;
use App\Services\Control\ControlAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MenuGroupController extends Controller
{
    public function __construct(
        private readonly ControlAuditService $auditService,
    ) {}

    public function index(): JsonResponse
    {
        $groups = MenuGroup::query()
            ->withCount('features')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Grupos de menú obtenidos correctamente.',
            'data' => MenuGroupResource::collection($groups)->resolve(),
        ]);
    }

    public function store(StoreMenuGroupRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $group = MenuGroup::create([
            'key' => $validated['key'],
            'name' => $validated['name'],
            'icon' => $validated['icon'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $actor = $request->user()?->email ?? ('user:' . $request->user()?->id);
        $this->auditService->record(
            actor: (string) $actor,
            action: 'admin.menu_group.create',
            targetType: 'menu_group',
            targetId: $group->id,
            reason: 'Admin menu group creation',
            ipAddress: $request->ip(),
            metadata: ['key' => $group->key, 'name' => $group->name],
        );

        return response()->json([
            'success' => true,
            'message' => 'Grupo de menú creado correctamente.',
            'data' => (new MenuGroupResource($group))->resolve(),
        ], 201);
    }

    public function update(UpdateMenuGroupRequest $request, int $id): JsonResponse
    {
        $group = MenuGroup::find($id);
        if (!$group) {
            return response()->json([
                'success' => false,
                'message' => 'Grupo de menú no encontrado.',
                'errors' => ['error' => 'Not Found', 'statusCode' => 404],
            ], 404);
        }

        $validated = $request->validated();
        $group->fill($validated);
        $group->save();

        $actor = $request->user()?->email ?? ('user:' . $request->user()?->id);
        $this->auditService->record(
            actor: (string) $actor,
            action: 'admin.menu_group.update',
            targetType: 'menu_group',
            targetId: $group->id,
            reason: 'Admin menu group update',
            ipAddress: $request->ip(),
            metadata: $validated,
        );

        return response()->json([
            'success' => true,
            'message' => 'Grupo de menú actualizado correctamente.',
            'data' => (new MenuGroupResource($group))->resolve(),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $group = MenuGroup::find($id);
        if (!$group) {
            return response()->json([
                'success' => false,
                'message' => 'Grupo de menú no encontrado.',
                'errors' => ['error' => 'Not Found', 'statusCode' => 404],
            ], 404);
        }

        DB::transaction(function () use ($group) {
            Feature::query()
                ->where('menu_group_id', $group->id)
                ->update(['menu_group_id' => null]);

            UserFeature::query()
                ->where('menu_group_id', $group->id)
                ->update([
                    'group_override_mode' => UserFeature::GROUP_OVERRIDE_INHERIT,
                    'menu_group_id' => null,
                ]);

            $group->delete();
        });

        $actor = $request->user()?->email ?? ('user:' . $request->user()?->id);
        $this->auditService->record(
            actor: (string) $actor,
            action: 'admin.menu_group.delete',
            targetType: 'menu_group',
            targetId: $id,
            reason: 'Admin menu group deletion',
            ipAddress: $request->ip(),
            metadata: ['key' => $group->key, 'name' => $group->name],
        );

        return response()->json([
            'success' => true,
            'message' => 'Grupo de menú eliminado correctamente.',
            'data' => null,
        ]);
    }
}
