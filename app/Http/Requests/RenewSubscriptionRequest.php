<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class RenewSubscriptionRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'billing_cycle' => ['sometimes', Rule::in(['MONTHLY', 'ANNUAL'])],
            'payment_reference' => ['nullable', ...self::PAYMENT_REFERENCE],
        ];
    }
}
