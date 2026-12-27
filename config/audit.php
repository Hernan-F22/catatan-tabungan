<?php

declare(strict_types=1);

/**
 * Mencatat aktivitas penting pengguna ke tabel audit_logs.
 * Tidak menggagalkan proses utama bila tabel belum dimigrasi.
 */
function logAudit(
    PDO $pdo,
    int $userId,
    string $action,
    string $entityType,
    ?int $entityId,
    string $description
): void {
    $allowedActions = [
        'CREATE',
        'UPDATE',
        'DELETE',
        'DEPOSIT',
        'WITHDRAW',
        'TRANSFER',
        'LOCK',
        'UNLOCK',
        'CLAIM',
        'RELAPSE',
    ];
    $actionUpper = strtoupper(trim($action));
    if (!in_array($actionUpper, $allowedActions, true)) {
        return;
    }

    $ip = null;
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = substr(trim($parts[0]), 0, 45);
    } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
        $ip = substr(trim((string) $_SERVER['REMOTE_ADDR']), 0, 45);
    }

    $safeDesc = function_exists('mb_substr')
        ? mb_substr(trim($description), 0, 255, 'UTF-8')
        : substr(trim($description), 0, 255);

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, description, ip_address)
             VALUES (:user_id, :action, :entity_type, :entity_id, :description, :ip_address)'
        );
        $stmt->execute([
            'user_id'     => $userId,
            'action'      => $actionUpper,
            'entity_type' => substr(trim($entityType), 0, 50),
            'entity_id'   => $entityId,
            'description' => $safeDesc,
            'ip_address'  => $ip,
        ]);
    } catch (Throwable $ex) {
        error_log('[Audit Log Warning] ' . $ex->getMessage());
    }
}
