<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, X-API-KEY');

$envPath = __DIR__ . '/.env';
if (file_exists($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES \vert{} FILE_SKIP_EMPTY_LINES) as$line) {
        if (str_starts_with(trim($line), '#') \vert{}\vert{} !str_contains($line, '=')) continue;
        [$k,$v] = explode('=', $line, 2);$_ENV[trim($k)] = trim($v, " \t\n\r\0\x0B\"'");
    }
}

function envVal(string $key, string$default = ''): string {
    return $_ENV[$key] ?? getenv($key) ?:$default;
}

$expectedKey = envVal('API_SECRET_KEY');$providedKey = $_SERVER['HTTP_X_API_KEY'] ?? ($_GET['key'] ?? '');

if ($expectedKey === '' || !hash_equals($expectedKey,$providedKey)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$dbHost = envVal('DB_HOST');$dbName = envVal('DB_NAME');
$dbUser = envVal('DB_USER');$dbPass = envVal('DB_PASS');

try {
    $pdo = new PDO(
        "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4",
        $dbUser,$dbPass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    $cfg =$pdo->query("SELECT * FROM app_config WHERE id = 1")->fetch() ?: [];

    $safeQuery = function (string $sql) use ($pdo): array {
        try {
            return $pdo->query($sql)->fetchAll();
        } catch (Throwable $e) {
            return [];
        }
    };

    echo json_encode([
        'success' => true,
        'config' => [
            'maintenance_mode' => (bool)($cfg['maintenance_mode'] ?? 0), 'maintenance_message' =>$cfg['maintenance_message'] ?? 'App is under maintenance. Please check back soon.',
            'min_app_version' => $cfg['min_app_version'] ?? '1.0.0',
            'announcement_text' => $cfg['announcement_text'] ?? '',
            'popup' => [
                'enabled' => (bool)($cfg['popup_enabled'] ?? 0), 'title' =>$cfg['popup_title'] ?? '',
                'image_url' => $cfg['popup_image_url'] ?? '',
                'action_url' => $cfg['popup_action_url'] ?? '',
            ],
        ],
        'section_order' => $safeQuery("SELECT section_key, section_label, sort_order FROM page_sections ORDER BY sort_order ASC"),
        'banners' => $safeQuery("SELECT * FROM banners ORDER BY sort_order ASC, id ASC"),
        'curated_sections' => $safeQuery("SELECT * FROM curated_sections ORDER BY sort_order ASC, id ASC"),
        'collection_list' => $safeQuery("SELECT * FROM collection_list ORDER BY sort_order ASC, id ASC"),
        'multicolumn' => $safeQuery("SELECT * FROM multicolumn_items ORDER BY sort_order ASC, id ASC"),
        'featured_products' => $safeQuery("SELECT * FROM featured_products ORDER BY sort_order ASC, id ASC"),
        'shop_by_brand' => $safeQuery("SELECT * FROM shop_by_brand ORDER BY sort_order ASC, id ASC"),
        'testimonials' => $safeQuery("SELECT * FROM testimonials ORDER BY sort_order ASC, id ASC"),
        'usp_section' => $safeQuery("SELECT * FROM usp_items ORDER BY sort_order ASC, id ASC"),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database error']);
}