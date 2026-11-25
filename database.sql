-- =====================================================================
-- Adeeb Medical Store  |  File: medicare/database.sql
-- Import into a newly created database using phpMyAdmin.
-- This export intentionally contains no default admin/customer credentials or private records.
-- Create the first admin with: php database/create-admin.php (see README.md).
-- =====================================================================

CREATE DATABASE IF NOT EXISTS medicare_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE medicare_db;

SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1. SETTINGS (configurable delivery charge, threshold, store info)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
    setting_key   VARCHAR(60)  NOT NULL PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. ADMINS
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admins (
    admin_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name  VARCHAR(100) NOT NULL,
    email      VARCHAR(150) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,
    role       ENUM('super_admin','manager','pharmacist') NOT NULL DEFAULT 'manager',
    is_active  TINYINT(1) NOT NULL DEFAULT 1,
    last_login DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. USERS (customers)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    user_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name  VARCHAR(100) NOT NULL,
    email      VARCHAR(150) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,
    phone      VARCHAR(20)  NULL,
    address    VARCHAR(255) NULL,
    city       VARCHAR(80)  NULL,
    postal_code VARCHAR(15) NULL,
    status     ENUM('active','blocked') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_status (status)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. CATEGORIES
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS categories (
    category_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(100) NOT NULL UNIQUE,
    slug          VARCHAR(120) NOT NULL UNIQUE,
    icon_class    VARCHAR(60)  NULL COMMENT 'Font Awesome class used if no image',
    image         VARCHAR(255) NULL,
    description   VARCHAR(255) NULL,
    sort_order    INT NOT NULL DEFAULT 0,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cat_active_sort (is_active, sort_order)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. PRODUCTS
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS products (
    product_id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id       INT UNSIGNED NOT NULL,
    product_name      VARCHAR(150) NOT NULL,
    pack_size         VARCHAR(60)  NULL COMMENT 'e.g. 20 Tablets',
    slug              VARCHAR(170) NOT NULL UNIQUE,
    sku               VARCHAR(40)  NOT NULL UNIQUE,
    manufacturer      VARCHAR(120) NULL,
    short_description VARCHAR(255) NULL,
    description       TEXT NULL,
    ingredients       TEXT NULL,
    usage_info        TEXT NULL,
    price             DECIMAL(10,2) NOT NULL,
    discount_price    DECIMAL(10,2) NULL COMMENT 'NULL = no discount',
    stock_quantity    INT NOT NULL DEFAULT 0,
    low_stock_level   INT NOT NULL DEFAULT 10,
    expiry_date       DATE NULL,
    main_image        VARCHAR(255) NULL,
    is_featured       TINYINT(1) NOT NULL DEFAULT 0,
    is_active         TINYINT(1) NOT NULL DEFAULT 1,
    created_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_products_category FOREIGN KEY (category_id)
        REFERENCES categories(category_id) ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_products_category (category_id),
    INDEX idx_products_featured (is_featured, is_active),
    INDEX idx_products_expiry (expiry_date),
    INDEX idx_products_stock (stock_quantity),
    FULLTEXT INDEX ft_products_search (product_name, short_description, manufacturer)
) ENGINE=InnoDB;

-- Gallery images for the product details page
CREATE TABLE IF NOT EXISTS product_images (
    image_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    CONSTRAINT fk_pimg_product FOREIGN KEY (product_id)
        REFERENCES products(product_id) ON DELETE CASCADE,
    INDEX idx_pimg_product (product_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. ORDERS & ORDER ITEMS
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS orders (
    order_id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_number    VARCHAR(20) NOT NULL UNIQUE,
    user_id         INT UNSIGNED NOT NULL,
    subtotal        DECIMAL(10,2) NOT NULL,
    delivery_charge DECIMAL(10,2) NOT NULL DEFAULT 0,
    total_amount    DECIMAL(10,2) NOT NULL,
    payment_method  ENUM('COD') NOT NULL DEFAULT 'COD',
    payment_status  ENUM('unpaid','paid','refunded') NOT NULL DEFAULT 'unpaid',
    order_status    ENUM('pending','confirmed','processing','shipped','delivered','cancelled')
                    NOT NULL DEFAULT 'pending',
    shipping_name   VARCHAR(100) NOT NULL,
    shipping_phone  VARCHAR(20)  NOT NULL,
    shipping_address VARCHAR(255) NOT NULL,
    shipping_city   VARCHAR(80)  NOT NULL,
    notes           VARCHAR(255) NULL,
    cancel_reason   VARCHAR(255) NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id)
        REFERENCES users(user_id) ON DELETE RESTRICT,
    INDEX idx_orders_user (user_id),
    INDEX idx_orders_status (order_status),
    INDEX idx_orders_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
    item_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id     INT UNSIGNED NOT NULL,
    product_id   INT UNSIGNED NOT NULL,
    product_name VARCHAR(150) NOT NULL COMMENT 'snapshot at purchase time',
    unit_price   DECIMAL(10,2) NOT NULL COMMENT 'price actually charged',
    quantity     INT UNSIGNED NOT NULL,
    line_total   DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_oi_order FOREIGN KEY (order_id)
        REFERENCES orders(order_id) ON DELETE CASCADE,
    CONSTRAINT fk_oi_product FOREIGN KEY (product_id)
        REFERENCES products(product_id) ON DELETE RESTRICT,
    INDEX idx_oi_order (order_id),
    INDEX idx_oi_product (product_id)
) ENGINE=InnoDB;

-- Order tracking timeline
CREATE TABLE IF NOT EXISTS order_status_history (
    history_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id   INT UNSIGNED NOT NULL,
    status     VARCHAR(20) NOT NULL,
    note       VARCHAR(255) NULL,
    changed_by INT UNSIGNED NULL COMMENT 'admin_id, NULL = system/customer',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_osh_order FOREIGN KEY (order_id)
        REFERENCES orders(order_id) ON DELETE CASCADE,
    INDEX idx_osh_order (order_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. CART (persistent cart for logged-in users; guests use $_SESSION)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cart (
    cart_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    quantity   INT UNSIGNED NOT NULL DEFAULT 1,
    added_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_cart_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_cart_product FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE,
    UNIQUE KEY uq_cart_user_product (user_id, product_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. WISHLIST
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS wishlist (
    wishlist_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    product_id  INT UNSIGNED NOT NULL,
    added_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_wl_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_wl_product FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE,
    UNIQUE KEY uq_wl_user_product (user_id, product_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- ---------------------------------------------------------------------
-- 10. INVENTORY LOGS (stock movement history)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS inventory_logs (
    log_id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id      INT UNSIGNED NOT NULL,
    change_type     ENUM('purchase','sale','adjustment','return','expired','cancelled_order') NOT NULL,
    quantity_change INT NOT NULL COMMENT 'positive = added, negative = removed',
    stock_after     INT NOT NULL,
    reference       VARCHAR(60) NULL COMMENT 'e.g. order number',
    note            VARCHAR(255) NULL,
    admin_id        INT UNSIGNED NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_il_product FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE,
    CONSTRAINT fk_il_admin   FOREIGN KEY (admin_id)   REFERENCES admins(admin_id)     ON DELETE SET NULL,
    INDEX idx_il_product (product_id),
    INDEX idx_il_created (created_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 9. CONTACT, TESTIMONIALS AND HERO SLIDES
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS contact_messages (
    message_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL,
    email      VARCHAR(150) NOT NULL,
    subject    VARCHAR(150) NOT NULL,
    message    TEXT NOT NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cm_read (is_read)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS testimonials (
    testimonial_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_name  VARCHAR(100) NOT NULL,
    profile_image  VARCHAR(255) NULL,
    rating         TINYINT UNSIGNED NOT NULL DEFAULT 5,
    review         VARCHAR(255) NOT NULL,
    is_active      TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS hero_slides (
    slide_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tagline     VARCHAR(80)  NOT NULL,
    headline    VARCHAR(120) NOT NULL,
    highlight   VARCHAR(60)  NOT NULL COMMENT 'teal-coloured part of headline',
    subtitle    VARCHAR(255) NOT NULL,
    image       VARCHAR(255) NOT NULL,
    button_text VARCHAR(40)  NOT NULL DEFAULT 'Shop Now',
    button_link VARCHAR(150) NOT NULL DEFAULT 'products.php',
    sort_order  INT NOT NULL DEFAULT 0,
    is_active   TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- SAMPLE DATA
-- =====================================================================

INSERT INTO settings (setting_key, setting_value) VALUES
('currency_symbol',          'PKR'),
('delivery_charge',          '200'),
('free_delivery_threshold',  '3000'),
('store_phone',              '+92 300 0000000'),
('store_email',              'support@example.com'),
('store_address',            'Adeeb Technology Lab, Bahawalpur, Pakistan');

INSERT INTO categories (category_name, slug, icon_class, description, sort_order) VALUES
('Medicines',               'medicines',     'fa-pills',          'Medicines and pharmacy essentials', 1),
('Vitamins & Supplements',  'vitamins-supplements', 'fa-leaf',    'Daily vitamins and dietary supplements', 2),
('Personal Care',           'personal-care', 'fa-pump-soap',      'Skin, hair and hygiene essentials', 3),
('Medical Devices',         'medical-devices','fa-thermometer-half','Monitors, thermometers and testers', 4),
('Health Equipment',        'health-equipment','fa-stethoscope',  'Home health and mobility equipment', 5),
('Baby Care',               'baby-care',     'fa-baby',           'Feeding, hygiene and baby wellness', 6),
('First Aid',               'first-aid',     'fa-briefcase-medical','Bandages, antiseptics and kits', 7),
('Wellness',                'wellness',      'fa-spa',            'Herbal and lifestyle wellness products', 8);

-- Main product images use the bundled artwork or optional admin uploads.
INSERT INTO products
(category_id, product_name, pack_size, slug, sku, manufacturer, short_description, description, ingredients, usage_info,
 price, discount_price, stock_quantity, low_stock_level, expiry_date, main_image, is_featured) VALUES
(1,'Paracetamol 500mg','20 Tablets','paracetamol-500mg','MED-001','GSK Pakistan','Fast relief from fever and mild to moderate pain.',
 'Paracetamol is a widely used analgesic and antipyretic for headache, toothache, muscle pain and fever.',
 'Each tablet contains Paracetamol 500 mg.','Adults: 1-2 tablets every 4-6 hours. Do not exceed 8 tablets in 24 hours.',
 120.00,108.00,250,30,'2028-03-31', 'paracetamol.jpg', 1),
(2,'Omega-3 Fish Oil','100 Softgels','omega-3-fish-oil','SUP-001','Nature''s Best','Supports heart, brain and joint health.',
 'High-strength fish oil rich in EPA and DHA essential fatty acids.',
 'Fish oil concentrate 1000 mg (EPA 180 mg, DHA 120 mg).','Adults: 1 softgel twice daily with meals.',
 4200.00,NULL,80,10,'2027-12-31', 'omega3.jpg', 1),
(2,'Vitamin C 1000mg','60 Tablets','vitamin-c-1000mg','SUP-002','Health Plus','Immune support and antioxidant protection.',
 'High-potency vitamin C to support immunity and collagen formation.',
 'Ascorbic Acid 1000 mg per tablet.','Adults: 1 tablet daily after a meal.',
 1800.00,NULL,120,15,'2028-01-31', 'vitamin-c.jpg', 1),
(4,'Blood Glucose Monitor','+ 10 Test Strips','blood-glucose-monitor','DEV-001','AccuTrack','Accurate home blood sugar monitoring in 5 seconds.',
 'Compact digital glucometer with large display, memory of 300 readings and included test strips and lancets.',
 'Device, 10 strips, 10 lancets, lancing pen, carry case.','Insert strip, apply a small blood drop, read result in 5 seconds.',
 7000.00,NULL,35,8,'2029-06-30', 'glucose-monitor.jpg', 1),
(1,'Cetirizine 10mg','10 Tablets','cetirizine-10mg','MED-003','Searle Pakistan','Relief from allergy and hay fever symptoms.',
 'Antihistamine for sneezing, runny nose and itchy eyes.',
 'Cetirizine hydrochloride 10 mg.','Adults: 1 tablet once daily.',
 150.00,135.00,5,20,'2027-11-30', 'cetirizine.jpg', 0),
(1,'ORS Electrolyte Sachets','10 Sachets','ors-electrolyte-sachets','MED-004','Hilton Pharma','Oral rehydration salts for dehydration.',
 'Replaces fluids and electrolytes lost through diarrhea or heat.',
 'Sodium chloride, potassium chloride, glucose, sodium citrate.','Dissolve one sachet in 200 ml clean water.',
 250.00,NULL,140,25,'2027-10-15', 'ors.jpg', 0),
(2,'Multivitamin Daily','30 Tablets','multivitamin-daily','SUP-003','Health Plus','Complete daily multivitamin and mineral formula.',
 'Fills nutritional gaps with essential vitamins and minerals.',
 'Vitamins A, B-complex, C, D3, E, zinc, magnesium.','Adults: 1 tablet daily with food.',
 1500.00,1275.00,90,15,'2028-02-28', 'multivitamin.jpg', 1),
(2,'Calcium + Vitamin D3','60 Tablets','calcium-vitamin-d3','SUP-004','Nature''s Best','Supports strong bones and teeth.',
 'Calcium with vitamin D3 for improved absorption.',
 'Calcium carbonate 600 mg, Vitamin D3 400 IU.','Adults: 1 tablet twice daily.',
 1650.00,NULL,70,10,'2028-04-30', 'calcium.jpg', 0),
(3,'Moisturizing Face Wash','150 ml','moisturizing-face-wash','PC-001','DermaCare','Gentle daily cleanser for all skin types.',
 'Soap-free formula that cleans without drying.',
 'Aqua, glycerin, aloe vera extract, panthenol.','Massage onto wet face, rinse well.',
 650.00,585.00,100,15,'2028-08-31', 'facewash.jpg', 0),
(3,'Alcohol-Free Hand Sanitizer','250 ml','hand-sanitizer-250ml','PC-002','PureHands','Kills 99.9% of germs, gentle on skin.',
 'Fast-drying gel sanitizer with moisturizers.',
 'Benzalkonium chloride, aloe vera, glycerin.','Apply to palms and rub until dry.',
 350.00,NULL,200,30,'2028-05-31', 'sanitizer.jpg', 0),
(4,'Digital Thermometer','1 Piece','digital-thermometer','DEV-002','AccuTrack','Fast and accurate digital temperature reading.',
 'Flexible-tip digital thermometer with fever alarm.',
 'Thermometer, battery, protective case.','Place under tongue or arm until beep.',
 850.00,NULL,75,10,'2030-01-31', 'thermometer.jpg', 0),
(5,'Digital Blood Pressure Monitor','Upper Arm','digital-bp-monitor','EQ-001','OmniCare','Clinically validated automatic BP monitor.',
 'Upper-arm monitor with irregular heartbeat detection and 90-reading memory.',
 'Monitor, cuff, 4 AAA batteries, manual.','Rest 5 minutes, wear cuff on bare arm, press start.',
 9500.00,8550.00,25,5,'2030-03-31', 'bp-monitor.jpg', 1),
(6,'Baby Feeding Bottle','250 ml','baby-feeding-bottle','BB-001','TinyCare','BPA-free anti-colic feeding bottle.',
 'Soft silicone nipple and anti-colic valve for comfortable feeding.',
 'BPA-free polypropylene, silicone nipple.','Sterilize before first use.',
 950.00,NULL,60,10,'2030-12-31', 'baby-bottle.jpg', 0),
(7,'First Aid Kit Deluxe','50 Pieces','first-aid-kit-deluxe','FA-001','SafeAid','Complete home and travel first aid kit.',
 'Bandages, gauze, antiseptic wipes, scissors, tape and more.',
 'See pack contents card.','Keep in a cool dry place.',
 2200.00,1980.00,40,8,'2029-10-31', 'first-aid-kit.jpg', 0),
(8,'Herbal Green Tea','25 Tea Bags','herbal-green-tea','WL-001','Herbal Harmony','Antioxidant-rich green tea for daily wellness.',
 'Pure green tea leaves, naturally light and refreshing.',
 '100% green tea leaves.','Steep one bag in hot water for 2-3 minutes.',
 550.00,NULL,0,10,'2027-08-31', 'green-tea.jpg', 0);

INSERT INTO product_images (product_id, image_path, sort_order) VALUES
(1,'paracetamol.jpg',1),
(2,'omega3.jpg',1),
(3,'vitamin-c.jpg',1),
(4,'glucose-monitor.jpg',1);

INSERT INTO hero_slides (tagline, headline, highlight, subtitle, image, button_link, sort_order) VALUES
('Your Health. Our Priority.','Feel Better. Live','Healthier.','Get genuine medicines and wellness products from the comfort of your home.','hero-1.jpg','products.php',1),
('Wellness Made Simple','Vitamins for a','Stronger You.','Boost your immunity with trusted vitamins and supplements delivered to your door.','hero-2.jpg','products.php?category=vitamins-supplements',2),
('Care For Your Little Ones','Gentle Care for','Happy Babies.','Safe, trusted baby care essentials for every stage.','hero-3.jpg','products.php?category=baby-care',3);
