# Catatan & Target Tabungan v2 (PHP Native PDO — Dual-Mode XAMPP & TiDB Cloud di Vercel)

Aplikasi web tabungan pribadi berbasis **PHP 8+ Native (PDO)**, HTML5, CSS3, Vanilla JavaScript, Chart.js (CDN), dan MySQL/TiDB Cloud dengan dukungan **dual-mode**:
- **Lokal:** XAMPP (MySQL port `3306`, membaca `.env`)
- **Produksi:** Vercel (`vercel-php@0.7.3`) + TiDB Cloud (SSL/TLS, membaca Environment Variables Vercel & cookie sesi stateless HMAC-SHA256)

## Fitur Utama
1. **Multi-Kantong Tabungan (Sinking Funds) + Lock:**
   - Kantong terpisah (`Dana Darurat`, `Tabungan Nikah`, `Investasi Emas`, `Modal Usaha`, dll.) dengan progress bar & estimasi waktu tercapai dari rata-rata setoran bulanan.
   - Setoran dengan kategori sumber dana, penarikan dengan alasan, dan transfer antar-kantong menggunakan **PDO Transaction (`beginTransaction`, `commit`, `rollBack`) + `FOR UPDATE`**.
   - Kunci kantong dengan **PIN konfirmasi (bcrypt)** atau **tanggal jatuh tempo**.
2. **Pelacakan Aset Emas (Multi-Aset):**
   - Pencatatan beli/jual emas hingga **4 angka di belakang koma** (`DECIMAL(12,4)`).
   - Hitung otomatis **Average Buy Price** per gram & simulasi nilai aset terbaru berdasarkan input harga buyback.
3. **Mode Berhenti Merokok Total:**
   - Penghitung real-time, rokok dihindari, uang terselamatkan, klaim ke tabungan (PDO Transaction), milestone kesehatan, dan modal darurat craving 3 menit (napas 4-4-6).
4. **Dashboard, Quick Entry, Audit Log & Export CSV:**
   - **Chart.js** Line Chart (pertumbuhan saldo bulanan) & Doughnut Chart (proporsi kantong tabungan).
   - Tombol Quick Entry mobile-friendly (**+Rp20.000**, **+Rp50.000**, **+Rp100.000**), Uang Harian (nominal bebas), dan Depot Galon (0–10 × Rp5.000).
   - Tabel **`audit_logs`** mencatat aktivitas tambah, edit, hapus, setor, tarik, transfer, lock/unlock, dan klaim.
   - Export CSV untuk transaksi harian, mutasi kantong, maupun riwayat emas dengan filter **rentang tanggal**.

## Setup Database
- **Database baru:** impor [`database/schema.sql`](database/schema.sql).
- **Database yang sudah berjalan (v1):** impor [`database/migrations_v2.sql`](database/migrations_v2.sql) di phpMyAdmin lokal maupun SQL Editor TiDB Cloud.

## Environment Variables (Vercel)
Atur variabel berikut di **Vercel → Settings → Environment Variables** (lihat `.env.example`):
- `DB_HOST`, `DB_PORT` (`4000`), `DB_NAME` (`tabungan_db`), `DB_USER`, `DB_PASS`
- `DB_SSL` (`true`), `DB_SSL_VERIFY` (`true`), `DB_TIMEZONE` (`+07:00`)
- `APP_ENV` (`production`)
- `SESSION_SECRET` (string acak minimal 32 karakter)
