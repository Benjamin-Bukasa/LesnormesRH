# Fonctionnement de l'API LesnormesRH

LesnormesRH est une application RH utilisée par plusieurs entreprises, chacune avec son abonnement.
Cette API REST gère les entreprises, leurs abonnements, la connexion et les comptes. Une interface web, une application
mobile ou un autre projet peut l'utiliser.

- **Adresse de base :** `/api/v1`
- **Format :** JSON, dates en UTC (`2026-12-31T10:00:00.000000Z`)
- **Technique :** Laravel 13, PHP 8.3 ou plus, PostgreSQL
- **Installation et mise en production :** [README](../README.md)
- **Détail de chaque champ :** [openapi.json](openapi.json), à ouvrir dans Swagger UI ou Postman

## Les rôles

| Rôle | Qui | Droits |
| --- | --- | --- |
| `SUPER_ADMIN` | Propriétaire de la plateforme | Créer, valider, modifier et suspendre les entreprises, gérer leurs abonnements |
| `TENANT_ADMIN` | Administrateur d'une entreprise | Gérer les comptes, la fiche et l'abonnement de son entreprise |
| `EMPLOYEE` | Employé | Gérer son propre accès : mot de passe, 2FA, profil |

Un compte a un seul rôle et appartient à une seule entreprise. Un email ne sert qu'à un seul compte sur toute la
plateforme. Un compte d'une autre entreprise répond `404`, comme s'il n'existait pas.

## De l'inscription à la première connexion

```mermaid
flowchart TD
    A[L'entreprise choisit un plan et s'inscrit] --> B[Entreprise INACTIVE, abonnement PENDING]
    B -->|Paiement en ligne| C[L'API vérifie le paiement auprès du prestataire]
    B -->|Paiement manuel| D[Le SUPER_ADMIN vérifie et valide]
    C --> E[Entreprise et abonnement ACTIVE]
    D --> E
    E --> F[L'administrateur reçoit un lien valable 24 h]
    F --> G[Il choisit son mot de passe]
    G --> H[Il se connecte et crée les comptes de ses employés]
```

1. `GET /subscription-plans` affiche les plans.
2. `POST /tenants/register` inscrit l'entreprise. La réponse contient un `registration_token`.
3. L'entreprise est activée par l'une des deux voies :
   - **`ONLINE` :** `POST /tenants/register/payment` renvoie l'adresse de paiement (`checkout_url`). L'activation est
     automatique dès que le prestataire confirme.
   - **`MANUAL` :** le SUPER_ADMIN vérifie le virement ou les espèces, puis appelle `POST /tenants/{id}/approve`.
4. `POST /auth/activate` enregistre le mot de passe choisi. Il faut ensuite se connecter.

Aucun vrai prestataire de paiement n'est encore branché. En développement, `php artisan payment:simulate` en simule un.

Le SUPER_ADMIN peut aussi créer lui-même une entreprise avec `POST /tenants`, puis son abonnement avec
`POST /subscriptions`. Un premier email annonce la création ; le lien d'activation utilisable part quand l'abonnement est actif.

Un employé suit le même parcours à partir de l'invitation, envoyée dès que son administrateur crée son compte.

## Connexion

```http
POST /api/v1/auth/login
Content-Type: application/json

{ "email": "awa@acme.com", "password": "une phrase de passe solide" }
```

**Sans 2FA**, la réponse contient les jetons :

```json
{ "data": { "two_factor_required": false, "access_token": "…", "refresh_token": "…", "token_type": "Bearer", "expires_in": 900 } }
```

**Avec 2FA**, elle contient seulement un `challenge_token`. La personne reçoit un code à 6 chiffres par email :

```json
{ "data": { "two_factor_required": true, "challenge_token": "…", "expires_in": 300 } }
```

`POST /auth/2fa/verify` avec `challenge_token` et `otp` renvoie alors les jetons. Le 2FA est obligatoire par défaut
pour le SUPER_ADMIN, et facultatif pour les autres sauf si leur entreprise l'impose.

La connexion est refusée si le compte, l'entreprise ou l'abonnement n'est pas actif.

## Utiliser les jetons

| Jeton | Durée | Usage |
| --- | --- | --- |
| `access_token` | 15 minutes | À envoyer à chaque appel : `Authorization: Bearer …` |
| `refresh_token` | 7 jours, une seule utilisation | `POST /auth/refresh` renvoie deux nouveaux jetons |

