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
    error_log('[Register Auth Check] ' . $ex->getMessage());
}

$error = '';
$usernameInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['_csrf'] ?? null;
    $usernameInput = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!verifyCsrfToken(is_string($csrf) ? $csrf : null)) {
        $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } elseif ($usernameInput === '' || $password === '' || $confirmPassword === '') {
        $error = 'Semua kolom wajib diisi.';
    } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $usernameInput)) {
        $error = 'Username harus 3–50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        try {
            $pdo = getDB();
            $checkStmt = $pdo->prepare('SELECT id FROM users WHERE username = :username LIMIT 1');
            $checkStmt->execute(['username' => $usernameInput]);

            if ($checkStmt->fetch()) {
                $error = 'Username sudah digunakan. Silakan pilih username lain.';
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $insertStmt = $pdo->prepare(
                    'INSERT INTO users (username, password_hash) VALUES (:username, :password_hash)'
                );
                $insertStmt->execute([
                    'username'      => $usernameInput,
                    'password_hash' => $hash,
                ]);

                header('Location: ' . appUrl('auth/login.php?registered=1&username=' . urlencode($usernameInput)));
                exit;
            }
        } catch (PDOException $ex) {
            if ((string) $ex->getCode() === '23000') {
                $error = 'Username sudah digunakan. Silakan pilih username lain.';
            } else {
                error_log('[Register DB Error] ' . $ex->getMessage());
                $error = 'Gagal terhubung ke database. Periksa konfigurasi MySQL/TiDB Anda.';
            }
        } catch (Throwable $ex) {
            error_log('[Register Error] ' . $ex->getMessage());
            $error = 'Terjadi kesalahan saat mendaftarkan akun.';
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
  <title>Daftar Akun — Catatan &amp; Target Tabungan</title>
  <link rel="icon" type="image/svg+xml" href="<?= e(appUrl('assets/favicon.svg')) ?>">
  <link rel="stylesheet" href="<?= e(appUrl('assets/style.css')) ?>">
</head>
<body class="auth-body">
  <main class="auth-wrapper">
    <section class="auth-card" aria-labelledby="register-title">
      <div class="auth-header">
        <div class="brand-badge" aria-hidden="true">Rp</div>
        <h1 id="register-title">Buat Akun Baru</h1>
        <p class="auth-subtitle">Setiap akun memiliki kantong tabungan, emas, dan target terpisah.</p>
      </div>

      <?php if ($error !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(appUrl('auth/register.php')) ?>" class="auth-form" autocomplete="on">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">

        <div class="form-group">
          <label for="username">Username</label>
          <input
            type="text"
            id="username"
            name="username"
            value="<?= e($usernameInput) ?>"
            placeholder="Contoh: budi_tabungan"
            minlength="3"
            maxlength="50"
            pattern="[a-zA-Z0-9_.-]{3,50}"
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
            placeholder="Minimal 6 karakter"
            minlength="6"
            required
            autocomplete="new-password"
          >
        </div>

        <div class="form-group">
          <label for="confirm_password">Konfirmasi Password</label>
          <input
            type="password"
            id="confirm_password"
            name="confirm_password"
            placeholder="Ulangi password"
            minlength="6"
            required
            autocomplete="new-password"
          >
        </div>

        <button type="submit" class="btn btn-primary btn-block">Daftar Akun</button>
      </form>

      <p class="auth-footer-link">
        Sudah punya akun? <a href="<?= e(appUrl('auth/login.php')) ?>">Masuk di sini</a>
      </p>
    </section>
  </main>
</body>
</html>
