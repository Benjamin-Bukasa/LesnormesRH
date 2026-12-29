<?php

namespace App\Http\Requests;

class LoginRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'tenant_slug' => ['required', 'string', 'max:63'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => $this->currentPassword(),
        ];
    }
}
