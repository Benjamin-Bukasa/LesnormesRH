<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Payments\SandboxGateway;
use App\Services\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SimulatePayment extends Command
{
    protected $signature = 'payment:simulate {payment_id} {--fail : Simule un échec}';

    protected $description = 'Développement : simule la réponse du prestataire fictif « sandbox »';

    public function handle(PaymentService $payments): int
    {
        $id = $this->argument('payment_id');
        $payment = Str::isUuid($id) ? Payment::where('provider', 'sandbox')->find($id) : null;
        if ($payment === null || app()->isProduction()) {
            $this->error('Paiement sandbox introuvable, ou commande lancée en production.');

            return self::FAILURE;
        }
        SandboxGateway::simulate($payment, $this->option('fail') ? Payment::FAILED : Payment::PAID);
        $this->info('Paiement : '.$payments->check($payment)->status);

        return self::SUCCESS;
    }
}
