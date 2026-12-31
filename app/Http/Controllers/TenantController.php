<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApproveTenantRequest;
use App\Http\Requests\ChangeTenantStatusRequest;
use App\Http\Requests\CreateTenantRequest;
use App\Http\Requests\EmptyRequest;
use App\Http\Requests\ListTenantsRequest;
use App\Http\Requests\UpdateTenantRequest;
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
            ->with(['subscriptions' => fn ($q) => $q->latest()->latest('id')])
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

    public function store(CreateTenantRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->present($this->tenants->create($request->user(), $request->validated())),
            'message' => "Entreprise créée. Elle sera ouverte à l'activation de son abonnement."], 201);
    }

    public function show(EmptyRequest $request, string $id): JsonResponse
    {
        return $this->tenant($this->tenants->accessible($request->user(), $id));
    }

    public function update(UpdateTenantRequest $request, string $id): JsonResponse
    {
        return $this->tenant($this->tenants->update($request->user(), $id, $request->validated()));
    }

    public function changeStatus(ChangeTenantStatusRequest $request, string $id): JsonResponse
    {
        return $this->tenant($this->tenants->changeStatus($request->user(), $id,
            $request->validated('status'), $request->validated('reason')));
    }

    public function approve(ApproveTenantRequest $request, string $id): JsonResponse
    {
        $tenant = $this->tenants->approve($this->tenants->find($id)->slug, $request->validated('payment_reference'), $request->user());

        return response()->json(['data' => $this->present($tenant), 'message' => 'Paiement validé, abonnement activé.']);
    }

    public function resendInvitation(EmptyRequest $request, string $id): JsonResponse
    {
        $token = $this->tenants->resendFirstInvitation($id, $request->user());

        return response()->json(['data' => ['invitation' => [
            'status' => $token->refresh()->delivery_status, 'expires_at' => $token->expires_at,
        ]]], 202);
    }

    private function tenant(Tenant $tenant): JsonResponse
    {
        return response()->json(['data' => $this->present($tenant) + ['email' => $tenant->email]]);
    }

    private function present(Tenant $tenant): array
    {
        $tenant->loadMissing(['subscriptions' => fn ($q) => $q->latest()->latest('id')]);
        $fields = fn (?Subscription $s) => $s === null ? null : ['status' => $s->effectiveStatus()]
            + $s->only('id', 'billing_cycle', 'amount', 'currency', 'max_users', 'starts_at', 'ends_at', 'declared_payment_reference');
        $current = $tenant->subscriptions->first(fn (Subscription $s) => $s->isCurrent());
        $pending = $tenant->subscriptions->firstWhere('status', Subscription::PENDING);

        return $tenant->only('id', 'name', 'slug', 'status', 'created_at') + [
            'subscription' => $fields($current ?? $pending ?? $tenant->subscriptions->first()),
            // Renouvellement ou changement de plan à valider, en plus de l'abonnement en cours.
            'pending_subscription' => $current ? $fields($pending) : null,
        ];
    }
}
