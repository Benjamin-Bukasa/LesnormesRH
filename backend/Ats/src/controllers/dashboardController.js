const { readApplications, readOffers } = require('../store');

/**
 * Contrôleur du dashboard de recrutement — version sans base de données.
 */
class DashboardController {
  static async statistics(req, res) {
    try {
      const offers = readOffers();
      const apps = readApplications();

      const byStatus = (statuses) => apps.filter((a) => statuses.includes(a.status)).length;

      return res.json({
        data: {
          total_offers: offers.length,
          published_offers: offers.filter((o) => o.status === 'published').length,
          closed_offers: offers.filter((o) => o.status === 'closed').length,
          total_applications: apps.length,
          pending_analysis: byStatus(['received', 'pending_analysis']),
          preselected: byStatus(['preselected']),
          in_process: byStatus(['analyzed', 'to_verify', 'awaiting_interview']),
        },
      });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }

  static async jobs(req, res) {
    try {
      const offers = readOffers();
      const apps = readApplications();
      const data = offers.map((o) => ({
        id: o.id,
        reference: o.reference,
        title: o.title,
        status: o.status,
        deadline: o.deadline,
        application_count: apps.filter((a) => a.job_offer_id === o.id).length,
      }));
      return res.json({ data });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }

  static async applications(req, res) {
    try {
      const { job_id, status, min_score } = req.query;
      let apps = readApplications();

      if (job_id) apps = apps.filter((a) => a.job_offer_id === job_id);
      if (status) apps = apps.filter((a) => a.status === status);
      if (min_score) apps = apps.filter((a) => a.evaluation && parseFloat(a.evaluation.total_score) >= parseFloat(min_score));

      const data = apps.map((a) => ({
        id: a.id,
        application_reference: a.application_reference,
        status: a.status,
        submitted_at: a.submitted_at,
        candidate: a.candidate,
        job_title: (readOffers().find((o) => o.id === a.job_offer_id) || {}).title,
        total_score: a.evaluation ? parseFloat(a.evaluation.total_score) : null,
        evaluation_status: a.evaluation ? 'completed' : null,
      }));

      data.sort((a, b) => (b.total_score ?? -1) - (a.total_score ?? -1));
      return res.json({ data, meta: { count: data.length } });
    } catch (err) {
      return res.status(500).json({ code: 'SERVER_ERROR', message: err.message });
    }
  }
}

module.exports = DashboardController;
