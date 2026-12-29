<?php

namespace App\Http\Requests;

class RegistrationTokenRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['registration_token' => $this->token()];
    }
}
