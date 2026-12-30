const jwt = require('jsonwebtoken');

/**
 * Middleware d'authentification pour le module ATS (Node.js).
 *
 * Rôle : valide le JWT émis par le module Auth (PHP/Laravel) avant d'accéder
 * aux routes protégées de l'ATS.
 *
 * Le token est attendu dans le header Authorization : Bearer <token>
 *
 * En production, il faut vérifier la signature avec la clé publique/secret partagée
 * entre Laravel et Node, ainsi que l'émetteur (iss) et l'audience (aud).
 */
function authenticate(req, res, next) {
  const authHeader = req.headers['authorization'];

  if (!authHeader) {
    return res.status(401).json({
      code: 'MISSING_TOKEN',
      message: 'Jeton d\'authentification requis',
    });
  }

  const parts = authHeader.split(' ');
  if (parts.length !== 2 || parts[0] !== 'Bearer') {
    return res.status(401).json({
      code: 'INVALID_TOKEN_FORMAT',
      message: 'Format de jeton invalide. Attendu : Bearer <token>',
    });
  }

  const token = parts[1];

  try {
    const decoded = jwt.verify(token, process.env.JWT_SECRET || 'changez_moi_en_production', {
      algorithms: [process.env.JWT_ALGORITHM || 'HS256'],
    });

    // Attache les infos du payload à la requête pour les contrôleurs
    req.user = {
      id: decoded.sub || decoded.id,
      email: decoded.email,
      name: decoded.name,
      role: decoded.role,
      tenant_slug: decoded.tenant_slug, // 'platform' pour le SUPER_ADMIN (selon l'auth)
    };

    next();
  } catch (err) {
    if (err.name === 'TokenExpiredError') {
      return res.status(401).json({
        code: 'TOKEN_EXPIRED',
        message: 'Jeton expiré',
      });
    }
    return res.status(401).json({
      code: 'INVALID_TOKEN',
      message: 'Jeton invalide',
    });
  }
}

/**
 * Middleware d'autorisation par rôle.
 * Vérifie que l'utilisateur connecté possède l'un des rôles autorisés.
 */
function authorize(allowedRoles) {
  return (req, res, next) => {
    if (!req.user) {
      return res.status(401).json({ code: 'NOT_AUTHENTICATED', message: 'Non authentifié' });
    }

    if (!allowedRoles.includes(req.user.role)) {
      return res.status(403).json({
        code: 'FORBIDDEN',
        message: 'Accès refusé : droits insuffisants',
      });
    }

    next();
  };
}

module.exports = { authenticate, authorize };
