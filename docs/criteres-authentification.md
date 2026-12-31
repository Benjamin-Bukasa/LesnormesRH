# Critères d'acceptation : authentification (API-01 à API-17)

87 critères contrôlés : 85 par un test automatique, 2 par un essai manuel de requêtes simultanées.
Le test cité est la preuve principale de chaque critère. Lancer les tests : `php artisan test`.

Ce document prépare la recette. La validation finale revient au responsable QA et au Product Owner.

## Choix à valider

- **Inscription publique :** les entreprises peuvent s'inscrire elles-mêmes, contrairement aux règles du référentiel (API-25-01).
- **Connexion et mot de passe oublié (API-03, API-12) :** seul l'email est demandé, sans `tenant_slug`, contrairement au référentiel.
- **Email unique (API-01-09) :** un email ne sert qu'à un seul compte sur toute la plateforme, et non plus par entreprise. Un compte désactivé ou une inscription non payée garde son email.
- **Codes HTTP :** un lien d'activation invalide renvoie toujours 401, jamais 400. `POST /auth/refresh` peut aussi renvoyer 422.
- **2FA récent (API-14-01) :** il doit dater de moins de 15 minutes. Sinon, il faut se reconnecter avant de changer de mot de passe.
- **Durée de session (API-15) :** 7 jours sans activité, et 30 jours au total même en cas d'activité. Le référentiel ne fixe pas de durée totale.
- **Mots de passe et codes :** les durées et limites proposées par le référentiel sont appliquées telles quelles.

## Contrôles transversaux encore ouverts

- **QA-10 :** les essais de requêtes simultanées ne sont pas encore automatisés. Ils ont été faits à la main sur PostgreSQL 17 le 31/12/2026.
- **QA-11 :** la revue de code reste à faire.
- **QA-12 :** le déploiement en recette et l'analyse de vulnérabilités restent à faire.

## API-01

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-01-01 | JWT et permission exigés | `test_api01_requires_jwt_and_permission` |
| API-01-02 | Champs interdits refusés, entreprise déduite de la session | `test_api01_refuses_forbidden_and_invalid_fields` |
| API-01-03 | Tentatives entre entreprises refusées et auditées | `test_api01_cross_tenant_role_and_employee_are_refused_and_audited` |
| API-01-04 | Entreprise active et abonnement valide | `test_api01_expired_or_cancelled_subscription` |
| API-01-05 | Abonnement expiré : 403, aucun compte créé | `test_api01_expired_or_cancelled_subscription` |
| API-01-06 | Quota atteint : 409 | `test_api01_quota_counts_pending_and_suspended_but_not_deactivated` |
| API-01-07 | Réservation de place atomique | Essai manuel, requêtes simultanées sur PostgreSQL 17 (31/12/2026) |
| API-01-08 | Champs requis validés | `test_api01_refuses_forbidden_and_invalid_fields` |
| API-01-09 | Email normalisé et unique en base | `test_api01_email_is_unique_on_the_whole_platform` |
| API-01-10 | Téléphone et UUID vérifiés | `test_api01_refuses_forbidden_and_invalid_fields` |
| API-01-11 | Rôle limité aux droits de l'administrateur | `test_api01_role_cannot_exceed_the_creator_rights` |
| API-01-12 | Employé de la même entreprise | `test_api01_cross_tenant_role_and_employee_are_refused_and_audited` |
| API-01-13 | UUID, auteur, dates et statut | `test_api01_18_creates_a_pending_account_with_an_invitation` |
| API-01-14 | Invitation de 24 h à usage unique | `test_api02_rejects_invalid_expired_revoked_tokens_and_weak_passwords` |
| API-01-15 | Jeton protégé, aucun mot de passe temporaire | `test_api01_18_creates_a_pending_account_with_an_invitation` |
| API-01-16 | Échec email : compte en attente, renvoi possible | `test_api01_mail_failure_keeps_the_account_pending_and_allows_resend` |
| API-01-17 | Réponse 201 avec l'état de l'invitation | `test_api01_18_creates_a_pending_account_with_an_invitation` |
| API-01-18 | Politique 2FA appliquée | `test_api01_18_new_accounts_follow_the_tenant_2fa_policy` |

