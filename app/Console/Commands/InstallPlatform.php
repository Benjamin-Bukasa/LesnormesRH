<?php

namespace App\Console\Commands;

use App\Services\TenantService;
use Illuminate\Console\Command;

class InstallPlatform extends Command
{
    protected $signature = 'platform:install';

    protected $description = 'Crée le premier SUPER_ADMIN (SUPER_ADMIN_EMAIL) et lui envoie son invitation';

    public function handle(TenantService $tenants): int
    {
        $this->info($tenants->installPlatform());

        return self::SUCCESS;
    }
}
