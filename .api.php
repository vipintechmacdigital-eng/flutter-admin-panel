<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, X-API-KEY');

require_once 'config.php';

// API Secret Key check (X-API-KEY header ya ?key=... query param)
$headers = function_exists('getallheaders') ? array_change_key_case(getallheaders(), CASE_LOWER) : [];
$clientKey = $headers['x-api-key'] ?? ($_GET['key'] ?? '');

if (!empty($_ENV['API_SECRET_KEY']) && $clientKey !== $_ENV['API_SECRET_KEY']) {
    http_response_code(401);
    echo json_encode([
        'status' => false,
        'message' => 'Unauthorized: Invalid API key'
    ]);
    exit;
}

try {
    $config = $pdo->query("SELECT * FROM app_config WHERE id = 1")->fetch();
    $banners = $pdo->query(
        "SELECT id, title, image_url, redirect_type, redirect_value, sort_order
         FROM banners
         WHERE is_active = 1
         ORDER BY sort_order ASC, id DESC"
    )->fetchAll();
    $curated = $pdo->query(
        "SELECT id, section_title, shopify_collection_handle, badge_text, sort_order
         FROM curated_sections
         WHERE is_active = 1
         ORDER BY sort_order ASC, id DESC"
    )->fetchAll();

    echo json_encode([
        'status' => true,
        'config' => [
            'maintenance_mode' => (bool)($config['maintenance_mode'] ?? 0),
            'maintenance_message' => $config['maintenance_message'] ?? '',
            'min_app_version' => $config['min_app_version'] ?? '1.0.0',
            'announcement_text' => $config['announcement_text'] ?? '',
            'popup' => [
                'enabled' => (bool)($config['popup_enabled'] ?? 0),
                'title' => $config['popup_title'] ?? '',
                'image_url' => $config['popup_image_url'] ?? '',
                'action_url' => $config['popup_action_url'] ?? ''
            ]
        ],
        'banners' => $banners,
        'curated_sections' => $curated
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => false,
        'message' => 'Failed to load app data'
    ]);
}
?>