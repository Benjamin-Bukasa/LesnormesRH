"# LesnormesRH"

# MODULE DE GESTION DES OFFRES D'EMPLOI ET DE RECRUTEMENT ATS

**Projet :** Plateforme de gestion des ressources humaines  
**Module :** Recruitment Management System  
**Composant principal :** Applicant Tracking System (ATS)  
**Zone juridique principale :** République démocratique du Congo (RDC)

---

# 1\. CONTEXTE ET OBJECTIF DU PROJET

L'entreprise propose des services de gestion des ressources humaines couvrant l'ensemble du cycle de vie professionnel d'un travailleur :

- Publication des offres d'emploi ;
- Réception et traitement des candidatures ;
- Organisation des entretiens ;
- Sélection et recrutement ;
- Gestion administrative du personnel ;
- Gestion des rémunérations ;
- Suivi des contrats ;
- Rupture et licenciement.

Le présent module concerne exclusivement la partie **gestion des offres d'emploi, réception des candidatures et présélection automatisée des candidats (ATS)**.

L'objectif est de développer un système permettant aux administrateurs de créer et publier des offres d'emploi depuis un tableau de bord, tandis que les candidats pourront consulter ces offres sur le site public et soumettre leurs candidatures.

Chaque candidature sera ensuite analysée automatiquement par un moteur ATS qui comparera le profil du candidat aux exigences du poste.

Le résultat sera présenté sous forme de score de correspondance, accompagné d'une explication des critères satisfaits ou non satisfaits.

# 2\. ARCHITECTURE FONCTIONNELLE

Le module est organisé autour de trois espaces principaux.

## 2.1. Dashboard administrateur

Interface privée permettant de gérer :

- Les offres d'emploi ;
- Les descriptions et exigences des postes ;
- Les critères de sélection ;
- Les candidatures reçues ;
- Les résultats du moteur ATS ;
- Le classement des candidats ;
- Les statuts de recrutement ;
- Les statistiques de recrutement.

## 2.2. Site public

Interface accessible sans authentification permettant aux visiteurs de :

- Consulter les offres disponibles ;
- Rechercher des offres par intitulé, catégorie ou localisation ;
- Consulter les détails d'une offre ;
- Accéder au formulaire de candidature ;
- Soumettre une candidature ;
- Recevoir une confirmation de réception.

## 2.3. Moteur ATS (backend)

Service chargé de :

- Recevoir les données des candidatures ;
- Extraire les informations des CV ;
- Structurer les informations professionnelles ;
- Comparer les profils aux exigences des offres ;
- Calculer les scores de correspondance ;
- Classer les candidatures ;
- Enregistrer les résultats et leurs explications.

# 3\. GESTION DES OFFRES D'EMPLOI

L'administrateur doit pouvoir créer, modifier, consulter, publier, dépublier, archiver et clôturer une offre.

## 3.1. Informations générales d'une offre

Chaque offre doit comporter :

- Intitulé du poste ;
- Référence de l'offre ;
- Entreprise cliente ou organisation concernée ;
- Secteur d'activité ;
- Catégorie professionnelle ;
- Nombre de postes disponibles ;
- Description générale ;
- Missions et responsabilités ;
- Profil recherché ;
- Compétences requises ;
- Qualifications souhaitées ;
- Niveau d'études ;
- Expérience professionnelle minimale ;
- Type de contrat ;
- Régime de travail ;
- Lieu de travail ;
- Fourchette salariale, si communiquée ;
- Date de publication ;
- Date limite de candidature ;
- Documents exigés.

Les informations devront être organisées en sections afin de faciliter leur consultation et leur exploitation par le moteur ATS.

## 3.2. Statuts d'une offre

Prévoir les statuts suivants :

- Brouillon ;
- En attente de validation ;
- Publiée ;
- Suspendue ;
- Clôturée ;
- Archivée.

Une offre en brouillon ne doit jamais être visible publiquement.

Une offre clôturée ne doit plus accepter de nouvelles candidatures, sauf réouverture par un administrateur autorisé.

