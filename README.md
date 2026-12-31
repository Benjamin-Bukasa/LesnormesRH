# LesnormesRH – API REST

API Laravel 13 (PHP 8.3 ou plus) de l'application RH SaaS multi-entreprises.
La branche `Modules_auth` couvre API-01 à API-24 du référentiel (authentification, 2FA, utilisateurs et invitations),
API-26, API-34, et l'inscription publique des entreprises avec paiement en ligne ou validation manuelle.

## Installation

Prérequis : PHP 8.3 ou plus avec l'extension `pdo_pgsql`, et une base PostgreSQL vide, à créer vous-même.
Dans `.env`, renseigner `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD`.
`php artisan migrate` crée ensuite les tables.

```bash
composer install
cp .env.example .env          # renseigner la base de données et SUPER_ADMIN_EMAIL
php artisan key:generate
php artisan migrate --seed    # ajoute un plan fictif « DEMO » hors production
php artisan platform:install  # invite le premier SUPER_ADMIN
php artisan serve
php artisan queue:work        # dans un second terminal : envoie les emails
```

En local, `MAIL_MAILER=log` écrit les emails dans `storage/logs/laravel.log`, liens et codes compris.
Ce mode est refusé en production.

## Parcours

1. L'entreprise choisit un plan (`GET /api/v1/subscription-plans`) et s'inscrit (`POST /api/v1/tenants/register`).
   Elle reste `INACTIVE` et reçoit un `registration_token` pour payer et suivre son inscription.
2. Elle est activée de l'une des deux façons :
   - **`payment_method: ONLINE`** : `POST /tenants/register/payment` renvoie `checkout_url`. Le prestataire notifie
     `POST /payments/webhook/{provider}`, l'API revérifie le paiement auprès de lui, puis active l'entreprise.
   - **`payment_method: MANUAL`** : le SUPER_ADMIN vérifie le paiement, puis appelle `POST /tenants/{id}/approve`
     (ou, sur le serveur, `php artisan tenant:approve {slug} {référence}`).
3. L'administrateur reçoit son invitation (24 h), choisit son mot de passe (`/auth/activate`) et se connecte.
4. Il crée les comptes de son entreprise : `POST /api/v1/users` (`/auth/register` est un alias).

Tout le monde, SUPER_ADMIN compris, se connecte avec son email et son mot de passe.
Un email ne peut servir qu'à un seul compte sur toute la plateforme.

## Paiement en ligne

`PAYMENT_PROVIDER=sandbox` est un prestataire fictif, refusé en production. Pour simuler un paiement :
`php artisan payment:simulate {payment_id}` (ou `--fail`).

Pour un vrai prestataire : implémenter `App\Payments\PaymentGateway`, puis le déclarer dans `config/lesnormes.php`.
En production, planifier `php artisan schedule:run` chaque minute : les paiements dont la notification s'est perdue
sont revérifiés toutes les 5 minutes. Un paiement au statut `REVIEW` demande une vérification humaine.

## Format des réponses

- Succès : `{"data": …}`, avec `meta` pour les listes, ou `{"message": …}`.
- Erreur : `{"code": "USER_LIMIT_REACHED", "message": "…", "errors": {"champ": ["…"]}}`.
  `code` est stable et destiné aux applications clientes ; `errors` n'est présent que pour les erreurs de validation.

Documentation complète : [docs/openapi.json](docs/openapi.json), importable dans Swagger UI ou Postman.

## Mise en production

1. Dans `.env` : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` en HTTPS, `FRONTEND_URL`, la base de données,
   `SUPER_ADMIN_EMAIL`, et `PAYMENT_PROVIDER` vide tant qu'aucun vrai prestataire n'est branché.
   L'API refuse de démarrer avec un réglage de développement.
2. Emails, avec les identifiants donnés par le fournisseur :
   ```
   MAIL_MAILER=smtp
   MAIL_HOST=smtp.fournisseur.com
   MAIL_PORT=587
   MAIL_USERNAME=...
   MAIL_PASSWORD=...
   MAIL_FROM_ADDRESS=no-reply@votredomaine.com
   ```
   Déclarer aussi SPF, DKIM et DMARC dans le DNS du domaine, sinon les emails risquent d'arriver en spam.
3. Garder `php artisan queue:work` actif en permanence (Supervisor ou systemd) : c'est lui qui envoie les emails.
   Le relancer après chaque mise à jour avec `php artisan queue:restart`.
4. Lancer `php artisan schedule:run` chaque minute (cron) : nettoyage quotidien et vérification des paiements.
5. Derrière un proxy ou un répartiteur de charge, renseigner `TRUSTED_PROXIES`. Sinon, tous les visiteurs partagent
   la même adresse IP et se bloquent mutuellement.
6. À chaque mise à jour : `composer install --no-dev -o`, `php artisan migrate --force`, puis `php artisan optimize`
   (met en cache la configuration et les routes). Activer OPcache dans `php.ini`.
7. Créer pour l'API un utilisateur de base de données dédié avec mot de passe, jamais `postgres`.
8. `CORS_ALLOWED_ORIGINS` limite les sites autorisés à appeler l'API (par défaut : `FRONTEND_URL`).

## Tests

```bash
php artisan test
```

Le contrôle critère par critère est dans [docs/criteres-authentification.md](docs/criteres-authentification.md).
Le nom de chaque test indique l'endpoint du référentiel qu'il vérifie (`test_api03_…`).
