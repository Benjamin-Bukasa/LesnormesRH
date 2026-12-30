<?php

namespace App\Console\Commands;

use App\Models\AuthSession;
use App\Models\OtpChallenge;
use App\Models\RefreshToken;
use App\Models\SecurityToken;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneAuth extends Command
{
    protected $signature = 'auth:prune';

    protected $description = "Supprime les jetons, codes et sessions périmés. Le journal d'audit est conservé.";

    public function handle(): int
    {
        $yesterday = now()->subDay();
        // Un jeton de renouvellement déjà utilisé est gardé jusqu'à son expiration, pour détecter sa réutilisation.
        $counts = [
            'codes' => OtpChallenge::where('hard_expires_at', '<', $yesterday)->delete(),
            'liens' => SecurityToken::where('expires_at', '<', now()->subDays(30))->delete(),
            'jetons' => RefreshToken::where('expires_at', '<', $yesterday)->delete(),
        ];
        $counts['sessions'] = AuthSession::where('created_at', '<', $yesterday)
            ->whereNotExists(fn ($q) => $q->from('refresh_tokens')->whereColumn('session_id', 'auth_sessions.id'))
            ->whereNotExists(fn ($q) => $q->from('otp_challenges')->whereColumn('session_id', 'auth_sessions.id'))
            ->delete();
        if (config('cache.default') === 'database') {
            // Compteurs anti-abus expirés : le cache en base ne les supprime pas de lui-même.
            $counts['compteurs'] = DB::table('cache')->where('expiration', '<', $yesterday->timestamp)->delete();
        }
        $this->info(collect($counts)->map(fn ($n, $k) => "$k : $n")->implode(', '));

        return self::SUCCESS;
    }
}
