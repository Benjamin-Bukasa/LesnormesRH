<?php

use App\Payments\SandboxGateway;

return [
    // URL de l'interface web, utilisée dans les liens envoyés par email.
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/'),
    'force_https' => (bool) env('FORCE_HTTPS', env('APP_ENV', 'production') === 'production'),

    // Adresses IP des proxies de confiance, séparées par des virgules (sinon l'IP du client est fausse).
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // Slug réservé à l'espace des SUPER_ADMIN.
    'platform_slug' => 'platform',
    'reserved_slugs' => ['platform', 'admin', 'api', 'www', 'app', 'support'],

    'super_admin' => [
        'email' => env('SUPER_ADMIN_EMAIL'),
        'first_name' => env('SUPER_ADMIN_FIRST_NAME', 'Super'),
        'last_name' => env('SUPER_ADMIN_LAST_NAME', 'Admin'),
        'require_2fa' => (bool) env('PLATFORM_REQUIRE_2FA', true),
    ],

    'payment' => [
        // Vide : paiement en ligne désactivé, validation manuelle seulement. « sandbox » : prestataire fictif.
        'provider' => env('PAYMENT_PROVIDER'),
        'gateways' => ['sandbox' => SandboxGateway::class],
    ],

    'jwt' => [
        // Vide : une clé distincte est dérivée de APP_KEY.
        'secret' => env('JWT_SECRET'),
        'ttl' => 15 * 60,
        'issuer' => env('APP_URL', 'http://localhost'),
        'audience' => 'lesnormesrh-api',
    ],
    'refresh_ttl' => 7 * 86400,
    'session_max_ttl' => 30 * 86400, // durée totale d'une session, renouvellements compris
    'invitation_ttl' => 24 * 3600,
    'password_reset_ttl' => 15 * 60,

    'password' => ['min' => 15, 'max' => 128],

    'otp' => [
        'secret' => env('OTP_SECRET'),
        'ttl' => 5 * 60,
        'challenge_max_ttl' => 15 * 60, // plafond absolu, renvois compris
        'resend_delay' => 60,
        'max_sends' => 5,               // par compte, toutes demandes confondues
        'max_attempts' => 5,
        'lock' => 15 * 60,
        'recent' => 15 * 60,            // « vérification 2FA récente » (API-14-01)
    ],

    'limits' => [
        'window' => 15 * 60,
        'password_per_account' => 5,
        'password_per_ip' => 30,
        'forgot_per_account' => 3,
        'invitation_resend' => 3,
    ],
];
