<?php

namespace App\Http\Requests;

class ReauthenticateRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'password' => $this->currentPassword(),
        ];
    }
}