À chaque renouvellement, remplacez **les deux** jetons. Réutiliser un ancien `refresh_token` ferme la session, car cela
peut signaler un vol. L'interface ne doit donc pas lancer deux renouvellements en même temps.

Une session dure 30 jours au maximum, même si elle est utilisée. `POST /auth/logout` ferme seulement la session en cours.

## Mot de passe

- **Règle :** de 15 à 128 caractères.
- **Oublié :** `POST /auth/forgot-password` avec l'email. La réponse est la même que le compte existe ou non. Le lien
  reçu dure 15 minutes et sert une fois, avec `POST /auth/reset-password`. Toutes les sessions sont ensuite fermées.
- **Changer en étant connecté :** `PATCH /auth/change-password`. Les autres sessions sont fermées. Avec le 2FA, la
  vérification doit dater de moins de 15 minutes, sinon il faut se reconnecter.

## Gestion des comptes

| Statut | Signification | Compte dans le quota |
| --- | --- | --- |
| `PENDING_ACTIVATION` | Invitation envoyée, mot de passe pas encore choisi | Oui |
| `ACTIVE` | Peut se connecter | Oui |
| `SUSPENDED` | Accès coupé, réactivation possible | Oui |
| `DEACTIVATED` | Accès fermé définitivement | Non |

- Le nombre de comptes est limité par le plan. Au-delà, l'API répond `409 USER_LIMIT_REACHED`.
- Une suspension ou un changement de rôle ferme aussitôt les sessions de la personne.
- Le dernier administrateur actif ne peut être ni suspendu, ni désactivé, ni rétrogradé.

## Abonnements

| Statut | Signification |
| --- | --- |
| `PENDING` | Demandé, paiement pas encore confirmé |
| `ACTIVE` | En cours |
| `SCHEDULED` | Payé, commencera à la fin de la période en cours |
| `CANCELLED` | Annulé ; l'accès reste ouvert jusqu'à la fin de la période payée |
| `EXPIRED` | Terminé |

- **Renouveler :** `POST /subscriptions/{id}/renew` ajoute une période à la suite de la précédente : aucun jour payé n'est perdu.
- **Confirmer le paiement :** en ligne avec `POST /subscriptions/{id}/payment`, ou par le SUPER_ADMIN avec
  `POST /tenants/{id}/approve`. Une référence donnée par l'entreprise est seulement transmise au SUPER_ADMIN : elle n'active rien.
- **SUPER_ADMIN :** s'il donne `payment_reference` en créant ou en renouvelant, l'abonnement est activé aussitôt.
- **Une seule demande en attente** par entreprise, et une référence de paiement ne sert qu'une fois.
- **Après expiration,** plus personne dans l'entreprise ne peut se connecter. Seul le SUPER_ADMIN peut alors renouveler :
  l'interface doit donc prévenir l'administrateur avant la date `access_ends_at`.
- **Suspendre une entreprise** ferme toutes ses sessions sans rien effacer. La réactiver demande un abonnement valide.

## Toutes les routes

### Publiques ou protégées par un jeton reçu

| Route | Rôle |
| --- | --- |
| `GET /subscription-plans` | Lister les plans |
| `POST /tenants/register` | Inscrire une entreprise |
| `POST /tenants/register/payment` | Démarrer ou reprendre le paiement en ligne |
| `POST /tenants/register/status` | Suivre son inscription |
| `POST /payments/webhook/{provider}` | Recevoir une notification du prestataire de paiement |
| `POST /auth/activate` | Activer un compte invité |
| `POST /auth/login` | Se connecter |
| `POST /auth/2fa/verify` | Vérifier le code de connexion |
| `POST /auth/2fa/resend` | Renvoyer un code, après 60 secondes |
| `POST /auth/refresh` | Renouveler les jetons |
| `POST /auth/logout` | Se déconnecter |
| `POST /auth/forgot-password` | Demander un lien de réinitialisation |
| `POST /auth/reset-password` | Choisir un nouveau mot de passe |

### Toute personne connectée

| Route | Rôle |
| --- | --- |
| `GET /auth/me` | Voir son profil et ses droits |
| `PATCH /auth/change-password` | Changer son mot de passe |
| `GET /auth/2fa/status` | Voir l'état du 2FA |
| `POST /auth/2fa/enable`, puis `POST /auth/2fa/confirm` | Activer le 2FA |
| `POST /auth/2fa/disable/request`, puis `POST /auth/2fa/disable` | Désactiver le 2FA |
| `GET /auth/security/logs` | Voir son journal de sécurité |

