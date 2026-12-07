<?php
session_start();

$envPath = __DIR__ . '/.env';
if (file_exists($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $_ENV[trim($k)] = trim($v, " \t\n\r\0\x0B\"'");
    }
}

function envVal(string $key, string $default = ''): string {
    return $_ENV[$key] ?? getenv($key) ?: $default;
}

if (empty($_SESSION['admin_logged_in'])) {
    header('Location: login.php');
    exit;
}

$pdo = new PDO(
    "mysql:host=" . envVal('DB_HOST') . ";dbname=" . envVal('DB_NAME') . ";charset=utf8mb4",
    envVal('DB_USER'),
    envVal('DB_PASS'),
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

$allowedTables = [
    'banners',
    'curated_sections',
    'collection_list',
    'multicolumn_items',
    'featured_products',
    'shop_by_brand',
    'testimonials',
    'usp_items',
];

$sectionTemplates = [
    'banners' => 'Home Screen Banners',
    'curated_sections' => 'Curated Shopify Collections',
    'collection_list' => '1. Collection List',
    'multicolumn_items' => '2. Multicolumn',
    'featured_products' => '3. Featured Product',
    'shop_by_brand' => '4. Shop by Brand',
    'testimonials' => '5. Testimonial',
    'usp_items' => '6. USP Section',
];

$defaultSections = [
    ['instance_id' => 'sec_banners_1', 'section_key' => 'banners', 'section_label' => 'Home Screen Banners', 'is_visible' => 1, 'sort_order' => 1],
    ['instance_id' => 'sec_curated_1', 'section_key' => 'curated_sections', 'section_label' => 'Curated Shopify Collections', 'is_visible' => 1, 'sort_order' => 2],
    ['instance_id' => 'sec_col_list_1', 'section_key' => 'collection_list', 'section_label' => '1. Collection List', 'is_visible' => 1, 'sort_order' => 3],
    ['instance_id' => 'sec_multicolumn_1', 'section_key' => 'multicolumn_items', 'section_label' => '2. Multicolumn', 'is_visible' => 1, 'sort_order' => 4],
    ['instance_id' => 'sec_feat_prod_1', 'section_key' => 'featured_products', 'section_label' => '3. Featured Product', 'is_visible' => 1, 'sort_order' => 5],
    ['instance_id' => 'sec_brand_1', 'section_key' => 'shop_by_brand', 'section_label' => '4. Shop by Brand', 'is_visible' => 1, 'sort_order' => 6],
    ['instance_id' => 'sec_testimonial_1', 'section_key' => 'testimonials', 'section_label' => '5. Testimonial', 'is_visible' => 1, 'sort_order' => 7],
    ['instance_id' => 'sec_usp_1', 'section_key' => 'usp_items', 'section_label' => '6. USP Section', 'is_visible' => 1, 'sort_order' => 8],
];

$defaultPageRules = [
    'collection' => [
        ['section_key' => 'search_and_sort', 'section_label' => 'Search & Sort Bar', 'is_enabled' => 1, 'sort_order' => 1],
        ['section_key' => 'price_filter', 'section_label' => 'Price Filter Chips', 'is_enabled' => 1, 'sort_order' => 2],
        ['section_key' => 'products_grid', 'section_label' => 'Products Grid', 'is_enabled' => 1, 'sort_order' => 3],
        ['section_key' => 'usp_strip', 'section_label' => 'Trust / USP Strip', 'is_enabled' => 1, 'sort_order' => 4],
    ],
    'product' => [
        ['section_key' => 'image_gallery', 'section_label' => 'Product Image Gallery & Thumbnails', 'is_enabled' => 1, 'sort_order' => 1],
        ['section_key' => 'title_price_stock', 'section_label' => 'Title, Rating, Stock & Price', 'is_enabled' => 1, 'sort_order' => 2],
        ['section_key' => 'variant_selector', 'section_label' => 'Variant Options & Quantity', 'is_enabled' => 1, 'sort_order' => 3],
        ['section_key' => 'description_box', 'section_label' => 'Product Description', 'is_enabled' => 1, 'sort_order' => 4],
        ['section_key' => 'usp_strip', 'section_label' => 'Trust / USP Strip', 'is_enabled' => 1, 'sort_order' => 5],
    ],
];

// AJAX: Reorder items inside a section
if (($_SERVER['REQUEST_METHOD'] === 'POST') && (($_POST['ajax_action'] ?? '') === 'reorder')) {
    header('Content-Type: application/json');
    $table = $_POST['table'] ?? '';
    $ids = json_decode($_POST['ids'] ?? '[]', true);
    if (!in_array($table, $allowedTables, true) || !is_array($ids)) {
        echo json_encode(['ok' => false]);
        exit;
    }
    $stmt = $pdo->prepare("UPDATE {$table} SET sort_order = :ord WHERE id = :id");
    foreach (array_values($ids) as $idx => $id) {
        $stmt->execute([':ord' => $idx + 1, ':id' => (int)$id]);
    }
    echo json_encode(['ok' => true]);
    exit;
}

// AJAX: Reorder page section instances
if (($_SERVER['REQUEST_METHOD'] === 'POST') && (($_POST['ajax_action'] ?? '') === 'reorder_sections')) {
    header('Content-Type: application/json');
    $instances = json_decode($_POST['instances'] ?? '[]', true);
    if (!is_array($instances)) {
        echo json_encode(['ok' => false]);
        exit;
    }
    try {
        $stmt = $pdo->prepare("UPDATE page_sections SET sort_order = :ord WHERE instance_id = :inst");
        foreach (array_values($instances) as $idx => $instId) {
            $stmt->execute([':ord' => $idx + 1, ':inst' => (string)$instId]);
        }
        echo json_encode(['ok' => true]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false]);
    }
    exit;
}

// AJAX: Toggle Eye (is_visible) on a section instance
if (($_SERVER['REQUEST_METHOD'] === 'POST') && (($_POST['ajax_action'] ?? '') === 'toggle_visibility')) {
    header('Content-Type: application/json');
    $instId = trim($_POST['instance_id'] ?? '');
    $vis = (int)($_POST['is_visible'] ?? 1) === 1 ? 1 : 0;
    if ($instId === '') {
        echo json_encode(['ok' => false]);
        exit;
    }
    try {
        $stmt = $pdo->prepare("UPDATE page_sections SET is_visible = :vis WHERE instance_id = :inst");
        $stmt->execute([':vis' => $vis, ':inst' => $instId]);
        echo json_encode(['ok' => true, 'is_visible' => $vis]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false]);
    }
    exit;
}

