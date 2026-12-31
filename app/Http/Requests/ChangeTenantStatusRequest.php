<?php

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Validation\Rule;

class ChangeTenantStatusRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([Tenant::ACTIVE, Tenant::SUSPENDED])],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
