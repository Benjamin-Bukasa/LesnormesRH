<?php

namespace App\Http\Requests;

class ChallengeRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'challenge_token' => $this->token(),
        ];
    }
}
