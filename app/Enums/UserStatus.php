<?php

namespace App\Enums;

enum UserStatus: string
{
    case Pending = 'PENDING_ACTIVATION';
    case Active = 'ACTIVE';
    case Suspended = 'SUSPENDED';
    case Deactivated = 'DEACTIVATED';

    /** Transitions ouvertes à un administrateur ; DEACTIVATED est définitif. */
    public function canBecome(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Pending => [self::Deactivated],
            self::Active => [self::Suspended, self::Deactivated],
            self::Suspended => [self::Active, self::Deactivated],
            self::Deactivated => [],
        }, true);
    }
}
