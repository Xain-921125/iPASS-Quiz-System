<?php
/**
 * config.php — 全域設定與資料庫連線
 */

// ── 統一時區（避免 PHP 與 MySQL 時差導致計時錯誤）──
date_default_timezone_set('Asia/Taipei');

// 專案根目錄（方便各子資料夾引用）
define('BASE_PATH', dirname(__DIR__) . '/');
define('PUBLIC_PATH', BASE_PATH . 'public/');
define('API_PATH', BASE_PATH . 'api/');

define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'ipass_quiz');
define('DB_USER', 'root');
define('DB_PASS', '');           // XAMPP 預設空字串
define('DB_CHARSET', 'utf8mb4');

define('EXAM_TOTAL', 50);        // 每次考試題數
define('EXAM_TIME_MIN', 75);        // 限時（分鐘）

session_start();

function getDB(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        // MySQL 時區與 PHP 同步
        $pdo->exec("SET time_zone = '+08:00'");
    }
    return $pdo;
}

// 需要登入才能進入的頁面呼叫此函式
function requireLogin(): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function jsonResponse(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}