<?php
declare(strict_types=1);

require_once __DIR__ . '/middleware.php';

sendSecurityHeaders(false);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['_csrf'] ?? null;
    if (!verifyCsrfToken(is_string($csrf) ? $csrf : null)) {
        http_response_code(403);
        echo 'Token CSRF tidak valid.';
        exit;
    }

    clearSessionCookie();
    header('Location: ' . appUrl('auth/login.php?logged_out=1'));
    exit;
}

if (!isAuthenticated()) {
    header('Location: ' . appUrl('auth/login.php'));
    exit;
}

$csrfToken = getCsrfToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Konfirmasi Keluar — Catatan &amp; Target Tabungan</title>
  <link rel="icon" type="image/svg+xml" href="<?= e(appUrl('assets/favicon.svg')) ?>">
  <link rel="stylesheet" href="<?= e(appUrl('assets/style.css')) ?>">
</head>
<body class="auth-body">
  <main class="auth-wrapper">
    <section class="auth-card">
      <div class="auth-header">
        <h1>Keluar dari Aplikasi?</h1>
        <p class="auth-subtitle">Klik tombol di bawah untuk mengakhiri sesi Anda.</p>
      </div>
      <form method="post" action="<?= e(appUrl('auth/logout.php')) ?>" class="auth-form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <button type="submit" class="btn btn-danger btn-block">Ya, Keluar</button>
        <a href="<?= e(appUrl('index.php')) ?>" class="btn btn-secondary btn-block">Batal &amp; Kembali</a>
      </form>
    </section>
  </main>
</body>
</html>