## 3.3. Configuration des critères de sélection

Lors de la création d'une offre, l'administrateur pourra définir les critères qui seront utilisés par le moteur ATS.

Chaque critère devra comporter :

- Un nom ;
- Une description ;
- Une catégorie ;
- Un niveau d'importance ;
- Une pondération ;
- Une valeur attendue ;
- Un caractère obligatoire ou souhaitable ;
- Une méthode d'évaluation.

Exemples :

- Diplôme universitaire en informatique ;
- Maîtrise de JavaScript ;
- Expérience de trois ans en développement web ;
- Connaissance de PostgreSQL ;
- Capacité à travailler en équipe ;
- Maîtrise du français.

Les critères devront être configurables individuellement pour chaque offre.

# 4\. FORMULAIRE DE CANDIDATURE

Chaque offre publiée doit disposer d'une page publique avec un formulaire de candidature associé.

## 4.1. Informations personnelles

Collecter uniquement les informations nécessaires au processus de recrutement :

- Nom ;
- Postnom et prénom ;
- Adresse électronique ;
- Numéro de téléphone ;
- Ville de résidence ;
- Pays de résidence ;
- Disponibilité professionnelle.

Les autres informations personnelles ne devront être demandées que lorsqu'elles sont réellement nécessaires et légalement justifiées.

## 4.2. Formation académique

- Niveau d'études ;
- Domaine de formation ;
- Établissement ;
- Diplôme obtenu ;
- Année d'obtention ;
- Formations complémentaires.

Prévoir la possibilité d'ajouter plusieurs formations.

## 4.3. Expérience professionnelle

Permettre au candidat d'ajouter plusieurs expériences avec :

- Nom de l'entreprise ;
- Fonction occupée ;
- Description des responsabilités ;
- Date de début ;
- Date de fin ;
- Expérience actuelle ou terminée.

Le système devra pouvoir calculer ou estimer l'expérience professionnelle pertinente à partir des périodes renseignées, sans additionner deux fois les périodes qui se chevauchent.

## 4.4. Compétences

Prévoir une liste de compétences sélectionnables et la possibilité d'en ajouter.

Chaque compétence pourra être associée à un niveau :

- Débutant ;
- Intermédiaire ;
- Avancé ;
- Expert.

Les compétences pourront être regroupées par domaine : informatique, gestion, comptabilité, communication, langues, administration, etc.

## 4.5. Documents

Permettre le téléchargement de :

- CV ;
- Lettre de motivation ;
- Diplômes ;
- Attestations de formation ;
- Certificats professionnels ;
- Autres documents demandés par l'offre.

Formats autorisés à définir : PDF, DOC et DOCX, avec contrôle du type réel, de la taille et de la sécurité des fichiers.

## 4.6. Soumission

Avant la soumission, le candidat devra pouvoir vérifier les informations fournies.

Après validation :

1. Le système enregistre la candidature.
2. Un identifiant unique lui est attribué.
3. La candidature est associée à l'offre concernée.
4. Le moteur ATS est déclenché.
5. Un accusé de réception est envoyé au candidat.
6. Le résultat est rendu disponible dans le dashboard.

Une candidature ne doit pas être perdue si le moteur ATS rencontre une erreur. Elle doit rester enregistrée et être réévaluée automatiquement ou manuellement.

# 5\. MOTEUR ATS : ANALYSE ET SCORING

## 5.1. Objectif

Le moteur ATS doit mesurer le degré de correspondance entre le profil d'un candidat et les exigences d'une offre.

Il ne s'agit pas simplement de rechercher des mots-clés dans un CV.

Le système doit tenir compte des compétences, des qualifications, des expériences et des autres critères professionnels définis dans l'offre.

## 5.2. Catégories de critères

Les critères pourront être répartis comme suit :

