<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Plan fictif pour le développement ; les vrais plans et prix restent à définir. */
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }
        SubscriptionPlan::firstOrCreate(['code' => 'DEMO'], [
            'name' => 'Démo', 'max_users' => 10, 'price_monthly' => 10, 'price_annual' => 100, 'currency' => 'USD',
        ]);
    }
}
