<?php

namespace App\Http\Requests;

use App\Enums\UserStatus;
use Illuminate\Validation\Rule;

class ListUsersRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'page' => ['integer', 'min:1', 'max:1000000'],
            'limit' => ['integer', 'min:1', 'max:100'],
            'search' => ['string', 'max:100'],
            'status' => [Rule::enum(UserStatus::class)],
            'role_id' => ['uuid'],
        ];
    }
}
