<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth/middleware.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/transaction_helpers.php';
require_once __DIR__ . '/../config/audit.php';

requireAuthApi(true);

$userId = currentUserId();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $pdo = getDB();

    if ($method === 'GET') {
        $month = isset($_GET['month']) ? (string) $_GET['month'] : null;
        $source = isset($_GET['source']) ? (string) $_GET['source'] : null;
        $startDate = isset($_GET['start_date']) ? (string) $_GET['start_date'] : null;
        $endDate = isset($_GET['end_date']) ? (string) $_GET['end_date'] : null;

        $filtered = fetchFilteredTransactions($pdo, $userId, $month, $source, $startDate, $endDate);

        $currentMonthStart = date('Y-m-01');
        $currentMonthEnd = date('Y-m-t');

        $overallStmt = $pdo->prepare(
            'SELECT
                COALESCE(SUM(net_saved), 0) AS total_net_all_time,
                COALESCE(SUM(CASE WHEN date >= :m_start AND date <= :m_end THEN gross_amount ELSE 0 END), 0) AS current_month_gross,
                COALESCE(SUM(CASE WHEN date >= :m_start2 AND date <= :m_end2 THEN expense_amount ELSE 0 END), 0) AS current_month_expense,
                COALESCE(SUM(CASE WHEN date >= :m_start3 AND date <= :m_end3 THEN net_saved ELSE 0 END), 0) AS current_month_net,
                COALESCE(SUM(CASE WHEN date >= :m_start4 AND date <= :m_end4 THEN gallon_qty ELSE 0 END), 0) AS current_month_gallons
             FROM transactions
             WHERE user_id = :user_id'
        );
        $overallStmt->execute([
            'm_start'  => $currentMonthStart,
            'm_end'    => $currentMonthEnd,
            'm_start2' => $currentMonthStart,
            'm_end2'   => $currentMonthEnd,
            'm_start3' => $currentMonthStart,
            'm_end3'   => $currentMonthEnd,
            'm_start4' => $currentMonthStart,
            'm_end4'   => $currentMonthEnd,
            'user_id'  => $userId,
        ]);
        $overallRow = $overallStmt->fetch() ?: [];

        // Daftar bulan unik untuk filter
        $monthsStmt = $pdo->prepare(
            'SELECT DISTINCT LEFT(date, 7) AS ym
             FROM transactions
             WHERE user_id = :user_id
             ORDER BY ym DESC'
        );
        $monthsStmt->execute(['user_id' => $userId]);
        $availableMonths = array_values(array_filter(array_map(
            static fn (array $r): string => (string) ($r['ym'] ?? ''),
            $monthsStmt->fetchAll()
        )));
        $currentYm = date('Y-m');
        if (!in_array($currentYm, $availableMonths, true)) {
            array_unshift($availableMonths, $currentYm);
            rsort($availableMonths);
        }

        // Deret pertumbuhan saldo bulanan untuk Chart.js Line Chart (12 bulan terakhir / seluruh histori)
        $seriesStmt = $pdo->prepare(
            'SELECT LEFT(date, 7) AS ym, COALESCE(SUM(net_saved), 0) AS monthly_net
             FROM transactions
             WHERE user_id = :user_id
             GROUP BY LEFT(date, 7)
             ORDER BY ym ASC'
        );
        $seriesStmt->execute(['user_id' => $userId]);
        $seriesRows = $seriesStmt->fetchAll();

        $monthlySeries = [];
        $cumulative = 0;
        foreach ($seriesRows as $sr) {
            $ym = (string) ($sr['ym'] ?? '');
            $mNet = (int) ($sr['monthly_net'] ?? 0);
            $cumulative += $mNet;
            $monthlySeries[] = [
                'month'      => $ym,
                'net'        => $mNet,
                'cumulative' => $cumulative,
            ];
        }
        if (empty($monthlySeries)) {
            $monthlySeries[] = [
                'month'      => $currentYm,
                'net'        => 0,
                'cumulative' => 0,
            ];
        }

        jsonResponse([
            'success'          => true,
            'transactions'     => $filtered['rows'],
            'filtered_summary' => $filtered['summary'],
            'filters'          => $filtered['filters'],
            'available_months' => $availableMonths,
            'monthly_series'   => $monthlySeries,
            'overall_summary'  => [
                'total_net_all_time'    => (int) ($overallRow['total_net_all_time'] ?? 0),
                'current_month_gross'   => (int) ($overallRow['current_month_gross'] ?? 0),
                'current_month_expense' => (int) ($overallRow['current_month_expense'] ?? 0),
                'current_month_net'     => (int) ($overallRow['current_month_net'] ?? 0),
                'current_month_gallons' => (int) ($overallRow['current_month_gallons'] ?? 0),
            ],
        ]);
    }

    $input = readJsonInput();
    $csrfToken = isset($input['_csrf']) && is_string($input['_csrf']) ? $input['_csrf'] : null;
    requireCsrfApi($csrfToken);

    if ($method === 'POST') {
        $validation = validateTransactionPayload($input);
        if (!$validation['ok']) {
            jsonResponse(['success' => false, 'message' => $validation['error'] ?? 'Data tidak valid.'], 422);
        }

        $d = $validation['data'];
        $stmt = $pdo->prepare(
            'INSERT INTO transactions
                (user_id, date, source, gallon_qty, price_per_gallon, gross_amount, expense_amount, net_saved, note)
             VALUES
                (:user_id, :date, :source, :gallon_qty, :price_per_gallon, :gross_amount, :expense_amount, :net_saved, :note)'
        );
        $stmt->execute([
            'user_id'          => $userId,
            'date'             => $d['date'],
            'source'           => $d['source'],
            'gallon_qty'       => $d['gallon_qty'],
            'price_per_gallon' => $d['price_per_gallon'],
            'gross_amount'     => $d['gross_amount'],
            'expense_amount'   => $d['expense_amount'],
            'net_saved'        => $d['net_saved'],
            'note'             => $d['note'],
        ]);

        $newId = (int) $pdo->lastInsertId();
        $label = $d['source'] === 'ORTU' ? 'Uang Harian' : (string) $d['source'];
        logAudit(
            $pdo,
            $userId,
            'CREATE',
            'transaction',
            $newId,
            "Tambah transaksi {$label} ({$d['date']}): bersih Rp" . number_format((int) $d['net_saved'], 0, ',', '.')
        );

        $fetchStmt = $pdo->prepare(
            'SELECT id, user_id, date, source, gallon_qty, price_per_gallon, gross_amount, expense_amount, net_saved, note, created_at
             FROM transactions WHERE id = :id AND user_id = :user_id LIMIT 1'
        );
        $fetchStmt->execute(['id' => $newId, 'user_id' => $userId]);
        $created = $fetchStmt->fetch();

        jsonResponse([
            'success'     => true,
            'message'     => 'Transaksi berhasil disimpan.',
            'transaction' => $created ?: null,
        ], 201);
    }

    if ($method === 'PUT') {
        $id = (int) ($_GET['id'] ?? $input['id'] ?? 0);
        if ($id <= 0) {
            jsonResponse(['success' => false, 'message' => 'ID transaksi tidak valid.'], 422);
        }

        $checkStmt = $pdo->prepare('SELECT id FROM transactions WHERE id = :id AND user_id = :user_id LIMIT 1');
        $checkStmt->execute(['id' => $id, 'user_id' => $userId]);
        if (!$checkStmt->fetch()) {
            jsonResponse(['success' => false, 'message' => 'Transaksi tidak ditemukan.'], 404);
        }

        $validation = validateTransactionPayload($input);
        if (!$validation['ok']) {
            jsonResponse(['success' => false, 'message' => $validation['error'] ?? 'Data tidak valid.'], 422);
        }

        $d = $validation['data'];
        $updateStmt = $pdo->prepare(
            'UPDATE transactions
             SET date = :date,
                 source = :source,
                 gallon_qty = :gallon_qty,
                 price_per_gallon = :price_per_gallon,
                 gross_amount = :gross_amount,
                 expense_amount = :expense_amount,
                 net_saved = :net_saved,
                 note = :note
             WHERE id = :id AND user_id = :user_id'
        );
        $updateStmt->execute([
            'date'             => $d['date'],
            'source'           => $d['source'],
            'gallon_qty'       => $d['gallon_qty'],
            'price_per_gallon' => $d['price_per_gallon'],
            'gross_amount'     => $d['gross_amount'],
            'expense_amount'   => $d['expense_amount'],
            'net_saved'        => $d['net_saved'],
            'note'             => $d['note'],
            'id'               => $id,
            'user_id'          => $userId,
        ]);

        logAudit(
            $pdo,
            $userId,
            'UPDATE',
            'transaction',
            $id,
            "Edit transaksi #{$id} ({$d['date']}): bersih Rp" . number_format((int) $d['net_saved'], 0, ',', '.')
        );

        jsonResponse(['success' => true, 'message' => 'Transaksi berhasil diperbarui.']);
    }

    if ($method === 'DELETE') {
        $id = (int) ($_GET['id'] ?? $input['id'] ?? 0);
        if ($id <= 0) {
            jsonResponse(['success' => false, 'message' => 'ID transaksi tidak valid.'], 422);
        }

        $oldStmt = $pdo->prepare('SELECT date, source, net_saved FROM transactions WHERE id = :id AND user_id = :user_id LIMIT 1');
        $oldStmt->execute(['id' => $id, 'user_id' => $userId]);
        $oldTx = $oldStmt->fetch();

        if (!$oldTx) {
            jsonResponse(['success' => false, 'message' => 'Transaksi tidak ditemukan.'], 404);
        }

        $deleteStmt = $pdo->prepare('DELETE FROM transactions WHERE id = :id AND user_id = :user_id');
        $deleteStmt->execute(['id' => $id, 'user_id' => $userId]);

        logAudit(
            $pdo,
            $userId,
            'DELETE',
            'transaction',
            $id,
            "Hapus transaksi #{$id} ({$oldTx['date']}, {$oldTx['source']}): bersih Rp" . number_format((int) $oldTx['net_saved'], 0, ',', '.')
        );

        jsonResponse(['success' => true, 'message' => 'Transaksi berhasil dihapus.']);
    }

    jsonResponse(['success' => false, 'message' => 'Metode HTTP tidak didukung.'], 405);
} catch (Throwable $ex) {
    error_log('[API Transactions Error] ' . $ex->getMessage());
    jsonResponse(['success' => false, 'message' => 'Terjadi kesalahan pada server atau database.'], 500);
}
