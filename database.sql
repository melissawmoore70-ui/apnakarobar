-- ==============================================================================
-- APNA KAROBAR (اپنا کاروبار) - COMPLETE MYSQL DATABASE SCHEMA & TABLES
-- براہِ راست MySQL / phpMyAdmin کے SQL ٹیب میں پیسٹ (Paste) یا Import کرنے کے لیے فائل
-- ==============================================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

-- -----------------------------------------------------------------------------
-- 1. Categories Table (کیٹیگریز)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
  `id` VARCHAR(100) NOT NULL PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `image` LONGTEXT DEFAULT NULL,
  `createdAt` VARCHAR(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. Products Table (مصنوعات و ہول سیل سٹاک)
-- -----------------------------------------------------------------------------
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
  `createdAt` VARCHAR(100) DEFAULT NULL,
  `updatedAt` VARCHAR(100) DEFAULT NULL,
  INDEX (`categoryId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. Customer Profiles Table (کسٹمرز و دکاندار پروفائلز)
-- -----------------------------------------------------------------------------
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
  `createdAt` VARCHAR(100) DEFAULT NULL,
  INDEX (`whatsapp`),
  INDEX (`zoneId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. Employees Table (ایڈمنز، ملازمین اور ڈلیوری بوائز - تمام اختیارات کے ساتھ)
-- -----------------------------------------------------------------------------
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
  `createdAt` VARCHAR(100) DEFAULT NULL,
  INDEX (`phone`),
  INDEX (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5. Orders Table (کسٹمر آرڈرز)
-- -----------------------------------------------------------------------------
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
  `updatedAt` VARCHAR(100) DEFAULT NULL,
  INDEX (`status`),
  INDEX (`userId`),
  INDEX (`shopPhone`),
  INDEX (`deliveryBoyId`),
  INDEX (`zoneId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 6. Order Items Table (آرڈر کی تفصیلی اشیاء)
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- -----------------------------------------------------------------------------
-- 7. Cash Collections Table (کیش کلیکشن ریکارڈز - وصول شدہ کیش)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cash_collections` (
  `id` VARCHAR(100) NOT NULL PRIMARY KEY,
  `orderId` VARCHAR(100) NOT NULL,
  `orderNumber` VARCHAR(100) DEFAULT '',
  `shopName` VARCHAR(255) DEFAULT '',
  `customerName` VARCHAR(255) DEFAULT '',
  `shopPhone` VARCHAR(50) DEFAULT '',
  `deliveryBoyId` VARCHAR(100) DEFAULT '',
  `deliveryBoyName` VARCHAR(255) DEFAULT '',
  `zoneId` VARCHAR(100) DEFAULT '',
  `zoneName` VARCHAR(255) DEFAULT '',
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `paymentMethod` VARCHAR(50) DEFAULT 'cash',
  `status` VARCHAR(50) DEFAULT 'collected',
  `paymentCleared` TINYINT(1) DEFAULT 0,
  `paymentClearedAt` VARCHAR(100) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `collectedAt` VARCHAR(100) DEFAULT NULL,
  `createdAt` VARCHAR(100) DEFAULT NULL,
  `updatedAt` VARCHAR(100) DEFAULT NULL,
  INDEX (`orderId`),
  INDEX (`deliveryBoyId`),
  INDEX (`status`),
  INDEX (`createdAt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 8. Sales Table (سیلز ریکارڈز - فروخت شدہ مال و بلنگ)
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- 9. Costs Table (لاگت ریکارڈز - خریدی لاگت و COGS)
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- 10. Gross Profits Table (مجموعی منافع ریکارڈز - مجموعی بچت و مارجن)
-- -----------------------------------------------------------------------------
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

-- 11. Zones Table (ڈیلیوری زونز و ایریاز)
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- 12. Notifications Table (اطلاعات و اعلانات)
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- 13. Transactions & Expenses Table (مالیاتی کھاتہ، آمدن اور اخراجات)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `transactions` (
  `id` VARCHAR(100) NOT NULL PRIMARY KEY,
  `type` VARCHAR(50) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `category` VARCHAR(100) DEFAULT '',
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `data` LONGTEXT DEFAULT NULL,
  `createdAt` VARCHAR(100) DEFAULT NULL,
  INDEX (`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 14. Deliveries Assignment Table (ڈلیوری رائڈر تفویض اور ٹریکنگ)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `deliveries` (
  `orderId` VARCHAR(100) NOT NULL PRIMARY KEY,
  `deliveryBoyId` VARCHAR(100) NOT NULL,
  `deliveryBoyName` VARCHAR(255) DEFAULT '',
  `status` VARCHAR(50) DEFAULT 'assigned',
  `lat` DECIMAL(10,8) DEFAULT NULL,
  `lng` DECIMAL(11,8) DEFAULT NULL,
  `assignedAt` VARCHAR(100) DEFAULT NULL,
  `deliveryPaymentImage` LONGTEXT DEFAULT NULL,
  INDEX (`deliveryBoyId`),
  INDEX (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 15. Suppliers Table (سپلائرز لسٹ)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `suppliers` (
  `id` VARCHAR(100) NOT NULL PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(50) DEFAULT '',
  `address` TEXT DEFAULT NULL,
  `createdAt` VARCHAR(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 16. Banners Table (ہوم پیج بینرز)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `banners` (
  `id` VARCHAR(100) NOT NULL PRIMARY KEY,
  `image` LONGTEXT NOT NULL,
  `title` VARCHAR(255) DEFAULT '',
  `createdAt` VARCHAR(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 17. Demands Table (کسٹمر ڈیمانڈز برائے غیر موجود آئٹمز)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `demands` (
  `id` VARCHAR(100) NOT NULL PRIMARY KEY,
  `productId` VARCHAR(100) NOT NULL,
  `productName` VARCHAR(255) NOT NULL,
  `userName` VARCHAR(255) DEFAULT '',
  `userPhone` VARCHAR(50) DEFAULT '',
  `createdAt` VARCHAR(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 18. Purchases Table (خریداری اور اسٹاک انٹری ریکارڈ)
-- -----------------------------------------------------------------------------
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
  `createdAt` VARCHAR(100) DEFAULT NULL,
  INDEX (`productId`),
  INDEX (`orderNumber`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 19. Product Returns Table (واپسی مال / کسٹمر یا سپلائر ریٹرنز)
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- 20. Zone Cash Closings Table (ڈیلیوری بوائے یومیہ کیش وصولی و کلوزنگ)
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- 21. Settings Table (سیٹنگز و کم از کم آرڈر لمٹ)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `key_name` VARCHAR(100) NOT NULL PRIMARY KEY,
  `value` TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 22. Deleted Items Blacklist Table (حذف شدہ پروڈکٹس و اشیاء)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `deleted_items` (
  `id` VARCHAR(100) NOT NULL,
  `type` VARCHAR(50) NOT NULL,
  `deletedAt` VARCHAR(100) DEFAULT NULL,
  PRIMARY KEY (`id`, `type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==============================================================================
-- سیمپل ڈیٹا اور ابتدائی سیٹ اپ (INITIAL SEED DATA)
-- ==============================================================================

-- 1. کلیدی ایڈمن اکاؤنٹ (Default Admin)
-- موبائل نمبر / یوزر نیم: 03226444470
-- پاسورڈ: 03226444470
INSERT INTO `employees` (
  `id`, `name`, `phone`, `password`, `role`, `zoneId`, `zoneName`,
  `access_dashboard`, `access_products`, `access_categories`, `access_orders`, `access_stock`,
  `access_finance`, `access_stockmgr`, `access_zones`, `access_employees`, `access_demands`,
  `access_notifications`, `access_users`, `access_backup`, `access_delivery`, `createdAt`
) VALUES (
  'EMP-001', 'کلیدی ایڈمن (Admin)', '03226444470', '03226444470', 'admin', '', '',
  1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, NOW()
) ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 2. کم از کم آرڈر کی حد (Minimum Order Limit: Rs 3000)
INSERT INTO `settings` (`key_name`, `value`)
VALUES ('min_order_limit', '3000')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

-- 3. کیٹیگریز (Categories) - ایڈمن پینل سے براہِ راست شامل اور ڈیلیٹ کی جائیں گی
-- 4. مصنوعات (Products) - ایڈمن پینل سے براہِ راست شامل اور ڈیلیٹ کی جائیں گی
-- 5. ڈیلیوری زونز (Zones) - ایڈمن پینل سے براہِ راست شامل اور ڈیلیٹ کیے جائیں گے

-- 6. ہوم بینرز (Default Sliding Banners)
INSERT INTO `banners` (`id`, `title`, `image`, `createdAt`)
VALUES 
('b1', 'اپنا کاروبار ہول سیل مارکیٹ - بہترین تھوک ریٹس', 'https://images.unsplash.com/photo-1542838132-92c53300491e?auto=format&fit=crop&w=1200&q=80', NOW()),
('b2', 'کم از کم آرڈر Rs 3,000 اور مفت بروقت ڈیلیوری', 'https://images.unsplash.com/photo-1578916171728-46686eac8d58?auto=format&fit=crop&w=1200&q=80', NOW()),
('b3', 'اصلی اور معیاری مال براہِ راست کمپنی سے حاصل کریں', 'https://images.unsplash.com/photo-1604719312566-8912e9227c6a?auto=format&fit=crop&w=1200&q=80', NOW())
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`);


-- -----------------------------------------------------------------------------
-- Views for Singular Table Names (متبادل ویوز برائے سہولت)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW `cash_collection` AS SELECT * FROM `cash_collections`;
CREATE OR REPLACE VIEW `cost` AS SELECT * FROM `costs`;
CREATE OR REPLACE VIEW `gross_profit` AS SELECT * FROM `gross_profits`;

-- -----------------------------------------------------------------------------
-- Automated Triggers (اگر ڈیٹا بیس سے آرڈر، سیلز، کیش کلیکشن، لاگت یا مجموعی منافع ڈیلیٹ کیا جائے تو تمام متعلقہ ٹیبلز سے خودکار ڈیلیٹ ہو)
-- -----------------------------------------------------------------------------
DELIMITER $$

DROP TRIGGER IF EXISTS `trg_orders_after_delete`$$
CREATE TRIGGER `trg_orders_after_delete` AFTER DELETE ON `orders`
FOR EACH ROW
BEGIN
  DELETE FROM `order_items` WHERE `orderId` = OLD.id;
  DELETE FROM `cash_collections` WHERE `orderId` = OLD.id;
  DELETE FROM `sales` WHERE `orderId` = OLD.id;
  DELETE FROM `costs` WHERE `orderId` = OLD.id;
  DELETE FROM `gross_profits` WHERE `orderId` = OLD.id;
  DELETE FROM `deliveries` WHERE `orderId` = OLD.id;
  INSERT INTO `deleted_items` (`id`, `type`, `deletedAt`) VALUES (OLD.id, 'orders', NOW())
  ON DUPLICATE KEY UPDATE `deletedAt` = NOW();
END$$

DROP TRIGGER IF EXISTS `trg_cash_collections_after_delete`$$
CREATE TRIGGER `trg_cash_collections_after_delete` AFTER DELETE ON `cash_collections`
FOR EACH ROW
BEGIN
  DELETE FROM `orders` WHERE `id` = OLD.orderId;
  DELETE FROM `order_items` WHERE `orderId` = OLD.orderId;
  DELETE FROM `sales` WHERE `orderId` = OLD.orderId;
  DELETE FROM `costs` WHERE `orderId` = OLD.orderId;
  DELETE FROM `gross_profits` WHERE `orderId` = OLD.orderId;
  DELETE FROM `deliveries` WHERE `orderId` = OLD.orderId;
  INSERT INTO `deleted_items` (`id`, `type`, `deletedAt`) VALUES (OLD.orderId, 'orders', NOW())
  ON DUPLICATE KEY UPDATE `deletedAt` = NOW();
END$$

DROP TRIGGER IF EXISTS `trg_sales_after_delete`$$
CREATE TRIGGER `trg_sales_after_delete` AFTER DELETE ON `sales`
FOR EACH ROW
BEGIN
  DELETE FROM `orders` WHERE `id` = OLD.orderId;
  DELETE FROM `order_items` WHERE `orderId` = OLD.orderId;
  DELETE FROM `cash_collections` WHERE `orderId` = OLD.orderId;
  DELETE FROM `costs` WHERE `orderId` = OLD.orderId;
  DELETE FROM `gross_profits` WHERE `orderId` = OLD.orderId;
  DELETE FROM `deliveries` WHERE `orderId` = OLD.orderId;
  INSERT INTO `deleted_items` (`id`, `type`, `deletedAt`) VALUES (OLD.orderId, 'orders', NOW())
  ON DUPLICATE KEY UPDATE `deletedAt` = NOW();
END$$

DROP TRIGGER IF EXISTS `trg_costs_after_delete`$$
CREATE TRIGGER `trg_costs_after_delete` AFTER DELETE ON `costs`
FOR EACH ROW
BEGIN
  DELETE FROM `orders` WHERE `id` = OLD.orderId;
  DELETE FROM `order_items` WHERE `orderId` = OLD.orderId;
  DELETE FROM `cash_collections` WHERE `orderId` = OLD.orderId;
  DELETE FROM `sales` WHERE `orderId` = OLD.orderId;
  DELETE FROM `gross_profits` WHERE `orderId` = OLD.orderId;
  DELETE FROM `deliveries` WHERE `orderId` = OLD.orderId;
  INSERT INTO `deleted_items` (`id`, `type`, `deletedAt`) VALUES (OLD.orderId, 'orders', NOW())
  ON DUPLICATE KEY UPDATE `deletedAt` = NOW();
END$$

DROP TRIGGER IF EXISTS `trg_gross_profits_after_delete`$$
CREATE TRIGGER `trg_gross_profits_after_delete` AFTER DELETE ON `gross_profits`
FOR EACH ROW
BEGIN
  DELETE FROM `orders` WHERE `id` = OLD.orderId;
  DELETE FROM `order_items` WHERE `orderId` = OLD.orderId;
  DELETE FROM `cash_collections` WHERE `orderId` = OLD.orderId;
  DELETE FROM `sales` WHERE `orderId` = OLD.orderId;
  DELETE FROM `costs` WHERE `orderId` = OLD.orderId;
  DELETE FROM `deliveries` WHERE `orderId` = OLD.orderId;
  INSERT INTO `deleted_items` (`id`, `type`, `deletedAt`) VALUES (OLD.orderId, 'orders', NOW())
  ON DUPLICATE KEY UPDATE `deletedAt` = NOW();
END$$

DELIMITER ;

SET FOREIGN_KEY_CHECKS = 1;
COMMIT;
