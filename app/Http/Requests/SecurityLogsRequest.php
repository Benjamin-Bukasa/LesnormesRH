<?php

namespace App\Http\Requests;

class SecurityLogsRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'page' => ['integer', 'min:1', 'max:1000000'],
            'limit' => ['integer', 'min:1', 'max:100'],
            'event_type' => ['string', 'max:60', 'regex:/^[A-Z0-9_]+$/D'],
            'from' => ['date'],
            'to' => ['date', 'after_or_equal:from'],
        ];
    }
}
