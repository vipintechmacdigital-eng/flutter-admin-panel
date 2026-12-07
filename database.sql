CREATE TABLE IF NOT EXISTS app_config (
    id INT PRIMARY KEY DEFAULT 1,
    maintenance_mode TINYINT(1) NOT NULL DEFAULT 0,
    maintenance_message VARCHAR(255) NOT NULL DEFAULT 'App is under maintenance. Please check back soon.',
    min_app_version VARCHAR(20) NOT NULL DEFAULT '1.0.0',
    announcement_text VARCHAR(255) NOT NULL DEFAULT 'Free shipping on orders above Rs 999!',
    popup_enabled TINYINT(1) NOT NULL DEFAULT 0,
    popup_title VARCHAR(150) NOT NULL DEFAULT 'Special Offer!',
    popup_image_url TEXT,
    popup_action_url VARCHAR(255) NOT NULL DEFAULT ''
);

INSERT IGNORE INTO app_config (id) VALUES (1);

CREATE TABLE IF NOT EXISTS page_sections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    instance_id VARCHAR(80) NOT NULL UNIQUE,
    section_key VARCHAR(60) NOT NULL,
    section_label VARCHAR(120) NOT NULL,
    is_visible TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0
);

ALTER TABLE page_sections
    ADD COLUMN IF NOT EXISTS id INT AUTO_INCREMENT PRIMARY KEY FIRST,
    ADD COLUMN IF NOT EXISTS instance_id VARCHAR(80) NULL AFTER id,
    ADD COLUMN IF NOT EXISTS is_visible TINYINT(1) NOT NULL DEFAULT 1 AFTER section_label;

UPDATE page_sections
SET instance_id = CONCAT(section_key, '_default_', id)
WHERE instance_id IS NULL OR instance_id = '';

ALTER TABLE page_sections
    MODIFY COLUMN instance_id VARCHAR(80) NOT NULL,
    ADD UNIQUE KEY IF NOT EXISTS uniq_instance_id (instance_id);

INSERT IGNORE INTO page_sections (instance_id, section_key, section_label, is_visible, sort_order) VALUES
('sec_banners_1', 'banners', 'Home Screen Banners', 1, 1),
('sec_curated_1', 'curated_sections', 'Curated Shopify Collections', 1, 2),
('sec_col_list_1', 'collection_list', '1. Collection List', 1, 3),
('sec_multicolumn_1', 'multicolumn_items', '2. Multicolumn', 1, 4),
('sec_feat_prod_1', 'featured_products', '3. Featured Product', 1, 5),
('sec_brand_1', 'shop_by_brand', '4. Shop by Brand', 1, 6),
('sec_testimonial_1', 'testimonials', '5. Testimonial', 1, 7),
('sec_usp_1', 'usp_items', '6. USP Section', 1, 8);

CREATE TABLE IF NOT EXISTS banners (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    image_url TEXT NOT NULL,
    redirect_type ENUM('collection', 'product', 'url') NOT NULL DEFAULT 'collection',
    redirect_value VARCHAR(255) NOT NULL DEFAULT '',
    sort_order INT NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS curated_sections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    section_title VARCHAR(150) NOT NULL,
    shopify_collection_handle VARCHAR(255) NOT NULL,
    badge_text VARCHAR(50) NOT NULL DEFAULT 'Trending',
    sort_order INT NOT NULL DEFAULT 0
);

-- 1. Collection List
CREATE TABLE IF NOT EXISTS collection_list (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    collection_handle VARCHAR(255) NOT NULL,
    image_url TEXT NOT NULL,
    sort_order INT NOT NULL DEFAULT 0
);

-- 2. Multicolumn
CREATE TABLE IF NOT EXISTS multicolumn_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    heading VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    image_url TEXT NOT NULL,
    link_url VARCHAR(255) NOT NULL DEFAULT '',
    sort_order INT NOT NULL DEFAULT 0
);

-- 3. Featured Product
CREATE TABLE IF NOT EXISTS featured_products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    badge_text VARCHAR(80) NOT NULL DEFAULT 'Featured',
    product_handle VARCHAR(255) NOT NULL,
    custom_note VARCHAR(255) NOT NULL DEFAULT '',
    sort_order INT NOT NULL DEFAULT 0
);

-- 4. Shop by Brand
CREATE TABLE IF NOT EXISTS shop_by_brand (
    id INT AUTO_INCREMENT PRIMARY KEY,
    brand_name VARCHAR(120) NOT NULL,
    logo_url TEXT NOT NULL,
    search_query VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0
);

-- 5. Testimonial
CREATE TABLE IF NOT EXISTS testimonials (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_name VARCHAR(120) NOT NULL,
    location VARCHAR(120) NOT NULL DEFAULT '',
    rating INT NOT NULL DEFAULT 5,
    review_text TEXT NOT NULL,
    sort_order INT NOT NULL DEFAULT 0
);

-- 6. USP Section
CREATE TABLE IF NOT EXISTS usp_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    subtitle VARCHAR(200) NOT NULL,
    icon_name VARCHAR(60) NOT NULL DEFAULT 'verified',
    sort_order INT NOT NULL DEFAULT 0
);

-- Collection & Product Page Dropdown Rules
CREATE TABLE IF NOT EXISTS page_section_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    page_type VARCHAR(20) NOT NULL,
    target_handle VARCHAR(150) NOT NULL DEFAULT 'default',
    section_key VARCHAR(80) NOT NULL,
    section_label VARCHAR(150) NOT NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    UNIQUE KEY uniq_page_target_section (page_type, target_handle, section_key)
);

INSERT IGNORE INTO page_section_rules (page_type, target_handle, section_key, section_label, is_enabled, sort_order) VALUES
('collection', 'default', 'search_and_sort', 'Search & Sort Bar', 1, 1),
('collection', 'default', 'price_filter', 'Price Filter Chips', 1, 2),
('collection', 'default', 'products_grid', 'Products Grid', 1, 3),
('collection', 'default', 'usp_strip', 'Trust / USP Strip', 1, 4),

('product', 'default', 'image_gallery', 'Product Image Gallery & Thumbnails', 1, 1),
('product', 'default', 'title_price_stock', 'Title, Rating, Stock & Price', 1, 2),
('product', 'default', 'variant_selector', 'Variant Options & Quantity', 1, 3),
('product', 'default', 'description_box', 'Product Description', 1, 4),
('product', 'default', 'usp_strip', 'Trust / USP Strip', 1, 5);