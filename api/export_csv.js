import { requireAuth } from '../lib/auth.js';
import { fetchFilteredTransactions, getTodayJakartaYmd } from '../lib/transactions.js';

function sanitizeCsvCell(value) {
  const str = String(value ?? '');
  if (str !== '' && ['=', '+', '-', '@', '\t', '\r'].includes(str[0])) {
    return `'${str}`;
  }
  return str;
}

function escapeCsvField(value) {
  const str = String(value ?? '');
  if (/[",\r\n]/.test(str)) {
    return `"${str.replace(/"/g, '""')}"`;
  }
  return str;
}

function toCsvRow(fields) {
  return fields.map(escapeCsvField).join(',') + '\r\n';
}

export default async function handler(req, res) {
  const session = requireAuth(req, res, { redirectOnUnauth: true });
  if (!session) return;

  try {
    const month = req.query?.month ? String(req.query.month) : null;
    const source = req.query?.source ? String(req.query.source) : null;
    const result = await fetchFilteredTransactions(session.uid, month, source);

    const parts = ['catatan-tabungan'];
    if (result.filters.month) parts.push(result.filters.month);
    if (result.filters.source) parts.push(result.filters.source.toLowerCase());
    parts.push(getTodayJakartaYmd().replace(/-/g, ''));
    const filename = `${parts.join('-')}.csv`;

    res.statusCode = 200;
    res.setHeader('Content-Type', 'text/csv; charset=utf-8');
    res.setHeader('Content-Disposition', `attachment; filename="${filename}"`);
    res.setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');

    let csv = '\uFEFF';
    csv += toCsvRow([
      'ID',
      'Tanggal',
      'Sumber',
      'Jumlah Galon',
      'Harga per Galon (Rp)',
      'Omzet Kotor (Rp)',
      'Pengeluaran (Rp)',
      'Tabungan Bersih (Rp)',
      'Catatan',
      'Dibuat Pada',
    ]);

    for (const row of result.rows) {
      const sourceLabel = row.source === 'ORTU' ? 'UANG HARIAN' : String(row.source);
      csv += toCsvRow([
        row.id,
        row.date,
        sourceLabel,
        row.gallon_qty,
        row.price_per_gallon,
        row.gross_amount,
        row.expense_amount,
        row.net_saved,
        sanitizeCsvCell(row.note || ''),
        row.created_at || '',
      ]);
    }

    const s = result.summary;
    csv += '\r\n';
    csv += toCsvRow([
      'TOTAL',
      '',
      '',
      s.total_gallons,
      '',
      s.total_gross,
      s.total_expense,
      s.total_net,
      `Jumlah Transaksi: ${s.count}`,
      '',
    ]);

    res.end(csv);
  } catch (err) {
    console.error('[Export CSV Error]', err);
    res.statusCode = 500;
    res.setHeader('Content-Type', 'text/plain; charset=utf-8');
    res.end('Gagal mengekspor CSV. Periksa koneksi database.');
  }
}
