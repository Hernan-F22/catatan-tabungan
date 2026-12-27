<?php

declare(strict_types=1);

require_once __DIR__ . '/../auth/middleware.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/transaction_helpers.php';
require_once __DIR__ . '/../config/audit.php';

requireAuthApi(true);

$userId = currentUserId();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function ensureSmokeFreeTable(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS smoke_free_profiles (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            quit_started_at DATETIME NOT NULL,
            cigarettes_per_day INT UNSIGNED NOT NULL DEFAULT 12,
            cigarettes_per_pack INT UNSIGNED NOT NULL DEFAULT 12,
            pack_price BIGINT NOT NULL DEFAULT 25000,
            motivation_note VARCHAR(255) NULL DEFAULT NULL,
            longest_streak_seconds BIGINT UNSIGNED NOT NULL DEFAULT 0,
            relapse_count INT UNSIGNED NOT NULL DEFAULT 0,
            previous_saved_total BIGINT NOT NULL DEFAULT 0,
            total_claimed_amount BIGINT NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_smoke_user (user_id),
            CONSTRAINT fk_smoke_user
                FOREIGN KEY (user_id) REFERENCES users (id)
                ON DELETE CASCADE
                ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ');
}

function normalizeDateTimeInput(string $raw): string|false|null
{
    $str = trim($raw);
    if ($str === '') {
        return null;
    }
    $cleaned = str_replace('T', ' ', $str);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $cleaned)) {
        return $cleaned . ':00';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $cleaned)) {
        return $cleaned;
    }
    return false;
}

/**
 * @param array<string, mixed>|false|null $row
 * @return array<string, mixed>|null
 */
function computeSmokeMetrics(array|false|null $row): ?array
{
    if (!$row) {
        return null;
    }

    $cigsPerDay = (int) ($row['cigarettes_per_day'] ?? 0);
    $cigsPerPack = max(1, (int) ($row['cigarettes_per_pack'] ?? 12));
    $packPrice = (int) ($row['pack_price'] ?? 0);
    $elapsedSeconds = max(0, (int) ($row['elapsed_seconds'] ?? 0));
    $prevSaved = (int) ($row['previous_saved_total'] ?? 0);
    $claimed = (int) ($row['total_claimed_amount'] ?? 0);
    $longest = max($elapsedSeconds, (int) ($row['longest_streak_seconds'] ?? 0));

    $dailyCost = ($cigsPerDay / $cigsPerPack) * $packPrice;
    $streakSaved = (int) floor(($elapsedSeconds / 86400) * $dailyCost);
    $totalSaved = $prevSaved + $streakSaved;
    $claimable = max(0, $totalSaved - $claimed);

    return [
        'id'                     => (int) $row['id'],
        'user_id'                => (int) $row['user_id'],
        'quit_started_at'        => (string) $row['quit_started_at'],
        'cigarettes_per_day'     => $cigsPerDay,
        'cigarettes_per_pack'    => $cigsPerPack,
        'pack_price'             => $packPrice,
        'motivation_note'        => (string) ($row['motivation_note'] ?? ''),
        'elapsed_seconds'        => $elapsedSeconds,
        'longest_streak_seconds' => $longest,
        'relapse_count'          => (int) ($row['relapse_count'] ?? 0),
        'previous_saved_total'   => $prevSaved,
        'total_claimed_amount'   => $claimed,
        'daily_cost'             => (int) round($dailyCost),
        'streak_money_saved'     => $streakSaved,
        'total_money_saved'      => $totalSaved,
        'claimable_amount'       => $claimable,
        'server_now'             => (string) ($row['server_now'] ?? ''),
    ];
}

/**
 * @return array<string, mixed>|null
 */
