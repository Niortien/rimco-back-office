-- Lot 1 : quatre rôles métier, double authentification (TOTP), invitations et réinitialisations, journal d'audit.

-- Rôles : ADMIN devient SUPER_ADMIN ; MANAGER devient MARKETEER (moindre privilège, le Super Admin promeut ensuite).
UPDATE users SET role = 'SUPER_ADMIN' WHERE role = 'ADMIN';
UPDATE users SET role = 'MARKETEER' WHERE role = 'MANAGER';

-- Un compte invité n'a pas encore de mot de passe (NULL) : il ne peut pas se connecter avant d'accepter l'invitation.
-- mfa_secret : secret TOTP chiffré avec APP_KEY (jamais en clair). mfa_last_step : dernier pas de 30 s accepté (anti-rejeu).
-- mfa_recovery_codes : empreintes SHA-256 des codes de secours restants (JSON).
ALTER TABLE users
    MODIFY password_hash VARCHAR(255) NULL,
    ADD COLUMN mfa_secret VARCHAR(255) NULL AFTER password_hash,
    ADD COLUMN mfa_enabled_at DATETIME NULL AFTER mfa_secret,
    ADD COLUMN mfa_last_step BIGINT UNSIGNED NULL AFTER mfa_enabled_at,
    ADD COLUMN mfa_recovery_codes TEXT NULL AFTER mfa_last_step,
    ADD COLUMN created_by CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER last_login_at,
    ADD KEY idx_users_role (role),
    ADD CONSTRAINT fk_users_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL;

-- Liens à usage unique : invitation (72 h) et réinitialisation du mot de passe (2 h). Seule l'empreinte SHA-256 est stockée.
CREATE TABLE user_tokens (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    type VARCHAR(20) NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_by CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_tokens_hash (token_hash),
    KEY idx_user_tokens_user_type (user_id, type),
    CONSTRAINT fk_user_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_tokens_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal d'audit des actions sensibles. Écrit en ajout seul : l'application ne modifie ni ne supprime jamais une ligne.
-- contexte : JSON nettoyé (aucun mot de passe, jeton, secret, e-mail ni téléphone ; voir App\Modules\Audit\AuditLog).
CREATE TABLE audit_logs (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    action VARCHAR(60) NOT NULL,
    ressource_type VARCHAR(40) NULL,
    ressource_id VARCHAR(64) NULL,
    resultat VARCHAR(10) NOT NULL,
    ip VARCHAR(45) NULL,
    user_agent VARCHAR(160) NULL,
    contexte TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_created (created_at),
    KEY idx_audit_user_created (user_id, created_at),
    KEY idx_audit_action_created (action, created_at),
    KEY idx_audit_ressource (ressource_type, ressource_id),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
