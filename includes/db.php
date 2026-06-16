<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = app_config('db', []);
    $host = $db['host'] ?? 'localhost';
    $port = (int)($db['port'] ?? 3306);
    $database = $db['database'] ?? 'sarloc';
    $charset = $db['charset'] ?? 'utf8mb4';
    $dsn = "mysql:host={$host};port={$port};dbname={$database};charset={$charset}";

    $pdo = new PDO($dsn, $db['username'] ?? '', $db['password'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function audit(string $action, ?string $details = null, ?int $userId = null): void
{
    try {
        $uid = $userId ?? ($_SESSION['user_id'] ?? null);
        $stmt = db()->prepare('INSERT INTO audit_log (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)');
        $stmt->execute([$uid, $action, $details, client_ip()]);
    } catch (Throwable $e) {
        // Audit must never break operational use.
    }
}
