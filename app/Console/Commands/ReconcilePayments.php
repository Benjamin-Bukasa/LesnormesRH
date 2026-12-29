<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Console\Command;
use Throwable;

class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Vérifie les paiements en attente, au cas où une notification aurait été perdue';

    public function handle(PaymentService $payments): int
    {
        Payment::where('status', Payment::PENDING)->whereNotNull('checkout_url')
            ->where('created_at', '>', now()->subDays(2))
            ->each(function (Payment $payment) use ($payments) {
                try {
                    $payments->check($payment);
                } catch (Throwable $e) {
                    report($e); // un paiement en erreur ne bloque pas les suivants
                }
            });

        return self::SUCCESS;
    }
}