| Catégorie                 | Éléments évalués                                 |
| ------------------------- | ------------------------------------------------ |
| Formation                 | Diplôme, niveau d'études, spécialisation         |
| Compétences               | Compétences techniques et fonctionnelles         |
| Expérience                | Durée, pertinence et responsabilités             |
| Langues                   | Niveau linguistique exigé                        |
| Certifications            | Certifications et qualifications                 |
| Disponibilité             | Date de disponibilité, préavis                   |
| Exigences opérationnelles | Mobilité ou présence sur site lorsque justifiées |
| Autres critères           | Exigences professionnelles spécifiques au poste  |

Les critères ne doivent pas tous être obligatoires. Leur importance dépend du poste.

## 5.3. Pondération des critères

Chaque offre disposera de son propre système de pondération.

Exemple pour un poste de développeur web :

| Critère                    | Pondération |
| -------------------------- | ----------: |
| Compétences techniques     |        35 % |
| Expérience professionnelle |        25 % |
| Formation académique       |        15 % |
| Réalisation de projets     |        15 % |
| Langues                    |         5 % |
| Certifications             |         5 % |
| **Total**                  |   **100 %** |

Ces valeurs sont des exemples de configuration et ne doivent pas être imposées à toutes les offres.

L'administrateur doit pouvoir modifier les pondérations, à condition que leur somme soit égale à 100 %.

## 5.4. Calcul du score

Chaque critère reçoit une note comprise entre 0 et 100.

Le score final est calculé selon la formule :

Score ATS = Somme des (note du critère × poids du critère).

Exemple :

| Critère         | Note | Poids | Contribution |
| --------------- | ---: | ----: | -----------: |
| Compétences     |   90 |  35 % |         31,5 |
| Expérience      |   80 |  25 % |           20 |
| Formation       |  100 |  15 % |           15 |
| Projets         |   70 |  15 % |         10,5 |
| Langues         |   80 |   5 % |            4 |
| Certifications  |   60 |   5 % |            3 |
| **Score final** |      |       |   **84/100** |

Le candidat obtient un score de correspondance de 84 %.

Le moteur doit également pouvoir signaler les informations manquantes et les critères impossibles à évaluer.

Un critère non renseigné ne doit pas être automatiquement considéré comme satisfait.

## 5.5. Gestion des critères obligatoires

Certains critères peuvent être indispensables pour l'exercice du poste.

Exemples :

- Possession d'un permis de conduire pour un poste qui implique effectivement la conduite ;
- Qualification professionnelle légalement exigée ;
- Autorisation de travailler lorsque la réglementation l'impose ;
- Disponibilité à travailler dans un lieu déterminé, lorsque cette présence est indispensable.

Le moteur devra distinguer :

- Critère satisfait ;
- Critère non satisfait ;
- Critère à vérifier ;
- Information manquante.

Un critère obligatoire non satisfait pourra déclencher un signalement de non-éligibilité à examiner par un recruteur.

Il ne faut pas confondre un critère non renseigné avec un critère non satisfait.

## 5.6. Interprétation des scores

Prévoir des catégories configurables :

- 90 à 100 : Excellente correspondance ;
- 75 à 89 : Très bonne correspondance ;
- 60 à 74 : Correspondance moyenne ;
- 40 à 59 : Faible correspondance ;
- 0 à 39 : Correspondance très faible.

Ces catégories servent à organiser le travail des recruteurs. Elles ne constituent pas des décisions automatiques de recrutement ou de rejet.

## 5.7. Explication des résultats

Le système doit être capable d'expliquer le score obtenu.

Exemple :

**Candidat : Jean Dupont**

Score ATS : 84/100.

Points forts :

- Diplôme correspondant au profil recherché ;
- Bonne expérience en développement web ;
- Maîtrise de JavaScript et React ;
- Plusieurs projets professionnels réalisés.

Points à vérifier :

- Certification demandée non renseignée ;
- Niveau d'anglais à confirmer.

L'administrateur doit pouvoir comprendre pourquoi un candidat a obtenu son score.

## 5.8. Classement des candidatures

Les candidats seront classés selon leur score ATS, du plus élevé au plus faible.

Le classement devra permettre :

- Le tri par score ;
- Le filtrage par offre ;
- Le filtrage par statut ;
- Le filtrage par compétence ;
- Le filtrage par niveau d'études ;
- La recherche par nom ;
- La consultation des candidats présélectionnés.

