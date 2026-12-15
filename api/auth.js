import { query } from '../lib/db.js';
import {
  clearSessionCookie,
  createSessionData,
  getSession,
  hashPassword,
  readJsonBody,
  requireAuth,
  sendJson,
  setSessionCookie,
  verifyPassword,
} from '../lib/auth.js';
import { getTodayJakartaYmd } from '../lib/transactions.js';

function resolveAction(req) {
  if (req.query?.action) {
    return String(req.query.action).toLowerCase();
  }
  const urlPath = String(req.url || '').split('?')[0];
  const parts = urlPath.split('/').filter(Boolean);
  const last = parts[parts.length - 1] || '';
  return last === 'auth' ? '' : last.toLowerCase();
}

export default async function handler(req, res) {
  const method = (req.method || 'GET').toUpperCase();
  const action = resolveAction(req);

  try {
    if (method === 'GET' && action === 'me') {
      let session = null;
      try {
        session = getSession(req);
      } catch (err) {
        return sendJson(res, 500, { success: false, message: err.message });
      }
      if (!session) {
        return sendJson(res, 401, { success: false, authenticated: false, message: 'Belum login.' });
      }
      const today = getTodayJakartaYmd();
      return sendJson(res, 200, {
        success: true,
        authenticated: true,
        user: { id: session.uid, username: session.uname },
        csrfToken: session.csrf,
        today,
        currentMonth: today.slice(0, 7),
      });
    }

    if (method === 'POST' && action === 'login') {
      const body = await readJsonBody(req);
      const username = String(body.username || '').trim();
      const password = String(body.password || '');

      if (!username || !password) {
        return sendJson(res, 422, { success: false, message: 'Username dan password wajib diisi.' });
      }

      const rows = await query(
        'SELECT id, username, password_hash FROM users WHERE username = ? LIMIT 1',
        [username]
      );
      const user = rows[0];

      if (!user || !(await verifyPassword(password, user.password_hash))) {
        return sendJson(res, 401, { success: false, message: 'Username atau password salah.' });
      }

      const sessionData = createSessionData(user.id, user.username);
      setSessionCookie(req, res, sessionData);

      return sendJson(res, 200, {
        success: true,
        message: 'Login berhasil.',
        user: { id: sessionData.uid, username: sessionData.uname },
      });
    }

    if (method === 'POST' && action === 'register') {
      const body = await readJsonBody(req);
      const username = String(body.username || '').trim();
      const password = String(body.password || '');
      const confirmPassword = String(body.confirm_password || '');

      if (!username || !password || !confirmPassword) {
        return sendJson(res, 422, { success: false, message: 'Semua kolom wajib diisi.' });
      }
      if (!/^[a-zA-Z0-9_.-]{3,50}$/.test(username)) {
        return sendJson(res, 422, {
          success: false,
          message: 'Username harus 3–50 karakter dan hanya boleh huruf, angka, titik (.), garis bawah (_), atau tanda hubung (-).',
        });
      }
      if (password.length < 6) {
        return sendJson(res, 422, { success: false, message: 'Password minimal 6 karakter.' });
      }
      if (password !== confirmPassword) {
        return sendJson(res, 422, { success: false, message: 'Konfirmasi password tidak cocok.' });
      }

      const existing = await query('SELECT id FROM users WHERE username = ? LIMIT 1', [username]);
      if (existing.length > 0) {
        return sendJson(res, 409, {
          success: false,
          message: 'Username sudah digunakan. Silakan pilih username lain.',
        });
      }

      const hash = await hashPassword(password);
      await query('INSERT INTO users (username, password_hash) VALUES (?, ?)', [username, hash]);

      return sendJson(res, 201, {
        success: true,
        message: 'Akun baru berhasil didaftarkan. Silakan masuk.',
        username,
      });
    }

    if (method === 'POST' && action === 'logout') {
      const body = await readJsonBody(req);
      const session = requireAuth(req, res, { checkCsrf: true, bodyCsrf: body._csrf });
      if (!session) return;

      clearSessionCookie(req, res);
      return sendJson(res, 200, { success: true, message: 'Berhasil keluar.' });
    }

    if (method === 'POST' && action === 'change-password') {
      const body = await readJsonBody(req);
      const session = requireAuth(req, res, { checkCsrf: true, bodyCsrf: body._csrf });
      if (!session) return;

      const currentPassword = String(body.current_password || '');
      const newPassword = String(body.new_password || '');
      const confirmPassword = String(body.confirm_password || '');

      if (!currentPassword || !newPassword || !confirmPassword) {
        return sendJson(res, 422, { success: false, message: 'Semua kolom password wajib diisi.' });
      }
      if (newPassword.length < 6) {
        return sendJson(res, 422, { success: false, message: 'Password baru minimal 6 karakter.' });
      }
      if (newPassword !== confirmPassword) {
        return sendJson(res, 422, { success: false, message: 'Konfirmasi password baru tidak cocok.' });
      }
      if (newPassword === currentPassword) {
        return sendJson(res, 422, {
          success: false,
          message: 'Password baru harus berbeda dari password saat ini.',
        });
      }

      const rows = await query('SELECT id, username, password_hash FROM users WHERE id = ? LIMIT 1', [
        session.uid,
      ]);
      const user = rows[0];
      if (!user || !(await verifyPassword(currentPassword, user.password_hash))) {
        return sendJson(res, 422, { success: false, message: 'Password saat ini salah.' });
      }

      const newHash = await hashPassword(newPassword);
      await query('UPDATE users SET password_hash = ? WHERE id = ?', [newHash, session.uid]);

      const rotatedSession = createSessionData(user.id, user.username);
      setSessionCookie(req, res, rotatedSession);

      return sendJson(res, 200, {
        success: true,
        message: 'Password berhasil diperbarui.',
        csrfToken: rotatedSession.csrf,
      });
    }

    return sendJson(res, 404, { success: false, message: 'Endpoint autentikasi tidak ditemukan.' });
  } catch (err) {
    console.error('[API Auth Error]', err);
    if (err?.code === 'ER_DUP_ENTRY') {
      return sendJson(res, 409, {
        success: false,
        message: 'Username sudah digunakan. Silakan pilih username lain.',
      });
    }
    return sendJson(res, 500, {
      success: false,
      message: 'Gagal terhubung ke database. Periksa Environment Variables TiDB Cloud Anda.',
    });
  }
}
