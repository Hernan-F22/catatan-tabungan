<?php

declare(strict_types=1);

require_once __DIR__ . '/../auth/middleware.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/transaction_helpers.php';
require_once __DIR__ . '/../config/audit.php';

requireAuthApi(true);

$userId = currentUserId();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/**
 * Menghitung ringkasan saldo emas (4 desimal) & Average Buy Price (metode weighted average).
 *
 * @param array<int, array<string, mixed>> $rowsAsc
 * @return array{total_grams: float, avg_buy_price: int, total_cost_basis: int}
 */
function calculateGoldSummary(array $rowsAsc): array
{
    $totalGrams = 0.0;
    $totalCostBasis = 0.0;
    $avgBuyPrice = 0.0;

    foreach ($rowsAsc as $r) {
        $grams = (float) $r['grams'];
        $price = (float) $r['price_per_gram'];

        if ($r['type'] === 'BUY') {
            $totalCostBasis += $grams * $price;
            $totalGrams += $grams;
            $avgBuyPrice = $totalGrams > 0 ? ($totalCostBasis / $totalGrams) : 0.0;
        } else {
            $totalGrams = max(0.0, $totalGrams - $grams);
            $totalCostBasis = $totalGrams * $avgBuyPrice;
        }
    }

    return [
        'total_grams'      => round($totalGrams, 4),
        'avg_buy_price'    => (int) round($avgBuyPrice),
        'total_cost_basis' => (int) round($totalCostBasis),
    ];
}

