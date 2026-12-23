-- ============================================================
--  Shipping Company - النسخة الصغيرة: قاعدة البيانات
--  أربع جداول بس: users, traders, cities, orders
--
--  طريقة الاستيراد في XAMPP:
--    1) افتح http://localhost/phpmyadmin
--    2) New -> اسم القاعدة: alarabi_small
--    3) Import -> اختار الملف ده -> Go
--  الملف ده بيعمل الجداول و بيحط بيانات تجربة في نفس الوقت.
-- ============================================================

SET NAMES utf8mb4;

-- بنمسح الجداول الأول لو كانت موجودة (ترتيب المسح مهم
-- لأن orders بيعتمد على traders و cities)
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS cities;
DROP TABLE IF EXISTS traders;
DROP TABLE IF EXISTS users;

-- ------------------------------------------------------------
-- 1) users : كل اللي بيسجلوا دخول (مدير أو تاجر)
-- ------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,   -- رقم يزيد لوحده
  name          VARCHAR(120) NOT NULL,                  -- الاسم
  email         VARCHAR(160) NOT NULL,                  -- الإيميل (للدخول)
  password_hash VARCHAR(255) NOT NULL,                  -- الباسورد مشفر
  role          ENUM('admin','trader') NOT NULL DEFAULT 'admin',
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)                     -- مفيش إيميل مكرر
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2) traders : التجار اللي بيبعتوا الطلبات
--    شركة الشحن هي الحلقة اللي بين الشركة المنتجة و التاجر،
--    فعشان كده التاجر هو الطرف التاني في الطلب (مفيش "عميل").
-- ------------------------------------------------------------
CREATE TABLE traders (
  id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name  VARCHAR(120) NOT NULL,                          -- اسم المحل
  phone VARCHAR(30)  DEFAULT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3) cities : المدن اللي بنشحن ليها
--    (سعر الشحن بقى نسبة من تكلفة البضاعة، شوف عمود
--     shipping_cost جوه جدول orders تحت)
-- ------------------------------------------------------------
CREATE TABLE cities (
  id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4) orders : الطلبات نفسها
--    trader_id و city_id بيعملوا "علاقة" بالجدولين التانيين
--
--    أهم جزء في الجدول ده: الفلوس كلها DECIMAL (مش FLOAT)
--    عشان الحساب يبقى بالمليم بالظبط، و الشحن و الإجمالي
--    أعمدة محسوبة (GENERATED ... STORED) يعني الداتابيز نفسها
--    هي اللي بتحسبهم، مش السيرفر و لا الصفحة:
--
--      shipping_cost = 10% من goods_cost
--      total_cost    = goods_cost + shipping_cost
--
--    كلمة STORED معناها إن القيمة بتتحسب مرة واحدة وقت الإدخال
--    و بتتحفظ في الجدول زي أي عمود عادي، فبتيجي جاهزة في أي SELECT.
--    و المستخدم بيبعت goods_cost بس، و الباقي الداتابيز بتعمله.
-- ------------------------------------------------------------
CREATE TABLE orders (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_no      VARCHAR(24) NOT NULL,                   -- ORD-2026-0001
  trader_id     INT UNSIGNED NOT NULL,                  -- التاجر صاحب الطلب
  city_id       INT UNSIGNED NOT NULL,                  -- المدينة
  goods_cost    DECIMAL(12,2) NOT NULL DEFAULT 0.00,    -- تكلفة البضاعة (اللي بنكتبه)
  shipping_cost DECIMAL(12,2)
                GENERATED ALWAYS AS (ROUND(goods_cost * 0.10, 2)) STORED,
                                                        -- 10% من تكلفة البضاعة (محسوب)
  total_cost    DECIMAL(12,2)
                GENERATED ALWAYS AS (goods_cost + shipping_cost) STORED,
                                                        -- البضاعة + الشحن (محسوب)
  status        ENUM('new','pending','shipping','delivered','cancelled')
                NOT NULL DEFAULT 'new',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_no (order_no),
  KEY idx_orders_trader (trader_id),
  CONSTRAINT fk_orders_trader FOREIGN KEY (trader_id) REFERENCES traders (id),
  CONSTRAINT fk_orders_city   FOREIGN KEY (city_id)   REFERENCES cities (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  بيانات التجربة
--  الباسوردات: admin123 و trader123 (مشفرة بـ password_hash)
-- ============================================================

INSERT INTO users (id, name, email, password_hash, role) VALUES
(1, 'Mohamed Ramadan', 'admin@shipping.test',
 '$2y$10$zMDq5VYnYmx9PliMzgcfBeNwA2hBvL1hHgFsURSMQ6dnJ4qKu2xv6', 'admin'),
(2, 'Nour El-Sayed', 'trader@shipping.test',
 '$2y$10$5WmormovgR4.xseSvED/UuxFAqpKpUOeZuzY6FjqdQZens.EHxL5m', 'trader');

INSERT INTO traders (id, name, phone) VALUES
(1, 'Fresh Market', '01000000011'),
(2, 'Amir Stores', '01000000022'),
(3, 'Nour Pharmacy Supplies', '01000000033');

INSERT INTO cities (id, name) VALUES
(1, 'Nasr City'),
(2, 'Maadi'),
(3, 'Dokki'),
(4, 'Smouha');

-- لاحظ: بنكتب goods_cost بس. shipping_cost و total_cost
-- الداتابيز بتحسبهم لوحدها وقت الإدخال.
INSERT INTO orders (order_no, trader_id, city_id, goods_cost, status, created_at) VALUES
('ORD-2026-0001', 1, 1, 12500.00, 'delivered', '2026-12-18 10:15:00'),
('ORD-2026-0002', 2, 3,  8600.00, 'delivered', '2026-12-19 09:40:00'),
('ORD-2026-0003', 3, 4, 23400.00, 'shipping',  '2026-12-20 13:10:00'),
('ORD-2026-0004', 1, 2,  6400.00, 'cancelled', '2026-12-20 15:20:00'),
('ORD-2026-0005', 2, 4, 19080.00, 'pending',   '2026-12-21 08:55:00'),
('ORD-2026-0006', 1, 1,  43000.00, 'new',       '2026-12-21 10:00:00'),
('ORD-2026-0007', 1, 3, 14500.00, 'delivered', '2026-10-08 11:05:00'),
('ORD-2026-0008', 3, 2,  98000.00, 'delivered', '2026-10-22 16:30:00'),
('ORD-2026-0009', 2, 1, 17200.00, 'delivered', '2026-09-11 09:20:00'),
('ORD-2026-0010', 1, 4, 118000.00, 'delivered', '2026-09-27 14:45:00'),
('ORD-2026-0011', 2, 2, 1500.00, 'delivered', '2026-08-27 14:45:00'),
('ORD-2026-0012', 1, 3, 150000.00, 'delivered', '2026-08-27 14:45:00'),
('ORD-2026-0013', 1, 1, 1000000.00, 'cancelled', '2026-08-27 14:45:00'),
('ORD-2026-0014', 3, 4, 150000.00, 'delivered', '2026-07-27 14:45:00'),
('ORD-2026-0015', 3, 2, 1000000.00, 'cancelled', '2026-07-27 14:45:00'),
('ORD-2026-0016', 2, 2, 150000.00, 'delivered', '2026-06-27 14:45:00'),
('ORD-2026-0017', 2, 3, 1000000.00, 'cancelled', '2026-06-27 14:45:00');
