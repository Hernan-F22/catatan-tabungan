<?php

declare(strict_types=1);

require_once __DIR__ . '/../auth/middleware.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/transaction_helpers.php';

requireAuthApi(false);

$userId = currentUserId();
$type = strtolower(trim((string) ($_GET['type'] ?? 'transactions')));
$month = isset($_GET['month']) ? (string) $_GET['month'] : null;
$source = isset($_GET['source']) ? (string) $_GET['source'] : null;
$startDate = isset($_GET['start_date']) ? (string) $_GET['start_date'] : null;
$endDate = isset($_GET['end_date']) ? (string) $_GET['end_date'] : null;

function sanitizeCsvCell(string $value): string
{
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $value;
    }
    return $value;
}

try {
    $pdo = getDB();

    $out = fopen('php://output', 'wb');
    if ($out === false) {
        http_response_code(500);
        exit('Gagal membuka stream output.');
    }

    sendSecurityHeaders(false);
    header('Content-Type: text/csv; charset=utf-8');

    if ($type === 'mutations') {
        $conditions = ['pm.user_id = :user_id'];
        $params = ['user_id' => $userId];
        if ($startDate !== null && $startDate !== '' && isValidDateYmd($startDate)) {
            $conditions[] = 'pm.date >= :s';
            $params['s'] = $startDate;
        }
        if ($endDate !== null && $endDate !== '' && isValidDateYmd($endDate)) {
            $conditions[] = 'pm.date <= :e';
            $params['e'] = $endDate;
        }

        $sql = 'SELECT pm.id, pm.date, st.title AS pocket_title, pm.type, pm.amount,
                       pm.source_or_reason, pm.note, pm.created_at
                FROM pocket_mutations pm
                INNER JOIN savings_targets st ON st.id = pm.target_id
                WHERE ' . implode(' AND ', $conditions) . '
                ORDER BY pm.date DESC, pm.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $filename = 'mutasi-kantong-' . date('Ymd-His') . '.csv';
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['ID', 'Tanggal', 'Kantong', 'Tipe', 'Nominal (Rp)', 'Sumber / Alasan', 'Catatan', 'Dibuat Pada']);

        foreach ($rows as $row) {
            fputcsv($out, [
                $row['id'],
                $row['date'],
                sanitizeCsvCell((string) $row['pocket_title']),
                $row['type'],
                $row['amount'],
                sanitizeCsvCell((string) $row['source_or_reason']),
                sanitizeCsvCell((string) ($row['note'] ?? '')),
                (string) ($row['created_at'] ?? ''),
            ]);
        }
        fclose($out);
        exit;
    }

    if ($type === 'gold') {
        $conditions = ['user_id = :user_id'];
        $params = ['user_id' => $userId];
        if ($startDate !== null && $startDate !== '' && isValidDateYmd($startDate)) {
            $conditions[] = 'date >= :s';
            $params['s'] = $startDate;
        }
        if ($endDate !== null && $endDate !== '' && isValidDateYmd($endDate)) {
            $conditions[] = 'date <= :e';
            $params['e'] = $endDate;
        }

        $sql = 'SELECT id, date, type, grams, price_per_gram, total_amount, platform, note, created_at
                FROM gold_transactions
                WHERE ' . implode(' AND ', $conditions) . '
                ORDER BY date DESC, id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $filename = 'riwayat-emas-' . date('Ymd-His') . '.csv';
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['ID', 'Tanggal', 'Tipe', 'Berat (gram)', 'Harga/gram (Rp)', 'Total (Rp)', 'Platform', 'Catatan', 'Dibuat Pada']);

        foreach ($rows as $row) {
            fputcsv($out, [
                $row['id'],
                $row['date'],
                $row['type'],
                number_format((float) $row['grams'], 4, '.', ''),
                $row['price_per_gram'],
                $row['total_amount'],
                sanitizeCsvCell((string) ($row['platform'] ?? '')),
                sanitizeCsvCell((string) ($row['note'] ?? '')),
                (string) ($row['created_at'] ?? ''),
            ]);
        }
        fclose($out);
        exit;
    }

    // Default: Export riwayat transaksi harian (filter bulan / sumber / rentang tanggal)
    $result = fetchFilteredTransactions($pdo, $userId, $month, $source, $startDate, $endDate);
    $parts = ['catatan-tabungan'];
    if ($result['filters']['start_date'] !== '' || $result['filters']['end_date'] !== '') {
        $parts[] = ($result['filters']['start_date'] ?: 'awal') . '-sd-' . ($result['filters']['end_date'] ?: 'akhir');
    } elseif ($result['filters']['month'] !== '') {
        $parts[] = $result['filters']['month'];
    }
    if ($result['filters']['source'] !== '') {
        $parts[] = strtolower($result['filters']['source']);
    }
    $parts[] = date('Ymd-His');
    $filename = implode('-', $parts) . '.csv';

    header('Content-Disposition: attachment; filename="' . $filename . '"');
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [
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

    foreach ($result['rows'] as $row) {
        $sourceLabel = $row['source'] === 'ORTU' ? 'UANG HARIAN' : (string) $row['source'];
        fputcsv($out, [
            $row['id'],
            $row['date'],
            $sourceLabel,
            $row['gallon_qty'],
            $row['price_per_gallon'],
            $row['gross_amount'],
            $row['expense_amount'],
            $row['net_saved'],
            sanitizeCsvCell((string) ($row['note'] ?? '')),
            (string) ($row['created_at'] ?? ''),
        ]);
    }

    $summary = $result['summary'];
    fputcsv($out, []);
    fputcsv($out, [
        'TOTAL',
        '',
        '',
        $summary['total_gallons'],
        '',
        $summary['total_gross'],
        $summary['total_expense'],
        $summary['total_net'],
        'Jumlah Transaksi: ' . $summary['count'],
        '',
    ]);

    fclose($out);
    exit;
} catch (Throwable $ex) {
    error_log('[Export CSV Error] ' . $ex->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Gagal mengekspor CSV. Periksa koneksi database.';
    exit;
}
