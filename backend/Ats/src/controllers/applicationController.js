const { v4: uuidv4 } = require('uuid');
const { readApplications, writeApplications, readOffers } = require('../store');

/**
 * Contrôleur des candidatures — version sans base de données (stockage JSON).
 *
 * POST /api/applications : le site externe soumet le formulaire rempli
 * (candidate + raw_form_data). L'ATS stocke la candidature et peut être
 * déclenché ensuite via POST /api/ats/evaluate/:id.
 */
class ApplicationController {
  static async store(req, res) {
    try {
      const { candidate, job_offer_id, raw_form_data = {}, documents = [] } = req.body;

      if (!job_offer_id || !candidate || !candidate.email) {
        return res.status(400).json({
          code: 'VALIDATION_ERROR',
          message: 'Champs requis : candidate (avec email), job_offer_id',
        });
      }

      const offers = readOffers();
      const offer = offers.find((o) => o.id === job_offer_id);
      if (!offer) {
        return res.status(404).json({ code: 'JOB_NOT_FOUND', message: 'Offre introuvable' });
      }

      const applications = readApplications();

      const newApplication = {
        id: uuidv4(),
        candidate: {
          first_name: candidate.first_name,
          last_name: candidate.last_name,
          email: candidate.email,
          phone: candidate.phone || '',
          city: candidate.city || '',
          country: candidate.country || '',
          availability: candidate.availability || '',
        },
        job_offer_id,
        application_reference: `APP-${Date.now()}`,
        status: 'received',
        raw_form_data,
        documents,
        submitted_at: new Date().toISOString(),
        updated_at: new Date().toISOString(),
      };

      applications.push(newApplication);
      writeApplications(applications);

      return res.status(201).json({
        data: {
          id: newApplication.id,
          application_reference: newApplication.application_reference,
          status: newApplication.status,
          job_offer_id,
          submitted_at: newApplication.submitted_at,
        },
        message: 'Candidature enregistrée. Déclenchez l\'évaluation ATS via POST /api/ats/evaluate/:id',
      });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }

  static async index(req, res) {
    try {
      const { job_offer_id, status, search } = req.query;
      let apps = readApplications();

      if (job_offer_id) apps = apps.filter((a) => a.job_offer_id === job_offer_id);
      if (status) apps = apps.filter((a) => a.status === status);
      if (search) {
        const s = search.toLowerCase();
        apps = apps.filter(
          (a) =>
            (a.candidate.first_name + a.candidate.last_name + a.candidate.email)
              .toLowerCase().includes(s)
        );
      }

      apps = apps.sort((a, b) => new Date(b.submitted_at) - new Date(a.submitted_at));
      return res.json({ data: apps, meta: { count: apps.length } });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }

  static async show(req, res) {
    try {
      const { id } = req.params;
      const apps = readApplications();
      const app = apps.find((a) => a.id === id);
      if (!app) return res.status(404).json({ code: 'APPLICATION_NOT_FOUND', message: 'Candidature introuvable' });
      return res.json({ data: app });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }

  static async changeStatus(req, res) {
    try {
      const { id } = req.params;
      const { status, comment } = req.body;
      const allowed = ['received', 'pending_analysis', 'analyzed', 'to_verify', 'preselected', 'awaiting_interview', 'hired', 'rejected', 'withdrawn', 'archived'];
      if (!status || !allowed.includes(status)) {
        return res.status(400).json({ code: 'INVALID_STATUS', message: `Statut invalide : ${allowed.join(', ')}` });
      }

      const apps = readApplications();
      const app = apps.find((a) => a.id === id);
      if (!app) return res.status(404).json({ code: 'APPLICATION_NOT_FOUND', message: 'Candidature introuvable' });

      app.previous_status = app.status;
      app.status = status;
      app.updated_at = new Date().toISOString();
      if (comment) app.last_comment = comment;

      writeApplications(apps);
      return res.json({ message: `Statut mis à jour : ${status}` });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }
}

module.exports = ApplicationController;
