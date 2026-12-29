<?php

namespace App\Http\Requests;

class ChangePasswordRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'current_password' => $this->currentPassword(),
            'new_password' => $this->newPassword(),
            'password_confirmation' => ['required', 'string'],
        ];
    }
}
