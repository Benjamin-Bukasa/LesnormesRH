<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** La connexion se fait par email seul : un email = un seul compte sur toute la plateforme. */
return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('users')->select('email')->groupBy('email')->havingRaw('count(*) > 1')->get()->count();
        if ($duplicates > 0) {
            throw new RuntimeException("$duplicates email(s) utilisé(s) par plusieurs comptes : corrigez-les avant de relancer la migration.");
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unique('email');
            $table->dropUnique(['tenant_id', 'email']);
            $table->dropIndex(['email']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->index('email');
            $table->unique(['tenant_id', 'email']);
            $table->dropUnique(['email']);
        });
    }
};
