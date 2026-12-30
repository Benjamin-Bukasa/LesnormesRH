<?php

namespace App\Http\Requests;

class ResetPasswordRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'reset_token' => $this->token(),
            'password' => $this->newPassword(),
            'password_confirmation' => ['required', 'string'],
        ];
    }
}
