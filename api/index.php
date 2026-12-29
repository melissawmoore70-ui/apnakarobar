<?php
// ==============================================================================
// APNA KAROBAR (اپنا کاروبار) - COMPLETE REST API & MYSQL AUTO-SYNC ENGINE
// Compatible with Hostinger / cPanel / Localhost PHP 7.4 - 8.3+
// ==============================================================================

ob_start();
error_reporting(0);
ini_set('display_errors', '0');
@ini_set('memory_limit', '512M');
@ini_set('max_execution_time', '180');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema_sync.php';

// Ensure CORS & JSON response headers are always emitted
if (!headers_sent()) {
    header("Access-Control-Allow-Origin: *");
    header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
    header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
    header("Content-Type: application/json; charset=UTF-8");
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$pdo = getDB();

// Automatically ensure all 17 tables and columns exist (cached to avoid slow DDL on every request)
$schemaFlag = __DIR__ . '/.schema_ready';
$reqAction = $_GET['action'] ?? $_POST['action'] ?? '';
if (!file_exists($schemaFlag) || $reqAction === 'migrate' || (time() - @filemtime($schemaFlag) > 86400)) {
    try {
        ensureCompleteDatabaseSchema($pdo);
        @file_put_contents($schemaFlag, date('Y-m-d H:i:s'));
    } catch (Throwable $e) {}
}

// Helper to get JSON input payload
function getJsonInput() {
    $raw = file_get_contents('php://input');
    if (!$raw) {
        $raw = file_get_contents('php_input');
    }
    return json_decode($raw, true) ?? [];
}

// Helper to reliably process and save base64 / uploaded image to assets/uploads/
function processAndPersistImage($imgInput, $prefix = 'img') {
    if (empty($imgInput) || !is_string($imgInput)) return '';
    $clean = trim($imgInput);
    if (!$clean) return '';

    // If already an absolute http/https URL, keep as-is
    if (strpos($clean, 'http://') === 0 || strpos($clean, 'https://') === 0) {
        return $clean;
    }

    // If already an assets/uploads path without leading slash
    if (strpos($clean, 'assets/uploads/') === 0 || strpos($clean, '/assets/uploads/') === 0) {
        return ltrim($clean, '/');
    }

    // If base64 data URI, decode and save to assets/uploads/ if filesystem is writable
    if (preg_match('/^data:image\/(\w+);base64,/', $clean, $matches)) {
        $ext = strtolower($matches[1]);
        if ($ext === 'jpeg') $ext = 'jpg';
        $data = substr($clean, strpos($clean, ',') + 1);
        $decoded = base64_decode($data);
        if ($decoded !== false && strlen($decoded) > 0) {
            $uploadsDir = dirname(__DIR__) . '/assets/uploads';
            if (!is_dir($uploadsDir)) {
                @mkdir($uploadsDir, 0777, true);
            }
            @chmod($uploadsDir, 0777);
            $fileName = $prefix . '_' . date('Ymd_His') . '_' . substr(md5(microtime(true) . rand(1000, 9999)), 0, 8) . '.' . $ext;
            $targetPath = $uploadsDir . '/' . $fileName;
            if (@file_put_contents($targetPath, $decoded) !== false) {
                @chmod($targetPath, 0644);
                // Return clean relative path without leading slash so it works across any subfolder
                return 'assets/uploads/' . $fileName;
            }
        }
    }

    // Return the clean data URL directly if saving to disk was not possible
    // Storing in MySQL LONGTEXT ensures 100% reliability and immediate rendering
    return $clean;
}

function syncFinancialRecordsForOrder($pdo, $ord) {
    if (!$pdo || empty($ord) || empty($ord['id'])) return;
    try {
        $oId = $ord['id'];
        $total = floatval($ord['total'] ?? 0);
        $createdAt = $ord['createdAt'] ?? date('Y-m-d H:i:s');
        $updatedAt = $ord['updatedAt'] ?? date('Y-m-d H:i:s');
        $shopName = $ord['shopName'] ?? '';
        $userName = $ord['userName'] ?? '';
        $shopPhone = $ord['shopPhone'] ?? '';
        $zoneId = $ord['zoneId'] ?? '';
        $zoneName = $ord['zoneName'] ?? '';
        $payMethod = strtolower($ord['paymentMethod'] ?? 'cash');
        $status = $ord['status'] ?? 'pending';

        $items = [];
        if (!empty($ord['items']) && is_array($ord['items'])) {
            $items = $ord['items'];
        } else {
            $itemStmt = $pdo->prepare("SELECT productId, productName, price, quantity, unit, image FROM order_items WHERE orderId = ?");
            $itemStmt->execute([$oId]);
            $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $totalItems = 0;
        $totalCost = 0;
        $costBreakdown = [];
        $prodRateStmt = $pdo->prepare("SELECT purchaseRate, costPrice, price FROM products WHERE id = ? LIMIT 1");

        foreach ($items as $it) {
            $qty = intval($it['quantity'] ?? ($it['qty'] ?? 1));
            $price = floatval($it['price'] ?? 0);
            $pId = $it['productId'] ?? ($it['id'] ?? '');
            $totalItems += $qty;

            $pRate = 0;
            if (!empty($pId)) {
                $prodRateStmt->execute([$pId]);
                $pRow = $prodRateStmt->fetch(PDO::FETCH_ASSOC);
                if ($pRow) {
                    $pRate = floatval($pRow['purchaseRate'] ?? ($pRow['costPrice'] ?? 0));
                }
            }
            if ($pRate <= 0) {
                $pRate = round($price * 0.7, 2);
            }
            $lineCost = round($pRate * $qty, 2);
            $totalCost += $lineCost;
            $costBreakdown[] = [
                'productId' => $pId,
                'productName' => $it['productName'] ?? ($it['name'] ?? ''),
                'qty' => $qty,
                'rate' => $pRate,
                'salePrice' => $price,
                'totalSale' => round($price * $qty, 2),
                'totalCost' => $lineCost,
                'profit' => round(($price * $qty) - $lineCost, 2)
            ];
        }

        $grossProfit = round($total - $totalCost, 2);
        $margin = ($total > 0) ? round(($grossProfit / $total) * 100, 2) : 0;

        // 1. Sales Table (سیلز)
        $saleStmt = $pdo->prepare("INSERT INTO sales (
            id, orderId, shopName, customerName, shopPhone, zoneId, zoneName, totalAmount, totalItems, paymentMethod, status, itemsDetail, saleDate, createdAt, updatedAt
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            shopName=VALUES(shopName), customerName=VALUES(customerName), shopPhone=VALUES(shopPhone),
            zoneId=VALUES(zoneId), zoneName=VALUES(zoneName), totalAmount=VALUES(totalAmount),
            totalItems=VALUES(totalItems), paymentMethod=VALUES(paymentMethod), status=VALUES(status),
            itemsDetail=VALUES(itemsDetail), updatedAt=VALUES(updatedAt)");
        $saleStmt->execute([
            'sale_' . $oId, $oId, $shopName, $userName, $shopPhone, $zoneId, $zoneName, $total, $totalItems, $payMethod, $status, json_encode($items, JSON_UNESCAPED_UNICODE), $createdAt, $createdAt, $updatedAt
        ]);

        // 2. Costs Table (لاگت)
        $costStmt = $pdo->prepare("INSERT INTO costs (
            id, orderId, shopName, salesAmount, totalCost, costBreakdown, costDate, createdAt, updatedAt
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            shopName=VALUES(shopName), salesAmount=VALUES(salesAmount), totalCost=VALUES(totalCost),
            costBreakdown=VALUES(costBreakdown), updatedAt=VALUES(updatedAt)");
        $costStmt->execute([
            'cost_' . $oId, $oId, $shopName, $total, $totalCost, json_encode($costBreakdown, JSON_UNESCAPED_UNICODE), $createdAt, $createdAt, $updatedAt
        ]);

        // 3. Gross Profits Table (مجموعی منافع)
        $gpStmt = $pdo->prepare("INSERT INTO gross_profits (
            id, orderId, shopName, salesAmount, costAmount, grossProfit, profitMargin, status, orderDate, createdAt, updatedAt
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            shopName=VALUES(shopName), salesAmount=VALUES(salesAmount), costAmount=VALUES(costAmount),
            grossProfit=VALUES(grossProfit), profitMargin=VALUES(profitMargin), status=VALUES(status),
            updatedAt=VALUES(updatedAt)");
        $gpStmt->execute([
            'gp_' . $oId, $oId, $shopName, $total, $totalCost, $grossProfit, $margin, $status, $createdAt, $createdAt, $updatedAt
        ]);

        // 4. Cash Collections Table (کیش کلیکشن)
        if ($payMethod === 'cash') {
            $colStatus = !empty($ord['paymentCleared']) ? 'cleared' : ($status === 'delivered' ? 'collected' : 'pending');
            $colStmt = $pdo->prepare("INSERT INTO cash_collections (
                id, orderId, orderNumber, shopName, customerName, shopPhone, deliveryBoyId, deliveryBoyName, zoneId, zoneName, amount, paymentMethod, status, paymentCleared, paymentClearedAt, notes, collectedAt, createdAt, updatedAt
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                shopName=VALUES(shopName), customerName=VALUES(customerName), shopPhone=VALUES(shopPhone),
                deliveryBoyId=VALUES(deliveryBoyId), deliveryBoyName=VALUES(deliveryBoyName),
                zoneId=VALUES(zoneId), zoneName=VALUES(zoneName), amount=VALUES(amount),
                status=VALUES(status), paymentCleared=VALUES(paymentCleared), paymentClearedAt=VALUES(paymentClearedAt),
                updatedAt=VALUES(updatedAt)");
            $colStmt->execute([
                'col_' . $oId, $oId, $oId, $shopName, $userName, $shopPhone,
                $ord['deliveryBoyId'] ?? '', $ord['deliveryBoyName'] ?? '',
                $zoneId, $zoneName, $total, 'cash', $colStatus,
                !empty($ord['paymentCleared']) ? 1 : 0, $ord['paymentClearedAt'] ?? null,
                $ord['cancelExplanation'] ?? '', $createdAt, $createdAt, $updatedAt
            ]);
        } else {
            $pdo->prepare("DELETE FROM cash_collections WHERE orderId = ?")->execute([$oId]);
        }
    } catch (Throwable $e) {
        error_log("syncFinancialRecordsForOrder error: " . $e->getMessage());
    }
}


// Parse requested action / endpoint
$jsonInput = getJsonInput();
$action = $_GET['action'] ?? $_POST['action'] ?? $_REQUEST['action'] ?? ($jsonInput['action'] ?? '');

if (empty($action)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = 'save';
    } else {
        $action = 'load';
    }
}

try {
    switch ($action) {

        // ==========================================================================
        // 0. HEALTH / DIAGNOSTIC CHECK (action=health or action=test or action=ping)
        // ==========================================================================
        case 'health':
        case 'test':
        case 'ping':
            $stmt = $pdo->query("SHOW TABLES");
            $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
            ob_clean();
            echo json_encode([
                "status" => "success",
                "message" => "Database connected and synced successfully!",
                "database" => DB_NAME,
                "user" => DB_USER,
                "host" => DB_HOST,
                "tables_count" => count($tables),
                "tables" => $tables,
                "server_time" => date('Y-m-d H:i:s')
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            exit();

        // ==========================================================================
        // UPLOAD IMAGE (action=upload_image)
        // ==========================================================================
        case 'upload_image':
            $rawImg = $jsonInput['image'] ?? ($_POST['image'] ?? '');
            if (empty($rawImg) && isset($_FILES['image']) && is_array($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $tmp = $_FILES['image']['tmp_name'];
                $content = @file_get_contents($tmp);
                if ($content !== false) {
                    $mime = @mime_content_type($tmp) ?: 'image/jpeg';
                    $rawImg = 'data:' . $mime . ';base64,' . base64_encode($content);
                }
            }
            if (!empty($rawImg)) {
                $path = processAndPersistImage($rawImg, 'img');
                if (!empty($path)) {
                    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
                        || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
                        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
                    $scheme = $isHttps ? 'https' : 'http';
                    $host = $_SERVER['HTTP_HOST'] ?? '';
                    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/api/index.php');
                    $rootPath = preg_replace('#/api/index\.php$#', '', $scriptName);
                    $rootPath = rtrim((string)$rootPath, '/');
                    $cleanRel = ltrim($path, '/');
                    $fullUrl = (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0 || strpos($path, 'data:') === 0)
                        ? $path
                        : ($scheme . '://' . $host . ($rootPath !== '' ? $rootPath : '') . '/' . $cleanRel);
                    ob_clean();
                    echo json_encode([
                        "status" => "success",
                        "url" => $fullUrl,
                        "path" => $cleanRel,
                        "relativeUrl" => $cleanRel
                    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Image processing failed"]);
            exit();

        // ==========================================================================
        // DELETE ITEM (action=delete_item&table=products&id=... or action=delete)
        // ==========================================================================
        case 'delete':
        case 'delete_item':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $rawTarget = '';
            if (!empty($_GET['table'])) $rawTarget = trim($_GET['table']);
            else if (!empty($_POST['table'])) $rawTarget = trim($_POST['table']);
            else if (!empty($_GET['type'])) $rawTarget = trim($_GET['type']);
            else if (!empty($_POST['type'])) $rawTarget = trim($_POST['type']);
            else if (!empty($data['table'])) $rawTarget = trim($data['table']);
            else if (!empty($data['type'])) $rawTarget = trim($data['type']);
            else if (!empty($_REQUEST['table'])) $rawTarget = trim($_REQUEST['table']);
            else if (!empty($_REQUEST['type'])) $rawTarget = trim($_REQUEST['type']);

            $id = '';
            if (!empty($_GET['id'])) $id = trim($_GET['id']);
            else if (!empty($_POST['id'])) $id = trim($_POST['id']);
            else if (!empty($data['id'])) $id = trim($data['id']);
            else if (!empty($_REQUEST['id'])) $id = trim($_REQUEST['id']);
            $id = trim(urldecode($id));

            if (!empty($rawTarget) && !empty($id)) {
                $tableMap = [
                    'product' => 'products',
                    'products' => 'products',
                    'category' => 'categories',
                    'categories' => 'categories',
                    'order' => 'orders',
                    'orders' => 'orders',
                    'user' => 'user_profiles',
                    'users' => 'user_profiles',
                    'user_profiles' => 'user_profiles',
                    'customer' => 'user_profiles',
                    'customers' => 'user_profiles',
                    'employee' => 'employees',
                    'employees' => 'employees',
                    'zone' => 'zones',
                    'zones' => 'zones',
                    'notification' => 'notifications',
                    'notifications' => 'notifications',
                    'transaction' => 'transactions',
                    'transactions' => 'transactions',
                    'purchase' => 'purchases',
                    'purchases' => 'purchases',
                    'return' => 'product_returns',
                    'returns' => 'product_returns',
                    'product_returns' => 'product_returns',
                    'demand' => 'demands',
                    'demands' => 'demands',
                    'supplier' => 'suppliers',
                    'suppliers' => 'suppliers',
                    'banner' => 'banners',
                    'banners' => 'banners',
                    'zone_cash_closing' => 'zone_cash_closings',
                    'zone_cash_closings' => 'zone_cash_closings',
                    'zonecashclosing' => 'zone_cash_closings',
                    'zonecashclosings' => 'zone_cash_closings',
                    'delivery' => 'deliveries',
                    'deliveries' => 'deliveries',
                    'cash_collection' => 'cash_collections',
                    'cash_collections' => 'cash_collections',
                    'cashcollections' => 'cash_collections',
                    'sale' => 'sales',
                    'sales' => 'sales',
                    'cost' => 'costs',
                    'costs' => 'costs',
                    'gross_profit' => 'gross_profits',
                    'gross_profits' => 'gross_profits'
                ];
                $table = $tableMap[strtolower(trim($rawTarget))] ?? null;
                if ($table) {
                    if ($table === 'purchases') {
                        $delStmt = $pdo->prepare("DELETE FROM `purchases` WHERE id = ? OR orderNumber = ?");
                        $delStmt->execute([$id, $id]);
                        try {
                            $pdo->prepare("DELETE FROM `transactions` WHERE id = ? OR id LIKE ?")->execute(["txn_pur_" . $id, "txn_pur_" . $id . "%"]);
                        } catch (Throwable $e) {}
                    } else if ($table === 'orders' || $table === 'cash_collections' || $table === 'sales' || $table === 'costs' || $table === 'gross_profits') {
                        $actualOrderId = $id;
                        if (strpos($id, 'col_') === 0 || strpos($id, 'sale_') === 0 || strpos($id, 'cost_') === 0 || strpos($id, 'gp_') === 0) {
                            $actualOrderId = substr($id, strpos($id, '_') + 1);
                        }
                        if ($table === 'cash_collections') {
                            $lk = $pdo->prepare("SELECT orderId FROM cash_collections WHERE id = ?");
                            $lk->execute([$id]);
                            $foundO = $lk->fetchColumn();
                            if ($foundO) $actualOrderId = $foundO;
                        } else if ($table === 'sales') {
                            $lk = $pdo->prepare("SELECT orderId FROM sales WHERE id = ?");
                            $lk->execute([$id]);
                            $foundO = $lk->fetchColumn();
                            if ($foundO) $actualOrderId = $foundO;
                        } else if ($table === 'costs') {
                            $lk = $pdo->prepare("SELECT orderId FROM costs WHERE id = ?");
                            $lk->execute([$id]);
                            $foundO = $lk->fetchColumn();
                            if ($foundO) $actualOrderId = $foundO;
                        } else if ($table === 'gross_profits') {
                            $lk = $pdo->prepare("SELECT orderId FROM gross_profits WHERE id = ?");
                            $lk->execute([$id]);
                            $foundO = $lk->fetchColumn();
                            if ($foundO) $actualOrderId = $foundO;
                        }
                        $pdo->prepare("DELETE FROM orders WHERE id = ?")->execute([$actualOrderId]);
                        $pdo->prepare("DELETE FROM order_items WHERE orderId = ?")->execute([$actualOrderId]);
                        $pdo->prepare("DELETE FROM cash_collections WHERE orderId = ? OR id = ?")->execute([$actualOrderId, $id]);
                        $pdo->prepare("DELETE FROM sales WHERE orderId = ? OR id = ?")->execute([$actualOrderId, $id]);
                        $pdo->prepare("DELETE FROM costs WHERE orderId = ? OR id = ?")->execute([$actualOrderId, $id]);
                        $pdo->prepare("DELETE FROM gross_profits WHERE orderId = ? OR id = ?")->execute([$actualOrderId, $id]);
                        $pdo->prepare("DELETE FROM deliveries WHERE orderId = ?")->execute([$actualOrderId]);
                    } else if ($table === 'zone_cash_closings') {
                        // Revert paymentCleared on linked orders if closing is deleted
                        try {
                            $selStmt = $pdo->prepare("SELECT orderIds FROM `zone_cash_closings` WHERE id = ?");
                            $selStmt->execute([$id]);
                            $zccRow = $selStmt->fetch(PDO::FETCH_ASSOC);
                            if ($zccRow && !empty($zccRow['orderIds'])) {
                                $orderIds = is_array($zccRow['orderIds']) ? $zccRow['orderIds'] : json_decode($zccRow['orderIds'], true);
                                if (!empty($orderIds) && is_array($orderIds)) {
                                    $inO = implode(',', array_fill(0, count($orderIds), '?'));
                                    $pdo->prepare("UPDATE orders SET paymentCleared = 0, paymentClearedAt = NULL WHERE id IN ($inO)")->execute($orderIds);
                                }
                            }
                        } catch (Throwable $e) {}

                        $delStmt = $pdo->prepare("DELETE FROM `zone_cash_closings` WHERE id = ?");
                        $delStmt->execute([$id]);
                        try {
                            $pdo->prepare("DELETE FROM `transactions` WHERE id = ? OR id LIKE ?")->execute(["txn_close_" . $id, "txn_close_" . $id . "%"]);
                        } catch (Throwable $e) {}
                    } else if ($table === 'deliveries') {
                        $delStmt = $pdo->prepare("DELETE FROM `deliveries` WHERE orderId = ?");
                        $delStmt->execute([$id]);
                    } else if ($table === 'suppliers') {
                        $delStmt = $pdo->prepare("DELETE FROM `suppliers` WHERE id = ? OR name = ?");
                        $delStmt->execute([$id, $id]);
                    } else if ($table === 'categories') {
                        $delStmt = $pdo->prepare("DELETE FROM `categories` WHERE id = ?");
                        $delStmt->execute([$id]);
                        try {
                            $pdo->prepare("UPDATE products SET categoryId = '', category = '' WHERE categoryId = ?")->execute([$id]);
                        } catch (Throwable $e) {}
                    } else if ($table === 'products') {
                        $delStmt = $pdo->prepare("DELETE FROM `products` WHERE id = ?");
                        $delStmt->execute([$id]);
                        try {
                            $pdo->prepare("DELETE FROM `demands` WHERE productId = ?")->execute([$id]);
                            $pdo->prepare("DELETE FROM `product_returns` WHERE productId = ?")->execute([$id]);
                        } catch (Throwable $e) {}
                    } else if ($table === 'zones') {
                        $delStmt = $pdo->prepare("DELETE FROM `zones` WHERE id = ?");
                        $delStmt->execute([$id]);
                        try {
                            $pdo->prepare("UPDATE employees SET zoneId = '', zoneName = '' WHERE zoneId = ?")->execute([$id]);
                            $pdo->prepare("UPDATE user_profiles SET zoneId = '', zoneName = '' WHERE zoneId = ?")->execute([$id]);
                        } catch (Throwable $e) {}
                    } else {
                        $delStmt = $pdo->prepare("DELETE FROM `$table` WHERE id = ?");
                        $delStmt->execute([$id]);
                    }

                    try {
                        $now = date('Y-m-d H:i:s');
                        $pdo->prepare("INSERT INTO deleted_items (id, type, deletedAt) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE deletedAt = ?")->execute([$id, $table, $now, $now]);
                    } catch (Throwable $e) {}

                    ob_clean();
                    echo json_encode([
                        "status" => "success",
                        "message" => "Deleted successfully from database",
                        "table" => $table,
                        "id" => $id
                    ], JSON_UNESCAPED_UNICODE);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Invalid table/type or id", "provided_target" => $rawTarget, "id" => $id]);
            exit();

        // ==========================================================================
        // SAVE SINGLE PRODUCT / ITEM (action=save_product or action=save_item)
        // ==========================================================================
        case 'save_product':
        case 'save_item':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $p = $data['product'] ?? $data;
            if (!empty($p['id']) && !empty($p['name'])) {
                try {
                    // Check for duplicate product by name: if product already exists with matching name, reuse its ID to prevent duplicate database rows
                    $chk = $pdo->prepare("SELECT id FROM products WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) LIMIT 1");
                    $chk->execute([$p['name']]);
                    $dupRow = $chk->fetch(PDO::FETCH_ASSOC);
                    if ($dupRow && !empty($dupRow['id'])) {
                        $p['id'] = $dupRow['id'];
                    }
                    // Remove from deleted_items if restoring/recreating
                    $pdo->prepare("DELETE FROM deleted_items WHERE id = ? AND (type = 'product' OR type = 'products')")->execute([$p['id']]);
                    $purRate = isset($p['purchaseRate']) ? (float)$p['purchaseRate'] : (float)($p['costPrice'] ?? 0);
                    $costPr = isset($p['costPrice']) ? (float)$p['costPrice'] : $purRate;
                    $salePr = isset($p['price']) ? (float)$p['price'] : (float)($p['wholesalePrice'] ?? 0);
                    $wsPr = isset($p['wholesalePrice']) ? (float)$p['wholesalePrice'] : $salePr;
                    $stockQty = isset($p['stock']) ? (int)$p['stock'] : 0;
                    
                    // Resolve Category ID and Category Name accurately
                    $catId = trim($p['categoryId'] ?? '');
                    $catName = trim($p['category'] ?? '');
                    if ($catId !== '' && $catName === '') {
                        $cStmt = $pdo->prepare("SELECT name FROM categories WHERE id = ? LIMIT 1");
                        $cStmt->execute([$catId]);
                        $cRow = $cStmt->fetch(PDO::FETCH_ASSOC);
                        if ($cRow && !empty($cRow['name'])) {
                            $catName = $cRow['name'];
                        }
                    } else if ($catName !== '' && $catId === '') {
                        $cStmt = $pdo->prepare("SELECT id FROM categories WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) LIMIT 1");
                        $cStmt->execute([$catName]);
                        $cRow = $cStmt->fetch(PDO::FETCH_ASSOC);
                        if ($cRow && !empty($cRow['id'])) {
                            $catId = $cRow['id'];
                        } else {
                            $catId = 'cat_' . substr(md5($catName), 0, 8);
                        }
                    }

                    // Automatically ensure category exists in categories table so it is permanently saved in the database
                    if ($catName !== '') {
                        $cIdToUse = $catId !== '' ? $catId : ('cat_' . substr(md5($catName), 0, 8));
                        try {
                            $pdo->prepare("INSERT INTO categories (id, name, createdAt) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE name=?")
                                ->execute([$cIdToUse, $catName, $catName]);
                        } catch (Throwable $eCat) {}
                    }

                    $existingImage = '';
                    try {
                        $imgCheck = $pdo->prepare("SELECT image FROM products WHERE id = ? LIMIT 1");
                        $imgCheck->execute([$p['id']]);
                        $existingImage = $imgCheck->fetchColumn() ?: '';
                    } catch (Throwable $eImg) {}

                    $newImg = isset($p['image']) ? trim((string)$p['image']) : '';
                    if ($newImg !== '') {
                        $finalImg = processAndPersistImage($newImg, 'prod');
                    } else {
                        $finalImg = $existingImage;
                    }

                    $now = date('Y-m-d H:i:s');
                    $created = !empty($p['createdAt']) ? $p['createdAt'] : $now;
                    $updated = !empty($p['updatedAt']) ? $p['updatedAt'] : $now;

                    try {
                        $prodStmt = $pdo->prepare("INSERT INTO products (id, name, brand, categoryId, category, price, wholesalePrice, purchaseRate, costPrice, stock, unit, image, `limit`, packingSize, createdAt, updatedAt)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE name=?, brand=?, categoryId=?, category=?, price=?, wholesalePrice=?, purchaseRate=?, costPrice=?, stock=?, unit=?, image=?, `limit`=?, packingSize=?, updatedAt=?");
                        $prodStmt->execute([
                            $p['id'], $p['name'], $p['brand'] ?? '', $catId, $catName,
                            $salePr, $wsPr, $purRate, $costPr, $stockQty, $p['unit'] ?? 'پیکٹ', $finalImg, $p['limit'] ?? null, $p['packingSize'] ?? null, $created, $updated,
                            $p['name'], $p['brand'] ?? '', $catId, $catName,
                            $salePr, $wsPr, $purRate, $costPr, $stockQty, $p['unit'] ?? 'پیکٹ', $finalImg, $p['limit'] ?? null, $p['packingSize'] ?? null, $updated
                        ]);
                    } catch (Throwable $eCol) {
                        $prodStmt = $pdo->prepare("INSERT INTO products (id, name, brand, categoryId, category, price, wholesalePrice, purchaseRate, costPrice, stock, unit, image, `limit`, packingSize, createdAt)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE name=?, brand=?, categoryId=?, category=?, price=?, wholesalePrice=?, purchaseRate=?, costPrice=?, stock=?, unit=?, image=?, `limit`=?, packingSize=?");
                        $prodStmt->execute([
                            $p['id'], $p['name'], $p['brand'] ?? '', $catId, $catName,
                            $salePr, $wsPr, $purRate, $costPr, $stockQty, $p['unit'] ?? 'پیکٹ', $finalImg, $p['limit'] ?? null, $p['packingSize'] ?? null, $created,
                            $p['name'], $p['brand'] ?? '', $catId, $catName,
                            $salePr, $wsPr, $purRate, $costPr, $stockQty, $p['unit'] ?? 'پیکٹ', $finalImg, $p['limit'] ?? null, $p['packingSize'] ?? null
                        ]);
                    }
                    ob_clean();
                    echo json_encode(["status" => "success", "message" => "Product saved successfully", "productId" => $p['id'], "categoryId" => $catId, "category" => $catName], JSON_UNESCAPED_UNICODE);
                    exit();
                } catch (Throwable $e) {
                    ob_clean();
                    echo json_encode(["status" => "error", "message" => "Failed to save product: " . $e->getMessage()], JSON_UNESCAPED_UNICODE);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Invalid product data"]);
            exit();
        // ==========================================================================
        // SAVE SINGLE CATEGORY (action=save_category)
        // ==========================================================================
        case 'save_category':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $c = $data['category'] ?? $data;
            if (!empty($c['id']) && !empty($c['name'])) {
                try {
                    $pdo->prepare("DELETE FROM deleted_items WHERE id = ? AND (type = 'category' OR type = 'categories')")->execute([$c['id']]);
                    $now = $c['createdAt'] ?? date('Y-m-d H:i:s');
                    $catStmt = $pdo->prepare("INSERT INTO categories (id, name, image, createdAt) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE name=?, image=?");
                    $catStmt->execute([$c['id'], $c['name'], $c['image'] ?? '', $now, $c['name'], $c['image'] ?? '']);
                    ob_clean();
                    echo json_encode(["status" => "success", "message" => "Category saved successfully", "categoryId" => $c['id']], JSON_UNESCAPED_UNICODE);
                    exit();
                } catch (Throwable $e) {
                    ob_clean();
                    echo json_encode(["status" => "error", "message" => "Failed to save category: " . $e->getMessage()], JSON_UNESCAPED_UNICODE);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Invalid category data"]);
            exit();

        // ==========================================================================
        // SAVE / UPDATE SINGLE ORDER (action=save_order)
        // ==========================================================================
        case 'save_order':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $ord = isset($data['order']) ? $data['order'] : $data;
            if (!empty($ord) && !empty($ord['id'])) {
                try {
                    $pdo->prepare("DELETE FROM deleted_items WHERE id = ? AND (type = 'order' OR type = 'orders')")->execute([$ord['id']]);
                    $now = $ord['createdAt'] ?? date('Y-m-d H:i:s');
                    $upd = $ord['updatedAt'] ?? date('Y-m-d H:i:s');
                    $dbId = $ord['deliveryBoyId'] ?? '';
                    $dbName = $ord['deliveryBoyName'] ?? '';

                    $ordStmt = $pdo->prepare("INSERT INTO orders (
                        id, total, status, shopName, shopAddress, shopPhone, createdAt, updatedAt, userId, userName, cnic, paymentMethod, paymentImage, deliveryPaymentImage, cancelExplanation, paymentCleared, paymentClearedAt
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE total=?, status=?, shopName=?, shopAddress=?, shopPhone=?, updatedAt=?, paymentMethod=?, paymentImage=?, deliveryPaymentImage=?, cancelExplanation=?, paymentCleared=?, paymentClearedAt=?");

                    $ordStmt->execute([
                        $ord['id'], $ord['total'] ?? 0, $ord['status'] ?? 'pending', $ord['shopName'] ?? '', $ord['shopAddress'] ?? '', $ord['shopPhone'] ?? '', $now, $upd, $ord['userId'] ?? 'guest', $ord['userName'] ?? '', $ord['cnic'] ?? '', $ord['paymentMethod'] ?? 'cash', $ord['paymentImage'] ?? '', $ord['deliveryPaymentImage'] ?? '', $ord['cancelExplanation'] ?? null, !empty($ord['paymentCleared'])?1:0, $ord['paymentClearedAt'] ?? null,
                        $ord['total'] ?? 0, $ord['status'] ?? 'pending', $ord['shopName'] ?? '', $ord['shopAddress'] ?? '', $ord['shopPhone'] ?? '', $upd, $ord['paymentMethod'] ?? 'cash', $ord['paymentImage'] ?? '', $ord['deliveryPaymentImage'] ?? '', $ord['cancelExplanation'] ?? null, !empty($ord['paymentCleared'])?1:0, $ord['paymentClearedAt'] ?? null
                    ]);

                    if (isset($ord['items']) && is_array($ord['items'])) {
                        $delItemStmt = $pdo->prepare("DELETE FROM order_items WHERE orderId = ?");
                        $delItemStmt->execute([$ord['id']]);
                        $itemStmt = $pdo->prepare("INSERT INTO order_items (orderId, productId, productName, price, quantity, unit, image) VALUES (?, ?, ?, ?, ?, ?, ?)");
                        foreach ($ord['items'] as $it) {
                            $itemStmt->execute([
                                $ord['id'],
                                $it['productId'] ?? ($it['id'] ?? ''),
                                $it['productName'] ?? ($it['name'] ?? ''),
                                $it['price'] ?? 0,
                                $it['quantity'] ?? ($it['qty'] ?? 1),
                                $it['unit'] ?? 'پیکٹ',
                                $it['image'] ?? ''
                            ]);
                        }
                    }

                    if (!empty($dbId)) {
                        $delivStmt = $pdo->prepare("INSERT INTO deliveries (orderId, deliveryBoyId, deliveryBoyName, status, assignedAt)
                            VALUES (?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE deliveryBoyId=?, deliveryBoyName=?, status=?");
                        $delivStmt->execute([
                            $ord['id'], $dbId, $dbName, $ord['status'] ?? 'pending', $now,
                            $dbId, $dbName, $ord['status'] ?? 'pending'
                        ]);
                    }

                    // Auto sync to cash_collections, sales, costs, gross_profits
                    syncFinancialRecordsForOrder($pdo, $ord);

                    ob_clean();
                    echo json_encode(["status" => "success", "message" => "Order saved successfully", "orderId" => $ord['id']], JSON_UNESCAPED_UNICODE);
                    exit();
                } catch (Throwable $e) {
                    ob_clean();
                    echo json_encode(["status" => "error", "message" => "Failed to save order: " . $e->getMessage()], JSON_UNESCAPED_UNICODE);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Invalid order data"]);
            exit();

        // ==========================================================================
        // SAVE SINGLE ZONE (action=save_zone)
        // ==========================================================================
        case 'save_zone':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $z = $data['zone'] ?? $data;
            if (!empty($z['id']) && !empty($z['name'])) {
                try {
                    $pdo->prepare("DELETE FROM deleted_items WHERE (id = ? OR id = ?) AND (type = 'zone' OR type = 'zones')")->execute([$z['id'], $z['name']]);
                    $zStmt = $pdo->prepare("INSERT INTO zones (id, name, area, deliveryBoyId, deliveryBoyName, lat, lng, radius)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE name=?, area=?, deliveryBoyId=?, deliveryBoyName=?, lat=?, lng=?, radius=?");
                    $zStmt->execute([
                        $z['id'], $z['name'], $z['area'] ?? '', $z['deliveryBoyId'] ?? '', $z['deliveryBoyName'] ?? '', $z['lat'] ?? null, $z['lng'] ?? null, $z['radius'] ?? 5.0,
                        $z['name'], $z['area'] ?? '', $z['deliveryBoyId'] ?? '', $z['deliveryBoyName'] ?? '', $z['lat'] ?? null, $z['lng'] ?? null, $z['radius'] ?? 5.0
                    ]);
                    ob_clean();
                    echo json_encode(["status" => "success", "message" => "Zone saved successfully", "zoneId" => $z['id']], JSON_UNESCAPED_UNICODE);
                    exit();
                } catch (Throwable $e) {
                    ob_clean();
                    echo json_encode(["status" => "error", "message" => "Failed to save zone: " . $e->getMessage()], JSON_UNESCAPED_UNICODE);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Invalid zone data"]);
            exit();

        // ==========================================================================
        // SAVE SINGLE EMPLOYEE (action=save_employee)
        // ==========================================================================
        case 'save_employee':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $e = $data['employee'] ?? $data;
            if (!empty($e['id']) && !empty($e['name'])) {
                try {
                    $pdo->prepare("DELETE FROM deleted_items WHERE id = ? AND (type = 'employee' OR type = 'employees')")->execute([$e['id']]);
                    $now = $e['createdAt'] ?? date('Y-m-d H:i:s');
                    $acc = $e['access'] ?? [];
                    $eStmt = $pdo->prepare("INSERT INTO employees (
                        id, name, phone, password, role, zoneId, zoneName,
                        access_dashboard, access_products, access_categories, access_orders, access_stock,
                        access_finance, access_stockmgr, access_zones, access_employees, access_demands,
                        access_notifications, access_users, access_backup, access_delivery, createdAt
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE name=?, phone=?, password=?, role=?, zoneId=?, zoneName=?,
                        access_dashboard=?, access_products=?, access_categories=?, access_orders=?, access_stock=?,
                        access_finance=?, access_stockmgr=?, access_zones=?, access_employees=?, access_demands=?,
                        access_notifications=?, access_users=?, access_backup=?, access_delivery=?");
                    $params = [
                        $e['id'], $e['name'], $e['phone'] ?? '', $e['password'] ?? '', $e['role'] ?? 'delivery', $e['zoneId'] ?? '', $e['zoneName'] ?? '',
                        !empty($acc['dashboard'])?1:0, !empty($acc['products'])?1:0, !empty($acc['categories'])?1:0, !empty($acc['orders'])?1:0, !empty($acc['stock'])?1:0,
                        !empty($acc['finance'])?1:0, !empty($acc['stockmgr'])?1:0, !empty($acc['zones'])?1:0, !empty($acc['employees'])?1:0, !empty($acc['demands'])?1:0,
                        !empty($acc['notifications'])?1:0, !empty($acc['users'])?1:0, !empty($acc['backup'])?1:0, !empty($acc['delivery'])?1:0, $now,
                        $e['name'], $e['phone'] ?? '', $e['password'] ?? '', $e['role'] ?? 'delivery', $e['zoneId'] ?? '', $e['zoneName'] ?? '',
                        !empty($acc['dashboard'])?1:0, !empty($acc['products'])?1:0, !empty($acc['categories'])?1:0, !empty($acc['orders'])?1:0, !empty($acc['stock'])?1:0,
                        !empty($acc['finance'])?1:0, !empty($acc['stockmgr'])?1:0, !empty($acc['zones'])?1:0, !empty($acc['employees'])?1:0, !empty($acc['demands'])?1:0,
                        !empty($acc['notifications'])?1:0, !empty($acc['users'])?1:0, !empty($acc['backup'])?1:0, !empty($acc['delivery'])?1:0
                    ];
                    $eStmt->execute($params);
                    ob_clean();
                    echo json_encode(["status" => "success", "message" => "Employee saved successfully", "employeeId" => $e['id']], JSON_UNESCAPED_UNICODE);
                    exit();
                } catch (Throwable $e) {
                    ob_clean();
                    echo json_encode(["status" => "error", "message" => "Failed to save employee: " . $e->getMessage()], JSON_UNESCAPED_UNICODE);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Invalid employee data"]);
            exit();

        // ==========================================================================
        // SAVE SINGLE NOTIFICATION (action=save_notification)
        // ==========================================================================
        case 'save_notification':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $n = $data['notification'] ?? $data;
            if (!empty($n['id']) && !empty($n['message'])) {
                try {
                    $pdo->prepare("DELETE FROM deleted_items WHERE id = ? AND (type = 'notification' OR type = 'notifications')")->execute([$n['id']]);
                    $now = $n['createdAt'] ?? date('Y-m-d H:i:s');
                    $nStmt = $pdo->prepare("INSERT INTO notifications (id, title, message, image, buttonText, showOnHome, isActive, createdAt)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE title=?, message=?, image=?, buttonText=?, showOnHome=?, isActive=?");
                    $nStmt->execute([
                        $n['id'], $n['title'] ?? '', $n['message'], $n['image'] ?? '', $n['buttonText'] ?? 'ٹھیک ہے', !empty($n['showOnHome'])?1:0, !empty($n['isActive'])?1:0, $now,
                        $n['title'] ?? '', $n['message'], $n['image'] ?? '', $n['buttonText'] ?? 'ٹھیک ہے', !empty($n['showOnHome'])?1:0, !empty($n['isActive'])?1:0
                    ]);
                    ob_clean();
                    echo json_encode(["status" => "success", "message" => "Notification saved successfully", "notificationId" => $n['id']], JSON_UNESCAPED_UNICODE);
                    exit();
                } catch (Throwable $e) {
                    ob_clean();
                    echo json_encode(["status" => "error", "message" => "Failed to save notification: " . $e->getMessage()], JSON_UNESCAPED_UNICODE);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Invalid notification data"]);
            exit();

        // ==========================================================================
        // SAVE SINGLE DEMAND (action=save_demand)
        // ==========================================================================
        case 'save_demand':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $dId = !empty($data['id']) ? $data['id'] : ('dem_' . round(microtime(true) * 1000));
            $productId = $data['productId'] ?? '';
            $productName = $data['productName'] ?? '';
            $userName = $data['userName'] ?? '';
            $userPhone = $data['userPhone'] ?? '';
            $createdAt = $data['createdAt'] ?? date('c');

            if (!empty($productId)) {
                $demStmt = $pdo->prepare("INSERT INTO demands (id, productId, productName, userName, userPhone, createdAt)
                    VALUES (?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE productName=?, userName=?, userPhone=?, createdAt=?");
                $demStmt->execute([
                    $dId, $productId, $productName, $userName, $userPhone, $createdAt,
                    $productName, $userName, $userPhone, $createdAt
                ]);
                ob_clean();
                echo json_encode([
                    "status" => "success",
                    "message" => "Demand saved successfully",
                    "id" => $dId
                ], JSON_UNESCAPED_UNICODE);
                exit();
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Missing productId"]);
            exit();

        // ==========================================================================
        // SAVE CUSTOMER / USER PROFILE (action=save_customer / action=save_user)
        // ==========================================================================
        case 'save_customer':
        case 'save_user':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $u = isset($data['user']) ? $data['user'] : (isset($data['customer']) ? $data['customer'] : $data);
            if (!empty($u) && (!empty($u['id']) || !empty($u['whatsapp']))) {
                try {
                    $rawPhone = preg_replace('/[^0-9]/', '', $u['whatsapp'] ?? '');
                    $uId = !empty($u['id']) ? $u['id'] : ($rawPhone ? ('user_' . $rawPhone) : ('user_' . round(microtime(true) * 1000)));
                    $uName = trim($u['name'] ?? '');
                    $uWhatsapp = trim($u['whatsapp'] ?? '');
                    $uShopName = trim($u['shopName'] ?? '');
                    $uShopAddress = trim($u['shopAddress'] ?? ($u['address'] ?? $uShopName));
                    $uCnic = trim($u['cnic'] ?? '');
                    $uPassword = trim($u['password'] ?? ($u['pin'] ?? ''));
                    $lat = isset($u['location']['lat']) ? $u['location']['lat'] : ($u['lat'] ?? null);
                    $lng = isset($u['location']['lng']) ? $u['location']['lng'] : ($u['lng'] ?? null);
                    $zoneId = $u['zoneId'] ?? '';
                    $zoneName = $u['zoneName'] ?? '';
                    $now = $u['createdAt'] ?? date('Y-m-d H:i:s');

                    $uStmt = $pdo->prepare("INSERT INTO user_profiles (id, name, whatsapp, shopName, shopAddress, cnic, password, createdAt, lat, lng, zoneId, zoneName)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE name=?, whatsapp=?, shopName=?, shopAddress=?, cnic=?, password=?, lat=?, lng=?, zoneId=?, zoneName=?");
                    $uStmt->execute([
                        $uId, $uName, $uWhatsapp, $uShopName, $uShopAddress, $uCnic, $uPassword, $now, $lat, $lng, $zoneId, $zoneName,
                        $uName, $uWhatsapp, $uShopName, $uShopAddress, $uCnic, $uPassword, $lat, $lng, $zoneId, $zoneName
                    ]);

                    ob_clean();
                    echo json_encode([
                        "status" => "success",
                        "message" => "Customer profile saved successfully",
                        "user" => [
                            "id" => $uId,
                            "name" => $uName,
                            "whatsapp" => $uWhatsapp,
                            "shopName" => $uShopName,
                            "shopAddress" => $uShopAddress,
                            "cnic" => $uCnic,
                            "zoneId" => $zoneId,
                            "zoneName" => $zoneName,
                            "createdAt" => $now,
                            "location" => ($lat !== null && $lng !== null) ? ["lat" => (float)$lat, "lng" => (float)$lng] : null
                        ]
                    ], JSON_UNESCAPED_UNICODE);
                    exit();
                } catch (Throwable $e) {
                    ob_clean();
                    echo json_encode(["status" => "error", "message" => "Database error: " . $e->getMessage()], JSON_UNESCAPED_UNICODE);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Invalid customer data"]);
            exit();

        // ==========================================================================
        // VERIFY / CHECK CUSTOMER IN BACKEND DATABASE (action=verify_customer / action=check_customer)
        // ==========================================================================
        case 'verify_customer':
        case 'check_customer':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $id = trim($_REQUEST['id'] ?? ($data['id'] ?? ''));
            $whatsapp = trim($_REQUEST['whatsapp'] ?? ($_REQUEST['phone'] ?? ($data['whatsapp'] ?? ($data['phone'] ?? ''))));
            $cnic = trim($_REQUEST['cnic'] ?? ($data['cnic'] ?? ''));

            $cleanPhone = preg_replace('/[^0-9]/', '', $whatsapp);
            $cleanCnic = preg_replace('/[^0-9]/', '', $cnic);

            $found = null;
            if (!empty($id)) {
                $vStmt = $pdo->prepare("SELECT * FROM user_profiles WHERE id = ? LIMIT 1");
                $vStmt->execute([$id]);
                $found = $vStmt->fetch();
            }

            if (!$found && !empty($cleanPhone)) {
                // Check exact phone or stripped phone
                $vStmt = $pdo->prepare("SELECT * FROM user_profiles WHERE whatsapp = ? OR REPLACE(REPLACE(REPLACE(whatsapp, '-', ''), ' ', ''), '+', '') = ? OR whatsapp LIKE ? LIMIT 1");
                $vStmt->execute([$whatsapp, $cleanPhone, "%$cleanPhone%"]);
                $found = $vStmt->fetch();
            }

            if (!$found && !empty($cleanCnic)) {
                $vStmt = $pdo->prepare("SELECT * FROM user_profiles WHERE cnic = ? OR REPLACE(cnic, '-', '') = ? LIMIT 1");
                $vStmt->execute([$cnic, $cleanCnic]);
                $found = $vStmt->fetch();
            }

            ob_clean();
            if ($found) {
                if (isset($found['lat']) && $found['lat'] !== null && isset($found['lng']) && $found['lng'] !== null) {
                    $found['location'] = ['lat' => (float)$found['lat'], 'lng' => (float)$found['lng']];
                }
                echo json_encode([
                    "status" => "success",
                    "exists" => true,
                    "user" => $found
                ], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode([
                    "status" => "not_found",
                    "exists" => false,
                    "message" => "Customer details not found in backend database"
                ], JSON_UNESCAPED_UNICODE);
            }
            exit();

        // ==========================================================================
        // SAVE PURCHASES (action=save_purchase)
        // ==========================================================================
        case 'save_purchase':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $purchasesList = [];
            if (isset($data['purchases']) && is_array($data['purchases'])) {
                $purchasesList = $data['purchases'];
            } else if (isset($data['purchase']) && is_array($data['purchase'])) {
                $purchasesList = [$data['purchase']];
            } else if (!empty($data['productId'])) {
                $purchasesList = [$data];
            }

            if (!empty($purchasesList)) {
                try {
                    try {
                        $purStmt = $pdo->prepare("INSERT INTO purchases (id, productId, productName, qty, unit, rate, total, orderNumber, supplier, image, categoryId, category, saleRate, createdAt)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE productName=?, qty=?, unit=?, rate=?, total=?, orderNumber=?, supplier=?, image=?, categoryId=?, category=?, saleRate=?");
                    } catch (Throwable $eColPur) {
                        $purStmt = $pdo->prepare("INSERT INTO purchases (id, productId, productName, qty, unit, rate, total, orderNumber, supplier, createdAt)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE productName=?, qty=?, unit=?, rate=?, total=?, orderNumber=?, supplier=?");
                    }
                    
                    $txStmt = $pdo->prepare("INSERT INTO transactions (id, type, description, category, amount, data, createdAt)
                        VALUES (?, 'purchase', ?, 'اسٹاک خریداری', ?, ?, ?)
                        ON DUPLICATE KEY UPDATE description=?, amount=?, data=?");

                    $savedCount = 0;
                    foreach ($purchasesList as $idx => $pur) {
                        if (!empty($pur['id']) && !empty($pur['productId'])) {
                            $now = $pur['createdAt'] ?? date('Y-m-d H:i:s');
                            $purImage = processAndPersistImage($pur['image'] ?? '', 'pur');
                            $purCatId = trim($pur['categoryId'] ?? '');
                            $purCatName = trim($pur['category'] ?? '');
                            $purSaleRate = (float)($pur['saleRate'] ?? ($pur['wholesalePrice'] ?? ($pur['price'] ?? 0)));

                            try {
                                $purStmt->execute([
                                    $pur['id'], $pur['productId'], $pur['productName'] ?? '', $pur['qty'] ?? 0, $pur['unit'] ?? 'پیکٹ', $pur['rate'] ?? 0, $pur['total'] ?? 0, $pur['orderNumber'] ?? '', $pur['supplier'] ?? '', $purImage, $purCatId, $purCatName, $purSaleRate, $now,
                                    $pur['productName'] ?? '', $pur['qty'] ?? 0, $pur['unit'] ?? 'پیکٹ', $pur['rate'] ?? 0, $pur['total'] ?? 0, $pur['orderNumber'] ?? '', $pur['supplier'] ?? '', $purImage, $purCatId, $purCatName, $purSaleRate
                                ]);
                            } catch (Throwable $ePurEx) {
                                // Fallback without new columns if table has not been altered yet
                                $fallbackStmt = $pdo->prepare("INSERT INTO purchases (id, productId, productName, qty, unit, rate, total, orderNumber, supplier, createdAt)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                                    ON DUPLICATE KEY UPDATE productName=?, qty=?, unit=?, rate=?, total=?, orderNumber=?, supplier=?");
                                $fallbackStmt->execute([
                                    $pur['id'], $pur['productId'], $pur['productName'] ?? '', $pur['qty'] ?? 0, $pur['unit'] ?? 'پیکٹ', $pur['rate'] ?? 0, $pur['total'] ?? 0, $pur['orderNumber'] ?? '', $pur['supplier'] ?? '', $now,
                                    $pur['productName'] ?? '', $pur['qty'] ?? 0, $pur['unit'] ?? 'پیکٹ', $pur['rate'] ?? 0, $pur['total'] ?? 0, $pur['orderNumber'] ?? '', $pur['supplier'] ?? ''
                                ]);
                            }
                            $savedCount++;

                            // Record purchase transaction
                            $txId = "txn_pur_" . $pur['id'] . "_" . $idx;
                            $desc = "خریداری " . ($pur['productName'] ?? '') . " (" . ($pur['qty'] ?? 0) . " " . ($pur['unit'] ?? 'پیکٹ') . ")";
                            $txData = json_encode([
                                "productName" => $pur['productName'] ?? '',
                                "qty" => $pur['qty'] ?? 0,
                                "rate" => $pur['rate'] ?? 0,
                                "total" => $pur['total'] ?? 0,
                                "supplier" => $pur['supplier'] ?? '',
                                "image" => $purImage
                            ], JSON_UNESCAPED_UNICODE);
                            $txStmt->execute([
                                $txId, $desc, $pur['total'] ?? 0, $txData, $now,
                                $desc, $pur['total'] ?? 0, $txData
                            ]);

                            // 1. Immediately update products table stock, purchaseRate, saleRate, category, and image in MySQL
                            if (!empty($pur['productId'])) {
                                try {
                                    $pQty = (int)($pur['qty'] ?? 0);
                                    $pRate = (float)($pur['rate'] ?? 0);
                                    $pSaleRate = $purSaleRate;
                                    $pCatId = $purCatId;
                                    $pCatName = $purCatName;

                                    // Auto-upsert category in categories table if provided
                                    if ($pCatName !== '') {
                                        $cIdToUse = $pCatId !== '' ? $pCatId : ('cat_' . substr(md5($pCatName), 0, 8));
                                        try {
                                            $pdo->prepare("INSERT INTO categories (id, name, createdAt) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE name=?")
                                                ->execute([$cIdToUse, $pCatName, $pCatName]);
                                        } catch (Throwable $eCat) {}
                                    }

                                    $fields = ["stock = stock + ?"];
                                    $params = [$pQty];

                                    if ($pRate > 0) {
                                        $fields[] = "purchaseRate = ?";
                                        $params[] = $pRate;
                                        $fields[] = "costPrice = ?";
                                        $params[] = $pRate;
                                    }
                                    if ($pSaleRate > 0) {
                                        $fields[] = "price = ?";
                                        $params[] = $pSaleRate;
                                        $fields[] = "wholesalePrice = ?";
                                        $params[] = $pSaleRate;
                                    }
                                    if ($pCatId !== '') {
                                        $fields[] = "categoryId = ?";
                                        $params[] = $pCatId;
                                    }
                                    if ($pCatName !== '') {
                                        $fields[] = "category = ?";
                                        $params[] = $pCatName;
                                    }
                                    if (!empty($purImage)) {
                                        $fields[] = "image = ?";
                                        $params[] = $purImage;
                                    }
                                    $fields[] = "updatedAt = ?";
                                    $params[] = $now;

                                    $params[] = $pur['productId'];
                                    $sql = "UPDATE products SET " . implode(", ", $fields) . " WHERE id = ?";
                                    $stkStmt = $pdo->prepare($sql);
                                    $stkStmt->execute($params);
                                } catch (Throwable $e) {}
                            }

                            // 2. Automatically register new supplier in suppliers table if not already present and not blacklisted/deleted
                            if (!empty($pur['supplier']) && trim($pur['supplier']) !== 'عام سپلیئر') {
                                try {
                                    $supName = trim($pur['supplier']);
                                    $supCheck = $pdo->prepare("SELECT id FROM suppliers WHERE name = ? LIMIT 1");
                                    $supCheck->execute([$supName]);
                                    $delCheck = $pdo->prepare("SELECT id FROM deleted_items WHERE (id = ? OR id = ?) AND (type = 'suppliers' OR type = 'supplier') LIMIT 1");
                                    $delCheck->execute([$supName, 'sup_' . $supName]);
                                    if (!$supCheck->fetch() && !$delCheck->fetch()) {
                                        $newSupId = 'sup_' . round(microtime(true) * 1000) . '_' . substr(md5($supName), 0, 4);
                                        $pdo->prepare("INSERT INTO suppliers (id, name, phone, address, createdAt) VALUES (?, ?, '', '', ?) ON DUPLICATE KEY UPDATE name=?")
                                            ->execute([$newSupId, $supName, $now, $supName]);
                                    }
                                } catch (Throwable $e) {}
                            }
                        }
                    }

                    ob_clean();
                    echo json_encode(["status" => "success", "message" => "Purchases recorded permanently in ledger and stock updated", "count" => $savedCount], JSON_UNESCAPED_UNICODE);
                    exit();
                } catch (Throwable $e) {
                    ob_clean();
                    echo json_encode(["status" => "error", "message" => "Failed to save purchases: " . $e->getMessage()]);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "No purchase data provided"]);
            exit();

        // ==========================================================================
        // SAVE SINGLE SUPPLIER (action=save_supplier)
        // ==========================================================================
        case 'save_supplier':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $s = $data['supplier'] ?? $data;
            if (!empty($s['id']) && !empty($s['name'])) {
                try {
                    $pdo->prepare("DELETE FROM deleted_items WHERE id = ? AND (type = 'suppliers' OR type = 'supplier')")->execute([$s['id']]);
                    $now = $s['createdAt'] ?? date('Y-m-d H:i:s');
                    $supStmt = $pdo->prepare("INSERT INTO suppliers (id, name, phone, address, createdAt)
                        VALUES (?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE name=?, phone=?, address=?");
                    $supStmt->execute([
                        $s['id'], trim($s['name']), trim($s['phone'] ?? ''), trim($s['address'] ?? ''), $now,
                        trim($s['name']), trim($s['phone'] ?? ''), trim($s['address'] ?? '')
                    ]);
                    ob_clean();
                    echo json_encode(["status" => "success", "message" => "Supplier saved successfully", "supplierId" => $s['id']], JSON_UNESCAPED_UNICODE);
                    exit();
                } catch (Throwable $e) {
                    ob_clean();
                    echo json_encode(["status" => "error", "message" => "Failed to save supplier: " . $e->getMessage()], JSON_UNESCAPED_UNICODE);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Invalid supplier data"]);
            exit();

        // ==========================================================================
        // SAVE SINGLE BANNER (action=save_banner)
        // ==========================================================================
        case 'save_banner':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $b = $data['banner'] ?? $data;
            if (!empty($b['id']) && !empty($b['image'])) {
                try {
                    $pdo->prepare("DELETE FROM deleted_items WHERE id = ? AND (type = 'banners' OR type = 'banner')")->execute([$b['id']]);
                    $now = $b['createdAt'] ?? date('Y-m-d H:i:s');
                    $banStmt = $pdo->prepare("INSERT INTO banners (id, image, title, createdAt)
                        VALUES (?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE image=?, title=?");
                    $banStmt->execute([
                        $b['id'], $b['image'], trim($b['title'] ?? ''), $now,
                        $b['image'], trim($b['title'] ?? '')
                    ]);
                    ob_clean();
                    echo json_encode(["status" => "success", "message" => "Banner saved successfully", "bannerId" => $b['id']], JSON_UNESCAPED_UNICODE);
                    exit();
                } catch (Throwable $e) {
                    ob_clean();
                    echo json_encode(["status" => "error", "message" => "Failed to save banner: " . $e->getMessage()], JSON_UNESCAPED_UNICODE);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Invalid banner data"]);
            exit();

        // ==========================================================================
        // SAVE TRANSACTION (action=save_transaction)
        // ==========================================================================
        case 'save_transaction':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $t = $data['transaction'] ?? $data;
            if (!empty($t['id'])) {
                try {
                    $pdo->prepare("DELETE FROM deleted_items WHERE id = ? AND (type = 'transactions' OR type = 'transaction')")->execute([$t['id']]);
                    $now = $t['createdAt'] ?? date('Y-m-d H:i:s');
                    $tData = isset($t['data']) ? (is_string($t['data']) ? $t['data'] : json_encode($t['data'], JSON_UNESCAPED_UNICODE)) : null;
                    $txnStmt = $pdo->prepare("INSERT INTO transactions (id, type, description, category, amount, data, createdAt)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE type=?, description=?, category=?, amount=?, data=?");
                    $txnStmt->execute([
                        $t['id'], $t['type'] ?? 'expense', $t['description'] ?? '', $t['category'] ?? '', (float)($t['amount'] ?? 0), $tData, $now,
                        $t['type'] ?? 'expense', $t['description'] ?? '', $t['category'] ?? '', (float)($t['amount'] ?? 0), $tData
                    ]);
                    ob_clean();
                    echo json_encode(["status" => "success", "message" => "Transaction saved successfully", "transactionId" => $t['id']], JSON_UNESCAPED_UNICODE);
                    exit();
                } catch (Throwable $e) {
                    ob_clean();
                    echo json_encode(["status" => "error", "message" => "Failed to save transaction: " . $e->getMessage()], JSON_UNESCAPED_UNICODE);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Invalid transaction data"]);
            exit();

        // ==========================================================================
        // SAVE ZONE CASH CLOSING (action=save_zone_cash_closing or action=save_closing)
        // ==========================================================================
        case 'save_zone_cash_closing':
        case 'save_closing':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $zcc = $data['closing'] ?? ($data['zoneCashClosing'] ?? $data);
            if (!empty($zcc['id']) && (!empty($zcc['deliveryBoyId']) || !empty($zcc['zoneId']))) {
                try {
                    // Check for duplicate closing within 20 seconds for the same delivery boy and amount
                    $cTime = $zcc['createdAt'] ?? date('Y-m-d H:i:s');
                    $dupCheck = $pdo->prepare("SELECT id FROM zone_cash_closings WHERE deliveryBoyId = ? AND ABS(amountReceived - ?) < 0.01 AND TIMESTAMPDIFF(SECOND, createdAt, ?) BETWEEN -20 AND 20 LIMIT 1");
                    $dupCheck->execute([$zcc['deliveryBoyId'] ?? '', $zcc['amountReceived'] ?? 0, $cTime]);
                    $existing = $dupCheck->fetchColumn();

                    if ($existing && $existing !== $zcc['id']) {
                        // Duplicate detected, return existing without inserting duplicate
                        ob_clean();
                        echo json_encode(["status" => "success", "message" => "Duplicate closing ignored", "id" => $existing], JSON_UNESCAPED_UNICODE);
                        exit();
                    }

                    $orderIdsJson = is_array($zcc['orderIds'] ?? null) ? json_encode($zcc['orderIds'], JSON_UNESCAPED_UNICODE) : ($zcc['orderIds'] ?? '[]');
                    $zccStmt = $pdo->prepare("INSERT INTO zone_cash_closings (
                        id, zoneId, zoneName, deliveryBoyId, deliveryBoyName, totalCollected, amountReceived, remainingDue, status, notes, closedBy, orderIds, createdAt
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE zoneId=?, zoneName=?, deliveryBoyId=?, deliveryBoyName=?, totalCollected=?, amountReceived=?, remainingDue=?, status=?, notes=?, closedBy=?, orderIds=?");
                    
                    $zccStmt->execute([
                        $zcc['id'], $zcc['zoneId'] ?? '', $zcc['zoneName'] ?? '', $zcc['deliveryBoyId'] ?? '', $zcc['deliveryBoyName'] ?? '', $zcc['totalCollected'] ?? 0, $zcc['amountReceived'] ?? 0, $zcc['remainingDue'] ?? 0, $zcc['status'] ?? 'full', $zcc['notes'] ?? '', $zcc['closedBy'] ?? '', $orderIdsJson, $cTime,
                        $zcc['zoneId'] ?? '', $zcc['zoneName'] ?? '', $zcc['deliveryBoyId'] ?? '', $zcc['deliveryBoyName'] ?? '', $zcc['totalCollected'] ?? 0, $zcc['amountReceived'] ?? 0, $zcc['remainingDue'] ?? 0, $zcc['status'] ?? 'full', $zcc['notes'] ?? '', $zcc['closedBy'] ?? '', $orderIdsJson
                    ]);

                    // Mark orders as paymentCleared
                    if (!empty($zcc['orderIds']) && is_array($zcc['orderIds'])) {
                        $in = implode(',', array_fill(0, count($zcc['orderIds']), '?'));
                        $pdo->prepare("UPDATE orders SET paymentCleared = 1, paymentClearedAt = NOW() WHERE id IN ($in)")->execute($zcc['orderIds']);
                    }

                    // Record cash closing recovery transaction
                    if (($zcc['amountReceived'] ?? 0) > 0) {
                        $txStmt = $pdo->prepare("INSERT INTO transactions (id, type, description, category, amount, data, createdAt)
                            VALUES (?, 'sale', ?, 'کیش کلوزنگ ریکوری', ?, ?, ?)
                            ON DUPLICATE KEY UPDATE description=?, amount=?, data=?");
                        $txId = "txn_close_" . $zcc['id'];
                        $desc = "کیش کلوزنگ وصولی: " . ($zcc['deliveryBoyName'] ?? '') . " (" . ($zcc['zoneName'] ?? '') . ")";
                        $txData = json_encode([
                            "customer" => $zcc['deliveryBoyName'] ?? '',
                            "details" => "وصول شدہ رقم: Rs " . number_format($zcc['amountReceived'] ?? 0) . " | زون: " . ($zcc['zoneName'] ?? '')
                        ], JSON_UNESCAPED_UNICODE);
                        $txStmt->execute([
                            $txId, $desc, $zcc['amountReceived'] ?? 0, $txData, $cTime,
                            $desc, $zcc['amountReceived'] ?? 0, $txData
                        ]);
                    }

                    ob_clean();
                    echo json_encode(["status" => "success", "message" => "Zone cash closing saved successfully", "id" => $zcc['id']], JSON_UNESCAPED_UNICODE);
                    exit();
                } catch (Throwable $e) {
                    ob_clean();
                    echo json_encode(["status" => "error", "message" => "Failed to save closing: " . $e->getMessage()]);
                    exit();
                }
            }
            ob_clean();
            echo json_encode(["status" => "error", "message" => "Invalid closing data"]);
            exit();

        // ==========================================================================
        // SAVE CUSTOM PACKING UNITS (action=save_units)
        // ==========================================================================
        case 'save_units':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $units = $data['customPackingUnits'] ?? ($data['customUnits'] ?? ($data['units'] ?? []));
            if (!is_array($units)) $units = [];
            if (!empty($data['unit']) && is_string($data['unit'])) {
                $units[] = trim($data['unit']);
            }
            if (!empty($units)) {
                try {
                    $stmt = $pdo->prepare("INSERT INTO settings (key_name, value) VALUES ('custom_packing_units', ?) ON DUPLICATE KEY UPDATE value = ?");
                    $encoded = json_encode(array_values(array_unique(array_filter($units))), JSON_UNESCAPED_UNICODE);
                    $stmt->execute([$encoded, $encoded]);
                } catch (Throwable $e) {}
            }
            ob_clean();
            echo json_encode(["status" => "success", "message" => "Custom units saved successfully"]);
            exit();

        // ==========================================================================
        // 1. UPDATE MIN ORDER LIMIT (action=update_limit)
        // ==========================================================================
        case 'update_limit':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();
            $limit = isset($data['minOrderLimit']) ? (int)$data['minOrderLimit'] : 3000;
            $stmt = $pdo->prepare("INSERT INTO settings (key_name, value) VALUES ('min_order_limit', ?) ON DUPLICATE KEY UPDATE value = ?");
            $stmt->execute([(string)$limit, (string)$limit]);
            ob_clean();
            echo json_encode(["status" => "success", "minOrderLimit" => $limit], JSON_UNESCAPED_UNICODE);
            exit();

        // ==========================================================================
        // 2. FULL MARKET STORE LOAD (action=load)
        // ==========================================================================
        case 'load':
            // 1. Products
            $products = [];
            try {
                $products = $pdo->query("SELECT * FROM products ORDER BY name ASC")->fetchAll();
                foreach ($products as &$p) {
                    $p['price'] = (float)($p['price'] ?? 0);
                    $p['wholesalePrice'] = (float)($p['wholesalePrice'] ?? 0);
                    $p['purchaseRate'] = (float)($p['purchaseRate'] ?? ($p['costPrice'] ?? 0));
                    $p['costPrice'] = (float)($p['costPrice'] ?? $p['purchaseRate']);
                    $p['stock'] = (int)($p['stock'] ?? 0);
                    if (isset($p['limit']) && $p['limit'] !== null) {
                        $p['limit'] = (int)$p['limit'];
                    }
                }
            } catch (Throwable $e) {}

            // 2. Categories
            $categories = [];
            try {
                $categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
                
                // If products reference category names not yet in categories table,
                // auto-discover them so products are never hidden or left without a category
                $existingCatNames = [];
                $existingCatIds = [];
                foreach ($categories as $c) {
                    $existingCatNames[mb_strtolower(trim($c['name'] ?? ''))] = true;
                    if (!empty($c['id'])) {
                        $existingCatIds[$c['id']] = true;
                    }
                }
                foreach ($products as $p) {
                    $catName = trim($p['category'] ?? '');
                    $catId = trim($p['categoryId'] ?? '');
                    if ($catName !== '') {
                        $normName = mb_strtolower($catName);
                        if (!isset($existingCatNames[$normName])) {
                            $existingCatNames[$normName] = true;
                            $resolvedId = ($catId !== '' && !isset($existingCatIds[$catId])) ? $catId : ('cat_' . md5($normName));
                            $existingCatIds[$resolvedId] = true;
                            $categories[] = [
                                'id' => $resolvedId,
                                'name' => $catName,
                                'image' => $p['image'] ?? 'https://images.unsplash.com/photo-1542838132-92c53300491e?auto=format&fit=crop&q=80&w=400'
                            ];
                        }
                    }
                }
            } catch (Throwable $e) {}

            // 3. Employees
            $employees = [];
            try {
                $employees = $pdo->query("SELECT * FROM employees ORDER BY createdAt DESC")->fetchAll();
                foreach ($employees as &$emp) {
                    $emp['access'] = [
                        'dashboard' => (bool)($emp['access_dashboard'] ?? 1),
                        'products' => (bool)($emp['access_products'] ?? 1),
                        'categories' => (bool)($emp['access_categories'] ?? 1),
                        'orders' => (bool)($emp['access_orders'] ?? 1),
                        'stock' => (bool)($emp['access_stock'] ?? 1),
                        'finance' => (bool)($emp['access_finance'] ?? 1),
                        'stockmgr' => (bool)($emp['access_stockmgr'] ?? 1),
                        'zones' => (bool)($emp['access_zones'] ?? 1),
                        'employees' => (bool)($emp['access_employees'] ?? 1),
                        'demands' => (bool)($emp['access_demands'] ?? 1),
                        'notifications' => (bool)($emp['access_notifications'] ?? 1),
                        'users' => (bool)($emp['access_users'] ?? 1),
                        'backup' => (bool)($emp['access_backup'] ?? 1),
                        'delivery' => (bool)($emp['access_delivery'] ?? 1)
                    ];
                }
            } catch (Throwable $e) {}

            // Fallback ensure default admin in employees array
            if (empty($employees)) {
                $employees = [[
                    'id' => 'EMP-001',
                    'name' => 'کلیدی ایڈمن',
                    'phone' => '03226444470',
                    'password' => '03226444470',
                    'role' => 'admin',
                    'zoneId' => '',
                    'zoneName' => '',
                    'access' => [
                        'dashboard' => true, 'products' => true, 'categories' => true,
                        'orders' => true, 'stock' => true, 'finance' => true,
                        'stockmgr' => true, 'zones' => true, 'employees' => true,
                        'demands' => true, 'notifications' => true, 'users' => true,
                        'backup' => true, 'delivery' => true
                    ]
                ]];
            }

            // 4. Users
            $users = [];
            try {
                $users = $pdo->query("SELECT * FROM user_profiles ORDER BY createdAt DESC")->fetchAll();
                foreach ($users as &$u) {
                    if (isset($u['lat']) && $u['lat'] !== null && isset($u['lng']) && $u['lng'] !== null) {
                        $u['location'] = ['lat' => (float)$u['lat'], 'lng' => (float)$u['lng']];
                    }
                }
            } catch (Throwable $e) {}

            // 5. Orders & Order Items (High Performance Single-Pass Query)
            $orders = [];
            try {
                $orderItemsMap = [];
                try {
                    $allItems = $pdo->query("SELECT orderId, productId, productName, price, quantity, unit, image FROM order_items")->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($allItems as $it) {
                        $oid = $it['orderId'];
                        $orderItemsMap[$oid][] = [
                            'productId' => $it['productId'] ?? '',
                            'productName' => $it['productName'] ?? '',
                            'price' => (float)($it['price'] ?? 0),
                            'quantity' => (int)($it['quantity'] ?? 1),
                            'unit' => $it['unit'] ?? 'پیکٹ',
                            'image' => $it['image'] ?? ''
                        ];
                    }
                } catch (Throwable $ie) {}

                $orders = $pdo->query("SELECT * FROM orders ORDER BY createdAt DESC")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($orders as &$ord) {
                    $ord['total'] = (float)($ord['total'] ?? 0);
                    $ord['paymentCleared'] = (bool)($ord['paymentCleared'] ?? 0);
                    $ord['items'] = $orderItemsMap[$ord['id']] ?? [];
                }
            } catch (Throwable $e) {}

            // 6. Demands
            $demands = [];
            try {
                $demands = $pdo->query("SELECT * FROM demands ORDER BY createdAt DESC")->fetchAll();
            } catch (Throwable $e) {}

            // 7. Notifications
            $notifications = [];
            try {
                $notifications = $pdo->query("SELECT * FROM notifications ORDER BY createdAt DESC")->fetchAll();
                foreach ($notifications as &$n) {
                    $n['showOnHome'] = (bool)($n['showOnHome'] ?? 1);
                    $n['isActive'] = (bool)($n['isActive'] ?? 1);
                }
            } catch (Throwable $e) {}

            // 8. Purchases
            $purchases = [];
            try {
                $purchases = $pdo->query("SELECT * FROM purchases ORDER BY createdAt DESC")->fetchAll();
                foreach ($purchases as &$pur) {
                    $pur['qty'] = (int)($pur['qty'] ?? 0);
                    $pur['rate'] = (float)($pur['rate'] ?? 0);
                    $pur['total'] = (float)($pur['total'] ?? 0);
                }
            } catch (Throwable $e) {}

            // 9. Zones
            $zones = [];
            try {
                $zones = $pdo->query("SELECT * FROM zones ORDER BY name ASC")->fetchAll();
                foreach ($zones as &$z) {
                    if (isset($z['lat']) && $z['lat'] !== null) $z['lat'] = (float)$z['lat'];
                    if (isset($z['lng']) && $z['lng'] !== null) $z['lng'] = (float)$z['lng'];
                    if (isset($z['radius']) && $z['radius'] !== null) $z['radius'] = (float)$z['radius'];
                }
            } catch (Throwable $e) {}

            // 10. Transactions
            $transactions = [];
            try {
                $transactions = $pdo->query("SELECT * FROM transactions ORDER BY createdAt DESC")->fetchAll();
                foreach ($transactions as &$tx) {
                    $tx['amount'] = (float)($tx['amount'] ?? 0);
                    if (!empty($tx['data']) && is_string($tx['data'])) {
                        $tx['data'] = json_decode($tx['data'], true) ?? [];
                    }
                }
            } catch (Throwable $e) {}

            // 11. Deliveries
            $deliveries = [];
            try {
                $deliveries = $pdo->query("SELECT * FROM deliveries ORDER BY assignedAt DESC")->fetchAll();
                foreach ($deliveries as &$del) {
                    if (isset($del['lat']) && $del['lat'] !== null && isset($del['lng']) && $del['lng'] !== null) {
                        $del['location'] = ['lat' => (float)$del['lat'], 'lng' => (float)$del['lng']];
                    }
                }
            } catch (Throwable $e) {}

            // 12. Product Returns
            $returns = [];
            try {
                $returns = $pdo->query("SELECT * FROM product_returns ORDER BY createdAt DESC")->fetchAll();
                foreach ($returns as &$ret) {
                    $ret['qty'] = (int)($ret['qty'] ?? 1);
                    $ret['rate'] = (float)($ret['rate'] ?? 0);
                    $ret['totalAmount'] = (float)($ret['totalAmount'] ?? 0);
                }
            } catch (Throwable $e) {}

            // 13. Suppliers
            $suppliers = [];
            try {
                $suppliers = $pdo->query("SELECT * FROM suppliers ORDER BY name ASC")->fetchAll();
            } catch (Throwable $e) {}

            // 14. Banners
            $banners = [];
            try {
                $banners = $pdo->query("SELECT * FROM banners ORDER BY id ASC")->fetchAll();
            } catch (Throwable $e) {}

            // 15. Zone Cash Closings
            $zoneCashClosings = [];
            try {
                $rawZcc = $pdo->query("SELECT * FROM zone_cash_closings ORDER BY createdAt DESC")->fetchAll();
                $seenClosings = [];
                foreach ($rawZcc as $zcc) {
                    $zcc['totalCollected'] = (float)($zcc['totalCollected'] ?? 0);
                    $zcc['amountReceived'] = (float)($zcc['amountReceived'] ?? 0);
                    $zcc['remainingDue'] = (float)($zcc['remainingDue'] ?? 0);
                    if (!empty($zcc['orderIds']) && is_string($zcc['orderIds'])) {
                        $zcc['orderIds'] = json_decode($zcc['orderIds'], true) ?? [];
                    }
                    
                    // Deduplicate key: deliveryBoyId + amountReceived + approximate timestamp (within 20s)
                    $tStamp = strtotime($zcc['createdAt'] ?? '') ?: 0;
                    $isDuplicate = false;
                    foreach ($seenClosings as $seen) {
                        if (($seen['deliveryBoyId'] ?? '') === ($zcc['deliveryBoyId'] ?? '') && abs(($seen['amountReceived'] ?? 0) - $zcc['amountReceived']) < 0.01) {
                            $sStamp = strtotime($seen['createdAt'] ?? '') ?: 0;
                            if (abs($sStamp - $tStamp) <= 20) {
                                $isDuplicate = true;
                                break;
                            }
                        }
                    }
                    if (!$isDuplicate) {
                        $seenClosings[] = $zcc;
                        $zoneCashClosings[] = $zcc;
                    }
                }
            } catch (Throwable $e) {}

            // 16. Settings / Min Order Limit
            $minOrderLimit = 3000;
            try {
                $settingStmt = $pdo->query("SELECT value FROM settings WHERE key_name = 'min_order_limit' LIMIT 1");
                $row = $settingStmt->fetch();
                if ($row && !empty($row['value'])) {
                    $minOrderLimit = (int)$row['value'];
                }
            } catch (Throwable $e) {}

            // 17. Custom Packing Units
            $customPackingUnits = [];
            try {
                $unitStmt = $pdo->query("SELECT value FROM settings WHERE key_name = 'custom_packing_units' LIMIT 1");
                $uRow = $unitStmt->fetch();
                if ($uRow && !empty($uRow['value'])) {
                    $customPackingUnits = json_decode($uRow['value'], true) ?? [];
                }
            } catch (Throwable $e) {}

            // Financial Tables (کیش کلیکشن، سیلز، لاگت، مجموعی منافع)
            $cashCollections = [];
            try {
                $cashCollections = $pdo->query("SELECT * FROM cash_collections ORDER BY createdAt DESC")->fetchAll();
                foreach ($cashCollections as &$col) {
                    $col["amount"] = (float)($col["amount"] ?? 0);
                    $col["paymentCleared"] = (bool)($col["paymentCleared"] ?? 0);
                }
            } catch (Throwable $e) {}

            $sales = [];
            try {
                $sales = $pdo->query("SELECT * FROM sales ORDER BY createdAt DESC")->fetchAll();
                foreach ($sales as &$s) {
                    $s["totalAmount"] = (float)($s["totalAmount"] ?? 0);
                    $s["totalItems"] = (int)($s["totalItems"] ?? 1);
                }
            } catch (Throwable $e) {}

            $costs = [];
            try {
                $costs = $pdo->query("SELECT * FROM costs ORDER BY createdAt DESC")->fetchAll();
                foreach ($costs as &$c) {
                    $c["salesAmount"] = (float)($c["salesAmount"] ?? 0);
                    $c["totalCost"] = (float)($c["totalCost"] ?? 0);
                }
            } catch (Throwable $e) {}

            $grossProfits = [];
            try {
                $grossProfits = $pdo->query("SELECT * FROM gross_profits ORDER BY createdAt DESC")->fetchAll();
                foreach ($grossProfits as &$gp) {
                    $gp["salesAmount"] = (float)($gp["salesAmount"] ?? 0);
                    $gp["costAmount"] = (float)($gp["costAmount"] ?? 0);
                    $gp["grossProfit"] = (float)($gp["grossProfit"] ?? 0);
                    $gp["profitMargin"] = (float)($gp["profitMargin"] ?? 0);
                }
            } catch (Throwable $e) {}

            $deletedItems = [];
            try {
                $deletedItems = $pdo->query("SELECT id, type, deletedAt FROM deleted_items")->fetchAll();
            } catch (Throwable $e) {}

            // 18. Output Live Database State
            ob_clean();
            $flags = JSON_UNESCAPED_UNICODE;
            if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
                $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
            }
            if (defined('JSON_PARTIAL_OUTPUT_ON_ERROR')) {
                $flags |= JSON_PARTIAL_OUTPUT_ON_ERROR;
            }
            echo json_encode([
                "status" => "success",
                "products" => $products,
                "categories" => $categories,
                "orders" => $orders,
                "employees" => $employees,
                "users" => $users,
                "demands" => $demands,
                "notifications" => $notifications,
                "purchases" => $purchases,
                "zones" => $zones,
                "transactions" => $transactions,
                "deliveries" => $deliveries,
                "returns" => $returns,
                "suppliers" => $suppliers,
                "banners" => $banners,
                "zoneCashClosings" => $zoneCashClosings,
                "minOrderLimit" => $minOrderLimit,
                "customPackingUnits" => $customPackingUnits,
                "cashCollections" => $cashCollections,
                "sales" => $sales,
                "costs" => $costs,
                "grossProfits" => $grossProfits,
                "deleted_items" => $deletedItems
            ], $flags);
            exit();


        // ==========================================================================
        // 3. FULL MARKET STORE SAVE / SYNC (action=save)
        // ==========================================================================
        case 'save':
            $data = !empty($jsonInput) ? $jsonInput : getJsonInput();

            // Guard against automatic full dumps from local storage
            if (empty($data['force_overwrite'])) {
                ob_clean();
                echo json_encode([
                    "status" => "ignored",
                    "message" => "Automatic localStorage bulk save is disabled to protect database integrity and prevent reviving deleted entries. Use individual action endpoints or specify force_overwrite: true for explicit manual admin restore."
                ], JSON_UNESCAPED_UNICODE);
                exit();
            }

            // 1. Categories
            if (isset($data['categories']) && is_array($data['categories'])) {
                try {
                    $cIds = array_filter(array_column($data['categories'], 'id'));
                    if (!empty($cIds)) {
                        $in = implode(',', array_fill(0, count($cIds), '?'));
                        $pdo->prepare("DELETE FROM categories WHERE id NOT IN ($in)")->execute(array_values($cIds));
                    }
                    $catStmt = $pdo->prepare("INSERT INTO categories (id, name, image, createdAt) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE name=?, image=?");
                    foreach ($data['categories'] as $c) {
                        if (!empty($c['id']) && !empty($c['name'])) {
                            $now = $c['createdAt'] ?? date('Y-m-d H:i:s');
                            $catStmt->execute([$c['id'], $c['name'], $c['image'] ?? '', $now, $c['name'], $c['image'] ?? '']);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 2. Products
            if (isset($data['products']) && is_array($data['products'])) {
                try {
                    $pIds = array_filter(array_column($data['products'], 'id'));
                    if (!empty($pIds)) {
                        $in = implode(',', array_fill(0, count($pIds), '?'));
                        $pdo->prepare("DELETE FROM products WHERE id NOT IN ($in)")->execute(array_values($pIds));
                    }
                    $prodStmt = $pdo->prepare("INSERT INTO products (id, name, brand, categoryId, category, price, wholesalePrice, purchaseRate, costPrice, stock, unit, image, `limit`, packingSize, createdAt)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE name=?, brand=?, categoryId=?, category=?, price=?, wholesalePrice=?, purchaseRate=?, costPrice=?, stock=?, unit=?, image=?, `limit`=?, packingSize=?");
                    foreach ($data['products'] as $p) {
                        if (!empty($p['id']) && !empty($p['name'])) {
                            $now = $p['createdAt'] ?? date('Y-m-d H:i:s');
                            $purRate = isset($p['purchaseRate']) ? $p['purchaseRate'] : ($p['costPrice'] ?? 0);
                            $costPr = isset($p['costPrice']) ? $p['costPrice'] : $purRate;
                            $prodStmt->execute([
                                $p['id'], $p['name'], $p['brand'] ?? '', $p['categoryId'] ?? '', $p['category'] ?? '',
                                $p['price'] ?? 0, $p['wholesalePrice'] ?? 0, $purRate, $costPr, $p['stock'] ?? 0, $p['unit'] ?? 'پیکٹ', $p['image'] ?? '', $p['limit'] ?? null, $p['packingSize'] ?? null, $now,
                                $p['name'], $p['brand'] ?? '', $p['categoryId'] ?? '', $p['category'] ?? '',
                                $p['price'] ?? 0, $p['wholesalePrice'] ?? 0, $purRate, $costPr, $p['stock'] ?? 0, $p['unit'] ?? 'پیکٹ', $p['image'] ?? '', $p['limit'] ?? null, $p['packingSize'] ?? null
                            ]);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 3. User Profiles
            if (isset($data['users']) && is_array($data['users'])) {
                try {
                    $uIds = array_filter(array_column($data['users'], 'id'));
                    if (!empty($uIds)) {
                        $in = implode(',', array_fill(0, count($uIds), '?'));
                        $pdo->prepare("DELETE FROM user_profiles WHERE id NOT IN ($in)")->execute(array_values($uIds));
                    }
                    $uStmt = $pdo->prepare("INSERT INTO user_profiles (id, name, whatsapp, shopName, shopAddress, cnic, password, createdAt, lat, lng, zoneId, zoneName)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE name=?, whatsapp=?, shopName=?, shopAddress=?, cnic=?, password=?, lat=?, lng=?, zoneId=?, zoneName=?");
                    foreach ($data['users'] as $u) {
                        if (!empty($u['id']) && !empty($u['whatsapp'])) {
                            $lat = isset($u['location']['lat']) ? $u['location']['lat'] : ($u['lat'] ?? null);
                            $lng = isset($u['location']['lng']) ? $u['location']['lng'] : ($u['lng'] ?? null);
                            $shopAddr = $u['shopAddress'] ?? $u['shopName'] ?? '';
                            $now = $u['createdAt'] ?? date('Y-m-d H:i:s');
                            $uStmt->execute([
                                $u['id'], $u['name'] ?? '', $u['whatsapp'], $u['shopName'] ?? '', $shopAddr, $u['cnic'] ?? '', $u['password'] ?? '', $now, $lat, $lng, $u['zoneId'] ?? '', $u['zoneName'] ?? '',
                                $u['name'] ?? '', $u['whatsapp'], $u['shopName'] ?? '', $shopAddr, $u['cnic'] ?? '', $u['password'] ?? '', $lat, $lng, $u['zoneId'] ?? '', $u['zoneName'] ?? ''
                            ]);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 4. Employees
            if (isset($data['employees']) && is_array($data['employees'])) {
                try {
                    $eIds = array_filter(array_column($data['employees'], 'id'));
                    if (!empty($eIds)) {
                        $in = implode(',', array_fill(0, count($eIds), '?'));
                        $pdo->prepare("DELETE FROM employees WHERE id NOT IN ($in)")->execute(array_values($eIds));
                    }
                    $empStmt = $pdo->prepare("INSERT INTO employees (
                        id, name, password, role, createdAt, zoneId, zoneName, phone,
                        access_dashboard, access_products, access_categories, access_orders, access_stock,
                        access_finance, access_stockmgr, access_zones, access_employees, access_demands,
                        access_notifications, access_users, access_backup, access_delivery
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE name=?, password=?, role=?, zoneId=?, zoneName=?, phone=?,
                        access_dashboard=?, access_products=?, access_categories=?, access_orders=?, access_stock=?,
                        access_finance=?, access_stockmgr=?, access_zones=?, access_employees=?, access_demands=?,
                        access_notifications=?, access_users=?, access_backup=?, access_delivery=?");
                    foreach ($data['employees'] as $emp) {
                        if (!empty($emp['id']) && !empty($emp['name'])) {
                            $acc = $emp['access'] ?? [];
                            $now = $emp['createdAt'] ?? date('Y-m-d H:i:s');
                            $vals = [
                                $emp['id'], $emp['name'], $emp['password'] ?? '', $emp['role'] ?? 'delivery', $now, $emp['zoneId'] ?? '', $emp['zoneName'] ?? '', $emp['phone'] ?? '',
                                !empty($acc['dashboard'])?1:0, !empty($acc['products'])?1:0, !empty($acc['categories'])?1:0, !empty($acc['orders'])?1:0, !empty($acc['stock'])?1:0,
                                !empty($acc['finance'])?1:0, !empty($acc['stockmgr'])?1:0, !empty($acc['zones'])?1:0, !empty($acc['employees'])?1:0, !empty($acc['demands'])?1:0,
                                !empty($acc['notifications'])?1:0, !empty($acc['users'])?1:0, !empty($acc['backup'])?1:0, !empty($acc['delivery'])?1:0,
                                $emp['name'], $emp['password'] ?? '', $emp['role'] ?? 'delivery', $emp['zoneId'] ?? '', $emp['zoneName'] ?? '', $emp['phone'] ?? '',
                                !empty($acc['dashboard'])?1:0, !empty($acc['products'])?1:0, !empty($acc['categories'])?1:0, !empty($acc['orders'])?1:0, !empty($acc['stock'])?1:0,
                                !empty($acc['finance'])?1:0, !empty($acc['stockmgr'])?1:0, !empty($acc['zones'])?1:0, !empty($acc['employees'])?1:0, !empty($acc['demands'])?1:0,
                                !empty($acc['notifications'])?1:0, !empty($acc['users'])?1:0, !empty($acc['backup'])?1:0, !empty($acc['delivery'])?1:0
                            ];
                            $empStmt->execute($vals);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 5. Orders & Order Items
            if (isset($data['orders']) && is_array($data['orders'])) {
                try {
                    $oIds = array_filter(array_column($data['orders'], 'id'));
                    if (!empty($oIds)) {
                        $in = implode(',', array_fill(0, count($oIds), '?'));
                        $pdo->prepare("DELETE FROM orders WHERE id NOT IN ($in)")->execute(array_values($oIds));
                    }
                    $ordStmt = $pdo->prepare("INSERT INTO orders (
                        id, total, status, shopName, shopAddress, shopPhone, createdAt, updatedAt, userId, userName, cnic, paymentMethod, paymentImage, deliveryPaymentImage, cancelExplanation, paymentCleared, paymentClearedAt, deliveryBoyId, deliveryBoyName, zoneId, zoneName
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE total=?, status=?, shopName=?, shopAddress=?, shopPhone=?, updatedAt=?, paymentMethod=?, paymentImage=?, deliveryPaymentImage=?, cancelExplanation=?, paymentCleared=?, paymentClearedAt=?, deliveryBoyId=?, deliveryBoyName=?, zoneId=?, zoneName=?");
                    
                    $delItemStmt = $pdo->prepare("DELETE FROM order_items WHERE orderId = ?");
                    $itemStmt = $pdo->prepare("INSERT INTO order_items (orderId, productId, productName, price, quantity, unit, image) VALUES (?, ?, ?, ?, ?, ?, ?)");

                    foreach ($data['orders'] as $ord) {
                        if (!empty($ord['id'])) {
                            $now = $ord['createdAt'] ?? date('Y-m-d H:i:s');
                            $upd = $ord['updatedAt'] ?? $now;
                            $dbId = $ord['deliveryBoyId'] ?? '';
                            $dbName = $ord['deliveryBoyName'] ?? '';
                            $zId = $ord['zoneId'] ?? '';
                            $zName = $ord['zoneName'] ?? '';
                            $ordStmt->execute([
                                $ord['id'], $ord['total'] ?? 0, $ord['status'] ?? 'pending', $ord['shopName'] ?? '', $ord['shopAddress'] ?? '', $ord['shopPhone'] ?? '', $now, $upd, $ord['userId'] ?? 'guest', $ord['userName'] ?? '', $ord['cnic'] ?? '', $ord['paymentMethod'] ?? 'cash', $ord['paymentImage'] ?? '', $ord['deliveryPaymentImage'] ?? '', $ord['cancelExplanation'] ?? null, !empty($ord['paymentCleared'])?1:0, $ord['paymentClearedAt'] ?? null, $dbId, $dbName, $zId, $zName,
                                $ord['total'] ?? 0, $ord['status'] ?? 'pending', $ord['shopName'] ?? '', $ord['shopAddress'] ?? '', $ord['shopPhone'] ?? '', $upd, $ord['paymentMethod'] ?? 'cash', $ord['paymentImage'] ?? '', $ord['deliveryPaymentImage'] ?? '', $ord['cancelExplanation'] ?? null, !empty($ord['paymentCleared'])?1:0, $ord['paymentClearedAt'] ?? null, $dbId, $dbName, $zId, $zName
                            ]);

                            if (isset($ord['items']) && is_array($ord['items'])) {
                                $delItemStmt->execute([$ord['id']]);
                                foreach ($ord['items'] as $it) {
                                    $itemStmt->execute([
                                        $ord['id'],
                                        $it['productId'],
                                        $it['productName'] ?? '',
                                        $it['price'] ?? 0,
                                        $it['quantity'] ?? 1,
                                        $it['unit'] ?? null,
                                        $it['image'] ?? null
                                    ]);
                                }
                            }
                            syncFinancialRecordsForOrder($pdo, $ord);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 6. Zones
            if (isset($data['zones']) && is_array($data['zones'])) {
                try {
                    $zIds = array_filter(array_column($data['zones'], 'id'));
                    if (!empty($zIds)) {
                        $in = implode(',', array_fill(0, count($zIds), '?'));
                        $pdo->prepare("DELETE FROM zones WHERE id NOT IN ($in)")->execute(array_values($zIds));
                    }
                    $zStmt = $pdo->prepare("INSERT INTO zones (id, name, area, deliveryBoyId, deliveryBoyName, lat, lng, radius)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE name=?, area=?, deliveryBoyId=?, deliveryBoyName=?, lat=?, lng=?, radius=?");
                    foreach ($data['zones'] as $z) {
                        if (!empty($z['id']) && !empty($z['name'])) {
                            $zStmt->execute([
                                $z['id'], $z['name'], $z['area'] ?? '', $z['deliveryBoyId'] ?? '', $z['deliveryBoyName'] ?? '', $z['lat'] ?? null, $z['lng'] ?? null, $z['radius'] ?? 5.00,
                                $z['name'], $z['area'] ?? '', $z['deliveryBoyId'] ?? '', $z['deliveryBoyName'] ?? '', $z['lat'] ?? null, $z['lng'] ?? null, $z['radius'] ?? 5.00
                            ]);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 7. Notifications
            if (isset($data['notifications']) && is_array($data['notifications'])) {
                try {
                    $nIds = array_filter(array_column($data['notifications'], 'id'));
                    if (!empty($nIds)) {
                        $in = implode(',', array_fill(0, count($nIds), '?'));
                        $pdo->prepare("DELETE FROM notifications WHERE id NOT IN ($in)")->execute(array_values($nIds));
                    }
                    $nStmt = $pdo->prepare("INSERT INTO notifications (id, title, message, image, buttonText, showOnHome, isActive, createdAt)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE title=?, message=?, image=?, buttonText=?, showOnHome=?, isActive=?");
                    foreach ($data['notifications'] as $n) {
                        if (!empty($n['id']) && !empty($n['message'])) {
                            $now = $n['createdAt'] ?? date('Y-m-d H:i:s');
                            $t = $n['title'] ?? '';
                            $msg = $n['message'];
                            $img = $n['image'] ?? null;
                            $btn = $n['buttonText'] ?? 'ٹھیک ہے';
                            $soh = !empty($n['showOnHome']) ? 1 : 0;
                            $act = ($n['isActive'] !== false) ? 1 : 0;

                            $nStmt->execute([
                                $n['id'], $t, $msg, $img, $btn, $soh, $act, $now,
                                $t, $msg, $img, $btn, $soh, $act
                            ]);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 8. Transactions
            if (isset($data['transactions']) && is_array($data['transactions'])) {
                try {
                    $txIds = array_filter(array_column($data['transactions'], 'id'));
                    if (!empty($txIds)) {
                        $in = implode(',', array_fill(0, count($txIds), '?'));
                        $pdo->prepare("DELETE FROM transactions WHERE id NOT IN ($in)")->execute(array_values($txIds));
                    }
                    $txStmt = $pdo->prepare("INSERT INTO transactions (id, type, description, category, amount, data, createdAt)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE type=?, description=?, category=?, amount=?, data=?");
                    foreach ($data['transactions'] as $tx) {
                        if (!empty($tx['id'])) {
                            $now = $tx['createdAt'] ?? date('Y-m-d H:i:s');
                            $jsonPayload = is_array($tx['data'] ?? null) ? json_encode($tx['data'], JSON_UNESCAPED_UNICODE) : ($tx['data'] ?? '{}');
                            $txStmt->execute([
                                $tx['id'], $tx['type'] ?? 'general', $tx['description'] ?? null, $tx['category'] ?? '', $tx['amount'] ?? 0, $jsonPayload, $now,
                                $tx['type'] ?? 'general', $tx['description'] ?? null, $tx['category'] ?? '', $tx['amount'] ?? 0, $jsonPayload
                            ]);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 9. Deliveries
            if (isset($data['deliveries']) && is_array($data['deliveries'])) {
                try {
                    $delOrderIds = array_filter(array_column($data['deliveries'], 'orderId'));
                    if (!empty($delOrderIds)) {
                        $in = implode(',', array_fill(0, count($delOrderIds), '?'));
                        $pdo->prepare("DELETE FROM deliveries WHERE orderId NOT IN ($in)")->execute(array_values($delOrderIds));
                    }
                    $delStmt = $pdo->prepare("INSERT INTO deliveries (orderId, deliveryBoyId, deliveryBoyName, status, lat, lng, assignedAt, deliveryPaymentImage)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE deliveryBoyId=?, deliveryBoyName=?, status=?, lat=?, lng=?, deliveryPaymentImage=?");
                    foreach ($data['deliveries'] as $del) {
                        if (!empty($del['orderId']) && !empty($del['deliveryBoyId'])) {
                            $lat = isset($del['location']['lat']) ? $del['location']['lat'] : ($del['lat'] ?? null);
                            $lng = isset($del['location']['lng']) ? $del['location']['lng'] : ($del['lng'] ?? null);
                            $now = $del['assignedAt'] ?? date('Y-m-d H:i:s');
                            $delStmt->execute([
                                $del['orderId'], $del['deliveryBoyId'], $del['deliveryBoyName'] ?? '', $del['status'] ?? 'assigned', $lat, $lng, $now, $del['deliveryPaymentImage'] ?? null,
                                $del['deliveryBoyId'], $del['deliveryBoyName'] ?? '', $del['status'] ?? 'assigned', $lat, $lng, $del['deliveryPaymentImage'] ?? null
                            ]);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 10. Suppliers
            if (isset($data['suppliers']) && is_array($data['suppliers'])) {
                try {
                    $supIds = array_filter(array_column($data['suppliers'], 'id'));
                    if (!empty($supIds)) {
                        $in = implode(',', array_fill(0, count($supIds), '?'));
                        $pdo->prepare("DELETE FROM suppliers WHERE id NOT IN ($in)")->execute(array_values($supIds));
                    }
                    $supStmt = $pdo->prepare("INSERT INTO suppliers (id, name, phone, address, createdAt)
                        VALUES (?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE name=?, phone=?, address=?");
                    foreach ($data['suppliers'] as $s) {
                        if (!empty($s['id']) && !empty($s['name'])) {
                            $now = $s['createdAt'] ?? date('Y-m-d H:i:s');
                            $supStmt->execute([
                                $s['id'], $s['name'], $s['phone'] ?? '', $s['address'] ?? '', $now,
                                $s['name'], $s['phone'] ?? '', $s['address'] ?? ''
                            ]);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 11. Banners
            if (isset($data['banners']) && is_array($data['banners'])) {
                try {
                    $bIds = array_filter(array_column($data['banners'], 'id'));
                    if (!empty($bIds)) {
                        $in = implode(',', array_fill(0, count($bIds), '?'));
                        $pdo->prepare("DELETE FROM banners WHERE id NOT IN ($in)")->execute(array_values($bIds));
                    }
                    $bStmt = $pdo->prepare("INSERT INTO banners (id, image, title, createdAt) VALUES (?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE image=?, title=?");
                    foreach ($data['banners'] as $b) {
                        if (!empty($b['id']) && !empty($b['image'])) {
                            $now = $b['createdAt'] ?? date('Y-m-d H:i:s');
                            $bStmt->execute([
                                $b['id'], $b['image'], $b['title'] ?? '', $now,
                                $b['image'], $b['title'] ?? ''
                            ]);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 12. Demands
            if (isset($data['demands']) && is_array($data['demands'])) {
                try {
                    $dIds = array_filter(array_column($data['demands'], 'id'));
                    if (!empty($dIds)) {
                        $in = implode(',', array_fill(0, count($dIds), '?'));
                        $pdo->prepare("DELETE FROM demands WHERE id NOT IN ($in)")->execute(array_values($dIds));
                    }
                    $demStmt = $pdo->prepare("INSERT INTO demands (id, productId, productName, userName, userPhone, createdAt)
                        VALUES (?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE productName=?, userName=?, userPhone=?");
                    foreach ($data['demands'] as $d) {
                        if (!empty($d['id']) && !empty($d['productId'])) {
                            $now = $d['createdAt'] ?? date('Y-m-d H:i:s');
                            $demStmt->execute([
                                $d['id'], $d['productId'], $d['productName'] ?? '', $d['userName'] ?? '', $d['userPhone'] ?? '', $now,
                                $d['productName'] ?? '', $d['userName'] ?? '', $d['userPhone'] ?? ''
                            ]);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 13. Purchases
            if (isset($data['purchases']) && is_array($data['purchases'])) {
                try {
                    $purIds = array_filter(array_column($data['purchases'], 'id'));
                    if (!empty($purIds)) {
                        $in = implode(',', array_fill(0, count($purIds), '?'));
                        $pdo->prepare("DELETE FROM purchases WHERE id NOT IN ($in)")->execute(array_values($purIds));
                    }
                    $purStmt = $pdo->prepare("INSERT INTO purchases (id, productId, productName, qty, unit, rate, total, orderNumber, supplier, createdAt)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE productName=?, qty=?, unit=?, rate=?, total=?, orderNumber=?, supplier=?");
                    foreach ($data['purchases'] as $pur) {
                        if (!empty($pur['id']) && !empty($pur['productId'])) {
                            $now = $pur['createdAt'] ?? date('Y-m-d H:i:s');
                            $purStmt->execute([
                                $pur['id'], $pur['productId'], $pur['productName'] ?? '', $pur['qty'] ?? 0, $pur['unit'] ?? 'پیکٹ', $pur['rate'] ?? 0, $pur['total'] ?? 0, $pur['orderNumber'] ?? '', $pur['supplier'] ?? '', $now,
                                $pur['productName'] ?? '', $pur['qty'] ?? 0, $pur['unit'] ?? 'پیکٹ', $pur['rate'] ?? 0, $pur['total'] ?? 0, $pur['orderNumber'] ?? '', $pur['supplier'] ?? ''
                            ]);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 14. Product Returns
            if (isset($data['returns']) && is_array($data['returns'])) {
                try {
                    $retIds = array_filter(array_column($data['returns'], 'id'));
                    if (!empty($retIds)) {
                        $in = implode(',', array_fill(0, count($retIds), '?'));
                        $pdo->prepare("DELETE FROM product_returns WHERE id NOT IN ($in)")->execute(array_values($retIds));
                    }
                    $retStmt = $pdo->prepare("INSERT INTO product_returns (id, type, partyName, partyId, productId, productName, qty, rate, totalAmount, reason, createdAt)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE type=?, partyName=?, partyId=?, productName=?, qty=?, rate=?, totalAmount=?, reason=?");
                    foreach ($data['returns'] as $ret) {
                        if (!empty($ret['id']) && !empty($ret['productId'])) {
                            $now = $ret['createdAt'] ?? date('Y-m-d H:i:s');
                            $retStmt->execute([
                                $ret['id'], $ret['type'] ?? 'customer', $ret['partyName'] ?? '', $ret['partyId'] ?? '', $ret['productId'], $ret['productName'] ?? '', $ret['qty'] ?? 1, $ret['rate'] ?? 0, $ret['totalAmount'] ?? 0, $ret['reason'] ?? '', $now,
                                $ret['type'] ?? 'customer', $ret['partyName'] ?? '', $ret['partyId'] ?? '', $ret['productName'] ?? '', $ret['qty'] ?? 1, $ret['rate'] ?? 0, $ret['totalAmount'] ?? 0, $ret['reason'] ?? ''
                            ]);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 15. Zone Cash Closings
            if (isset($data['zoneCashClosings']) && is_array($data['zoneCashClosings'])) {
                try {
                    $zccIds = array_filter(array_column($data['zoneCashClosings'], 'id'));
                    if (!empty($zccIds)) {
                        $in = implode(',', array_fill(0, count($zccIds), '?'));
                        $pdo->prepare("DELETE FROM zone_cash_closings WHERE id NOT IN ($in)")->execute(array_values($zccIds));
                    }
                    $zccStmt = $pdo->prepare("INSERT INTO zone_cash_closings (
                        id, zoneId, zoneName, deliveryBoyId, deliveryBoyName, totalCollected, amountReceived, remainingDue, status, notes, closedBy, orderIds, createdAt
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE zoneId=?, zoneName=?, deliveryBoyId=?, deliveryBoyName=?, totalCollected=?, amountReceived=?, remainingDue=?, status=?, notes=?, closedBy=?, orderIds=?");
                    $seenBatch = [];
                    foreach ($data['zoneCashClosings'] as $zcc) {
                        if (!empty($zcc['id'])) {
                            if (!empty($blacklistedZoneClosings) && in_array($zcc['id'], $blacklistedZoneClosings)) {
                                continue;
                            }
                            $tStamp = strtotime($zcc['createdAt'] ?? '') ?: 0;
                            $isDup = false;
                            foreach ($seenBatch as $sb) {
                                if (($sb['deliveryBoyId'] ?? '') === ($zcc['deliveryBoyId'] ?? '') && abs(($sb['amountReceived'] ?? 0) - ($zcc['amountReceived'] ?? 0)) < 0.01) {
                                    $sStamp = strtotime($sb['createdAt'] ?? '') ?: 0;
                                    if (abs($sStamp - $tStamp) <= 20) {
                                        $isDup = true;
                                        break;
                                    }
                                }
                            }
                            if ($isDup) continue;
                            $seenBatch[] = $zcc;

                            $now = $zcc['createdAt'] ?? date('Y-m-d H:i:s');
                            $orderIdsJson = is_array($zcc['orderIds'] ?? null) ? json_encode($zcc['orderIds'], JSON_UNESCAPED_UNICODE) : ($zcc['orderIds'] ?? '[]');
                            $zccStmt->execute([
                                $zcc['id'], $zcc['zoneId'] ?? '', $zcc['zoneName'] ?? '', $zcc['deliveryBoyId'] ?? '', $zcc['deliveryBoyName'] ?? '', $zcc['totalCollected'] ?? 0, $zcc['amountReceived'] ?? 0, $zcc['remainingDue'] ?? 0, $zcc['status'] ?? 'full', $zcc['notes'] ?? '', $zcc['closedBy'] ?? '', $orderIdsJson, $now,
                                $zcc['zoneId'] ?? '', $zcc['zoneName'] ?? '', $zcc['deliveryBoyId'] ?? '', $zcc['deliveryBoyName'] ?? '', $zcc['totalCollected'] ?? 0, $zcc['amountReceived'] ?? 0, $zcc['remainingDue'] ?? 0, $zcc['status'] ?? 'full', $zcc['notes'] ?? '', $zcc['closedBy'] ?? '', $orderIdsJson
                            ]);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 16. Min Order Limit
            if (isset($data['minOrderLimit'])) {
                try {
                    $limitVal = (string)(int)$data['minOrderLimit'];
                    $pdo->prepare("INSERT INTO settings (key_name, value) VALUES ('min_order_limit', ?) ON DUPLICATE KEY UPDATE value = ?")->execute([$limitVal, $limitVal]);
                } catch (Throwable $e) {}
            }

            // 17. Custom Packing Units
            if (isset($data['customPackingUnits']) && is_array($data['customPackingUnits'])) {
                try {
                    $encodedUnits = json_encode(array_values(array_unique(array_filter($data['customPackingUnits']))), JSON_UNESCAPED_UNICODE);
                    $pdo->prepare("INSERT INTO settings (key_name, value) VALUES ('custom_packing_units', ?) ON DUPLICATE KEY UPDATE value = ?")->execute([$encodedUnits, $encodedUnits]);
                } catch (Throwable $e) {}
            }

            ob_clean();
            echo json_encode([
                "status" => "success",
                "message" => "Database synced successfully across all tables!",
                "timestamp" => date('Y-m-d H:i:s')
            ], JSON_UNESCAPED_UNICODE);
            exit();

        default:
            ob_clean();
            echo json_encode([
                "status" => "error",
                "message" => "Unknown or unsupported API action: " . htmlspecialchars($action)
            ], JSON_UNESCAPED_UNICODE);
            exit();
    }
} catch (Throwable $e) {
    ob_clean();
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "API database operation failed: " . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit();
}
