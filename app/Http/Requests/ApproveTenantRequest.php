<?php

namespace App\Http\Requests;

class ApproveTenantRequest extends ApiRequest
{
    public function rules(): array
    {
        // « : » est réservé aux références des paiements en ligne.
        return ['payment_reference' => ['required', 'string', 'min:3', 'max:150', 'regex:/^[^:]+$/D']];
    }
}
