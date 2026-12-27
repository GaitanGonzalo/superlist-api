<?php

namespace App\Http\Controllers;

use App\Http\Resources\Menu\ResolvedMenuGroupResource;
use App\Http\Resources\Menu\ResolvedMenuItemResource;
use App\Services\Control\UserMenuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserMenuController extends Controller
{
    public function __construct(
        private readonly UserMenuService $userMenuService,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $resolved = $this->userMenuService->resolveForUser($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Menú de usuario obtenido correctamente.',
            'data' => [
                'root_items' => ResolvedMenuItemResource::collection($resolved['root_items'])->resolve(),
                'groups' => ResolvedMenuGroupResource::collection($resolved['groups'])->resolve(),
                'enabled_keys' => $resolved['enabled_keys'],
            ],
        ]);
    }
}
