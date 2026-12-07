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

$sectionIcons = [
    'banners' => 'bi-images',
    'curated_sections' => 'bi-stars',
    'collection_list' => 'bi-grid',
    'multicolumn_items' => 'bi-columns-gap',
    'featured_products' => 'bi-box-seam',
    'shop_by_brand' => 'bi-award',
    'testimonials' => 'bi-chat-quote',
    'usp_items' => 'bi-shield-check',
];

$supportedFonts = [
    'Poppins' => 'Poppins',
    'Inter' => 'Inter',
    'Roboto' => 'Roboto',
    'Montserrat' => 'Montserrat',
    'Lato' => 'Lato',
    'Nunito' => 'Nunito',
    'System' => 'System Default',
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

$hasInstanceCol = false;
$hasVisibleCol = false;
try {
    $cols = $pdo->query("SHOW COLUMNS FROM page_sections")->fetchAll();
    foreach ($cols as $c) {
        $f = strtolower((string)($c['Field'] ?? ''));
        if ($f === 'instance_id') $hasInstanceCol = true;
        if ($f === 'is_visible') $hasVisibleCol = true;
    }
} catch (Throwable $e) {}

function applyItemEdit(PDO $pdo, string $table, int $id, array $data): void {
    if ($id <= 0) return;
    if ($table === 'banners') {
        $pdo->prepare("UPDATE banners SET title = ?, image_url = ?, redirect_type = ?, redirect_value = ? WHERE id = ?")
            ->execute([
                trim($data['title'] ?? ''),
                trim($data['image_url'] ?? ''),
                $data['redirect_type'] ?? 'collection',
                trim($data['redirect_value'] ?? ''),
                $id,
            ]);
    } elseif ($table === 'curated_sections') {
        $pdo->prepare("UPDATE curated_sections SET section_title = ?, shopify_collection_handle = ?, badge_text = ? WHERE id = ?")
            ->execute([
                trim($data['section_title'] ?? ''),
                trim($data['shopify_collection_handle'] ?? ''),
                trim($data['badge_text'] ?? 'Trending'),
                $id,
            ]);
    } elseif ($table === 'collection_list') {
        $pdo->prepare("UPDATE collection_list SET title = ?, collection_handle = ?, image_url = ? WHERE id = ?")
            ->execute([
                trim($data['title'] ?? ''),
                trim($data['collection_handle'] ?? ''),
                trim($data['image_url'] ?? ''),
                $id,
            ]);
    } elseif ($table === 'multicolumn_items') {
        $pdo->prepare("UPDATE multicolumn_items SET heading = ?, description = ?, image_url = ?, link_url = ? WHERE id = ?")
            ->execute([
                trim($data['heading'] ?? ''),
                trim($data['description'] ?? ''),
                trim($data['image_url'] ?? ''),
                trim($data['link_url'] ?? ''),
                $id,
            ]);
    } elseif ($table === 'featured_products') {
        $pdo->prepare("UPDATE featured_products SET product_handle = ?, badge_text = ?, custom_note = ? WHERE id = ?")
            ->execute([
                trim($data['product_handle'] ?? ''),
                trim($data['badge_text'] ?? 'Featured'),
                trim($data['custom_note'] ?? ''),
                $id,
            ]);
    } elseif ($table === 'shop_by_brand') {
        $pdo->prepare("UPDATE shop_by_brand SET brand_name = ?, logo_url = ?, search_query = ? WHERE id = ?")
            ->execute([
                trim($data['brand_name'] ?? ''),
                trim($data['logo_url'] ?? ''),
                trim($data['search_query'] ?? ''),
                $id,
            ]);
    } elseif ($table === 'testimonials') {
        $rating = max(1, min(5, (int)($data['rating'] ?? 5)));
        $pdo->prepare("UPDATE testimonials SET customer_name = ?, location = ?, rating = ?, review_text = ? WHERE id = ?")
            ->execute([
                trim($data['customer_name'] ?? ''),
                trim($data['location'] ?? ''),
                $rating,
                trim($data['review_text'] ?? ''),
                $id,
            ]);
    } elseif ($table === 'usp_items') {
        $pdo->prepare("UPDATE usp_items SET title = ?, subtitle = ?, icon_name = ? WHERE id = ?")
            ->execute([
                trim($data['title'] ?? ''),
                trim($data['subtitle'] ?? ''),
                trim($data['icon_name'] ?? 'verified'),
                $id,
            ]);
    }
}

function applyItemInsert(PDO $pdo, string $table, array $data, int $sortOrder = 0): int {
    if ($table === 'banners') {
        $pdo->prepare("INSERT INTO banners (title, image_url, redirect_type, redirect_value, sort_order) VALUES (?, ?, ?, ?, ?)")
            ->execute([
                trim($data['title'] ?? ''),
                trim($data['image_url'] ?? ''),
                $data['redirect_type'] ?? 'collection',
                trim($data['redirect_value'] ?? ''),
                $sortOrder,
            ]);
    } elseif ($table === 'curated_sections') {
        $pdo->prepare("INSERT INTO curated_sections (section_title, shopify_collection_handle, badge_text, sort_order) VALUES (?, ?, ?, ?)")
            ->execute([
                trim($data['section_title'] ?? ''),
                trim($data['shopify_collection_handle'] ?? ''),
                trim($data['badge_text'] ?? 'Trending'),
                $sortOrder,
            ]);
    } elseif ($table === 'collection_list') {
        $pdo->prepare("INSERT INTO collection_list (title, collection_handle, image_url, sort_order) VALUES (?, ?, ?, ?)")
            ->execute([
                trim($data['title'] ?? ''),
                trim($data['collection_handle'] ?? ''),
                trim($data['image_url'] ?? ''),
                $sortOrder,
            ]);
    } elseif ($table === 'multicolumn_items') {
        $pdo->prepare("INSERT INTO multicolumn_items (heading, description, image_url, link_url, sort_order) VALUES (?, ?, ?, ?, ?)")
            ->execute([
                trim($data['heading'] ?? ''),
                trim($data['description'] ?? ''),
                trim($data['image_url'] ?? ''),
                trim($data['link_url'] ?? ''),
                $sortOrder,
            ]);
    } elseif ($table === 'featured_products') {
        $pdo->prepare("INSERT INTO featured_products (badge_text, product_handle, custom_note, sort_order) VALUES (?, ?, ?, ?)")
            ->execute([
                trim($data['badge_text'] ?? 'Featured'),
                trim($data['product_handle'] ?? ''),
                trim($data['custom_note'] ?? ''),
                $sortOrder,
            ]);
    } elseif ($table === 'shop_by_brand') {
        $pdo->prepare("INSERT INTO shop_by_brand (brand_name, logo_url, search_query, sort_order) VALUES (?, ?, ?, ?)")
            ->execute([
                trim($data['brand_name'] ?? ''),
                trim($data['logo_url'] ?? ''),
                trim($data['search_query'] ?? ''),
                $sortOrder,
            ]);
    } elseif ($table === 'testimonials') {
        $rating = max(1, min(5, (int)($data['rating'] ?? 5)));
        $pdo->prepare("INSERT INTO testimonials (customer_name, location, rating, review_text, sort_order) VALUES (?, ?, ?, ?, ?)")
            ->execute([
                trim($data['customer_name'] ?? ''),
                trim($data['location'] ?? ''),
                $rating,
                trim($data['review_text'] ?? ''),
                $sortOrder,
            ]);
    } elseif ($table === 'usp_items') {
        $pdo->prepare("INSERT INTO usp_items (title, subtitle, icon_name, sort_order) VALUES (?, ?, ?, ?)")
            ->execute([
                trim($data['title'] ?? ''),
                trim($data['subtitle'] ?? ''),
                trim($data['icon_name'] ?? 'verified'),
                $sortOrder,
            ]);
    }
    return (int)$pdo->lastInsertId();
}

$toast = '';
$toastType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_app_font') {
        $chosenFont = trim($_POST['font_family'] ?? 'Poppins');
        if (!array_key_exists($chosenFont, $supportedFonts)) {
            $chosenFont = 'Poppins';
        }
        try {
            $stmt = $pdo->prepare("UPDATE app_config SET font_family = :f WHERE id = 1");
            $stmt->execute([':f' => $chosenFont]);
            $toast = 'App font family updated to "' . $chosenFont . '"!';
        } catch (Throwable $e) {
            $toast = 'Could not update font: ' . $e->getMessage();
            $toastType = 'danger';
        }
    }

    if ($action === 'commit_all_changes_form') {
        $sections = json_decode($_POST['sections_json'] ?? '[]', true);
        $itemOrders = json_decode($_POST['item_orders_json'] ?? '{}', true);
        $additions = json_decode($_POST['additions_json'] ?? '[]', true);
        $edits = json_decode($_POST['edits_json'] ?? '[]', true);
        $deletions = json_decode($_POST['deletions_json'] ?? '[]', true);

        try {
            $pdo->beginTransaction();

            if (is_array($sections)) {
                foreach ($sections as $sec) {
                    if (!empty($sec['is_new']) && !empty($sec['instance_id']) && !empty($sec['section_key'])) {
                        $sKey = trim((string)$sec['section_key']);
                        $sInst = trim((string)$sec['instance_id']);
                        $sLbl = trim((string)($sec['section_label'] ?? ($sectionTemplates[$sKey] ?? $sKey)));
                        $sVis = !empty($sec['is_visible']) ? 1 : 0;
                        if (array_key_exists($sKey, $sectionTemplates) && $hasInstanceCol) {
                            if ($hasVisibleCol) {
                                $pdo->prepare("INSERT IGNORE INTO page_sections (instance_id, section_key, section_label, is_visible, sort_order) VALUES (?, ?, ?, ?, 999)")
                                    ->execute([$sInst, $sKey, $sLbl, $sVis]);
                            } else {
                                $pdo->prepare("INSERT IGNORE INTO page_sections (instance_id, section_key, section_label, sort_order) VALUES (?, ?, ?, 999)")
                                    ->execute([$sInst, $sKey, $sLbl]);
                            }
                        }
                    }
                }
            }

            if (is_array($sections) && !empty($sections)) {
                if ($hasInstanceCol) {
                    $keepIds = [];
                    $sql = $hasVisibleCol
                        ? "UPDATE page_sections SET sort_order = :ord, is_visible = :vis WHERE instance_id = :inst"
                        : "UPDATE page_sections SET sort_order = :ord WHERE instance_id = :inst";
                    $updSec = $pdo->prepare($sql);

                    foreach (array_values($sections) as $idx => $sec) {
                        $instId = trim((string)($sec['instance_id'] ?? ''));
                        if ($instId === '') continue;
                        $vis = !empty($sec['is_visible']) ? 1 : 0;
                        $keepIds[] = $instId;
                        $params = [':ord' => $idx + 1, ':inst' => $instId];
                        if ($hasVisibleCol) $params[':vis'] = $vis;
                        $updSec->execute($params);
                    }

                    if (!empty($keepIds)) {
                        $placeholders = implode(',', array_fill(0, count($keepIds), '?'));
                        $delStmt = $pdo->prepare("DELETE FROM page_sections WHERE instance_id NOT IN ($placeholders)");
                        $delStmt->execute($keepIds);
                    }
                } else {
                    $updByKey = $pdo->prepare("UPDATE page_sections SET sort_order = :ord WHERE section_key = :k");
                    foreach (array_values($sections) as $idx => $sec) {
                        $sKey = trim((string)($sec['section_key'] ?? ''));
                        if ($sKey === '') continue;
                        $updByKey->execute([':ord' => $idx + 1, ':k' => $sKey]);
                    }
                }
            }

            $tempIdMap = [];
            if (is_array($additions)) {
                foreach ($additions as $add) {
                    $table = $add['table'] ?? '';
                    if (!in_array($table, $allowedTables, true)) continue;
                    $realId = applyItemInsert($pdo, $table, $add['data'] ?? [], 999);
                    if (!empty($add['temp_id']) && $realId > 0) {
                        $tempIdMap[$add['temp_id']] = $realId;
                    }
                }
            }

            if (is_array($edits)) {
                foreach ($edits as $ed) {
                    $table = $ed['table'] ?? '';
                    $rawId = $ed['id'] ?? '';
                    $id = isset($tempIdMap[$rawId]) ? $tempIdMap[$rawId] : (int)$rawId;
                    if ($id > 0 && in_array($table, $allowedTables, true)) {
                        applyItemEdit($pdo, $table, $id, $ed['data'] ?? []);
                    }
                }
            }

            if (is_array($deletions)) {
                foreach ($deletions as $del) {
                    $table = $del['table'] ?? '';
                    $rawId = $del['id'] ?? '';
                    if (!in_array($table, $allowedTables, true)) continue;
                    if (isset($tempIdMap[$rawId])) {
                        $id = $tempIdMap[$rawId];
                        $pdo->prepare("DELETE FROM {$table} WHERE id = :id")->execute([':id' => $id]);
                    } elseif (is_numeric($rawId) && (int)$rawId > 0) {
                        $pdo->prepare("DELETE FROM {$table} WHERE id = :id")->execute([':id' => (int)$rawId]);
                    }
                }
            }

            if (is_array($itemOrders)) {
                foreach ($itemOrders as $table => $ids) {
                    if (!in_array($table, $allowedTables, true) || !is_array($ids)) continue;
                    $updRow = $pdo->prepare("UPDATE {$table} SET sort_order = :ord WHERE id = :id");
                    foreach (array_values($ids) as $idx => $rawId) {
                        $id = isset($tempIdMap[$rawId]) ? $tempIdMap[$rawId] : (int)$rawId;
                        if ($id > 0) {
                            $updRow->execute([':ord' => $idx + 1, ':id' => $id]);
                        }
                    }
                }
            }

            $pdo->commit();
            $toast = 'All dashboard changes saved!';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $toast = 'Save failed: ' . $e->getMessage();
            $toastType = 'danger';
        }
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
}

