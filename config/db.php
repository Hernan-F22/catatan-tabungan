<?php

declare(strict_types=1);

/**
 * Memuat file .env lokal (XAMPP) jika ada, tanpa menimpa Environment Variables Vercel/OS.
 */
function loadEnvFile(string $envPath): void
{
    if (!is_file($envPath) || !is_readable($envPath)) {
        return;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }

        $eqPos = strpos($trimmed, '=');
        if ($eqPos === false) {
            continue;
        }

        $key = trim(substr($trimmed, 0, $eqPos));
        $val = trim(substr($trimmed, $eqPos + 1));
        if ($key === '') {
            continue;
        }

        $len = strlen($val);
        if (
            $len >= 2 &&
            (($val[0] === '"' && $val[$len - 1] === '"') || ($val[0] === "'" && $val[$len - 1] === "'"))
        ) {
            $val = substr($val, 1, -1);
        }

        if (getenv($key) === false && !array_key_exists($key, $_ENV)) {
            putenv("{$key}={$val}");
            $_ENV[$key] = $val;
            $_SERVER[$key] = $val;
        }
    }
}

/**
 * Mengambil nilai Environment Variable dengan fallback default.
 */
function envValue(string $key, string $default = ''): string
{
    $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($val === false || $val === null || $val === '') {
        return $default;
    }
    return (string) $val;
}

loadEnvFile(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');

$timezone = envValue('APP_TIMEZONE', 'Asia/Jakarta');
if (in_array($timezone, timezone_identifiers_list(), true)) {
    date_default_timezone_set($timezone);
}

/**
 * Mencari path CA certificate sistem untuk koneksi SSL/TLS ke TiDB Cloud.
 */
function resolveSslCaPath(string $configuredPath): ?string
{
    if ($configuredPath !== '' && is_file($configuredPath)) {
        return $configuredPath;
    }

    $candidates = [
        '/etc/ssl/certs/ca-certificates.crt',
        '/etc/pki/tls/certs/ca-bundle.crt',
        '/etc/ssl/cert.pem',
    ];
    foreach ($candidates as $path) {
        if (is_file($path)) {
            return $path;
        }
    }

    return $configuredPath !== '' ? $configuredPath : null;
}

/**
 * Mengembalikan instance PDO tunggal (dual-mode: XAMPP lokal & TiDB Cloud SSL/TLS di Vercel).
 *
 * @throws PDOException
 */
function getDB(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = envValue('DB_HOST', '127.0.0.1');
    $isLocal = ($host === '127.0.0.1' || $host === 'localhost');
    $port = envValue('DB_PORT', $isLocal ? '3306' : '4000');
    $dbName = envValue('DB_NAME', 'tabungan_db');
    $user = envValue('DB_USER', 'root');
    $pass = envValue('DB_PASS', '');
    $charset = envValue('DB_CHARSET', 'utf8mb4');

    $sslDefault = $isLocal ? 'false' : 'true';
    $sslEnabled = !in_array(strtolower(envValue('DB_SSL', $sslDefault)), ['false', '0', 'off', 'no'], true);
    $sslVerify = strtolower(envValue('DB_SSL_VERIFY', 'true')) !== 'false';
    $sslCaRaw = envValue('DB_SSL_CA', '');

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $host,
        $port,
        $dbName,
        $charset
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    if ($sslEnabled) {
        $attrSslCa = defined('Pdo\\Mysql::ATTR_SSL_CA')
            ? constant('Pdo\\Mysql::ATTR_SSL_CA')
            : (defined('PDO::MYSQL_ATTR_SSL_CA') ? PDO::MYSQL_ATTR_SSL_CA : null);

        $attrSslVerify = defined('Pdo\\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
            ? constant('Pdo\\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
            : (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT') ? PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT : null);

        $resolvedCa = resolveSslCaPath($sslCaRaw);
        if ($resolvedCa !== null && $attrSslCa !== null) {
            $options[$attrSslCa] = $resolvedCa;
        }
        if ($attrSslVerify !== null) {
            $options[$attrSslVerify] = $sslVerify;
        }
    }

    $pdo = new PDO($dsn, $user, $pass, $options);

    // Sinkronkan zona waktu sesi SQL agar NOW()/CURDATE()/created_at sesuai WIB (+07:00)
    $tzOffset = envValue('DB_TIMEZONE', (new DateTimeImmutable('now'))->format('P'));
    if (preg_match('/^[+-]\d{2}:\d{2}$/', $tzOffset)) {
        $pdo->exec('SET time_zone = ' . $pdo->quote($tzOffset));
    }

    return $pdo;
}
