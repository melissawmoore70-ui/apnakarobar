<?php
// =====================================================
// APNA KAROBAR (اپنا کاروبار) - DATABASE & API CONFIG
// =====================================================

// Allow CORS from any origin for the frontend
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=UTF-8");

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// DATABASE CREDENTIALS (آن لائن ہوسٹنگ کے ڈاٹا بیس کی تفصیلات)
define('DB_HOST', 'localhost');                  // Host Name (Hostinger: localhost)
define('DB_NAME', 'u324174015_access');          // Database Name
define('DB_USER', 'u324174015_access');          // Database Username
define('DB_PASS', '03226444470Apnakarobar');     // Hostinger Database Password
define('DB_PORT', 3306);                         // Database Port

// Timezone
date_default_timezone_set('Asia/Karachi');
