<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PostgreSQL, contrairement à MySQL, ne crée pas d'index pour les clés étrangères. */
return new class extends Migration
{
    private const INDEXES = [
        'auth_sessions' => ['user_id'],
        'refresh_tokens' => ['session_id'],
        'otp_challenges' => ['session_id'],
        'users' => ['role_id', 'employee_id'],
        'employees' => ['tenant_id'],
        'payments' => ['tenant_id', 'subscription_id'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->index($column);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->dropIndex([$column]);
                }
            });
        }
    }
};
