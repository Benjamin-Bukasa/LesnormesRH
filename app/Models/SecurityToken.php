<?php

namespace App\Models;

use App\Enums\Purpose;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Jeton à usage unique (invitation ou réinitialisation) ; seule son empreinte est stockée. */
class SecurityToken extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'purpose' => Purpose::class, 'expires_at' => 'datetime', 'used_at' => 'datetime', 'revoked_at' => 'datetime',
    ];

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
