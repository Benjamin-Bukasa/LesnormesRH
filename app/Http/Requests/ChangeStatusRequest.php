<?php

namespace App\Http\Requests;

use App\Enums\UserStatus;
use Illuminate\Validation\Rule;

class ChangeStatusRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(UserStatus::class)->except(UserStatus::Pending)],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
