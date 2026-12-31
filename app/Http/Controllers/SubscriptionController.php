<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Http\Requests\CancelSubscriptionRequest;
use App\Http\Requests\CreateSubscriptionRequest;
use App\Http\Requests\EmptyRequest;
use App\Http\Requests\RenewSubscriptionRequest;
use App\Http\Resources\SubscriptionResource;
use App\Models\Subscription;
use App\Services\PaymentService;
use App\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;

class SubscriptionController
{
    public function __construct(private SubscriptionService $subscriptions) {}

    public function store(CreateSubscriptionRequest $request): JsonResponse
    {
        return $this->respond($this->subscriptions->create($request->user(), $request->validated()), 201);
    }

    public function current(EmptyRequest $request): JsonResponse
    {
        $tenant = $request->user()->tenant;
        $subscription = $tenant->currentSubscription() ?? throw ApiException::notFound();
        $pending = $this->subscriptions->pending($tenant);

        return response()->json(['data' => $this->present($subscription) + [
            'access_ends_at' => $end = $this->subscriptions->accessEndsAt($tenant),
            'days_remaining' => (int) now()->diffInDays($end),
            'pending' => $pending ? $this->present($pending) : null,
        ]]);
    }

    public function renew(RenewSubscriptionRequest $request, string $id): JsonResponse
    {
        $subscription = $this->subscriptions->renew($request->user(), $id, $request->validated());

        return $this->respond($subscription, $subscription->status === Subscription::PENDING ? 202 : 200);
    }

    public function cancel(CancelSubscriptionRequest $request, string $id): JsonResponse
    {
        $subscription = $this->subscriptions->cancel($request->user(), $id, $request->validated('reason'));

        return response()->json(['data' => $this->present($subscription)
            + ['access_ends_at' => $this->subscriptions->accessEndsAt($subscription->tenant)]]);
    }

    public function pay(EmptyRequest $request, string $id, PaymentService $payments): JsonResponse
    {
        $subscription = $this->subscriptions->find($request->user(), $id);
        if ($subscription->status !== Subscription::PENDING) {
            throw new ApiException(409, 'SUBSCRIPTION_NOT_PENDING', "Cet abonnement n'attend pas de paiement.");
        }

        return response()->json(['data' => $payments->checkout($subscription->tenant)->only('id', 'status', 'amount', 'currency', 'checkout_url')]);
    }

    public function usage(EmptyRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->subscriptions->usage($request->user()->tenant)]);
    }

    private function respond(Subscription $subscription, int $status): JsonResponse
    {
        return response()->json(['data' => $this->present($subscription), 'message' => $subscription->status === Subscription::PENDING
            ? 'Demande enregistrée. Elle prendra effet après vérification du paiement.' : 'Abonnement activé.'], $status);
    }

    private function present(Subscription $subscription): array
    {
        return (new SubscriptionResource($subscription))->resolve();
    }
}