$currentFont = 'Poppins';
try {
    $fRow = $pdo->query("SELECT font_family FROM app_config WHERE id = 1")->fetch();
    if (!empty($fRow['font_family'])) {
        $currentFont = (string)$fRow['font_family'];
    }
} catch (Throwable $e) {}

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
  html {
    scroll-behavior: smooth;
  }
  body {
    background: var(--bg-app);
    color: var(--text-main);
    font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    letter-spacing: -0.01em;
    overflow-x: hidden;
  }

  /* LEFT SIDEBAR (BLACK + WHITE TEXT) */
  .sidebar {
    position: sticky;
    top: 0;
    height: 100vh;
    overflow-y: auto;
    overflow-x: hidden;
    background: #0b0f14;
    border-right: 1px solid #1e293b;
    color: #f8fafc;
  }
  .sidebar .text-muted {
    color: #94a3b8 !important;
  }
  .sidebar .badge {
    background-color: #161e29 !important;
    color: #cbd5e1 !important;
    border-color: #263244 !important;
  }
  .sidebar .border-top {
    border-color: #1e293b !important;
  }
  .brand-logo-wrap {
    padding: 10px 8px 14px;
    border-bottom: 1px solid #1e293b;
    margin-bottom: 14px;
  }
  .brand-logo-img {
    max-height: 40px;
    max-width: 100%;
    width: auto;
    object-fit: contain;
    display: block;
    filter: brightness(0) invert(1);
  }
  .sidebar-nav-item {
    display: flex;
    align-items: center;
    gap: 3px;
    border-radius: 9px;
    padding: 3px 5px;
    margin-bottom: 2px;
    max-width: 100%;
    transition: all 0.14s ease;
  }
  .sidebar-nav-item:hover,
  .sidebar-nav-item.is-active {
    background: rgba(36, 107, 83, 0.28);
  }
  .sidebar-nav-item.is-hidden-nav {
    opacity: 0.5;
  }
  .sidebar-drag {
    cursor: grab;
    color: #94a3b8;
    font-size: 0.85rem;
    padding: 2px 1px;
    flex-shrink: 0;
    user-select: none;
  }
  .sidebar-drag:active {
    cursor: grabbing;
    color: #6ee7b7;
  }
  .sidebar-nav-link {
    color: #e2e8f0;
    text-decoration: none;
    font-size: 0.82rem;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 6px;
    flex: 1 1 auto;
    min-width: 0;
    padding: 5px 2px;
    overflow: hidden;
  }
  .sidebar-nav-link i {
    color: #cbd5e1;
    font-size: 0.9rem;
    flex-shrink: 0;
  }
  .sidebar-nav-link span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .sidebar-nav-item:hover .sidebar-nav-link,
  .sidebar-nav-item.is-active .sidebar-nav-link,
  .sidebar-nav-item:hover .sidebar-nav-link i,
  .sidebar-nav-item.is-active .sidebar-nav-link i {
    color: #ffffff;
    font-weight: 600;
  }
  .sidebar-actions {
    display: flex;
    align-items: center;
    gap: 1px;
    flex-shrink: 0;
  }
  .sidebar-icon-btn {
    background: transparent;
    border: none;
    color: #cbd5e1;
    padding: 3px 4px;
    border-radius: 6px;
    font-size: 0.84rem;
    line-height: 1;
    cursor: pointer;
    transition: 0.14s ease;
  }
  .sidebar-icon-btn:hover {
    background: rgba(255, 255, 255, 0.12);
    color: #ffffff;
  }
  .sidebar-icon-btn.is-closed {
    color: #f87171;
  }
  .sidebar-icon-btn.btn-sec-del:hover {
    background: rgba(248, 113, 113, 0.2);
    color: #fca5a5;
  }
  .sidebar .btn-outline-accent {
    color: #6ee7b7;
    border-color: #246b53;
  }
  .sidebar .btn-outline-accent:hover {
    background: #246b53;
    color: #ffffff;
  }
  .sidebar .btn-light {
    background: #161e29;
    color: #e2e8f0;
    border-color: #263244 !important;
  }
  .sidebar .btn-light:hover {
    background: #1e293b;
    color: #ffffff;
  }

  /* RIGHT SIDE (WHITE + DARK TEXT) */
  .topbar {
    position: sticky;
    top: 12px;
    z-index: 20;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 14px 20px;
    margin-bottom: 22px;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
  }
  .dash-card {
    background: var(--bg-card);
    border: 1px solid var(--border);
    border-radius: 16px;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    margin-bottom: 22px;
    overflow: hidden;
    scroll-margin-top: 90px;
    transition: border-color 0.18s ease, box-shadow 0.25s ease;
  }
  .dash-card.section-hidden {
    display: none;
  }
  .dash-card.scroll-highlight {
    border-color: var(--accent);
    box-shadow: 0 0 0 4px rgba(36, 107, 83, 0.18);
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
    background-color: #ffffff;
    color: var(--text-main);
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
  .btn-save-dirty {
    animation: pulseSave 1.4s infinite;
  }
  @keyframes pulseSave {
    0% { box-shadow: 0 0 0 0 rgba(36, 107, 83, 0.45); }
    70% { box-shadow: 0 0 0 8px rgba(36, 107, 83, 0); }
    100% { box-shadow: 0 0 0 0 rgba(36, 107, 83, 0); }
  }
  main .btn-outline-accent {
    color: var(--accent);
    border-color: var(--accent);
    border-radius: 10px;
    font-weight: 600;
  }
  main .btn-outline-accent:hover {
    background: var(--accent);
    border-color: var(--accent);
    color: #fff;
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
          src="https://techmacdigital.com/wp-content/uploads/2025/04/Tecmac-Logo-png-black-13-removebg-preview.png"
          alt="TECHMAC DIGITAL SOLUTIONS"
          class="brand-logo-img"
          onerror="this.style.display='none'; document.getElementById('brandFallbackText').style.display='block';"
        >
        <div id="brandFallbackText" style="display:none;">
          <div class="fw-bold lh-1 text-accent">TECHMAC</div>
          <small class="text-muted" style="font-size:10px;letter-spacing:.8px;">DIGITAL SOLUTIONS</small>
        </div>
      </div>

      <div class="d-flex align-items-center justify-content-between px-1 mb-2">
        <span class="text-uppercase text-muted fw-bold" style="font-size:11px;letter-spacing:.7px;">Dashboard</span>
        <span class="badge bg-light text-muted border" style="font-size:10px;">Drag • Eye • Del</span>
      </div>

      <div class="sidebar-nav-item mb-2">
        <a class="sidebar-nav-link" href="#sec-page-dropdown" onclick="scrollToSection(event, 'sec-page-dropdown')">
          <i class="bi bi-ui-checks-grid"></i>
          <span>Collection & Product</span>
        </a>
      </div>

      <div id="unifiedSidebarNav" class="mb-3">
        <?php foreach ($orderedSections as $secMeta): ?>
          <?php
            $sKey = $secMeta['section_key'];
            $sInst = $secMeta['instance_id'];
            $sLabel = $secMeta['section_label'] ?: ($sectionTemplates[$sKey] ?? $sKey);
            $sVis = !empty($secMeta['is_visible']);
            $sDomId = 'sec-block-' . $sInst;
            $sIcon = $sectionIcons[$sKey] ?? 'bi-layers';
          ?>
          <div
            class="sidebar-nav-item <?= $sVis ? '' : 'is-hidden-nav' ?>"
            data-sidebar-instance="<?= htmlspecialchars($sInst) ?>"
            data-section-key="<?= htmlspecialchars($sKey) ?>"
            data-section-label="<?= htmlspecialchars($sLabel) ?>"
            data-visible="<?= $sVis ? '1' : '0' ?>"
          >
            <span class="sidebar-drag" title="Drag up/down"><i class="bi bi-grip-vertical"></i></span>
            <a class="sidebar-nav-link" href="#<?= htmlspecialchars($sDomId) ?>" onclick="scrollToSection(event, '<?= htmlspecialchars($sDomId) ?>')">
              <i class="bi <?= htmlspecialchars($sIcon) ?>"></i>
              <span title="<?= htmlspecialchars($sLabel) ?>"><?= htmlspecialchars($sLabel) ?></span>
            </a>
            <div class="sidebar-actions">
              <button
                type="button"
                class="sidebar-icon-btn <?= $sVis ? '' : 'is-closed' ?>"
                title="<?= $sVis ? 'Hide Section' : 'Show Section' ?>"
                onclick="toggleSectionVisibility('<?= htmlspecialchars($sInst) ?>')"
              >
                <i class="bi <?= $sVis ? 'bi-eye' : 'bi-eye-slash' ?>"></i>
              </button>
              <button
                type="button"
                class="sidebar-icon-btn btn-sec-del"
                title="Delete Section"
                onclick="deleteSectionFromSidebar('<?= htmlspecialchars($sInst) ?>')"
              >
                <i class="bi bi-trash3"></i>
              </button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="border-top pt-3 px-1 mb-3">
        <label class="form-label small fw-semibold text-light mb-1">
          <i class="bi bi-type me-1 text-accent"></i> App Font Family
        </label>
        <form method="POST" action="index.php" class="d-grid gap-2">
          <input type="hidden" name="action" value="save_app_font">
          <select name="font_family" class="form-select form-select-sm bg-dark text-light border-secondary">
            <?php foreach ($supportedFonts as $fKey => $fLabel): ?>
              <option value="<?= htmlspecialchars($fKey) ?>" <?= $currentFont === $fKey ? 'selected' : '' ?>>
                <?= htmlspecialchars($fLabel) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn btn-sm btn-shopify">
            <i class="bi bi-check2 me-1"></i> Apply Font Family
          </button>
        </form>
      </div>

      <div class="border-top pt-3 px-1 d-grid gap-2">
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
          <div class="text-muted small">Changes stay in draft until you click <strong>Save</strong>. Nothing is final until saved here.</div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
          <input type="text" id="quickFilterInput" class="form-control form-control-sm" style="width:170px;" placeholder="Filter items...">
          <button type="button" class="btn btn-sm btn-outline-accent" data-bs-toggle="modal" data-bs-target="#addSectionModal">
            <i class="bi bi-plus-lg"></i> Add Section
          </button>

          <form id="commitLayoutForm" method="POST" action="index.php" style="display:none;">
            <input type="hidden" name="action" value="commit_all_changes_form">
            <input type="hidden" name="sections_json" id="formSectionsJson">
            <input type="hidden" name="item_orders_json" id="formItemOrdersJson">
            <input type="hidden" name="additions_json" id="formAdditionsJson">
            <input type="hidden" name="edits_json" id="formEditsJson">
            <input type="hidden" name="deletions_json" id="formDeletionsJson">
          </form>

          <button type="button" id="saveDashboardBtn" class="btn btn-sm btn-shopify" style="display: none;" onclick="commitAllChanges()">
            <i class="bi bi-floppy me-1"></i> Save
          </button>
          <div id="orderSaveBadge" class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill">
            <i class="bi bi-check-circle"></i> Saved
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
            <div class="fs-4 fw-bold mt-1" id="statBannersCount"><?= count($banners) ?></div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="stat-pill">
            <div class="text-muted small fw-medium">Visible Sections</div>
            <div class="fs-4 fw-bold mt-1" id="visibleSectionCountStat"><?= count(array_filter($orderedSections, fn($s) => !empty($s['is_visible']))) ?> / <?= count($orderedSections) ?></div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="stat-pill">
            <div class="text-muted small fw-medium">Brands & Collections</div>
            <div class="fs-4 fw-bold mt-1" id="statBrandsColsCount"><?= count($brands) + count($collectionList) ?></div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="stat-pill">
            <div class="text-muted small fw-medium">Featured & Reviews</div>
            <div class="fs-4 fw-bold mt-1" id="statFeatRevCount"><?= count($featuredProducts) + count($testimonials) ?></div>
          </div>
        </div>
      </div>

      <!-- APP FONT FAMILY & COLLECTION / PRODUCT DROPDOWN BUILDER -->
      <section id="sec-page-dropdown" class="dash-card">
        <div class="dash-card-header">
          <div class="d-flex align-items-center gap-2">
            <span class="section-title-badge"><i class="bi bi-ui-checks-grid"></i></span>
            <div class="fw-bold">App Font Family & Page Layout Rules</div>
          </div>
          <span class="meta-chip">Active Font: <?= htmlspecialchars($currentFont) ?></span>
        </div>
        <div class="card-body p-4">
          <form method="POST" action="index.php#sec-page-dropdown" class="row g-3 align-items-end mb-4 pb-4 border-bottom">
            <input type="hidden" name="action" value="save_app_font">
            <div class="col-md-5">
              <label class="form-label small fw-semibold">App Font Family (Entire Flutter App)</label>
              <select name="font_family" class="form-select">
                <?php foreach ($supportedFonts as $fKey => $fLabel): ?>
                  <option value="<?= htmlspecialchars($fKey) ?>" <?= $currentFont === $fKey ? 'selected' : '' ?>>
                    <?= htmlspecialchars($fLabel) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3">
              <button type="submit" class="btn btn-shopify w-100">
                <i class="bi bi-type me-1"></i> Apply Font to App
              </button>
            </div>
            <div class="col-md-4">
              <small class="text-muted">Changes font family across all screens in the app.</small>
            </div>
          </form>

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

      <!-- PAGE SECTIONS CONTAINER -->
      <div id="pageSectionsContainer">
        <?php foreach ($orderedSections as $secMeta): ?>
          <?php
            $secKey = $secMeta['section_key'];
            $instId = $secMeta['instance_id'];
            $secLabel = $secMeta['section_label'] ?: ($sectionTemplates[$secKey] ?? $secKey);
            $isVis = !empty($secMeta['is_visible']);
            $domId = 'sec-block-' . $instId;
            $secIcon = $sectionIcons[$secKey] ?? 'bi-layers';
          ?>

          <section id="<?= htmlspecialchars($domId) ?>" data-instance-id="<?= htmlspecialchars($instId) ?>" data-section-key="<?= htmlspecialchars($secKey) ?>" class="dash-card <?= $isVis ? '' : 'section-hidden' ?>">
            <div class="dash-card-header">
              <div class="d-flex align-items-center gap-2">
                <span class="section-title-badge"><i class="bi <?= htmlspecialchars($secIcon) ?>"></i></span>
                <div>
                  <div class="fw-bold"><?= htmlspecialchars($secLabel) ?></div>
                  <small class="text-muted">Type: <code><?= htmlspecialchars($secKey) ?></code></small>
                </div>
              </div>
              <span class="meta-chip">Draft changes apply on Save</span>
            </div>

            <div class="card-body p-4">
              <?php if ($secKey === 'banners'): ?>
                <form class="row g-2 mb-4 draft-add-form" data-table="banners">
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
                        <div class="row-summary">
                          <div class="fw-semibold row-title"><?= htmlspecialchars($b['title']) ?></div>
                          <small class="text-muted row-sub"><?= htmlspecialchars($b['redirect_type']) ?>: <?= htmlspecialchars($b['redirect_value']) ?></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="banners" data-id="<?= (int)$b['id'] ?>" data-row='<?= htmlspecialchars(json_encode($b), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <button type="button" class="btn-delete-soft" onclick="stageDeleteRow(this, 'banners', '<?= (int)$b['id'] ?>')">
                          <i class="bi bi-trash3"></i> Delete
                        </button>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <?php if ($secKey === 'curated_sections'): ?>
                <form class="row g-2 mb-4 draft-add-form" data-table="curated_sections">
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
                        <div class="row-summary">
                          <div class="fw-semibold row-title"><?= htmlspecialchars($c['section_title']) ?> <span class="badge bg-success-subtle text-success ms-1 row-badge"><?= htmlspecialchars($c['badge_text']) ?></span></div>
                          <small class="text-muted row-sub">Handle: <code><?= htmlspecialchars($c['shopify_collection_handle']) ?></code></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="curated_sections" data-id="<?= (int)$c['id'] ?>" data-row='<?= htmlspecialchars(json_encode($c), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <button type="button" class="btn-delete-soft" onclick="stageDeleteRow(this, 'curated_sections', '<?= (int)$c['id'] ?>')">
                          <i class="bi bi-trash3"></i> Delete
                        </button>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <?php if ($secKey === 'collection_list'): ?>
                <form class="row g-2 mb-4 draft-add-form" data-table="collection_list">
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
                        <div class="row-summary">
                          <div class="fw-semibold row-title"><?= htmlspecialchars($item['title']) ?></div>
                          <small class="text-muted row-sub">Handle: <?= htmlspecialchars($item['collection_handle']) ?></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="collection_list" data-id="<?= (int)$item['id'] ?>" data-row='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <button type="button" class="btn-delete-soft" onclick="stageDeleteRow(this, 'collection_list', '<?= (int)$item['id'] ?>')">
                          <i class="bi bi-trash3"></i> Delete
                        </button>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <?php if ($secKey === 'multicolumn_items'): ?>
                <form class="row g-2 mb-4 draft-add-form" data-table="multicolumn_items">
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
                        <div class="row-summary">
                          <div class="fw-semibold row-title"><?= htmlspecialchars($item['heading']) ?></div>
                          <small class="text-muted row-sub"><?= htmlspecialchars($item['description']) ?></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="multicolumn_items" data-id="<?= (int)$item['id'] ?>" data-row='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <button type="button" class="btn-delete-soft" onclick="stageDeleteRow(this, 'multicolumn_items', '<?= (int)$item['id'] ?>')">
                          <i class="bi bi-trash3"></i> Delete
                        </button>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <?php if ($secKey === 'featured_products'): ?>
                <form class="row g-2 mb-4 draft-add-form" data-table="featured_products">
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
                        <div class="row-summary">
                          <div class="fw-semibold row-title"><code><?= htmlspecialchars($item['product_handle']) ?></code> <span class="badge bg-primary-subtle text-primary ms-1 row-badge"><?= htmlspecialchars($item['badge_text']) ?></span></div>
                          <small class="text-muted row-sub"><?= htmlspecialchars($item['custom_note']) ?></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="featured_products" data-id="<?= (int)$item['id'] ?>" data-row='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <button type="button" class="btn-delete-soft" onclick="stageDeleteRow(this, 'featured_products', '<?= (int)$item['id'] ?>')">
                          <i class="bi bi-trash3"></i> Delete
                        </button>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <?php if ($secKey === 'shop_by_brand'): ?>
                <form class="row g-2 mb-4 draft-add-form" data-table="shop_by_brand">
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
                        <div class="row-summary">
                          <div class="fw-semibold row-title"><?= htmlspecialchars($item['brand_name']) ?></div>
                          <small class="text-muted row-sub">Query: <?= htmlspecialchars($item['search_query']) ?></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="shop_by_brand" data-id="<?= (int)$item['id'] ?>" data-row='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <button type="button" class="btn-delete-soft" onclick="stageDeleteRow(this, 'shop_by_brand', '<?= (int)$item['id'] ?>')">
                          <i class="bi bi-trash3"></i> Delete
                        </button>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <?php if ($secKey === 'testimonials'): ?>
                <form class="row g-2 mb-4 draft-add-form" data-table="testimonials">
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
                        <div class="row-summary">
                          <div class="fw-semibold row-title"><?= htmlspecialchars($item['customer_name']) ?> <small class="text-muted row-loc">• <?= htmlspecialchars($item['location']) ?></small> <span class="text-warning ms-1 row-rating">★ <?= (int)$item['rating'] ?>/5</span></div>
                          <small class="text-muted row-sub">"<?= htmlspecialchars($item['review_text']) ?>"</small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="testimonials" data-id="<?= (int)$item['id'] ?>" data-row='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <button type="button" class="btn-delete-soft" onclick="stageDeleteRow(this, 'testimonials', '<?= (int)$item['id'] ?>')">
                          <i class="bi bi-trash3"></i> Delete
                        </button>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <?php if ($secKey === 'usp_items'): ?>
                <form class="row g-2 mb-4 draft-add-form" data-table="usp_items">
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
                        <div class="row-summary">
                          <div class="fw-semibold row-title"><?= htmlspecialchars($item['title']) ?> <span class="meta-chip ms-1 row-badge"><?= htmlspecialchars($item['icon_name']) ?></span></div>
                          <small class="text-muted row-sub"><?= htmlspecialchars($item['subtitle']) ?></small>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-edit-soft" data-table="usp_items" data-id="<?= (int)$item['id'] ?>" data-row='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>' onclick="openEditModal(this)">
                          <i class="bi bi-pencil-square"></i> Edit
                        </button>
                        <button type="button" class="btn-delete-soft" onclick="stageDeleteRow(this, 'usp_items', '<?= (int)$item['id'] ?>')">
                          <i class="bi bi-trash3"></i> Delete
                        </button>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
          </section>

        <?php endforeach; ?>
      </div>
    </main>
  </div>
</div>

<!-- ADD SECTION MODAL -->
<div class="modal fade" id="addSectionModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <form id="draftAddSectionForm">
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
          <button type="submit" class="btn-shopify"><i class="bi bi-plus-lg me-1"></i> Add to Draft</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- UNIVERSAL EDIT MODAL -->
<div class="modal fade" id="editItemModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <form id="draftEditItemForm">
        <input type="hidden" name="table" id="editTableInput">
        <input type="hidden" name="id" id="editIdInput">
        <div class="modal-header">
          <h5 class="modal-title fw-bold" id="editModalTitle">Edit Item</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" id="editModalFields"></div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-shopify"><i class="bi bi-check2 me-1"></i> Apply to Draft</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const sectionTemplates = <?= json_encode($sectionTemplates, JSON_UNESCAPED_UNICODE) ?>;
const sectionIcons = <?= json_encode($sectionIcons, JSON_UNESCAPED_UNICODE) ?>;

const statusBadge = document.getElementById('orderSaveBadge');
const saveBtn = document.getElementById('saveDashboardBtn');
let hasUnsavedChanges = false;
let currentEditingRowEl = null;

const pendingState = {
  additions: [],
  edits: {},
  deletions: []
};

function setBadge(cls, html) {
  statusBadge.className = `badge ${cls} px-3 py-2 rounded-pill`;
  statusBadge.innerHTML = html;
}

function markUnsaved() {
  hasUnsavedChanges = true;
  setBadge('bg-warning-subtle text-warning border border-warning-subtle', '<i class="bi bi-exclamation-circle"></i> Unsaved');
  if (saveBtn) {
    saveBtn.style.display = 'inline-block';
    saveBtn.classList.add('btn-save-dirty');
  }
}

function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/"/g, '&quot;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
}

function updateStatsCounters() {
  const navItems = document.querySelectorAll('#unifiedSidebarNav > .sidebar-nav-item[data-sidebar-instance]');
  const visibleItems = Array.from(navItems).filter(i => i.dataset.visible === '1');
  const visStat = document.getElementById('visibleSectionCountStat');
  if (visStat) visStat.textContent = `${visibleItems.length} / ${navItems.length}`;

  const countTable = (t) => document.querySelectorAll(`.sortable-list[data-table="${t}"] > .sortable-row`).length;
  const bEl = document.getElementById('statBannersCount');
  const bcEl = document.getElementById('statBrandsColsCount');
  const frEl = document.getElementById('statFeatRevCount');
  if (bEl) bEl.textContent = String(countTable('banners'));
  if (bcEl) bcEl.textContent = String(countTable('shop_by_brand') + countTable('collection_list'));
  if (frEl) frEl.textContent = String(countTable('featured_products') + countTable('testimonials'));
}

function scrollToSection(event, targetId) {
  event.preventDefault();
  const targetEl = document.getElementById(targetId);
  if (!targetEl || targetEl.classList.contains('section-hidden')) return;

  document.querySelectorAll('.sidebar-nav-item').forEach((item) => {
    item.classList.remove('is-active');
  });
  const navRow = event.currentTarget.closest('.sidebar-nav-item');
  if (navRow) navRow.classList.add('is-active');

  targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
  targetEl.classList.add('scroll-highlight');
  setTimeout(() => targetEl.classList.remove('scroll-highlight'), 1400);
}

function toggleSectionVisibility(instanceId) {
  const navItem = document.querySelector(`[data-sidebar-instance="${CSS.escape(instanceId)}"]`);
  const card = document.querySelector(`section[data-instance-id="${CSS.escape(instanceId)}"]`);
  if (!navItem || !card) return;

  const isCurrentlyVisible = navItem.dataset.visible === '1';
  const nextVisible = isCurrentlyVisible ? '0' : '1';
  navItem.dataset.visible = nextVisible;

  const eyeBtn = navItem.querySelector('.sidebar-icon-btn:not(.btn-sec-del)');
  const eyeIcon = eyeBtn ? eyeBtn.querySelector('i') : null;

  if (nextVisible === '1') {
    card.classList.remove('section-hidden');
    navItem.classList.remove('is-hidden-nav');
    if (eyeBtn) {
      eyeBtn.classList.remove('is-closed');
      eyeBtn.title = 'Hide Section';
    }
    if (eyeIcon) eyeIcon.className = 'bi bi-eye';
  } else {
    card.classList.add('section-hidden');
    navItem.classList.add('is-hidden-nav');
    if (eyeBtn) {
      eyeBtn.classList.add('is-closed');
      eyeBtn.title = 'Show Section';
    }
    if (eyeIcon) eyeIcon.className = 'bi bi-eye-slash';
  }

  updateStatsCounters();
  markUnsaved();
}

function deleteSectionFromSidebar(instanceId) {
  const navItems = document.querySelectorAll('#unifiedSidebarNav > .sidebar-nav-item[data-sidebar-instance]');
  if (navItems.length <= 1) {
    alert('Kam se kam ek section rehna zaroori hai.');
    return;
  }

  const navItem = document.querySelector(`[data-sidebar-instance="${CSS.escape(instanceId)}"]`);
  const card = document.querySelector(`section[data-instance-id="${CSS.escape(instanceId)}"]`);
  if (navItem) navItem.remove();
  if (card) card.remove();

  updateStatsCounters();
  markUnsaved();
}

function syncCardsOrderWithSidebar() {
  const sidebarNav = document.getElementById('unifiedSidebarNav');
  const sectionsContainer = document.getElementById('pageSectionsContainer');
  if (!sidebarNav || !sectionsContainer) return;

  const orderedInstIds = Array.from(sidebarNav.querySelectorAll(':scope > .sidebar-nav-item[data-sidebar-instance]'))
    .map(item => item.dataset.sidebarInstance);

  orderedInstIds.forEach((instId) => {
    const card = sectionsContainer.querySelector(`:scope > section[data-instance-id="${CSS.escape(instId)}"]`);
    if (card) {
      sectionsContainer.appendChild(card);
    }
  });
}

function renderRowSummaryHtml(table, row) {
  if (table === 'banners') {
    return `
      <div class="fw-semibold row-title">${escapeHtml(row.title)}</div>
      <small class="text-muted row-sub">${escapeHtml(row.redirect_type)}: ${escapeHtml(row.redirect_value)}</small>
    `;
  }
  if (table === 'curated_sections') {
    return `
      <div class="fw-semibold row-title">${escapeHtml(row.section_title)} <span class="badge bg-success-subtle text-success ms-1 row-badge">${escapeHtml(row.badge_text || 'Trending')}</span></div>
      <small class="text-muted row-sub">Handle: <code>${escapeHtml(row.shopify_collection_handle)}</code></small>
    `;
  }
  if (table === 'collection_list') {
    return `
      <div class="fw-semibold row-title">${escapeHtml(row.title)}</div>
      <small class="text-muted row-sub">Handle: ${escapeHtml(row.collection_handle)}</small>
    `;
  }
  if (table === 'multicolumn_items') {
    return `
      <div class="fw-semibold row-title">${escapeHtml(row.heading)}</div>
      <small class="text-muted row-sub">${escapeHtml(row.description)}</small>
    `;
  }
  if (table === 'featured_products') {
    return `
      <div class="fw-semibold row-title"><code>${escapeHtml(row.product_handle)}</code> <span class="badge bg-primary-subtle text-primary ms-1 row-badge">${escapeHtml(row.badge_text || 'Featured')}</span></div>
      <small class="text-muted row-sub">${escapeHtml(row.custom_note)}</small>
    `;
  }
  if (table === 'shop_by_brand') {
    return `
      <div class="fw-semibold row-title">${escapeHtml(row.brand_name)}</div>
      <small class="text-muted row-sub">Query: ${escapeHtml(row.search_query)}</small>
    `;
  }
  if (table === 'testimonials') {
    return `
      <div class="fw-semibold row-title">${escapeHtml(row.customer_name)} <small class="text-muted row-loc">• ${escapeHtml(row.location)}</small> <span class="text-warning ms-1 row-rating">★ ${escapeHtml(row.rating || 5)}/5</span></div>
      <small class="text-muted row-sub">"${escapeHtml(row.review_text)}"</small>
    `;
  }
  return `
    <div class="fw-semibold row-title">${escapeHtml(row.title)} <span class="meta-chip ms-1 row-badge">${escapeHtml(row.icon_name || 'verified')}</span></div>
    <small class="text-muted row-sub">${escapeHtml(row.subtitle)}</small>
  `;
}

function buildRowElement(table, row) {
  const div = document.createElement('div');
  div.className = 'sortable-row filterable-item';
  div.dataset.id = String(row.id);

  const hasThumb = (table === 'banners' || table === 'collection_list' || table === 'multicolumn_items' || table === 'shop_by_brand');
  const imgSrc = row.image_url || row.logo_url || '';

  div.innerHTML = `
    <div class="d-flex align-items-center gap-3">
      <span class="drag-handle" title="Drag row"><i class="bi bi-grip-vertical"></i></span>
      ${hasThumb ? `<img class="thumb-img" src="${escapeHtml(imgSrc)}" alt="" onerror="this.style.display='none'">` : ''}
      <div class="row-summary">${renderRowSummaryHtml(table, row)}</div>
    </div>
    <div class="d-flex align-items-center gap-2">
      <button type="button" class="btn-edit-soft" data-table="${escapeHtml(table)}" data-id="${escapeHtml(row.id)}" data-row='${escapeHtml(JSON.stringify(row))}' onclick="openEditModal(this)">
        <i class="bi bi-pencil-square"></i> Edit
      </button>
      <button type="button" class="btn-delete-soft" onclick="stageDeleteRow(this, '${escapeHtml(table)}', '${escapeHtml(row.id)}')">
        <i class="bi bi-trash3"></i> Delete
      </button>
    </div>
  `;
  return div;
}

function stageDeleteRow(btn, table, id) {
  const rowEl = btn.closest('.sortable-row');
  if (!rowEl) return;

  if (String(id).startsWith('tmp_')) {
    pendingState.additions = pendingState.additions.filter(a => a.temp_id !== id);
  } else {
    pendingState.deletions.push({ table, id });
  }
  delete pendingState.edits[`${table}:${id}`];

  rowEl.remove();
  updateStatsCounters();
  markUnsaved();
}

document.querySelectorAll('.draft-add-form').forEach((form) => {
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const table = form.dataset.table;
    const fd = new FormData(form);
    const dataObj = {};
    fd.forEach((v, k) => { dataObj[k] = String(v).trim(); });

    const tempId = 'tmp_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7);
    const rowRecord = { ...dataObj, id: tempId };

    pendingState.additions.push({
      table,
      temp_id: tempId,
      data: dataObj
    });

    const cardBody = form.closest('.card-body');
    const listEl = cardBody ? cardBody.querySelector(`.sortable-list[data-table="${CSS.escape(table)}"]`) : null;
    if (listEl) {
      listEl.appendChild(buildRowElement(table, rowRecord));
    }

    form.reset();
    updateStatsCounters();
    markUnsaved();
  });
});

