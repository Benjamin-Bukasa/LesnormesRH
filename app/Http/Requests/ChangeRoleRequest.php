<?php

namespace App\Http\Requests;

class ChangeRoleRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'role_id' => ['required', 'uuid'],
        ];
    }
}
