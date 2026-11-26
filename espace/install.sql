-- SK Beauty — Espace réservation : schéma MySQL / MariaDB
-- Exécuté automatiquement par installer.php (ou à importer dans phpMyAdmin).

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role ENUM('client','admin') NOT NULL DEFAULT 'client',
  first_name VARCHAR(80) NOT NULL,
  last_name VARCHAR(80) NOT NULL DEFAULT '',
  email VARCHAR(190) NULL,
  phone VARCHAR(30) NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NULL,
  reset_token_hash CHAR(64) NULL,
  reset_expires_at DATETIME NULL,
  admin_notes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stylists (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stylist_hours (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  stylist_id INT UNSIGNED NOT NULL,
  weekday TINYINT UNSIGNED NOT NULL COMMENT '0 = dimanche … 6 = samedi',
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  KEY idx_hours_stylist (stylist_id, weekday),
  CONSTRAINT fk_hours_stylist FOREIGN KEY (stylist_id) REFERENCES stylists(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blocks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  stylist_id INT UNSIGNED NULL COMMENT 'NULL = tout le salon',
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  reason VARCHAR(190) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_blocks_range (starts_at, ends_at),
  CONSTRAINT fk_blocks_stylist FOREIGN KEY (stylist_id) REFERENCES stylists(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category VARCHAR(20) NOT NULL COMMENT 'femmes, enfants, hommes',
  name VARCHAR(120) NOT NULL,
  price_label VARCHAR(60) NOT NULL DEFAULT '',
  duration_min SMALLINT UNSIGNED NOT NULL DEFAULT 120,
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS appointments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ref VARCHAR(20) NULL,
  user_id INT UNSIGNED NOT NULL,
  service_id INT UNSIGNED NOT NULL,
  stylist_id INT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  status ENUM('pending_payment','confirmed','completed','cancelled','no_show') NOT NULL DEFAULT 'pending_payment',
  hair_length VARCHAR(40) NOT NULL DEFAULT '',
  braid_size VARCHAR(40) NOT NULL DEFAULT '',
  hair_supply VARCHAR(80) NOT NULL DEFAULT '',
  extras VARCHAR(255) NOT NULL DEFAULT '',
  notes TEXT NULL,
  photo_file VARCHAR(120) NULL,
  deposit_cents INT UNSIGNED NOT NULL DEFAULT 0,
  payment_method VARCHAR(20) NOT NULL DEFAULT 'stripe' COMMENT 'stripe, salon, aucun',
  paid_at DATETIME NULL,
  stripe_session_id VARCHAR(255) NULL,
  stripe_payment_intent VARCHAR(255) NULL,
  refunded_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  cancel_reason VARCHAR(190) NULL,
  reminder_sent_at DATETIME NULL,
  created_by VARCHAR(10) NOT NULL DEFAULT 'client',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_appt_ref (ref),
  KEY idx_appt_stylist_time (stylist_id, starts_at),
  KEY idx_appt_user (user_id, starts_at),
  KEY idx_appt_status (status, starts_at),
  CONSTRAINT fk_appt_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_appt_service FOREIGN KEY (service_id) REFERENCES services(id),
  CONSTRAINT fk_appt_stylist FOREIGN KEY (stylist_id) REFERENCES stylists(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(60) PRIMARY KEY,
  v TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_login_ip (ip, attempted_at),
  KEY idx_login_email (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
