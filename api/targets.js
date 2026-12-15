import { query } from '../lib/db.js';
import { readJsonBody, requireAuth, sendJson } from '../lib/auth.js';
import { isValidDateYmd } from '../lib/transactions.js';

function validateTargetPayload(input) {
  const title = String(input?.title ?? '').trim().slice(0, 120);
  if (!title) {
    return { ok: false, error: 'Judul target tabungan wajib diisi.' };
  }

  const amountNum = Number(input?.target_amount ?? 0);
  if (!Number.isFinite(amountNum) || amountNum <= 0) {
    return { ok: false, error: 'Nominal target harus lebih besar dari Rp0.' };
  }
  const targetAmount = Math.round(amountNum);

  const deadlineRaw = String(input?.deadline ?? '').trim();
  let deadline = null;
  if (deadlineRaw !== '') {
    if (!isValidDateYmd(deadlineRaw)) {
      return { ok: false, error: 'Format tanggal target harus YYYY-MM-DD.' };
    }
    deadline = deadlineRaw;
  }

  return {
    ok: true,
    data: {
      title,
      target_amount: targetAmount,
      deadline,
    },
  };
}

export default async function handler(req, res) {
  const method = (req.method || 'GET').toUpperCase();

  if (method === 'GET') {
    const session = requireAuth(req, res);
    if (!session) return;

    try {
      const targets = await query(
        `SELECT id, user_id, title, target_amount, deadline, created_at
         FROM savings_targets
         WHERE user_id = ?
         ORDER BY id DESC`,
        [session.uid]
      );
      const normalized = targets.map((t) => ({
        ...t,
        id: Number(t.id),
        user_id: Number(t.user_id),
        target_amount: Number(t.target_amount),
      }));

      const sumRows = await query(
        'SELECT COALESCE(SUM(net_saved), 0) AS total_net FROM transactions WHERE user_id = ?',
        [session.uid]
      );
      const totalNet = Number(sumRows[0]?.total_net || 0);

      return sendJson(res, 200, {
        success: true,
        targets: normalized,
        total_net_saved: totalNet,
      });
    } catch (err) {
      console.error('[API Targets GET Error]', err);
      return sendJson(res, 500, { success: false, message: 'Terjadi kesalahan pada server atau database.' });
    }
  }

  const body = await readJsonBody(req);
  const session = requireAuth(req, res, { checkCsrf: true, bodyCsrf: body._csrf });
  if (!session) return;

  try {
    if (method === 'POST') {
      const validation = validateTargetPayload(body);
      if (!validation.ok) {
        return sendJson(res, 422, { success: false, message: validation.error });
      }
      const d = validation.data;
      const result = await query(
        'INSERT INTO savings_targets (user_id, title, target_amount, deadline) VALUES (?, ?, ?, ?)',
        [session.uid, d.title, d.target_amount, d.deadline]
      );

      return sendJson(res, 201, {
        success: true,
        message: 'Target tabungan berhasil ditambahkan.',
        id: Number(result.insertId || 0),
      });
    }

    if (method === 'PUT') {
      const id = Number(req.query?.id ?? body.id ?? 0);
      if (!Number.isInteger(id) || id <= 0) {
        return sendJson(res, 422, { success: false, message: 'ID target tidak valid.' });
      }

      const existing = await query('SELECT id FROM savings_targets WHERE id = ? AND user_id = ? LIMIT 1', [
        id,
        session.uid,
      ]);
      if (existing.length === 0) {
        return sendJson(res, 404, { success: false, message: 'Target tabungan tidak ditemukan.' });
      }

      const validation = validateTargetPayload(body);
      if (!validation.ok) {
        return sendJson(res, 422, { success: false, message: validation.error });
      }

      const d = validation.data;
      await query(
        'UPDATE savings_targets SET title = ?, target_amount = ?, deadline = ? WHERE id = ? AND user_id = ?',
        [d.title, d.target_amount, d.deadline, id, session.uid]
      );

      return sendJson(res, 200, { success: true, message: 'Target tabungan berhasil diperbarui.' });
    }

    if (method === 'DELETE') {
      const id = Number(req.query?.id ?? body.id ?? 0);
      if (!Number.isInteger(id) || id <= 0) {
        return sendJson(res, 422, { success: false, message: 'ID target tidak valid.' });
      }

      const result = await query('DELETE FROM savings_targets WHERE id = ? AND user_id = ?', [
        id,
        session.uid,
      ]);
      if (!result.affectedRows) {
        return sendJson(res, 404, { success: false, message: 'Target tabungan tidak ditemukan.' });
      }

      return sendJson(res, 200, { success: true, message: 'Target tabungan berhasil dihapus.' });
    }

    return sendJson(res, 405, { success: false, message: 'Metode HTTP tidak didukung.' });
  } catch (err) {
    console.error('[API Targets Error]', err);
    return sendJson(res, 500, { success: false, message: 'Terjadi kesalahan pada server atau database.' });
  }
}
