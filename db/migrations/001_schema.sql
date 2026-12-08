-- Схема БД «Согласование учебных закупок» (версия 1).
-- Деньги хранятся в копейках (INTEGER), чтобы исключить ошибки округления.
-- Нулевые значения количества и цены допустимы в черновике, но блокируют согласование (правило темы).

CREATE TABLE departments (
    id    INTEGER PRIMARY KEY,
    name  TEXT NOT NULL UNIQUE CHECK (length(name) BETWEEN 2 AND 80)
);

CREATE TABLE users (
    id            INTEGER PRIMARY KEY,
    login         TEXT NOT NULL UNIQUE COLLATE NOCASE CHECK (length(login) BETWEEN 3 AND 32),
    full_name     TEXT NOT NULL CHECK (length(full_name) BETWEEN 3 AND 80),
    password_hash TEXT NOT NULL,
    role          TEXT NOT NULL CHECK (role IN ('requester', 'approver')),
    department_id INTEGER REFERENCES departments (id) ON DELETE SET NULL,
    created_at    TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE purchase_requests (
    id            INTEGER PRIMARY KEY,
    title         TEXT NOT NULL CHECK (length(title) BETWEEN 3 AND 120),
    description   TEXT NOT NULL DEFAULT '' CHECK (length(description) <= 1000),
    department_id INTEGER NOT NULL REFERENCES departments (id),
    author_id     INTEGER NOT NULL REFERENCES users (id),
    status        TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'submitted', 'approved', 'rejected')),
    created_at    TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at    TEXT NOT NULL DEFAULT (datetime('now')),
    decided_at    TEXT
);

CREATE TABLE request_items (
    id             INTEGER PRIMARY KEY,
    request_id     INTEGER NOT NULL REFERENCES purchase_requests (id) ON DELETE CASCADE,
    name           TEXT NOT NULL CHECK (length(name) BETWEEN 1 AND 120),
    quantity       INTEGER NOT NULL CHECK (quantity >= 0),
    unit_price_kop INTEGER NOT NULL CHECK (unit_price_kop >= 0)
);

CREATE TABLE approval_log (
    id         INTEGER PRIMARY KEY,
    request_id INTEGER NOT NULL REFERENCES purchase_requests (id) ON DELETE CASCADE,
    user_id    INTEGER NOT NULL REFERENCES users (id),
    action     TEXT NOT NULL CHECK (action IN ('submit', 'approve', 'reject', 'deny')),
    comment    TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