function fetchSmokeRow(PDO $pdo, int $userId, bool $forUpdate = false): ?array
{
    $sql = "SELECT
                id, user_id,
                DATE_FORMAT(quit_started_at, '%Y-%m-%d %H:%i:%s') AS quit_started_at,
                cigarettes_per_day, cigarettes_per_pack, pack_price, motivation_note,
                longest_streak_seconds, relapse_count, previous_saved_total, total_claimed_amount,
                GREATEST(0, TIMESTAMPDIFF(SECOND, quit_started_at, NOW())) AS elapsed_seconds,
                DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s') AS server_now
            FROM smoke_free_profiles
            WHERE user_id = :user_id
            LIMIT 1" . ($forUpdate ? ' FOR UPDATE' : '');
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['user_id' => $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

try {
    $pdo = getDB();
    ensureSmokeFreeTable($pdo);

    if ($method === 'GET') {
        $row = fetchSmokeRow($pdo, $userId);
        jsonResponse([
            'success' => true,
            'profile' => computeSmokeMetrics($row),
        ]);
    }

    $input = readJsonInput();
    $csrfToken = isset($input['_csrf']) && is_string($input['_csrf']) ? $input['_csrf'] : null;
    requireCsrfApi($csrfToken);

    if ($method === 'PUT') {
        $perDay = (int) ($input['cigarettes_per_day'] ?? 12);
        if ($perDay < 1 || $perDay > 200) {
            jsonResponse(['success' => false, 'message' => 'Jumlah rokok per hari harus 1–200 batang.'], 422);
        }

        $perPack = (int) ($input['cigarettes_per_pack'] ?? 12);
        if ($perPack < 1 || $perPack > 100) {
            jsonResponse(['success' => false, 'message' => 'Isi per bungkus harus 1–100 batang.'], 422);
        }

        $packPrice = (int) round((float) ($input['pack_price'] ?? 25000));
        if ($packPrice < 1000) {
            jsonResponse(['success' => false, 'message' => 'Harga per bungkus minimal Rp1.000.'], 422);
        }

        $quitDt = normalizeDateTimeInput((string) ($input['quit_started_at'] ?? ''));
        if ($quitDt === false) {
            jsonResponse(['success' => false, 'message' => 'Format waktu mulai berhenti tidak valid.'], 422);
        }

        if ($quitDt !== null) {
            $chk = $pdo->prepare('SELECT (:dt > NOW()) AS is_future');
            $chk->execute(['dt' => $quitDt]);
            if ((int) ($chk->fetchColumn() ?: 0) === 1) {
                jsonResponse(['success' => false, 'message' => 'Waktu mulai berhenti tidak boleh di masa depan.'], 422);
            }
        }

        $motivationRaw = safeSubstr(trim((string) ($input['motivation_note'] ?? '')), 255);
        $motivation = $motivationRaw === '' ? null : $motivationRaw;

        $existing = fetchSmokeRow($pdo, $userId);
        if (!$existing) {
            if ($quitDt !== null) {
                $ins = $pdo->prepare(
                    'INSERT INTO smoke_free_profiles
                        (user_id, quit_started_at, cigarettes_per_day, cigarettes_per_pack, pack_price, motivation_note)
                     VALUES (:uid, :dt, :per_day, :per_pack, :price, :note)'
                );
                $ins->execute([
                    'uid'      => $userId,
                    'dt'       => $quitDt,
                    'per_day'  => $perDay,
                    'per_pack' => $perPack,
                    'price'    => $packPrice,
                    'note'     => $motivation,
                ]);
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO smoke_free_profiles
                        (user_id, quit_started_at, cigarettes_per_day, cigarettes_per_pack, pack_price, motivation_note)
                     VALUES (:uid, NOW(), :per_day, :per_pack, :price, :note)'
                );
                $ins->execute([
                    'uid'      => $userId,
                    'per_day'  => $perDay,
                    'per_pack' => $perPack,
                    'price'    => $packPrice,
                    'note'     => $motivation,
                ]);
            }
        } else {
            $upd = $pdo->prepare(
                'UPDATE smoke_free_profiles
                 SET quit_started_at = COALESCE(:dt, quit_started_at),
                     cigarettes_per_day = :per_day,
                     cigarettes_per_pack = :per_pack,
                     pack_price = :price,
                     motivation_note = :note
                 WHERE user_id = :uid'
            );
            $upd->execute([
                'dt'       => $quitDt,
                'per_day'  => $perDay,
                'per_pack' => $perPack,
                'price'    => $packPrice,
                'note'     => $motivation,
                'uid'      => $userId,
            ]);
        }

        $updated = fetchSmokeRow($pdo, $userId);
        logAudit($pdo, $userId, 'UPDATE', 'smoke_free', $userId, 'Memperbarui profil berhenti merokok total');
        jsonResponse([
            'success' => true,
            'message' => 'Profil berhenti merokok berhasil disimpan.',
            'profile' => computeSmokeMetrics($updated),
        ]);
    }

    if ($method === 'POST') {
        $action = strtolower(trim((string) ($input['action'] ?? '')));

        if ($action === 'claim') {
            $pdo->beginTransaction();
            try {
                $row = fetchSmokeRow($pdo, $userId, true);
                if (!$row) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Aktifkan pelacak berhenti merokok terlebih dahulu.'], 404);
                }

                $metrics = computeSmokeMetrics($row);
                $claimable = (int) $metrics['claimable_amount'];
                if ($claimable < 100) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Nominal siap klaim minimal Rp100. Terus bertahan!'], 422);
                }

                $daysFree = max(1, (int) floor(((int) $metrics['elapsed_seconds']) / 86400) ?: 1);
                $note = "Tabungan Bebas Rokok (Hari ke-{$daysFree})";

                $insTx = $pdo->prepare(
                    'INSERT INTO transactions
                        (user_id, date, source, gallon_qty, price_per_gallon, gross_amount, expense_amount, net_saved, note)
                     VALUES (:uid, :date, "LAINNYA", 0, 5000, :amount, 0, :net, :note)'
                );
                $insTx->execute([
                    'uid'    => $userId,
                    'date'   => date('Y-m-d'),
                    'amount' => $claimable,
                    'net'    => $claimable,
                    'note'   => $note,
                ]);
                $txId = (int) $pdo->lastInsertId();

                $upd = $pdo->prepare(
                    'UPDATE smoke_free_profiles
                     SET total_claimed_amount = total_claimed_amount + :amount
                     WHERE user_id = :uid'
                );
                $upd->execute(['amount' => $claimable, 'uid' => $userId]);

                $pdo->commit();
                logAudit(
                    $pdo,
                    $userId,
                    'CLAIM',
                    'smoke_free',
                    $txId,
                    'Klaim tabungan bebas rokok Rp' . number_format($claimable, 0, ',', '.')
                );

                $refreshed = fetchSmokeRow($pdo, $userId);
                jsonResponse([
                    'success'        => true,
                    'message'        => 'Berhasil mengklaim Rp' . number_format($claimable, 0, ',', '.') . ' ke tabungan!',
                    'claimed_amount' => $claimable,
                    'profile'        => computeSmokeMetrics($refreshed),
                ]);
            } catch (Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }
        }

        if ($action === 'relapse') {
            $pdo->beginTransaction();
            try {
                $row = fetchSmokeRow($pdo, $userId, true);
                if (!$row) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Profil belum dibuat.'], 404);
                }

                $metrics = computeSmokeMetrics($row);
                $upd = $pdo->prepare(
                    'UPDATE smoke_free_profiles
                     SET longest_streak_seconds = GREATEST(longest_streak_seconds, :elapsed),
                         relapse_count = relapse_count + 1,
                         previous_saved_total = previous_saved_total + :streak_saved,
                         quit_started_at = NOW()
                     WHERE user_id = :uid'
                );
                $upd->execute([
                    'elapsed'      => (int) $metrics['elapsed_seconds'],
                    'streak_saved' => (int) $metrics['streak_money_saved'],
                    'uid'          => $userId,
                ]);

                $pdo->commit();
                logAudit($pdo, $userId, 'RELAPSE', 'smoke_free', $userId, 'Reset timer bebas rokok (mulai ulang)');

                $refreshed = fetchSmokeRow($pdo, $userId);
                jsonResponse([
                    'success' => true,
                    'message' => 'Timer di-reset. Jangan menyerah, mulai lagi detik ini!',
                    'profile' => computeSmokeMetrics($refreshed),
                ]);
            } catch (Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }
        }

        jsonResponse(['success' => false, 'message' => 'Aksi tidak dikenali.'], 422);
    }

    jsonResponse(['success' => false, 'message' => 'Metode HTTP tidak didukung.'], 405);
} catch (Throwable $ex) {
    error_log('[API SmokeFree Error] ' . $ex->getMessage());
    jsonResponse(['success' => false, 'message' => 'Gagal memproses data pelacak bebas rokok.'], 500);
}
