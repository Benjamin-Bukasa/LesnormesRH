<?php

namespace App\Http\Requests;

class OtpRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'challenge_token' => $this->token(),
            'otp' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
        ];
    }
}
