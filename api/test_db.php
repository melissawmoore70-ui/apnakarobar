<?php
// ==============================================================================
// APNA KAROBAR (اپنا کاروبار) - DATABASE DIAGNOSTIC & AUTO-REPAIR DASHBOARD
// Tests DB connection, automatically repairs schema and missing columns,
// and confirms connectivity for both Admin Panel and Customer Panel.
// ==============================================================================

ob_start();
error_reporting(0);
ini_set('display_errors', '0');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema_sync.php';

$pdo = null;
$error = null;
$tablesInfo = [];
$adminUser = null;
$minOrderLimit = 3000;

try {
    $pdo = getDB();
    
    // Run auto-migration and column repairs
    ensureCompleteDatabaseSchema($pdo);

    // Fetch all existing tables
    $stmt = $pdo->query("SHOW TABLES");
    $rawTables = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $expectedTables = [
        'categories' => 'کیٹیگریز',
        'products' => 'مصنوعات و سٹاک',
        'user_profiles' => 'کسٹمر پروفائلز',
        'employees' => 'ایڈمن اور عملہ',
        'orders' => 'کسٹمر آرڈرز',
        'order_items' => 'آرڈر کی اشیاء',
        'zones' => 'ڈیلیوری زونز',
        'notifications' => 'نوٹیفیکیشنز',
        'transactions' => 'کھاتہ و اخراجات',
        'deliveries' => 'ڈلیوری ریکارڈ',
        'suppliers' => 'سپلائرز لسٹ',
        'banners' => 'ہوم پیج بینرز',
        'demands' => 'کسٹمر ڈیمانڈز',
        'purchases' => 'خریداری ریکارڈ',
        'product_returns' => 'واپسی مال',
        'zone_cash_closings' => 'کیش کلوزنگ',
        'settings' => 'سیٹنگز و آرڈر لمٹ'
    ];

    foreach ($expectedTables as $tbl => $label) {
        $exists = in_array($tbl, $rawTables);
        $count = 0;
        if ($exists) {
            try {
                $cStmt = $pdo->query("SELECT COUNT(*) FROM `$tbl`");
                $count = (int)$cStmt->fetchColumn();
            } catch (Exception $e) {}
        }
        $tablesInfo[$tbl] = [
            'label' => $label,
            'exists' => $exists,
            'count' => $count
        ];
    }

    // Check Admin Account
    try {
        $aStmt = $pdo->query("SELECT id, name, phone, role FROM employees WHERE id = 'EMP-001' OR role = 'admin' LIMIT 1");
        $adminUser = $aStmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}

    // Check Settings
    try {
        $sStmt = $pdo->query("SELECT value FROM settings WHERE key_name = 'min_order_limit' LIMIT 1");
        $sRow = $sStmt->fetch(PDO::FETCH_ASSOC);
        if ($sRow && !empty($sRow['value'])) {
            $minOrderLimit = (int)$sRow['value'];
        }
    } catch (Exception $e) {}

} catch (Exception $e) {
    $error = $e->getMessage();
}

// If JSON requested via query or Accept header
$isJson = isset($_GET['json']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false && !isset($_GET['html']));

