<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    use HasUuids;

    public const PENDING = 'PENDING';

    public const ACTIVE = 'ACTIVE';

    public const SUSPENDED = 'SUSPENDED';

    public const CANCELLED = 'CANCELLED';

    protected $guarded = [];

    protected $casts = [
        'starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled_at' => 'datetime', 'auto_renew' => 'boolean',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Donne des droits maintenant ; même règle que Tenant::currentSubscription(). */
    public function isCurrent(): bool
    {
        return in_array($this->status, [self::ACTIVE, self::CANCELLED], true)
            && $this->starts_at !== null && $this->starts_at->lte(now()) && $this->ends_at->isFuture();
    }

    /** Statut à la date du jour : EXPIRED et SCHEDULED se déduisent des dates, sans tâche planifiée. */
    public function effectiveStatus(): string
    {
        return match (true) {
            $this->ends_at === null => $this->status,
            $this->ends_at->isPast() => 'EXPIRED',
            $this->status === self::ACTIVE && $this->starts_at->isFuture() => 'SCHEDULED',
            default => $this->status,
        };
    }
}
