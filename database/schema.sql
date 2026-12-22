-- Smart Aid Nutrition — skema database (MariaDB 10.4+ / MySQL 8+)
-- Impor berkas ini ke database kosong, lalu impor seed.sql untuk data demo.

SET NAMES utf8mb4;
SET time_zone = '+07:00';
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS app_sessions;
DROP TABLE IF EXISTS media_files;
DROP TABLE IF EXISTS distribution_items;
DROP TABLE IF EXISTS distributions;
DROP TABLE IF EXISTS smart_matches;
DROP TABLE IF EXISTS food_stock;
DROP TABLE IF EXISTS fund_usages;
DROP TABLE IF EXISTS fund_donations;
DROP TABLE IF EXISTS food_donation_items;
DROP TABLE IF EXISTS donations;
DROP TABLE IF EXISTS food_need_items;
DROP TABLE IF EXISTS food_needs;
DROP TABLE IF EXISTS food_items;
DROP TABLE IF EXISTS aid_requests;
DROP TABLE IF EXISTS beneficiaries;
DROP TABLE IF EXISTS activity_log;
DROP TABLE IF EXISTS site_settings;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS institutions;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE institutions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  type ENUM('puskesmas','foodbank') NOT NULL,
  name VARCHAR(160) NOT NULL,
  address VARCHAR(255) NOT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  license_no VARCHAR(80) DEFAULT NULL,
  license_file VARCHAR(255) DEFAULT NULL,
  status ENUM('pending','active','rejected','inactive') NOT NULL DEFAULT 'pending',
  review_note VARCHAR(255) DEFAULT NULL,
  reviewed_by INT UNSIGNED DEFAULT NULL,
  reviewed_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_institutions_type (type),
  KEY idx_institutions_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  role ENUM('beneficiary','donor','puskesmas','foodbank','admin') NOT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  address VARCHAR(255) DEFAULT NULL,
  institution_id INT UNSIGNED DEFAULT NULL,
  status ENUM('active','pending','inactive') NOT NULL DEFAULT 'active',
  last_login_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role (role),
  KEY idx_users_institution (institution_id),
  CONSTRAINT fk_users_institution FOREIGN KEY (institution_id) REFERENCES institutions (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE institutions
  ADD CONSTRAINT fk_institutions_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL;

CREATE TABLE beneficiaries (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED DEFAULT NULL,
  puskesmas_id INT UNSIGNED NOT NULL,
  nik CHAR(16) NOT NULL,
  name VARCHAR(120) NOT NULL,
  birth_date DATE DEFAULT NULL,
  gender ENUM('L','P') DEFAULT NULL,
  family_size TINYINT UNSIGNED NOT NULL DEFAULT 1,
  income_monthly DECIMAL(12,2) NOT NULL DEFAULT 0,
  address VARCHAR(255) NOT NULL,
  kelurahan VARCHAR(80) NOT NULL,
  kecamatan VARCHAR(80) NOT NULL DEFAULT 'Jakarta Barat',
  phone VARCHAR(30) DEFAULT NULL,
  nutrition_status ENUM('unverified','normal','at_risk','stunting','severe') NOT NULL DEFAULT 'unverified',
  nutrition_note VARCHAR(255) DEFAULT NULL,
  verified_by INT UNSIGNED DEFAULT NULL,
  verified_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_beneficiaries_nik (nik),
  UNIQUE KEY uq_beneficiaries_user (user_id),
  KEY idx_beneficiaries_puskesmas (puskesmas_id),
  CONSTRAINT fk_beneficiaries_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_beneficiaries_puskesmas FOREIGN KEY (puskesmas_id) REFERENCES institutions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE aid_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  beneficiary_id INT UNSIGNED NOT NULL,
  submitted_by INT UNSIGNED DEFAULT NULL,
  puskesmas_id INT UNSIGNED NOT NULL,
  status ENUM('pending','verified','rejected','scheduled','received','cancelled') NOT NULL DEFAULT 'pending',
  priority ENUM('low','medium','high','urgent') DEFAULT NULL,
  reason TEXT DEFAULT NULL,
  family_size TINYINT UNSIGNED NOT NULL DEFAULT 1,
  income_monthly DECIMAL(12,2) NOT NULL DEFAULT 0,
  document_file VARCHAR(255) DEFAULT NULL,
  rejection_note VARCHAR(255) DEFAULT NULL,
  verified_by INT UNSIGNED DEFAULT NULL,
  verified_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_aid_requests_status (status),
  KEY idx_aid_requests_beneficiary (beneficiary_id),
  KEY idx_aid_requests_puskesmas (puskesmas_id),
  CONSTRAINT fk_aid_requests_beneficiary FOREIGN KEY (beneficiary_id) REFERENCES beneficiaries (id) ON DELETE CASCADE,
  CONSTRAINT fk_aid_requests_submitter FOREIGN KEY (submitted_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_aid_requests_puskesmas FOREIGN KEY (puskesmas_id) REFERENCES institutions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE food_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  category ENUM('karbohidrat','protein','sayur','buah','susu','mpasi','lainnya') NOT NULL DEFAULT 'lainnya',
  unit VARCHAR(20) NOT NULL DEFAULT 'pcs',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_food_items_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE food_needs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  aid_request_id INT UNSIGNED NOT NULL,
  puskesmas_id INT UNSIGNED NOT NULL,
  status ENUM('sent','matched','partially_matched','distributed','cancelled') NOT NULL DEFAULT 'sent',
  priority ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  nutrition_note VARCHAR(255) DEFAULT NULL,
  sent_at DATETIME DEFAULT NULL,
  created_by INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_food_needs_request (aid_request_id),
  KEY idx_food_needs_status (status),
  CONSTRAINT fk_food_needs_request FOREIGN KEY (aid_request_id) REFERENCES aid_requests (id) ON DELETE CASCADE,
  CONSTRAINT fk_food_needs_puskesmas FOREIGN KEY (puskesmas_id) REFERENCES institutions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE food_need_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  food_need_id INT UNSIGNED NOT NULL,
  food_item_id INT UNSIGNED NOT NULL,
  qty DECIMAL(10,2) NOT NULL,
  unit VARCHAR(20) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_food_need_item (food_need_id, food_item_id),
  CONSTRAINT fk_need_items_need FOREIGN KEY (food_need_id) REFERENCES food_needs (id) ON DELETE CASCADE,
  CONSTRAINT fk_need_items_item FOREIGN KEY (food_item_id) REFERENCES food_items (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE donations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  donor_id INT UNSIGNED NOT NULL,
  type ENUM('food','fund') NOT NULL,
  status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  note VARCHAR(255) DEFAULT NULL,
  rejection_note VARCHAR(255) DEFAULT NULL,
  verified_by INT UNSIGNED DEFAULT NULL,
  verified_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_donations_donor (donor_id),
  KEY idx_donations_status (status),
  KEY idx_donations_type (type),
  CONSTRAINT fk_donations_donor FOREIGN KEY (donor_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE food_donation_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  donation_id INT UNSIGNED NOT NULL,
  food_item_id INT UNSIGNED NOT NULL,
  qty DECIMAL(10,2) NOT NULL,
  unit VARCHAR(20) NOT NULL,
  expiry_date DATE DEFAULT NULL,
  `condition` ENUM('good','damaged') NOT NULL DEFAULT 'good',
  PRIMARY KEY (id),
  KEY idx_food_donation_donation (donation_id),
  CONSTRAINT fk_food_donation_donation FOREIGN KEY (donation_id) REFERENCES donations (id) ON DELETE CASCADE,
  CONSTRAINT fk_food_donation_item FOREIGN KEY (food_item_id) REFERENCES food_items (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fund_donations (
  donation_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  bank_name VARCHAR(80) DEFAULT NULL,
  sender_name VARCHAR(120) DEFAULT NULL,
  transfer_proof VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (donation_id),
  CONSTRAINT fk_fund_donation FOREIGN KEY (donation_id) REFERENCES donations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fund_usages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  donation_id INT UNSIGNED NOT NULL,
  description VARCHAR(255) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  receipt_file VARCHAR(255) DEFAULT NULL,
  created_by INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_fund_usages_donation (donation_id),
  CONSTRAINT fk_fund_usages_donation FOREIGN KEY (donation_id) REFERENCES donations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE food_stock (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  food_item_id INT UNSIGNED NOT NULL,
  qty DECIMAL(10,2) NOT NULL DEFAULT 0,
  unit VARCHAR(20) NOT NULL,
  expiry_date DATE DEFAULT NULL,
  source ENUM('donation','fund_procurement') NOT NULL DEFAULT 'donation',
  donation_id INT UNSIGNED DEFAULT NULL,
  fund_usage_id INT UNSIGNED DEFAULT NULL,
  status ENUM('available','depleted','expired') NOT NULL DEFAULT 'available',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_food_stock_item (food_item_id),
  KEY idx_food_stock_expiry (expiry_date),
  CONSTRAINT fk_food_stock_item FOREIGN KEY (food_item_id) REFERENCES food_items (id),
  CONSTRAINT fk_food_stock_donation FOREIGN KEY (donation_id) REFERENCES donations (id) ON DELETE SET NULL,
  CONSTRAINT fk_food_stock_usage FOREIGN KEY (fund_usage_id) REFERENCES fund_usages (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE smart_matches (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  food_need_id INT UNSIGNED NOT NULL,
  food_stock_id INT UNSIGNED NOT NULL,
  food_item_id INT UNSIGNED NOT NULL,
  qty DECIMAL(10,2) NOT NULL,
  unit VARCHAR(20) NOT NULL,
  status ENUM('approved','cancelled') NOT NULL DEFAULT 'approved',
  approved_by INT UNSIGNED DEFAULT NULL,
  approved_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_matches_need (food_need_id),
  CONSTRAINT fk_matches_need FOREIGN KEY (food_need_id) REFERENCES food_needs (id) ON DELETE CASCADE,
  CONSTRAINT fk_matches_stock FOREIGN KEY (food_stock_id) REFERENCES food_stock (id),
  CONSTRAINT fk_matches_item FOREIGN KEY (food_item_id) REFERENCES food_items (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE distributions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  aid_request_id INT UNSIGNED NOT NULL,
  food_need_id INT UNSIGNED NOT NULL,
  foodbank_id INT UNSIGNED DEFAULT NULL,
  scheduled_date DATE NOT NULL,
  address VARCHAR(255) NOT NULL,
  status ENUM('scheduled','on_delivery','delivered','received','cancelled') NOT NULL DEFAULT 'scheduled',
  proof_file VARCHAR(255) DEFAULT NULL,
  note VARCHAR(255) DEFAULT NULL,
  created_by INT UNSIGNED DEFAULT NULL,
  delivered_at DATETIME DEFAULT NULL,
  received_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_distributions_status (status),
  KEY idx_distributions_request (aid_request_id),
  CONSTRAINT fk_distributions_request FOREIGN KEY (aid_request_id) REFERENCES aid_requests (id) ON DELETE CASCADE,
  CONSTRAINT fk_distributions_need FOREIGN KEY (food_need_id) REFERENCES food_needs (id) ON DELETE CASCADE,
  CONSTRAINT fk_distributions_foodbank FOREIGN KEY (foodbank_id) REFERENCES institutions (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE distribution_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  distribution_id INT UNSIGNED NOT NULL,
  food_item_id INT UNSIGNED NOT NULL,
  stock_id INT UNSIGNED DEFAULT NULL,
  qty DECIMAL(10,2) NOT NULL,
  unit VARCHAR(20) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_distribution_items_dist (distribution_id),
  CONSTRAINT fk_distribution_items_dist FOREIGN KEY (distribution_id) REFERENCES distributions (id) ON DELETE CASCADE,
  CONSTRAINT fk_distribution_items_item FOREIGN KEY (food_item_id) REFERENCES food_items (id),
  CONSTRAINT fk_distribution_items_stock FOREIGN KEY (stock_id) REFERENCES food_stock (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED DEFAULT NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(40) DEFAULT NULL,
  entity_id INT UNSIGNED DEFAULT NULL,
  description VARCHAR(255) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_activity_user (user_id),
  KEY idx_activity_created (created_at),
  CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE site_settings (
  setting_key VARCHAR(60) NOT NULL,
  setting_value TEXT DEFAULT NULL,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Shared session store (SESSION_DRIVER=db) for serverless/container hosts.
CREATE TABLE app_sessions (
  id VARCHAR(128) NOT NULL,
  data MEDIUMBLOB NOT NULL,
  last_activity INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY idx_app_sessions_activity (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Uploaded proofs, receipts and licenses (UPLOAD_DRIVER=db).
CREATE TABLE media_files (
  path VARCHAR(191) NOT NULL,
  mime VARCHAR(100) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  data LONGBLOB NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
