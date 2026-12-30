<?php

namespace App\Http\Requests;

class EmptyRequest extends ApiRequest
{
    public function rules(): array
    {
        return [];
    }
}
