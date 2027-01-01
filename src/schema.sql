CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL CHECK(role IN ('user', 'admin')),
    active INTEGER NOT NULL DEFAULT 1,
    password_changed_at TEXT,
    lang TEXT,
    totp_secret TEXT,
    totp_enabled_at TEXT,
    totp_last_step INTEGER,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

-- Codes de secours de la double authentification (hashes, usage unique).
CREATE TABLE IF NOT EXISTS recovery_codes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    code_hash TEXT NOT NULL,
    used_at TEXT
);

-- Liens envoyes par email : invitation a creer un compte, ou
-- reinitialisation du mot de passe. Seul le hash du jeton est stocke.
CREATE TABLE IF NOT EXISTS tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    type TEXT NOT NULL CHECK(type IN ('invite', 'reset')),
    token_hash TEXT NOT NULL UNIQUE,
    email TEXT NOT NULL,
    user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
    role TEXT CHECK(role IN ('user', 'admin')),
    lang TEXT,
    created_by INTEGER REFERENCES users(id),
    expires_at TEXT NOT NULL,
    used_at TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS models (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    description TEXT,
    mention TEXT,
    content TEXT NOT NULL,
    fields_definition TEXT NOT NULL,
    logo_path TEXT,
    logo_width INTEGER,
    logo_align TEXT NOT NULL DEFAULT 'left' CHECK(logo_align IN ('left', 'center', 'right')),
    minor_enabled INTEGER NOT NULL DEFAULT 1,
    email_copy_signer INTEGER NOT NULL DEFAULT 0,
    email_copy_user INTEGER NOT NULL DEFAULT 0,
    duration_years INTEGER,
    retention_years INTEGER,
    active INTEGER NOT NULL DEFAULT 1,
    deleted_at TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS documents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    model_id INTEGER NOT NULL REFERENCES models(id),
    client TEXT NOT NULL,
    nom TEXT NOT NULL,
    prenom TEXT NOT NULL,
    date_autorisation TEXT NOT NULL,
    lieu TEXT,
    domicile TEXT,
    email TEXT,
    telephone TEXT,
    date_naissance TEXT,
    lieu_naissance TEXT,
    support_diffusion TEXT,
    email_sent INTEGER NOT NULL DEFAULT 0,
    user_email_sent INTEGER,
    mineur INTEGER NOT NULL DEFAULT 0,
    representant1_nom TEXT,
    representant1_prenom TEXT,
    representant2_nom TEXT,
    representant2_prenom TEXT,
    pdf_path TEXT,
    pdf_sha256 TEXT,
    validated_at TEXT,
    duration_years INTEGER,
    retention_years INTEGER,
    authorized_until TEXT,
    withdrawn_at TEXT,
    hold_at TEXT,
    hold_reason TEXT,
    source TEXT,
    link_id INTEGER,
    offline_id TEXT,
    signed_at TEXT,
    proof TEXT,
    checked_at TEXT,
    checked_by INTEGER,
    created_by INTEGER REFERENCES users(id),
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE INDEX IF NOT EXISTS idx_documents_search
    ON documents(client, nom, prenom, date_autorisation);

-- Texte et logo du modele tels que lus et signes (JSON), figes a la creation
-- du document et supprimes une fois le PDF definitif enregistre.
CREATE TABLE IF NOT EXISTS document_snapshots (
    document_id INTEGER PRIMARY KEY REFERENCES documents(id) ON DELETE CASCADE,
    data TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_documents_created
    ON documents(created_at);

CREATE TABLE IF NOT EXISTS signatures (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    document_id INTEGER NOT NULL REFERENCES documents(id),
    label TEXT NOT NULL,
    file_path TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE UNIQUE INDEX IF NOT EXISTS idx_signatures_document_label
    ON signatures(document_id, label);

CREATE TABLE IF NOT EXISTS login_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    identifier TEXT NOT NULL,
    ip TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE INDEX IF NOT EXISTS idx_login_attempts_lookup
    ON login_attempts(identifier, ip, created_at);

-- Liens de signature : envoye a une personne ("remote", empreinte seule) ou
-- QR code d'un tournage ("shoot", jeton garde pour reafficher le QR code).
CREATE TABLE IF NOT EXISTS signing_links (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    type TEXT NOT NULL CHECK(type IN ('remote', 'shoot')),
    token_hash TEXT NOT NULL UNIQUE,
    token TEXT,
    model_id INTEGER NOT NULL REFERENCES models(id),
    document_id INTEGER,
    title TEXT,
    email TEXT,
    lang TEXT,
    prefill TEXT NOT NULL DEFAULT '{}',
    code_hash TEXT,
    code_expires_at TEXT,
    code_tries INTEGER NOT NULL DEFAULT 0,
    code_sends INTEGER NOT NULL DEFAULT 0,
    created_by INTEGER NOT NULL REFERENCES users(id),
    starts_at TEXT NOT NULL,
    expires_at TEXT NOT NULL,
    used_at TEXT,
    revoked_at TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

-- Textes emportes par un appareil hors connexion : le document signe est
-- toujours reconstruit avec celui qui est garde ici, jamais avec un texte
-- renvoye par l'appareil.
CREATE TABLE IF NOT EXISTS offline_packs (
    id TEXT PRIMARY KEY,
    model_id INTEGER NOT NULL REFERENCES models(id),
    data TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

-- Operations sensibles sur les documents (voir src/ActivityLog.php).
CREATE TABLE IF NOT EXISTS activity_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    action TEXT NOT NULL,
    detail TEXT NOT NULL,
    user_id INTEGER REFERENCES users(id),
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS settings (
    key TEXT PRIMARY KEY,
    value TEXT NOT NULL
);
