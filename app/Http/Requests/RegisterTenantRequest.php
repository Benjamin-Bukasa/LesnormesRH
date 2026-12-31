<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class RegisterTenantRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:150', self::PLAIN_COMPANY],
            'slug' => ['required', 'string', 'min:3', 'max:63', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/D', Rule::notIn(config('lesnormes.reserved_slugs'))],
            'email' => ['required', 'string', 'email:rfc,strict', 'max:254'],
            'contact_first_name' => $this->name(),
            'contact_last_name' => $this->name(),
            'contact_email' => ['required', 'string', 'email:rfc,strict', 'max:254'],
            'plan_id' => ['required', 'uuid'],
            'billing_cycle' => ['required', Rule::in(['MONTHLY', 'ANNUAL'])],
            'payment_method' => ['required', Rule::in(['ONLINE', 'MANUAL'])],
        ];
    }
}