const draftAddSectionForm = document.getElementById('draftAddSectionForm');
if (draftAddSectionForm) {
  draftAddSectionForm.addEventListener('submit', (e) => {
    e.preventDefault();
    const fd = new FormData(draftAddSectionForm);
    const sKey = String(fd.get('section_key') || '');
    const customLbl = String(fd.get('section_label') || '').trim();
    if (!sectionTemplates[sKey]) return;

    const sLabel = customLbl !== '' ? customLbl : sectionTemplates[sKey];
    const sInst = 'sec_' + sKey + '_' + Date.now().toString(36);
    const sDomId = 'sec-block-' + sInst;
    const sIcon = sectionIcons[sKey] || 'bi-layers';

    const sidebarNav = document.getElementById('unifiedSidebarNav');
    if (sidebarNav) {
      const navDiv = document.createElement('div');
      navDiv.className = 'sidebar-nav-item';
      navDiv.dataset.sidebarInstance = sInst;
      navDiv.dataset.sectionKey = sKey;
      navDiv.dataset.sectionLabel = sLabel;
      navDiv.dataset.visible = '1';
      navDiv.dataset.isNew = '1';
      navDiv.innerHTML = `
        <span class="sidebar-drag" title="Drag up/down"><i class="bi bi-grip-vertical"></i></span>
        <a class="sidebar-nav-link" href="#${escapeHtml(sDomId)}" onclick="scrollToSection(event, '${escapeHtml(sDomId)}')">
          <i class="bi ${escapeHtml(sIcon)}"></i>
          <span title="${escapeHtml(sLabel)}">${escapeHtml(sLabel)}</span>
        </a>
        <div class="sidebar-actions">
          <button type="button" class="sidebar-icon-btn" title="Hide Section" onclick="toggleSectionVisibility('${escapeHtml(sInst)}')">
            <i class="bi bi-eye"></i>
          </button>
          <button type="button" class="sidebar-icon-btn btn-sec-del" title="Delete Section" onclick="deleteSectionFromSidebar('${escapeHtml(sInst)}')">
            <i class="bi bi-trash3"></i>
          </button>
        </div>
      `;
      sidebarNav.appendChild(navDiv);
    }

    const templateCard = document.querySelector(`#pageSectionsContainer > section[data-section-key="${CSS.escape(sKey)}"]`);
    const sectionsContainer = document.getElementById('pageSectionsContainer');
    if (templateCard && sectionsContainer) {
      const clone = templateCard.cloneNode(true);
      clone.id = sDomId;
      clone.dataset.instanceId = sInst;
      clone.dataset.sectionKey = sKey;
      clone.classList.remove('section-hidden');

      const headerTitle = clone.querySelector('.dash-card-header .fw-bold');
      if (headerTitle) headerTitle.textContent = sLabel;

      const cloneList = clone.querySelector('.sortable-list[data-table]');
      if (cloneList && typeof Sortable !== 'undefined') {
        new Sortable(cloneList, {
          handle: '.drag-handle',
          animation: 160,
          ghostClass: 'bg-light',
          onEnd: () => markUnsaved()
        });
      }

      clone.querySelectorAll('.draft-add-form').forEach((f) => {
        f.addEventListener('submit', (ev) => {
          ev.preventDefault();
          const tbl = f.dataset.table;
          const fData = new FormData(f);
          const dObj = {};
          fData.forEach((v, k) => { dObj[k] = String(v).trim(); });
          const tId = 'tmp_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7);
          pendingState.additions.push({ table: tbl, temp_id: tId, data: dObj });
          const targetList = clone.querySelector(`.sortable-list[data-table="${CSS.escape(tbl)}"]`);
          if (targetList) targetList.appendChild(buildRowElement(tbl, { ...dObj, id: tId }));
          f.reset();
          updateStatsCounters();
          markUnsaved();
        });
      });

      sectionsContainer.appendChild(clone);
    }

    const modalEl = document.getElementById('addSectionModal');
    const modalInstance = bootstrap.Modal.getInstance(modalEl);
    if (modalInstance) modalInstance.hide();
    draftAddSectionForm.reset();

    updateStatsCounters();
    markUnsaved();
  });
}

