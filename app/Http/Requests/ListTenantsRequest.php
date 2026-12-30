<?php

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Validation\Rule;

class ListTenantsRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'page' => ['integer', 'min:1'],
            'limit' => ['integer', 'min:1', 'max:100'],
            'search' => ['string', 'max:100'],
            'status' => [Rule::in([Tenant::INACTIVE, Tenant::ACTIVE, Tenant::SUSPENDED])],
        ];
    }
}
