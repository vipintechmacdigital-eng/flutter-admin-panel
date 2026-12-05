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
    section_key VARCHAR(60) PRIMARY KEY,
    section_label VARCHAR(120) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0
);

INSERT IGNORE INTO page_sections (section_key, section_label, sort_order) VALUES
('banners', 'Home Screen Banners', 1),
('curated_sections', 'Curated Shopify Collections', 2),
('collection_list', '1. Collection List', 3),
('multicolumn_items', '2. Multicolumn', 4),
('featured_products', '3. Featured Product', 5),
('shop_by_brand', '4. Shop by Brand', 6),
('testimonials', '5. Testimonial', 7),
('usp_items', '6. USP Section', 8);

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