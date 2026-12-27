<?php

declare(strict_types=1);

require_once __DIR__ . '/auth/middleware.php';

requireAuthPage();

$csrfToken = getCsrfToken();
$username = currentUsername();
$today = date('Y-m-d');
$currentMonth = date('Y-m');

$appConfig = [
  'csrfToken'    => $csrfToken,
  'today'        => $today,
  'currentMonth' => $currentMonth,
  'endpoints'    => [
    'transactions'   => appUrl('api/transactions.php'),
    'targets'        => appUrl('api/targets.php'),
    'pockets'        => appUrl('api/pockets.php'),
    'gold'           => appUrl('api/gold.php'),
    'smokeFree'      => appUrl('api/smoke_free.php'),
    'auditLogs'      => appUrl('api/audit_logs.php'),
    'changePassword' => appUrl('api/change_password.php'),
    'exportCsv'      => appUrl('api/export_csv.php'),
  ],
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Catatan &amp; Target Tabungan</title>
  <link rel="icon" type="image/svg+xml" href="<?= e(appUrl('assets/favicon.svg')) ?>">
  <link rel="stylesheet" href="<?= e(appUrl('assets/style.css')) ?>">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" defer></script>
</head>

<body>
  <header class="topbar">
    <div class="container topbar-inner">
      <div class="brand">
        <div class="brand-badge" aria-hidden="true">Rp</div>
        <div>
          <h1 class="brand-title">Catatan &amp; Target Tabungan</h1>
          <p class="brand-sub">Multi-kantong tabungan, aset emas, bebas rokok &amp; kontrol transaksi</p>
        </div>
      </div>

      <div class="topbar-actions">
        <span class="user-pill">Masuk sebagai <strong><?= e($username) ?></strong></span>
        <button type="button" class="btn btn-outline btn-sm" id="btn-open-password-modal">Ganti Password</button>
        <form method="post" action="<?= e(appUrl('auth/logout.php')) ?>" class="inline-form">
          <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
          <button type="submit" class="btn btn-outline btn-sm">Keluar</button>
        </form>
      </div>
    </div>
  </header>

  <main class="container main-content">
    <div id="toast-container" class="toast-container" aria-live="polite"></div>

    <!-- Ringkasan KPI -->
    <section class="kpi-grid" aria-label="Ringkasan Keuangan">
      <article class="kpi-card kpi-highlight">
        <span class="kpi-label">Total Tabungan Bersih</span>
        <strong class="kpi-value" id="kpi-total-net">Rp0</strong>
        <span class="kpi-meta">Akumulasi kas seluruh waktu</span>
      </article>
      <article class="kpi-card">
        <span class="kpi-label">Total Saldo Multi-Kantong</span>
        <strong class="kpi-value text-success" id="kpi-pocket-total">Rp0</strong>
        <span class="kpi-meta" id="kpi-pocket-count">0 kantong aktif</span>
      </article>
      <article class="kpi-card">
        <span class="kpi-label">Estimasi Aset Emas</span>
        <strong class="kpi-value" id="kpi-gold-value">Rp0</strong>
        <span class="kpi-meta"><span id="kpi-gold-grams">0.0000</span> gram tersimpan</span>
      </article>
      <article class="kpi-card">
        <span class="kpi-label">Tabungan Bulan Ini</span>
        <strong class="kpi-value" id="kpi-month-net">Rp0</strong>
        <span class="kpi-meta" id="kpi-month-label">Bulan berjalan</span>
      </article>
    </section>

    <!-- Grafik Chart.js -->
    <section class="charts-grid" aria-label="Grafik Pertumbuhan dan Proporsi">
      <article class="card">
        <div class="card-header">
          <div>
            <h2>Pertumbuhan Saldo Bulanan</h2>
            <p class="card-subtitle">Akumulasi tabungan bersih dari bulan ke bulan</p>
          </div>
        </div>
        <div class="chart-box">
          <canvas id="growth-line-chart"></canvas>
        </div>
      </article>

      <article class="card">
        <div class="card-header">
          <div>
            <h2>Proporsi Kantong Tabungan</h2>
            <p class="card-subtitle">Distribusi saldo di tiap kantong target</p>
          </div>
        </div>
        <div class="chart-box">
          <canvas id="pocket-doughnut-chart"></canvas>
        </div>
      </article>
    </section>

    <!-- Mode Berhenti Merokok Total -->
    <section class="card smoke-card" aria-label="Pelacak Berhenti Merokok Total">
      <div class="card-header">
        <div>
          <h2>Mode Berhenti Merokok Total</h2>
          <p class="card-subtitle">Ubah uang rokok menjadi tabungan nyata &amp; pantau pemulihan kesehatan real-time</p>
        </div>
        <div class="smoke-header-actions" id="smoke-header-actions" hidden>
          <button type="button" class="btn btn-warning btn-sm" id="btn-smoke-craving">
            Lagi Pengen Ngerokok? (Tahan 3 Menit)
          </button>
          <button type="button" class="btn btn-outline btn-sm" id="btn-smoke-edit">Pengaturan</button>
          <button type="button" class="btn btn-outline btn-sm text-danger" id="btn-smoke-relapse">Reset</button>
        </div>
      </div>

      <div id="smoke-empty-state" class="smoke-empty">
        <div>
          <h3>Siap Berhenti Merokok Total?</h3>
          <p>Hitung setiap detik bebas asap rokok, pantau pemulihan tubuh, dan klaim uang rokok ke tabungan Anda.</p>
        </div>
        <button type="button" class="btn btn-success" id="btn-smoke-start">Mulai Bebas Rokok Sekarang</button>
      </div>

      <div id="smoke-active-state" hidden>
        <div class="smoke-hero">
          <div class="smoke-timer-box">
            <span class="smoke-timer-label">Waktu Bebas Rokok</span>
            <strong class="smoke-timer-value" id="smoke-timer-text">0 hari : 00 jam : 00 mnt : 00 dtk</strong>
            <span class="smoke-motivation" id="smoke-motivation-text"></span>
          </div>
          <div class="smoke-claim-box">
            <span class="smoke-claim-label">Siap Diklaim ke Tabungan</span>
            <strong class="smoke-claim-value" id="smoke-claimable">Rp0</strong>
            <button type="button" class="btn btn-success btn-sm" id="btn-smoke-claim" disabled>Klaim ke Tabungan</button>
          </div>
        </div>

        <div class="smoke-stats-grid">
          <div class="smoke-stat">
            <span>Rokok Tidak Dihisap</span>
            <strong id="smoke-cigs-avoided">0 batang</strong>
          </div>
          <div class="smoke-stat">
            <span>Total Uang Terselamatkan</span>
            <strong id="smoke-money-saved" class="text-success">Rp0</strong>
          </div>
          <div class="smoke-stat">
            <span>Penghematan / Hari</span>
            <strong id="smoke-daily-cost">Rp0</strong>
          </div>
          <div class="smoke-stat">
            <span>Rekor Terlama</span>
            <strong id="smoke-longest-streak">0 hari</strong>
          </div>
        </div>

        <div class="smoke-milestone-panel">
          <div class="smoke-milestone-head">
            <span id="smoke-next-milestone-title">Target Kesehatan Berikutnya: -</span>
            <strong id="smoke-next-milestone-pct">0%</strong>
          </div>
          <div class="progress-track">
            <div class="progress-fill" id="smoke-milestone-bar" style="width: 0%;"></div>
          </div>
          <div class="smoke-badges" id="smoke-milestones-list"></div>
        </div>
      </div>
    </section>

    <!-- Input Cepat & Multi-Kantong Tabungan -->
    <section class="dashboard-grid">
      <!-- Input Cepat -->
      <article class="card">
        <div class="card-header">
          <div>
            <h2>Input Cepat Harian</h2>
            <p class="card-subtitle">Tombol nominal cepat untuk input praktis dari HP</p>
          </div>
          <button type="button" class="btn btn-outline btn-sm" id="btn-open-tx-modal">+ Transaksi Lengkap</button>
        </div>

        <div class="quick-date-row">
          <div class="quick-date-info">
            <label for="quick-date">Tanggal Transaksi</label>
            <span id="realtime-clock" class="realtime-clock" aria-live="off">Memuat waktu...</span>
          </div>
          <div class="quick-date-controls">
            <input type="date" id="quick-date" value="<?= e($today) ?>">
            <button type="button" id="btn-reset-today" class="btn btn-outline btn-sm" hidden>Hari Ini</button>
          </div>
        </div>

        <!-- Quick Entry Buttons Mobile-Friendly -->
        <div class="quick-preset-row" role="group" aria-label="Nominal cepat setoran">
          <button type="button" class="quick-preset-btn" data-preset-amount="20000">+Rp20.000</button>
          <button type="button" class="quick-preset-btn" data-preset-amount="50000">+Rp50.000</button>
          <button type="button" class="quick-preset-btn" data-preset-amount="100000">+Rp100.000</button>
        </div>

        <form id="quick-ortu-form" class="quick-ortu-box">
          <div class="quick-ortu-header">
            <div>
              <h3>Uang Harian</h3>
              <p>Nominal dapat diubah sesuai kebutuhan (default Rp20.000)</p>
            </div>
            <span class="badge badge-ortu">UANG HARIAN</span>
          </div>
          <div class="quick-ortu-controls">
            <div class="form-group">
              <label for="quick-ortu-amount">Nominal (Rp)</label>
              <input type="number" id="quick-ortu-amount" min="0" step="500" value="20000" required>
            </div>
            <div class="form-group">
              <label for="quick-ortu-expense">Pengeluaran (Rp)</label>
              <input type="number" id="quick-ortu-expense" min="0" step="500" value="0">
            </div>
            <button type="submit" class="btn btn-success" id="btn-quick-ortu">+ Uang Harian (Rp20.000)</button>
          </div>
        </form>

        <form id="quick-depot-form" class="quick-depot-box">
          <div class="quick-depot-header">
            <h3>Input Cepat Depot Galon</h3>
            <span class="badge badge-depot">Rp5.000 / galon</span>
          </div>
          <div class="form-group">
            <label>Pilih Jumlah Galon (0–10)</label>
            <div class="gallon-picker" id="gallon-picker" role="group" aria-label="Pilihan jumlah galon">
              <?php for ($g = 0; $g <= 10; $g++): ?>
                <button type="button" class="gallon-btn<?= $g === 2 ? ' active' : '' ?>" data-qty="<?= $g ?>"><?= $g ?></button>
              <?php endfor; ?>
            </div>
            <input type="hidden" id="quick-gallon-qty" value="2">
          </div>
          <div class="form-row-2">
            <div class="form-group">
              <label for="quick-expense">Pengeluaran Harian (Rp)</label>
              <input type="number" id="quick-expense" min="0" step="500" value="0" placeholder="0">
            </div>
            <div class="form-group">
              <label for="quick-note">Catatan (Opsional)</label>
              <input type="text" id="quick-note" maxlength="255" placeholder="Misal: Galon sore + beli bensin">
            </div>
          </div>
          <div class="quick-preview">
            <div><span>Omzet Kotor:</span><strong id="preview-gross">Rp10.000</strong></div>
            <div><span>Pengeluaran:</span><strong id="preview-expense" class="text-danger">Rp0</strong></div>
            <div><span>Tabungan Bersih:</span><strong id="preview-net" class="text-success">Rp10.000</strong></div>
          </div>
          <button type="submit" class="btn btn-primary btn-block" id="btn-quick-depot-submit">Simpan Catatan Depot</button>
        </form>
      </article>

      <!-- Multi-Kantong Tabungan (Sinking Funds) -->
      <article class="card">
        <div class="card-header">
          <div>
            <h2>Multi-Kantong Tabungan</h2>
            <p class="card-subtitle">Pisahkan dana darurat, nikah, emas, modal usaha &amp; kunci dengan PIN/jatuh tempo</p>
          </div>
          <div class="pocket-header-actions">
            <button type="button" class="btn btn-outline btn-sm" id="btn-open-transfer-modal">Transfer</button>
            <button type="button" class="btn btn-primary btn-sm" id="btn-open-target-modal">+ Kantong</button>
          </div>
        </div>

        <div id="targets-container" class="targets-container">
          <div class="empty-state">Memuat kantong tabungan...</div>
        </div>

        <h3 class="sub-section-title">Mutasi Kantong Terbaru</h3>
        <div class="table-responsive">
          <table class="data-table">
            <thead>
              <tr>
                <th>Tanggal</th>
                <th>Kantong</th>
                <th>Tipe</th>
                <th class="text-right">Nominal</th>
                <th>Sumber / Alasan</th>
              </tr>
            </thead>
            <tbody id="mutations-tbody">
              <tr>
                <td colspan="5" class="text-center muted">Belum ada mutasi kantong.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </article>
    </section>

    <!-- Pelacakan Aset Emas (Multi-Aset) -->
    <section class="card gold-card" aria-label="Pelacakan Aset Emas">
      <div class="card-header">
        <div>
          <h2>Pelacakan Aset Emas (Multi-Aset)</h2>
          <p class="card-subtitle">Catat tabungan emas hingga 4 desimal, pantau harga beli rata-rata &amp; nilai buyback</p>
        </div>
        <div class="gold-header-actions">
          <a href="<?= e(appUrl('api/export_csv.php?type=gold')) ?>" class="btn btn-outline btn-sm" id="btn-export-gold-csv">Export Emas CSV</a>
          <button type="button" class="btn btn-primary btn-sm" id="btn-open-gold-modal">+ Beli / Jual Emas</button>
        </div>
      </div>

      <div class="gold-stats-grid">
        <div class="gold-stat">
          <span>Total Saldo Emas</span>
          <strong id="gold-total-grams">0.0000 gram</strong>
        </div>
        <div class="gold-stat">
          <span>Average Buy Price / gr</span>
          <strong id="gold-avg-buy">Rp0</strong>
        </div>
        <div class="gold-stat">
          <span>Simulasi Nilai Aset (Buyback)</span>
          <strong id="gold-current-value" class="text-success">Rp0</strong>
        </div>
        <div class="gold-stat">
          <span>Untung / Rugi (Unrealized)</span>
          <strong id="gold-profit-loss">Rp0 (0%)</strong>
        </div>
      </div>

      <form id="buyback-form" class="buyback-bar">
        <div class="form-group">
          <label for="gold-buyback-input">Harga Buyback Emas Terbaru (Rp / gram)</label>
          <input type="number" id="gold-buyback-input" min="1000" step="1000" value="1400000" required>
        </div>
        <button type="submit" class="btn btn-secondary btn-sm" id="btn-save-buyback">Update Harga Buyback</button>
      </form>

      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Tanggal</th>
              <th>Tipe</th>
              <th class="text-right">Berat (gr)</th>
              <th class="text-right">Harga / gr</th>
              <th class="text-right">Total</th>
              <th>Platform</th>
              <th>Catatan</th>
              <th class="text-center">Aksi</th>
            </tr>
          </thead>
          <tbody id="gold-tbody">
            <tr>
              <td colspan="8" class="text-center muted">Belum ada transaksi emas.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Tabel Proyeksi 30 Hari -->
    <section class="card">
      <div class="card-header">
        <div>
          <h2>Proyeksi Tabungan 30 Hari</h2>
          <p class="card-subtitle">Simulasi potensi tabungan bersih bulanan berdasarkan skenario harian</p>
        </div>
      </div>
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Skenario</th>
              <th>Volume Harian</th>
              <th>Estimasi per Hari</th>
              <th>Proyeksi 30 Hari (Bulan)</th>
              <th>Keterangan</th>
              <th>Estimasi Capai Target Aktif</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td><span class="badge badge-warning">Terendah</span></td>
              <td>0 galon</td>
              <td>Rp20.000 / hari</td>
              <td><strong>Rp600.000 / bulan</strong></td>
              <td>Mengandalkan Uang Harian Rp20.000/hari tanpa penjualan galon</td>
              <td data-proj-monthly="600000" class="proj-eta">-</td>
            </tr>
            <tr>
              <td><span class="badge badge-depot">Realistis</span></td>
              <td>2–3 galon</td>
              <td>Rp10.000 – Rp15.000 / hari</td>
              <td><strong>Rp300.000 – Rp450.000 / bulan</strong></td>
              <td>Penjualan rutin 2–3 galon Depot (@ Rp5.000) per hari</td>
              <td data-proj-min="300000" data-proj-max="450000" class="proj-eta">-</td>
            </tr>
            <tr>
              <td><span class="badge badge-success">Maksimal</span></td>
              <td>5 galon</td>
              <td>Rp25.000 / hari</td>
              <td><strong>Rp750.000 / bulan</strong></td>
              <td>Penjualan optimal 5 galon Depot (@ Rp5.000) per hari</td>
              <td data-proj-monthly="750000" class="proj-eta">-</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Tabel Riwayat Transaksi Harian + Export CSV Rentang Tanggal -->
    <section class="card">
      <div class="card-header table-header-bar">
        <div>
          <h2>Riwayat Transaksi</h2>
          <p class="card-subtitle">Filter berdasarkan bulan, sumber, atau rentang tanggal (export CSV sesuai filter)</p>
        </div>

        <div class="filter-bar">
          <div class="filter-group">
            <label for="filter-month">Bulan</label>
            <select id="filter-month">
              <option value="">Semua Bulan</option>
            </select>
          </div>
          <div class="filter-group">
            <label for="filter-source">Sumber</label>
            <select id="filter-source">
              <option value="">Semua Sumber</option>
              <option value="ORTU">Uang Harian</option>
              <option value="DEPOT">DEPOT</option>
              <option value="LAINNYA">LAINNYA</option>
            </select>
          </div>
          <div class="date-range-group">
            <div class="filter-group">
              <label for="filter-start-date">Dari Tanggal</label>
              <input type="date" id="filter-start-date">
            </div>
            <div class="filter-group">
              <label for="filter-end-date">Sampai</label>
              <input type="date" id="filter-end-date">
            </div>
          </div>
          <a href="<?= e(appUrl('api/export_csv.php')) ?>" id="btn-export-csv" class="btn btn-secondary">Export CSV</a>
          <a href="<?= e(appUrl('api/export_csv.php?type=mutations')) ?>" id="btn-export-mut-csv" class="btn btn-outline">Export Mutasi</a>
        </div>
      </div>

      <div class="table-responsive">
        <table class="data-table" id="transactions-table">
          <thead>
            <tr>
              <th>Tanggal</th>
              <th>Sumber</th>
              <th class="text-right">Galon</th>
              <th class="text-right">Omzet Kotor</th>
              <th class="text-right">Pengeluaran</th>
              <th class="text-right">Tabungan Bersih</th>
              <th>Catatan</th>
              <th class="text-center">Aksi</th>
            </tr>
          </thead>
          <tbody id="transactions-tbody">
            <tr>
              <td colspan="8" class="text-center muted">Memuat data transaksi...</td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="summary-row">
              <td colspan="2"><strong>Total Terfilter (<span id="filtered-count">0</span> data)</strong></td>
              <td class="text-right"><strong id="filtered-gallons">0</strong></td>
              <td class="text-right"><strong id="filtered-gross">Rp0</strong></td>
              <td class="text-right text-danger"><strong id="filtered-expense">Rp0</strong></td>
              <td class="text-right"><strong id="filtered-net">Rp0</strong></td>
              <td colspan="2"></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </section>

    <!-- Audit Logs -->
    <section class="card">
      <div class="card-header">
        <div>
          <h2>Log Aktivitas (Audit Trail)</h2>
          <p class="card-subtitle">Jejak keamanan setiap tambah, edit, hapus, setor, tarik, transfer, &amp; kunci kantong</p>
        </div>
        <button type="button" class="btn btn-outline btn-sm" id="btn-refresh-audit">Muat Ulang Log</button>
      </div>
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Waktu</th>
              <th>Aksi</th>
              <th>Entitas</th>
              <th>Keterangan</th>
              <th>IP</th>
            </tr>
          </thead>
          <tbody id="audit-tbody">
            <tr>
              <td colspan="5" class="text-center muted">Memuat log aktivitas...</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </main>

  <!-- Modal Tambah/Edit Transaksi -->
  <div id="tx-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="tx-modal-title" hidden>
    <div class="modal-backdrop" data-close-modal="tx-modal"></div>
    <div class="modal-dialog">
      <div class="modal-header">
        <h3 id="tx-modal-title">Tambah Transaksi</h3>
        <button type="button" class="modal-close" data-close-modal="tx-modal" aria-label="Tutup">&times;</button>
      </div>
      <form id="tx-form" class="modal-body">
        <input type="hidden" id="tx-id" value="">
        <div class="form-row-2">
          <div class="form-group">
            <label for="tx-date">Tanggal</label>
            <input type="date" id="tx-date" required value="<?= e($today) ?>">
          </div>
          <div class="form-group">
            <label for="tx-source">Sumber</label>
            <select id="tx-source" required>
              <option value="ORTU">Uang Harian</option>
              <option value="DEPOT">DEPOT</option>
              <option value="LAINNYA">LAINNYA</option>
            </select>
          </div>
        </div>
        <div id="tx-depot-fields" class="form-row-2" hidden>
          <div class="form-group">
            <label for="tx-gallon-qty">Jumlah Galon</label>
            <input type="number" id="tx-gallon-qty" min="0" max="10000" value="0">
          </div>
          <div class="form-group">
            <label for="tx-price-per-gallon">Harga per Galon (Rp)</label>
            <input type="number" id="tx-price-per-gallon" min="0" step="500" value="5000">
          </div>
        </div>
        <div class="form-row-2">
          <div class="form-group">
            <label for="tx-gross-amount">Omzet Kotor (Rp)</label>
            <input type="number" id="tx-gross-amount" min="0" step="500" value="20000" required>
          </div>
          <div class="form-group">
            <label for="tx-expense-amount">Pengeluaran (Rp)</label>
            <input type="number" id="tx-expense-amount" min="0" step="500" value="0" required>
          </div>
        </div>
        <div class="quick-preview modal-preview">
          <div><span>Estimasi Tabungan Bersih:</span><strong id="tx-modal-net-preview">Rp20.000</strong></div>
        </div>
        <div class="form-group">
          <label for="tx-note">Catatan</label>
          <input type="text" id="tx-note" maxlength="255" placeholder="Tambahkan catatan singkat (opsional)">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" data-close-modal="tx-modal">Batal</button>
          <button type="submit" class="btn btn-primary" id="tx-submit-btn">Simpan Transaksi</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Tambah/Edit Kantong Tabungan -->
  <div id="target-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="target-modal-title" hidden>
    <div class="modal-backdrop" data-close-modal="target-modal"></div>
    <div class="modal-dialog">
      <div class="modal-header">
        <h3 id="target-modal-title">Tambah Kantong Tabungan</h3>
        <button type="button" class="modal-close" data-close-modal="target-modal" aria-label="Tutup">&times;</button>
      </div>
      <form id="target-form" class="modal-body">
        <input type="hidden" id="target-id" value="">
        <div class="form-group">
          <label for="target-title">Nama Kantong</label>
          <input type="text" id="target-title" maxlength="120" required placeholder="Misal: Dana Darurat, Tabungan Nikah">
        </div>
        <div class="form-row-2">
          <div class="form-group">
            <label for="target-category">Kategori</label>
            <select id="target-category">
              <option value="Dana Darurat">Dana Darurat</option>
              <option value="Tabungan Nikah">Tabungan Nikah</option>
              <option value="Investasi Emas">Investasi Emas</option>
              <option value="Modal Usaha">Modal Usaha</option>
              <option value="Pendidikan">Pendidikan</option>
              <option value="Umum">Umum</option>
            </select>
          </div>
          <div class="form-group">
            <label for="target-amount">Target Nominal (Rp)</label>
            <input type="number" id="target-amount" min="1000" step="1000" required placeholder="3000000">
          </div>
        </div>
        <div class="form-group">
          <label for="target-deadline">Batas Waktu (Opsional)</label>
          <input type="date" id="target-deadline">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" data-close-modal="target-modal">Batal</button>
          <button type="submit" class="btn btn-primary" id="target-submit-btn">Simpan Kantong</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Setor / Tarik Kantong -->
  <div id="pocket-mut-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="pm-modal-title" hidden>
    <div class="modal-backdrop" data-close-modal="pocket-mut-modal"></div>
    <div class="modal-dialog">
      <div class="modal-header">
        <h3 id="pm-modal-title">Setor Dana</h3>
        <button type="button" class="modal-close" data-close-modal="pocket-mut-modal" aria-label="Tutup">&times;</button>
      </div>
      <form id="pocket-mut-form" class="modal-body">
        <input type="hidden" id="pm-action" value="deposit">
        <input type="hidden" id="pm-target-id" value="">
        <p class="card-subtitle" id="pm-pocket-info" style="margin-bottom:0.75rem;"></p>
        <div class="form-row-2">
          <div class="form-group">
            <label for="pm-date">Tanggal</label>
            <input type="date" id="pm-date" required value="<?= e($today) ?>">
          </div>
          <div class="form-group">
            <label for="pm-amount">Nominal (Rp)</label>
            <input type="number" id="pm-amount" min="1" step="500" required placeholder="50000">
          </div>
        </div>
        <div class="form-group">
          <label for="pm-reason" id="pm-reason-label">Sumber Dana</label>
          <input type="text" id="pm-reason" maxlength="150" required placeholder="Misal: Gaji, Depot Galon, Bonus">
        </div>
        <div class="form-group" id="pm-pin-group" hidden>
          <label for="pm-pin">PIN Konfirmasi Kantong (4–6 digit)</label>
          <input type="password" id="pm-pin" inputmode="numeric" maxlength="6" placeholder="Masukkan PIN">
        </div>
        <div class="form-group">
          <label for="pm-note">Catatan (Opsional)</label>
          <input type="text" id="pm-note" maxlength="255">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" data-close-modal="pocket-mut-modal">Batal</button>
          <button type="submit" class="btn btn-primary" id="pm-submit-btn">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Transfer Antar-Kantong -->
  <div id="transfer-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="transfer-modal-title" hidden>
    <div class="modal-backdrop" data-close-modal="transfer-modal"></div>
    <div class="modal-dialog">
      <div class="modal-header">
        <h3 id="transfer-modal-title">Transfer Antar-Kantong</h3>
        <button type="button" class="modal-close" data-close-modal="transfer-modal" aria-label="Tutup">&times;</button>
      </div>
      <form id="transfer-form" class="modal-body">
        <div class="form-row-2">
          <div class="form-group">
            <label for="tr-from">Dari Kantong</label>
            <select id="tr-from" required></select>
          </div>
          <div class="form-group">
            <label for="tr-to">Ke Kantong</label>
            <select id="tr-to" required></select>
          </div>
        </div>
        <div class="form-row-2">
          <div class="form-group">
            <label for="tr-date">Tanggal</label>
            <input type="date" id="tr-date" required value="<?= e($today) ?>">
          </div>
          <div class="form-group">
            <label for="tr-amount">Nominal (Rp)</label>
            <input type="number" id="tr-amount" min="1" step="500" required>
          </div>
        </div>
        <div class="form-group">
          <label for="tr-reason">Alasan Transfer (Opsional)</label>
          <input type="text" id="tr-reason" maxlength="150" placeholder="Misal: Alokasi ulang dana">
        </div>
        <div class="form-group" id="tr-pin-group" hidden>
          <label for="tr-pin">PIN Kantong Asal (jika terkunci)</label>
          <input type="password" id="tr-pin" inputmode="numeric" maxlength="6" placeholder="Masukkan PIN">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" data-close-modal="transfer-modal">Batal</button>
          <button type="submit" class="btn btn-primary" id="tr-submit-btn">Transfer Sekarang</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Kunci / Buka Kunci Kantong -->
  <div id="lock-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="lock-modal-title" hidden>
    <div class="modal-backdrop" data-close-modal="lock-modal"></div>
    <div class="modal-dialog">
      <div class="modal-header">
        <h3 id="lock-modal-title">Kunci Kantong</h3>
        <button type="button" class="modal-close" data-close-modal="lock-modal" aria-label="Tutup">&times;</button>
      </div>
      <form id="lock-form" class="modal-body">
        <input type="hidden" id="lock-target-id" value="">
        <input type="hidden" id="lock-action" value="lock">
        <p class="card-subtitle" id="lock-info" style="margin-bottom:0.75rem;"></p>
        <div class="form-group">
          <label for="lock-pin" id="lock-pin-label">PIN Konfirmasi (4–6 digit angka)</label>
          <input type="password" id="lock-pin" inputmode="numeric" maxlength="6" placeholder="Contoh: 1234">
        </div>
        <div class="form-group" id="lock-date-group">
          <label for="lock-unlock-date">Tanggal Jatuh Tempo (Opsional)</label>
          <input type="date" id="lock-unlock-date">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" data-close-modal="lock-modal">Batal</button>
          <button type="submit" class="btn btn-primary" id="lock-submit-btn">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Transaksi Emas -->
  <div id="gold-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="gold-modal-title" hidden>
    <div class="modal-backdrop" data-close-modal="gold-modal"></div>
    <div class="modal-dialog">
      <div class="modal-header">
        <h3 id="gold-modal-title">Catat Transaksi Emas</h3>
        <button type="button" class="modal-close" data-close-modal="gold-modal" aria-label="Tutup">&times;</button>
      </div>
      <form id="gold-form" class="modal-body">
        <div class="form-row-2">
          <div class="form-group">
            <label for="gold-date">Tanggal</label>
            <input type="date" id="gold-date" required value="<?= e($today) ?>">
          </div>
          <div class="form-group">
            <label for="gold-type">Tipe</label>
            <select id="gold-type" required>
              <option value="BUY">Beli Emas (BUY)</option>
              <option value="SELL">Jual Emas (SELL)</option>
            </select>
          </div>
        </div>
        <div class="form-row-2">
          <div class="form-group">
            <label for="gold-grams">Berat (gram, hingga 4 desimal)</label>
            <input type="number" id="gold-grams" min="0.0001" step="0.0001" required placeholder="0.0500">
          </div>
          <div class="form-group">
            <label for="gold-price">Harga per Gram (Rp)</label>
            <input type="number" id="gold-price" min="1000" step="1000" required placeholder="1450000">
          </div>
        </div>
        <div class="quick-preview modal-preview">
          <div><span>Estimasi Total Nilai:</span><strong id="gold-total-preview">Rp0</strong></div>
        </div>
        <div class="form-row-2">
          <div class="form-group">
            <label for="gold-platform">Platform (Opsional)</label>
            <input type="text" id="gold-platform" maxlength="100" placeholder="Antam / Pegadaian / Treasury">
          </div>
          <div class="form-group">
            <label for="gold-note">Catatan (Opsional)</label>
            <input type="text" id="gold-note" maxlength="255">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" data-close-modal="gold-modal">Batal</button>
          <button type="submit" class="btn btn-primary" id="gold-submit-btn">Simpan Emas</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Ganti Password -->
  <div id="password-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="password-modal-title" hidden>
    <div class="modal-backdrop" data-close-modal="password-modal"></div>
    <div class="modal-dialog">
      <div class="modal-header">
        <h3 id="password-modal-title">Ganti Password</h3>
        <button type="button" class="modal-close" data-close-modal="password-modal" aria-label="Tutup">&times;</button>
      </div>
      <form id="password-form" class="modal-body">
        <div class="form-group">
          <label for="current-password">Password Saat Ini</label>
          <input type="password" id="current-password" required autocomplete="current-password">
        </div>
        <div class="form-group">
          <label for="new-password">Password Baru</label>
          <input type="password" id="new-password" minlength="6" required autocomplete="new-password">
        </div>
        <div class="form-group">
          <label for="confirm-new-password">Konfirmasi Password Baru</label>
          <input type="password" id="confirm-new-password" minlength="6" required autocomplete="new-password">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" data-close-modal="password-modal">Batal</button>
          <button type="submit" class="btn btn-primary" id="password-submit-btn">Simpan Password</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Pengaturan Berhenti Merokok -->
  <div id="smoke-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="smoke-modal-title" hidden>
    <div class="modal-backdrop" data-close-modal="smoke-modal"></div>
    <div class="modal-dialog">
      <div class="modal-header">
        <h3 id="smoke-modal-title">Pengaturan Berhenti Merokok Total</h3>
        <button type="button" class="modal-close" data-close-modal="smoke-modal" aria-label="Tutup">&times;</button>
      </div>
      <form id="smoke-form" class="modal-body">
        <div class="form-group">
          <label for="smoke-quit-at">Waktu Mulai Berhenti (WIB)</label>
          <input type="datetime-local" id="smoke-quit-at">
          <span class="kpi-meta">Kosongkan untuk mulai detik ini.</span>
        </div>
        <div class="form-row-2">
          <div class="form-group">
            <label for="smoke-per-day">Rata-rata Rokok / Hari (batang)</label>
            <input type="number" id="smoke-per-day" min="1" max="200" value="12" required>
          </div>
          <div class="form-group">
            <label for="smoke-per-pack">Isi per Bungkus (batang)</label>
            <input type="number" id="smoke-per-pack" min="1" max="100" value="12" required>
          </div>
        </div>
        <div class="form-group">
          <label for="smoke-pack-price">Harga 1 Bungkus (Rp)</label>
          <input type="number" id="smoke-pack-price" min="1000" step="500" value="25000" required>
        </div>
        <div class="form-group">
          <label for="smoke-motivation">Alasan Utama Berhenti (Motivasi)</label>
          <input type="text" id="smoke-motivation" maxlength="255" placeholder="Misal: Biar sehat, napas lega, dan uangnya ditabung">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" data-close-modal="smoke-modal">Batal</button>
          <button type="submit" class="btn btn-success" id="smoke-submit-btn">Simpan &amp; Aktifkan</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Darurat Craving 3 Menit -->
  <div id="craving-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="craving-modal-title" hidden>
    <div class="modal-backdrop" data-close-modal="craving-modal"></div>
    <div class="modal-dialog">
      <div class="modal-header">
        <h3 id="craving-modal-title">Tahan Sebentar — Keinginan Hanya 3 Menit!</h3>
        <button type="button" class="modal-close" data-close-modal="craving-modal" aria-label="Tutup">&times;</button>
      </div>
      <div class="modal-body craving-body">
        <p class="craving-intro">Ikuti ritme napas di bawah ini sampai timer selesai:</p>
        <div class="craving-timer-circle">
          <strong id="craving-countdown">03:00</strong>
          <span id="craving-breath-phase">Tarik napas pelan...</span>
        </div>
        <div class="craving-reminder-box">
          <div><strong>Ingat alasan Anda:</strong> <span id="craving-motivation-echo">Tetap sehat &amp; bebas rokok!</span></div>
          <div><strong>Jika merokok lagi:</strong> Anda membuang rekor <span id="craving-streak-echo">0 hari</span> dan uang <span id="craving-saved-echo">Rp0</span>.</div>
          <div><strong>Tips cepat:</strong> Minum air putih dingin, kunyah permen, atau jalan kaki 2 menit.</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" id="btn-craving-restart">Ulangi 3 Menit</button>
          <button type="button" class="btn btn-success" data-close-modal="craving-modal">Saya Berhasil Bertahan!</button>
        </div>
      </div>
    </div>
  </div>

  <script id="app-config" type="application/json">
    <?= json_encode($appConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>
  </script>
  <script src="<?= e(appUrl('assets/app.js')) ?>" defer></script>
</body>

</html>