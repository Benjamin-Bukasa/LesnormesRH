const express = require('express');
const cors = require('cors');
const helmet = require('helmet');
require('dotenv').config();

const jobController = require('./src/controllers/jobController');
const applicationController = require('./src/controllers/applicationController');
const atsController = require('./src/controllers/atsController');
const dashboardController = require('./src/controllers/dashboardController');

const app = express();
const PORT = process.env.PORT || 4000;

// Middlewares globaux
app.use(helmet());
app.use(cors({ origin: process.env.CORS_ORIGIN || '*' }));
app.use(express.json());

// Route de santé
app.get('/health', (req, res) => {
  res.json({ status: 'ok', service: 'lesnormeshr-ats', timestamp: new Date() });
});

// ============================================================================
// API PUBLIQUE - Offres d'emploi (consultation par le site externe)
// ============================================================================
app.get('/api/jobs', jobController.index);
app.get('/api/jobs/:id', jobController.show);
app.get('/api/jobs/:id/form-template', jobController.formTemplate);

// ============================================================================
// API PROTÉGÉE - Gestion des offres (admin / recruteur)
// ============================================================================
app.post('/api/jobs', jobController.store);
app.put('/api/jobs/:id', jobController.update);
app.patch('/api/jobs/:id/status', jobController.changeStatus);
app.delete('/api/jobs/:id', jobController.destroy);

// ============================================================================
// API - Candidatures (soumission depuis site externe + gestion recruteur)
// ============================================================================
app.post('/api/applications', applicationController.store);
app.get('/api/applications', applicationController.index);
app.get('/api/applications/:id', applicationController.show);
app.patch('/api/applications/:id/status', applicationController.changeStatus);

// ============================================================================
// API - Moteur ATS (évaluation, scoring, ranking)
// ============================================================================
app.post('/api/ats/evaluate/:applicationId', atsController.evaluate);
app.get('/api/ats/evaluations/:applicationId', atsController.getEvaluation);
app.get('/api/ats/ranking/:jobId', atsController.ranking);

// ============================================================================
// API - Dashboard de recrutement
// ============================================================================
app.get('/api/dashboard/statistics', dashboardController.statistics);
app.get('/api/dashboard/jobs', dashboardController.jobs);
app.get('/api/dashboard/applications', dashboardController.applications);

// Gestion d'erreur 404
app.use((req, res) => {
  res.status(404).json({ code: 'NOT_FOUND', message: 'Route non trouvée' });
});

// Gestion d'erreur globale
app.use((err, req, res, next) => {
  console.error(err);
  res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
});

app.listen(PORT, () => {
  console.log(`[ATS] Serveur démarré sur http://localhost:${PORT} (stockage JSON, sans base de données)`);
});

module.exports = app;
