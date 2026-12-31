<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApproveTenantRequest;
use App\Http\Requests\EmptyRequest;
use App\Http\Requests\ListTenantsRequest;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\TenantService;
use Illuminate\Http\JsonResponse;

/** Gestion des entreprises, réservée au SUPER_ADMIN. */
class TenantController
{
    public function __construct(private TenantService $tenants) {}

    public function index(ListTenantsRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $page = Tenant::where('is_platform', false)
            ->with(['subscriptions' => fn ($q) => $q->latest()])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['search'] ?? null, function ($q, $search) {
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
                $q->where(fn ($q) => $q->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$like])->orWhereRaw("LOWER(slug) LIKE ? ESCAPE '!'", [$like]));
            })
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(perPage: (int) ($filters['limit'] ?? 20), page: (int) ($filters['page'] ?? 1));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Tenant $tenant) => $this->present($tenant)),
            'meta' => Pagination::meta($page),
        ]);
    }

    public function approve(ApproveTenantRequest $request, string $id): JsonResponse
    {
        $tenant = $this->tenants->approve($this->tenants->find($id)->slug, $request->validated('payment_reference'), $request->user());

        return response()->json(['data' => $this->present($tenant->load('subscriptions')), 'message' => 'Entreprise activée, invitation envoyée.']);
    }

    public function resendInvitation(EmptyRequest $request, string $id): JsonResponse
    {
        $token = $this->tenants->resendFirstInvitation($id, $request->user());

        return response()->json(['data' => ['invitation' => [
            'status' => $token->refresh()->delivery_status, 'expires_at' => $token->expires_at,
        ]]], 202);
    }

    private function present(Tenant $tenant): array
    {
        /** @var ?Subscription $subscription */
        $subscription = $tenant->subscriptions->first();

        return $tenant->only('id', 'name', 'slug', 'status', 'created_at') + [
            'subscription' => $subscription?->only('id', 'status', 'billing_cycle', 'amount', 'currency', 'max_users', 'starts_at', 'ends_at'),
        ];
    }
}
