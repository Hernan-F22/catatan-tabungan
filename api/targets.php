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
 * Validasi payload pembuatan/edit kantong tabungan.
 *
 * @param array<string, mixed> $input
 * @return array{ok: bool, error?: string, data?: array<string, int|string|null>}
 */
function validateTargetPayload(array $input): array
{
    $title = safeSubstr(trim((string) ($input['title'] ?? '')), 120);
    if ($title === '') {
        return ['ok' => false, 'error' => 'Nama kantong/target tabungan wajib diisi.'];
    }

    $category = safeSubstr(trim((string) ($input['category'] ?? 'Umum')), 50);
    if ($category === '') {
        $category = 'Umum';
    }

    $amountRaw = $input['target_amount'] ?? 0;
    if (!is_numeric($amountRaw) || (int) $amountRaw <= 0) {
        return ['ok' => false, 'error' => 'Target nominal harus lebih besar dari Rp0.'];
    }
    $targetAmount = (int) round((float) $amountRaw);

    $deadlineRaw = trim((string) ($input['deadline'] ?? ''));
    $deadline = null;
    if ($deadlineRaw !== '') {
        if (!isValidDateYmd($deadlineRaw)) {
            return ['ok' => false, 'error' => 'Format batas waktu harus YYYY-MM-DD.'];
        }
        $deadline = $deadlineRaw;
    }

    return [
        'ok'   => true,
        'data' => [
            'title'         => $title,
            'category'      => $category,
            'target_amount' => $targetAmount,
            'deadline'      => $deadline,
        ],
    ];
}

