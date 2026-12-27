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
 * Memeriksa apakah kantong sedang terkunci (tanggal jatuh tempo / PIN).
 *
 * @param array<string, mixed> $pocket
 */
function assertPocketUnlocked(array $pocket, string $pin): void
{
    if ((int) $pocket['is_locked'] !== 1) {
        return;
    }

    $todayYmd = date('Y-m-d');
    $unlockDate = !empty($pocket['unlock_date']) ? (string) $pocket['unlock_date'] : '';
    $pinHash = !empty($pocket['lock_pin_hash']) ? (string) $pocket['lock_pin_hash'] : '';

    if ($unlockDate !== '' && $unlockDate > $todayYmd) {
        throw new InvalidArgumentException("Kantong \"{$pocket['title']}\" terkunci hingga tanggal {$unlockDate}.");
    }

    if ($pinHash !== '') {
        if ($pin === '' || !password_verify($pin, $pinHash)) {
            throw new InvalidArgumentException("PIN konfirmasi untuk kantong \"{$pocket['title']}\" salah atau belum diisi.");
        }
    }
}

try {
    $pdo = getDB();

    if ($method === 'GET') {
        $targetId = isset($_GET['target_id']) ? (int) $_GET['target_id'] : 0;
        $startDate = trim((string) ($_GET['start_date'] ?? ''));
        $endDate = trim((string) ($_GET['end_date'] ?? ''));

        $conditions = ['pm.user_id = :user_id'];
        $params = ['user_id' => $userId];

        if ($targetId > 0) {
            $conditions[] = 'pm.target_id = :target_id';
            $params['target_id'] = $targetId;
        }
        if ($startDate !== '' && isValidDateYmd($startDate)) {
            $conditions[] = 'pm.date >= :start_date';
            $params['start_date'] = $startDate;
        }
        if ($endDate !== '' && isValidDateYmd($endDate)) {
            $conditions[] = 'pm.date <= :end_date';
            $params['end_date'] = $endDate;
        }

        $sql = 'SELECT pm.id, pm.target_id, pm.related_target_id, pm.type, pm.amount,
                       pm.source_or_reason, pm.note, pm.date, pm.created_at,
                       st.title AS target_title
                FROM pocket_mutations pm
                INNER JOIN savings_targets st ON st.id = pm.target_id
                WHERE ' . implode(' AND ', $conditions) . '
                ORDER BY pm.date DESC, pm.id DESC
                LIMIT 200';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['target_id'] = (int) $r['target_id'];
            $r['related_target_id'] = $r['related_target_id'] !== null ? (int) $r['related_target_id'] : null;
            $r['amount'] = (int) $r['amount'];
        }
        unset($r);

        jsonResponse(['success' => true, 'mutations' => $rows]);
    }

    if ($method !== 'POST') {
        jsonResponse(['success' => false, 'message' => 'Metode HTTP tidak didukung.'], 405);
    }

    $input = readJsonInput();
    $csrfToken = isset($input['_csrf']) && is_string($input['_csrf']) ? $input['_csrf'] : null;
    requireCsrfApi($csrfToken);

    $action = strtolower(trim((string) ($input['action'] ?? '')));
    $amountRaw = $input['amount'] ?? 0;
    if (!is_numeric($amountRaw) || (int) $amountRaw <= 0) {
        jsonResponse(['success' => false, 'message' => 'Nominal mutasi harus lebih besar dari Rp0.'], 422);
    }
    $amount = (int) round((float) $amountRaw);

    $date = trim((string) ($input['date'] ?? date('Y-m-d')));
    if (!isValidDateYmd($date)) {
        jsonResponse(['success' => false, 'message' => 'Format tanggal harus YYYY-MM-DD.'], 422);
    }

    $reason = safeSubstr(trim((string) ($input['source_or_reason'] ?? '')), 150);
    $noteRaw = safeSubstr(trim((string) ($input['note'] ?? '')), 255);
    $note = $noteRaw === '' ? null : $noteRaw;
    $pin = trim((string) ($input['pin'] ?? ''));

    if ($action === 'deposit') {
        $targetId = (int) ($input['target_id'] ?? 0);
        if ($targetId <= 0) {
            jsonResponse(['success' => false, 'message' => 'Pilih kantong tujuan terlebih dahulu.'], 422);
        }
        if ($reason === '') {
            $reason = 'Setoran Pribadi';
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT id, title, current_balance FROM savings_targets WHERE id = :id AND user_id = :user_id FOR UPDATE'
            );
            $stmt->execute(['id' => $targetId, 'user_id' => $userId]);
            $pocket = $stmt->fetch();
            if (!$pocket) {
                $pdo->rollBack();
                jsonResponse(['success' => false, 'message' => 'Kantong tabungan tidak ditemukan.'], 404);
            }

            $upd = $pdo->prepare(
                'UPDATE savings_targets SET current_balance = current_balance + :amount WHERE id = :id AND user_id = :user_id'
            );
            $upd->execute(['amount' => $amount, 'id' => $targetId, 'user_id' => $userId]);

            $ins = $pdo->prepare(
                'INSERT INTO pocket_mutations (user_id, target_id, type, amount, source_or_reason, note, date)
                 VALUES (:user_id, :target_id, "DEPOSIT", :amount, :reason, :note, :date)'
            );
            $ins->execute([
                'user_id'   => $userId,
                'target_id' => $targetId,
                'amount'    => $amount,
                'reason'    => $reason,
                'note'      => $note,
                'date'      => $date,
            ]);
            $mutId = (int) $pdo->lastInsertId();

            $pdo->commit();
            logAudit(
                $pdo,
                $userId,
                'DEPOSIT',
                'pocket_mutation',
                $mutId,
                "Setor Rp" . number_format($amount, 0, ',', '.') . " ke \"{$pocket['title']}\" ({$reason})"
            );

            jsonResponse(['success' => true, 'message' => "Berhasil setor ke \"{$pocket['title']}\"."], 201);
        } catch (Throwable $txErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $txErr;
        }
    }

    if ($action === 'withdraw') {
        $targetId = (int) ($input['target_id'] ?? 0);
        if ($targetId <= 0) {
            jsonResponse(['success' => false, 'message' => 'Pilih kantong terlebih dahulu.'], 422);
        }
        if ($reason === '') {
            jsonResponse(['success' => false, 'message' => 'Alasan penarikan wajib diisi.'], 422);
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT id, title, current_balance, is_locked, lock_pin_hash, unlock_date
                 FROM savings_targets
                 WHERE id = :id AND user_id = :user_id
                 FOR UPDATE'
            );
            $stmt->execute(['id' => $targetId, 'user_id' => $userId]);
            $pocket = $stmt->fetch();
            if (!$pocket) {
                $pdo->rollBack();
                jsonResponse(['success' => false, 'message' => 'Kantong tabungan tidak ditemukan.'], 404);
            }

            assertPocketUnlocked($pocket, $pin);

            $balance = (int) $pocket['current_balance'];
            if ($amount > $balance) {
                $pdo->rollBack();
                jsonResponse([
                    'success' => false,
                    'message' => 'Saldo kantong tidak mencukupi (tersedia Rp' . number_format($balance, 0, ',', '.') . ').',
                ], 422);
            }

            $upd = $pdo->prepare(
                'UPDATE savings_targets SET current_balance = current_balance - :amount WHERE id = :id AND user_id = :user_id'
            );
            $upd->execute(['amount' => $amount, 'id' => $targetId, 'user_id' => $userId]);

            $ins = $pdo->prepare(
                'INSERT INTO pocket_mutations (user_id, target_id, type, amount, source_or_reason, note, date)
                 VALUES (:user_id, :target_id, "WITHDRAW", :amount, :reason, :note, :date)'
            );
            $ins->execute([
                'user_id'   => $userId,
                'target_id' => $targetId,
                'amount'    => $amount,
                'reason'    => $reason,
                'note'      => $note,
                'date'      => $date,
            ]);
            $mutId = (int) $pdo->lastInsertId();

            $pdo->commit();
            logAudit(
                $pdo,
                $userId,
                'WITHDRAW',
                'pocket_mutation',
                $mutId,
                "Tarik Rp" . number_format($amount, 0, ',', '.') . " dari \"{$pocket['title']}\" ({$reason})"
            );

            jsonResponse(['success' => true, 'message' => "Penarikan dari \"{$pocket['title']}\" berhasil."]);
        } catch (InvalidArgumentException $lockErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            jsonResponse(['success' => false, 'message' => $lockErr->getMessage()], 403);
        } catch (Throwable $txErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $txErr;
        }
    }

    if ($action === 'transfer') {
        $fromId = (int) ($input['from_target_id'] ?? 0);
        $toId = (int) ($input['to_target_id'] ?? 0);
        if ($fromId <= 0 || $toId <= 0) {
            jsonResponse(['success' => false, 'message' => 'Pilih kantong asal dan kantong tujuan.'], 422);
        }
        if ($fromId === $toId) {
            jsonResponse(['success' => false, 'message' => 'Kantong asal dan tujuan tidak boleh sama.'], 422);
        }

        // Kunci kedua baris secara berurutan berdasarkan ID untuk menghindari deadlock
        $firstId = min($fromId, $toId);
        $secondId = max($fromId, $toId);

        $pdo->beginTransaction();
        try {
            $lockStmt = $pdo->prepare(
                'SELECT id, title, current_balance, is_locked, lock_pin_hash, unlock_date
                 FROM savings_targets
                 WHERE id IN (:first_id, :second_id) AND user_id = :user_id
                 ORDER BY id ASC
                 FOR UPDATE'
            );
            $lockStmt->execute([
                'first_id'  => $firstId,
                'second_id' => $secondId,
                'user_id'   => $userId,
            ]);
            $found = [];
            foreach ($lockStmt->fetchAll() as $row) {
                $found[(int) $row['id']] = $row;
            }

            if (!isset($found[$fromId], $found[$toId])) {
                $pdo->rollBack();
                jsonResponse(['success' => false, 'message' => 'Salah satu kantong tidak ditemukan.'], 404);
            }

            $fromPocket = $found[$fromId];
            $toPocket = $found[$toId];

            assertPocketUnlocked($fromPocket, $pin);

            $fromBalance = (int) $fromPocket['current_balance'];
            if ($amount > $fromBalance) {
                $pdo->rollBack();
                jsonResponse([
                    'success' => false,
                    'message' => 'Saldo kantong asal tidak mencukupi (tersedia Rp' . number_format($fromBalance, 0, ',', '.') . ').',
                ], 422);
            }

            $updOut = $pdo->prepare(
                'UPDATE savings_targets SET current_balance = current_balance - :amount WHERE id = :id AND user_id = :user_id'
            );
            $updOut->execute(['amount' => $amount, 'id' => $fromId, 'user_id' => $userId]);

            $updIn = $pdo->prepare(
                'UPDATE savings_targets SET current_balance = current_balance + :amount WHERE id = :id AND user_id = :user_id'
            );
            $updIn->execute(['amount' => $amount, 'id' => $toId, 'user_id' => $userId]);

            $outReason = $reason !== '' ? $reason : "Transfer ke {$toPocket['title']}";
            $inReason = "Transfer dari {$fromPocket['title']}";

            $insMut = $pdo->prepare(
                'INSERT INTO pocket_mutations (user_id, target_id, related_target_id, type, amount, source_or_reason, note, date)
                 VALUES (:user_id, :target_id, :related_id, :type, :amount, :reason, :note, :date)'
            );
            $insMut->execute([
                'user_id'    => $userId,
                'target_id'  => $fromId,
                'related_id' => $toId,
                'type'       => 'TRANSFER_OUT',
                'amount'     => $amount,
                'reason'     => $outReason,
                'note'       => $note,
                'date'       => $date,
            ]);
            $mutOutId = (int) $pdo->lastInsertId();

            $insMut->execute([
                'user_id'    => $userId,
                'target_id'  => $toId,
                'related_id' => $fromId,
                'type'       => 'TRANSFER_IN',
                'amount'     => $amount,
                'reason'     => $inReason,
                'note'       => $note,
                'date'       => $date,
            ]);

            $pdo->commit();
            logAudit(
                $pdo,
                $userId,
                'TRANSFER',
                'pocket_mutation',
                $mutOutId,
                "Transfer Rp" . number_format($amount, 0, ',', '.') . " dari \"{$fromPocket['title']}\" ke \"{$toPocket['title']}\""
            );

            jsonResponse([
                'success' => true,
                'message' => "Transfer dari \"{$fromPocket['title']}\" ke \"{$toPocket['title']}\" berhasil.",
            ]);
        } catch (InvalidArgumentException $lockErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            jsonResponse(['success' => false, 'message' => $lockErr->getMessage()], 403);
        } catch (Throwable $txErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $txErr;
        }
    }

    jsonResponse(['success' => false, 'message' => 'Aksi mutasi kantong tidak dikenali.'], 422);
} catch (Throwable $ex) {
    error_log('[API Pockets Error] ' . $ex->getMessage());
    jsonResponse(['success' => false, 'message' => 'Terjadi kesalahan pada server atau database.'], 500);
}
