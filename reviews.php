<?php
declare(strict_types=1);

session_start();

// 1. Подключаем файл с подключением к БД
require_once 'db.php';

// Проверка авторизации (добавлена проверка наличия user_id в сессии)
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || !isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// 2. Получаем актуальные данные пользователя из базы данных
$userId = $_SESSION['user_id'];
$pdo = getDBConnection();

$stmt = $pdo->prepare("SELECT name, avatar FROM users WHERE id = ?");
$stmt->execute([$userId]);
$dbUser = $stmt->fetch(PDO::FETCH_ASSOC);

// Если пользователь не найден (например, удален), сбрасываем сессию
if (!$dbUser) {
    session_destroy();
    header('Location: login.php');
    exit;
}

$user = [
    'name' => $dbUser['name'] ?? 'Пользователь',
    'avatar' => $dbUser['avatar'] ?? '', // Путь к файлу из БД
];

// Обновляем функцию e, чтобы она принимала nullable значения (на всякий случай)
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_GET['action']) && $_GET['action'] === 'save_review_result')) {
    header('Content-Type: application/json; charset=utf-8');
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input) || empty($input['testId']) || empty($input['nextRepeatAt'])) {
        echo json_encode(['status' => 'error', 'message' => 'Неверные данные для сохранения результата']);
        exit;
    }

    if (strpos($input['testId'], 'map-') !== 0) {
        echo json_encode(['status' => 'error', 'message' => 'Неверный идентификатор теста']);
        exit;
    }

    $mapId = (int)substr($input['testId'], 4);
    if ($mapId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Неверный идентификатор карты']);
        exit;
    }

    try {
        // Сначала проверяем наличие теста для карты
        $checkStmt = $pdo->prepare('SELECT id FROM tests WHERE map_id = ?');
        $checkStmt->execute([$mapId]);
        $test = $checkStmt->fetch(PDO::FETCH_ASSOC);

        if ($test) {
            // Обновляем существующий тест
            $stmt = $pdo->prepare('UPDATE tests SET next_repeat_at = ?, last_result_json = ? WHERE map_id = ?');
            $stmt->execute([
                $input['nextRepeatAt'],
                json_encode($input, JSON_UNESCAPED_UNICODE),
                $mapId
            ]);
        } else {
            // Если теста нет, создаём его
            $stmt = $pdo->prepare('INSERT INTO tests (map_id, next_repeat_at, last_result_json) VALUES (?, ?, ?)');
            $stmt->execute([
                $mapId,
                $input['nextRepeatAt'],
                json_encode($input, JSON_UNESCAPED_UNICODE)
            ]);
        }
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Не удалось сохранить результат: ' . $e->getMessage()]);
        exit;
    }

    echo json_encode(['status' => 'ok', 'nextRepeatAt' => $input['nextRepeatAt'], 'lastResult' => $input], JSON_UNESCAPED_UNICODE);
    exit;
}

