<?php

namespace App\Http\Requests;

class ApproveTenantRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['payment_reference' => ['required', ...self::PAYMENT_REFERENCE]];
    }
}