function openEditModal(btn) {
  const table = btn.dataset.table;
  const id = btn.dataset.id;
  currentEditingRowEl = btn.closest('.sortable-row');
  const row = JSON.parse(btn.dataset.row || '{}');

  document.getElementById('editTableInput').value = table;
  document.getElementById('editIdInput').value = id || row.id || '';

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

const draftEditItemForm = document.getElementById('draftEditItemForm');
if (draftEditItemForm) {
  draftEditItemForm.addEventListener('submit', (e) => {
    e.preventDefault();
    const table = document.getElementById('editTableInput').value;
    const id = document.getElementById('editIdInput').value;
    const fd = new FormData(draftEditItemForm);
    const updatedFields = {};
    fd.forEach((v, k) => {
      if (k !== 'table' && k !== 'id') updatedFields[k] = String(v).trim();
    });

    if (String(id).startsWith('tmp_')) {
      const foundAdd = pendingState.additions.find(a => a.temp_id === id);
      if (foundAdd) {
        foundAdd.data = { ...foundAdd.data, ...updatedFields };
      }
    } else {
      pendingState.edits[`${table}:${id}`] = {
        table,
        id,
        data: updatedFields
      };
    }

    if (currentEditingRowEl) {
      const editBtn = currentEditingRowEl.querySelector('.btn-edit-soft');
      const prevData = editBtn ? JSON.parse(editBtn.dataset.row || '{}') : {};
      const merged = { ...prevData, ...updatedFields, id };
      if (editBtn) editBtn.dataset.row = JSON.stringify(merged);

      const summaryEl = currentEditingRowEl.querySelector('.row-summary');
      if (summaryEl) summaryEl.innerHTML = renderRowSummaryHtml(table, merged);

      const thumbEl = currentEditingRowEl.querySelector('.thumb-img');
      const nextImg = merged.image_url || merged.logo_url || '';
      if (thumbEl && nextImg) {
        thumbEl.src = nextImg;
        thumbEl.style.display = '';
      }
    }

    const modalEl = document.getElementById('editItemModal');
    const modalInstance = bootstrap.Modal.getInstance(modalEl);
    if (modalInstance) modalInstance.hide();

    markUnsaved();
  });
}

function commitAllChanges() {
  const sidebarNav = document.getElementById('unifiedSidebarNav');
  const form = document.getElementById('commitLayoutForm');
  if (!sidebarNav || !form) return;

  const sectionsPayload = Array.from(sidebarNav.querySelectorAll(':scope > .sidebar-nav-item[data-sidebar-instance]'))
    .map(item => ({
      instance_id: item.dataset.sidebarInstance,
      section_key: item.dataset.sectionKey || '',
      section_label: item.dataset.sectionLabel || '',
      is_visible: item.dataset.visible === '1' ? 1 : 0,
      is_new: item.dataset.isNew === '1' ? 1 : 0
    }));

  const itemOrders = {};
  document.querySelectorAll('.sortable-list[data-table]').forEach((listEl) => {
    const tableName = listEl.dataset.table;
    if (!itemOrders[tableName]) {
      itemOrders[tableName] = Array.from(listEl.querySelectorAll('.sortable-row')).map(row => row.dataset.id);
    }
  });

  document.getElementById('formSectionsJson').value = JSON.stringify(sectionsPayload);
  document.getElementById('formItemOrdersJson').value = JSON.stringify(itemOrders);
  document.getElementById('formAdditionsJson').value = JSON.stringify(pendingState.additions);
  document.getElementById('formEditsJson').value = JSON.stringify(Object.values(pendingState.edits));
  document.getElementById('formDeletionsJson').value = JSON.stringify(pendingState.deletions);

  hasUnsavedChanges = false;
  setBadge('bg-warning-subtle text-warning border border-warning-subtle', '<i class="bi bi-arrow-repeat"></i> Saving...');
  form.submit();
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

const sidebarNav = document.getElementById('unifiedSidebarNav');
if (sidebarNav) {
  new Sortable(sidebarNav, {
    handle: '.sidebar-drag',
    animation: 170,
    onEnd: () => {
      syncCardsOrderWithSidebar();
      markUnsaved();
    }
  });
}

document.querySelectorAll('.sortable-list[data-table]').forEach((listEl) => {
  new Sortable(listEl, {
    handle: '.drag-handle',
    animation: 160,
    ghostClass: 'bg-light',
    onEnd: () => {
      markUnsaved();
    }
  });
});

window.addEventListener('beforeunload', (e) => {
  if (hasUnsavedChanges) {
    e.preventDefault();
    e.returnValue = '';
  }
});
</script>
</body>
</html>