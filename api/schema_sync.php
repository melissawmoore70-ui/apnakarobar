<?php
// ==============================================================================
// APNA KAROBAR (اپنا کاروبار) - DATABASE SCHEMA & COLUMN AUTO-MIGRATOR
// Ensures all 17 tables and all required columns exist in MySQL / Hostinger
// ==============================================================================

function ensureCompleteDatabaseSchema($pdo) {
    if (!$pdo) return false;

    // --------------------------------------------------------------------------
    // 1. CREATE ALL 17 TABLES IF THEY DO NOT EXIST
    // --------------------------------------------------------------------------
    $tablesSql = "
            CREATE TABLE IF NOT EXISTS `categories` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `name` VARCHAR(255) NOT NULL,
                `image` LONGTEXT DEFAULT NULL,
                `createdAt` VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `products` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `name` VARCHAR(255) NOT NULL,
                `brand` VARCHAR(255) DEFAULT NULL,
                `categoryId` VARCHAR(100) DEFAULT NULL,
                `category` VARCHAR(100) DEFAULT NULL,
                `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `wholesalePrice` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `purchaseRate` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `costPrice` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `stock` INT NOT NULL DEFAULT 0,
                `unit` VARCHAR(50) DEFAULT 'پیکٹ',
                `image` LONGTEXT DEFAULT NULL,
                `limit` INT DEFAULT NULL,
                `packingSize` VARCHAR(100) DEFAULT NULL,
                `createdAt` VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `user_profiles` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `name` VARCHAR(255) NOT NULL,
                `whatsapp` VARCHAR(50) NOT NULL,
                `shopName` VARCHAR(255) DEFAULT '',
                `shopAddress` VARCHAR(255) DEFAULT NULL,
                `cnic` VARCHAR(50) DEFAULT '',
                `password` VARCHAR(255) DEFAULT '',
                `lat` DECIMAL(10,8) DEFAULT NULL,
                `lng` DECIMAL(11,8) DEFAULT NULL,
                `zoneId` VARCHAR(100) DEFAULT '',
                `zoneName` VARCHAR(255) DEFAULT '',
                `createdAt` VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `employees` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `name` VARCHAR(255) NOT NULL,
                `phone` VARCHAR(50) NOT NULL,
                `password` VARCHAR(255) NOT NULL,
                `role` VARCHAR(50) NOT NULL DEFAULT 'delivery',
                `zoneId` VARCHAR(100) DEFAULT '',
                `zoneName` VARCHAR(255) DEFAULT '',
                `access_dashboard` TINYINT(1) DEFAULT 1,
                `access_products` TINYINT(1) DEFAULT 1,
                `access_categories` TINYINT(1) DEFAULT 1,
                `access_orders` TINYINT(1) DEFAULT 1,
                `access_stock` TINYINT(1) DEFAULT 1,
                `access_finance` TINYINT(1) DEFAULT 1,
                `access_stockmgr` TINYINT(1) DEFAULT 1,
                `access_zones` TINYINT(1) DEFAULT 1,
                `access_employees` TINYINT(1) DEFAULT 1,
                `access_demands` TINYINT(1) DEFAULT 1,
                `access_notifications` TINYINT(1) DEFAULT 1,
                `access_users` TINYINT(1) DEFAULT 1,
                `access_backup` TINYINT(1) DEFAULT 1,
                `access_delivery` TINYINT(1) DEFAULT 1,
                `createdAt` VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `orders` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `status` VARCHAR(50) NOT NULL DEFAULT 'pending',
                `shopName` VARCHAR(255) DEFAULT '',
                `shopAddress` TEXT DEFAULT NULL,
                `shopPhone` VARCHAR(50) NOT NULL,
                `userId` VARCHAR(100) DEFAULT '',
                `userName` VARCHAR(255) DEFAULT '',
                `cnic` VARCHAR(50) DEFAULT '',
                `paymentMethod` VARCHAR(50) DEFAULT 'cash',
                `paymentImage` LONGTEXT DEFAULT NULL,
                `deliveryPaymentImage` LONGTEXT DEFAULT NULL,
                `cancelExplanation` TEXT DEFAULT NULL,
                `paymentCleared` TINYINT(1) DEFAULT 0,
                `paymentClearedAt` VARCHAR(100) DEFAULT NULL,
                `deliveryBoyId` VARCHAR(100) DEFAULT '',
                `deliveryBoyName` VARCHAR(255) DEFAULT '',
                `zoneId` VARCHAR(100) DEFAULT '',
                `zoneName` VARCHAR(255) DEFAULT '',
                `createdAt` VARCHAR(100) DEFAULT NULL,
                `updatedAt` VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `order_items` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `orderId` VARCHAR(100) NOT NULL,
                `productId` VARCHAR(100) NOT NULL,
                `productName` VARCHAR(255) NOT NULL,
                `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `quantity` INT NOT NULL DEFAULT 1,
                `unit` VARCHAR(50) DEFAULT NULL,
                `image` LONGTEXT DEFAULT NULL,
                INDEX (`orderId`),
                INDEX (`productId`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `cash_collections` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `orderId` VARCHAR(100) NOT NULL,
                `orderNumber` VARCHAR(100) DEFAULT '',
                `shopName` VARCHAR(255) DEFAULT '',
                `customerName` VARCHAR(255) DEFAULT '',
                `shopPhone` VARCHAR(50) DEFAULT '',
                `deliveryBoyId` VARCHAR(100) DEFAULT '',
                `deliveryBoyName` VARCHAR(255) DEFAULT '',
                `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `paymentMethod` VARCHAR(50) DEFAULT 'cash',
                `status` VARCHAR(50) DEFAULT 'collected',
                `notes` TEXT DEFAULT NULL,
                `collectedAt` VARCHAR(100) DEFAULT NULL,
                `createdAt` VARCHAR(100) DEFAULT NULL,
                `updatedAt` VARCHAR(100) DEFAULT NULL,
                INDEX (`orderId`),
                INDEX (`deliveryBoyId`),
                INDEX (`status`),
                INDEX (`createdAt`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `sales` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `orderId` VARCHAR(100) NOT NULL,
                `shopName` VARCHAR(255) DEFAULT '',
                `customerName` VARCHAR(255) DEFAULT '',
                `shopPhone` VARCHAR(50) DEFAULT '',
                `zoneId` VARCHAR(100) DEFAULT '',
                `zoneName` VARCHAR(255) DEFAULT '',
                `totalAmount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `totalItems` INT NOT NULL DEFAULT 1,
                `paymentMethod` VARCHAR(50) DEFAULT 'cash',
                `status` VARCHAR(50) DEFAULT 'completed',
                `itemsDetail` LONGTEXT DEFAULT NULL,
                `saleDate` VARCHAR(100) DEFAULT NULL,
                `createdAt` VARCHAR(100) DEFAULT NULL,
                `updatedAt` VARCHAR(100) DEFAULT NULL,
                INDEX (`orderId`),
                INDEX (`status`),
                INDEX (`saleDate`),
                INDEX (`createdAt`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `costs` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `orderId` VARCHAR(100) NOT NULL,
                `shopName` VARCHAR(255) DEFAULT '',
                `salesAmount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `totalCost` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `costBreakdown` LONGTEXT DEFAULT NULL,
                `costDate` VARCHAR(100) DEFAULT NULL,
                `createdAt` VARCHAR(100) DEFAULT NULL,
                `updatedAt` VARCHAR(100) DEFAULT NULL,
                INDEX (`orderId`),
                INDEX (`createdAt`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `gross_profits` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `orderId` VARCHAR(100) NOT NULL,
                `shopName` VARCHAR(255) DEFAULT '',
                `salesAmount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `costAmount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `grossProfit` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `profitMargin` DECIMAL(5,2) DEFAULT 0.00,
                `status` VARCHAR(50) DEFAULT 'completed',
                `orderDate` VARCHAR(100) DEFAULT NULL,
                `createdAt` VARCHAR(100) DEFAULT NULL,
                `updatedAt` VARCHAR(100) DEFAULT NULL,
                INDEX (`orderId`),
                INDEX (`status`),
                INDEX (`orderDate`),
                INDEX (`createdAt`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `zones` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `name` VARCHAR(255) NOT NULL,
                `area` TEXT DEFAULT NULL,
                `deliveryBoyId` VARCHAR(100) DEFAULT '',
                `deliveryBoyName` VARCHAR(255) DEFAULT '',
                `lat` DECIMAL(10,8) DEFAULT NULL,
                `lng` DECIMAL(11,8) DEFAULT NULL,
                `radius` DECIMAL(10,2) DEFAULT 5.00
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `notifications` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `title` VARCHAR(255) DEFAULT NULL,
                `message` TEXT NOT NULL,
                `image` LONGTEXT DEFAULT NULL,
                `buttonText` VARCHAR(100) DEFAULT 'ٹھیک ہے',
                `showOnHome` TINYINT(1) DEFAULT 1,
                `isActive` TINYINT(1) DEFAULT 1,
                `createdAt` VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `transactions` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `type` VARCHAR(50) NOT NULL,
                `description` TEXT DEFAULT NULL,
                `category` VARCHAR(100) DEFAULT '',
                `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `data` LONGTEXT DEFAULT NULL,
                `createdAt` VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `deliveries` (
                `orderId` VARCHAR(100) NOT NULL PRIMARY KEY,
                `deliveryBoyId` VARCHAR(100) NOT NULL,
                `deliveryBoyName` VARCHAR(255) DEFAULT '',
                `status` VARCHAR(50) DEFAULT 'assigned',
                `lat` DECIMAL(10,8) DEFAULT NULL,
                `lng` DECIMAL(11,8) DEFAULT NULL,
                `assignedAt` VARCHAR(100) DEFAULT NULL,
                `deliveryPaymentImage` LONGTEXT DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `suppliers` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `name` VARCHAR(255) NOT NULL,
                `phone` VARCHAR(50) DEFAULT '',
                `address` TEXT DEFAULT NULL,
                `createdAt` VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `banners` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `image` LONGTEXT NOT NULL,
                `title` VARCHAR(255) DEFAULT '',
                `createdAt` VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `demands` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `productId` VARCHAR(100) NOT NULL,
                `productName` VARCHAR(255) NOT NULL,
                `userName` VARCHAR(255) DEFAULT '',
                `userPhone` VARCHAR(50) DEFAULT '',
                `createdAt` VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `purchases` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `productId` VARCHAR(100) NOT NULL,
                `productName` VARCHAR(255) NOT NULL,
                `qty` INT NOT NULL DEFAULT 0,
                `unit` VARCHAR(50) DEFAULT 'پیکٹ',
                `rate` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `orderNumber` VARCHAR(100) DEFAULT '',
                `supplier` VARCHAR(255) DEFAULT '',
                `image` LONGTEXT DEFAULT NULL,
                `categoryId` VARCHAR(100) DEFAULT NULL,
                `category` VARCHAR(100) DEFAULT NULL,
                `saleRate` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `createdAt` VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `product_returns` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `type` VARCHAR(50) NOT NULL DEFAULT 'customer',
                `partyName` VARCHAR(255) DEFAULT '',
                `partyId` VARCHAR(100) DEFAULT '',
                `productId` VARCHAR(100) NOT NULL,
                `productName` VARCHAR(255) NOT NULL,
                `qty` INT NOT NULL DEFAULT 1,
                `rate` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `totalAmount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `reason` TEXT DEFAULT NULL,
                `createdAt` VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `zone_cash_closings` (
                `id` VARCHAR(100) NOT NULL PRIMARY KEY,
                `zoneId` VARCHAR(100) DEFAULT '',
                `zoneName` VARCHAR(255) DEFAULT '',
                `deliveryBoyId` VARCHAR(100) DEFAULT '',
                `deliveryBoyName` VARCHAR(255) DEFAULT '',
                `totalCollected` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `amountReceived` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `remainingDue` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `status` VARCHAR(50) DEFAULT 'full',
                `notes` TEXT DEFAULT NULL,
                `closedBy` VARCHAR(255) DEFAULT '',
                `orderIds` LONGTEXT DEFAULT NULL,
                `createdAt` VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `settings` (
                `key_name` VARCHAR(100) NOT NULL PRIMARY KEY,
                `value` TEXT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `deleted_items` (
                `id` VARCHAR(100) NOT NULL,
                `type` VARCHAR(50) NOT NULL,
                `deletedAt` VARCHAR(100) DEFAULT NULL,
                PRIMARY KEY (`id`, `type`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";
    foreach (explode(';', $tablesSql) as $stmtSingle) {
        $stmtSingle = trim($stmtSingle);
        if (!empty($stmtSingle)) {
            try {
                $pdo->exec($stmtSingle);
            } catch (Throwable $e) {}
        }
    }

    // --------------------------------------------------------------------------
    // 2. DYNAMIC COLUMN DETECTION & AUTO-ALTER
    // (پرانے ڈیٹا بیس کے ٹیبلز میں غیر موجود کالمز کا خودکار اضافہ)
    // --------------------------------------------------------------------------
    
    // Helper function to check and add missing column
    $addColumnIfNotExists = function($table, $column, $definition) use ($pdo) {
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
            if ($stmt && $stmt->rowCount() === 0) {
                $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
            }
        } catch (Throwable $e) {}
    };

    // Employees table columns
    $addColumnIfNotExists('employees', 'zoneId', "VARCHAR(100) DEFAULT ''");
    $addColumnIfNotExists('employees', 'zoneName', "VARCHAR(255) DEFAULT ''");
    $addColumnIfNotExists('employees', 'phone', "VARCHAR(50) NOT NULL DEFAULT ''");
    $addColumnIfNotExists('employees', 'password', "VARCHAR(255) NOT NULL DEFAULT ''");
    $addColumnIfNotExists('employees', 'role', "VARCHAR(50) NOT NULL DEFAULT 'delivery'");
    $addColumnIfNotExists('employees', 'createdAt', "VARCHAR(100) DEFAULT NULL");
    $empPermissions = [
        'access_dashboard', 'access_products', 'access_categories', 'access_orders',
        'access_stock', 'access_finance', 'access_stockmgr', 'access_zones',
        'access_employees', 'access_demands', 'access_notifications', 'access_users',
        'access_backup', 'access_delivery'
    ];
    foreach ($empPermissions as $perm) {
        $addColumnIfNotExists('employees', $perm, "TINYINT(1) DEFAULT 1");
    }

    // User Profiles table columns
    $addColumnIfNotExists('user_profiles', 'shopAddress', "VARCHAR(255) DEFAULT NULL");
    $addColumnIfNotExists('user_profiles', 'password', "VARCHAR(255) DEFAULT ''");
    $addColumnIfNotExists('user_profiles', 'lat', "DECIMAL(10,8) DEFAULT NULL");
    $addColumnIfNotExists('user_profiles', 'lng', "DECIMAL(11,8) DEFAULT NULL");
    $addColumnIfNotExists('user_profiles', 'zoneId', "VARCHAR(100) DEFAULT ''");
    $addColumnIfNotExists('user_profiles', 'zoneName', "VARCHAR(255) DEFAULT ''");
    $addColumnIfNotExists('user_profiles', 'createdAt', "VARCHAR(100) DEFAULT NULL");

    // Products table columns
    $addColumnIfNotExists('products', 'brand', "VARCHAR(255) DEFAULT NULL");
    $addColumnIfNotExists('products', 'categoryId', "VARCHAR(100) DEFAULT NULL");
    $addColumnIfNotExists('products', 'category', "VARCHAR(100) DEFAULT NULL");
    $addColumnIfNotExists('products', 'price', "DECIMAL(10,2) NOT NULL DEFAULT 0.00");
    $addColumnIfNotExists('products', 'wholesalePrice', "DECIMAL(10,2) NOT NULL DEFAULT 0.00");
    $addColumnIfNotExists('products', 'purchaseRate', "DECIMAL(10,2) NOT NULL DEFAULT 0.00");
    $addColumnIfNotExists('products', 'costPrice', "DECIMAL(10,2) NOT NULL DEFAULT 0.00");
    $addColumnIfNotExists('products', 'stock', "INT NOT NULL DEFAULT 0");
    $addColumnIfNotExists('products', 'unit', "VARCHAR(50) DEFAULT 'پیکٹ'");
    $addColumnIfNotExists('products', 'image', "LONGTEXT DEFAULT NULL");
    $addColumnIfNotExists('products', 'limit', "INT DEFAULT NULL");
    $addColumnIfNotExists('products', 'packingSize', "VARCHAR(100) DEFAULT NULL");
    $addColumnIfNotExists('products', 'createdAt', "VARCHAR(100) DEFAULT NULL");
    $addColumnIfNotExists('products', 'updatedAt', "VARCHAR(100) DEFAULT NULL");

    // Ensure default wholesale categories exist in categories table if empty
    try {
        $catCount = (int)$pdo->query("SELECT COUNT(*) FROM `categories`")->fetchColumn();
        if ($catCount === 0) {
            $pdo->exec("
                INSERT INTO `categories` (`id`, `name`, `image`, `createdAt`) VALUES
                ('cat1', 'تمباکو کی مصنوعات', 'https://images.unsplash.com/photo-1626806787426-5910811b6325?auto=format&fit=crop&q=80&w=600', NOW()),
                ('cat2', 'مشروبات و کولڈ ڈرنکس', 'https://images.unsplash.com/photo-1622483767028-3f66f32aef97?auto=format&fit=crop&q=80&w=600', NOW()),
                ('cat3', 'بیکری و کنفیکشنری', 'https://images.unsplash.com/photo-1509440159596-0249088772ff?auto=format&fit=crop&q=80&w=600', NOW()),
                ('cat4', 'بسکٹ، نمکو اور اسنیکس', 'https://images.unsplash.com/photo-1558961309-dbdf000302c6?auto=format&fit=crop&q=80&w=600', NOW()),
                ('cat5', 'کوکنگ آئل، گھی و دالیں', 'https://images.unsplash.com/photo-1474979266404-7eaacbcd87c5?auto=format&fit=crop&q=80&w=600', NOW()),
                ('cat6', 'چائے، دودھ و مصالحہ جات', 'https://images.unsplash.com/photo-1576092768241-dec231879fc3?auto=format&fit=crop&q=80&w=600', NOW()),
                ('cat7', 'صابن، سرف اور صفائی', 'https://images.unsplash.com/photo-1583947215259-38e31be8751f?auto=format&fit=crop&q=80&w=600', NOW())
                ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);
            ");
        }
    } catch (Throwable $eCatSeed) {}

    // Categories table columns
    $addColumnIfNotExists('categories', 'image', "LONGTEXT DEFAULT NULL");
    $addColumnIfNotExists('categories', 'createdAt', "VARCHAR(100) DEFAULT NULL");

    // Purchases table columns
    $addColumnIfNotExists('purchases', 'image', "LONGTEXT DEFAULT NULL");
    $addColumnIfNotExists('purchases', 'categoryId', "VARCHAR(100) DEFAULT NULL");
    $addColumnIfNotExists('purchases', 'category', "VARCHAR(100) DEFAULT NULL");
    $addColumnIfNotExists('purchases', 'saleRate', "DECIMAL(10,2) NOT NULL DEFAULT 0.00");
    try { $pdo->exec("ALTER TABLE `purchases` MODIFY COLUMN `image` LONGTEXT DEFAULT NULL"); } catch (Throwable $e) {}

    // Ensure all image and text payload columns are LONGTEXT so large base64 photos never fail
    try { $pdo->exec("ALTER TABLE `products` MODIFY COLUMN `image` LONGTEXT DEFAULT NULL"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE `categories` MODIFY COLUMN `image` LONGTEXT DEFAULT NULL"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE `purchases` MODIFY COLUMN `image` LONGTEXT DEFAULT NULL"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE `notifications` MODIFY COLUMN `image` LONGTEXT DEFAULT NULL"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE `banners` MODIFY COLUMN `image` LONGTEXT NOT NULL"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE `orders` MODIFY COLUMN `paymentImage` LONGTEXT DEFAULT NULL"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE `orders` MODIFY COLUMN `deliveryPaymentImage` LONGTEXT DEFAULT NULL"); } catch (Throwable $e) {}

    // Orders table columns
    $addColumnIfNotExists('orders', 'deliveryPaymentImage', "LONGTEXT DEFAULT NULL");
    $addColumnIfNotExists('orders', 'cancelExplanation', "TEXT DEFAULT NULL");
    $addColumnIfNotExists('orders', 'paymentCleared', "TINYINT(1) DEFAULT 0");
    $addColumnIfNotExists('orders', 'paymentClearedAt', "VARCHAR(100) DEFAULT NULL");
    $addColumnIfNotExists('orders', 'deliveryBoyId', "VARCHAR(100) DEFAULT ''");
    $addColumnIfNotExists('orders', 'deliveryBoyName', "VARCHAR(255) DEFAULT ''");
    $addColumnIfNotExists('orders', 'zoneId', "VARCHAR(100) DEFAULT ''");
    $addColumnIfNotExists('orders', 'zoneName', "VARCHAR(255) DEFAULT ''");
    $addColumnIfNotExists('orders', 'updatedAt', "VARCHAR(100) DEFAULT NULL");
    $addColumnIfNotExists('orders', 'createdAt', "VARCHAR(100) DEFAULT NULL");

    // Deliveries table columns
    $addColumnIfNotExists('deliveries', 'deliveryPaymentImage', "LONGTEXT DEFAULT NULL");

    // Zones table columns
    $addColumnIfNotExists('zones', 'deliveryBoyId', "VARCHAR(100) DEFAULT ''");
    $addColumnIfNotExists('zones', 'deliveryBoyName', "VARCHAR(255) DEFAULT ''");
    $addColumnIfNotExists('zones', 'lat', "DECIMAL(10,8) DEFAULT NULL");
    $addColumnIfNotExists('zones', 'lng', "DECIMAL(11,8) DEFAULT NULL");
    $addColumnIfNotExists('zones', 'radius', "DECIMAL(10,2) DEFAULT 5.00");

    // Banners table columns
    $addColumnIfNotExists('banners', 'title', "VARCHAR(255) DEFAULT ''");
    $addColumnIfNotExists('banners', 'createdAt', "VARCHAR(100) DEFAULT NULL");

    // Notifications table columns
    $addColumnIfNotExists('notifications', 'buttonText', "VARCHAR(100) DEFAULT 'ٹھیک ہے'");
    $addColumnIfNotExists('notifications', 'showOnHome', "TINYINT(1) DEFAULT 1");
    $addColumnIfNotExists('notifications', 'isActive', "TINYINT(1) DEFAULT 1");

    // --------------------------------------------------------------------------
    // 3. ENSURE DEFAULT ADMIN SEED EXISTS
    // --------------------------------------------------------------------------
    try {
        $adminCheck = $pdo->query("SELECT id FROM employees WHERE id = 'EMP-001' OR role = 'admin' LIMIT 1")->fetch();
        if (!$adminCheck) {
            $now = date('Y-m-d H:i:s');
            $pdo->exec("INSERT INTO employees (
                id, name, phone, password, role, zoneId, zoneName,
                access_dashboard, access_products, access_categories, access_orders, access_stock,
                access_finance, access_stockmgr, access_zones, access_employees, access_demands,
                access_notifications, access_users, access_backup, access_delivery, createdAt
            ) VALUES (
                'EMP-001', 'کلیدی ایڈمن', '03226444470', '03226444470', 'admin', '', '',
                1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, '$now'
            )");
        }
    } catch (Throwable $e) {}

    // --------------------------------------------------------------------------
    // 4. ENSURE SETTINGS RECORD
    // --------------------------------------------------------------------------
    try {
        $setCheck = $pdo->query("SELECT value FROM settings WHERE key_name = 'min_order_limit' LIMIT 1")->fetch();
        if (!$setCheck) {
            $pdo->exec("INSERT INTO settings (key_name, value) VALUES ('min_order_limit', '3000') ON DUPLICATE KEY UPDATE value = '3000'");
        }
    } catch (Throwable $e) {}

    // --------------------------------------------------------------------------
    // 5. CASCADE CLEANUP OF ORPHANED ROWS & BLACKLIST LOGGING WHEN ORDERS DELETED
    // --------------------------------------------------------------------------
    try {
        $orphanStmt = $pdo->query("SELECT DISTINCT orderId FROM (
            SELECT orderId FROM order_items WHERE orderId NOT IN (SELECT id FROM orders)
            UNION
            SELECT orderId FROM sales WHERE orderId NOT IN (SELECT id FROM orders)
            UNION
            SELECT orderId FROM costs WHERE orderId NOT IN (SELECT id FROM orders)
            UNION
            SELECT orderId FROM gross_profits WHERE orderId NOT IN (SELECT id FROM orders)
            UNION
            SELECT orderId FROM cash_collections WHERE orderId NOT IN (SELECT id FROM orders)
            UNION
            SELECT orderId FROM deliveries WHERE orderId NOT IN (SELECT id FROM orders)
        ) AS o WHERE orderId != ''");
        $orphans = $orphanStmt ? $orphanStmt->fetchAll(PDO::FETCH_COLUMN) : [];
        if (!empty($orphans)) {
            $insDel = $pdo->prepare("INSERT INTO deleted_items (id, type, deletedAt) VALUES (?, 'orders', NOW()) ON DUPLICATE KEY UPDATE deletedAt=NOW()");
            foreach ($orphans as $orphanId) {
                if (!empty($orphanId)) $insDel->execute([$orphanId]);
            }
        }
        $pdo->exec("DELETE FROM order_items WHERE orderId NOT IN (SELECT id FROM orders)");
        $pdo->exec("DELETE FROM sales WHERE orderId NOT IN (SELECT id FROM orders)");
        $pdo->exec("DELETE FROM costs WHERE orderId NOT IN (SELECT id FROM orders)");
        $pdo->exec("DELETE FROM gross_profits WHERE orderId NOT IN (SELECT id FROM orders)");
        $pdo->exec("DELETE FROM cash_collections WHERE orderId NOT IN (SELECT id FROM orders)");
        $pdo->exec("DELETE FROM deliveries WHERE orderId NOT IN (SELECT id FROM orders)");
    } catch (Throwable $e) {}

    // Ensure convenience views for singular table names
    try {
        $pdo->exec("CREATE OR REPLACE VIEW `cash_collection` AS SELECT * FROM `cash_collections`");
        $pdo->exec("CREATE OR REPLACE VIEW `cost` AS SELECT * FROM `costs`");
        $pdo->exec("CREATE OR REPLACE VIEW `gross_profit` AS SELECT * FROM `gross_profits`");
    } catch (Throwable $e) {}

    // Ensure database triggers for automatic cascade deletion
    try {
        $pdo->exec("DROP TRIGGER IF EXISTS `trg_orders_after_delete`");
        $pdo->exec("CREATE TRIGGER `trg_orders_after_delete` AFTER DELETE ON `orders` FOR EACH ROW BEGIN DELETE FROM `order_items` WHERE `orderId` = OLD.id; DELETE FROM `cash_collections` WHERE `orderId` = OLD.id; DELETE FROM `sales` WHERE `orderId` = OLD.id; DELETE FROM `costs` WHERE `orderId` = OLD.id; DELETE FROM `gross_profits` WHERE `orderId` = OLD.id; DELETE FROM `deliveries` WHERE `orderId` = OLD.id; INSERT INTO `deleted_items` (`id`, `type`, `deletedAt`) VALUES (OLD.id, 'orders', NOW()) ON DUPLICATE KEY UPDATE `deletedAt` = NOW(); END");
    } catch (Throwable $e) {}

    try {
        $pdo->exec("DROP TRIGGER IF EXISTS `trg_cash_collections_after_delete`");
        $pdo->exec("CREATE TRIGGER `trg_cash_collections_after_delete` AFTER DELETE ON `cash_collections` FOR EACH ROW BEGIN DELETE FROM `orders` WHERE `id` = OLD.orderId; DELETE FROM `order_items` WHERE `orderId` = OLD.orderId; DELETE FROM `sales` WHERE `orderId` = OLD.orderId; DELETE FROM `costs` WHERE `orderId` = OLD.orderId; DELETE FROM `gross_profits` WHERE `orderId` = OLD.orderId; DELETE FROM `deliveries` WHERE `orderId` = OLD.orderId; INSERT INTO `deleted_items` (`id`, `type`, `deletedAt`) VALUES (OLD.orderId, 'orders', NOW()) ON DUPLICATE KEY UPDATE `deletedAt` = NOW(); END");
    } catch (Throwable $e) {}

    try {
        $pdo->exec("DROP TRIGGER IF EXISTS `trg_sales_after_delete`");
        $pdo->exec("CREATE TRIGGER `trg_sales_after_delete` AFTER DELETE ON `sales` FOR EACH ROW BEGIN DELETE FROM `orders` WHERE `id` = OLD.orderId; DELETE FROM `order_items` WHERE `orderId` = OLD.orderId; DELETE FROM `cash_collections` WHERE `orderId` = OLD.orderId; DELETE FROM `costs` WHERE `orderId` = OLD.orderId; DELETE FROM `gross_profits` WHERE `orderId` = OLD.orderId; DELETE FROM `deliveries` WHERE `orderId` = OLD.orderId; INSERT INTO `deleted_items` (`id`, `type`, `deletedAt`) VALUES (OLD.orderId, 'orders', NOW()) ON DUPLICATE KEY UPDATE `deletedAt` = NOW(); END");
    } catch (Throwable $e) {}

    try {
        $pdo->exec("DROP TRIGGER IF EXISTS `trg_costs_after_delete`");
        $pdo->exec("CREATE TRIGGER `trg_costs_after_delete` AFTER DELETE ON `costs` FOR EACH ROW BEGIN DELETE FROM `orders` WHERE `id` = OLD.orderId; DELETE FROM `order_items` WHERE `orderId` = OLD.orderId; DELETE FROM `cash_collections` WHERE `orderId` = OLD.orderId; DELETE FROM `sales` WHERE `orderId` = OLD.orderId; DELETE FROM `gross_profits` WHERE `orderId` = OLD.orderId; DELETE FROM `deliveries` WHERE `orderId` = OLD.orderId; INSERT INTO `deleted_items` (`id`, `type`, `deletedAt`) VALUES (OLD.orderId, 'orders', NOW()) ON DUPLICATE KEY UPDATE `deletedAt` = NOW(); END");
    } catch (Throwable $e) {}

    try {
        $pdo->exec("DROP TRIGGER IF EXISTS `trg_gross_profits_after_delete`");
        $pdo->exec("CREATE TRIGGER `trg_gross_profits_after_delete` AFTER DELETE ON `gross_profits` FOR EACH ROW BEGIN DELETE FROM `orders` WHERE `id` = OLD.orderId; DELETE FROM `order_items` WHERE `orderId` = OLD.orderId; DELETE FROM `cash_collections` WHERE `orderId` = OLD.orderId; DELETE FROM `sales` WHERE `orderId` = OLD.orderId; DELETE FROM `costs` WHERE `orderId` = OLD.orderId; DELETE FROM `deliveries` WHERE `orderId` = OLD.orderId; INSERT INTO `deleted_items` (`id`, `type`, `deletedAt`) VALUES (OLD.orderId, 'orders', NOW()) ON DUPLICATE KEY UPDATE `deletedAt` = NOW(); END");
    } catch (Throwable $e) {}

    // --------------------------------------------------------------------------
    // 6. AUTO-BACKFILL EXISTING ORDERS INTO SALES, COSTS, GROSS_PROFITS, CASH_COLLECTIONS
    // --------------------------------------------------------------------------
    try {
        $existingOrders = $pdo->query("SELECT * FROM orders")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($existingOrders)) {
            $itemStmt = $pdo->prepare("SELECT productId, productName, price, quantity, unit FROM order_items WHERE orderId = ?");
            $saleStmt = $pdo->prepare("INSERT INTO sales (id, orderId, shopName, customerName, shopPhone, zoneId, zoneName, totalAmount, totalItems, paymentMethod, status, itemsDetail, saleDate, createdAt, updatedAt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE totalAmount=VALUES(totalAmount), status=VALUES(status), updatedAt=VALUES(updatedAt)");
            $costStmt = $pdo->prepare("INSERT INTO costs (id, orderId, shopName, salesAmount, totalCost, costBreakdown, costDate, createdAt, updatedAt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE salesAmount=VALUES(salesAmount), totalCost=VALUES(totalCost), updatedAt=VALUES(updatedAt)");
            $gpStmt = $pdo->prepare("INSERT INTO gross_profits (id, orderId, shopName, salesAmount, costAmount, grossProfit, profitMargin, status, orderDate, createdAt, updatedAt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE salesAmount=VALUES(salesAmount), costAmount=VALUES(costAmount), grossProfit=VALUES(grossProfit), profitMargin=VALUES(profitMargin), status=VALUES(status), updatedAt=VALUES(updatedAt)");
            $colStmt = $pdo->prepare("INSERT INTO cash_collections (id, orderId, orderNumber, shopName, customerName, shopPhone, deliveryBoyId, deliveryBoyName, amount, paymentMethod, status, notes, collectedAt, createdAt, updatedAt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE amount=VALUES(amount), status=VALUES(status), updatedAt=VALUES(updatedAt)");

            foreach ($existingOrders as $ord) {
                $oId = $ord['id'];
                $total = floatval($ord['total'] ?? 0);
                $createdAt = $ord['createdAt'] ?? date('Y-m-d H:i:s');
                $updatedAt = $ord['updatedAt'] ?? $createdAt;
                $shopName = $ord['shopName'] ?? '';
                $userName = $ord['userName'] ?? '';
                $shopPhone = $ord['shopPhone'] ?? '';
                $zoneId = $ord['zoneId'] ?? '';
                $zoneName = $ord['zoneName'] ?? '';
                $payMethod = strtolower($ord['paymentMethod'] ?? 'cash');
                $status = $ord['status'] ?? 'pending';

                $itemStmt->execute([$oId]);
                $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
                $totalItems = 0;
                $totalCost = 0;
                $costBreakdown = [];

                foreach ($items as $it) {
                    $qty = intval($it['quantity'] ?? 1);
                    $price = floatval($it['price'] ?? 0);
                    $totalItems += $qty;
                    $pRate = $price * 0.7; // default 70% cost
                    $lineCost = $pRate * $qty;
                    $totalCost += $lineCost;
                    $costBreakdown[] = [
                        'productId' => $it['productId'] ?? '',
                        'productName' => $it['productName'] ?? '',
                        'qty' => $qty,
                        'rate' => $pRate,
                        'totalCost' => $lineCost
                    ];
                }

                $grossProfit = $total - $totalCost;
                $margin = ($total > 0) ? round(($grossProfit / $total) * 100, 2) : 0;

                // 1. Sales
                $saleStmt->execute([
                    'sale_' . $oId, $oId, $shopName, $userName, $shopPhone, $zoneId, $zoneName, $total, $totalItems, $payMethod, $status, json_encode($items, JSON_UNESCAPED_UNICODE), $createdAt, $createdAt, $updatedAt
                ]);

                // 2. Costs
                $costStmt->execute([
                    'cost_' . $oId, $oId, $shopName, $total, $totalCost, json_encode($costBreakdown, JSON_UNESCAPED_UNICODE), $createdAt, $createdAt, $updatedAt
                ]);

                // 3. Gross Profits
                $gpStmt->execute([
                    'gp_' . $oId, $oId, $shopName, $total, $totalCost, $grossProfit, $margin, $status, $createdAt, $createdAt, $updatedAt
                ]);

                // 4. Cash Collections
                if ($payMethod === 'cash') {
                    $colStatus = !empty($ord['paymentCleared']) ? 'cleared' : ($status === 'delivered' ? 'collected' : 'pending');
                    $colStmt->execute([
                        'col_' . $oId, $oId, $oId, $shopName, $userName, $shopPhone, $ord['deliveryBoyId'] ?? '', $ord['deliveryBoyName'] ?? '', $total, 'cash', $colStatus, $ord['cancelExplanation'] ?? '', $createdAt, $createdAt, $updatedAt
                    ]);
                }
            }
        }
    } catch (Throwable $e) {}

    return true;
}

