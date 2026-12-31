<?php

namespace App\Http\Requests;

class CancelSubscriptionRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:500']];
    }
}