function parseQuestionsFromMapJson(string $json): array
{
    $data = json_decode($json, true);
    if (!is_array($data) || empty($data['objects']) || !is_array($data['objects'])) {
        return [];
    }

    $questions = [];
    $currentQuestion = null;
    $pendingOptions = [];

    $normalize = static function (string $line): string {
        $line = strip_tags($line);
        $line = str_replace(["\r\n", "\r"], "\n", $line);
        return trim($line);
    };

    $isShortAnswer = static function (string $text): bool {
        $text = trim($text);
        if ($text === '') {
            return false;
        }

        $sentences = preg_split('/[.!?]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (count($sentences) > 1) {
            return false;
        }

        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (count($words) > 20) {
            return false;
        }

        return mb_strlen($text) <= 200;
    };

    $makeQuestion = static function (string $subject): string {
        $subject = trim($subject);
        if ($subject === '') {
            return '';
        }
        if (preg_match('/\?$/u', $subject)) {
            return $subject;
        }
        if (preg_match('/^(Что|Как|Где|Когда|Почему|Зачем)/iu', $subject)) {
            return $subject . '?';
        }
        return 'Что означает «' . $subject . '»?';
    };

    $isParticleSeparator = static function (string $left, string $right): bool {
        return preg_match('/^(?:то|либо|нибудь)$/iu', trim($right)) === 1
            && preg_match('/\p{L}$/u', $left) === 1;
    };

    $isOptionLine = static function (string $line): bool {
        return preg_match('/^(?:[-•*]|\d+\.|[A-Za-zА-Яа-яЁё]\))\s*/u', $line) === 1;
    };

    $stripOptionMarker = static function (string $line): string {
        return preg_replace('/^(?:[-•*]|\d+\.|[A-Za-zА-Яа-яЁё]\))\s*/u', '', $line);
    };

    $makeCloze = static function (string $sentence): ?array {
        $sentence = trim($sentence);
        if (mb_strlen($sentence) < 20) {
            return null;
        }

        $words = preg_split('/[\s,;:\-–—()\[\]"\'«»]+/u', $sentence, -1, PREG_SPLIT_NO_EMPTY);
        if (count($words) < 4) {
            return null;
        }

        $candidates = array_filter($words, static function (string $word): bool {
            return preg_match('/^\p{L}{5,}$/u', $word) === 1;
        });

        if (empty($candidates)) {
            return null;
        }

        usort($candidates, static function (string $a, string $b): int {
            return mb_strlen($b) <=> mb_strlen($a);
        });

        foreach ($candidates as $word) {
            $pattern = '/\b' . preg_quote($word, '/') . '\b/u';
            if (!preg_match($pattern, $sentence)) {
                continue;
            }

            $question = preg_replace($pattern, '[_____]', $sentence, 1);
            if ($question === $sentence) {
                continue;
            }

            return ['question' => $question, 'answer' => $word];
        }

        return null;
    };

    $extractPair = static function (string $line) use ($isParticleSeparator): ?array {
        $line = trim($line);
        if ($line === '') {
            return null;
        }

        if (preg_match('/^(?:Q|Вопрос)\s*[:\-]?\s*(.+)$/iu', $line, $match)) {
            return ['type' => 'question', 'text' => trim($match[1])];
        }

        if (preg_match('/^(?:A|Ответ|Answer)\s*[:\-]?\s*(.+)$/iu', $line, $match)) {
            return ['type' => 'answer', 'text' => trim($match[1])];
        }

        if (preg_match('/^[-•*]\s*(.+)$/u', $line, $match)) {
            $line = trim($match[1]);
        }

        if (preg_match('/^(.*?)\s*\|\s*(.+)$/u', $line, $match)) {
            return ['type' => 'pair', 'question' => trim($match[1]), 'answer' => trim($match[2])];
        }

        if (preg_match('/^(.*?)\s*[:\-–—]\s*(.+)$/u', $line, $match)) {
            if ($isParticleSeparator($match[1], $match[2])) {
                return ['type' => 'text', 'text' => trim($line)];
            }
            return ['type' => 'pair', 'question' => trim($match[1]), 'answer' => trim($match[2])];
        }

        if (substr($line, -1) === '?') {
            return ['type' => 'question', 'text' => trim($line)];
        }

        return ['type' => 'text', 'text' => trim($line)];
    };

    foreach ($data['objects'] as $object) {
        if (!is_array($object)) {
            continue;
        }

        $text = '';
        if (isset($object['text']) && is_string($object['text'])) {
            $text = $object['text'];
        } elseif (isset($object['objectType']) && $object['objectType'] === 'table' && isset($object['objects'])) {
            $cols = $object['tableCols'] ?? 2;
            $texts = [];
            foreach ($object['objects'] as $child) {
                if (isset($child['text'])) {
                    $texts[] = $child['text'];
                }
            }
            $rows = [];
            for ($i = 0; $i < count($texts); $i += $cols) {
                $row = array_slice($texts, $i, $cols);
                $rows[] = implode(' | ', $row);
            }
            $text = implode("\n", $rows);
        }

        $text = $normalize($text);
        if ($text === '') {
            continue;
        }

        $lines = array_filter(array_map('trim', explode("\n", $text)), static fn($line) => $line !== '');
        if (!$lines) {
            continue;
        }

        foreach ($lines as $index => $line) {
            $line = $normalize($line);
            if ($line === '') {
                continue;
            }

            $item = $extractPair($line);
            if ($item === null) {
                continue;
            }

            if ($item['type'] === 'question') {
                $currentQuestion = $item['text'];
                $pendingOptions = [];
                continue;
            }

            if ($item['type'] === 'answer' && $currentQuestion !== null) {
                if (!empty($pendingOptions)) {
                    $options = array_values(array_unique(array_map('trim', $pendingOptions)));
                    $answerIndex = null;
                    foreach ($options as $optIndex => $optText) {
                        if (mb_strtolower($optText) === mb_strtolower($item['text'])) {
                            $answerIndex = $optIndex;
                            break;
                        }
                    }
                    if ($answerIndex === null) {
                        $options[] = trim($item['text']);
                        $answerIndex = count($options) - 1;
                    }

                    $questions[] = [
                        'question' => $makeQuestion($currentQuestion),
                        'options' => $options,
                        'answer' => $answerIndex,
                    ];
                } else {
                        if ($isShortAnswer($item['text'])) {
                            $questions[] = ['question' => $makeQuestion($currentQuestion), 'answer' => $item['text']];
                        }
                    if (!empty($pendingOptions)) {
                        $options = array_values(array_unique(array_map('trim', $pendingOptions)));
                        $answerIndex = null;
                        foreach ($options as $optIndex => $optText) {
                            if (mb_strtolower($optText) === mb_strtolower($line)) {
                                $answerIndex = $optIndex;
                                break;
                            }
                        }
                        if ($answerIndex === null) {
                            $options[] = trim($line);
                            $answerIndex = count($options) - 1;
                        }

                        $questions[] = [
                            'question' => $makeQuestion($currentQuestion),
                            'options' => $options,
                            'answer' => $answerIndex,
                        ];
                        $currentQuestion = null;
                        $pendingOptions = [];
                        continue;
                    }

                    if ($isShortAnswer($item['text'])) {
                        $questions[] = ['question' => $makeQuestion($currentQuestion), 'answer' => $item['text']];
                    }
                    $currentQuestion = null;
                    continue;
                }

                if (count($lines) === 2 && $currentQuestion === null && $index === 1) {
                    $questions[] = ['question' => $makeQuestion($lines[0]), 'answer' => trim($lines[1])];
                    break;
                }

                $cloze = $makeCloze($item['text']);
                if ($cloze !== null) {
                    $questions[] = ['question' => $cloze['question'], 'answer' => $cloze['answer']];
                }
            }
        }
    }

    return array_values(array_filter($questions, static fn($q) => trim($q['question']) !== '' && trim($q['answer']) !== ''));
}

