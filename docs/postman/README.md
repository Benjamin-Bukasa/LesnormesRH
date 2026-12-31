# Tests Postman

- `LesnormesRH.postman_collection.json` : les requêtes et leurs vérifications automatiques
- `LesnormesRH-local.postman_environment.json` : les réglages locaux (adresses, mots de passe de test)

N'utilisez cette collection que sur une base de test : elle crée des entreprises et des comptes fictifs.

## Préparation

1. Installer [Mailpit](https://mailpit.axllent.org), une boîte mail de test. La collection y lit les liens et les codes.
2. Dans `.env` :
   ```
   MAIL_MAILER=smtp
   MAIL_HOST=127.0.0.1
   MAIL_PORT=1025
   SUPER_ADMIN_EMAIL=root@example.com
   PAYMENT_PROVIDER=sandbox
   ```
3. Lancer Mailpit, puis chaque commande longue dans son propre terminal :
   ```bash
   php artisan migrate --seed
   php artisan platform:install
   php artisan serve
   php artisan queue:work
   ```

## Exécution dans Postman

1. **Import** : choisir les deux fichiers, puis sélectionner l'environnement « LesnormesRH local ».
2. Clic droit sur le dossier **0. Préparation**, puis **Run**. Le compte SUPER_ADMIN ne s'active qu'une fois :
   pour recommencer plus tard, ne relancer que les deux connexions et la suite.
3. Exécuter le dossier **1. Inscription, validation et paiement**.
4. Simuler le paiement, avec la valeur `payment_id` affichée dans l'environnement :
   ```bash
   php artisan payment:simulate PAYMENT_ID
   ```
5. Renseigner `employee_role_id` dans l'environnement. L'API n'a pas encore de route pour lister les rôles,
   il faut donc le lire en base (`tenant_id` est affiché dans l'environnement) :
   ```sql
   SELECT id FROM roles WHERE tenant_id = 'TENANT_ID' AND code = 'EMPLOYEE';
   ```
6. Exécuter les dossiers **1b**, **2**, **3**, **4** puis **5**, dans cet ordre.

Les tests s'enchaînent : lancer les dossiers entiers plutôt que les requêtes une par une.
Des exécutions répétées peuvent déclencher les limites anti-abus (réponse 429) : attendre 15 minutes,
ou une heure pour les inscriptions.
