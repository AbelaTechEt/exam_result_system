<?php
declare(strict_types=1);

$host = getenv('DB_HOST') ?: 'localhost';
$dbname = getenv('DB_NAME') ?: 'exam result system';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASS');
$password = $password === false ? '' : $password;
$loginRateLimitSecret = getenv('LOGIN_RATE_LIMIT_HMAC_KEY');
$loginRateLimitSecret = $loginRateLimitSecret === false ? '' : $loginRateLimitSecret;
$dsn = "mysql:host={$host};dbname={$dbname};charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $exception) {
    error_log('Database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'The application is temporarily unavailable because it could not connect to its database.';
    exit;
}