Le classement doit être recalculable lorsque les critères d'une offre sont modifiés.

Toute nouvelle version d'un scoring devra être conservée afin de maintenir la traçabilité des évaluations précédentes.

# 6\. CONFORMITÉ LÉGALE ET ÉTHIQUE EN RDC

Le système doit être conçu conformément aux textes applicables en République démocratique du Congo.

Références principales :

- Loi n° 015/2002 du 16 octobre 2002 portant Code du travail ;
- Loi n° 16/010 du 15 juillet 2016 modifiant et complétant le Code du travail ;
- Ordonnance-loi n° 23/010 du 13 mars 2023 portant Code du numérique, particulièrement son Livre III ;
- Arrêté ministériel n° 033/CAB/MIN.ET/FMM/JTN/10/2025 relatif aux services privés de placement ;
- Conventions internationales applicables en matière de discrimination dans l'emploi.

## 6.1. Non-discrimination

Le moteur ATS ne doit pas attribuer des points négatifs ou positifs sur la base de caractéristiques personnelles protégées ou sans rapport avec les compétences professionnelles.

Les éléments suivants ne doivent pas constituer des critères ordinaires de classement :

- Sexe ;
- Tribu ;
- Race ;
- Religion ;
- Opinion politique ;
- Origine sociale ;
- État civil ;
- Handicap ;
- Nationalité ;
- Origine géographique.

Une exigence particulière ne pourra être utilisée que si elle repose sur une justification légale et objective applicable au poste.

La localisation géographique peut être prise en compte uniquement lorsqu'une contrainte professionnelle réelle le justifie, par exemple une présence physique obligatoire ou une mobilité nécessaire.

Même dans ce cas, il faut évaluer la disponibilité et la capacité réelle à satisfaire cette exigence, plutôt que favoriser arbitrairement les habitants d'une ville.

## 6.2. Âge et capacité de travailler

Le système devra tenir compte des règles du Code du travail relatives à la capacité de contracter.

Il ne faut pas appliquer une règle simpliste interdisant toutes les candidatures des personnes de moins de 18 ans : la législation prévoit des dispositions particulières pour les travaux légers et salubres ainsi que des conditions spécifiques pour certaines situations.

Les contrôles d'âge et d'éligibilité devront donc être configurés conformément aux règles applicables au poste.

## 6.3. Protection des données personnelles

Les informations collectées doivent être utilisées uniquement dans le cadre du recrutement et des finalités clairement communiquées aux candidats.

Prévoir :

- Une politique de confidentialité accessible ;
- Une information claire sur les données collectées ;
- Une base légale de traitement appropriée ;
- Des contrôles d'accès aux dossiers ;
- Une durée de conservation définie ;
- Une procédure de suppression ou d'anonymisation ;
- La possibilité de rectifier les informations ;
- La protection des documents téléchargés ;
- La traçabilité des accès et des modifications.

Le traitement des données sensibles doit faire l'objet d'une attention particulière et respecter les conditions légales applicables.

Les éventuels transferts de données hors de la RDC devront être vérifiés au regard du Code du numérique.

Les formalités applicables auprès de l'autorité compétente en matière de protection des données devront être vérifiées avant la mise en production.

## 6.4. Gratuité des candidatures

Aucun paiement ne doit être exigé d'un candidat pour consulter une offre ou soumettre une candidature dans le cadre du service privé de placement concerné.

La rémunération des prestations de placement doit être organisée conformément à la réglementation applicable.

## 6.5. Décision humaine

Le moteur ATS est un outil d'aide à la décision.

Il ne doit pas :

- Rejeter automatiquement un candidat sans possibilité de vérification ;
- Déclarer un candidat incompétent sur la seule base d'un score ;
- Présenter une estimation comme une certitude ;
- Prendre une décision définitive à la place du recruteur.

Le recruteur conserve la responsabilité de la présélection finale.

# 7\. DASHBOARD ADMINISTRATEUR

