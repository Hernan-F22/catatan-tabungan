<?php

declare(strict_types=1);

require_once __DIR__ . '/../auth/middleware.php';
require_once __DIR__ . '/../config/db.php';

requireAuthApi(true);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonResponse(['success' => false, 'message' => 'Metode HTTP tidak didukung.'], 405);
}

$userId = currentUserId();
$entityFilter = trim((string) ($_GET['entity_type'] ?? ''));
$limit = max(10, min(200, (int) ($_GET['limit'] ?? 50)));

try {
    $pdo = getDB();

    $conditions = ['user_id = :user_id'];
    $params = ['user_id' => $userId];
    if ($entityFilter !== '') {
        $conditions[] = 'entity_type = :entity_type';
        $params['entity_type'] = $entityFilter;
    }

    $sql = 'SELECT id, action, entity_type, entity_id, description, ip_address, created_at
            FROM audit_logs
            WHERE ' . implode(' AND ', $conditions) . '
            ORDER BY id DESC
            LIMIT ' . $limit;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $logs = $stmt->fetchAll();

    foreach ($logs as &$log) {
        $log['id'] = (int) $log['id'];
        $log['entity_id'] = $log['entity_id'] !== null ? (int) $log['entity_id'] : null;
    }
    unset($log);

    jsonResponse(['success' => true, 'logs' => $logs]);
} catch (Throwable $ex) {
    error_log('[API Audit Logs Error] ' . $ex->getMessage());
    jsonResponse(['success' => false, 'message' => 'Gagal memuat audit log. Pastikan migrations_v2.sql sudah dijalankan.'], 500);
}