## API-02

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-02-01 | Jeton valide exigé | `test_api02_rejects_invalid_expired_revoked_tokens_and_weak_passwords` |
| API-02-02 | Politique de mot de passe et confirmation | `test_api02_rejects_invalid_expired_revoked_tokens_and_weak_passwords` |
| API-02-03 | Argon2id, compte actif, email vérifié | `test_api02_activation_sets_argon2id_password_once_and_returns_no_token` |
| API-02-04 | Jeton consommé une seule fois | `test_api02_activation_sets_argon2id_password_once_and_returns_no_token` |
| API-02-05 | Entreprise et compte autorisés | `test_api02_requires_usable_tenant_and_a_token_of_the_right_purpose`, `test_api02_05_a_deactivated_account_cannot_be_activated` |
| API-02-06 | Aucun secret dans la réponse | `test_api02_activation_sets_argon2id_password_once_and_returns_no_token` |

## API-03

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-03-01 | Erreurs génériques | `test_api03_credential_errors_are_identical` |
| API-03-02 | Compte, entreprise et abonnement vérifiés | `test_api03_blocks_inactive_account_tenant_and_subscription` |
| API-03-03 | Challenge et code si 2FA | `test_api03_tenant_policy_forces_the_challenge` |
| API-03-04 | Aucun jeton définitif avant le code | `test_api03_login_returns_only_a_challenge` |
| API-03-05 | Jetons et date de connexion sans 2FA | `test_api03_login_without_2fa_returns_both_tokens` |
| API-03-06 | Limites par compte et par IP, audit | `test_api03_blocks_after_five_failures_even_with_the_right_password`, `test_api03_limits_by_ip_across_accounts`, `test_api03_credential_errors_are_identical` |

## API-04

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-04-01 | Seule la session visée est fermée | `test_api04_logout_only_closes_the_referenced_session` |
| API-04-02 | Jeton de renouvellement révoqué | `test_api04_logout_only_closes_the_referenced_session` |
| API-04-03 | Jeton d'accès invalidé | `test_api04_logout_only_closes_the_referenced_session` |
| API-04-04 | Déconnexion journalisée | `test_api04_logout_only_closes_the_referenced_session` |

## API-05

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-05-01 | Challenge lié au motif, 5 minutes | `test_api05_challenge_expires_after_five_minutes` |
| API-05-02 | Code à usage unique, zéros conservés | `test_api05_leading_zeros_are_kept` |
| API-05-03 | 5 échecs : blocage de 15 minutes | `test_api05_five_failures_lock_even_across_challenges_and_resends` |
| API-05-04 | Consommation atomique | Essai manuel, requêtes simultanées sur PostgreSQL 17 (31/12/2026) |
| API-05-05 | Droits revérifiés | `test_api05_rechecks_account_and_tenant` |
| API-05-06 | Jetons renvoyés après succès | `test_api05_otp_opens_a_session_once` |

## API-06

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-06-01 | Challenge valide et compte concerné | `test_api06_01_no_code_is_resent_to_a_suspended_account` |
| API-06-02 | Nouveau code après 60 s, ancien invalidé | `test_api06_resend_replaces_the_code_and_is_limited` |
| API-06-03 | Le challenge ne se prolonge pas indéfiniment | `test_api06_resends_cannot_extend_the_challenge_beyond_its_cap` |
| API-06-04 | Limites cumulées | `test_api05_five_failures_lock_even_across_challenges_and_resends` |
| API-06-05 | Ni code ni email dans la réponse | `test_api06_resend_replaces_the_code_and_is_limited`, `test_api06_05_every_code_sent_is_logged_without_the_code` |

## API-07

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-07-01 | Compte actif et vérifié | `test_api03_blocks_inactive_account_tenant_and_subscription` |
| API-07-02 | Mot de passe validé, 409 si déjà actif | `test_api07_08_enable_requires_password_then_code` |
| API-07-03 | Challenge et code créés | `test_api07_08_enable_requires_password_then_code` |
| API-07-04 | Inactif jusqu'à la confirmation | `test_api07_08_enable_requires_password_then_code` |

## API-08

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-08-01 | Challenge lié à la session et au motif | `test_api07_08_enable_requires_password_then_code`, `test_api08_01_a_login_challenge_cannot_enable_2fa` |
| API-08-02 | Expiration appliquée | `test_api08_api10_changes_are_notified_and_limits_apply` |
| API-08-03 | Statut et date mis à jour | `test_api07_08_enable_requires_password_then_code` |
| API-08-04 | Notification et audit | `test_api08_api10_changes_are_notified_and_limits_apply` |

