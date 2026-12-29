<?php

namespace App\Enums;

enum Purpose: string
{
    case Invitation = 'INVITATION';
    case PasswordReset = 'PASSWORD_RESET';
    case TwoFactorLogin = 'TWO_FACTOR_LOGIN';
    case TwoFactorEnable = 'TWO_FACTOR_ENABLE';
    case TwoFactorDisable = 'TWO_FACTOR_DISABLE';
}
