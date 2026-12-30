const { readOffers, readApplications } = require('../store');

/**
 * Contrôleur des offres d'emploi — version sans base de données (stockage JSON).
 *
 * Flux cible : le site externe appelle GET /api/jobs ou GET /api/jobs/:id
 * pour obtenir l'offre et ses critères, génère dynamiquement le formulaire
 * de candidature, puis POSTe les données remplies sur POST /api/applications.
 */
class JobController {
  static async index(req, res) {
    try {
      const { status, company_id, search, include_drafts } = req.query;

      let offers = readOffers();

      if (status) offers = offers.filter((o) => o.status === status);
      if (company_id) offers = offers.filter((o) => o.company_id === company_id);
      if (search) {
        const s = search.toLowerCase();
        offers = offers.filter(
          (o) => o.title.toLowerCase().includes(s) || o.reference.toLowerCase().includes(s)
        );
      }
      if (!include_drafts) offers = offers.filter((o) => o.status === 'published');

      return res.json({ data: offers, meta: { count: offers.length } });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }

  static async show(req, res) {
    try {
      const { id } = req.params;
      const offers = readOffers();
      const offer = offers.find((o) => o.id === id);

      if (!offer) {
        return res.status(404).json({ code: 'JOB_NOT_FOUND', message: 'Offre introuvable' });
      }

      return res.json({ data: offer });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }

  /**
   * Retourne le modèle de formulaire dynamique dérivé des critères de l'offre.
   * Permet au site externe de générer le formulaire sans logique séparée.
   */
  static async formTemplate(req, res) {
    try {
      const { id } = req.params;
      const offers = readOffers();
      const offer = offers.find((o) => o.id === id);

      if (!offer) {
        return res.status(404).json({ code: 'JOB_NOT_FOUND', message: 'Offre introuvable' });
      }
      if (offer.status !== 'published') {
        return res.status(403).json({ code: 'NOT_PUBLISHED', message: 'Offre non publiée' });
      }

      // Dériver les champs du formulaire à partir des critères de sélection
      const fields = offer.criteria.map((c) => ({
        key: c.criterion_name,
        label: c.criterion_name,
        category: c.category,
        required: c.required,
        weight: c.weight,
        expected_value: c.expected_value,
        type: c.category === 'competences' || c.category === 'langues' || c.category === 'certifications'
          ? 'multiselect'
          : c.category === 'experience'
          ? 'number'
          : c.category === 'disponibilite'
          ? 'select'
          : 'text',
      }));

      return res.json({
        data: {
          offer_id: offer.id,
          reference: offer.reference,
          title: offer.title,
          fields,
        },
      });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }

  static async store(req, res) {
    try {
      const {
        company_id, title, reference, description, responsibilities, qualifications,
        contract_type, location, salary_min, salary_max, publication_date, deadline,
        status = 'draft', created_by, criteria = []
      } = req.body;

      if (!title || !reference || !company_id) {
        return res.status(400).json({
          code: 'VALIDATION_ERROR',
          message: 'Champs requis : title, reference, company_id',
        });
      }

      const offers = readOffers();
      if (offers.some((o) => o.reference === reference)) {
        return res.status(409).json({ code: 'REFERENCE_EXISTS', message: 'Cette référence existe déjà' });
      }

      const newOffer = {
        id: require('uuid').v4(),
        company_id, title, reference, description, responsibilities, qualifications,
        contract_type, location, salary_min, salary_max, publication_date, deadline,
        status, created_by,
        created_at: new Date().toISOString(),
        criteria: (criteria || []).map((c) => ({
          id: require('uuid').v4(),
          criterion_name: c.criterion_name,
          category: c.category || 'autres',
          description: c.description || '',
          weight: c.weight ?? 0,
          required: c.required || false,
          evaluation_type: c.evaluation_type || 'manual',
          expected_value: c.expected_value || '',
        })),
      };

      offers.push(newOffer);
      readOffers(); // no-op, ensure file exists
      const { writeOffers } = require('../store');
      writeOffers(offers);

      return res.status(201).json({ data: newOffer, message: 'Offre créée avec succès' });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }

  static async update(req, res) {
    try {
      const { id } = req.params;
      const offers = readOffers();
      const idx = offers.findIndex((o) => o.id === id);
      if (idx === -1) {
        return res.status(404).json({ code: 'JOB_NOT_FOUND', message: 'Offre introuvable' });
      }

      const updatable = ['title', 'description', 'responsibilities', 'qualifications',
        'contract_type', 'location', 'salary_min', 'salary_max', 'publication_date', 'deadline', 'status'];
      updatable.forEach((f) => {
        if (req.body[f] !== undefined) offers[idx][f] = req.body[f];
      });

      const { writeOffers } = require('../store');
      writeOffers(offers);
      return res.json({ data: offers[idx], message: 'Offre mise à jour' });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }

  static async changeStatus(req, res) {
    try {
      const { id } = req.params;
      const { status } = req.body;
      const allowed = ['draft', 'pending_validation', 'published', 'suspended', 'closed', 'archived'];
      if (!status || !allowed.includes(status)) {
        return res.status(400).json({
          code: 'INVALID_STATUS',
          message: `Statut invalide. Valeurs : ${allowed.join(', ')}`,
        });
      }
      const offers = readOffers();
      const offer = offers.find((o) => o.id === id);
      if (!offer) return res.status(404).json({ code: 'JOB_NOT_FOUND', message: 'Offre introuvable' });

      offer.status = status;
      const { writeOffers } = require('../store');
      writeOffers(offers);
      return res.json({ data: offer, message: `Offre passée en ${status}` });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }

  static async destroy(req, res) {
    try {
      const { id } = req.params;
      const offers = readOffers();
      const filtered = offers.filter((o) => o.id !== id);
      if (filtered.length === offers.length) {
        return res.status(404).json({ code: 'JOB_NOT_FOUND', message: 'Offre introuvable' });
      }
      const { writeOffers } = require('../store');
      writeOffers(filtered);
      return res.json({ message: 'Offre supprimée' });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }
}

module.exports = JobController;