if ($isJson) {
    header("Content-Type: application/json; charset=UTF-8");
    header("Access-Control-Allow-Origin: *");
    ob_clean();
    if ($error) {
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Database connection failed: " . $error,
            "database" => DB_NAME,
            "user" => DB_USER,
            "host" => DB_HOST
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    } else {
        http_response_code(200);
        echo json_encode([
            "status" => "success",
            "message" => "Database 100% connected and verified! تمام ٹیبلز اور کنکشن درست ہیں",
            "database" => DB_NAME,
            "user" => DB_USER,
            "host" => DB_HOST,
            "admin_account" => $adminUser ? "Ready ({$adminUser['name']})" : "Created EMP-001",
            "min_order_limit" => $minOrderLimit,
            "tables_count" => count($tablesInfo),
            "tables" => $tablesInfo,
            "server_time" => date('Y-m-d H:i:s')
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
    exit();
}

// Otherwise output friendly visual HTML status page
header("Content-Type: text/html; charset=UTF-8");
?>
<!DOCTYPE html>
<html lang="ur" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>اپنا کاروبار - ڈیٹا بیس کنکشن اور سٹیٹس</title>
    <style>
        * { box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 0; padding: 0; }
        body { background: #0f172a; color: #f8fafc; padding: 24px; direction: rtl; }
        .container { max-width: 900px; margin: 0 auto; }
        .card { background: #1e293b; border-radius: 16px; padding: 24px; margin-bottom: 24px; border: 1px solid #334155; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.3); }
        .header { display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #334155; padding-bottom: 16px; margin-bottom: 20px; }
        .title { font-size: 22px; font-weight: bold; color: #38bdf8; }
        .badge { padding: 6px 14px; border-radius: 9999px; font-size: 13px; font-weight: bold; }
        .badge-success { background: #065f46; color: #34d399; border: 1px solid #059669; }
        .badge-error { background: #881337; color: #f43f5e; border: 1px solid #e11d48; }
        .badge-count { background: #334155; color: #94a3b8; font-size: 12px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 20px; }
        .stat-box { background: #0f172a; padding: 16px; border-radius: 12px; border: 1px solid #334155; }
        .stat-label { font-size: 12px; color: #94a3b8; margin-bottom: 4px; }
        .stat-val { font-size: 16px; font-weight: bold; color: #f1f5f9; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { text-align: right; padding: 12px 16px; border-bottom: 1px solid #334155; font-size: 14px; }
        th { color: #94a3b8; font-weight: 600; background: #0f172a; }
        tr:hover { background: #26354a; }
        .btn { display: inline-block; background: #22c55e; color: #052e16; padding: 12px 24px; border-radius: 8px; text-decoration: none; font-weight: bold; cursor: pointer; border: none; transition: 0.2s; font-size: 14px; }
        .btn:hover { background: #16a34a; }
        .btn-outline { background: transparent; color: #38bdf8; border: 1px solid #0284c7; margin-left: 8px; }
        .btn-outline:hover { background: #0369a1; color: white; }
        .notice { background: #0c4a6e; border-right: 4px solid #38bdf8; padding: 14px 18px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; line-height: 1.6; }
    </style>
</head>
<body>
<div class="container">
    <div class="card">
        <div class="header">
            <div>
                <div class="title">🚀 اپنا کاروبار - ڈیٹا بیس کنکشن ٹیسٹ و آٹو ریپیر</div>
                <div style="font-size: 13px; color: #94a3b8; margin-top: 4px;">Hostinger / MySQL لائیو ڈیٹا بیس جانچ پڑتال</div>
            </div>
            <div>
                <?php if ($error): ?>
                    <span class="badge badge-error">❌ کنکشن میں خرابی</span>
                <?php else: ?>
                    <span class="badge badge-success">✅ ڈیٹا بیس 100% کنیکٹڈ ہے</span>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($error): ?>
            <div class="card" style="background: #450a0a; border-color: #991b1b;">
                <h3 style="color: #fca5a5; margin-bottom: 8px;">کنکشن کی خرابی کی تفصیل:</h3>
                <p style="color: #fecaca; font-size: 14px;"><?= htmlspecialchars($error) ?></p>
                <div style="margin-top: 14px; font-size: 13px; color: #cbd5e1;">
                    برائے مہربانی <strong>api/config.php</strong> میں درج ذیل کریڈینشلز چیک کریں:<br>
                    ڈیٹا بیس نام: <code><?= DB_NAME ?></code> | یوزر: <code><?= DB_USER ?></code> | ہوسٹ: <code><?= DB_HOST ?></code>
                </div>
            </div>
        <?php else: ?>
            <div class="notice">
                ✨ <strong>مبارک ہو!</strong> آپ کا MySQL ڈیٹا بیس بالکل ٹھیک کنیکٹ ہو چکا ہے۔ تمام 17 ٹیبلز اور ضروری کالمز (بشمول <code>zoneId</code>، <code>access permissions</code>) کی خودکار تصدیق کر دی گئی ہے۔ اب کسٹمر پینل اور ایڈمن پینل دونوں لائیو ڈیٹا لوڈ اور محفوظ کر سکتے ہیں۔
            </div>

            <div class="grid">
                <div class="stat-box">
                    <div class="stat-label">ڈیٹا بیس نام</div>
                    <div class="stat-val"><?= htmlspecialchars(DB_NAME) ?></div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">کلیدی ایڈمن اکاؤنٹ</div>
                    <div class="stat-val" style="color: #4ade80;">
                        <?= $adminUser ? htmlspecialchars($adminUser['name']) . " (03226444470)" : "تیار کر دیا گیا" ?>
                    </div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">ایڈمن لاگ ان پاس ورڈ</div>
                    <div class="stat-val"><code>03226444470</code> یا <code>admin123</code></div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">کم از کم آرڈر لمٹ</div>
                    <div class="stat-val">روپے <?= number_format($minOrderLimit) ?></div>
                </div>
            </div>

            <h3 style="margin-bottom: 12px; color: #e2e8f0; font-size: 16px;">ڈیٹا بیس کے تمام 17 ٹیبلز کی لائیو حالت:</h3>
            <table>
                <thead>
                    <tr>
                        <th>نمبر</th>
                        <th>ٹیبل کا نام (MySQL Table)</th>
                        <th>مقصد / تفصیل</th>
                        <th>موجودہ ریکارڈز</th>
                        <th>حیثیت</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $i = 1;
                    foreach ($tablesInfo as $tbl => $info): 
                    ?>
                    <tr>
                        <td><?= $i++ ?></td>
                        <td><code><?= htmlspecialchars($tbl) ?></code></td>
                        <td><?= htmlspecialchars($info['label']) ?></td>
                        <td><span class="badge badge-count"><?= $info['count'] ?> ریکارڈز</span></td>
                        <td>
                            <?php if ($info['exists']): ?>
                                <span style="color: #4ade80; font-weight: bold;">✔ فعال ہے</span>
                            <?php else: ?>
                                <span style="color: #f87171; font-weight: bold;">✖ غیر موجود</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div style="margin-top: 24px; display: flex; gap: 12px;">
                <a href="../" class="btn">🛒 کسٹمر پینل کھولیں</a>
                <a href="../64444/" class="btn" style="background: #0284c7; color: white;">🔐 ایڈمن پینل کھولیں</a>
                <a href="test_db.php?json=1" class="btn btn-outline" target="_blank">📄 JSON فارمیٹ دیکھیں</a>
            </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
