<?php

namespace App\Http\Controllers\Control;

use App\Http\Controllers\Controller;
use App\Http\Requests\Control\ListSubjectsRequest;
use App\Http\Resources\Control\ControlSubjectResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class SubjectControlController extends Controller
{
    public function index(ListSubjectsRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 15);

        $query = User::query()
            ->with('latestSubscription')
            ->orderByDesc('id');

        if (!empty($validated['search'])) {
            $raw = trim((string) $validated['search']);
            $term = '%' . $raw . '%';
            $query->where(function ($q) use ($term, $raw) {
                $q->where('name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('email', 'like', $term);

                if (ctype_digit($raw)) {
                    $q->orWhere('id', (int) $raw);
                }
            });
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Listado de sujetos obtenido correctamente.',
            'data' => [
                'items' => ControlSubjectResource::collection($paginator->items())->resolve(),
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
            ],
        ]);
    }
}
