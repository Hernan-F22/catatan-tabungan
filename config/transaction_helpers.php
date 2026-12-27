<?php

declare(strict_types=1);

const ALLOWED_SOURCES = ['ORTU', 'DEPOT', 'LAINNYA'];
const DEFAULT_GALLON_PRICE = 5000;
const DEFAULT_ORTU_AMOUNT = 20000;

/**
 * Membaca body JSON (fallback ke $_POST).
 *
 * @return array<string, mixed>
 */
function readJsonInput(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST;
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * Validasi format tanggal YYYY-MM-DD.
 */
function isValidDateYmd(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

/**
 * Memotong string dengan aman terhadap multibyte UTF-8.
 */
function safeSubstr(string $str, int $maxLen): string
{
    return function_exists('mb_substr')
        ? mb_substr($str, 0, $maxLen, 'UTF-8')
        : substr($str, 0, $maxLen);
}

/**
 * Validasi dan normalisasi payload transaksi harian.
 *
 * @param array<string, mixed> $input
 * @return array{ok: bool, error?: string, data?: array<string, int|string|null>}
 */
function validateTransactionPayload(array $input): array
{
    $date = trim((string) ($input['date'] ?? date('Y-m-d')));
    if (!isValidDateYmd($date)) {
        return ['ok' => false, 'error' => 'Format tanggal harus YYYY-MM-DD yang valid.'];
    }

    $source = strtoupper(trim((string) ($input['source'] ?? '')));
    if (!in_array($source, ALLOWED_SOURCES, true)) {
        return ['ok' => false, 'error' => 'Sumber transaksi harus ORTU, DEPOT, atau LAINNYA.'];
    }

    $expenseRaw = $input['expense_amount'] ?? 0;
    if (!is_numeric($expenseRaw) || (float) $expenseRaw < 0) {
        return ['ok' => false, 'error' => 'Pengeluaran harian harus berupa angka >= 0.'];
    }
    $expenseAmount = (int) round((float) $expenseRaw);

    $gallonQty = 0;
    $pricePerGallon = DEFAULT_GALLON_PRICE;
    $grossAmount = 0;

    if ($source === 'DEPOT') {
        $qtyRaw = $input['gallon_qty'] ?? 0;
        if (!is_numeric($qtyRaw) || (int) $qtyRaw < 0 || (int) $qtyRaw > 10000) {
            return ['ok' => false, 'error' => 'Jumlah galon Depot harus bilangan bulat 0 atau lebih.'];
        }
        $gallonQty = (int) $qtyRaw;

        $priceRaw = $input['price_per_gallon'] ?? DEFAULT_GALLON_PRICE;
        if (!is_numeric($priceRaw) || (float) $priceRaw < 0) {
            return ['ok' => false, 'error' => 'Harga per galon harus berupa angka >= 0.'];
        }
        $pricePerGallon = (int) round((float) $priceRaw);
        $grossAmount = $gallonQty * $pricePerGallon;
    } elseif ($source === 'ORTU') {
        $grossRaw = $input['gross_amount'] ?? DEFAULT_ORTU_AMOUNT;
        if (!is_numeric($grossRaw) || (float) $grossRaw < 0) {
            return ['ok' => false, 'error' => 'Nominal Uang Harian harus berupa angka >= 0.'];
        }
        $grossAmount = (int) round((float) $grossRaw);
    } else {
        $grossRaw = $input['gross_amount'] ?? 0;
        if (!is_numeric($grossRaw) || (float) $grossRaw < 0) {
            return ['ok' => false, 'error' => 'Omzet kotor harus berupa angka >= 0.'];
        }
        $grossAmount = (int) round((float) $grossRaw);
    }

    $netSaved = $grossAmount - $expenseAmount;

    $noteRaw = trim((string) ($input['note'] ?? ''));
    $note = $noteRaw === '' ? null : safeSubstr($noteRaw, 255);

    return [
        'ok'   => true,
        'data' => [
            'date'             => $date,
            'source'           => $source,
            'gallon_qty'       => $gallonQty,
            'price_per_gallon' => $pricePerGallon,
            'gross_amount'     => $grossAmount,
            'expense_amount'   => $expenseAmount,
            'net_saved'        => $netSaved,
            'note'             => $note,
        ],
    ];
}

/**
 * Membangun klausa WHERE terparameterisasi untuk filter bulan, rentang tanggal, & sumber.
 *
 * @return array{sql: string, params: array<string, int|string>, month: string, source: string, start_date: string, end_date: string}
 */
function buildTransactionFilter(
    int $userId,
    ?string $monthRaw = null,
    ?string $sourceRaw = null,
    ?string $startDateRaw = null,
    ?string $endDateRaw = null
): array {
    $conditions = ['user_id = :user_id'];
    $params = ['user_id' => $userId];

    $startDate = trim((string) ($startDateRaw ?? ''));
    $endDate = trim((string) ($endDateRaw ?? ''));
    $month = trim((string) ($monthRaw ?? ''));

    if ($startDate !== '' && isValidDateYmd($startDate)) {
        $conditions[] = 'date >= :range_start';
        $params['range_start'] = $startDate;
    } else {
        $startDate = '';
    }

    if ($endDate !== '' && isValidDateYmd($endDate)) {
        $conditions[] = 'date <= :range_end';
        $params['range_end'] = $endDate;
    } else {
        $endDate = '';
    }

    if ($startDate === '' && $endDate === '' && $month !== '' && strtolower($month) !== 'all' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        $mStart = $month . '-01';
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $mStart);
        if ($dt !== false) {
            $mEnd = $dt->modify('last day of this month')->format('Y-m-d');
            $conditions[] = 'date >= :start_date AND date <= :end_date';
            $params['start_date'] = $mStart;
            $params['end_date'] = $mEnd;
        } else {
            $month = '';
        }
    } else {
        $month = '';
    }

    $source = strtoupper(trim((string) ($sourceRaw ?? '')));
    if (in_array($source, ALLOWED_SOURCES, true)) {
        $conditions[] = 'source = :source';
        $params['source'] = $source;
    } else {
        $source = '';
    }

    return [
        'sql'        => implode(' AND ', $conditions),
        'params'     => $params,
        'month'      => $month,
        'source'     => $source,
        'start_date' => $startDate,
        'end_date'   => $endDate,
    ];
}

/**
 * Mengambil daftar transaksi terfilter beserta ringkasannya.
 *
 * @return array{
 *   rows: array<int, array<string, mixed>>,
 *   summary: array<string, int>,
 *   filters: array{month: string, source: string, start_date: string, end_date: string}
 * }
 */
function fetchFilteredTransactions(
    PDO $pdo,
    int $userId,
    ?string $monthRaw = null,
    ?string $sourceRaw = null,
    ?string $startDateRaw = null,
    ?string $endDateRaw = null
): array {
    $filter = buildTransactionFilter($userId, $monthRaw, $sourceRaw, $startDateRaw, $endDateRaw);

    $sql = sprintf(
        'SELECT id, user_id, date, source, gallon_qty, price_per_gallon, gross_amount, expense_amount, net_saved, note, created_at
         FROM transactions
         WHERE %s
         ORDER BY date DESC, id DESC',
        $filter['sql']
    );
    $stmt = $pdo->prepare($sql);
    $stmt->execute($filter['params']);
    $rows = $stmt->fetchAll();

    $totalGross = 0;
    $totalExpense = 0;
    $totalNet = 0;
    $totalGallons = 0;

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];
        $row['gallon_qty'] = (int) $row['gallon_qty'];
        $row['price_per_gallon'] = (int) $row['price_per_gallon'];
        $row['gross_amount'] = (int) $row['gross_amount'];
        $row['expense_amount'] = (int) $row['expense_amount'];
        $row['net_saved'] = (int) $row['net_saved'];

        $totalGross += $row['gross_amount'];
        $totalExpense += $row['expense_amount'];
        $totalNet += $row['net_saved'];
        $totalGallons += $row['gallon_qty'];
    }
    unset($row);

    return [
        'rows'    => $rows,
        'summary' => [
            'count'         => count($rows),
            'total_gross'   => $totalGross,
            'total_expense' => $totalExpense,
            'total_net'     => $totalNet,
            'total_gallons' => $totalGallons,
        ],
        'filters' => [
            'month'      => $filter['month'],
            'source'     => $filter['source'],
            'start_date' => $filter['start_date'],
            'end_date'   => $filter['end_date'],
        ],
    ];
}
