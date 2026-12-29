<?php
// =====================================================
// APNA KAROBAR (اپنا کاروبار) - DATABASE CONNECTION
// =====================================================

require_once __DIR__ . '/config.php';

class Database {
    private static $instance = null;
    private $pdo;

    private function connect() {
        $port = defined('DB_PORT') ? DB_PORT : 3306;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
        ];
        if (defined('PDO::MYSQL_ATTR_MULTI_STATEMENTS')) {
            $options[constant('PDO::MYSQL_ATTR_MULTI_STATEMENTS')] = true;
        }

        // List of candidate connection parameters
        $candidates = [
            ['host' => DB_HOST, 'user' => DB_USER, 'pass' => DB_PASS, 'db' => DB_NAME],
        ];
        if (DB_HOST === 'localhost') {
            $candidates[] = ['host' => '127.0.0.1', 'user' => DB_USER, 'pass' => DB_PASS, 'db' => DB_NAME];
        } else if (DB_HOST === '127.0.0.1') {
            $candidates[] = ['host' => 'localhost', 'user' => DB_USER, 'pass' => DB_PASS, 'db' => DB_NAME];
        }
        // Localhost development fallbacks (only tried if configured as localhost / root)
        if (DB_USER === 'root' || DB_HOST === 'localhost' || DB_HOST === '127.0.0.1') {
            $candidates[] = ['host' => 'localhost', 'user' => 'root', 'pass' => '', 'db' => DB_NAME];
            $candidates[] = ['host' => '127.0.0.1', 'user' => 'root', 'pass' => '', 'db' => DB_NAME];
        }

        $lastError = null;
        foreach ($candidates as $cand) {
            try {
                $dsn = "mysql:host=" . $cand['host'] . ";dbname=" . $cand['db'] . ";port=" . $port . ";charset=utf8mb4";
                $pdo = new PDO($dsn, $cand['user'], $cand['pass'], $options);
                $this->pdo = $pdo;
                return;
            } catch (Throwable $e) {
                $lastError = $e;
                continue;
            }
        }

        // If all attempts failed, output clean diagnostic JSON error with status 500
        if (function_exists('ob_clean')) {
            @ob_clean();
        }
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Database connection failed: " . ($lastError ? $lastError->getMessage() : "Unknown error"),
            "host" => DB_HOST,
            "database" => DB_NAME,
            "user" => DB_USER
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    private function __construct() {
        $this->connect();
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new Database();
        } else {
            // Validate that the existing PDO connection is still alive; reconnect if disconnected
            try {
                self::$instance->pdo->query("SELECT 1");
            } catch (Exception $e) {
                try {
                    self::$instance->connect();
                } catch (Exception $e2) {}
            }
        }
        return self::$instance->pdo;
    }
}

function getDB() {
    return Database::getInstance();
}

