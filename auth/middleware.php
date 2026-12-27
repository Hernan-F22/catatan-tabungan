<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

const AUTH_COOKIE_NAME = 'tabungan_sid';
const CSRF_COOKIE_NAME = 'tabungan_form_csrf';
const AUTH_COOKIE_TTL = 604800; // 7 hari

/**
 * Mengembalikan base URL aplikasi relatif terhadap webroot ('' atau '/aplikasi_tab').
 */
function appBaseUrl(): string
{
    if (!empty($_ENV['VERCEL']) || getenv('VERCEL') === '1') {
        return '';
    }
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $dir = str_replace('\\', '/', dirname($scriptName));
    $dir = preg_replace('#/(auth|api)$#', '', rtrim($dir, '/'));
    if ($dir === null || $dir === '/' || $dir === '.') {
        return '';
    }
    return rtrim($dir, '/');
}

function appUrl(string $path = ''): string
{
    $base = appBaseUrl();
    $cleanPath = ltrim($path, '/');
    return $cleanPath === '' ? ($base === '' ? '/' : $base . '/') : $base . '/' . $cleanPath;
}

function isHttpsRequest(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (($_SERVER['SERVER_PORT'] ?? null) === '443' || ($_SERVER['SERVER_PORT'] ?? null) === 443) {
        return true;
    }
    if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    return getenv('VERCEL') === '1' || !empty($_ENV['VERCEL']);
}

function base64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64UrlDecode(string $data): string
{
    $padded = str_pad(strtr($data, '-_', '+/'), strlen($data) % 4 === 0 ? strlen($data) : strlen($data) + (4 - strlen($data) % 4), '=', STR_PAD_RIGHT);
    $decoded = base64_decode($padded, true);
    return $decoded === false ? '' : $decoded;
}

/**
 * Mengambil kunci rahasia HMAC untuk cookie sesi stateless (aman untuk Vercel serverless & XAMPP).
 */
function getSessionSecret(): string
{
    $configured = envValue('SESSION_SECRET', '');
    if (strlen($configured) >= 16) {
        return $configured;
    }

    $appEnv = strtolower(envValue('APP_ENV', 'local'));
    $isVercel = getenv('VERCEL') === '1' || !empty($_ENV['VERCEL']);
    if (!$isVercel && $appEnv === 'local') {
        // Fallback aman khusus lokal XAMPP agar langsung berjalan tanpa setup tambahan
        return hash('sha256', 'local-xampp-tabungan-' . dirname(__DIR__) . '-' . envValue('DB_NAME', 'tabungan_db'));
    }

    throw new RuntimeException('SESSION_SECRET belum dikonfigurasi di Environment Variables (minimal 16 karakter).');
}

