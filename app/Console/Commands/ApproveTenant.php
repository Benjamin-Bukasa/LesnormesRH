<?php

namespace App\Console\Commands;

use App\Services\TenantService;
use Illuminate\Console\Command;
use RuntimeException;

class ApproveTenant extends Command
{
    protected $signature = 'tenant:approve {slug} {payment_reference : Référence du paiement vérifié}';

    protected $description = "Active l'entreprise et son abonnement après paiement, puis invite son administrateur";

    public function handle(TenantService $tenants): int
    {
        try {
            $tenants->approve($this->argument('slug'), $this->argument('payment_reference'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Entreprise activée, invitation envoyée.');

        return self::SUCCESS;
    }
}
