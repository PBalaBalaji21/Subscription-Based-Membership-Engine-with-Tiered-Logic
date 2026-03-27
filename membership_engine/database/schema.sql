-- ============================================================
-- Subscription-Based Membership Engine — Database Schema
-- ============================================================

CREATE DATABASE IF NOT EXISTS membership_engine;
USE membership_engine;

-- ─── TIERS ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS tiers (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(50)    NOT NULL UNIQUE,
    slug        VARCHAR(50)    NOT NULL UNIQUE,
    price       DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    billing     ENUM('monthly','yearly') NOT NULL DEFAULT 'monthly',
    features    TEXT,                       -- JSON array of feature strings
    max_seats   INT            DEFAULT 1,
    badge_color VARCHAR(20)    DEFAULT '#6366f1',
    created_at  DATETIME       DEFAULT CURRENT_TIMESTAMP
);

-- Seed default tiers
INSERT INTO tiers (name, slug, price, billing, features, max_seats, badge_color) VALUES
('Free',       'free',       0.00,  'monthly', '["1 project","5 GB storage","Community support","API access (100 req/day)"]',  1, '#6b7280'),
('Pro',        'pro',        19.99, 'monthly', '["Unlimited projects","50 GB storage","Priority support","API access (10k req/day)","Advanced analytics"]', 1, '#f59e0b'),
('Team',       'team',       49.99, 'monthly', '["Unlimited projects","200 GB storage","Dedicated support","API access (unlimited)","Advanced analytics","Team dashboard","Up to 10 seats"]', 10, '#3b82f6'),
('Enterprise', 'enterprise', 0.00,  'monthly', '["Unlimited everything","Custom storage","24/7 SLA support","API access (unlimited)","White-label option","SSO & SAML","Unlimited seats","Custom integrations"]', 9999, '#8b5cf6');

-- ─── USERS ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100)   NOT NULL,
    email           VARCHAR(150)   NOT NULL UNIQUE,
    password_hash   VARCHAR(255)   NOT NULL,
    avatar_color    VARCHAR(20)    DEFAULT '#6366f1',
    is_active       TINYINT(1)     DEFAULT 1,
    created_at      DATETIME       DEFAULT CURRENT_TIMESTAMP
);

-- ─── SUBSCRIPTIONS ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS subscriptions (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT            NOT NULL,
    tier_id         INT            NOT NULL,
    status          ENUM('active','cancelled','past_due','trialing','paused') DEFAULT 'active',
    started_at      DATETIME       DEFAULT CURRENT_TIMESTAMP,
    renews_at       DATETIME,
    cancelled_at    DATETIME       DEFAULT NULL,
    trial_ends_at   DATETIME       DEFAULT NULL,
    stripe_sub_id   VARCHAR(100)   DEFAULT NULL,  -- placeholder for real gateway
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (tier_id) REFERENCES tiers(id)
);

-- ─── INVOICES ────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS invoices (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT            NOT NULL,
    subscription_id INT            NOT NULL,
    amount          DECIMAL(10,2)  NOT NULL,
    currency        VARCHAR(10)    DEFAULT 'USD',
    status          ENUM('paid','pending','failed','refunded') DEFAULT 'pending',
    issued_at       DATETIME       DEFAULT CURRENT_TIMESTAMP,
    paid_at         DATETIME       DEFAULT NULL,
    invoice_number  VARCHAR(50),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (subscription_id) REFERENCES subscriptions(id)
);

-- ─── AUDIT LOG ───────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS audit_log (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT            DEFAULT NULL,
    action      VARCHAR(100)   NOT NULL,
    detail      TEXT,
    ip_address  VARCHAR(45),
    created_at  DATETIME       DEFAULT CURRENT_TIMESTAMP
);
