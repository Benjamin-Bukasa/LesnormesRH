<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Validation\Rule;

class CreateSubscriptionRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'uuid'],
            'billing_cycle' => ['required', Rule::in(['MONTHLY', 'ANNUAL'])],
            'payment_reference' => ['nullable', ...self::PAYMENT_REFERENCE],
            // Une entreprise ne choisit jamais son tenant_id : il vient de sa session.
            ...($this->user()->hasPermission(Permission::PlatformTenantsManage) ? ['tenant_id' => ['required', 'uuid']] : []),
        ];
    }
}
