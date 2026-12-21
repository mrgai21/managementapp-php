-- ============================================================
--  AL-ARABI Shipment System - database schema
--  MySQL 8 / MariaDB 10.4+  (XAMPP)
--  Import this file first, then seed.sql
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS order_status_history;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS agent_branches;
DROP TABLE IF EXISTS trader_prices;
DROP TABLE IF EXISTS delivery_agents;
DROP TABLE IF EXISTS employees;
DROP TABLE IF EXISTS traders;
DROP TABLE IF EXISTS permissions;
DROP TABLE IF EXISTS regions;
DROP TABLE IF EXISTS cities;
DROP TABLE IF EXISTS branches;
DROP TABLE IF EXISTS governorates;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- users: one login table for every account type
-- ------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(120) NOT NULL,
  email         VARCHAR(160) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('admin','trader','delivery') NOT NULL DEFAULT 'admin',
  phone         VARCHAR(30)  DEFAULT NULL,
  status        ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- settings: key/value pairs used by the Settings screen
-- ------------------------------------------------------------
CREATE TABLE settings (
  setting_key   VARCHAR(60)  NOT NULL,
  setting_value VARCHAR(255) NOT NULL,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- geography: governorate -> city -> region
-- ------------------------------------------------------------
CREATE TABLE governorates (
  id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name   VARCHAR(80) NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  PRIMARY KEY (id),
  UNIQUE KEY uq_governorates_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cities (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  governorate_id  INT UNSIGNED NOT NULL,
  name            VARCHAR(80) NOT NULL,
  shipping_fee    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  pickup_fee      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  status          ENUM('active','inactive') NOT NULL DEFAULT 'active',
  PRIMARY KEY (id),
  UNIQUE KEY uq_cities_gov_name (governorate_id, name),
  CONSTRAINT fk_cities_gov FOREIGN KEY (governorate_id) REFERENCES governorates (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE regions (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  city_id      INT UNSIGNED NOT NULL,
  name         VARCHAR(80) NOT NULL,
  shipping_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  city_fee     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  status       ENUM('active','inactive') NOT NULL DEFAULT 'active',
  PRIMARY KEY (id),
  UNIQUE KEY uq_regions_city_name (city_id, name),
  CONSTRAINT fk_regions_city FOREIGN KEY (city_id) REFERENCES cities (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- branches: the company's own offices
-- ------------------------------------------------------------
CREATE TABLE branches (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(80) NOT NULL,
  city_id    INT UNSIGNED DEFAULT NULL,
  phone      VARCHAR(30) DEFAULT NULL,
  status     ENUM('active','inactive') NOT NULL DEFAULT 'active',
  PRIMARY KEY (id),
  UNIQUE KEY uq_branches_name (name),
  CONSTRAINT fk_branches_city FOREIGN KEY (city_id) REFERENCES cities (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- permissions: the role x page x action matrix
-- ------------------------------------------------------------
CREATE TABLE permissions (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  role       ENUM('admin','trader','delivery') NOT NULL,
  page       VARCHAR(40) NOT NULL,
  can_view   TINYINT(1) NOT NULL DEFAULT 0,
  can_add    TINYINT(1) NOT NULL DEFAULT 0,
  can_edit   TINYINT(1) NOT NULL DEFAULT 0,
  can_delete TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_permissions_role_page (role, page)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- traders (merchants) - one row per trader, linked to a user login
-- ------------------------------------------------------------
CREATE TABLE traders (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id            INT UNSIGNED NOT NULL,
  store_name         VARCHAR(120) NOT NULL,
  governorate_id     INT UNSIGNED DEFAULT NULL,
  address            VARCHAR(255) DEFAULT NULL,
  receive_fee_pct    DECIMAL(5,2) NOT NULL DEFAULT 8.00,
  rejection_fee_pct  DECIMAL(5,2) NOT NULL DEFAULT 2.00,
  special_pricing    TINYINT(1) NOT NULL DEFAULT 0,
  send_report        TINYINT(1) NOT NULL DEFAULT 1,
  status             ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_traders_user (user_id),
  CONSTRAINT fk_traders_user FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT fk_traders_gov FOREIGN KEY (governorate_id) REFERENCES governorates (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE trader_prices (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  trader_id INT UNSIGNED NOT NULL,
  city_id   INT UNSIGNED NOT NULL,
  price     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (id),
  UNIQUE KEY uq_trader_prices (trader_id, city_id),
  CONSTRAINT fk_tp_trader FOREIGN KEY (trader_id) REFERENCES traders (id) ON DELETE CASCADE,
  CONSTRAINT fk_tp_city FOREIGN KEY (city_id) REFERENCES cities (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- delivery agents (couriers) - one row per agent, linked to a user login
-- ------------------------------------------------------------
CREATE TABLE delivery_agents (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NOT NULL,
  vehicle_no      VARCHAR(40) DEFAULT NULL,
  company_pct     DECIMAL(5,2) NOT NULL DEFAULT 60.00,
  delivery_pct    DECIMAL(5,2) NOT NULL DEFAULT 40.00,
  commission_type ENUM('percent','per_order') NOT NULL DEFAULT 'percent',
  per_order_fee   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  address         VARCHAR(255) DEFAULT NULL,
  status          ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_agents_user (user_id),
  CONSTRAINT fk_agents_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE agent_branches (
  agent_id  INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (agent_id, branch_id),
  CONSTRAINT fk_ab_agent FOREIGN KEY (agent_id) REFERENCES delivery_agents (id) ON DELETE CASCADE,
  CONSTRAINT fk_ab_branch FOREIGN KEY (branch_id) REFERENCES branches (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- employees: office staff (admin logins with a job title)
-- ------------------------------------------------------------
CREATE TABLE employees (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  branch_id  INT UNSIGNED DEFAULT NULL,
  job_title  VARCHAR(80) DEFAULT NULL,
  bank_name  VARCHAR(80) DEFAULT NULL,
  address    VARCHAR(255) DEFAULT NULL,
  status     ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_employees_user (user_id),
  CONSTRAINT fk_emp_user FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT fk_emp_branch FOREIGN KEY (branch_id) REFERENCES branches (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- orders
-- money columns are a snapshot taken when the order is created
-- ------------------------------------------------------------
CREATE TABLE orders (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_no       VARCHAR(24) NOT NULL,
  trader_id      INT UNSIGNED NOT NULL,
  created_by     INT UNSIGNED DEFAULT NULL,
  customer_name  VARCHAR(120) NOT NULL,
  phone1         VARCHAR(30)  NOT NULL,
  phone2         VARCHAR(30)  DEFAULT NULL,
  email          VARCHAR(160) DEFAULT NULL,
  governorate_id INT UNSIGNED DEFAULT NULL,
  city_id        INT UNSIGNED NOT NULL,
  region_id      INT UNSIGNED DEFAULT NULL,
  address        VARCHAR(255) DEFAULT NULL,
  inside_street  TINYINT(1) NOT NULL DEFAULT 0,
  branch_id      INT UNSIGNED DEFAULT NULL,
  delivery_type  ENUM('home','branch','pickup') NOT NULL DEFAULT 'home',
  shipping_type  ENUM('normal','two_days','24h','on_branch') NOT NULL DEFAULT 'normal',
  paying_type    ENUM('cod','bank','card') NOT NULL DEFAULT 'cod',
  order_cost     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total_weight   DECIMAL(8,3)  NOT NULL DEFAULT 0.000,
  shipping_fee   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  cod_fee        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  handling_fee   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  rejection_fee  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  agent_commission DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  notes          TEXT,
  status         ENUM('new','pending','shipping','delivered','cancelled') NOT NULL DEFAULT 'new',
  agent_id       INT UNSIGNED DEFAULT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  delivered_at   DATETIME DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_no (order_no),
  KEY idx_orders_trader (trader_id),
  KEY idx_orders_agent (agent_id),
  KEY idx_orders_status (status),
  KEY idx_orders_created (created_at),
  KEY idx_orders_city (city_id),
  CONSTRAINT fk_orders_trader FOREIGN KEY (trader_id) REFERENCES traders (id),
  CONSTRAINT fk_orders_city FOREIGN KEY (city_id) REFERENCES cities (id),
  CONSTRAINT fk_orders_region FOREIGN KEY (region_id) REFERENCES regions (id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_gov FOREIGN KEY (governorate_id) REFERENCES governorates (id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_branch FOREIGN KEY (branch_id) REFERENCES branches (id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_agent FOREIGN KEY (agent_id) REFERENCES delivery_agents (id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_items (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id     INT UNSIGNED NOT NULL,
  product_name VARCHAR(160) NOT NULL,
  quantity     INT UNSIGNED NOT NULL DEFAULT 1,
  weight_kg    DECIMAL(8,3) NOT NULL DEFAULT 0.000,
  PRIMARY KEY (id),
  KEY idx_items_order (order_id),
  CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_status_history (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id   INT UNSIGNED NOT NULL,
  status     ENUM('new','pending','shipping','delivered','cancelled') NOT NULL,
  note       VARCHAR(255) DEFAULT NULL,
  changed_by INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_history_order (order_id),
  CONSTRAINT fk_history_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_history_user FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
