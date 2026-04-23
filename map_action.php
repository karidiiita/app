<?php
declare(strict_types=1);
session_start();

require_once 'db.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || !isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Не авторизован']);
    exit;
}

$pdo = getDBConnection();
ensureMapsStatusColumns($pdo);
$userId = $_SESSION['user_id'];
$action = $_POST['action'] ?? '';
$mapId = isset($_POST['map_id']) ? (int)$_POST['map_id'] : 0;

try {
    switch ($action) {
        case 'archive':
            if (!$mapId) throw new Exception('Неверный ID карты');
            $stmt = $pdo->prepare("UPDATE maps SET status = 'archived', deleted_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?");
            $stmt->execute([$mapId, $userId]);
            cacheDelete(sprintf('maps_list_user_%d', $userId));
            cacheDelete(sprintf('reviews_tests_user_%d', $userId));
            echo json_encode(['status' => 'success', 'message' => 'Карта перемещена в архив']);
            break;

        case 'delete':
            if (!$mapId) throw new Exception('Неверный ID карты');
            $stmt = $pdo->prepare("UPDATE maps SET status = 'deleted', deleted_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?");
            $stmt->execute([$mapId, $userId]);
            cacheDelete(sprintf('maps_list_user_%d', $userId));
            cacheDelete(sprintf('reviews_tests_user_%d', $userId));
            echo json_encode(['status' => 'success', 'message' => 'Карта перемещена в корзину']);
            break;

        case 'restore':
            if (!$mapId) throw new Exception('Неверный ID карты');
            $stmt = $pdo->prepare("UPDATE maps SET status = 'active', deleted_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?");
            $stmt->execute([$mapId, $userId]);
            cacheDelete(sprintf('maps_list_user_%d', $userId));
            cacheDelete(sprintf('reviews_tests_user_%d', $userId));
            echo json_encode(['status' => 'success', 'message' => 'Карта восстановлена']);
            break;

        case 'delete_permanently':
            if (!$mapId) throw new Exception('Неверный ID карты');
            $stmt = $pdo->prepare("DELETE FROM maps WHERE id = ? AND user_id = ? AND status = 'deleted'");
            $stmt->execute([$mapId, $userId]);
            cacheDelete(sprintf('maps_list_user_%d', $userId));
            cacheDelete(sprintf('reviews_tests_user_%d', $userId));
            echo json_encode(['status' => 'success', 'message' => 'Карта удалена навсегда']);
            break;

        case 'restore_all':
            $stmt = $pdo->prepare("UPDATE maps SET status = 'active', deleted_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE user_id = ? AND status = 'deleted'");
            $stmt->execute([$userId]);
            cacheDelete(sprintf('maps_list_user_%d', $userId));
            cacheDelete(sprintf('reviews_tests_user_%d', $userId));
            echo json_encode(['status' => 'success', 'message' => 'Все карты восстановлены']);
            break;

        case 'clear_cart':
            $stmt = $pdo->prepare("DELETE FROM maps WHERE user_id = ? AND status = 'deleted'");
            $stmt->execute([$userId]);
            cacheDelete(sprintf('maps_list_user_%d', $userId));
            cacheDelete(sprintf('reviews_tests_user_%d', $userId));
            echo json_encode(['status' => 'success', 'message' => 'Корзина очищена']);
            break;

        case 'get_cart':
            $stmt = $pdo->prepare("SELECT id, title, category, description, thumbnail, deleted_at FROM maps WHERE user_id = ? AND status = 'deleted' ORDER BY deleted_at DESC");
            $stmt->execute([$userId]);
            $deletedMaps = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['status' => 'success', 'data' => $deletedMaps]);
            break;

        default:
            echo json_encode(['status' => 'error', 'message' => 'Неизвестное действие']);
            break;
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
