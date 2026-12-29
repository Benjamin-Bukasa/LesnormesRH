<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use HasUuids;

    public const SUPER_ADMIN = 'SUPER_ADMIN';

    public const TENANT_ADMIN = 'TENANT_ADMIN';

    public const EMPLOYEE = 'EMPLOYEE';

    protected $guarded = [];

    protected $casts = ['permissions' => 'array', 'is_system' => 'boolean'];
}
