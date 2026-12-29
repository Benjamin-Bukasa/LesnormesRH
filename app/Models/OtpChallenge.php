<?php

namespace App\Models;

use App\Enums\Purpose;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class OtpChallenge extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = ['token_hash', 'otp_hash'];

    protected $casts = [
        'purpose' => Purpose::class, 'last_sent_at' => 'datetime', 'expires_at' => 'datetime',
        'hard_expires_at' => 'datetime', 'consumed_at' => 'datetime', 'revoked_at' => 'datetime',
    ];

    public function isUsable(): bool
    {
        return $this->consumed_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
