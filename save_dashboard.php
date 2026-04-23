<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Не авторизован']);
    exit;
}

$userId = $_SESSION['user_id'];
$data = $_POST['data'] ?? '{}';
$pdo = getDBConnection();

try {
    // В PostgreSQL удобно использовать ON CONFLICT (если запись есть - обновим, если нет - вставим)
    $sql = "INSERT INTO dashboards (user_id, content_json) 
            VALUES (:uid, :data) 
            ON CONFLICT (user_id) 
            DO UPDATE SET content_json = EXCLUDED.content_json";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['uid' => $userId, 'data' => $data]);

    echo json_encode(['status' => 'success', 'message' => 'Ваш дашборд успешно сохранен!']);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}