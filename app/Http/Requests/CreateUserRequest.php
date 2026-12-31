<?php

namespace App\Http\Requests;

class CreateUserRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'first_name' => $this->name(),
            'last_name' => $this->name(),
            'middle_name' => ['nullable', 'string', 'max:100', self::PLAIN_NAME],
            'email' => ['required', 'string', 'email:rfc,strict', 'max:254'],
            'phone_number' => ['nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/D'],
            'role_id' => ['required', 'uuid'],
            'employee_id' => ['nullable', 'uuid'],
        ];
    }
}
