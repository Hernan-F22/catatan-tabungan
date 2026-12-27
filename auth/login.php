<?php
declare(strict_types=1);

require_once __DIR__ . '/middleware.php';
require_once __DIR__ . '/../config/db.php';

sendSecurityHeaders(false);

try {
    if (isAuthenticated()) {
        header('Location: ' . appUrl('index.php'));
        exit;
    }
} catch (Throwable $ex) {
    error_log('[Login Auth Check] ' . $ex->getMessage());
}

$error = '';
$info = '';
$usernameInput = trim((string) ($_GET['username'] ?? ''));

if (isset($_GET['logged_out']) && $_GET['logged_out'] === '1') {
    $info = 'Anda berhasil keluar dari aplikasi.';
} elseif (isset($_GET['registered']) && $_GET['registered'] === '1') {
    $info = 'Akun baru berhasil didaftarkan. Silakan masuk.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['_csrf'] ?? null;
    $usernameInput = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!verifyCsrfToken(is_string($csrf) ? $csrf : null)) {
        $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } elseif ($usernameInput === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        try {
            $pdo = getDB();
            $stmt = $pdo->prepare(
                'SELECT id, username, password_hash FROM users WHERE username = :username LIMIT 1'
            );
            $stmt->execute(['username' => $usernameInput]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, (string) $user['password_hash'])) {
                if (password_needs_rehash((string) $user['password_hash'], PASSWORD_BCRYPT, ['cost' => 12])) {
                    $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                    $rehashStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
                    $rehashStmt->execute(['hash' => $newHash, 'id' => (int) $user['id']]);
                }

                createAndSetSession((int) $user['id'], (string) $user['username']);
                header('Location: ' . appUrl('index.php'));
                exit;
            }

            $error = 'Username atau password salah.';
        } catch (Throwable $ex) {
            error_log('[Login Error] ' . $ex->getMessage());
            $error = 'Gagal terhubung ke database. Periksa konfigurasi koneksi MySQL/TiDB Anda.';
        }
    }
}

$csrfToken = getCsrfToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk — Catatan &amp; Target Tabungan</title>
  <link rel="icon" type="image/svg+xml" href="<?= e(appUrl('assets/favicon.svg')) ?>">
  <link rel="stylesheet" href="<?= e(appUrl('assets/style.css')) ?>">
</head>
<body class="auth-body">
  <main class="auth-wrapper">
    <section class="auth-card" aria-labelledby="auth-title">
      <div class="auth-header">
        <div class="brand-badge" aria-hidden="true">Rp</div>
        <h1 id="auth-title">Catatan &amp; Target Tabungan</h1>
        <p class="auth-subtitle">Masuk untuk mengelola kantong tabungan, emas, dan target Anda.</p>
      </div>

      <?php if ($info !== ''): ?>
        <div class="alert alert-success" role="status"><?= e($info) ?></div>
      <?php endif; ?>

      <?php if ($error !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(appUrl('auth/login.php')) ?>" class="auth-form" autocomplete="on">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">

        <div class="form-group">
          <label for="username">Username</label>
          <input
            type="text"
            id="username"
            name="username"
            value="<?= e($usernameInput) ?>"
            placeholder="Masukkan username"
            required
            autofocus
            autocomplete="username"
          >
        </div>

        <div class="form-group">
          <label for="password">Password</label>
          <input
            type="password"
            id="password"
            name="password"
            placeholder="Masukkan password"
            required
            autocomplete="current-password"
          >
        </div>

        <button type="submit" class="btn btn-primary btn-block">Masuk ke Dashboard</button>
      </form>

      <p class="auth-footer-link">
        Belum punya akun? <a href="<?= e(appUrl('auth/register.php')) ?>">Daftar akun baru</a>
      </p>
    </section>
  </main>
</body>
</html>