## API-09

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-09-01 | Refus si l'entreprise impose le 2FA | `test_api09_10_refused_when_the_tenant_requires_2fa` |
| API-09-02 | Mot de passe exigé | `test_api09_10_disable_requires_password_and_code` |
| API-09-03 | Code envoyé, mêmes limites | `test_api08_api10_changes_are_notified_and_limits_apply` |
| API-09-04 | Protection active jusqu'à la confirmation | `test_api09_10_disable_requires_password_and_code` |

## API-10

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-10-01 | Mot de passe et challenge valides | `test_api09_10_disable_requires_password_and_code` |
| API-10-02 | Refus si 2FA imposé ou code invalide | `test_api09_10_refused_when_the_tenant_requires_2fa` |
| API-10-03 | Challenges obsolètes révoqués | `test_api08_api10_changes_are_notified_and_limits_apply` |
| API-10-04 | Autres sessions fermées, notification, audit | `test_api09_10_disable_requires_password_and_code` |

## API-11

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-11-01 | Statut du compte connecté | `test_api07_08_enable_requires_password_then_code` |
| API-11-02 | Champs exposés | `test_api11_status_exposes_only_the_expected_fields` |
| API-11-03 | Aucun secret, statut à jour | `test_api11_status_exposes_only_the_expected_fields`, `test_api07_08_enable_requires_password_then_code` |

## API-12

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-12-01 | Réponse et durée identiques | `test_api12_response_never_reveals_the_account`, `test_api12_01_the_request_does_the_same_work_for_unknown_accounts` |
| API-12-02 | Jeton à usage unique envoyé | `test_api13_reset_is_single_use_and_closes_all_sessions` |
| API-12-03 | Motif et durée de 15 minutes | `test_api13_token_expires_after_15_minutes`, `test_api02_requires_usable_tenant_and_a_token_of_the_right_purpose` |
| API-12-04 | Demandes limitées | `test_api12_requests_are_limited` |

## API-13

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-13-01 | Jeton valide exigé | `test_api13_token_expires_after_15_minutes` |
| API-13-02 | Politique et confirmation | `test_api13_reset_is_single_use_and_closes_all_sessions` |
| API-13-03 | Autres jetons et sessions révoqués | `test_api13_03_04_reset_revokes_other_links_and_keeps_2fa` |
| API-13-04 | 2FA inchangé | `test_api13_03_04_reset_revokes_other_links_and_keeps_2fa` |
| API-13-05 | Avis de sécurité envoyé | `test_api13_reset_is_single_use_and_closes_all_sessions` |

## API-14

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-14-01 | Mot de passe actuel et 2FA récent | `test_api14_requires_a_recent_2fa` |
| API-14-02 | Politique et confirmation | `test_api14_change_password_keeps_only_the_current_session` |
| API-14-03 | Autres sessions et liens révoqués | `test_api14_03_04_change_revokes_reset_links_and_notifies` |
| API-14-04 | Audit et notification | `test_api14_03_04_change_revokes_reset_links_and_notifies` |

## API-15

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-15-01 | Jeton valide exigé | `test_api15_rechecks_expiry_account_tenant_and_2fa` |
| API-15-02 | Compte, entreprise et 2FA revérifiés | `test_api15_rechecks_expiry_account_tenant_and_2fa` |
| API-15-03 | Rotation et détection de réutilisation | `test_api15_refresh_rotates_and_reuse_closes_the_session` |
| API-15-04 | Aucun contournement du 2FA | `test_api15_rechecks_expiry_account_tenant_and_2fa` |

## API-16

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-16-01 | Profil du compte connecté | `test_api16_me_exposes_profile_without_secrets` |
| API-16-02 | Champs attendus | `test_api16_me_exposes_profile_without_secrets` |
| API-16-03 | Aucun secret | `test_api16_me_exposes_profile_without_secrets` |

## API-17

| Critère | Vérifie | Preuve |
| --- | --- | --- |
| API-17-01 | Événements personnels uniquement | `test_api17_logs_are_personal_filtered_and_paginated` |
| API-17-02 | Pagination, filtres et ordre | `test_api17_logs_are_personal_filtered_and_paginated` |
| API-17-03 | Contenu sans secret | `test_api17_logs_are_personal_filtered_and_paginated` |
