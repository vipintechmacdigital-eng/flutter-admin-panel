<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, X-API-KEY');

$envPath = __DIR__ . '/.env';
if (file_exists($envPath)) {
    $lines = file($envPath);
    if (is_array($lines)) {
        foreach ($lines as$rawLine) {
            $line = trim($rawLine);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }
            $parts = explode('=',$line, 2);
            $k = trim($parts[0]);
            $v = trim($parts[1], " \t\n\r\0\x0B\"'");
            $_ENV[$k] =$v;
        }
    }
}

function envVal($key,$default = '') {
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return $_ENV[$key];
    }
    $g = getenv($key);
    if ($g !== false &&$g !== '') {
        return $g;
    }
    return $default;
}

$expectedKey = envVal('API_SECRET_KEY');$providedKey = '';
if (isset($_SERVER['HTTP_X_API_KEY'])) {
    $providedKey =$_SERVER['HTTP_X_API_KEY'];
} elseif (isset($_GET['key'])) {
    $providedKey =$_GET['key'];
}

if ($expectedKey === '' || !hash_equals($expectedKey,$providedKey)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'status' => false, 'error' => 'Unauthorized']);
    exit;
}

$dbHost = envVal('DB_HOST');$dbName = envVal('DB_NAME');
$dbUser = envVal('DB_USER');$dbPass = envVal('DB_PASS');

try {
    $dsn = 'mysql:host=' . $dbHost . ';dbname=' .$dbName . ';charset=utf8mb4';
    $pdo = new PDO($dsn, $dbUser,$dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $cfgStmt = $pdo->query('SELECT * FROM app_config WHERE id = 1');$cfg = $cfgStmt ? ($cfgStmt->fetch() ?: []) : [];

    $safeQuery = function ($sql) use ($pdo) {
        try {
            $stmt = $pdo->query($sql);
            return $stmt ? $stmt->fetchAll() : [];
        } catch (Exception $e) {
            return [];
        }
    };

    $visibleSections =$safeQuery('SELECT instance_id, section_key, section_label, is_visible, sort_order FROM page_sections WHERE is_visible = 1 ORDER BY sort_order ASC, id ASC');
    if (empty($visibleSections)) {
        $visibleSections =$safeQuery('SELECT section_key, section_label, sort_order FROM page_sections ORDER BY sort_order ASC, id ASC');
    }

    echo json_encode([
        'success' => true,
        'status' => true,
        'config' => [
            'maintenance_mode' => !empty($cfg['maintenance_mode']),
            'maintenance_message' => isset($cfg['maintenance_message']) ?$cfg['maintenance_message'] : 'App is under maintenance. Please check back soon.',
            'min_app_version' => isset($cfg['min_app_version']) ?$cfg['min_app_version'] : '1.0.0',
            'announcement_text' => isset($cfg['announcement_text']) ?$cfg['announcement_text'] : '',
            'font_family' => !empty($cfg['font_family']) ?$cfg['font_family'] : 'Poppins',
            'popup' => [
                'enabled' => !empty($cfg['popup_enabled']),
                'title' => isset($cfg['popup_title']) ?$cfg['popup_title'] : '',
                'image_url' => isset($cfg['popup_image_url']) ?$cfg['popup_image_url'] : '',
                'action_url' => isset($cfg['popup_action_url']) ?$cfg['popup_action_url'] : '',
            ],
        ],
        'section_order' => $visibleSections,
        'page_rules' => $safeQuery('SELECT page_type, target_handle, section_key, section_label, is_enabled, sort_order FROM page_section_rules ORDER BY sort_order ASC, id ASC'),
        'banners' => $safeQuery('SELECT * FROM banners ORDER BY sort_order ASC, id ASC'),
        'curated_sections' => $safeQuery('SELECT * FROM curated_sections ORDER BY sort_order ASC, id ASC'),
        'collection_list' => $safeQuery('SELECT * FROM collection_list ORDER BY sort_order ASC, id ASC'),
        'multicolumn' => $safeQuery('SELECT * FROM multicolumn_items ORDER BY sort_order ASC, id ASC'),
        'featured_products' => $safeQuery('SELECT * FROM featured_products ORDER BY sort_order ASC, id ASC'),
        'shop_by_brand' => $safeQuery('SELECT * FROM shop_by_brand ORDER BY sort_order ASC, id ASC'),
        'testimonials' => $safeQuery('SELECT * FROM testimonials ORDER BY sort_order ASC, id ASC'),
        'usp_section' => $safeQuery('SELECT * FROM usp_items ORDER BY sort_order ASC, id ASC'),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'status' => false, 'error' => 'Database error']);
}