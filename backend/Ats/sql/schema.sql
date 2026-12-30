-- Schéma PostgreSQL pour le module ATS (LesnormesRH)
-- Conforme au modèle de données indicatif de l'ATS.md (section 9.2)

CREATE TABLE IF NOT EXISTS users (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role_id UUID,
    status VARCHAR(50) DEFAULT 'active',
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS roles (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    name VARCHAR(100) NOT NULL UNIQUE,
    permissions JSONB DEFAULT '[]'::jsonb,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS companies (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    name VARCHAR(255) NOT NULL,
    sector VARCHAR(255),
    contact_information JSONB DEFAULT '{}'::jsonb,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS job_offers (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    company_id UUID REFERENCES companies(id),
    title VARCHAR(255) NOT NULL,
    reference VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    responsibilities TEXT,
    qualifications TEXT,
    contract_type VARCHAR(100),
    location VARCHAR(255),
    salary_min NUMERIC(12,2),
    salary_max NUMERIC(12,2),
    publication_date TIMESTAMP WITH TIME ZONE,
    deadline TIMESTAMP WITH TIME ZONE,
    status VARCHAR(50) DEFAULT 'draft', -- draft, pending_validation, published, suspended, closed, archived
    created_by UUID REFERENCES users(id),
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    updated_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS job_criteria (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    job_offer_id UUID REFERENCES job_offers(id) ON DELETE CASCADE,
    criterion_name VARCHAR(255) NOT NULL,
    category VARCHAR(100) NOT NULL, -- formation, competences, experience, langues, certifications, disponibilite, etc.
    description TEXT,
    weight NUMERIC(5,2) NOT NULL DEFAULT 0, -- pondération en pourcentage
    required BOOLEAN DEFAULT FALSE, -- obligatoire ou souhaitable
    evaluation_type VARCHAR(100) DEFAULT 'manual', -- methodes d'évaluation
    expected_value TEXT, -- valeur attendue
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS candidates (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL,
    phone VARCHAR(50),
    city VARCHAR(100),
    country VARCHAR(100),
    availability VARCHAR(100), -- disponibilité professionnelle
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS applications (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    candidate_id UUID REFERENCES candidates(id),
    job_offer_id UUID REFERENCES job_offers(id),
    application_reference VARCHAR(100) NOT NULL UNIQUE,
    status VARCHAR(50) DEFAULT 'received', -- received, pending_analysis, analyzed, to_verify, preselected, awaiting_interview, hired, rejected, withdrawn, archived
    submitted_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    raw_form_data JSONB DEFAULT '{}'::jsonb, -- données du formulaire rempli par le candidat (retour du site externe)
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    updated_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS candidate_educations (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    candidate_id UUID REFERENCES candidates(id) ON DELETE CASCADE,
    institution VARCHAR(255),
    degree VARCHAR(255),
    field VARCHAR(255),
    graduation_year INTEGER,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS candidate_experiences (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    candidate_id UUID REFERENCES candidates(id) ON DELETE CASCADE,
    company VARCHAR(255),
    position VARCHAR(255),
    description TEXT,
    start_date DATE,
    end_date DATE,
    is_current BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS candidate_skills (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    candidate_id UUID REFERENCES candidates(id) ON DELETE CASCADE,
    skill_name VARCHAR(255) NOT NULL,
    proficiency_level VARCHAR(50), -- débutant, intermédiaire, avancé, expert
    domain VARCHAR(100), -- informatique, gestion, comptabilité, etc.
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS candidate_documents (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    candidate_id UUID REFERENCES candidates(id) ON DELETE CASCADE,
    application_id UUID REFERENCES applications(id),
    document_type VARCHAR(100), -- CV, lettre de motivation, diplômes, etc.
    storage_path VARCHAR(500),
    uploaded_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS ats_evaluations (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    application_id UUID REFERENCES applications(id) ON DELETE CASCADE,
    scoring_version VARCHAR(50) DEFAULT '1.0',
    total_score NUMERIC(5,2) DEFAULT 0, -- score final sur 100
    evaluation_status VARCHAR(50) DEFAULT 'completed', -- completed, error, pending
    evaluated_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS ats_evaluation_details (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    evaluation_id UUID REFERENCES ats_evaluations(id) ON DELETE CASCADE,
    criterion_id UUID REFERENCES job_criteria(id),
    score NUMERIC(5,2) DEFAULT 0, -- note du critère sur 100
    weight NUMERIC(5,2) DEFAULT 0, -- poids du critère
    contribution NUMERIC(5,2) DEFAULT 0, -- note * poids
    explanation TEXT, -- explication du critère satisfait ou non
    status VARCHAR(50), -- satisfied, not_satisfied, to_verify, missing_info
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS application_history (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    application_id UUID REFERENCES applications(id) ON DELETE CASCADE,
    previous_status VARCHAR(50),
    new_status VARCHAR(50),
    changed_by UUID REFERENCES users(id),
    comment TEXT,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS audit_logs (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID REFERENCES users(id),
    action VARCHAR(255) NOT NULL,
    entity_type VARCHAR(100),
    entity_id UUID,
    timestamp TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

-- Index pour optimiser les requêtes fréquentes
CREATE INDEX IF NOT EXISTS idx_job_offers_status ON job_offers(status);
CREATE INDEX IF NOT EXISTS idx_job_offers_company ON job_offers(company_id);
CREATE INDEX IF NOT EXISTS idx_job_criteria_offer ON job_criteria(job_offer_id);
CREATE INDEX IF NOT EXISTS idx_applications_offer ON applications(job_offer_id);
CREATE INDEX IF NOT EXISTS idx_applications_status ON applications(status);
CREATE INDEX IF NOT EXISTS idx_applications_candidate ON applications(candidate_id);
CREATE INDEX IF NOT EXISTS idx_ats_eval_application ON ats_evaluations(application_id);
CREATE INDEX IF NOT EXISTS idx_ats_eval_details_eval ON ats_evaluation_details(evaluation_id);