## 7.1. Vue d'ensemble

La page d'accueil du dashboard devra présenter :

- Nombre total d'offres ;
- Offres publiées ;
- Offres clôturées ;
- Nombre total de candidatures ;
- Candidatures en attente d'analyse ;
- Candidats présélectionnés ;
- Candidatures en cours de traitement ;
- Statistiques par offre.

## 7.2. Gestion des candidatures

Créer une interface permettant de visualiser les candidatures sous forme de tableau.

Colonnes recommandées :

- Identifiant ;
- Nom du candidat ;
- Offre concernée ;
- Date de candidature ;
- Niveau d'études ;
- Expérience ;
- Score ATS ;
- Statut ;
- Actions.

Actions disponibles :

- Consulter le profil ;
- Consulter le CV ;
- Visualiser le détail du scoring ;
- Modifier le statut ;
- Ajouter une note interne ;
- Ajouter un commentaire ;
- Marquer comme présélectionné ;
- Exporter les résultats selon les autorisations.

## 7.3. Statuts des candidatures

Prévoir les statuts suivants :

1. Reçue ;
2. En attente d'analyse ;
3. Analysée ;
4. À vérifier ;
5. Présélectionnée ;
6. En attente d'entretien ;
7. Retenue ;
8. Non retenue ;
9. Retirée par le candidat ;
10. Archivée.

Les changements de statut doivent être enregistrés dans un historique.

## 7.4. Fiche détaillée du candidat

La fiche candidat devra afficher :

- Informations personnelles ;
- Formation ;
- Expérience ;
- Compétences ;
- Documents ;
- Score global ;
- Détail des scores ;
- Points forts ;
- Points à vérifier ;
- Historique des actions ;
- Notes internes.

# 8\. GESTION DES UTILISATEURS ET DES AUTORISATIONS

Le dashboard doit disposer d'un système d'authentification sécurisé.

Prévoir différents rôles :

**Super administrateur**

- Accès à l'ensemble du module ;
- Gestion des utilisateurs ;
- Configuration générale.

**Administrateur recrutement**

- Création et gestion des offres ;
- Consultation des candidatures ;
- Configuration des critères ATS.

**Recruteur**

- Consultation des candidats autorisés ;
- Évaluation des candidatures ;
- Mise à jour des statuts ;
- Ajout de commentaires.

**Observateur**

- Consultation des informations autorisées ;
- Aucun droit de modification.

Les autorisations doivent être contrôlées côté serveur et pas uniquement dans l'interface.

# 9\. ARCHITECTURE TECHNIQUE

L'application devra être construite avec une architecture modulaire séparant clairement le frontend, le backend et le moteur ATS.

Architecture indicative :

- Frontend : application web responsive ;
- Backend : API REST ;
- Base de données : système relationnel ;
- Stockage : documents et CV ;
- Service ATS : traitement et scoring ;
- Service de notification : courriels et confirmations.

Les technologies exactes devront être définies en fonction de l'architecture globale de l'entreprise.

## 9.1. Modules backend

Organiser le backend en modules indépendants :

- Authentication ;
- Users ;
- Roles \& Permissions ;
- Companies ;
- Job Offers ;
- Job Requirements ;
- Applications ;
- Candidate Profiles ;
- Candidate Documents ;
- ATS Engine ;
- Scoring Rules ;
- Application Ranking ;
- Notifications ;
- Audit Logs ;
- Reports.

## 9.2. Modèle de données indicatif

Prévoir au minimum les entités suivantes :

**users**

- id
- name
- email
- password_hash
- role_id
- status
- created_at

**roles**

- id
- name
- permissions

**companies**

- id
- name
- sector
- contact_information

**job_offers**

- id
- company_id
- title
- reference
- description
- responsibilities
- qualifications
- contract_type
- location
- salary_min
- salary_max
- publication_date
- deadline
- status
- created_by

**job_criteria**

- id
- job_offer_id
- criterion_name
- category
- description
- weight
- required
- evaluation_type
- expected_value

**candidates**

- id
- first_name
- last_name
- email
- phone
- location
- created_at

