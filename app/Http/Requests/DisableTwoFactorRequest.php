<?php

namespace App\Http\Requests;

class DisableTwoFactorRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'password' => $this->currentPassword(),
            'challenge_token' => $this->token(),
            'otp' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
        ];
    }
}
