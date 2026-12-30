<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $t) {
            // Empreinte du jeton permettant de payer et de suivre l'inscription avant d'avoir un compte.
            $t->char('registration_token_hash', 64)->nullable()->unique();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained();
            $t->foreignUuid('subscription_id')->constrained();
            $t->string('provider', 30);
            $t->string('provider_reference', 150)->nullable();
            $t->decimal('amount', 12, 2);
            $t->char('currency', 3);
            $t->string('status', 10)->default('PENDING')->index();
            $t->string('checkout_url', 2048)->nullable();
            $t->dateTime('paid_at')->nullable();
            $t->timestamps();
            $t->unique(['provider', 'provider_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::table('tenants', fn (Blueprint $t) => $t->dropUnique(['registration_token_hash']));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn('registration_token_hash'));
    }
};
