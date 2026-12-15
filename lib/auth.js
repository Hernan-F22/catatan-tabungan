import crypto from 'node:crypto';
import bcrypt from 'bcryptjs';

const COOKIE_NAME = 'tabungan_session';
const SESSION_TTL_SECONDS = 60 * 60 * 24 * 7; // 7 hari

function getSessionSecret() {
  const secret = (process.env.SESSION_SECRET || '').trim();
  if (secret.length < 16) {
    throw new Error('SESSION_SECRET belum dikonfigurasi (minimal 16 karakter).');
  }
  return secret;
}

function base64UrlEncode(input) {
  return Buffer.from(input).toString('base64url');
}

function base64UrlDecode(input) {
  return Buffer.from(input, 'base64url').toString('utf8');
}

function signToken(payloadObj) {
  const secret = getSessionSecret();
  const encodedPayload = base64UrlEncode(JSON.stringify(payloadObj));
  const sig = crypto.createHmac('sha256', secret).update(encodedPayload).digest('base64url');
  return `${encodedPayload}.${sig}`;
}

function verifyToken(token) {
  if (!token || typeof token !== 'string' || !token.includes('.')) {
    return null;
  }
  const secret = getSessionSecret();
  const parts = token.split('.');
  if (parts.length !== 2) {
    return null;
  }
  const [encodedPayload, sig] = parts;
  const expectedSig = crypto.createHmac('sha256', secret).update(encodedPayload).digest('base64url');

  const sigBuf = Buffer.from(sig);
  const expectedBuf = Buffer.from(expectedSig);
  if (sigBuf.length !== expectedBuf.length || !crypto.timingSafeEqual(sigBuf, expectedBuf)) {
    return null;
  }

  try {
    const payload = JSON.parse(base64UrlDecode(encodedPayload));
    if (!payload || typeof payload.uid !== 'number' || typeof payload.exp !== 'number') {
      return null;
    }
    if (payload.exp < Math.floor(Date.now() / 1000)) {
      return null;
    }
    return payload;
  } catch {
    return null;
  }
}

export function parseCookies(req) {
  const header = req.headers?.cookie || '';
  const out = {};
  if (!header) return out;

  for (const part of header.split(';')) {
    const idx = part.indexOf('=');
    if (idx === -1) continue;
    const k = part.slice(0, idx).trim();
    const v = part.slice(idx + 1).trim();
    if (k) {
      try {
        out[k] = decodeURIComponent(v);
      } catch {
        out[k] = v;
      }
    }
  }
  return out;
}

function isHttpsRequest(req) {
  const proto = String(req.headers?.['x-forwarded-proto'] || '').toLowerCase();
  return proto === 'https' || process.env.VERCEL === '1' || process.env.NODE_ENV === 'production';
}

export function createSessionData(userId, username) {
  return {
    uid: Number(userId),
    uname: String(username),
    csrf: crypto.randomBytes(24).toString('hex'),
    exp: Math.floor(Date.now() / 1000) + SESSION_TTL_SECONDS,
  };
}

export function setSessionCookie(req, res, sessionData) {
  const token = signToken(sessionData);
  const parts = [
    `${COOKIE_NAME}=${encodeURIComponent(token)}`,
    'Path=/',
    'HttpOnly',
    'SameSite=Lax',
    `Max-Age=${SESSION_TTL_SECONDS}`,
  ];
  if (isHttpsRequest(req)) {
    parts.push('Secure');
  }
  res.setHeader('Set-Cookie', parts.join('; '));
}

export function clearSessionCookie(req, res) {
  const parts = [
    `${COOKIE_NAME}=`,
    'Path=/',
    'HttpOnly',
    'SameSite=Lax',
    'Max-Age=0',
  ];
  if (isHttpsRequest(req)) {
    parts.push('Secure');
  }
  res.setHeader('Set-Cookie', parts.join('; '));
}

export function getSession(req) {
  const cookies = parseCookies(req);
  const rawToken = cookies[COOKIE_NAME];
  return verifyToken(rawToken);
}

export function sendJson(res, statusCode, payload) {
  res.statusCode = statusCode;
  res.setHeader('Content-Type', 'application/json; charset=utf-8');
  res.setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
  res.end(JSON.stringify(payload));
}

export function verifyCsrfHeader(req, session, bodyToken = null) {
  const headerToken = req.headers?.['x-csrf-token'];
  const candidate = typeof headerToken === 'string' && headerToken !== '' ? headerToken : bodyToken;
  if (!candidate || typeof candidate !== 'string' || !session?.csrf) {
    return false;
  }
  const a = Buffer.from(candidate);
  const b = Buffer.from(String(session.csrf));
  return a.length === b.length && crypto.timingSafeEqual(a, b);
}

export function requireAuth(req, res, { checkCsrf = false, bodyCsrf = null, redirectOnUnauth = false } = {}) {
  let session;
  try {
    session = getSession(req);
  } catch (err) {
    sendJson(res, 500, { success: false, message: err.message });
    return null;
  }

  if (!session) {
    if (redirectOnUnauth) {
      res.statusCode = 302;
      res.setHeader('Location', '/login');
      res.end();
      return null;
    }
    sendJson(res, 401, {
      success: false,
      message: 'Akses ditolak. Silakan login terlebih dahulu.',
    });
    return null;
  }

  if (checkCsrf && !verifyCsrfHeader(req, session, bodyCsrf)) {
    sendJson(res, 403, {
      success: false,
      message: 'Token keamanan (CSRF) tidak valid. Muat ulang halaman lalu coba lagi.',
    });
    return null;
  }

  return session;
}

export async function readJsonBody(req) {
  if (req.body && typeof req.body === 'object' && !Buffer.isBuffer(req.body)) {
    return req.body;
  }
  if (typeof req.body === 'string' && req.body.trim() !== '') {
    try {
      return JSON.parse(req.body);
    } catch {
      return {};
    }
  }

  const chunks = [];
  for await (const chunk of req) {
    chunks.push(typeof chunk === 'string' ? Buffer.from(chunk) : chunk);
  }
  const raw = Buffer.concat(chunks).toString('utf8').trim();
  if (!raw) return {};
  try {
    const parsed = JSON.parse(raw);
    return parsed && typeof parsed === 'object' ? parsed : {};
  } catch {
    return {};
  }
}

/**
 * Verifikasi password yang kompatibel dengan hash bcrypt PHP ($2y$) maupun Node ($2b$/$2a$).
 */
export async function verifyPassword(plainPassword, storedHash) {
  if (!plainPassword || !storedHash) return false;
  const normalizedHash = String(storedHash).replace(/^\$2y\$/, '$2b$');
  return bcrypt.compare(String(plainPassword), normalizedHash);
}

export async function hashPassword(plainPassword) {
  return bcrypt.hash(String(plainPassword), 12);
}