function setAuthCookie(string $name, string $value, int $ttlSeconds): void
{
    setcookie($name, $value, [
        'expires'  => $ttlSeconds > 0 ? time() + $ttlSeconds : time() - 3600,
        'path'     => '/',
        'domain'   => '',
        'secure'   => isHttpsRequest(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * @return array{uid: int, uname: string, csrf: string, exp: int}|null
 */
function getSessionData(): ?array
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }

    $rawToken = $_COOKIE[AUTH_COOKIE_NAME] ?? '';
    if (!is_string($rawToken) || !str_contains($rawToken, '.')) {
        $cached = null;
        return null;
    }

    $parts = explode('.', $rawToken, 2);
    if (count($parts) !== 2) {
        $cached = null;
        return null;
    }

    [$encodedPayload, $sig] = $parts;
    $secret = getSessionSecret();
    $expectedSig = base64UrlEncode(hash_hmac('sha256', $encodedPayload, $secret, true));
    if (!hash_equals($expectedSig, $sig)) {
        $cached = null;
        return null;
    }

    $payloadJson = base64UrlDecode($encodedPayload);
    $payload = json_decode($payloadJson, true);
    if (
        !is_array($payload) ||
        !isset($payload['uid'], $payload['uname'], $payload['csrf'], $payload['exp']) ||
        (int) $payload['exp'] < time() ||
        (int) $payload['uid'] <= 0
    ) {
        $cached = null;
        return null;
    }

    $cached = [
        'uid'   => (int) $payload['uid'],
        'uname' => (string) $payload['uname'],
        'csrf'  => (string) $payload['csrf'],
        'exp'   => (int) $payload['exp'],
    ];
    return $cached;
}

function createAndSetSession(int $userId, string $username): string
{
    $csrf = bin2hex(random_bytes(24));
    $payload = [
        'uid'   => $userId,
        'uname' => $username,
        'csrf'  => $csrf,
        'exp'   => time() + AUTH_COOKIE_TTL,
    ];
    $encoded = base64UrlEncode((string) json_encode($payload));
    $sig = base64UrlEncode(hash_hmac('sha256', $encoded, getSessionSecret(), true));
    setAuthCookie(AUTH_COOKIE_NAME, "{$encoded}.{$sig}", AUTH_COOKIE_TTL);
    return $csrf;
}

function clearSessionCookie(): void
{
    setAuthCookie(AUTH_COOKIE_NAME, '', 0);
}

function sendSecurityHeaders(bool $isJson = false): void
{
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    if ($isJson) {
        header('Content-Type: application/json; charset=utf-8');
    }
}

/**
 * @param array<string, mixed> $payload
 */
function jsonResponse(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    sendSecurityHeaders(true);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function isAuthenticated(): bool
{
    return getSessionData() !== null;
}

function currentUserId(): int
{
    $s = getSessionData();
    return $s !== null ? $s['uid'] : 0;
}

function currentUsername(): string
{
    $s = getSessionData();
    return $s !== null ? $s['uname'] : '';
}

function getCsrfToken(): string
{
    $s = getSessionData();
    if ($s !== null) {
        return $s['csrf'];
    }

    // CSRF double-submit cookie untuk form login/register sebelum login
    $cookieVal = $_COOKIE[CSRF_COOKIE_NAME] ?? '';
    if (is_string($cookieVal) && preg_match('/^[a-f0-9]{48}$/', $cookieVal)) {
        return $cookieVal;
    }

    $token = bin2hex(random_bytes(24));
    setAuthCookie(CSRF_COOKIE_NAME, $token, 3600);
    return $token;
}

function verifyCsrfToken(?string $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }

    $s = getSessionData();
    if ($s !== null) {
        return hash_equals($s['csrf'], $token);
    }

    $cookieVal = $_COOKIE[CSRF_COOKIE_NAME] ?? '';
    if (!is_string($cookieVal) || $cookieVal === '') {
        return false;
    }
    return hash_equals($cookieVal, $token);
}

function requireAuthPage(): void
{
    sendSecurityHeaders(false);
    try {
        if (!isAuthenticated()) {
            header('Location: ' . appUrl('auth/login.php'));
            exit;
        }
    } catch (Throwable $ex) {
        error_log('[Auth Error] ' . $ex->getMessage());
        http_response_code(500);
        echo 'Konfigurasi server belum lengkap: ' . e($ex->getMessage());
        exit;
    }
}

function requireAuthApi(bool $asJsonError = true): void
{
    try {
        $authenticated = isAuthenticated();
    } catch (Throwable $ex) {
        if ($asJsonError) {
            jsonResponse(['success' => false, 'message' => $ex->getMessage()], 500);
        }
        http_response_code(500);
        echo e($ex->getMessage());
        exit;
    }

    if (!$authenticated) {
        if ($asJsonError) {
            jsonResponse([
                'success' => false,
                'message' => 'Akses ditolak. Silakan login terlebih dahulu.',
            ], 401);
        }
        http_response_code(401);
        sendSecurityHeaders(false);
        header('Location: ' . appUrl('auth/login.php'));
        exit;
    }
}

function requireCsrfApi(?string $bodyToken = null): void
{
    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    $token = is_string($headerToken) && $headerToken !== ''
        ? $headerToken
        : ($bodyToken ?? ($_POST['_csrf'] ?? null));

    if (!verifyCsrfToken(is_string($token) ? $token : null)) {
        jsonResponse([
            'success' => false,
            'message' => 'Token keamanan (CSRF) tidak valid. Muat ulang halaman lalu coba lagi.',
        ], 403);
    }
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