try {
    $pdo = getDB();

    if ($method === 'GET') {
        $stmt = $pdo->prepare(
            'SELECT id, user_id, title, category, target_amount, current_balance, deadline,
                    is_locked, (lock_pin_hash IS NOT NULL AND lock_pin_hash <> "") AS has_pin,
                    unlock_date, created_at
             FROM savings_targets
             WHERE user_id = :user_id
             ORDER BY id DESC'
        );
        $stmt->execute(['user_id' => $userId]);
        $targets = $stmt->fetchAll();

        // Hitung rata-rata setoran bulanan per kantong (DEPOSIT & TRANSFER_IN)
        $avgMap = [];
        try {
            $avgStmt = $pdo->prepare(
                'SELECT target_id,
                        COUNT(DISTINCT LEFT(date, 7)) AS active_months,
                        COALESCE(SUM(amount), 0) AS total_in
                 FROM pocket_mutations
                 WHERE user_id = :user_id AND type IN ("DEPOSIT", "TRANSFER_IN")
                 GROUP BY target_id'
            );
            $avgStmt->execute(['user_id' => $userId]);
            foreach ($avgStmt->fetchAll() as $ar) {
                $tid = (int) $ar['target_id'];
                $months = max(1, (int) $ar['active_months']);
                $avgMap[$tid] = (int) round(((int) $ar['total_in']) / $months);
            }
        } catch (Throwable) {
            // Abaikan bila tabel pocket_mutations belum dimigrasi
        }

        $todayYmd = date('Y-m-d');
        $totalPocketBalance = 0;

        foreach ($targets as &$t) {
            $tid = (int) $t['id'];
            $t['id'] = $tid;
            $t['user_id'] = (int) $t['user_id'];
            $t['target_amount'] = (int) $t['target_amount'];
            $t['current_balance'] = (int) $t['current_balance'];
            $t['is_locked'] = (int) $t['is_locked'] === 1;
            $t['has_pin'] = (int) $t['has_pin'] === 1;
            $t['is_date_locked'] = $t['is_locked'] && !empty($t['unlock_date']) && $t['unlock_date'] > $todayYmd;

            $avgMonthlyDeposit = $avgMap[$tid] ?? 0;
            $remaining = max(0, $t['target_amount'] - $t['current_balance']);
            $t['progress_pct'] = $t['target_amount'] > 0
                ? round(min(100, max(0, ($t['current_balance'] / $t['target_amount']) * 100)), 1)
                : 0.0;
            $t['avg_monthly_deposit'] = $avgMonthlyDeposit;
            $t['estimated_months'] = ($remaining > 0 && $avgMonthlyDeposit > 0)
                ? round($remaining / $avgMonthlyDeposit, 1)
                : null;

            $totalPocketBalance += $t['current_balance'];
        }
        unset($t);

        $sumStmt = $pdo->prepare(
            'SELECT COALESCE(SUM(net_saved), 0) AS total_net FROM transactions WHERE user_id = :user_id'
        );
        $sumStmt->execute(['user_id' => $userId]);
        $totalNet = (int) ($sumStmt->fetchColumn() ?: 0);

        jsonResponse([
            'success'              => true,
            'targets'              => $targets,
            'total_pocket_balance' => $totalPocketBalance,
            'total_net_saved'      => $totalNet,
        ]);
    }

    $input = readJsonInput();
    $csrfToken = isset($input['_csrf']) && is_string($input['_csrf']) ? $input['_csrf'] : null;
    requireCsrfApi($csrfToken);

    if ($method === 'POST') {
        $action = strtolower(trim((string) ($input['action'] ?? 'create')));

        // Aksi Lock / Unlock kantong
        if ($action === 'lock' || $action === 'unlock') {
            $id = (int) ($input['id'] ?? 0);
            if ($id <= 0) {
                jsonResponse(['success' => false, 'message' => 'ID kantong tidak valid.'], 422);
            }

            $stmt = $pdo->prepare(
                'SELECT id, title, is_locked, lock_pin_hash, unlock_date FROM savings_targets WHERE id = :id AND user_id = :user_id LIMIT 1'
            );
            $stmt->execute(['id' => $id, 'user_id' => $userId]);
            $target = $stmt->fetch();
            if (!$target) {
                jsonResponse(['success' => false, 'message' => 'Kantong tidak ditemukan.'], 404);
            }

            if ($action === 'lock') {
                $pin = trim((string) ($input['pin'] ?? ''));
                $unlockDate = trim((string) ($input['unlock_date'] ?? ''));

                if ($pin === '' && $unlockDate === '') {
                    jsonResponse([
                        'success' => false,
                        'message' => 'Isi minimal PIN konfirmasi (4–6 digit) atau tanggal jatuh tempo untuk mengunci kantong.',
                    ], 422);
                }

                $pinHash = null;
                if ($pin !== '') {
                    if (!preg_match('/^\d{4,6}$/', $pin)) {
                        jsonResponse(['success' => false, 'message' => 'PIN harus berupa 4 sampai 6 digit angka.'], 422);
                    }
                    $pinHash = password_hash($pin, PASSWORD_BCRYPT, ['cost' => 10]);
                }

                $finalUnlockDate = null;
                if ($unlockDate !== '') {
                    if (!isValidDateYmd($unlockDate)) {
                        jsonResponse(['success' => false, 'message' => 'Format tanggal jatuh tempo tidak valid.'], 422);
                    }
                    $finalUnlockDate = $unlockDate;
                }

                $upd = $pdo->prepare(
                    'UPDATE savings_targets
                     SET is_locked = 1, lock_pin_hash = :pin_hash, unlock_date = :unlock_date
                     WHERE id = :id AND user_id = :user_id'
                );
                $upd->execute([
                    'pin_hash'    => $pinHash,
                    'unlock_date' => $finalUnlockDate,
                    'id'          => $id,
                    'user_id'     => $userId,
                ]);

                logAudit($pdo, $userId, 'LOCK', 'savings_target', $id, "Mengunci kantong \"{$target['title']}\"");
                jsonResponse(['success' => true, 'message' => "Kantong \"{$target['title']}\" berhasil dikunci."]);
            }

            // Unlock kantong
            $pin = trim((string) ($input['pin'] ?? ''));
            $todayYmd = date('Y-m-d');
            if (!empty($target['unlock_date']) && $target['unlock_date'] > $todayYmd) {
                if (empty($target['lock_pin_hash'])) {
                    jsonResponse([
                        'success' => false,
                        'message' => "Kantong masih terkunci hingga tanggal jatuh tempo {$target['unlock_date']}.",
                    ], 422);
                }
            }
            if (!empty($target['lock_pin_hash'])) {
                if ($pin === '' || !password_verify($pin, (string) $target['lock_pin_hash'])) {
                    jsonResponse(['success' => false, 'message' => 'PIN konfirmasi salah.'], 403);
                }
            }

            $upd = $pdo->prepare(
                'UPDATE savings_targets
                 SET is_locked = 0, lock_pin_hash = NULL, unlock_date = NULL
                 WHERE id = :id AND user_id = :user_id'
            );
            $upd->execute(['id' => $id, 'user_id' => $userId]);

            logAudit($pdo, $userId, 'UNLOCK', 'savings_target', $id, "Membuka kunci kantong \"{$target['title']}\"");
            jsonResponse(['success' => true, 'message' => "Kunci kantong \"{$target['title']}\" berhasil dibuka."]);
        }

        $validation = validateTargetPayload($input);
        if (!$validation['ok']) {
            jsonResponse(['success' => false, 'message' => $validation['error'] ?? 'Data tidak valid.'], 422);
        }

        $d = $validation['data'];
        $stmt = $pdo->prepare(
            'INSERT INTO savings_targets (user_id, title, category, target_amount, current_balance, deadline)
             VALUES (:user_id, :title, :category, :target_amount, 0, :deadline)'
        );
        $stmt->execute([
            'user_id'       => $userId,
            'title'         => $d['title'],
            'category'      => $d['category'],
            'target_amount' => $d['target_amount'],
            'deadline'      => $d['deadline'],
        ]);
        $newId = (int) $pdo->lastInsertId();

        logAudit(
            $pdo,
            $userId,
            'CREATE',
            'savings_target',
            $newId,
            "Buat kantong tabungan \"{$d['title']}\" (target Rp" . number_format((int) $d['target_amount'], 0, ',', '.') . ')'
        );

        jsonResponse([
            'success' => true,
            'message' => 'Kantong tabungan berhasil ditambahkan.',
            'id'      => $newId,
        ], 201);
    }

    if ($method === 'PUT') {
        $id = (int) ($_GET['id'] ?? $input['id'] ?? 0);
        if ($id <= 0) {
            jsonResponse(['success' => false, 'message' => 'ID kantong tidak valid.'], 422);
        }

        $checkStmt = $pdo->prepare('SELECT id FROM savings_targets WHERE id = :id AND user_id = :user_id LIMIT 1');
        $checkStmt->execute(['id' => $id, 'user_id' => $userId]);
        if (!$checkStmt->fetch()) {
            jsonResponse(['success' => false, 'message' => 'Kantong tabungan tidak ditemukan.'], 404);
        }

        $validation = validateTargetPayload($input);
        if (!$validation['ok']) {
            jsonResponse(['success' => false, 'message' => $validation['error'] ?? 'Data tidak valid.'], 422);
        }

        $d = $validation['data'];
        $updateStmt = $pdo->prepare(
            'UPDATE savings_targets
             SET title = :title, category = :category, target_amount = :target_amount, deadline = :deadline
             WHERE id = :id AND user_id = :user_id'
        );
        $updateStmt->execute([
            'title'         => $d['title'],
            'category'      => $d['category'],
            'target_amount' => $d['target_amount'],
            'deadline'      => $d['deadline'],
            'id'            => $id,
            'user_id'       => $userId,
        ]);

        logAudit($pdo, $userId, 'UPDATE', 'savings_target', $id, "Edit kantong tabungan \"{$d['title']}\"");
        jsonResponse(['success' => true, 'message' => 'Kantong tabungan berhasil diperbarui.']);
    }

    if ($method === 'DELETE') {
        $id = (int) ($_GET['id'] ?? $input['id'] ?? 0);
        if ($id <= 0) {
            jsonResponse(['success' => false, 'message' => 'ID kantong tidak valid.'], 422);
        }

        $checkStmt = $pdo->prepare('SELECT title, is_locked, current_balance FROM savings_targets WHERE id = :id AND user_id = :user_id LIMIT 1');
        $checkStmt->execute(['id' => $id, 'user_id' => $userId]);
        $target = $checkStmt->fetch();
        if (!$target) {
            jsonResponse(['success' => false, 'message' => 'Kantong tabungan tidak ditemukan.'], 404);
        }
        if ((int) $target['is_locked'] === 1) {
            jsonResponse(['success' => false, 'message' => 'Kantong sedang terkunci. Buka kunci terlebih dahulu sebelum menghapus.'], 422);
        }

        $deleteStmt = $pdo->prepare('DELETE FROM savings_targets WHERE id = :id AND user_id = :user_id');
        $deleteStmt->execute(['id' => $id, 'user_id' => $userId]);

        logAudit($pdo, $userId, 'DELETE', 'savings_target', $id, "Hapus kantong tabungan \"{$target['title']}\"");
        jsonResponse(['success' => true, 'message' => 'Kantong tabungan berhasil dihapus.']);
    }

    jsonResponse(['success' => false, 'message' => 'Metode HTTP tidak didukung.'], 405);
} catch (Throwable $ex) {
    error_log('[API Targets Error] ' . $ex->getMessage());
    jsonResponse(['success' => false, 'message' => 'Terjadi kesalahan pada server atau database.'], 500);
}
