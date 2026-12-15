import { query } from './db.js';

export const ALLOWED_SOURCES = ['ORTU', 'DEPOT', 'LAINNYA'];
export const DEFAULT_GALLON_PRICE = 5000;
export const DEFAULT_ORTU_AMOUNT = 20000;

export function getTodayJakartaYmd() {
  return new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date());
}

export function getMonthDateRange(ym) {
  const [yStr, mStr] = ym.split('-');
  const year = Number(yStr);
  const month = Number(mStr);
  const lastDay = new Date(Date.UTC(year, month, 0)).getUTCDate();
  return {
    startDate: `${yStr}-${mStr}-01`,
    endDate: `${yStr}-${mStr}-${String(lastDay).padStart(2, '0')}`,
  };
}

export function isValidDateYmd(dateStr) {
  if (typeof dateStr !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) {
    return false;
  }
  const [y, m, d] = dateStr.split('-').map(Number);
  const dt = new Date(Date.UTC(y, m - 1, d));
  return (
    dt.getUTCFullYear() === y &&
    dt.getUTCMonth() + 1 === m &&
    dt.getUTCDate() === d
  );
}

export function validateTransactionPayload(input) {
  const date = String(input?.date ?? getTodayJakartaYmd()).trim();
  if (!isValidDateYmd(date)) {
    return { ok: false, error: 'Format tanggal harus YYYY-MM-DD yang valid.' };
  }

  const source = String(input?.source ?? '').trim().toUpperCase();
  if (!ALLOWED_SOURCES.includes(source)) {
    return { ok: false, error: 'Sumber transaksi harus ORTU, DEPOT, atau LAINNYA.' };
  }

  const expenseNum = Number(input?.expense_amount ?? 0);
  if (!Number.isFinite(expenseNum) || expenseNum < 0) {
    return { ok: false, error: 'Pengeluaran harian harus berupa angka >= 0.' };
  }
  const expenseAmount = Math.round(expenseNum);

  let gallonQty = 0;
  let pricePerGallon = DEFAULT_GALLON_PRICE;
  let grossAmount = 0;

  if (source === 'DEPOT') {
    const qtyNum = Number(input?.gallon_qty ?? 0);
    if (!Number.isFinite(qtyNum) || qtyNum < 0 || qtyNum > 10000) {
      return { ok: false, error: 'Jumlah galon Depot harus bilangan bulat 0 atau lebih.' };
    }
    gallonQty = Math.trunc(qtyNum);

    const priceNum = Number(input?.price_per_gallon ?? DEFAULT_GALLON_PRICE);
    if (!Number.isFinite(priceNum) || priceNum < 0) {
      return { ok: false, error: 'Harga per galon harus berupa angka >= 0.' };
    }
    pricePerGallon = Math.round(priceNum);
    grossAmount = gallonQty * pricePerGallon;
  } else if (source === 'ORTU') {
    const grossNum = Number(input?.gross_amount ?? DEFAULT_ORTU_AMOUNT);
    if (!Number.isFinite(grossNum) || grossNum < 0) {
      return { ok: false, error: 'Nominal Uang Harian harus berupa angka >= 0.' };
    }
    grossAmount = Math.round(grossNum);
  } else {
    const grossNum = Number(input?.gross_amount ?? 0);
    if (!Number.isFinite(grossNum) || grossNum < 0) {
      return { ok: false, error: 'Omzet kotor harus berupa angka >= 0.' };
    }
    grossAmount = Math.round(grossNum);
  }

  const netSaved = grossAmount - expenseAmount;
  const noteRaw = String(input?.note ?? '').trim();
  const note = noteRaw === '' ? null : noteRaw.slice(0, 255);

  return {
    ok: true,
    data: {
      date,
      source,
      gallon_qty: gallonQty,
      price_per_gallon: pricePerGallon,
      gross_amount: grossAmount,
      expense_amount: expenseAmount,
      net_saved: netSaved,
      note,
    },
  };
}

export function buildTransactionFilter(userId, monthRaw, sourceRaw) {
  const conditions = ['user_id = ?'];
  const params = [Number(userId)];

  let month = String(monthRaw ?? '').trim();
  if (month !== '' && month.toLowerCase() !== 'all' && /^\d{4}-(0[1-9]|1[0-2])$/.test(month)) {
    const { startDate, endDate } = getMonthDateRange(month);
    conditions.push('date >= ? AND date <= ?');
    params.push(startDate, endDate);
  } else {
    month = '';
  }

  let source = String(sourceRaw ?? '').trim().toUpperCase();
  if (ALLOWED_SOURCES.includes(source)) {
    conditions.push('source = ?');
    params.push(source);
  } else {
    source = '';
  }

  return {
    sql: conditions.join(' AND '),
    params,
    month,
    source,
  };
}

export async function fetchFilteredTransactions(userId, monthRaw, sourceRaw) {
  const filter = buildTransactionFilter(userId, monthRaw, sourceRaw);
  const rows = await query(
    `SELECT id, user_id, date, source, gallon_qty, price_per_gallon, gross_amount, expense_amount, net_saved, note, created_at
     FROM transactions
     WHERE ${filter.sql}
     ORDER BY date DESC, id DESC`,
    filter.params
  );

  let totalGross = 0;
  let totalExpense = 0;
  let totalNet = 0;
  let totalGallons = 0;

  const normalized = rows.map((row) => {
    const item = {
      ...row,
      id: Number(row.id),
      user_id: Number(row.user_id),
      gallon_qty: Number(row.gallon_qty),
      price_per_gallon: Number(row.price_per_gallon),
      gross_amount: Number(row.gross_amount),
      expense_amount: Number(row.expense_amount),
      net_saved: Number(row.net_saved),
    };
    totalGross += item.gross_amount;
    totalExpense += item.expense_amount;
    totalNet += item.net_saved;
    totalGallons += item.gallon_qty;
    return item;
  });

  return {
    rows: normalized,
    summary: {
      count: normalized.length,
      total_gross: totalGross,
      total_expense: totalExpense,
      total_net: totalNet,
      total_gallons: totalGallons,
    },
    filters: {
      month: filter.month,
      source: filter.source,
    },
  };
}
