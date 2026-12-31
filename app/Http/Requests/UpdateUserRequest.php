<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;

class UpdateUserRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'first_name' => $this->name('sometimes'),
            'last_name' => $this->name('sometimes'),
            'middle_name' => ['nullable', 'string', 'max:100', self::PLAIN_NAME],
            'phone_number' => ['nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/D'],
            'employee_id' => ['nullable', 'uuid'],
        ];
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator) {
            if ($this->all() === []) {
                $validator->errors()->add('body', 'Renseignez au moins un champ à modifier.');
            }
        }];
    }
}