function generateQuizFromText(string $text): array
{
    $text = trim($text);
    if ($text === '') {
        return [];
    }

    // При локальном выполнении используем прямой вызов функций из API,
    // чтобы не запускать HTTP-запрос и не ждать сетевого ответа.
    $apiPath = __DIR__ . '/api/generate-quiz.php';
    if (file_exists($apiPath)) {
        if (!defined('GENERATE_QUIZ_NO_RUN')) {
            define('GENERATE_QUIZ_NO_RUN', true);
        }

        require_once $apiPath;
        if (function_exists('generateCombinedQuestions')) {
            $questions = generateCombinedQuestions($text);
            if (is_array($questions) && !empty($questions)) {
                return $questions;
            }
        }
    }

    // Fallback: если прямой вызов не сработал, используем HTTP API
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
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
    curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
    curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);
    curl_setopt($ch, CURLOPT_NOSIGNAL, true);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErrno = curl_errno($ch);
    if (PHP_VERSION_ID < 80500) {
    }

    if ($curlErrno !== 0 || $httpCode !== 200 || !$response) {
        return generateQuizFromTextFallback($text);
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        return generateQuizFromTextFallback($text);
    }

    return $data;
}

function generateQuizFromTextFallback(string $text): array
{
    // Старый метод как fallback
    $sentences = preg_split('/(?<=[.!?])\s+|\r?\n+/', $text, -1, PREG_SPLIT_NO_EMPTY);
    $sentences = array_map('trim', $sentences);

    preg_match_all('/[\p{L}0-9]{6,}/u', $text, $matches);
    $distractors = array_map('mb_strtolower', $matches[0]);
    $distractors = array_unique($distractors);
    $distractors = array_values($distractors);

    $questions = [];
    $usedKeys = [];

    foreach ($sentences as $sentence) {
        if (mb_strlen($sentence) < 15) {
            continue;
        }

        preg_match_all('/[\p{L}0-9]+/u', $sentence, $words);
        $words = array_filter(array_map('trim', $words[0]));
        if (count($words) === 0) {
            continue;
        }

        usort($words, function ($a, $b) {
            return mb_strlen($b) <=> mb_strlen($a);
        });

        $correct = $words[0];
        if (mb_strlen($correct) < 5) {
            continue;
        }

        $questionText = preg_replace('/\b' . preg_quote($correct, '/') . '\b/u', '[_____]', $sentence, 1);
        if ($questionText === $sentence) {
            continue;
        }

        $options = [$correct];
        $available = array_values(array_filter($distractors, function ($item) use ($correct) {
            return mb_strtolower($item) !== mb_strtolower($correct);
        }));

        shuffle($available);
        $options = array_merge($options, array_slice($available, 0, 3));
        shuffle($options);

        $key = md5($questionText . '|' . $correct);
        if (isset($usedKeys[$key])) {
            continue;
        }

        $usedKeys[$key] = true;
        $questions[] = [
            'question' => $questionText,
            'options' => $options,
            'correct' => $correct
        ];

        if (count($questions) >= 5) {
            break;
        }
    }

    shuffle($questions);
    return array_slice($questions, 0, min(5, count($questions)));
}

