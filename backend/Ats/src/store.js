const fs = require('fs');
const path = require('path');

/**
 * Stockage simple pour le module ATS sans base de données.
 *
 * Les données sont persistées dans des fichiers JSON sous ./data pour
 * permettre le test via Postman et l'inspection directe.
 *
 * Structure :
 *   data/offers.json       -> offres d'emploi + critères de sélection (pondération)
 *   data/applications.json -> candidatures + formulaire rempli + évaluations
 */
const DATA_DIR = path.join(__dirname, '..', 'data');
const OFFERS_FILE = path.join(DATA_DIR, 'offers.json');
const APPLICATIONS_FILE = path.join(DATA_DIR, 'applications.json');

function ensureDir() {
  if (!fs.existsSync(DATA_DIR)) fs.mkdirSync(DATA_DIR, { recursive: true });
}

function readJson(file, fallback = []) {
  ensureDir();
  if (!fs.existsSync(file)) {
    fs.writeFileSync(file, JSON.stringify(fallback, null, 2));
    return fallback;
  }
  return JSON.parse(fs.readFileSync(file, 'utf-8'));
}

function writeJson(file, data) {
  ensureDir();
  fs.writeFileSync(file, JSON.stringify(data, null, 2));
}

// Données initiales (seed) : une offre de démonstration avec ses critères
function seed() {
  if (!fs.existsSync(OFFERS_FILE)) {
    const offers = [
      {
        id: '11111111-1111-1111-1111-111111111111',
        company_id: '22222222-2222-2222-2222-222222222222',
        company_name: 'Développement Demo',
        title: 'Développeur Web Fullstack',
        reference: 'OFF-2026-001',
        description: 'Développement d\'applications web sur mesure.',
        responsibilities: 'Concevoir et développer des fonctionnalités web.',
        qualifications: 'Bac+3 en informatique.',
        contract_type: 'CDI',
        location: 'Kinshasa, RDC',
        salary_min: 500,
        salary_max: 900,
        publication_date: new Date().toISOString(),
        deadline: new Date(Date.now() + 30 * 24 * 60 * 60 * 1000).toISOString(),
        status: 'published',
        created_by: '33333333-3333-3333-3333-333333333333',
        created_at: new Date().toISOString(),
        criteria: [
          {
            id: '44444444-4444-4444-4444-444444444441',
            criterion_name: 'Maîtrise de JavaScript',
            category: 'competences',
            description: 'Connaissance technique requise',
            weight: 35,
            required: true,
            evaluation_type: 'manual',
            expected_value: 'JavaScript',
          },
          {
            id: '44444444-4444-4444-4444-444444444442',
            criterion_name: 'Expérience développement web',
            category: 'experience',
            description: 'Nombre d\'années d\'expérience',
            weight: 25,
            required: true,
            evaluation_type: 'manual',
            expected_value: '3',
          },
          {
            id: '44444444-4444-4444-4444-444444444443',
            criterion_name: 'Diplôme informatique',
            category: 'formation',
            description: 'Niveau d\'études souhaité',
            weight: 15,
            required: false,
            evaluation_type: 'manual',
            expected_value: 'Licence',
          },
          {
            id: '44444444-4444-4444-4444-444444444444',
            criterion_name: 'Langue française',
            category: 'langues',
            description: 'Niveau linguistique exigé',
            weight: 10,
            required: true,
            evaluation_type: 'manual',
            expected_value: 'Français',
          },
          {
            id: '44444444-4444-4444-4444-444444444445',
            criterion_name: 'Certification AWS',
            category: 'certifications',
            description: 'Certifications souhaitées',
            weight: 10,
            required: false,
            evaluation_type: 'manual',
            expected_value: 'AWS',
          },
          {
            id: '44444444-4444-4444-4444-444444444446',
            criterion_name: 'Disponibilité',
            category: 'disponibilite',
            description: 'Disponibilité immédiate',
            weight: 5,
            required: false,
            evaluation_type: 'manual',
            expected_value: 'Immédiate',
          },
        ],
      },
    ];
    writeJson(OFFERS_FILE, offers);
  }
}

// Initialisation au chargement du module
seed();

module.exports = {
  DATA_DIR,
  OFFERS_FILE,
  APPLICATIONS_FILE,
  readOffers: () => readJson(OFFERS_FILE),
  writeOffers: (offers) => writeJson(OFFERS_FILE, offers),
  readApplications: () => readJson(APPLICATIONS_FILE),
  writeApplications: (apps) => writeJson(APPLICATIONS_FILE, apps),
};
