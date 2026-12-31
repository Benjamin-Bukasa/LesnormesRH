<?php

namespace App\Http\Requests;

class UpdateTenantRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:150', self::PLAIN_COMPANY],
            'email' => ['sometimes', 'string', 'email:rfc,strict', 'max:254'],
        ];
    }

    public function after(): array
    {
        return [...parent::after(), $this->requireOne()];
    }
}
