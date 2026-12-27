<?php

namespace App\Http\Controllers\Control;

use App\Actions\Control\RevokeSubscriptionAction;
use App\Exceptions\SubscriptionAlreadyRevokedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Control\ListSubscriptionsRequest;
use App\Http\Requests\Control\RevokeSubscriptionRequest;
use App\Http\Resources\Control\ControlSubscriptionResource;
use App\Models\Subscription;
use App\Services\Control\SubscriptionService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

class SubscriptionControlController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptionService,
        private readonly RevokeSubscriptionAction $revokeSubscriptionAction,
    ) {}

    public function summary(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Resumen de suscripciones obtenido correctamente.',
            'data' => $this->subscriptionService->summary(),
        ]);
    }

    public function index(ListSubscriptionsRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 15);

        $query = Subscription::query()
            ->with('user')
            ->orderByDesc('id');

        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (!empty($validated['search'])) {
            $term = '%' . trim((string) $validated['search']) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('plan_code', 'like', $term)
                    ->orWhere('external_ref', 'like', $term)
                    ->orWhereHas('user', function ($userQuery) use ($term) {
                        $userQuery->where('name', 'like', $term)
                            ->orWhere('last_name', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    });
            });
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Listado de suscripciones obtenido correctamente.',
            'data' => [
                'items' => ControlSubscriptionResource::collection($paginator->items())->resolve(),
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
            ],
        ]);
    }

    public function revoke(RevokeSubscriptionRequest $request, int $id): JsonResponse
    {
        $actor = (string) $request->attributes->get('control_actor', 'control-panel');
        $reason = (string) $request->validated()['reason'];

        try {
            $subscription = $this->revokeSubscriptionAction->execute(
                subscriptionId: $id,
                reason: $reason,
                actor: $actor,
                ipAddress: $request->ip(),
            );
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Suscripción no encontrada.',
                'errors' => [
                    'error' => 'Not Found',
                    'statusCode' => 404,
                ],
            ], 404);
        } catch (SubscriptionAlreadyRevokedException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => [
                    'error' => 'Conflict',
                    'statusCode' => 409,
                ],
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Suscripción revocada correctamente.',
            'data' => (new ControlSubscriptionResource($subscription))->resolve(),
        ]);
    }
}