**applications**

- id
- candidate_id
- job_offer_id
- application_reference
- status
- submitted_at

**candidate_educations**

- id
- candidate_id
- institution
- degree
- field
- graduation_year

**candidate_experiences**

- id
- candidate_id
- company
- position
- description
- start_date
- end_date

**candidate_skills**

- id
- candidate_id
- skill_name
- proficiency_level

**candidate_documents**

- id
- candidate_id
- application_id
- document_type
- storage_path
- uploaded_at

**ats_evaluations**

- id
- application_id
- scoring_version
- total_score
- evaluation_status
- evaluated_at

**ats_evaluation_details**

- id
- evaluation_id
- criterion_id
- score
- weight
- contribution
- explanation

**application_history**

- id
- application_id
- previous_status
- new_status
- changed_by
- comment
- created_at

**audit_logs**

- id
- user_id
- action
- entity_type
- entity_id
- timestamp

Les tables pourront être adaptées au modèle relationnel final, en conservant les relations et les principes de traçabilité.

# 10\. API ET FLUX DE TRAITEMENT

Prévoir des routes API organisées par domaine.

Exemples :

**Offres**

- GET /api/jobs
- GET /api/jobs/:id
- POST /api/jobs
- PUT /api/jobs/:id
- PATCH /api/jobs/:id/status
- DELETE /api/jobs/:id

**Candidatures**

- POST /api/applications
- GET /api/applications
- GET /api/applications/:id
- PATCH /api/applications/:id/status

**ATS**

- POST /api/ats/evaluate/:applicationId
- GET /api/ats/evaluations/:applicationId
- GET /api/ats/ranking/:jobId

**Dashboard**

- GET /api/dashboard/statistics
- GET /api/dashboard/jobs
- GET /api/dashboard/applications

Ces routes sont indicatives et devront être protégées par les autorisations appropriées.

# 11\. SÉCURITÉ ET FIABILITÉ

Le système devra intégrer :

- Hashage sécurisé des mots de passe ;
- Authentification et gestion des sessions ;
- Contrôle des permissions ;
- Validation des données côté frontend et backend ;
- Protection contre les injections SQL ;
- Protection contre les attaques XSS et CSRF selon le mécanisme d'authentification ;
- Limitation des tentatives de connexion ;
- Validation des fichiers téléchargés ;
- Stockage privé des CV ;
- URLs temporaires pour consulter les documents ;
- Sauvegardes régulières ;
- Journalisation des actions sensibles ;
- Gestion des erreurs ;
- Protection contre les soumissions automatisées abusives.

Les documents des candidats ne doivent jamais être accessibles publiquement par une simple URL permanente.

# 12\. INTELLIGENCE ARTIFICIELLE ET EXTRACTION DES CV

Le système pourra intégrer progressivement des outils d'intelligence artificielle.

Fonctionnalités envisageables :

- Extraction automatique des informations d'un CV ;
- Identification des compétences ;
- Identification des diplômes ;
- Extraction des expériences ;
- Détection des mots-clés professionnels ;
- Mise en correspondance sémantique entre CV et description du poste ;
- Génération d'un résumé du profil ;
- Suggestions de points à vérifier.

L'IA ne doit pas inventer des informations absentes du CV.

Les données extraites doivent pouvoir être vérifiées et corrigées par le candidat ou le recruteur.

Le scoring déterministe, basé sur des règles explicites et configurables, doit rester la référence du calcul. L'IA peut enrichir l'analyse, mais ses résultats doivent être identifiables et contrôlables.

# 13\. EXPÉRIENCE UTILISATEUR ET DESIGN

Le dashboard doit proposer une interface professionnelle, moderne et responsive.

Principes :

- Navigation claire ;
- Tableau de bord synthétique ;
- Tableaux avec recherche et filtres ;
- Formulaires organisés en étapes ;
- Indicateurs visuels de progression ;
- Affichage clair des scores ATS ;
- Fiche candidat détaillée ;
- Gestion simple des offres ;
- Notifications compréhensibles ;
- Compatibilité mobile, tablette et ordinateur.

