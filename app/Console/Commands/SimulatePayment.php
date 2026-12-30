<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Payments\SandboxGateway;
use App\Services\PaymentService;
use Illuminate\Console\Command;

class SimulatePayment extends Command
{
    protected $signature = 'payment:simulate {payment_id} {--fail : Simule un échec}';

    protected $description = 'Développement : simule la réponse du prestataire fictif « sandbox »';

    public function handle(PaymentService $payments): int
    {
        $payment = Payment::where('provider', 'sandbox')->find($this->argument('payment_id'));
        if ($payment === null || app()->isProduction()) {
            $this->error('Paiement sandbox introuvable, ou commande lancée en production.');

            return self::FAILURE;
        }
        SandboxGateway::simulate($payment, $this->option('fail') ? Payment::FAILED : Payment::PAID);
        $this->info('Paiement : '.$payments->check($payment)->status);

        return self::SUCCESS;
    }
}