try {
    $pdo = getDB();

    if ($method === 'GET') {
        $stmt = $pdo->prepare(
            'SELECT id, date, type, grams, price_per_gram, total_amount, platform, note, created_at
             FROM gold_transactions
             WHERE user_id = :user_id
             ORDER BY date ASC, id ASC'
        );
        $stmt->execute(['user_id' => $userId]);
        $rowsAsc = $stmt->fetchAll();

        $summary = calculateGoldSummary($rowsAsc);

        $setStmt = $pdo->prepare(
            'SELECT buyback_price_per_gram FROM gold_settings WHERE user_id = :user_id LIMIT 1'
        );
        $setStmt->execute(['user_id' => $userId]);
        $buybackPrice = (int) ($setStmt->fetchColumn() ?: 1400000);

        $currentValue = (int) round($summary['total_grams'] * $buybackPrice);
        $profitLoss = $currentValue - $summary['total_cost_basis'];
        $profitPct = $summary['total_cost_basis'] > 0
            ? round(($profitLoss / $summary['total_cost_basis']) * 100, 2)
            : 0.0;

        $rowsDesc = array_reverse($rowsAsc);
        foreach ($rowsDesc as &$r) {
            $r['id'] = (int) $r['id'];
            $r['grams'] = number_format((float) $r['grams'], 4, '.', '');
            $r['price_per_gram'] = (int) $r['price_per_gram'];
            $r['total_amount'] = (int) $r['total_amount'];
        }
        unset($r);

        jsonResponse([
            'success'      => true,
            'transactions' => $rowsDesc,
            'summary'      => [
                'total_grams'            => number_format($summary['total_grams'], 4, '.', ''),
                'avg_buy_price'          => $summary['avg_buy_price'],
                'total_cost_basis'       => $summary['total_cost_basis'],
                'buyback_price_per_gram' => $buybackPrice,
                'current_asset_value'    => $currentValue,
                'profit_loss'            => $profitLoss,
                'profit_loss_pct'        => $profitPct,
            ],
        ]);
    }

    $input = readJsonInput();
    $csrfToken = isset($input['_csrf']) && is_string($input['_csrf']) ? $input['_csrf'] : null;
    requireCsrfApi($csrfToken);

    if ($method === 'PUT') {
        $buybackRaw = $input['buyback_price_per_gram'] ?? 0;
        if (!is_numeric($buybackRaw) || (int) $buybackRaw <= 0) {
            jsonResponse(['success' => false, 'message' => 'Harga buyback per gram harus lebih besar dari Rp0.'], 422);
        }
        $buybackPrice = (int) round((float) $buybackRaw);

        $stmt = $pdo->prepare(
            'INSERT INTO gold_settings (user_id, buyback_price_per_gram)
             VALUES (:user_id, :price)
             ON DUPLICATE KEY UPDATE buyback_price_per_gram = VALUES(buyback_price_per_gram)'
        );
        $stmt->execute(['user_id' => $userId, 'price' => $buybackPrice]);

        logAudit(
            $pdo,
            $userId,
            'UPDATE',
            'gold_settings',
            $userId,
            'Update harga buyback emas: Rp' . number_format($buybackPrice, 0, ',', '.') . '/gram'
        );

        jsonResponse(['success' => true, 'message' => 'Harga buyback emas diperbarui.']);
    }

    if ($method === 'POST') {
        $date = trim((string) ($input['date'] ?? date('Y-m-d')));
        if (!isValidDateYmd($date)) {
            jsonResponse(['success' => false, 'message' => 'Format tanggal harus YYYY-MM-DD.'], 422);
        }

        $type = strtoupper(trim((string) ($input['type'] ?? 'BUY')));
        if (!in_array($type, ['BUY', 'SELL'], true)) {
            jsonResponse(['success' => false, 'message' => 'Tipe transaksi emas harus BUY atau SELL.'], 422);
        }

        $gramsRaw = $input['grams'] ?? 0;
        if (!is_numeric($gramsRaw) || (float) $gramsRaw <= 0) {
            jsonResponse(['success' => false, 'message' => 'Jumlah gram harus lebih besar dari 0.'], 422);
        }
        $grams = round((float) $gramsRaw, 4);

        $priceRaw = $input['price_per_gram'] ?? 0;
        if (!is_numeric($priceRaw) || (int) $priceRaw <= 0) {
            jsonResponse(['success' => false, 'message' => 'Harga per gram harus lebih besar dari Rp0.'], 422);
        }
        $pricePerGram = (int) round((float) $priceRaw);
        $totalAmount = (int) round($grams * $pricePerGram);

        $platformRaw = safeSubstr(trim((string) ($input['platform'] ?? '')), 100);
        $platform = $platformRaw === '' ? null : $platformRaw;
        $noteRaw = safeSubstr(trim((string) ($input['note'] ?? '')), 255);
        $note = $noteRaw === '' ? null : $noteRaw;

        $pdo->beginTransaction();
        try {
            if ($type === 'SELL') {
                $balStmt = $pdo->prepare(
                    'SELECT type, grams, price_per_gram
                     FROM gold_transactions
                     WHERE user_id = :user_id
                     ORDER BY date ASC, id ASC
                     FOR UPDATE'
                );
                $balStmt->execute(['user_id' => $userId]);
                $current = calculateGoldSummary($balStmt->fetchAll());
                if ($grams > $current['total_grams'] + 0.00001) {
                    $pdo->rollBack();
                    jsonResponse([
                        'success' => false,
                        'message' => 'Saldo emas tidak mencukupi (tersedia ' . number_format($current['total_grams'], 4, '.', '') . ' gram).',
                    ], 422);
                }
            }

            $ins = $pdo->prepare(
                'INSERT INTO gold_transactions (user_id, date, type, grams, price_per_gram, total_amount, platform, note)
                 VALUES (:user_id, :date, :type, :grams, :price_per_gram, :total_amount, :platform, :note)'
            );
            $ins->execute([
                'user_id'        => $userId,
                'date'           => $date,
                'type'           => $type,
                'grams'          => number_format($grams, 4, '.', ''),
                'price_per_gram' => $pricePerGram,
                'total_amount'   => $totalAmount,
                'platform'       => $platform,
                'note'           => $note,
            ]);
            $newId = (int) $pdo->lastInsertId();

            $pdo->commit();
            $actText = $type === 'BUY' ? 'Beli' : 'Jual';
            logAudit(
                $pdo,
                $userId,
                'CREATE',
                'gold_transaction',
                $newId,
                "{$actText} emas " . number_format($grams, 4, '.', '') . " gr @ Rp" . number_format($pricePerGram, 0, ',', '.')
            );

            jsonResponse(['success' => true, 'message' => "Transaksi {$actText} emas berhasil disimpan."], 201);
        } catch (Throwable $txErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $txErr;
        }
    }

    if ($method === 'DELETE') {
        $id = (int) ($_GET['id'] ?? $input['id'] ?? 0);
        if ($id <= 0) {
            jsonResponse(['success' => false, 'message' => 'ID transaksi emas tidak valid.'], 422);
        }

        $oldStmt = $pdo->prepare('SELECT type, grams FROM gold_transactions WHERE id = :id AND user_id = :user_id LIMIT 1');
        $oldStmt->execute(['id' => $id, 'user_id' => $userId]);
        $old = $oldStmt->fetch();
        if (!$old) {
            jsonResponse(['success' => false, 'message' => 'Transaksi emas tidak ditemukan.'], 404);
        }

        $del = $pdo->prepare('DELETE FROM gold_transactions WHERE id = :id AND user_id = :user_id');
        $del->execute(['id' => $id, 'user_id' => $userId]);

        logAudit($pdo, $userId, 'DELETE', 'gold_transaction', $id, "Hapus transaksi emas #{$id} ({$old['type']} {$old['grams']} gr)");
        jsonResponse(['success' => true, 'message' => 'Transaksi emas berhasil dihapus.']);
    }

    jsonResponse(['success' => false, 'message' => 'Metode HTTP tidak didukung.'], 405);
} catch (Throwable $ex) {
    error_log('[API Gold Error] ' . $ex->getMessage());
    jsonResponse(['success' => false, 'message' => 'Terjadi kesalahan pada server atau database.'], 500);
}
