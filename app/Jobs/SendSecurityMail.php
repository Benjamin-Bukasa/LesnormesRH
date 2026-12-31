<?php

namespace App\Jobs;

use App\Models\SecurityToken;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** Envoi différé. Le contenu est chiffré dans la file, car il transporte un jeton ou un OTP (QA-04). */
class SendSecurityMail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 30];

    public function __construct(
        private string $userId,
        private string $template,
        private ?string $secret = null,
        private ?string $securityTokenId = null,
    ) {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $user = User::with('tenant')->find($this->userId);
        $token = $this->securityTokenId ? SecurityToken::find($this->securityTokenId) : null;
        if ($user === null || ($token && ! $token->isUsable())) {
            return; // jeton remplacé ou expiré entre-temps
        }

        $front = config('lesnormes.frontend_url');
        // Le jeton est placé après « # » : il n'apparaît pas dans les journaux du serveur web.
        [$subject, $body] = match ($this->template) {
            'invitation' => ['Activez votre compte LesnormesRH',
                "Un compte vous a été créé pour {$user->tenant->name}.\n\n"
                ."Définissez votre mot de passe ici (lien valable 24 heures, utilisable une seule fois) :\n"
                ."$front/activate#token={$this->secret}\n\n"
                ."Vous vous connecterez ensuite avec cet email : {$user->email}"],
            'invitation_pending' => ['Votre espace LesnormesRH est créé',
                "L'espace de {$user->tenant->name} est créé. Il sera ouvert dès que votre abonnement sera actif : vous recevrez alors un nouveau lien.\n\n"
                ."Si votre abonnement est déjà actif, définissez votre mot de passe ici (lien valable 24 heures, utilisable une seule fois) :\n"
                ."$front/activate#token={$this->secret}"],
            'subscription_pending' => ['Abonnement à valider',
                "{$this->secret} demande un abonnement ou un renouvellement.\nVérifiez son paiement, puis validez-le dans l'espace d'administration."],
            'signup_online' => ['Votre inscription à LesnormesRH',
                "L'inscription de {$user->tenant->name} est enregistrée. Votre compte sera activé dès la confirmation du paiement.\n\n"
                ."Payer ou suivre votre inscription :\n$front/signup#token={$this->secret}"],
            'signup_manual' => ['Votre inscription à LesnormesRH',
                "L'inscription de {$user->tenant->name} est enregistrée. Vous recevrez une invitation dès que notre équipe aura validé votre paiement.\n\n"
                ."Suivre votre inscription :\n$front/signup#token={$this->secret}"],
            'tenant_signup_online' => ['Nouvelle inscription (paiement en ligne)',
                "Nouvelle entreprise : {$this->secret}.\nElle sera activée automatiquement après son paiement."],
            'tenant_signup_manual' => ['Nouvelle inscription à valider',
                "Nouvelle entreprise : {$this->secret}.\nVérifiez son paiement, puis validez-la dans l'espace d'administration."],
            'payment_review' => ['Paiement à vérifier',
                "Un paiement de {$this->secret} a été reçu mais n'a pas pu être appliqué (montant différent ou entreprise déjà active). Vérifiez-le auprès du prestataire."],
            'password_reset' => ['Réinitialisation de votre mot de passe',
                "Choisissez un nouveau mot de passe ici (lien valable 15 minutes, utilisable une seule fois) :\n"
                ."$front/reset-password#token={$this->secret}\n\n"
                ."Compte concerné : {$user->tenant->name}\n\n"
                ."Si vous n'avez rien demandé, ignorez ce message."],
            'otp' => ['Votre code de vérification',
                "Votre code : {$this->secret}\n\nIl est valable 5 minutes. Ne le communiquez à personne."],
            'password_changed' => ['Votre mot de passe a été modifié', $this->notice('Votre mot de passe vient d\'être modifié.')],
            'two_factor_enabled' => ['Vérification en deux étapes activée', $this->notice('La vérification en deux étapes est activée.')],
            'two_factor_disabled' => ['Vérification en deux étapes désactivée', $this->notice('La vérification en deux étapes est désactivée.')],
        };

        Mail::raw("Bonjour {$user->first_name},\n\n$body\n\nLesnormesRH", fn ($m) => $m->to($user->email)->subject($subject));
        $token?->update(['delivery_status' => 'SENT']);
    }

    public function failed(): void
    {
        if ($this->securityTokenId) {
            SecurityToken::whereKey($this->securityTokenId)->update(['delivery_status' => 'FAILED']);
        }
        Audit::log('EMAIL_FAILED', User::find($this->userId), null, Audit::FAILURE, ['template' => $this->template]);
    }

    private function notice(string $text): string
    {
        return "$text\n\nSi vous n'êtes pas à l'origine de cette action, contactez immédiatement votre administrateur.";
    }
}
