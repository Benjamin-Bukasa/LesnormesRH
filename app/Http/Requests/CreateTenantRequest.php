<?php

namespace App\Http\Requests;

/** Création par le SUPER_ADMIN (API-25) : mêmes règles que l'inscription publique, sans abonnement. */
class CreateTenantRequest extends RegisterTenantRequest
{
    public function rules(): array
    {
        return array_diff_key(parent::rules(), array_flip(['plan_id', 'billing_cycle', 'payment_method']));
    }
}
