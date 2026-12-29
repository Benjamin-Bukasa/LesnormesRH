<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name', 150);
            $t->string('slug', 63)->unique();
            $t->string('email', 254);
            $t->string('status', 20)->default('INACTIVE')->index();
            $t->boolean('is_platform')->default(false);
            $t->boolean('two_factor_required')->default(false);
            $t->timestamps();
        });

        Schema::create('subscription_plans', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('code', 50)->unique();
            $t->string('name', 100);
            $t->unsignedInteger('max_users');
            $t->decimal('price_monthly', 12, 2);
            $t->decimal('price_annual', 12, 2);
            $t->char('currency', 3);
            $t->json('features')->nullable();
            $t->boolean('is_public')->default(true);
            $t->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained();
            $t->foreignUuid('plan_id')->constrained('subscription_plans');
            $t->string('billing_cycle', 10);
            $t->string('status', 20)->default('PENDING');
            $t->decimal('amount', 12, 2);
            $t->char('currency', 3);
            $t->unsignedInteger('max_users');
            $t->dateTime('starts_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->boolean('auto_renew')->default(true);
            $t->string('payment_reference', 191)->nullable()->unique();
            $t->dateTime('cancelled_at')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'status', 'ends_at']);
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained();
            $t->string('code', 50);
            $t->string('name', 100);
            $t->json('permissions');
            $t->boolean('is_system')->default(false);
            $t->timestamps();
            $t->unique(['tenant_id', 'code']);
        });

        // Table minimale : le module Employés l'enrichira par ses propres migrations.
        Schema::create('employees', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained();
            $t->foreignUuid('role_id')->constrained();
            $t->foreignUuid('employee_id')->nullable()->constrained();
            $t->string('first_name', 100);
            $t->string('last_name', 100);
            $t->string('middle_name', 100)->nullable();
            $t->string('email', 254);
            $t->string('phone_number', 20)->nullable();
            $t->string('password')->nullable();
            $t->string('status', 20)->default('PENDING_ACTIVATION');
            $t->dateTime('email_verified_at')->nullable();
            $t->dateTime('activated_at')->nullable();
            $t->boolean('two_factor_enabled')->default(false);
            $t->dateTime('two_factor_enabled_at')->nullable();
            $t->unsignedTinyInteger('otp_failed_attempts')->default(0);
            $t->dateTime('otp_locked_until')->nullable();
            $t->dateTime('last_login_at')->nullable();
            $t->uuid('created_by')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'email']);
            $t->index(['tenant_id', 'status']);
        });

        Schema::create('auth_sessions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('user_id')->constrained();
            $t->foreignUuid('tenant_id')->constrained();
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->dateTime('two_factor_verified_at')->nullable();
            $t->dateTime('revoked_at')->nullable();
            $t->string('revoked_reason', 50)->nullable();
            $t->timestamps();
        });

        Schema::create('refresh_tokens', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('session_id')->constrained('auth_sessions');
            $t->char('token_hash', 64)->unique();
            $t->dateTime('expires_at');
            $t->dateTime('used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('security_tokens', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('user_id')->constrained();
            $t->foreignUuid('tenant_id')->constrained();
            $t->string('purpose', 30);
            $t->char('token_hash', 64)->unique();
            $t->string('delivery_status', 10)->default('QUEUED');
            $t->dateTime('expires_at');
            $t->dateTime('used_at')->nullable();
            $t->dateTime('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'purpose']);
        });

        Schema::create('otp_challenges', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('user_id')->constrained();
            $t->foreignUuid('tenant_id')->constrained();
            $t->foreignUuid('session_id')->nullable()->constrained('auth_sessions');
            $t->string('purpose', 30);
            $t->char('token_hash', 64)->unique();
            $t->char('otp_hash', 64);
            $t->dateTime('last_sent_at');
            $t->dateTime('expires_at');
            $t->dateTime('hard_expires_at');
            $t->dateTime('consumed_at')->nullable();
            $t->dateTime('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'purpose']);
        });

        // Journal d'audit : pas de clé étrangère, l'historique survit aux données.
        Schema::create('security_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('tenant_id')->nullable();
            $t->uuid('user_id')->nullable();
            $t->uuid('actor_id')->nullable();
            $t->string('event_type', 60);
            $t->string('status', 10);
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->json('context')->nullable();
            $t->dateTime('created_at');
            $t->index(['tenant_id', 'user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['security_events', 'otp_challenges', 'security_tokens', 'refresh_tokens', 'auth_sessions', 'users',
            'employees', 'roles', 'subscriptions', 'subscription_plans', 'tenants'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
