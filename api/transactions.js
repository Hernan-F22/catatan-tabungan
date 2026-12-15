import { query } from '../lib/db.js';
import { readJsonBody, requireAuth, sendJson } from '../lib/auth.js';
import {
  fetchFilteredTransactions,
  getMonthDateRange,
  getTodayJakartaYmd,
  validateTransactionPayload,
} from '../lib/transactions.js';

export default async function handler(req, res) {
  const method = (req.method || 'GET').toUpperCase();

  if (method === 'GET') {
    const session = requireAuth(req, res);
    if (!session) return;

    try {
      const month = req.query?.month ? String(req.query.month) : null;
      const source = req.query?.source ? String(req.query.source) : null;

      const filtered = await fetchFilteredTransactions(session.uid, month, source);
      const todayYmd = getTodayJakartaYmd();
      const currentYm = todayYmd.slice(0, 7);
      const { startDate, endDate } = getMonthDateRange(currentYm);

      const overallRows = await query(
        `SELECT
           COALESCE(SUM(net_saved), 0) AS total_net_all_time,
           COALESCE(SUM(CASE WHEN date >= ? AND date <= ? THEN gross_amount ELSE 0 END), 0) AS current_month_gross,
           COALESCE(SUM(CASE WHEN date >= ? AND date <= ? THEN expense_amount ELSE 0 END), 0) AS current_month_expense,
           COALESCE(SUM(CASE WHEN date >= ? AND date <= ? THEN net_saved ELSE 0 END), 0) AS current_month_net,
           COALESCE(SUM(CASE WHEN date >= ? AND date <= ? THEN gallon_qty ELSE 0 END), 0) AS current_month_gallons
         FROM transactions
         WHERE user_id = ?`,
        [startDate, endDate, startDate, endDate, startDate, endDate, startDate, endDate, session.uid]
      );
      const overall = overallRows[0] || {};

      const monthRows = await query(
        `SELECT DISTINCT LEFT(date, 7) AS ym
         FROM transactions
         WHERE user_id = ?
         ORDER BY ym DESC`,
        [session.uid]
      );
      const availableMonths = monthRows.map((r) => String(r.ym || '')).filter(Boolean);
      if (!availableMonths.includes(currentYm)) {
        availableMonths.unshift(currentYm);
        availableMonths.sort((a, b) => b.localeCompare(a));
      }

      return sendJson(res, 200, {
        success: true,
        transactions: filtered.rows,
        filtered_summary: filtered.summary,
        filters: filtered.filters,
        available_months: availableMonths,
        overall_summary: {
          total_net_all_time: Number(overall.total_net_all_time || 0),
          current_month_gross: Number(overall.current_month_gross || 0),
          current_month_expense: Number(overall.current_month_expense || 0),
          current_month_net: Number(overall.current_month_net || 0),
          current_month_gallons: Number(overall.current_month_gallons || 0),
        },
      });
    } catch (err) {
      console.error('[API Transactions GET Error]', err);
      return sendJson(res, 500, { success: false, message: 'Terjadi kesalahan pada server atau database.' });
    }
  }

  const body = await readJsonBody(req);
  const session = requireAuth(req, res, { checkCsrf: true, bodyCsrf: body._csrf });
  if (!session) return;

  try {
    if (method === 'POST') {
      const validation = validateTransactionPayload(body);
      if (!validation.ok) {
        return sendJson(res, 422, { success: false, message: validation.error });
      }

      const d = validation.data;
      const result = await query(
        `INSERT INTO transactions
           (user_id, date, source, gallon_qty, price_per_gallon, gross_amount, expense_amount, net_saved, note)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)`,
        [
          session.uid,
          d.date,
          d.source,
          d.gallon_qty,
          d.price_per_gallon,
          d.gross_amount,
          d.expense_amount,
          d.net_saved,
          d.note,
        ]
      );

      const newId = Number(result.insertId || 0);
      const createdRows = newId
        ? await query(
            `SELECT id, user_id, date, source, gallon_qty, price_per_gallon, gross_amount, expense_amount, net_saved, note, created_at
             FROM transactions WHERE id = ? AND user_id = ? LIMIT 1`,
            [newId, session.uid]
          )
        : [];

      return sendJson(res, 201, {
        success: true,
        message: 'Transaksi berhasil disimpan.',
        transaction: createdRows[0] || null,
      });
    }

    if (method === 'PUT') {
      const id = Number(req.query?.id ?? body.id ?? 0);
      if (!Number.isInteger(id) || id <= 0) {
        return sendJson(res, 422, { success: false, message: 'ID transaksi tidak valid.' });
      }

      const existing = await query('SELECT id FROM transactions WHERE id = ? AND user_id = ? LIMIT 1', [
        id,
        session.uid,
      ]);
      if (existing.length === 0) {
        return sendJson(res, 404, { success: false, message: 'Transaksi tidak ditemukan.' });
      }

      const validation = validateTransactionPayload(body);
      if (!validation.ok) {
        return sendJson(res, 422, { success: false, message: validation.error });
      }

      const d = validation.data;
      await query(
        `UPDATE transactions
         SET date = ?,
             source = ?,
             gallon_qty = ?,
             price_per_gallon = ?,
             gross_amount = ?,
             expense_amount = ?,
             net_saved = ?,
             note = ?
         WHERE id = ? AND user_id = ?`,
        [
          d.date,
          d.source,
          d.gallon_qty,
          d.price_per_gallon,
          d.gross_amount,
          d.expense_amount,
          d.net_saved,
          d.note,
          id,
          session.uid,
        ]
      );

      return sendJson(res, 200, { success: true, message: 'Transaksi berhasil diperbarui.' });
    }

    if (method === 'DELETE') {
      const id = Number(req.query?.id ?? body.id ?? 0);
      if (!Number.isInteger(id) || id <= 0) {
        return sendJson(res, 422, { success: false, message: 'ID transaksi tidak valid.' });
      }

      const result = await query('DELETE FROM transactions WHERE id = ? AND user_id = ?', [
        id,
        session.uid,
      ]);
      if (!result.affectedRows) {
        return sendJson(res, 404, { success: false, message: 'Transaksi tidak ditemukan.' });
      }

      return sendJson(res, 200, { success: true, message: 'Transaksi berhasil dihapus.' });
    }

    return sendJson(res, 405, { success: false, message: 'Metode HTTP tidak didukung.' });
  } catch (err) {
    console.error('[API Transactions Error]', err);
    return sendJson(res, 500, { success: false, message: 'Terjadi kesalahan pada server atau database.' });
  }
}