$toast = '';
$toastType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_section_block') {
        $chosenKey = trim($_POST['section_key'] ?? '');
        $customLabel = trim($_POST['section_label'] ?? '');
        if (array_key_exists($chosenKey, $sectionTemplates)) {
            $label = $customLabel !== '' ? $customLabel : $sectionTemplates[$chosenKey];
            $newInstanceId = 'sec_' . $chosenKey . '_' . substr(bin2hex(random_bytes(4)), 0, 8);
            try {
                $maxOrd = (int)$pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM page_sections")->fetchColumn();
                $ins = $pdo->prepare("INSERT INTO page_sections (instance_id, section_key, section_label, is_visible, sort_order) VALUES (?, ?, ?, 1, ?)");
                $ins->execute([$newInstanceId, $chosenKey, $label, $maxOrd + 1]);
                $toast = 'New "' . $label . '" section added to page!';
            } catch (Throwable $e) {
                $toast = 'Could not add section block: ' . $e->getMessage();
                $toastType = 'danger';
            }
        }
    }

    if ($action === 'delete_section_block') {
        $instId = trim($_POST['instance_id'] ?? '');
        if ($instId !== '') {
            try {
                $totalBlocks = (int)$pdo->query("SELECT COUNT(*) FROM page_sections")->fetchColumn();
                if ($totalBlocks > 1) {
                    $del = $pdo->prepare("DELETE FROM page_sections WHERE instance_id = ?");
                    $del->execute([$instId]);
                    $toast = 'Section block removed.';
                } else {
                    $toast = 'At least one section block must remain.';
                    $toastType = 'danger';
                }
            } catch (Throwable $e) {
                $toast = 'Could not remove section block.';
                $toastType = 'danger';
            }
        }
    }

    if ($action === 'save_config') {
        $stmt = $pdo->prepare("
            UPDATE app_config SET
                maintenance_mode = :maint,
                maintenance_message = :maint_msg,
                min_app_version = :ver,
                announcement_text = :ann,
                popup_enabled = :pop_en,
                popup_title = :pop_title,
                popup_image_url = :pop_img,
                popup_action_url = :pop_act
            WHERE id = 1
        ");
        $stmt->execute([
            ':maint' => isset($_POST['maintenance_mode']) ? 1 : 0,
            ':maint_msg' => trim($_POST['maintenance_message'] ?? ''),
            ':ver' => trim($_POST['min_app_version'] ?? '1.0.0'),
            ':ann' => trim($_POST['announcement_text'] ?? ''),
            ':pop_en' => isset($_POST['popup_enabled']) ? 1 : 0,
            ':pop_title' => trim($_POST['popup_title'] ?? ''),
            ':pop_img' => trim($_POST['popup_image_url'] ?? ''),
            ':pop_act' => trim($_POST['popup_action_url'] ?? ''),
        ]);
        $toast = 'App configuration saved!';
    }

    if ($action === 'save_page_rule') {
        $pageType = ($_POST['page_type'] ?? 'collection') === 'product' ? 'product' : 'collection';
        $customTarget = trim($_POST['custom_target_handle'] ?? '');
        $targetHandle = $customTarget !== '' ? $customTarget : trim($_POST['target_handle'] ?? 'default');
        if ($targetHandle === '') $targetHandle = 'default';

        $keys = $_POST['section_key'] ?? [];
        $labels = $_POST['section_label'] ?? [];
        $enabledList = $_POST['is_enabled'] ?? [];

        try {
            $pdo->beginTransaction();
            $del = $pdo->prepare('DELETE FROM page_section_rules WHERE page_type = ? AND target_handle = ?');
            $del->execute([$pageType, $targetHandle]);

            $ins = $pdo->prepare('INSERT INTO page_section_rules (page_type, target_handle, section_key, section_label, is_enabled, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
            $order = 1;
            foreach ($keys as $idx => $sKey) {
                $cleanKey = trim((string)$sKey);
                if ($cleanKey === '') continue;
                $cleanLabel = trim((string)($labels[$idx] ?? $cleanKey));
                $isEn = in_array($cleanKey, $enabledList, true) ? 1 : 0;
                $ins->execute([$pageType, $targetHandle, $cleanKey, $cleanLabel, $isEn, $order++]);
            }
            $pdo->commit();
            $toast = ucfirst($pageType) . ' page settings saved for "' . $targetHandle . '"!';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $toast = 'Could not save page rule: ' . $e->getMessage();
            $toastType = 'danger';
        }
    }

    if ($action === 'edit_item') {
        $table = $_POST['table'] ?? '';
        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0 && in_array($table, $allowedTables, true)) {
            if ($table === 'banners') {
                $pdo->prepare("UPDATE banners SET title = ?, image_url = ?, redirect_type = ?, redirect_value = ? WHERE id = ?")
                    ->execute([
                        trim($_POST['title'] ?? ''),
                        trim($_POST['image_url'] ?? ''),
                        $_POST['redirect_type'] ?? 'collection',
                        trim($_POST['redirect_value'] ?? ''),
                        $id,
                    ]);
            } elseif ($table === 'curated_sections') {
                $pdo->prepare("UPDATE curated_sections SET section_title = ?, shopify_collection_handle = ?, badge_text = ? WHERE id = ?")
                    ->execute([
                        trim($_POST['section_title'] ?? ''),
                        trim($_POST['shopify_collection_handle'] ?? ''),
                        trim($_POST['badge_text'] ?? 'Trending'),
                        $id,
                    ]);
            } elseif ($table === 'collection_list') {
                $pdo->prepare("UPDATE collection_list SET title = ?, collection_handle = ?, image_url = ? WHERE id = ?")
                    ->execute([
                        trim($_POST['title'] ?? ''),
                        trim($_POST['collection_handle'] ?? ''),
                        trim($_POST['image_url'] ?? ''),
                        $id,
                    ]);
            } elseif ($table === 'multicolumn_items') {
                $pdo->prepare("UPDATE multicolumn_items SET heading = ?, description = ?, image_url = ?, link_url = ? WHERE id = ?")
                    ->execute([
                        trim($_POST['heading'] ?? ''),
                        trim($_POST['description'] ?? ''),
                        trim($_POST['image_url'] ?? ''),
                        trim($_POST['link_url'] ?? ''),
                        $id,
                    ]);
            } elseif ($table === 'featured_products') {
                $pdo->prepare("UPDATE featured_products SET product_handle = ?, badge_text = ?, custom_note = ? WHERE id = ?")
                    ->execute([
                        trim($_POST['product_handle'] ?? ''),
                        trim($_POST['badge_text'] ?? 'Featured'),
                        trim($_POST['custom_note'] ?? ''),
                        $id,
                    ]);
            } elseif ($table === 'shop_by_brand') {
                $pdo->prepare("UPDATE shop_by_brand SET brand_name = ?, logo_url = ?, search_query = ? WHERE id = ?")
                    ->execute([
                        trim($_POST['brand_name'] ?? ''),
                        trim($_POST['logo_url'] ?? ''),
                        trim($_POST['search_query'] ?? ''),
                        $id,
                    ]);
            } elseif ($table === 'testimonials') {
                $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
                $pdo->prepare("UPDATE testimonials SET customer_name = ?, location = ?, rating = ?, review_text = ? WHERE id = ?")
                    ->execute([
                        trim($_POST['customer_name'] ?? ''),
                        trim($_POST['location'] ?? ''),
                        $rating,
                        trim($_POST['review_text'] ?? ''),
                        $id,
                    ]);
            } elseif ($table === 'usp_items') {
                $pdo->prepare("UPDATE usp_items SET title = ?, subtitle = ?, icon_name = ? WHERE id = ?")
                    ->execute([
                        trim($_POST['title'] ?? ''),
                        trim($_POST['subtitle'] ?? ''),
                        trim($_POST['icon_name'] ?? 'verified'),
                        $id,
                    ]);
            }
            $toast = 'Item updated successfully!';
        }
    }

    if ($action === 'delete_item') {
        $table = $_POST['table'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if (in_array($table, $allowedTables, true) && $id > 0) {
            $pdo->prepare("DELETE FROM {$table} WHERE id = :id")->execute([':id' => $id]);
            $toast = 'Item removed.';
        }
    }

    if ($action === 'add_banner') {
        $pdo->prepare("INSERT INTO banners (title, image_url, redirect_type, redirect_value, sort_order) VALUES (?, ?, ?, ?, ?)")
            ->execute([
                trim($_POST['title'] ?? ''),
                trim($_POST['image_url'] ?? ''),
                $_POST['redirect_type'] ?? 'collection',
                trim($_POST['redirect_value'] ?? ''),
                (int)($_POST['sort_order'] ?? 0),
            ]);
        $toast = 'Banner added!';
    }

    if ($action === 'add_curated') {
        $pdo->prepare("INSERT INTO curated_sections (section_title, shopify_collection_handle, badge_text, sort_order) VALUES (?, ?, ?, ?)")
            ->execute([
                trim($_POST['section_title'] ?? ''),
                trim($_POST['shopify_collection_handle'] ?? ''),
                trim($_POST['badge_text'] ?? 'Trending'),
                (int)($_POST['sort_order'] ?? 0),
            ]);
        $toast = 'Curated section added!';
    }

    if ($action === 'add_collection_item') {
        $pdo->prepare("INSERT INTO collection_list (title, collection_handle, image_url, sort_order) VALUES (?, ?, ?, ?)")
            ->execute([
                trim($_POST['title'] ?? ''),
                trim($_POST['collection_handle'] ?? ''),
                trim($_POST['image_url'] ?? ''),
                (int)($_POST['sort_order'] ?? 0),
            ]);
        $toast = 'Collection item added!';
    }

    if ($action === 'add_multicolumn') {
        $pdo->prepare("INSERT INTO multicolumn_items (heading, description, image_url, link_url, sort_order) VALUES (?, ?, ?, ?, ?)")
            ->execute([
                trim($_POST['heading'] ?? ''),
                trim($_POST['description'] ?? ''),
                trim($_POST['image_url'] ?? ''),
                trim($_POST['link_url'] ?? ''),
                (int)($_POST['sort_order'] ?? 0),
            ]);
        $toast = 'Multicolumn card added!';
    }

    if ($action === 'add_featured_product') {
        $pdo->prepare("INSERT INTO featured_products (badge_text, product_handle, custom_note, sort_order) VALUES (?, ?, ?, ?)")
            ->execute([
                trim($_POST['badge_text'] ?? 'Featured'),
                trim($_POST['product_handle'] ?? ''),
                trim($_POST['custom_note'] ?? ''),
                (int)($_POST['sort_order'] ?? 0),
            ]);
        $toast = 'Featured product added!';
    }

    if ($action === 'add_brand') {
        $pdo->prepare("INSERT INTO shop_by_brand (brand_name, logo_url, search_query, sort_order) VALUES (?, ?, ?, ?)")
            ->execute([
                trim($_POST['brand_name'] ?? ''),
                trim($_POST['logo_url'] ?? ''),
                trim($_POST['search_query'] ?? ''),
                (int)($_POST['sort_order'] ?? 0),
            ]);
        $toast = 'Brand added!';
    }

    if ($action === 'add_testimonial') {
        $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
        $pdo->prepare("INSERT INTO testimonials (customer_name, location, rating, review_text, sort_order) VALUES (?, ?, ?, ?, ?)")
            ->execute([
                trim($_POST['customer_name'] ?? ''),
                trim($_POST['location'] ?? ''),
                $rating,
                trim($_POST['review_text'] ?? ''),
                (int)($_POST['sort_order'] ?? 0),
            ]);
        $toast = 'Testimonial added!';
    }

    if ($action === 'add_usp') {
        $pdo->prepare("INSERT INTO usp_items (title, subtitle, icon_name, sort_order) VALUES (?, ?, ?, ?)")
            ->execute([
                trim($_POST['title'] ?? ''),
                trim($_POST['subtitle'] ?? ''),
                trim($_POST['icon_name'] ?? 'verified'),
                (int)($_POST['sort_order'] ?? 0),
            ]);
        $toast = 'USP highlight added!';
    }
}

$config = $pdo->query("SELECT * FROM app_config WHERE id = 1")->fetch() ?: [];

try {
    $orderedSections = $pdo->query("SELECT * FROM page_sections ORDER BY sort_order ASC, id ASC")->fetchAll();
    if (empty($orderedSections)) {
        $orderedSections = $defaultSections;
    } else {
        foreach ($orderedSections as $idx => &$secRow) {
            if (empty($secRow['instance_id'])) {
                $secRow['instance_id'] = ($secRow['section_key'] ?? 'sec') . '_' . ($secRow['id'] ?? $idx);
            }
            if (!isset($secRow['is_visible'])) {
                $secRow['is_visible'] = 1;
            }
        }
        unset($secRow);
    }
} catch (Throwable $e) {
    $orderedSections = $defaultSections;
}

$safeRows = function (string $table) use ($pdo): array {
    try {
        return $pdo->query("SELECT * FROM {$table} ORDER BY sort_order ASC, id ASC")->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
};

$banners = $safeRows('banners');
$curated = $safeRows('curated_sections');
$collectionList = $safeRows('collection_list');
$multicolumnItems = $safeRows('multicolumn_items');
$featuredProducts = $safeRows('featured_products');
$brands = $safeRows('shop_by_brand');
$testimonials = $safeRows('testimonials');
$uspItems = $safeRows('usp_items');

$selectedRulePageType = ($_GET['rule_page_type'] ?? $_POST['page_type'] ?? 'collection') === 'product' ? 'product' : 'collection';
$customTargetPosted = trim($_POST['custom_target_handle'] ?? '');
$selectedRuleTarget = $customTargetPosted !== ''
    ? $customTargetPosted
    : trim($_GET['rule_target'] ?? $_POST['target_handle'] ?? 'default');
if ($selectedRuleTarget === '') $selectedRuleTarget = 'default';

$collectionDropdownOptions = ['default'];
foreach ($collectionList as $row) {
    $h = trim($row['collection_handle'] ?? '');
    if ($h !== '' && !in_array($h, $collectionDropdownOptions, true)) {
        $collectionDropdownOptions[] = $h;
    }
}
foreach ($curated as $row) {
    $h = trim($row['shopify_collection_handle'] ?? '');
    if ($h !== '' && !in_array($h, $collectionDropdownOptions, true)) {
        $collectionDropdownOptions[] = $h;
    }
}

$productDropdownOptions = ['default', 'face-moisturizer'];
foreach ($featuredProducts as $row) {
    $h = trim($row['product_handle'] ?? '');
    if ($h !== '' && !in_array($h, $productDropdownOptions, true)) {
        $productDropdownOptions[] = $h;
    }
}

try {
    $savedTargetsStmt = $pdo->prepare("SELECT DISTINCT target_handle FROM page_section_rules WHERE page_type = ?");
    $savedTargetsStmt->execute([$selectedRulePageType]);
    foreach ($savedTargetsStmt->fetchAll() as $r) {
        $th = trim($r['target_handle'] ?? '');
        if ($th !== '') {
            if ($selectedRulePageType === 'product' && !in_array($th, $productDropdownOptions, true)) {
                $productDropdownOptions[] = $th;
            } elseif ($selectedRulePageType === 'collection' && !in_array($th, $collectionDropdownOptions, true)) {
                $collectionDropdownOptions[] = $th;
            }
        }
    }
} catch (Throwable $e) {}

$activeTargetDropdown = $selectedRulePageType === 'product' ? $productDropdownOptions : $collectionDropdownOptions;
if (!in_array($selectedRuleTarget, $activeTargetDropdown, true)) {
    $activeTargetDropdown[] = $selectedRuleTarget;
}

$currentPageRules = [];
try {
    $rStmt = $pdo->prepare("SELECT * FROM page_section_rules WHERE page_type = ? AND target_handle = ? ORDER BY sort_order ASC, id ASC");
    $rStmt->execute([$selectedRulePageType, $selectedRuleTarget]);
    $currentPageRules = $rStmt->fetchAll();

    if (empty($currentPageRules)) {
        $defStmt = $pdo->prepare("SELECT * FROM page_section_rules WHERE page_type = ? AND target_handle = 'default' ORDER BY sort_order ASC, id ASC");
        $defStmt->execute([$selectedRulePageType]);
        $currentPageRules = $defStmt->fetchAll();
    }
} catch (Throwable $e) {
    $currentPageRules = [];
}

if (empty($currentPageRules)) {
    $currentPageRules = $defaultPageRules[$selectedRulePageType];
}

$apiKeyPreview = urlencode(envVal('API_SECRET_KEY'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TECHMAC DIGITAL SOLUTIONS • Admin Studio</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<style>
  :root {
    --bg-app: #f8fafc;
    --bg-card: #ffffff;
    --bg-subtle: #f1f5f9;
    --text-main: #0f172a;
    --text-muted: #64748b;
    --accent: #246b53;
    --accent-hover: #1b523f;
    --accent-soft: rgba(36, 107, 83, 0.10);
    --border: #e2e8f0;
  }
  body {
    background: var(--bg-app);
    color: var(--text-main);
    font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    letter-spacing: -0.01em;
  }
  .sidebar {
    position: sticky;
    top: 0;
    height: 100vh;
    overflow-y: auto;
    background: var(--bg-card);
    border-right: 1px solid var(--border);
  }
  .sidebar .nav-link {
    color: #334155;
    border-radius: 10px;
    padding: 9px 12px;
    font-size: 0.88rem;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 3px;
    transition: all 0.14s ease;
  }
  .sidebar .nav-link i {
    color: #64748b;
    font-size: 1rem;
  }
  .sidebar .nav-link:hover {
    background: var(--accent-soft);
    color: var(--accent);
  }
  .sidebar .nav-link:hover i {
    color: var(--accent);
  }
  .brand-logo-wrap {
    padding: 10px 8px 16px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 16px;
  }
  .brand-logo-img {
    max-height: 44px;
    max-width: 100%;
    width: auto;
    object-fit: contain;
    display: block;
  }
  .topbar {
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(10px);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 16px 22px;
    margin-bottom: 22px;
  }
  .dash-card {
    background: var(--bg-card);
    border: 1px solid var(--border);
    border-radius: 16px;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    margin-bottom: 22px;
    overflow: hidden;
    transition: opacity 0.18s ease, border-color 0.18s ease;
  }
  .dash-card.section-hidden {
    opacity: 0.55;
    border-style: dashed;
  }
  .dash-card-header {
    padding: 16px 22px;
    background: #ffffff;
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
  }
  .section-title-badge {
    width: 32px;
    height: 32px;
    border-radius: 9px;
    background: var(--accent-soft);
    color: var(--accent);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.95rem;
  }
  .form-control, .form-select {
    border-color: #cbd5e1;
    border-radius: 10px;
    padding: 9px 12px;
    font-size: 0.9rem;
  }
  .form-control:focus, .form-select:focus {
    border-color: var(--accent);
    box-shadow: 0 0 0 3px rgba(36, 107, 83, 0.14);
  }
  .btn-shopify {
    background: var(--accent);
    color: #fff;
    border: none;
    border-radius: 10px;
    font-weight: 600;
    padding: 9px 16px;
    font-size: 0.88rem;
    transition: all 0.15s ease;
  }
  .btn-shopify:hover {
    background: var(--accent-hover);
    color: #fff;
    transform: translateY(-1px);
  }
  .btn-outline-accent {
    color: var(--accent);
    border-color: var(--accent);
    border-radius: 10px;
    font-weight: 600;
  }
  .btn-outline-accent:hover {
    background: var(--accent);
    border-color: var(--accent);
    color: #fff;
  }
  .btn-eye-toggle {
    background: #f8fafc;
    color: #334155;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    padding: 5px 10px;
    font-size: 0.85rem;
    transition: 0.14s ease;
  }
  .btn-eye-toggle:hover {
    background: var(--accent-soft);
    border-color: var(--accent);
    color: var(--accent);
  }
  .btn-eye-toggle.is-closed {
    background: #fef2f2;
    border-color: #fecaca;
    color: #dc2626;
  }
  .text-accent {
    color: var(--accent) !important;
  }
  .btn-edit-soft {
    background: #f8fafc;
    color: #0f172a;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    padding: 6px 12px;
    font-size: 0.8rem;
    font-weight: 600;
    transition: 0.14s ease;
  }
  .btn-edit-soft:hover {
    background: #0f172a;
    border-color: #0f172a;
    color: #fff;
  }
  .btn-delete-soft {
    background: #fff1f2;
    color: #be123c;
    border: 1px solid #fecdd3;
    border-radius: 8px;
    padding: 6px 12px;
    font-size: 0.8rem;
    font-weight: 600;
    transition: 0.14s ease;
  }
  .btn-delete-soft:hover {
    background: #be123c;
    border-color: #be123c;
    color: #fff;
  }
  .sortable-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
  }
  .sortable-row {
    background: var(--bg-app);
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 12px 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    transition: all 0.15s ease;
  }
  .sortable-row:hover {
    background: #ffffff;
    border-color: #cbd5e1;
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
  }
  .drag-handle {
    cursor: grab;
    color: #94a3b8;
    font-size: 1.1rem;
    padding: 4px;
    user-select: none;
  }
  .drag-handle:active {
    cursor: grabbing;
    color: var(--accent);
  }
  .section-drag-handle {
    background: var(--bg-subtle);
    border: 1px solid var(--border);
    border-radius: 9px;
    color: #475569;
    padding: 5px 9px;
  }
  .thumb-img {
    width: 48px;
    height: 48px;
    object-fit: cover;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: #fff;
  }
  .stat-pill {
    background: var(--bg-card);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 14px 18px;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
  }
  .meta-chip {
    font-size: 0.75rem;
    font-weight: 600;
    padding: 4px 10px;
    border-radius: 999px;
    background: var(--bg-subtle);
    color: #475569;
  }
</style>
</head>
<body>

<div class="container-fluid">
  <div class="row">
    <aside class="col-md-3 col-lg-2 sidebar p-3">
      <div class="brand-logo-wrap">
        <img
          src="Tecmac-Logo-png-black_1.png"
          alt="TECHMAC DIGITAL SOLUTIONS"
          class="brand-logo-img"
          onerror="this.style.display='none'; document.getElementById('brandFallbackText').style.display='block';"
        >
        <div id="brandFallbackText" style="display:none;">
          <div class="fw-bold lh-1 text-accent">TECHMAC</div>
          <small class="text-muted" style="font-size:10px;letter-spacing:.8px;">DIGITAL SOLUTIONS</small>
        </div>
      </div>

      <div class="text-uppercase text-muted fw-bold px-2 mb-2" style="font-size:11px;letter-spacing:.7px;">Storefront</div>
      <nav class="nav flex-column mb-3">
        <a class="nav-link" href="#sec-config"><i class="bi bi-sliders"></i> App Config & Popup</a>
        <a class="nav-link" href="#sec-page-dropdown"><i class="bi bi-ui-checks-grid"></i> Collection & Product</a>
        <a class="nav-link" href="#sec-banners"><i class="bi bi-images"></i> Hero Banners</a>
        <a class="nav-link" href="#sec-curated_sections"><i class="bi bi-stars"></i> Curated Collections</a>
      </nav>

      <div class="text-uppercase text-muted fw-bold px-2 mb-2" style="font-size:11px;letter-spacing:.7px;">Page Sections</div>
      <nav class="nav flex-column mb-4">
        <a class="nav-link" href="#sec-collection_list"><i class="bi bi-grid"></i> 1. Collection List</a>
        <a class="nav-link" href="#sec-multicolumn_items"><i class="bi bi-columns-gap"></i> 2. Multicolumn</a>
        <a class="nav-link" href="#sec-featured_products"><i class="bi bi-box-seam"></i> 3. Featured Product</a>
        <a class="nav-link" href="#sec-shop_by_brand"><i class="bi bi-award"></i> 4. Shop by Brand</a>
        <a class="nav-link" href="#sec-testimonials"><i class="bi bi-chat-quote"></i> 5. Testimonial</a>
        <a class="nav-link" href="#sec-usp_items"><i class="bi bi-shield-check"></i> 6. USP Section</a>
      </nav>

      <div class="border-top pt-3 px-2 d-grid gap-2">
        <button type="button" class="btn btn-sm btn-shopify" data-bs-toggle="modal" data-bs-target="#addSectionModal">
          <i class="bi bi-plus-circle"></i> Add Section
        </button>
        <a class="btn btn-sm btn-outline-accent" target="_blank" href="api.php?key=<?= $apiKeyPreview ?>">
          <i class="bi bi-braces"></i> Preview JSON API
        </a>
        <a class="btn btn-sm btn-light border" href="logout.php">
          <i class="bi bi-box-arrow-right"></i> Logout (<?= htmlspecialchars(envVal('ADMIN_USER', 'admin')) ?>)
        </a>
      </div>
    </aside>

    <main class="col-md-9 col-lg-10 p-4">
      <div class="topbar d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
          <h4 class="fw-bold mb-1">Storefront & Page Sections Studio</h4>
          <div class="text-muted small">Use <strong>+ Add Section</strong> for repeated blocks, eye icon to hide/show, and drag handles to reorder.</div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
          <button type="button" class="btn btn-sm btn-shopify" data-bs-toggle="modal" data-bs-target="#addSectionModal">
            <i class="bi bi-plus-lg"></i> Add Section
          </button>
          <input type="text" id="quickFilterInput" class="form-control form-control-sm" style="width:190px;" placeholder="Filter items...">
          <div id="orderSaveBadge" class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill">
            <i class="bi bi-check-circle"></i> Order Synced
          </div>
        </div>
      </div>

      <?php if ($toast): ?>
        <div class="alert alert-<?= $toastType ?> alert-dismissible fade show rounded-3 border-0 shadow-sm" role="alert">
          <i class="bi bi-check2-circle me-1"></i> <?= htmlspecialchars($toast) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>

      <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
          <div class="stat-pill">
            <div class="text-muted small fw-medium">Banners</div>
            <div class="fs-4 fw-bold mt-1"><?= count($banners) ?></div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="stat-pill">
            <div class="text-muted small fw-medium">Active Sections</div>
            <div class="fs-4 fw-bold mt-1"><?= count(array_filter($orderedSections, fn($s) => !empty($s['is_visible']))) ?> / <?= count($orderedSections) ?></div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="stat-pill">
            <div class="text-muted small fw-medium">Brands & Collections</div>
            <div class="fs-4 fw-bold mt-1"><?= count($brands) + count($collectionList) ?></div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="stat-pill">
            <div class="text-muted small fw-medium">Store Status</div>
            <div class="fs-4 fw-bold mt-1 <?= !empty($config['maintenance_mode']) ? 'text-danger' : 'text-accent' ?>">
              <?= !empty($config['maintenance_mode']) ? 'Maintenance' : 'Live' ?>
            </div>
          </div>
        </div>
      </div>

      <!-- APP CONFIG & POPUP -->
      <section id="sec-config" class="dash-card">
        <div class="dash-card-header">
          <div class="d-flex align-items-center gap-2">
            <span class="section-title-badge"><i class="bi bi-sliders"></i></span>
            <div class="fw-bold">App Config, Maintenance & Offer Popup</div>
          </div>
          <span class="meta-chip">Global Settings</span>
        </div>
        <div class="card-body p-4">
          <form method="POST">
            <input type="hidden" name="action" value="save_config">
            <div class="row g-3 mb-3">
              <div class="col-md-4">
                <label class="form-label small fw-semibold">Min App Version</label>
                <input type="text" name="min_app_version" class="form-control" value="<?= htmlspecialchars($config['min_app_version'] ?? '1.0.0') ?>">
              </div>
              <div class="col-md-8">
                <label class="form-label small fw-semibold">Announcement Bar Text</label>
                <input type="text" name="announcement_text" class="form-control" value="<?= htmlspecialchars($config['announcement_text'] ?? '') ?>">
              </div>
            </div>
            <div class="p-3 rounded-3 mb-3" style="background:var(--bg-app);border:1px solid var(--border);">
              <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" name="maintenance_mode" id="maintSwitch" <?= !empty($config['maintenance_mode']) ? 'checked' : '' ?>>
                <label class="form-check-label fw-semibold" for="maintSwitch">Maintenance Mode</label>
              </div>
              <input type="text" name="maintenance_message" class="form-control" placeholder="Maintenance message..." value="<?= htmlspecialchars($config['maintenance_message'] ?? '') ?>">
            </div>
            <div class="p-3 rounded-3 mb-4" style="background:var(--bg-app);border:1px solid var(--border);">
              <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" name="popup_enabled" id="popupSwitch" <?= !empty($config['popup_enabled']) ? 'checked' : '' ?>>
                <label class="form-check-label fw-semibold" for="popupSwitch">Show Offer Popup</label>
              </div>
              <div class="row g-3">
                <div class="col-md-4">
                  <input type="text" name="popup_title" class="form-control" placeholder="Popup Title" value="<?= htmlspecialchars($config['popup_title'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                  <input type="text" name="popup_image_url" class="form-control" placeholder="Popup Image URL" value="<?= htmlspecialchars($config['popup_image_url'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                  <input type="text" name="popup_action_url" class="form-control" placeholder="Collection Handle / URL" value="<?= htmlspecialchars($config['popup_action_url'] ?? '') ?>">
                </div>
              </div>
            </div>
            <button type="submit" class="btn-shopify"><i class="bi bi-check2 me-1"></i> Save App Settings</button>
          </form>
        </div>
      </section>

      <!-- COLLECTION & PRODUCT PAGE DROPDOWN BUILDER -->
      <section id="sec-page-dropdown" class="dash-card">
        <div class="dash-card-header">
          <div class="d-flex align-items-center gap-2">
            <span class="section-title-badge"><i class="bi bi-ui-checks-grid"></i></span>
            <div class="fw-bold">Collection Page & Product Page Layout Rules</div>
          </div>
          <span class="meta-chip">Dropdown Target Selector</span>
        </div>
        <div class="card-body p-4">
          <form method="GET" action="index.php#sec-page-dropdown" class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label small fw-semibold">Page Type</label>
              <select name="rule_page_type" class="form-select" onchange="this.form.submit()">
                <option value="collection" <?= $selectedRulePageType === 'collection' ? 'selected' : '' ?>>Collection Page</option>
                <option value="product" <?= $selectedRulePageType === 'product' ? 'selected' : '' ?>>Product Page</option>
              </select>
            </div>
            <div class="col-md-5">
              <label class="form-label small fw-semibold"><?= ucfirst($selectedRulePageType) ?> Handle</label>
              <select name="rule_target" class="form-select" onchange="this.form.submit()">
                <?php foreach ($activeTargetDropdown as $optHandle): ?>
                  <option value="<?= htmlspecialchars($optHandle) ?>" <?= $selectedRuleTarget === $optHandle ? 'selected' : '' ?>>
                    <?= $optHandle === 'default' ? 'Default (All ' . ucfirst($selectedRulePageType) . ' Pages)' : htmlspecialchars($optHandle) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
              <button type="submit" class="btn btn-outline-accent w-100"><i class="bi bi-arrow-clockwise me-1"></i> Load Rules</button>
            </div>
          </form>

          <form method="POST" action="index.php#sec-page-dropdown">
            <input type="hidden" name="action" value="save_page_rule">
            <input type="hidden" name="page_type" value="<?= htmlspecialchars($selectedRulePageType) ?>">
            <input type="hidden" name="target_handle" value="<?= htmlspecialchars($selectedRuleTarget) ?>">

            <div class="row g-2 align-items-center mb-3">
              <div class="col-md-6">
                <input type="text" name="custom_target_handle" class="form-control" placeholder="Or type a specific <?= $selectedRulePageType ?> handle...">
              </div>
              <div class="col-md-6">
                <span class="meta-chip">Active Target: <?= htmlspecialchars($selectedRulePageType) ?> / <?= htmlspecialchars($selectedRuleTarget) ?></span>
              </div>
            </div>

            <div id="pageRuleSortableList" class="sortable-list mb-4">
              <?php foreach ($currentPageRules as $rule): ?>
                <div class="sortable-row">
                  <div class="d-flex align-items-center gap-3">
                    <span class="drag-handle" title="Drag to reorder"><i class="bi bi-grip-vertical"></i></span>
                    <input type="hidden" name="section_key[]" value="<?= htmlspecialchars($rule['section_key']) ?>">
                    <input type="hidden" name="section_label[]" value="<?= htmlspecialchars($rule['section_label']) ?>">
                    <div class="form-check form-switch m-0">
                      <input class="form-check-input" type="checkbox" name="is_enabled[]" value="<?= htmlspecialchars($rule['section_key']) ?>" <?= !empty($rule['is_enabled']) ? 'checked' : '' ?>>
                    </div>
                    <div>
                      <div class="fw-semibold"><?= htmlspecialchars($rule['section_label']) ?></div>
                      <small class="text-muted">Key: <code><?= htmlspecialchars($rule['section_key']) ?></code></small>
                    </div>
                  </div>
                  <span class="meta-chip">Drag & Toggle</span>
                </div>
              <?php endforeach; ?>
            </div>

            <button type="submit" class="btn-shopify"><i class="bi bi-check2 me-1"></i> Save <?= ucfirst($selectedRulePageType) ?> Layout</button>
          </form>
        </div>
      </section>

      <!-- DRAGGABLE PAGE SECTIONS CONTAINER -->
      <div id="pageSectionsContainer">
        <?php foreach ($orderedSections as $secIdx => $secMeta): ?>
          <?php
            $secKey = $secMeta['section_key'];
            $instId = $secMeta['instance_id'];
            $secLabel = $secMeta['section_label'] ?: ($sectionTemplates[$secKey] ?? $secKey);
            $isVis = !empty($secMeta['is_visible']);
            $domId = ($secIdx === 0 || !str_contains($instId, '_')) ? ('sec-' . $secKey) : ('sec-' . $instId);
          ?>

          <?php if ($secKey === 'banners'): ?>
            <section id="<?= htmlspecialchars($domId) ?>" data-instance-id="<?= htmlspecialchars($instId) ?>" data-section-key="banners" class="dash-card <?= $isVis ? '' : 'section-hidden' ?>">
              <div class="dash-card-header">
                <div class="d-flex align-items-center gap-2">
                  <span class="drag-handle section-drag-handle" title="Drag section up/down"><i class="bi bi-arrows-move"></i></span>
                  <span class="section-title-badge"><i class="bi bi-images"></i></span>
                  <div class="fw-bold"><?= htmlspecialchars($secLabel) ?></div>
                </div>
                <div class="d-flex align-items-center gap-2">
                  <span class="meta-chip vis-status-label"><?= $isVis ? 'Visible in App' : 'Hidden in App' ?></span>
                  <button type="button" class="btn-eye-toggle <?= $isVis ? '' : 'is-closed' ?>" title="Toggle visibility in app" onclick="toggleSectionVisibility(this, '<?= htmlspecialchars($instId) ?>')">
                    <i class="bi <?= $isVis ? 'bi-eye' : 'bi-eye-slash' ?>"></i>
                  </button>
                  <?php if (count($orderedSections) > 1): ?>
                    <form method="POST" class="m-0" onsubmit="return confirm('Remove this section block?');">
                      <input type="hidden" name="action" value="delete_section_block">
                      <input type="hidden" name="instance_id" value="<?= htmlspecialchars($instId) ?>">
                      <button type="submit" class="btn-delete-soft" title="Remove section block"><i class="bi bi-x-lg"></i></button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
              <div class="card-body p-4">
                <form method="POST" class="row g-2 mb-4">
                  <input type="hidden" name="action" value="add_banner">
                  <div class="col-md-3"><input type="text" name="title" class="form-control" placeholder="Banner Title" required></div>
                  <div class="col-md-4"><input type="text" name="image_url" class="form-control" placeholder="Image URL" required></div>
                  <div class="col-md-2">
                    <select name="redirect_type" class="form-select">
                      <option value="collection">Collection</option>
                      <option value="product">Product</option>
                      <option value="url">URL</option>
                    </select>
                  </div>
                  <div class="col-md-2"><input type="text" name="redirect_value" class="form-control" placeholder="Handle / URL"></div>
                  <div class="col-md-1 d-grid"><button type="submit" class="btn-shopify"><i class="bi bi-plus-lg"></i></button></div>
                </form>

                <div class="sortable-list" data-table="banners">
                  <?php foreach ($banners as $b): ?>
                    <div class="sortable-row filterable-item" data-id="<?= (int)$b['id'] ?>">
                      <div class="d-flex align-items-center gap-3">
                        <span class="drag-handle" title="Drag row"><i class="bi bi-grip-vertical"></i></span>
                        <img class="thumb-img" src="<?= htmlspecialchars($b['image_url']) ?>" alt="" onerror="this.style.display='none'">
                        <div>
                          <div class="fw-semibold"><?= htmlspecialchars($b['title']) ?></div>
                          <small class="text-muted"><?= htmlspecialchars($b['redirect_type']) ?>: <?= htmlspecialchars($b['redirect_value']) ?></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="banners" data-row='<?= htmlspecialchars(json_encode($b), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <form method="POST" class="m-0">
                          <input type="hidden" name="action" value="delete_item">
                          <input type="hidden" name="table" value="banners">
                          <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                          <button type="submit" class="btn-delete-soft"><i class="bi bi-trash3"></i> Delete</button>
                        </form>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </section>
          <?php endif; ?>

          <?php if ($secKey === 'curated_sections'): ?>
            <section id="<?= htmlspecialchars($domId) ?>" data-instance-id="<?= htmlspecialchars($instId) ?>" data-section-key="curated_sections" class="dash-card <?= $isVis ? '' : 'section-hidden' ?>">
              <div class="dash-card-header">
                <div class="d-flex align-items-center gap-2">
                  <span class="drag-handle section-drag-handle" title="Drag section up/down"><i class="bi bi-arrows-move"></i></span>
                  <span class="section-title-badge"><i class="bi bi-stars"></i></span>
                  <div class="fw-bold"><?= htmlspecialchars($secLabel) ?></div>
                </div>
                <div class="d-flex align-items-center gap-2">
                  <span class="meta-chip vis-status-label"><?= $isVis ? 'Visible in App' : 'Hidden in App' ?></span>
                  <button type="button" class="btn-eye-toggle <?= $isVis ? '' : 'is-closed' ?>" title="Toggle visibility in app" onclick="toggleSectionVisibility(this, '<?= htmlspecialchars($instId) ?>')">
                    <i class="bi <?= $isVis ? 'bi-eye' : 'bi-eye-slash' ?>"></i>
                  </button>
                  <?php if (count($orderedSections) > 1): ?>
                    <form method="POST" class="m-0" onsubmit="return confirm('Remove this section block?');">
                      <input type="hidden" name="action" value="delete_section_block">
                      <input type="hidden" name="instance_id" value="<?= htmlspecialchars($instId) ?>">
                      <button type="submit" class="btn-delete-soft" title="Remove section block"><i class="bi bi-x-lg"></i></button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
              <div class="card-body p-4">
                <form method="POST" class="row g-2 mb-4">
                  <input type="hidden" name="action" value="add_curated">
                  <div class="col-md-4"><input type="text" name="section_title" class="form-control" placeholder="Section Title (e.g. Summer Deals)" required></div>
                  <div class="col-md-4"><input type="text" name="shopify_collection_handle" class="form-control" placeholder="Shopify Collection Handle" required></div>
                  <div class="col-md-2"><input type="text" name="badge_text" class="form-control" placeholder="Badge (e.g. HOT)"></div>
                  <div class="col-md-2 d-grid"><button type="submit" class="btn-shopify"><i class="bi bi-plus-lg"></i> Add</button></div>
                </form>

                <div class="sortable-list" data-table="curated_sections">
                  <?php foreach ($curated as $c): ?>
                    <div class="sortable-row filterable-item" data-id="<?= (int)$c['id'] ?>">
                      <div class="d-flex align-items-center gap-3">
                        <span class="drag-handle"><i class="bi bi-grip-vertical"></i></span>
                        <div>
                          <div class="fw-semibold"><?= htmlspecialchars($c['section_title']) ?> <span class="badge bg-success-subtle text-success ms-1"><?= htmlspecialchars($c['badge_text']) ?></span></div>
                          <small class="text-muted">Handle: <code><?= htmlspecialchars($c['shopify_collection_handle']) ?></code></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="curated_sections" data-row='<?= htmlspecialchars(json_encode($c), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <form method="POST" class="m-0">
                          <input type="hidden" name="action" value="delete_item">
                          <input type="hidden" name="table" value="curated_sections">
                          <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                          <button type="submit" class="btn-delete-soft"><i class="bi bi-trash3"></i> Delete</button>
                        </form>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </section>
          <?php endif; ?>

          <?php if ($secKey === 'collection_list'): ?>
            <section id="<?= htmlspecialchars($domId) ?>" data-instance-id="<?= htmlspecialchars($instId) ?>" data-section-key="collection_list" class="dash-card <?= $isVis ? '' : 'section-hidden' ?>">
              <div class="dash-card-header">
                <div class="d-flex align-items-center gap-2">
                  <span class="drag-handle section-drag-handle" title="Drag section up/down"><i class="bi bi-arrows-move"></i></span>
                  <span class="section-title-badge"><i class="bi bi-grid"></i></span>
                  <div class="fw-bold"><?= htmlspecialchars($secLabel) ?></div>
                </div>
                <div class="d-flex align-items-center gap-2">
                  <span class="meta-chip vis-status-label"><?= $isVis ? 'Visible in App' : 'Hidden in App' ?></span>
                  <button type="button" class="btn-eye-toggle <?= $isVis ? '' : 'is-closed' ?>" title="Toggle visibility in app" onclick="toggleSectionVisibility(this, '<?= htmlspecialchars($instId) ?>')">
                    <i class="bi <?= $isVis ? 'bi-eye' : 'bi-eye-slash' ?>"></i>
                  </button>
                  <?php if (count($orderedSections) > 1): ?>
                    <form method="POST" class="m-0" onsubmit="return confirm('Remove this section block?');">
                      <input type="hidden" name="action" value="delete_section_block">
                      <input type="hidden" name="instance_id" value="<?= htmlspecialchars($instId) ?>">
                      <button type="submit" class="btn-delete-soft" title="Remove section block"><i class="bi bi-x-lg"></i></button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
              <div class="card-body p-4">
                <form method="POST" class="row g-2 mb-4">
                  <input type="hidden" name="action" value="add_collection_item">
                  <div class="col-md-3"><input type="text" name="title" class="form-control" placeholder="Collection Title" required></div>
                  <div class="col-md-3"><input type="text" name="collection_handle" class="form-control" placeholder="Collection Handle" required></div>
                  <div class="col-md-4"><input type="text" name="image_url" class="form-control" placeholder="Image URL" required></div>
                  <div class="col-md-2 d-grid"><button type="submit" class="btn-shopify"><i class="bi bi-plus-lg"></i> Add</button></div>
                </form>

                <div class="sortable-list" data-table="collection_list">
                  <?php foreach ($collectionList as $item): ?>
                    <div class="sortable-row filterable-item" data-id="<?= (int)$item['id'] ?>">
                      <div class="d-flex align-items-center gap-3">
                        <span class="drag-handle"><i class="bi bi-grip-vertical"></i></span>
                        <img class="thumb-img" src="<?= htmlspecialchars($item['image_url']) ?>" alt="" onerror="this.style.display='none'">
                        <div>
                          <div class="fw-semibold"><?= htmlspecialchars($item['title']) ?></div>
                          <small class="text-muted">Handle: <?= htmlspecialchars($item['collection_handle']) ?></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="collection_list" data-row='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <form method="POST" class="m-0">
                          <input type="hidden" name="action" value="delete_item">
                          <input type="hidden" name="table" value="collection_list">
                          <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                          <button type="submit" class="btn-delete-soft"><i class="bi bi-trash3"></i> Delete</button>
                        </form>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </section>
          <?php endif; ?>

          <?php if ($secKey === 'multicolumn_items'): ?>
            <section id="<?= htmlspecialchars($domId) ?>" data-instance-id="<?= htmlspecialchars($instId) ?>" data-section-key="multicolumn_items" class="dash-card <?= $isVis ? '' : 'section-hidden' ?>">
              <div class="dash-card-header">
                <div class="d-flex align-items-center gap-2">
                  <span class="drag-handle section-drag-handle" title="Drag section up/down"><i class="bi bi-arrows-move"></i></span>
                  <span class="section-title-badge"><i class="bi bi-columns-gap"></i></span>
                  <div class="fw-bold"><?= htmlspecialchars($secLabel) ?></div>
                </div>
                <div class="d-flex align-items-center gap-2">
                  <span class="meta-chip vis-status-label"><?= $isVis ? 'Visible in App' : 'Hidden in App' ?></span>
                  <button type="button" class="btn-eye-toggle <?= $isVis ? '' : 'is-closed' ?>" title="Toggle visibility in app" onclick="toggleSectionVisibility(this, '<?= htmlspecialchars($instId) ?>')">
                    <i class="bi <?= $isVis ? 'bi-eye' : 'bi-eye-slash' ?>"></i>
                  </button>
                  <?php if (count($orderedSections) > 1): ?>
                    <form method="POST" class="m-0" onsubmit="return confirm('Remove this section block?');">
                      <input type="hidden" name="action" value="delete_section_block">
                      <input type="hidden" name="instance_id" value="<?= htmlspecialchars($instId) ?>">
                      <button type="submit" class="btn-delete-soft" title="Remove section block"><i class="bi bi-x-lg"></i></button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
              <div class="card-body p-4">
                <form method="POST" class="row g-2 mb-4">
                  <input type="hidden" name="action" value="add_multicolumn">
                  <div class="col-md-3"><input type="text" name="heading" class="form-control" placeholder="Column Heading" required></div>
                  <div class="col-md-3"><input type="text" name="description" class="form-control" placeholder="Short Description" required></div>
                  <div class="col-md-2"><input type="text" name="image_url" class="form-control" placeholder="Image URL" required></div>
                  <div class="col-md-2"><input type="text" name="link_url" class="form-control" placeholder="Link / Handle"></div>
                  <div class="col-md-2 d-grid"><button type="submit" class="btn-shopify"><i class="bi bi-plus-lg"></i> Add</button></div>
                </form>

                <div class="sortable-list" data-table="multicolumn_items">
                  <?php foreach ($multicolumnItems as $item): ?>
                    <div class="sortable-row filterable-item" data-id="<?= (int)$item['id'] ?>">
                      <div class="d-flex align-items-center gap-3">
                        <span class="drag-handle"><i class="bi bi-grip-vertical"></i></span>
                        <img class="thumb-img" src="<?= htmlspecialchars($item['image_url']) ?>" alt="" onerror="this.style.display='none'">
                        <div>
                          <div class="fw-semibold"><?= htmlspecialchars($item['heading']) ?></div>
                          <small class="text-muted"><?= htmlspecialchars($item['description']) ?></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="multicolumn_items" data-row='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <form method="POST" class="m-0">
                          <input type="hidden" name="action" value="delete_item">
                          <input type="hidden" name="table" value="multicolumn_items">
                          <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                          <button type="submit" class="btn-delete-soft"><i class="bi bi-trash3"></i> Delete</button>
                        </form>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </section>
          <?php endif; ?>

          <?php if ($secKey === 'featured_products'): ?>
            <section id="<?= htmlspecialchars($domId) ?>" data-instance-id="<?= htmlspecialchars($instId) ?>" data-section-key="featured_products" class="dash-card <?= $isVis ? '' : 'section-hidden' ?>">
              <div class="dash-card-header">
                <div class="d-flex align-items-center gap-2">
                  <span class="drag-handle section-drag-handle" title="Drag section up/down"><i class="bi bi-arrows-move"></i></span>
                  <span class="section-title-badge"><i class="bi bi-box-seam"></i></span>
                  <div class="fw-bold"><?= htmlspecialchars($secLabel) ?></div>
                </div>
                <div class="d-flex align-items-center gap-2">
                  <span class="meta-chip vis-status-label"><?= $isVis ? 'Visible in App' : 'Hidden in App' ?></span>
                  <button type="button" class="btn-eye-toggle <?= $isVis ? '' : 'is-closed' ?>" title="Toggle visibility in app" onclick="toggleSectionVisibility(this, '<?= htmlspecialchars($instId) ?>')">
                    <i class="bi <?= $isVis ? 'bi-eye' : 'bi-eye-slash' ?>"></i>
                  </button>
                  <?php if (count($orderedSections) > 1): ?>
                    <form method="POST" class="m-0" onsubmit="return confirm('Remove this section block?');">
                      <input type="hidden" name="action" value="delete_section_block">
                      <input type="hidden" name="instance_id" value="<?= htmlspecialchars($instId) ?>">
                      <button type="submit" class="btn-delete-soft" title="Remove section block"><i class="bi bi-x-lg"></i></button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
              <div class="card-body p-4">
                <form method="POST" class="row g-2 mb-4">
                  <input type="hidden" name="action" value="add_featured_product">
                  <div class="col-md-4"><input type="text" name="product_handle" class="form-control" placeholder="Shopify Product Handle" required></div>
                  <div class="col-md-3"><input type="text" name="badge_text" class="form-control" placeholder="Badge (e.g. Best Seller)"></div>
                  <div class="col-md-3"><input type="text" name="custom_note" class="form-control" placeholder="Highlight Note"></div>
                  <div class="col-md-2 d-grid"><button type="submit" class="btn-shopify"><i class="bi bi-plus-lg"></i> Add</button></div>
                </form>

                <div class="sortable-list" data-table="featured_products">
                  <?php foreach ($featuredProducts as $item): ?>
                    <div class="sortable-row filterable-item" data-id="<?= (int)$item['id'] ?>">
                      <div class="d-flex align-items-center gap-3">
                        <span class="drag-handle"><i class="bi bi-grip-vertical"></i></span>
                        <div>
                          <div class="fw-semibold"><code><?= htmlspecialchars($item['product_handle']) ?></code> <span class="badge bg-primary-subtle text-primary ms-1"><?= htmlspecialchars($item['badge_text']) ?></span></div>
                          <small class="text-muted"><?= htmlspecialchars($item['custom_note']) ?></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="featured_products" data-row='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <form method="POST" class="m-0">
                          <input type="hidden" name="action" value="delete_item">
                          <input type="hidden" name="table" value="featured_products">
                          <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                          <button type="submit" class="btn-delete-soft"><i class="bi bi-trash3"></i> Delete</button>
                        </form>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </section>
          <?php endif; ?>

          <?php if ($secKey === 'shop_by_brand'): ?>
            <section id="<?= htmlspecialchars($domId) ?>" data-instance-id="<?= htmlspecialchars($instId) ?>" data-section-key="shop_by_brand" class="dash-card <?= $isVis ? '' : 'section-hidden' ?>">
              <div class="dash-card-header">
                <div class="d-flex align-items-center gap-2">
                  <span class="drag-handle section-drag-handle" title="Drag section up/down"><i class="bi bi-arrows-move"></i></span>
                  <span class="section-title-badge"><i class="bi bi-award"></i></span>
                  <div class="fw-bold"><?= htmlspecialchars($secLabel) ?></div>
                </div>
                <div class="d-flex align-items-center gap-2">
                  <span class="meta-chip vis-status-label"><?= $isVis ? 'Visible in App' : 'Hidden in App' ?></span>
                  <button type="button" class="btn-eye-toggle <?= $isVis ? '' : 'is-closed' ?>" title="Toggle visibility in app" onclick="toggleSectionVisibility(this, '<?= htmlspecialchars($instId) ?>')">
                    <i class="bi <?= $isVis ? 'bi-eye' : 'bi-eye-slash' ?>"></i>
                  </button>
                  <?php if (count($orderedSections) > 1): ?>
                    <form method="POST" class="m-0" onsubmit="return confirm('Remove this section block?');">
                      <input type="hidden" name="action" value="delete_section_block">
                      <input type="hidden" name="instance_id" value="<?= htmlspecialchars($instId) ?>">
                      <button type="submit" class="btn-delete-soft" title="Remove section block"><i class="bi bi-x-lg"></i></button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
              <div class="card-body p-4">
                <form method="POST" class="row g-2 mb-4">
                  <input type="hidden" name="action" value="add_brand">
                  <div class="col-md-3"><input type="text" name="brand_name" class="form-control" placeholder="Brand Name (e.g. BOSCH)" required></div>
                  <div class="col-md-4"><input type="text" name="logo_url" class="form-control" placeholder="Brand Logo URL" required></div>
                  <div class="col-md-3"><input type="text" name="search_query" class="form-control" placeholder="Filter / Search Query" required></div>
                  <div class="col-md-2 d-grid"><button type="submit" class="btn-shopify"><i class="bi bi-plus-lg"></i> Add</button></div>
                </form>

                <div class="sortable-list" data-table="shop_by_brand">
                  <?php foreach ($brands as $item): ?>
                    <div class="sortable-row filterable-item" data-id="<?= (int)$item['id'] ?>">
                      <div class="d-flex align-items-center gap-3">
                        <span class="drag-handle"><i class="bi bi-grip-vertical"></i></span>
                        <img class="thumb-img" src="<?= htmlspecialchars($item['logo_url']) ?>" alt="" onerror="this.style.display='none'">
                        <div>
                          <div class="fw-semibold"><?= htmlspecialchars($item['brand_name']) ?></div>
                          <small class="text-muted">Query: <?= htmlspecialchars($item['search_query']) ?></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="shop_by_brand" data-row='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <form method="POST" class="m-0">
                          <input type="hidden" name="action" value="delete_item">
                          <input type="hidden" name="table" value="shop_by_brand">
                          <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                          <button type="submit" class="btn-delete-soft"><i class="bi bi-trash3"></i> Delete</button>
                        </form>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </section>
          <?php endif; ?>

          <?php if ($secKey === 'testimonials'): ?>
            <section id="<?= htmlspecialchars($domId) ?>" data-instance-id="<?= htmlspecialchars($instId) ?>" data-section-key="testimonials" class="dash-card <?= $isVis ? '' : 'section-hidden' ?>">
              <div class="dash-card-header">
                <div class="d-flex align-items-center gap-2">
                  <span class="drag-handle section-drag-handle" title="Drag section up/down"><i class="bi bi-arrows-move"></i></span>
                  <span class="section-title-badge"><i class="bi bi-chat-quote"></i></span>
                  <div class="fw-bold"><?= htmlspecialchars($secLabel) ?></div>
                </div>
                <div class="d-flex align-items-center gap-2">
                  <span class="meta-chip vis-status-label"><?= $isVis ? 'Visible in App' : 'Hidden in App' ?></span>
                  <button type="button" class="btn-eye-toggle <?= $isVis ? '' : 'is-closed' ?>" title="Toggle visibility in app" onclick="toggleSectionVisibility(this, '<?= htmlspecialchars($instId) ?>')">
                    <i class="bi <?= $isVis ? 'bi-eye' : 'bi-eye-slash' ?>"></i>
                  </button>
                  <?php if (count($orderedSections) > 1): ?>
                    <form method="POST" class="m-0" onsubmit="return confirm('Remove this section block?');">
                      <input type="hidden" name="action" value="delete_section_block">
                      <input type="hidden" name="instance_id" value="<?= htmlspecialchars($instId) ?>">
                      <button type="submit" class="btn-delete-soft" title="Remove section block"><i class="bi bi-x-lg"></i></button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
              <div class="card-body p-4">
                <form method="POST" class="row g-2 mb-4">
                  <input type="hidden" name="action" value="add_testimonial">
                  <div class="col-md-2"><input type="text" name="customer_name" class="form-control" placeholder="Customer Name" required></div>
                  <div class="col-md-2"><input type="text" name="location" class="form-control" placeholder="City / State"></div>
                  <div class="col-md-1"><input type="number" name="rating" class="form-control" min="1" max="5" value="5"></div>
                  <div class="col-md-5"><input type="text" name="review_text" class="form-control" placeholder="Customer review..." required></div>
                  <div class="col-md-2 d-grid"><button type="submit" class="btn-shopify"><i class="bi bi-plus-lg"></i> Add</button></div>
                </form>

                <div class="sortable-list" data-table="testimonials">
                  <?php foreach ($testimonials as $item): ?>
                    <div class="sortable-row filterable-item" data-id="<?= (int)$item['id'] ?>">
                      <div class="d-flex align-items-center gap-3">
                        <span class="drag-handle"><i class="bi bi-grip-vertical"></i></span>
                        <div>
                          <div class="fw-semibold"><?= htmlspecialchars($item['customer_name']) ?> <small class="text-muted">• <?= htmlspecialchars($item['location']) ?></small> <span class="text-warning ms-1">★ <?= (int)$item['rating'] ?>/5</span></div>
                          <small class="text-muted">"<?= htmlspecialchars($item['review_text']) ?>"</small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="testimonials" data-row='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <form method="POST" class="m-0">
                          <input type="hidden" name="action" value="delete_item">
                          <input type="hidden" name="table" value="testimonials">
                          <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                          <button type="submit" class="btn-delete-soft"><i class="bi bi-trash3"></i> Delete</button>
                        </form>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </section>
          <?php endif; ?>

          <?php if ($secKey === 'usp_items'): ?>
            <section id="<?= htmlspecialchars($domId) ?>" data-instance-id="<?= htmlspecialchars($instId) ?>" data-section-key="usp_items" class="dash-card <?= $isVis ? '' : 'section-hidden' ?>">
              <div class="dash-card-header">
                <div class="d-flex align-items-center gap-2">
                  <span class="drag-handle section-drag-handle" title="Drag section up/down"><i class="bi bi-arrows-move"></i></span>
                  <span class="section-title-badge"><i class="bi bi-shield-check"></i></span>
                  <div class="fw-bold"><?= htmlspecialchars($secLabel) ?></div>
                </div>
                <div class="d-flex align-items-center gap-2">
                  <span class="meta-chip vis-status-label"><?= $isVis ? 'Visible in App' : 'Hidden in App' ?></span>
                  <button type="button" class="btn-eye-toggle <?= $isVis ? '' : 'is-closed' ?>" title="Toggle visibility in app" onclick="toggleSectionVisibility(this, '<?= htmlspecialchars($instId) ?>')">
                    <i class="bi <?= $isVis ? 'bi-eye' : 'bi-eye-slash' ?>"></i>
                  </button>
                  <?php if (count($orderedSections) > 1): ?>
                    <form method="POST" class="m-0" onsubmit="return confirm('Remove this section block?');">
                      <input type="hidden" name="action" value="delete_section_block">
                      <input type="hidden" name="instance_id" value="<?= htmlspecialchars($instId) ?>">
                      <button type="submit" class="btn-delete-soft" title="Remove section block"><i class="bi bi-x-lg"></i></button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
              <div class="card-body p-4">
                <form method="POST" class="row g-2 mb-4">
                  <input type="hidden" name="action" value="add_usp">
                  <div class="col-md-3"><input type="text" name="title" class="form-control" placeholder="USP Title (e.g. 100% Genuine)" required></div>
                  <div class="col-md-4"><input type="text" name="subtitle" class="form-control" placeholder="Subtitle (e.g. OEM Verified Parts)" required></div>
                  <div class="col-md-3"><input type="text" name="icon_name" class="form-control" placeholder="Icon key (e.g. verified, bolt)" value="verified"></div>
                  <div class="col-md-2 d-grid"><button type="submit" class="btn-shopify"><i class="bi bi-plus-lg"></i> Add</button></div>
                </form>

                <div class="sortable-list" data-table="usp_items">
                  <?php foreach ($uspItems as $item): ?>
                    <div class="sortable-row filterable-item" data-id="<?= (int)$item['id'] ?>">
                      <div class="d-flex align-items-center gap-3">
                        <span class="drag-handle"><i class="bi bi-grip-vertical"></i></span>
                        <div>
                          <div class="fw-semibold"><?= htmlspecialchars($item['title']) ?> <span class="meta-chip ms-1"><?= htmlspecialchars($item['icon_name']) ?></span></div>
                          <small class="text-muted"><?= htmlspecialchars($item['subtitle']) ?></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="usp_items" data-row='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <form method="POST" class="m-0">
                          <input type="hidden" name="action" value="delete_item">
                          <input type="hidden" name="table" value="usp_items">
                          <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                          <button type="submit" class="btn-delete-soft"><i class="bi bi-trash3"></i> Delete</button>
                        </form>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </section>
          <?php endif; ?>

        <?php endforeach; ?>
      </div>
    </main>
  </div>
</div>

<!-- ADD SECTION MODAL (+ Add Section like Shopify Theme Editor) -->
<div class="modal fade" id="addSectionModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <form method="POST">
        <input type="hidden" name="action" value="add_section_block">
        <div class="modal-header">
          <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle text-accent me-1"></i> Add Section Block</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label small fw-semibold">Choose Section Type</label>
            <select name="section_key" class="form-select" required>
              <?php foreach ($sectionTemplates as $tKey => $tLabel): ?>
                <option value="<?= htmlspecialchars($tKey) ?>"><?= htmlspecialchars($tLabel) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Custom Section Title (Optional)</label>
            <input type="text" name="section_label" class="form-control" placeholder="e.g. Second Banner Block or Promo Row">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-shopify"><i class="bi bi-plus-lg me-1"></i> Add to Page</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- UNIVERSAL EDIT MODAL -->
<div class="modal fade" id="editItemModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <form method="POST">
        <input type="hidden" name="action" value="edit_item">
        <input type="hidden" name="table" id="editTableInput">
        <input type="hidden" name="id" id="editIdInput">
        <div class="modal-header">
          <h5 class="modal-title fw-bold" id="editModalTitle">Edit Item</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" id="editModalFields"></div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-shopify"><i class="bi bi-check2 me-1"></i> Save Changes</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const statusBadge = document.getElementById('orderSaveBadge');

function setBadge(cls, html) {
  statusBadge.className = `badge ${cls} px-3 py-2 rounded-pill`;
  statusBadge.innerHTML = html;
}

function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/"/g, '&quot;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
}

async function toggleSectionVisibility(btn, instanceId) {
  const card = btn.closest('section[data-instance-id]');
  const currentlyHidden = card.classList.contains('section-hidden');
  const nextVisible = currentlyHidden ? 1 : 0;

  setBadge('bg-warning-subtle text-warning border border-warning-subtle', '<i class="bi bi-arrow-repeat"></i> Updating Visibility...');

  const formData = new URLSearchParams();
  formData.append('ajax_action', 'toggle_visibility');
  formData.append('instance_id', instanceId);
  formData.append('is_visible', String(nextVisible));

  try {
    const res = await fetch('index.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: formData.toString()
    });
    const data = await res.json();
    if (data.ok) {
      const icon = btn.querySelector('i');
      const label = card.querySelector('.vis-status-label');
      if (nextVisible === 1) {
        card.classList.remove('section-hidden');
        btn.classList.remove('is-closed');
        if (icon) icon.className = 'bi bi-eye';
        if (label) label.textContent = 'Visible in App';
      } else {
        card.classList.add('section-hidden');
        btn.classList.add('is-closed');
        if (icon) icon.className = 'bi bi-eye-slash';
        if (label) label.textContent = 'Hidden in App';
      }
      setBadge('bg-success-subtle text-success border border-success-subtle', '<i class="bi bi-check-circle"></i> Visibility Updated');
    }
  } catch (err) {
    setBadge('bg-danger-subtle text-danger border border-danger-subtle', '<i class="bi bi-exclamation-triangle"></i> Visibility Failed');
  }
}

function openEditModal(btn) {
  const table = btn.dataset.table;
  const row = JSON.parse(btn.dataset.row || '{}');

  document.getElementById('editTableInput').value = table;
  document.getElementById('editIdInput').value = row.id || '';

  const fieldsEl = document.getElementById('editModalFields');
  const titleEl = document.getElementById('editModalTitle');
  let html = '';

  if (table === 'banners') {
    titleEl.textContent = 'Edit Banner';
    html = `
      <div class="mb-3"><label class="form-label small fw-semibold">Title</label><input type="text" name="title" class="form-control" value="${escapeHtml(row.title)}" required></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Image URL</label><input type="text" name="image_url" class="form-control" value="${escapeHtml(row.image_url)}" required></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Redirect Type</label>
        <select name="redirect_type" class="form-select">
          <option value="collection" ${row.redirect_type === 'collection' ? 'selected' : ''}>Collection</option>
          <option value="product" ${row.redirect_type === 'product' ? 'selected' : ''}>Product</option>
          <option value="url" ${row.redirect_type === 'url' ? 'selected' : ''}>URL</option>
        </select>
      </div>
      <div class="mb-2"><label class="form-label small fw-semibold">Handle / URL</label><input type="text" name="redirect_value" class="form-control" value="${escapeHtml(row.redirect_value)}"></div>
    `;
  } else if (table === 'curated_sections') {
    titleEl.textContent = 'Edit Curated Section';
    html = `
      <div class="mb-3"><label class="form-label small fw-semibold">Section Title</label><input type="text" name="section_title" class="form-control" value="${escapeHtml(row.section_title)}" required></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Shopify Collection Handle</label><input type="text" name="shopify_collection_handle" class="form-control" value="${escapeHtml(row.shopify_collection_handle)}" required></div>
      <div class="mb-2"><label class="form-label small fw-semibold">Badge Text</label><input type="text" name="badge_text" class="form-control" value="${escapeHtml(row.badge_text)}"></div>
    `;
  } else if (table === 'collection_list') {
    titleEl.textContent = 'Edit Collection Item';
    html = `
      <div class="mb-3"><label class="form-label small fw-semibold">Collection Title</label><input type="text" name="title" class="form-control" value="${escapeHtml(row.title)}" required></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Collection Handle</label><input type="text" name="collection_handle" class="form-control" value="${escapeHtml(row.collection_handle)}" required></div>
      <div class="mb-2"><label class="form-label small fw-semibold">Image URL</label><input type="text" name="image_url" class="form-control" value="${escapeHtml(row.image_url)}" required></div>
    `;
  } else if (table === 'multicolumn_items') {
    titleEl.textContent = 'Edit Multicolumn Card';
    html = `
      <div class="mb-3"><label class="form-label small fw-semibold">Heading</label><input type="text" name="heading" class="form-control" value="${escapeHtml(row.heading)}" required></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Description</label><input type="text" name="description" class="form-control" value="${escapeHtml(row.description)}" required></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Image URL</label><input type="text" name="image_url" class="form-control" value="${escapeHtml(row.image_url)}" required></div>
      <div class="mb-2"><label class="form-label small fw-semibold">Link / Handle</label><input type="text" name="link_url" class="form-control" value="${escapeHtml(row.link_url)}"></div>
    `;
  } else if (table === 'featured_products') {
    titleEl.textContent = 'Edit Featured Product';
    html = `
      <div class="mb-3"><label class="form-label small fw-semibold">Shopify Product Handle</label><input type="text" name="product_handle" class="form-control" value="${escapeHtml(row.product_handle)}" required></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Badge Text</label><input type="text" name="badge_text" class="form-control" value="${escapeHtml(row.badge_text)}"></div>
      <div class="mb-2"><label class="form-label small fw-semibold">Highlight Note</label><input type="text" name="custom_note" class="form-control" value="${escapeHtml(row.custom_note)}"></div>
    `;
  } else if (table === 'shop_by_brand') {
    titleEl.textContent = 'Edit Brand';
    html = `
      <div class="mb-3"><label class="form-label small fw-semibold">Brand Name</label><input type="text" name="brand_name" class="form-control" value="${escapeHtml(row.brand_name)}" required></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Brand Logo URL</label><input type="text" name="logo_url" class="form-control" value="${escapeHtml(row.logo_url)}" required></div>
      <div class="mb-2"><label class="form-label small fw-semibold">Filter / Search Query</label><input type="text" name="search_query" class="form-control" value="${escapeHtml(row.search_query)}" required></div>
    `;
  } else if (table === 'testimonials') {
    titleEl.textContent = 'Edit Testimonial';
    html = `
      <div class="mb-3"><label class="form-label small fw-semibold">Customer Name</label><input type="text" name="customer_name" class="form-control" value="${escapeHtml(row.customer_name)}" required></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Location</label><input type="text" name="location" class="form-control" value="${escapeHtml(row.location)}"></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Rating (1-5)</label><input type="number" name="rating" min="1" max="5" class="form-control" value="${escapeHtml(row.rating || 5)}"></div>
      <div class="mb-2"><label class="form-label small fw-semibold">Review Text</label><textarea name="review_text" class="form-control" rows="3" required>${escapeHtml(row.review_text)}</textarea></div>
    `;
  } else if (table === 'usp_items') {
    titleEl.textContent = 'Edit USP Highlight';
    html = `
      <div class="mb-3"><label class="form-label small fw-semibold">USP Title</label><input type="text" name="title" class="form-control" value="${escapeHtml(row.title)}" required></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Subtitle</label><input type="text" name="subtitle" class="form-control" value="${escapeHtml(row.subtitle)}" required></div>
      <div class="mb-2"><label class="form-label small fw-semibold">Icon Key</label><input type="text" name="icon_name" class="form-control" value="${escapeHtml(row.icon_name || 'verified')}"></div>
    `;
  }

  fieldsEl.innerHTML = html;
  const modal = new bootstrap.Modal(document.getElementById('editItemModal'));
  modal.show();
}

const quickFilter = document.getElementById('quickFilterInput');
if (quickFilter) {
  quickFilter.addEventListener('input', () => {
    const q = quickFilter.value.trim().toLowerCase();
    document.querySelectorAll('.filterable-item').forEach((row) => {
      const match = !q || row.textContent.toLowerCase().includes(q);
      row.style.display = match ? '' : 'none';
    });
  });
}

const pageRuleList = document.getElementById('pageRuleSortableList');
if (pageRuleList) {
  new Sortable(pageRuleList, {
    handle: '.drag-handle',
    animation: 150
  });
}

const sectionsContainer = document.getElementById('pageSectionsContainer');
if (sectionsContainer) {
  new Sortable(sectionsContainer, {
    handle: '.section-drag-handle',
    animation: 180,
    onEnd: async () => {
      const instances = Array.from(sectionsContainer.querySelectorAll(':scope > section[data-instance-id]'))
        .map(sec => sec.dataset.instanceId);
      setBadge('bg-warning-subtle text-warning border border-warning-subtle', '<i class="bi bi-arrow-repeat"></i> Saving Section Order...');

      const formData = new URLSearchParams();
      formData.append('ajax_action', 'reorder_sections');
      formData.append('instances', JSON.stringify(instances));

      try {
        const res = await fetch('index.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: formData.toString()
        });
        const data = await res.json();
        if (data.ok) {
          setBadge('bg-success-subtle text-success border border-success-subtle', '<i class="bi bi-check-circle"></i> Section Order Saved');
        }
      } catch (err) {
        setBadge('bg-danger-subtle text-danger border border-danger-subtle', '<i class="bi bi-exclamation-triangle"></i> Section Save Failed');
      }
    }
  });
}

document.querySelectorAll('.sortable-list[data-table]').forEach((listEl) => {
  const tableName = listEl.dataset.table;

  new Sortable(listEl, {
    handle: '.drag-handle',
    animation: 160,
    ghostClass: 'bg-light',
    onEnd: async () => {
      const ids = Array.from(listEl.querySelectorAll('.sortable-row')).map(row => row.dataset.id);
      setBadge('bg-warning-subtle text-warning border border-warning-subtle', '<i class="bi bi-arrow-repeat"></i> Saving Order...');

      const formData = new URLSearchParams();
      formData.append('ajax_action', 'reorder');
      formData.append('table', tableName);
      formData.append('ids', JSON.stringify(ids));

      try {
        const res = await fetch('index.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: formData.toString()
        });
        const data = await res.json();
        if (data.ok) {
          setBadge('bg-success-subtle text-success border border-success-subtle', '<i class="bi bi-check-circle"></i> Order Saved');
        }
      } catch (err) {
        setBadge('bg-danger-subtle text-danger border border-danger-subtle', '<i class="bi bi-exclamation-triangle"></i> Order Save Failed');
      }
    }
  });
});
</script>
</body>
</html>