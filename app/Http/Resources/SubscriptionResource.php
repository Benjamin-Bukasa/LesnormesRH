<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'plan' => $this->plan->only('id', 'code', 'name'),
            'billing_cycle' => $this->billing_cycle,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'status' => $this->effectiveStatus(),
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'auto_renew' => $this->auto_renew,
            'cancelled_at' => $this->cancelled_at,
            'max_users' => $this->max_users,
            'declared_payment_reference' => $this->declared_payment_reference,
        ];
    }
}
