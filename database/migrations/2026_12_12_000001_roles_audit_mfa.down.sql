-- Annule 2026_12_12_000001_roles_audit_mfa.sql. Le journal d'audit et les jetons sont perdus.
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS user_tokens;

-- Les comptes invités sans mot de passe reçoivent une empreinte impossible à vérifier (« ! ») avant le retour à NOT NULL.
UPDATE users SET password_hash = '!' WHERE password_hash IS NULL;

ALTER TABLE users
    DROP FOREIGN KEY fk_users_created_by,
    DROP KEY idx_users_role,
    DROP COLUMN created_by,
    DROP COLUMN mfa_recovery_codes,
    DROP COLUMN mfa_last_step,
    DROP COLUMN mfa_enabled_at,
    DROP COLUMN mfa_secret,
    MODIFY password_hash VARCHAR(255) NOT NULL;

UPDATE users SET role = 'ADMIN' WHERE role = 'SUPER_ADMIN';
UPDATE users SET role = 'MANAGER' WHERE role IN ('DIRECTION_MARKETING', 'MARKETEER');
