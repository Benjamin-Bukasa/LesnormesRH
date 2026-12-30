# Module ATS - LesnormesRH

Stack : **Node.js + Express** (module autonome, collabore avec le module Auth PHP/Laravel via JWT + API REST).

> **Mode sans base de données (défaut actuel)** : les données sont stockées dans des fichiers JSON sous `./data/`
> (`offers.json`, `applications.json`) pour permettre le test via Postman sans PostgreSQL.
> Un schéma PostgreSQL complet existe dans `sql/schema.sql` pour une migration ultérieure.

## Structure

```
backend/Ats/
├── server.js                 # Point d'entrée Express + routes
├── package.json
├── .env.example
├── sql/
│   └── schema.sql            # Schéma PostgreSQL (conforme ATS.md section 9.2)
├── src/
│   ├── config/db.js          # Pool pg (PostgreSQL)
│   ├── middleware/auth.js    # Validation JWT (émis par Laravel) + rôles
│   ├── controllers/
│   │   ├── jobController.js           # Offres d'emploi (CRUD + statut)
│   │   ├── applicationController.js   # Candidatures (formulaire externe)
│   │   ├── atsController.js           # Évaluation, scoring, ranking
│   │   └── dashboardController.js     # Statistiques dashboard
│   └── services/
│       └── atsEngine.js               # Moteur de scoring ATS
└── tests/
    └── postman_collection.json  # Collection Postman pour tests API
```

## Installation (sans base de données)

Le module fonctionne avec un stockage JSON (`./data/*.json`), sans PostgreSQL ni `npm install` de dépendance BDD.

```bash
cd backend/Ats
npm install
npm start        # démarre sur http://localhost:4000
```

Les données sont créées automatiquement au premier démarrage : une offre de démo `OFF-2026-001` (Développeur Web Fullstack) avec 6 critères de sélection et leur pondération (somme = 100 %).

## Flux principal (site externe + ATS, sans BDD)

1. **GET /api/jobs** ou **GET /api/jobs/:id** — le site externe récupère l'offre et ses critères de sélection (pondération incluse).
2. **GET /api/jobs/:id/form-template** — le site externe reçoit le modèle de formulaire dérivé des critères (champs, catégories, obligatoire, type) et génère le formulaire dynamique.
3. **POST /api/applications** — le site externe POSTe les données du formulaire rempli (`candidate` + `raw_form_data`) + documents. L'ATS stocke la candidature en statut `received`.
4. **POST /api/ats/evaluate/:applicationId** — déclenche le moteur de scoring. Résultat : score final (0-100), détail par critère, interprétation, éligibilité. La candidature passe en `analyzed`.
5. **GET /api/ats/ranking/:jobId** — classement des candidatures d'une offre par score décroissant.
6. **PATCH /api/applications/:id/status** — le recruteur met à jour le statut (received → analyzed → preselected → hired, etc.).
7. **GET /api/dashboard/statistics** — statistiques globales.

## Sécurité

- Les routes de gestion (offres, candidatures, évaluation, dashboard) exigent un **JWT** valide émis par le module Auth PHP.
- Rôles supportés : `super_admin`, `recrutement_admin`, `recruteur`, `observateur`.
- Le secret JWT doit correspondre entre Laravel et Node (`.env`).

## Tests Postman

Importer `tests/postman_collection.json` dans Postman. Remplacer `<VOTRE_JWT>` par un token valide et `:id` / `:applicationId` / `:jobId` par les UUID réels.

## Scoring défini par l'administrateur (par offre)

Chaque offre porte ses propres critères de sélection avec leur pondération (`weight`, somme = 100 %), leur caractère obligatoire (`required`) et une valeur attendue. L'administrateur définit tout cela à la création/modification de l'offre (endpoint `POST/PUT /api/jobs` avec le tableau `criteria`).

Au scoring, le moteur lit ces critères et applique : **Score = Σ(note du critère × poids / 100)**. Un critère obligatoire non satisfait rend la candidature non éligible, sans confondre une information manquante avec un critère non satisfait.

## Règles métier (ATS.md)

- Critère obligatoire non satisfait → non éligible.
- Information manquante ≠ critère non satisfait.
- L'ATS est un outil d'aide à la décision, pas un rejet automatique.
- Conformité RDC : non-discrimination, protection des données, candidatures gratuites.
