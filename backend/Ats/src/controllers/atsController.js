const { v4: uuidv4 } = require('uuid');
const { readApplications, writeApplications, readOffers } = require('../store');
const ATSEngine = require('../services/atsEngine');

/**
 * Contrôleur du moteur ATS — version sans base de données (stockage JSON).
 *
 * POST /api/ats/evaluate/:applicationId : déclenche le scoring, persiste le résultat.
 * GET  /api/ats/evaluations/:id        : récupère la dernière évaluation.
 * GET  /api/ats/ranking/:jobId         : classement des candidatures par score.
 */
class ATSController {
  static async evaluate(req, res) {
    try {
      const { applicationId } = req.params;

      const apps = readApplications();
      const appIndex = apps.findIndex((a) => a.id === applicationId);
      if (appIndex === -1) {
        return res.status(404).json({ code: 'APPLICATION_NOT_FOUND', message: 'Candidature introuvable' });
      }

      const application = apps[appIndex];
      const offers = readOffers();
      const offer = offers.find((o) => o.id === application.job_offer_id);
      if (!offer) return res.status(404).json({ code: 'JOB_NOT_FOUND', message: 'Offre introuvable' });

      const criteria = offer.criteria || [];
      if (criteria.length === 0) {
        return res.status(422).json({ code: 'NO_CRITERIA_CONFIGURED', message: 'Aucun critère configuré pour cette offre' });
      }

      const totalWeight = criteria.reduce((sum, c) => sum + parseFloat(c.weight || 0), 0);
      if (Math.abs(totalWeight - 100) > 0.01) {
        return res.status(422).json({ code: 'INVALID_WEIGHT_SUM', message: 'La somme des poids doit être égale à 100' });
      }

      // Évaluation (logique dans atsEngine)
      const result = ATSEngine.evaluateApplication(application, criteria);

      // Persistance de l'évaluation
      const evaluation = {
        id: uuidv4(),
        application_id: applicationId,
        scoring_version: '1.0',
        total_score: result.total_score,
        interpretation: ATSEngine.interpretScore(result.total_score),
        eligible: result.eligible,
        evaluation_status: 'completed',
        evaluated_at: new Date().toISOString(),
        details: result.details,
      };

      // Remplace l'évaluation précédente si elle existe (conserve l'historique via version)
      apps[appIndex].evaluation = evaluation;
      apps[appIndex].status = 'analyzed';
      apps[appIndex].updated_at = new Date().toISOString();
      writeApplications(apps);

      return res.json({
        data: evaluation,
        message: 'Évaluation ATS effectuée avec succès',
      });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }

  static async getEvaluation(req, res) {
    try {
      const { applicationId } = req.params;
      const apps = readApplications();
      const app = apps.find((a) => a.id === applicationId);
      if (!app) return res.status(404).json({ code: 'APPLICATION_NOT_FOUND', message: 'Candidature introuvable' });

      if (!app.evaluation) {
        return res.status(404).json({ code: 'EVALUATION_NOT_FOUND', message: 'Aucune évaluation pour cette candidature' });
      }
      return res.json({ data: app.evaluation });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }

  static async ranking(req, res) {
    try {
      const { jobId } = req.params;
      const { status, min_score } = req.query;

      const apps = readApplications();
      let rows = apps.filter((a) => a.job_offer_id === jobId);

      if (status) rows = rows.filter((a) => a.status === status);
      if (min_score) rows = rows.filter((a) => a.evaluation && parseFloat(a.evaluation.total_score) >= parseFloat(min_score));

      // Évalue si pas encore évalué (on affiche NULL si aucun score)
      rows = rows.map((a) => ({
        id: a.id,
        application_reference: a.application_reference,
        status: a.status,
        submitted_at: a.submitted_at,
        candidate: a.candidate,
        total_score: a.evaluation ? parseFloat(a.evaluation.total_score) : null,
        interpretation: a.evaluation ? a.evaluation.interpretation : null,
        eligible: a.evaluation ? a.evaluation.eligible : null,
      }));

      rows.sort((a, b) => (b.total_score ?? -1) - (a.total_score ?? -1));

      return res.json({ data: rows, meta: { count: rows.length } });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }
}

module.exports = ATSController;
