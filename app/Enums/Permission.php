<?php

namespace App\Enums;

enum Permission: string
{
    case UsersCreate = 'users.create';
    case UsersRead = 'users.read';
    case UsersUpdate = 'users.update';
    case UsersChangeStatus = 'users.change_status';
    case UsersAssignRole = 'users.assign_role';
    case TenantRead = 'tenant.read';
    case TenantUpdate = 'tenant.update';
    case SubscriptionsRead = 'subscriptions.read';
    case SubscriptionsManage = 'subscriptions.manage';
    case PlatformTenantsManage = 'platform.tenants.manage';

    /** @return list<string> */
    public static function forTenantAdmin(): array
    {
        return array_values(array_diff(array_column(self::cases(), 'value'), [self::PlatformTenantsManage->value]));
    }
}
