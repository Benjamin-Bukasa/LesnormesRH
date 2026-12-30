<?php

namespace App\Http\Requests;

class ActivateRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'invitation_token' => $this->token(),
            'password' => $this->newPassword(),
            'password_confirmation' => ['required', 'string'],
        ];
    }
}
