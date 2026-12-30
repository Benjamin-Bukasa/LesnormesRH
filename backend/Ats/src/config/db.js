const { Pool } = require('pg');
require('dotenv').config();

// Connexion à PostgreSQL via le pool pg (node-postgres)
// Les variables d'environnement sont chargées depuis .env (copie de .env.example)
const pool = new Pool({
  host: process.env.DB_HOST || 'localhost',
  port: parseInt(process.env.DB_PORT, 10) || 5432,
  user: process.env.DB_USER || 'postgres',
  password: process.env.DB_PASSWORD || 'postgres',
  database: process.env.DB_NAME || 'lesnormeshr_ats',
});

// Test de connexion au démarrage (optionnel, utile pour déboguer)
pool.on('connect', () => {
  console.log('[ATS] Connecté à PostgreSQL');
});

pool.on('error', (err) => {
  console.error('[ATS] Erreur inattendue du client PostgreSQL', err);
  process.exit(-1);
});

module.exports = {
  query: (text, params) => pool.query(text, params),
  pool,
};
