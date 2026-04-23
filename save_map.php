<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Не авторизован']);
    exit;
}

$userId = $_SESSION['user_id'];
$title = trim($_POST['title'] ?? '');
$category = trim($_POST['category'] ?? '');
$description = trim($_POST['description'] ?? '');
$content = $_POST['content'] ?? '';
$thumbnail = $_POST['thumbnail'] ?? '';

$pdo = getDBConnection();

function generateQuestionsJson(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '[]';
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $url = sprintf('%s://%s/api/generate-quiz.php', $scheme, $host);

    $payload = json_encode(['text' => $text, 'method' => 'combined']);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if (PHP_VERSION_ID < 80500) {
        curl_close($ch);
    }

    if ($httpCode !== 200 || !$response) {
        return '[]';
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        return '[]';
    }

    return json_encode(array_values($data), JSON_UNESCAPED_UNICODE);
}

try {
    // Убедимся, что поля для сохранённых вопросов и повторений существуют.
    $pdo->exec("ALTER TABLE maps ADD COLUMN IF NOT EXISTS review_questions_json TEXT");
    $pdo->exec("ALTER TABLE maps ADD COLUMN IF NOT EXISTS next_repeat_at TIMESTAMP NULL");
    $pdo->exec("ALTER TABLE maps ADD COLUMN IF NOT EXISTS last_result_json TEXT");

    $mapId = isset($_POST['map_id']) ? (int)$_POST['map_id'] : null;

    if ($mapId) {
        $stmt = $pdo->prepare("SELECT title, category, description, thumbnail, review_questions_json FROM maps WHERE id = ? AND user_id = ?");
        $stmt->execute([$mapId, $userId]);
        $existingMap = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$existingMap) {
            echo json_encode(['status' => 'error', 'message' => 'Карта не найдена']);
            exit;
        }

        $title = $title !== '' ? $title : $existingMap['title'];
        $category = $category !== '' ? $category : $existingMap['category'];
        $description = $description !== '' ? $description : $existingMap['description'];
        $thumbnail = $thumbnail !== '' ? $thumbnail : $existingMap['thumbnail'];

        if (empty($content)) {
            echo json_encode(['status' => 'error', 'message' => 'Содержимое карты обязательно']);
            exit;
        }

        $generatedQuestionsJson = generateQuestionsJson($content);
        if ($generatedQuestionsJson === '[]' && !empty($existingMap['review_questions_json'])) {
            $generatedQuestionsJson = $existingMap['review_questions_json'];
        }

        $stmt = $pdo->prepare("UPDATE maps SET title = ?, category = ?, description = ?, content_json = ?, thumbnail = ?, review_questions_json = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?");
        $stmt->execute([$title, $category, $description, $content, $thumbnail, $generatedQuestionsJson, $mapId, $userId]);

        cacheDelete(sprintf('maps_list_user_%d', $userId));
        cacheDelete(sprintf('reviews_tests_user_%d', $userId));

        echo json_encode(['status' => 'success', 'message' => 'Карта обновлена', 'map_id' => $mapId]);
    } else {
        if (empty($title) || empty($content)) {
            echo json_encode(['status' => 'error', 'message' => 'Название и содержимое обязательны']);
            exit;
        }

        $generatedQuestionsJson = generateQuestionsJson($content);

        $stmt = $pdo->prepare("INSERT INTO maps (user_id, title, category, description, content_json, thumbnail, review_questions_json) VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING id");
        $stmt->execute([$userId, $title, $category, $description, $content, $thumbnail, $generatedQuestionsJson]);
        $newId = (int)$stmt->fetchColumn();

        cacheDelete(sprintf('maps_list_user_%d', $userId));
        cacheDelete(sprintf('reviews_tests_user_%d', $userId));

        echo json_encode(['status' => 'success', 'message' => 'Карта сохранена', 'map_id' => $newId]);
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>