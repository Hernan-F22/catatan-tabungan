# Catatan & Target Tabungan (Vercel + TiDB Cloud)

Aplikasi web pencatat keuangan harian (**Uang Harian** & **Depot Galon**), pengeluaran, target tabungan, proyeksi 30 hari, serta export CSV — dibangun siap-deploy untuk **GitHub -> Vercel** dan database **TiDB Cloud Serverless**.

## Struktur Proyek
- `public/` — Halaman HTML statis (`index.html`, `login.html`, `register.html`) dan aset (`assets/style.css`, `assets/app.js`, `assets/favicon.svg`)
- `api/` — Vercel Node.js Serverless Functions (`auth.js`, `transactions.js`, `targets.js`, `export_csv.js`)
- `lib/` — Pool koneksi TiDB Cloud SSL (`db.js`), autentikasi cookie bertanda tangan HMAC + CSRF (`auth.js`), serta validasi & filter transaksi (`transactions.js`)
- `database/schema.sql` — Skema tabel `users`, `savings_targets`, `transactions`, beserta akun awal (`admin` / `tabungan123`)
- `vercel.json` — Konfigurasi routing & header keamanan Vercel

## Langkah Deploy (GitHub -> Vercel -> TiDB Cloud)

### 1. Siapkan Database di TiDB Cloud
1. Buat cluster **TiDB Cloud Serverless** (gratis) dan buat database `tabungan_db` (atau langsung jalankan `database/schema.sql` di **SQL Editor** TiDB Cloud).
2. Catat detail koneksi TiDB Cloud: `Host`, `Port` (`4000`), `User`, `Password`, dan nama database (`tabungan_db`).
3. Login awal memakai akun bawaan dari `schema.sql`:
   - **Username:** `admin`
   - **Password:** `tabungan123` *(segera ganti lewat tombol **Ganti Password** setelah login, atau daftar akun baru lewat `/register`)*.

### 2. Push ke GitHub
Upload seluruh isi folder proyek ini ke repository GitHub Anda (file `.env` otomatis diabaikan oleh `.gitignore`).

### 3. Deploy ke Vercel
1. Masuk ke [Vercel](https://vercel.com), klik **Add New Project**, lalu import repository GitHub Anda.
2. Pada bagian **Framework Preset**, pilih **Other** (default).
3. Tambahkan **Environment Variables** berikut di Vercel (lihat `.env.example`):
   - `DB_HOST` = host TiDB Cloud Anda (mis. `gateway01.ap-southeast-1.prod.aws.tidbcloud.com`)
   - `DB_PORT` = `4000`
   - `DB_NAME` = `tabungan_db`
   - `DB_USER` = username TiDB Cloud Anda (mis. `xxxxxxxxxx.root`)
   - `DB_PASS` = password TiDB Cloud Anda
   - `DB_SSL` = `true`
   - `DB_SSL_VERIFY` = `true`
   - `DB_TIMEZONE` = `+07:00`
   - `SESSION_SECRET` = string acak panjang minimal 32 karakter (jangan gunakan nilai contoh)
4. Klik **Deploy**. Vercel akan otomatis menginstal `mysql2` dan `bcryptjs` lalu menayangkan aplikasi Anda.
