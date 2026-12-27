<?php

declare(strict_types=1);

require_once __DIR__ . '/../auth/middleware.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/transaction_helpers.php';
require_once __DIR__ . '/../config/audit.php';

requireAuthApi(true);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Metode HTTP tidak didukung.'], 405);
}

$input = readJsonInput();
$csrfToken = isset($input['_csrf']) && is_string($input['_csrf']) ? $input['_csrf'] : null;
requireCsrfApi($csrfToken);

$currentPassword = (string) ($input['current_password'] ?? '');
$newPassword = (string) ($input['new_password'] ?? '');
$confirmPassword = (string) ($input['confirm_password'] ?? '');

if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
    jsonResponse(['success' => false, 'message' => 'Semua kolom password wajib diisi.'], 422);
}
if (strlen($newPassword) < 6) {
    jsonResponse(['success' => false, 'message' => 'Password baru minimal 6 karakter.'], 422);
}
if ($newPassword !== $confirmPassword) {
    jsonResponse(['success' => false, 'message' => 'Konfirmasi password baru tidak cocok.'], 422);
}
if ($newPassword === $currentPassword) {
    jsonResponse(['success' => false, 'message' => 'Password baru harus berbeda dari password saat ini.'], 422);
}

try {
    $pdo = getDB();
    $userId = currentUserId();

    $stmt = $pdo->prepare('SELECT id, username, password_hash FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $userId]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($currentPassword, (string) $user['password_hash'])) {
        jsonResponse(['success' => false, 'message' => 'Password saat ini salah.'], 422);
    }

    $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
    $updateStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
    $updateStmt->execute(['hash' => $newHash, 'id' => $userId]);

    $newCsrf = createAndSetSession((int) $user['id'], (string) $user['username']);
    logAudit($pdo, $userId, 'UPDATE', 'auth', $userId, 'Mengganti password akun');

    jsonResponse([
        'success'   => true,
        'message'   => 'Password berhasil diperbarui.',
        'csrfToken' => $newCsrf,
    ]);
} catch (Throwable $ex) {
    error_log('[API Change Password Error] ' . $ex->getMessage());
    jsonResponse(['success' => false, 'message' => 'Terjadi kesalahan pada server atau database.'], 500);
}