Le site public doit être accessible, rapide et facile à utiliser, notamment sur les connexions mobiles.

# 14\. TESTS ET VALIDATION

Avant la mise en production, prévoir des tests couvrant :

- Création d'une offre ;
- Modification d'une offre ;
- Publication d'une offre ;
- Clôture d'une offre ;
- Soumission d'une candidature ;
- Validation des documents ;
- Extraction des informations du CV ;
- Calcul du score ATS ;
- Gestion des critères obligatoires ;
- Classement des candidats ;
- Modification des statuts ;
- Gestion des rôles ;
- Protection des données ;
- Gestion des erreurs du moteur ATS.

Les tests devront également vérifier que deux candidats présentant les mêmes qualifications obtiennent des résultats cohérents, indépendamment de leurs caractéristiques personnelles non pertinentes.

# 15\. ORDRE DE DÉVELOPPEMENT RECOMMANDÉ

Le développement doit suivre les étapes suivantes :

**PHASE 1 — Fondations**

- Initialisation du projet ;
- Configuration de la base de données ;
- Authentification ;
- Gestion des utilisateurs et permissions.

**PHASE 2 — Gestion des offres**

- Dashboard ;
- Création des offres ;
- Configuration des critères ; un instant tt t‹a
- Publication et gestion des offres.

**PHASE 3 — Candidatures**

- Pages publiques des offres ;
- Formulaires de candidature ;
- Gestion des profils ;
- Téléchargement des documents.

**PHASE 4 — Moteur ATS**

- Configuration des pondérations ;
- Évaluation des critères ;
- Calcul des scores ;
- Classement ;
- Explication des résultats.

**PHASE 5 — Dashboard de recrutement**

- Liste des candidatures ;
- Fiches détaillées ;
- Filtres et recherche ;
- Gestion des statuts ;
- Statistiques.

**PHASE 6 — Optimisation**

- Extraction automatique des CV ;
- Enrichissement par IA ;
- Notifications ;
- Tests de sécurité ;
- Optimisation des performances ;
- Déploiement.

# 16\. CRITÈRES DE RÉUSSITE DU MODULE

Le module sera considéré comme fonctionnel lorsque :

1. Un administrateur pourra créer et publier une offre depuis le dashboard.
2. L'offre apparaîtra automatiquement sur le site public.
3. Un candidat pourra consulter l'offre et soumettre une candidature.
4. Les informations et documents seront correctement enregistrés.
5. Le moteur ATS analysera la candidature en fonction des critères de l'offre.
6. Un score de correspondance sera calculé et expliqué.
7. Les candidatures pourront être classées et filtrées.
8. Un recruteur pourra consulter et traiter chaque candidature.
9. Les décisions humaines et les modifications de statut seront traçables.
10. Les données des candidats seront protégées.

---

# 17\. CONSIGNES GÉNÉRALES D'EXÉCUTION

Le présent README constitue la référence fonctionnelle et technique du module.

Toute implémentation devra respecter les principes suivants :

- Ne pas développer toutes les fonctionnalités dans un seul composant ou fichier.
- Utiliser une architecture modulaire et maintenable.
- Séparer les règles métier du code d'interface.
- Ne pas coder les pondérations ATS en dur.
- Permettre la configuration des critères par offre.
- Ne jamais considérer le score ATS comme une décision définitive.
- Respecter les règles de protection des données personnelles.
- Prévoir la gestion des erreurs et les validations nécessaires.
- Maintenir la cohérence entre le site public, le dashboard et le backend.
- Documenter les API et les principales règles métier.
- Développer progressivement et tester chaque module avant de passer au suivant.

**OBJECTIF FINAL**

Construire un système professionnel de recrutement dans lequel l'administrateur gère les offres depuis un dashboard centralisé, les candidats postulent depuis le site public et un moteur ATS analyse automatiquement chaque candidature pour fournir aux recruteurs un classement intelligent, transparent, explicable et conforme aux exigences professionnelles et légales applicables en République démocratique du Congo.
