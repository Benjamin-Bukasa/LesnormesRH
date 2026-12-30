/**
 * Moteur ATS : analyse et scoring des candidatures (version sans base de données).
 *
 * Logique métier (ATS.md section 5) :
 * - Chaque critère reçoit une note entre 0 et 100.
 * - Score final = Somme(note du critère × poids du critère / 100).
 * - Critère obligatoire non satisfait -> signalement de non-éligibilité.
 * - Information manquante != critère non satisfait.
 * - L'ATS est un outil d'aide à la décision, pas un rejet automatique.
 */
class ATSEngine {
  static evaluateApplication(application, criteria) {
    const details = [];
    let totalScore = 0;
    let hasUnsatisfiedRequired = false;

    for (const criterion of criteria) {
      const evaluation = this.evaluateCriterion(criterion, application);
      const weight = parseFloat(criterion.weight) || 0;
      details.push({
        criterion_id: criterion.id,
        criterion_name: criterion.criterion_name,
        category: criterion.category,
        score: evaluation.score,
        weight,
        contribution: evaluation.score * (weight / 100),
        explanation: evaluation.explanation,
        status: evaluation.status,
        required: criterion.required,
      });

      totalScore += evaluation.score * (weight / 100);

      if (criterion.required && evaluation.status !== 'satisfied') {
        hasUnsatisfiedRequired = true;
      }
    }

    totalScore = Math.round(totalScore * 100) / 100;

    return {
      application_id: application.id,
      total_score: totalScore,
      eligible: !hasUnsatisfiedRequired,
      details,
      evaluated_at: new Date(),
    };
  }

  static evaluateCriterion(criterion, application) {
    const formData = application.raw_form_data || {};
    const candidate = application.candidate || {};

    let score = 0;
    let status = 'missing_info';
    let explanation = 'Aucune donnée fournie pour ce critère.';

    switch (criterion.category) {
      case 'formation':
        score = this.evaluateEducation(criterion, formData, candidate);
        break;
      case 'competences':
        score = this.evaluateSkills(criterion, formData, candidate);
        break;
      case 'experience':
        score = this.evaluateExperience(criterion, formData, candidate);
        break;
      case 'langues':
        score = this.evaluateLanguages(criterion, formData, candidate);
        break;
      case 'certifications':
        score = this.evaluateCertifications(criterion, formData, candidate);
        break;
      case 'disponibilite':
        score = this.evaluateAvailability(criterion, formData);
        break;
      default:
        score = this.evaluateGeneric(criterion, formData);
        break;
    }

    if (score === 0 && !this.hasData(formData, criterion, candidate)) {
      status = 'missing_info';
      explanation = 'Information manquante pour ce critère.';
    } else if (score >= 70) {
      status = 'satisfied';
      explanation = 'Critère satisfait selon les données fournies.';
    } else if (score >= 40) {
      status = 'to_verify';
      explanation = 'Critère partiellement satisfait, à vérifier manuellement.';
    } else {
      status = 'not_satisfied';
      explanation = 'Critère non satisfait selon les données fournies.';
    }

    return { score, status, explanation };
  }

  static hasData(formData, criterion, candidate) {
    if (criterion.expected_value && formData[criterion.expected_value] !== undefined) return true;
    const key = criterion.criterion_name;
    return Boolean(formData[key] || candidate[key]);
  }

  static evaluateEducation(criterion, formData, candidate) {
    const value = formData.education_level || formData.degree;
    return value ? 80 : 0;
  }

  static evaluateSkills(criterion, formData) {
    const skills = formData.skills || formData[criterion.criterion_name] || [];
    const required = criterion.expected_value;
    if (!required) return 50;
    const match = skills.some((s) => {
      const name = typeof s === 'string' ? s : s.name;
      return name && name.toLowerCase().includes(required.toLowerCase());
    });
    return match ? 90 : 30;
  }

  static evaluateExperience(criterion, formData) {
    const years = parseInt(formData.experience_years || formData[criterion.criterion_name], 10) || 0;
    const expected = parseInt(criterion.expected_value, 10) || 0;
    return years >= expected ? 100 : years > 0 ? 60 : 0;
  }

  static evaluateLanguages(criterion, formData) {
    const languages = formData.languages || formData[criterion.criterion_name] || [];
    const expected = criterion.expected_value;
    if (!expected) return 50;
    const match = languages.some((l) => {
      const name = typeof l === 'string' ? l : l.name;
      return name === expected;
    });
    return match ? 85 : 20;
  }

  static evaluateCertifications(criterion, formData) {
    const certs = formData.certifications || formData[criterion.criterion_name] || [];
    const expected = criterion.expected_value;
    if (!expected) return 50;
    const match = certs.some((c) => {
      const name = typeof c === 'string' ? c : c.name;
      return name === expected;
    });
    return match ? 100 : 10;
  }

  static evaluateAvailability(criterion, formData) {
    const available = formData.availability || formData[criterion.criterion_name];
    return available ? 90 : 40;
  }

  static evaluateGeneric(criterion, formData) {
    const value = formData[criterion.criterion_name];
    return value ? 70 : 0;
  }

  static interpretScore(score) {
    if (score >= 90) return 'Excellente correspondance';
    if (score >= 75) return 'Très bonne correspondance';
    if (score >= 60) return 'Correspondance moyenne';
    if (score >= 40) return 'Faible correspondance';
    return 'Correspondance très faible';
  }
}

module.exports = ATSEngine;
