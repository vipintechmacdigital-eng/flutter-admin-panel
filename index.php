<?php
require_once 'config.php';
requireAdmin();

$msg = '';
$error = '';

// 1. Update App Config & Popup
if (isset($_POST['save_config'])) {
    try {
        $stmt = $pdo->prepare("UPDATE app_config SET
            maintenance_mode = ?,
            maintenance_message = ?,
            min_app_version = ?,
            announcement_text = ?,
            popup_enabled = ?,
            popup_title = ?,
            popup_image_url = ?,
            popup_action_url = ?
            WHERE id = 1");
        $stmt->execute([
            isset($_POST['maintenance_mode']) ? 1 : 0,
            trim($_POST['maintenance_message'] ?? ''),
            trim($_POST['min_app_version'] ?? '1.0.0'),
            trim($_POST['announcement_text'] ?? ''),
            isset($_POST['popup_enabled']) ? 1 : 0,
            trim($_POST['popup_title'] ?? ''),
            trim($_POST['popup_image_url'] ?? ''),
            trim($_POST['popup_action_url'] ?? '')
        ]);
        $msg = "App configuration updated!";
    } catch (Throwable $e) {
        $error = "Failed to update settings.";
    }
}

// 2. Add Banner
if (isset($_POST['add_banner'])) {
    $title = trim($_POST['title'] ?? '');
    $imageUrl = trim($_POST['image_url'] ?? '');
    $redirectType = $_POST['redirect_type'] ?? 'collection';
    $redirectValue = trim($_POST['redirect_value'] ?? '');
    $sortOrder = (int)($_POST['sort_order'] ?? 0);

    if (!in_array($redirectType, ['collection', 'product', 'url'], true)) {
        $redirectType = 'collection';
    }

    if ($title !== '' && $imageUrl !== '' && $redirectValue !== '') {
        $stmt = $pdo->prepare("INSERT INTO banners (title, image_url, redirect_type, redirect_value, sort_order) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$title, $imageUrl, $redirectType, $redirectValue, $sortOrder]);
        $msg = "Banner added!";
    } else {
        $error = "Please fill all banner fields.";
    }
}

// 3. Delete Banner
if (isset($_GET['del_banner'])) {
    $stmt = $pdo->prepare("DELETE FROM banners WHERE id = ?");
    $stmt->execute([(int)$_GET['del_banner']]);
    header("Location: index.php");
    exit;
}

// 4. Add Curated Section
if (isset($_POST['add_curated'])) {
    $sectionTitle = trim($_POST['section_title'] ?? '');
    $collectionHandle = trim($_POST['shopify_collection_handle'] ?? '');
    $badgeText = trim($_POST['badge_text'] ?? 'Trending');
    $sortOrder = (int)($_POST['sort_order'] ?? 0);

    if ($sectionTitle !== '' && $collectionHandle !== '') {
        $stmt = $pdo->prepare("INSERT INTO curated_sections (section_title, shopify_collection_handle, badge_text, sort_order) VALUES (?, ?, ?, ?)");
        $stmt->execute([$sectionTitle, $collectionHandle, $badgeText, $sortOrder]);
        $msg = "Curated section added!";
    } else {
        $error = "Please enter section title and Shopify collection handle.";
    }
}

// 5. Delete Curated Section
if (isset($_GET['del_curated'])) {
    $stmt = $pdo->prepare("DELETE FROM curated_sections WHERE id = ?");
    $stmt->execute([(int)$_GET['del_curated']]);
    header("Location: index.php");
    exit;
}

$config = $pdo->query("SELECT * FROM app_config WHERE id = 1")->fetch() ?: [];
$banners = $pdo->query("SELECT * FROM banners ORDER BY sort_order ASC, id DESC")->fetchAll();
$curated = $pdo->query("SELECT * FROM curated_sections ORDER BY sort_order ASC, id DESC")->fetchAll();
$apiKeyParam = urlencode($_ENV['API_SECRET_KEY'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopify Flutter App Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark px-4">
    <span class="navbar-brand">Flutter App Admin Panel</span>
    <div>
        <a href="api.php?key=<?= htmlspecialchars($apiKeyParam) ?>" target="_blank" class="btn btn-outline-light btn-sm me-2">Test JSON API</a>
        <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
</nav>

<div class="container my-4">
    <?php if ($msg !== ''): ?>
        <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- SECTION 1: APP CONFIG & POPUPS -->
    <div class="card mb-4 shadow-sm">
        <div class="card-header fw-bold">1. App Controls, Announcement & Popup</div>
        <div class="card-body">
            <form method="POST" class="row g-3">
                <div class="col-md-4">
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" name="maintenance_mode" <?= !empty($config['maintenance_mode']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-bold text-danger">Enable Maintenance Mode</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Min App Version (Force Update)</label>
                    <input type="text" name="min_app_version" value="<?= htmlspecialchars($config['min_app_version'] ?? '1.0.0') ?>" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Top Announcement Bar Text</label>
                    <input type="text" name="announcement_text" value="<?= htmlspecialchars($config['announcement_text'] ?? '') ?>" class="form-control">
                </div>
                <div class="col-md-12">
                    <label class="form-label">Maintenance Message</label>
                    <input type="text" name="maintenance_message" value="<?= htmlspecialchars($config['maintenance_message'] ?? '') ?>" class="form-control">
                </div>
                <hr>
                <div class="col-md-3">
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" name="popup_enabled" <?= !empty($config['popup_enabled']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-bold">Show Offer Popup</label>
                    </div>
                </div>
                <div class="col-md-3">
                    <input type="text" name="popup_title" placeholder="Popup Title" value="<?= htmlspecialchars($config['popup_title'] ?? '') ?>" class="form-control">
                </div>
                <div class="col-md-3">
                    <input type="text" name="popup_image_url" placeholder="Popup Image URL" value="<?= htmlspecialchars($config['popup_image_url'] ?? '') ?>" class="form-control">
                </div>
                <div class="col-md-3">
                    <input type="text" name="popup_action_url" placeholder="Collection Handle / URL" value="<?= htmlspecialchars($config['popup_action_url'] ?? '') ?>" class="form-control">
                </div>
                <div class="col-12">
                    <button type="submit" name="save_config" class="btn btn-primary">Save App Settings</button>
                </div>
            </form>
        </div>
    </div>

    <!-- SECTION 2: HOME BANNERS -->
    <div class="card mb-4 shadow-sm">
        <div class="card-header fw-bold">2. Home Screen Banners</div>
        <div class="card-body">
            <form method="POST" class="row g-2 mb-3">
                <div class="col-md-3"><input type="text" name="title" placeholder="Banner Title" class="form-control" required></div>
                <div class="col-md-3"><input type="url" name="image_url" placeholder="Image URL (Shopify CDN)" class="form-control" required></div>
                <div class="col-md-2">
                    <select name="redirect_type" class="form-select">
                        <option value="collection">Collection</option>
                        <option value="product">Product</option>
                        <option value="url">Web URL</option>
                    </select>
                </div>
                <div class="col-md-2"><input type="text" name="redirect_value" placeholder="Handle / Slug" class="form-control" required></div>
                <div class="col-md-1"><input type="number" name="sort_order" value="0" class="form-control"></div>
                <div class="col-md-1"><button type="submit" name="add_banner" class="btn btn-success w-100">Add</button></div>
            </form>

            <table class="table table-bordered table-sm">
                <thead><tr><th>Order</th><th>Title</th><th>Preview</th><th>Target</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($banners as $b): ?>
                    <tr>
                        <td><?= (int)$b['sort_order'] ?></td>
                        <td><?= htmlspecialchars($b['title']) ?></td>
                        <td><img src="<?= htmlspecialchars($b['image_url']) ?>" height="40" alt="Banner"></td>
                        <td><?= htmlspecialchars($b['redirect_type']) ?>: <code><?= htmlspecialchars($b['redirect_value']) ?></code></td>
                        <td><a href="?del_banner=<?= (int)$b['id'] ?>" class="btn btn-danger btn-sm">Delete</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- SECTION 3: CURATED SHOPIFY COLLECTIONS -->
    <div class="card shadow-sm">
        <div class="card-header fw-bold">3. Curated Sections (Mapped to Shopify Storefront Collection Handles)</div>
        <div class="card-body">
            <form method="POST" class="row g-2 mb-3">
                <div class="col-md-4"><input type="text" name="section_title" placeholder="Section Title (e.g. Summer Deals)" class="form-control" required></div>
                <div class="col-md-3"><input type="text" name="shopify_collection_handle" placeholder="Shopify Collection Handle" class="form-control" required></div>
                <div class="col-md-2"><input type="text" name="badge_text" placeholder="Badge (e.g. HOT)" class="form-control"></div>
                <div class="col-md-1"><input type="number" name="sort_order" value="0" class="form-control"></div>
                <div class="col-md-2"><button type="submit" name="add_curated" class="btn btn-success w-100">Add Section</button></div>
            </form>

            <table class="table table-bordered table-sm">
                <thead><tr><th>Order</th><th>Title</th><th>Shopify Handle</th><th>Badge</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($curated as $c): ?>
                    <tr>
                        <td><?= (int)$c['sort_order'] ?></td>
                        <td><?= htmlspecialchars($c['section_title']) ?></td>
                        <td><code><?= htmlspecialchars($c['shopify_collection_handle']) ?></code></td>
                        <td><span class="badge bg-warning text-dark"><?= htmlspecialchars($c['badge_text']) ?></span></td>
                        <td><a href="?del_curated=<?= (int)$c['id'] ?>" class="btn btn-danger btn-sm">Delete</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>