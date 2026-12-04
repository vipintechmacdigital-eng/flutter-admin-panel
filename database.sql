CREATE TABLE IF NOT EXISTS app_config (
    id INT PRIMARY KEY DEFAULT 1,
    maintenance_mode TINYINT(1) DEFAULT 0,
    maintenance_message VARCHAR(255) DEFAULT 'App is under maintenance. Please check back soon.',
    min_app_version VARCHAR(20) DEFAULT '1.0.0',
    announcement_text VARCHAR(255) DEFAULT 'Free shipping on orders above Rs 999!',
    popup_enabled TINYINT(1) DEFAULT 0,
    popup_title VARCHAR(150) DEFAULT 'Special Offer!',
    popup_image_url TEXT,
    popup_action_url VARCHAR(255),
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT IGNORE INTO app_config (id) VALUES (1);

CREATE TABLE IF NOT EXISTS banners (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    image_url TEXT NOT NULL,
    redirect_type VARCHAR(50) DEFAULT 'collection',
    redirect_value VARCHAR(255) NOT NULL,
    sort_order INT DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS curated_sections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    section_title VARCHAR(150) NOT NULL,
    shopify_collection_handle VARCHAR(150) NOT NULL,
    badge_text VARCHAR(50) DEFAULT 'Trending',
    sort_order INT DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1
);