### Administrateur d'entreprise

| Route | Rôle |
| --- | --- |
| `POST /users` (alias : `POST /auth/register`) | Créer un compte et envoyer l'invitation |
| `GET /users` | Lister et rechercher les comptes |
| `GET /users/{id}` | Voir un compte |
| `PATCH /users/{id}` | Modifier l'identité ou le téléphone |
| `PATCH /users/{id}/status` | Suspendre, réactiver ou désactiver |
| `PATCH /users/{id}/role` | Changer le rôle |
| `POST /users/{id}/invitation/resend` | Renvoyer l'invitation |
| `GET /tenants/{id}` | Voir la fiche de son entreprise |
| `PATCH /tenants/{id}` | Modifier le nom ou l'email de son entreprise |
| `POST /subscriptions` | Demander un abonnement |
| `GET /subscriptions/current` | Voir l'abonnement en cours |
| `GET /subscriptions/usage` | Voir le nombre de comptes utilisés |
| `POST /subscriptions/{id}/renew` | Demander un renouvellement |
| `POST /subscriptions/{id}/payment` | Payer en ligne une demande en attente |
| `POST /subscriptions/{id}/cancel` | Annuler l'abonnement |

### SUPER_ADMIN

| Route | Rôle |
| --- | --- |
| `GET /tenants` | Lister et rechercher les entreprises |
| `POST /tenants` | Créer une entreprise |
| `GET /tenants/{id}` | Voir une entreprise |
| `PATCH /tenants/{id}` | Modifier son nom ou son email |
| `PATCH /tenants/{id}/status` | Suspendre ou réactiver |
| `POST /tenants/{id}/approve` | Valider une inscription ou un renouvellement après paiement |
| `POST /subscriptions` | Créer un abonnement, avec `tenant_id` |
| `POST /subscriptions/{id}/renew`, `/payment` ou `/cancel` | Renouveler, faire payer ou annuler |
| `POST /tenants/{id}/invitation/resend` | Renvoyer l'invitation du premier administrateur |

## Réponses et erreurs

- **Succès :** `{ "data": … }`, avec `meta` pour les listes (`page`, `limit`, `total`, `total_pages`), ou `{ "message": … }`.
- **Erreur :** `{ "code": "VALIDATION_ERROR", "message": "…", "errors": { "email": ["…"] } }`

L'interface doit se baser sur `code`, qui est stable, et non sur le texte de `message`.

| Statut | Signification |
| --- | --- |
| `401` | Identifiants, jeton, lien ou code invalide ou expiré |
| `403` | Droit insuffisant, ou compte, entreprise ou abonnement inactif |
| `404` | Ressource absente ou appartenant à une autre entreprise |
| `409` | Conflit : email déjà utilisé, quota atteint, dernier administrateur, etc. |
| `422` | Champ manquant, invalide ou non autorisé |
| `429` | Trop de tentatives : attendre le nombre de secondes indiqué par `Retry-After` |

## Protections

| Protection | Règle |
| --- | --- |
| Mots de passe erronés | 5 par compte et 30 par adresse IP, puis blocage de 15 minutes |
| Codes 2FA erronés | 5, puis blocage de 15 minutes |
| Mot de passe oublié | 3 demandes par email en 15 minutes |
| Toutes les requêtes | 120 par minute et par compte connecté, sinon par adresse IP |
| Stockage | Mots de passe hachés avec Argon2id ; seules les empreintes des jetons et des codes sont conservées |
| Paiement | Une notification n'est jamais crue : l'API revérifie auprès du prestataire |
| Journal | Connexions, refus et changements sensibles sont enregistrés sans secret |

## Ce qui doit tourner sur le serveur

- **L'API**, derrière HTTPS.
- **`php artisan queue:work`**, en permanence : c'est lui qui envoie les emails.
- **`php artisan schedule:run`**, chaque minute : nettoyage quotidien et vérification des paiements en attente.

L'interface web doit fournir les pages ouvertes par les emails : `/activate`, `/reset-password` et `/signup`. Le jeton se
trouve dans l'adresse, après `#token=`.

## Pas encore disponible

- Le prélèvement automatique : `auto_renew` est enregistré, mais chaque renouvellement doit être demandé et payé.
- Lister les rôles : le `role_id` demandé pour créer un compte n'est donné par aucune route dédiée.
- Un vrai prestataire de paiement.