function extractTextFromMapJson(string $json): string
{
    $data = json_decode($json, true);
    if (!is_array($data) || empty($data['objects']) || !is_array($data['objects'])) {
        return '';
    }

    $texts = [];
    foreach ($data['objects'] as $object) {
        if (!is_array($object)) {
            continue;
        }

        $text = '';
        if (isset($object['text']) && is_string($object['text'])) {
            $text = $object['text'];
        } elseif (isset($object['objectType']) && $object['objectType'] === 'table' && isset($object['objects'])) {
            $cols = $object['tableCols'] ?? 2;
            $tableTexts = [];
            foreach ($object['objects'] as $child) {
                if (isset($child['text'])) {
                    $tableTexts[] = $child['text'];
                }
            }
            $rows = [];
            for ($i = 0; $i < count($tableTexts); $i += $cols) {
                $row = array_slice($tableTexts, $i, $cols);
                $rows[] = implode(' | ', $row);
            }
            $text = implode("\n", $rows);
        }

        $text = strip_tags($text);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = trim($text);
        if ($text !== '') {
            $texts[] = $text;
        }
    }

    return implode('. ', $texts);
}

function generateTestsFromUserMaps(PDO $pdo, int $userId): array
{
    $cacheKey = sprintf('reviews_tests_user_%d', $userId);
    $cached = cacheGet($cacheKey);
    if (is_array($cached)) {
        return $cached;
    }

    try {
        $stmt = $pdo->prepare('
            SELECT m.id, m.title, m.category, m.description, m.content_json, 
                   t.id as test_id, t.questions_json, t.next_repeat_at, t.last_result_json
            FROM maps m
            LEFT JOIN tests t ON m.id = t.map_id
            WHERE m.user_id = ? 
            ORDER BY m.updated_at DESC
        ');
        $stmt->execute([$userId]);
    } catch (PDOException $e) {
        if (preg_match('/(review_questions_json|next_repeat_at|last_result_json)/', $e->getMessage())) {
            $pdo->exec("ALTER TABLE maps ADD COLUMN IF NOT EXISTS review_questions_json TEXT");
            $pdo->exec("ALTER TABLE maps ADD COLUMN IF NOT EXISTS next_repeat_at TIMESTAMP NULL");
            $pdo->exec("ALTER TABLE maps ADD COLUMN IF NOT EXISTS last_result_json TEXT");
            $stmt = $pdo->prepare('
                SELECT m.id, m.title, m.category, m.description, m.content_json, 
                       t.id as test_id, t.questions_json, t.next_repeat_at, t.last_result_json
                FROM maps m
                LEFT JOIN tests t ON m.id = t.map_id
                WHERE m.user_id = ? 
                ORDER BY m.updated_at DESC
            ');
            $stmt->execute([$userId]);
        } else {
            throw $e;
        }
    }

    $tests = [];
    $now = new DateTimeImmutable('now');
    $dueAt = $now->modify('+1 hour')->format(DateTimeInterface::ATOM);

    while ($map = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $questions = [];

        if (!empty($map['questions_json'])) {
            $questions = json_decode($map['questions_json'], true);
            if (!is_array($questions)) {
                $questions = [];
            }
        }

        if (count($questions) === 0) {
            $questions = parseQuestionsFromMapJson($map['content_json'] ?? '');
        }

        $saveGenerated = false;
        if (count($questions) < 3) {
            // Генерируем тест на основе текста карты
            $text = extractTextFromMapJson($map['content_json'] ?? '');
            $generatedQuestions = generateQuizFromText($text);
            if (!empty($generatedQuestions)) {
                $questions = array_values(array_map(function ($item) {
                    $mapped = ['question' => $item['question'] ?? ''];

                    if (isset($item['options']) && is_array($item['options'])) {
                        $mapped['options'] = $item['options'];
                        $mapped['answer'] = $item['correct'] ?? $item['answer'] ?? $item['options'][0] ?? '';
                    } else {
                        $mapped['answer'] = $item['answer'] ?? $item['correct'] ?? '';
                    }

                    return $mapped;
                }, $generatedQuestions));
                $saveGenerated = true;
            }
        }
        if (!$questions) {
            continue;
        }

        if ($saveGenerated && empty($map['test_id'])) {
            try {
                $stmtInsert = $pdo->prepare('
                    INSERT INTO tests (map_id, questions_json)
                    VALUES (?, ?)
                ');
                $stmtInsert->execute([
                    $map['id'], 
                    json_encode($questions, JSON_UNESCAPED_UNICODE)
                ]);
            } catch (PDOException $e) {
                // Если запись не удалась, продолжаем без остановки.
            }
        }

        $mappedQuestions = [];
        foreach ($questions as $item) {
            if (isset($item['options']) && is_array($item['options'])) {
                // Вопрос с вариантами
                $correctIndex = null;
                if (is_int($item['answer'])) {
                    $correctIndex = $item['answer'];
                } else {
                    $correctIndex = array_search($item['answer'], $item['options'], true);
                }
                if ($correctIndex === false || $correctIndex === null || $correctIndex < 0 || $correctIndex >= count($item['options'])) {
                    $correctIndex = 0;
                }
                $mappedQuestions[] = [
                    'type' => 'single',
                    'q' => $item['question'],
                    'options' => $item['options'],
                    'answer' => $correctIndex
                ];
            } else {
                // Текстовый вопрос
                $mappedQuestions[] = [
                    'type' => 'text',
                    'q' => $item['question'],
                    'answerText' => $item['answer']
                ];
            }
        }

        $storedNextRepeatAt = null;
        if (!empty($map['next_repeat_at'])) {
            try {
                $storedNextRepeatAt = (new DateTimeImmutable($map['next_repeat_at']))->format(DateTimeInterface::ATOM);
            } catch (Throwable $e) {
                $storedNextRepeatAt = null;
            }
        }

        $storedLastResult = null;
        if (!empty($map['last_result_json'])) {
            $decodedLast = json_decode($map['last_result_json'], true);
            if (is_array($decodedLast)) {
                $storedLastResult = $decodedLast;
            }
        }

        $tests[] = [
            'id' => 'map-' . $map['id'],
            'topic' => $map['category'] ?: 'Конспект',
            'title' => $map['title'] ?: 'Конспект',
            'dueAt' => $storedNextRepeatAt ?? $dueAt,
            'nextRepeatAt' => $storedNextRepeatAt,
            'lastResult' => $storedLastResult,
            'timeLimitMin' => max(3, count($questions) * 2),
            'questions' => $mappedQuestions,
        ];
    }

    cacheSet($cacheKey, $tests, 900);
    return $tests;
}

$profileHref = 'profile.php';

$menuItems = [
    ['label' => 'Главная',    'href' => 'index.php',      'active' => false, 'dot' => false],
    ['label' => 'Дашборд',    'href' => 'dashboard.php',  'active' => false, 'dot' => false],
    ['label' => 'Повторения', 'href' => 'reviews.php',    'active' => true,  'dot' => false],
    ['label' => 'Статистика', 'href' => 'statistics.php', 'active' => false, 'dot' => false],
    ['label' => 'Профиль',    'href' => $profileHref,     'active' => false, 'dot' => false],
];


$now = new DateTimeImmutable('now');
$today = $now->setTime(0,0);
$yesterday = $today->modify('-1 day');
$twoDaysAgo = $today->modify('-2 days');
$tomorrow = $today->modify('+1 day');
$in3days = $today->modify('+3 days');

function iso(DateTimeImmutable $d): string { return $d->format(DateTimeInterface::ATOM); }

$tests = generateTestsFromUserMaps($pdo, $userId);

// Искусственная задержка для тестирования загрузчика (удалить после тестирования)
// sleep(3);

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Повторения — MindFlow</title>
    <meta name="description" content="Тесты для повторения с интервальным планированием">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/settings.css">
    <link rel="stylesheet" href="assets/css/reviews-tests.css">
</head>
<body>
<div id="page-loader" class="page-loader">
    <div class="loader-box">
        <div class="spinner"></div>
        <div class="loader-text">Загрузка...</div>
    </div>
</div>
<div class="page">
    <header class="site-header">
        <div class="container header-inner">
            <a class="brand" href="index.php" aria-label="MindFlow">
                <span class="brand-mark">MF</span>
                <span class="brand-name">MindFlow</span>
            </a>

            <input type="checkbox" id="nav-toggle" class="nav-toggle">
            <label for="nav-toggle" class="nav-toggle-label" aria-label="Открыть меню">
                <span class="burger-line"></span>
                <span class="burger-line"></span>
                <span class="burger-line"></span>
            </label>

            <nav class="main-nav" aria-label="Основная навигация">
                <?php foreach ($menuItems as $item): ?>
                    <?php
                    $classes = ['nav-link'];
                    if ($item['active']) $classes[] = 'is-active';
                    if ($item['dot']) $classes[] = 'has-dot';
                    ?>
                    <a class="<?= e(implode(' ', $classes)) ?>"
                       href="<?= e($item['href']) ?>"
                       <?= $item['active'] ? 'aria-current="page"' : '' ?>>
                        <?= e($item['label']) ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="nav-overlay"></div>

            <a class="profile-link" href="<?= e($profileHref) ?>" aria-label="Профиль">
    <span class="sr-only">Профиль</span>
    <?php if (!empty($user['avatar'])): ?>
        <img src="<?= e($user['avatar']) ?>" alt="Аватар" class="profile-avatar-img">
    <?php else: ?>
        <!-- Заглушка, если аватарка не загружена -->
        <div class="header-avatar-placeholder" style="width: 32px; height: 32px; background: #f1f5f9; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
            <svg viewBox="0 0 24 24" width="18" height="18" stroke="#718096" stroke-width="2" fill="none">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
            </svg>
        </div>
    <?php endif; ?>
</a>
        </div>
    </header>

    <main class="reviews-main">
        <div class="container">
            <section class="reviews-header">
                <h1>Повторения</h1>
                <p class="reviews-subtitle">Тесты формируются из ваших конспектов и заметок. Выберите тему и пройдите тест.</p>

                <div class="tests-topbar">
                    <div class="tests-topbar-left">
                        <div class="tests-kpi">
                            <div class="tests-kpi-value" id="kpiOverdue">—</div>
                            <div class="tests-kpi-label">просрочено</div>
                        </div>
                        <div class="tests-kpi">
                            <div class="tests-kpi-value" id="kpiToday">—</div>
                            <div class="tests-kpi-label">на сегодня</div>
                        </div>
                    </div>

                    <div class="tests-topbar-right">
                        <input type="search" class="tests-search" id="testSearch" placeholder="Поиск по теме или названию…">
                    </div>
                </div>
            </section>

            <div class="tests-layout" id="testsApp"
                 data-tests='<?= e(json_encode($tests, JSON_UNESCAPED_UNICODE)) ?>'>

                <aside class="tests-sidebar" aria-label="Список тестов">
                    <div class="sidebar-title-row">
                        <div class="sidebar-title">Тесты</div>
                        <div class="sidebar-hint">по темам</div>
                    </div>

                    <div class="tests-chips" id="testsChips">
                        <button class="chip is-active" type="button" data-filter="all">Все</button>
                        <button class="chip" type="button" data-filter="overdue">Просроченные</button>
                        <button class="chip" type="button" data-filter="today">Сегодня</button>
                        <button class="chip" type="button" data-filter="upcoming">Предстоящие</button>
                    </div>

                    <!-- Секции списка -->
                    <div class="tests-sections" id="testsSections"></div>

                    <div class="tests-note">
                        Результаты сохраняются в базе данных и используются для планирования повторений.
                    </div>
                </aside>

                <section class="tests-stage" aria-label="Прохождение теста">
                    <div class="stage-card" id="stageWelcome">
                        <div class="stage-title">Выберите тест</div>
                        <div class="stage-text">
                            Слева показаны тесты по темам. У каждого теста есть время прохождения.
                            Просроченные отмечены отдельно.
                        </div>
                    </div>

                    <div class="stage-card" id="stageIntro" hidden>
                        <div class="intro-top">
                            <div>
                                <div class="intro-topic" id="introTopic">—</div>
                                <div class="intro-title" id="introTitle">—</div>
                            </div>
                            <div class="intro-due">
                                <div class="intro-due-label">Время прохождения</div>
                                <div class="intro-due-value" id="introDue">—</div>
                                <div class="intro-due-badge" id="introDueBadge" hidden>Просрочено</div>
                            </div>
                        </div>

                        <div class="intro-grid">
                            <div class="intro-box">
                                <div class="intro-box-value" id="introQuestions">—</div>
                                <div class="intro-box-label">вопросов</div>
                            </div>
                            <div class="intro-box">
                                <div class="intro-box-value" id="introTime">—</div>
                                <div class="intro-box-label">минут</div>
                            </div>
                            <div class="intro-box">
                                <div class="intro-box-value" id="introLast">—</div>
                                <div class="intro-box-label">последний результат</div>
                            </div>
                        </div>

                        <div class="intro-actions">
                            <button class="button secondary" type="button" id="introBack">Назад</button>
                            <button class="button primary" type="button" id="introStart">Начать тест</button>
                        </div>
                    </div>

                    <div class="stage-card" id="stageQuiz" hidden>
                        <div class="quiz-head">
                            <div class="quiz-left">
                                <div class="quiz-topic" id="quizTopic">—</div>
                                <div class="quiz-title" id="quizTitle">—</div>
                            </div>
                            <div class="quiz-right">
                                <div class="quiz-due" id="quizDue">—</div>
                                <div class="quiz-timer" id="quizTimer">⏱ 00:00</div>
                            </div>
                        </div>

                        <div class="quiz-subbar">
                            <div class="quiz-nav" id="quizNav" aria-label="Навигация по вопросам"></div>
                            <div class="quiz-legend">
                                <span class="legend-dot is-answered"></span> отвечено
                                <span class="legend-dot is-empty"></span> пусто
                            </div>
                        </div>

                        <div class="quiz-progress">
                            <div class="progress-bar">
                                <div class="progress-fill" id="quizProgressFill" style="width:0%"></div>
                            </div>
                            <div class="progress-text" id="quizProgressText">0 / 0</div>
                        </div>

                        <div class="quiz-body">
                            <div class="quiz-question" id="quizQuestion">—</div>
                            <div class="quiz-answers" id="quizAnswers"></div>

                            <div class="quiz-text" id="quizTextWrap" hidden>
                                <input type="text" class="form-input" id="quizTextInput" placeholder="Введите ответ…">
                                <div class="quiz-hint">Подсказка: регистр не важен</div>
                            </div>
                        </div>

                        <div class="quiz-actions">
                            <button class="button secondary" type="button" id="quizPrev">Назад</button>
                            <button class="button secondary" type="button" id="quizSkip">Пропустить</button>
                            <button class="button secondary" type="button" id="quizCheck">Проверить</button>
                            <button class="button primary" type="button" id="quizNext">Далее</button>
                        </div>
                    </div>

                    <div class="stage-card" id="stageResult" hidden>
                        <div class="result-title">Тест завершён</div>

                        <div class="result-grid">
                            <div class="result-box">
                                <div class="result-value" id="resultScore">—</div>
                                <div class="result-label">результат</div>
                            </div>
                            <div class="result-box">
                                <div class="result-value" id="resultTime">—</div>
                                <div class="result-label">время</div>
                            </div>
                            <div class="result-box">
                                <div class="result-value" id="resultNext">—</div>
                                <div class="result-label">повторить через</div>
                            </div>
                        </div>

                        <div class="result-subtitle">Самооценка</div>
                        <div class="result-rating">
                            <button class="button secondary rating-btn" type="button" data-diff="hard">Тяжело</button>
                            <button class="button secondary rating-btn" type="button" data-diff="normal">Нормально</button>
                            <button class="button secondary rating-btn" type="button" data-diff="easy">Легко</button>
                        </div>

                        <div class="result-actions">
                            <button class="button secondary" type="button" id="resultBackToList">К тестам</button>
                            <button class="button primary" type="button" id="resultRepeat">Пройти снова</button>
                        </div>

        
                    </div>
                </section>

            </div>
        </div>
    </main>
</div>

<script src="assets/js/reviews-tests.js"></script>
<script src="assets/js/global-settings.js"></script>
<script>
// Показываем загрузчик сразу при начале загрузки страницы
(function() {
    const loader = document.getElementById('page-loader');
    if (loader) {
        loader.classList.remove('hidden');
    }

    // Когда страница загрузилась, скрываем загрузчик
    window.addEventListener('load', function() {
        if (loader) {
            loader.classList.add('hidden');
        }
    });

    // Также скрываем загрузчик при DOMContentLoaded на всякий случай
    document.addEventListener('DOMContentLoaded', function() {
        // Не скрываем здесь, чтобы дать время на загрузку всех ресурсов
    });
})();
</script>
</body>
</html>