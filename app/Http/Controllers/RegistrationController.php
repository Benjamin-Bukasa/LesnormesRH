<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListPlansRequest;
use App\Http\Requests\RegisterTenantRequest;
use App\Http\Requests\RegistrationTokenRequest;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\PaymentService;
use App\Services\TenantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Parcours public : choisir un plan, s'inscrire, payer, suivre son inscription. */
class RegistrationController
{
    public function __construct(private TenantService $tenants, private PaymentService $payments) {}

    public function plans(ListPlansRequest $request): JsonResponse
    {
        $cycle = $request->validated('billing_cycle');
        $page = SubscriptionPlan::where('is_public', true)->orderBy('price_monthly')->orderBy('id')
            ->paginate(perPage: (int) $request->validated('limit', 20), page: (int) $request->validated('page', 1));

        return response()->json([
            'data' => $page->getCollection()->map(fn (SubscriptionPlan $plan) => [
                'id' => $plan->id, 'code' => $plan->code, 'name' => $plan->name, 'max_users' => $plan->max_users,
                'currency' => $plan->currency,
                'prices' => array_filter(['MONTHLY' => $plan->price_monthly, 'ANNUAL' => $plan->price_annual],
                    fn ($key) => $cycle === null || $key === $cycle, ARRAY_FILTER_USE_KEY),
                'features' => $plan->features ?? [],
            ]),
            'meta' => Pagination::meta($page),
        ]);
    }

    public function register(RegisterTenantRequest $request): JsonResponse
    {
        $data = $request->validated();
        $online = $data['payment_method'] === 'ONLINE';
        if ($online) {
            PaymentService::assertAvailable();
        }
        ['tenant' => $tenant, 'registration_token' => $token] = $this->tenants->register($data);

        // Le paiement se démarre par un second appel : si le prestataire est en panne, l'inscription est conservée.
        return response()->json([
            'data' => $tenant->only('id', 'name', 'slug', 'status')
                + ['subscription_status' => 'PENDING', 'registration_token' => $token],
            'message' => $online
                ? 'Inscription enregistrée. Procédez au paiement pour activer votre compte.'
                : 'Inscription enregistrée. Une invitation sera envoyée après validation du paiement.',
        ], 201);
    }

    public function pay(RegistrationTokenRequest $request): JsonResponse
    {
        $payment = $this->payments->checkout($this->tenants->byRegistrationToken($request->validated('registration_token')));

        return response()->json(['data' => $payment->only('id', 'status', 'amount', 'currency', 'checkout_url')]);
    }

    public function status(RegistrationTokenRequest $request): JsonResponse
    {
        $tenant = $this->tenants->byRegistrationToken($request->validated('registration_token'));

        return response()->json(['data' => [
            'tenant_status' => $tenant->status,
            'payment_status' => Payment::where('tenant_id', $tenant->id)->latest()->value('status'),
            'invitation_sent' => $tenant->status === Tenant::ACTIVE,
        ]]);
    }

    public function webhook(Request $request, string $provider): JsonResponse
    {
        $this->payments->notified($provider, $request);

        return response()->json(['message' => 'Notification traitée.']);
    }
}
