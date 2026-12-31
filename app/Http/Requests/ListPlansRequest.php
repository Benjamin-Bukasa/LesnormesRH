<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class ListPlansRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'billing_cycle' => [Rule::in(['MONTHLY', 'ANNUAL'])],
            'page' => ['integer', 'min:1', 'max:1000000'],
            'limit' => ['integer', 'min:1', 'max:100'],
        ];
    }
}
