<?php
declare(strict_types=1);

session_start();

// 1. Подключаем файл с БД
require_once 'db.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || !isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// 2. Получаем актуальные данные пользователя из базы
$userId = $_SESSION['user_id'];
$pdo = getDBConnection();

$stmt = $pdo->prepare("SELECT name, avatar FROM users WHERE id = ?");
$stmt->execute([$userId]);
$dbUser = $stmt->fetch(PDO::FETCH_ASSOC);

// Если пользователя вдруг нет в базе
if (!$dbUser) {
    session_destroy();
    header('Location: login.php');
    exit;
}

$user = [
    'name' => $dbUser['name'] ?? 'Пользователь',
    'avatar' => $dbUser['avatar'] ?? '', // Путь к файлу из БД
];

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}


$menuItems = [
    ['label' => 'Главная',    'href' => 'index.php',    'active' => false],
    ['label' => 'Дашборд',    'href' => 'dashboard.php', 'active' => false],
    ['label' => 'Повторения', 'href' => 'reviews.php',  'active' => false],
    ['label' => 'Статистика', 'href' => 'statistics.php', 'active' => true],
    ['label' => 'Профиль',    'href' => 'profile.php',  'active' => false],
];

// Демо-данные для статистики (в реальности — из PostgreSQL)
// Получаем реальную статистику из БД
try {
    // Общая статистика
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM maps WHERE user_id = ? AND status = \'active\'');
    $stmt->execute([$userId]);
    $totalCards = (int)$stmt->fetchColumn();

    // Количество прошедших повторений из таблицы tests
    $stmt = $pdo->prepare('
        SELECT COUNT(*) FROM tests t
        JOIN maps m ON t.map_id = m.id
        WHERE m.user_id = ? AND t.last_result_json IS NOT NULL
    ');
    $stmt->execute([$userId]);
    $totalReviews = (int)$stmt->fetchColumn();

    // Средняя точность по всем тестам
    $stmt = $pdo->prepare('
        SELECT COALESCE(AVG(
            CASE 
                WHEN t.last_result_json IS NOT NULL 
                THEN (CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100
                ELSE 0
            END
        ), 0) FROM tests t
        JOIN maps m ON t.map_id = m.id
        WHERE m.user_id = ?
    ');
    $stmt->execute([$userId]);
    $accuracy = (int)$stmt->fetchColumn();

    // Карты с установленным следующим повторением (в процессе обучения)
    $stmt = $pdo->prepare('
        SELECT COUNT(*) FROM tests t
        JOIN maps m ON t.map_id = m.id
        WHERE m.user_id = ? AND t.next_repeat_at IS NOT NULL
    ');
    $stmt->execute([$userId]);
    $learningCards = (int)$stmt->fetchColumn();

    // Выученные карты (не требуют повторения или давно не повторялись)
    $learnedCards = max(0, $totalCards - $learningCards);

    // Время обучения (демо - можно получить из log таблицы если она будет)
    $timeSpent = 1840;

    // Streak (демо)
    $streak = 12;

    $statsData = [
        'totalCards' => $totalCards,
        'learnedCards' => $learnedCards,
        'learningCards' => $learningCards,
        'totalReviews' => $totalReviews,
        'accuracy' => $accuracy,
        'streak' => $streak,
        'timeSpent' => $timeSpent,
    ];
} catch (Exception $e) {
    // Fallback на демо-данные
    $statsData = [
        'totalCards' => 6,
        'learnedCards' => 4,
        'learningCards' => 2,
        'totalReviews' => 247,
        'accuracy' => 78,
        'streak' => 12,
        'timeSpent' => 1840,
    ];
}

// Распределение карт по категориям
$categoryDistributionData = [];
try {
    $stmt = $pdo->prepare('
        SELECT m.category, COUNT(*) as count
        FROM maps m
        WHERE m.user_id = ? AND m.status = \'active\'
        GROUP BY m.category
        ORDER BY count DESC
    ');
    $stmt->execute([$userId]);
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $colors = ['#86d3d4', '#e86f58', '#f3be42', '#a8e6cf', '#ffd3b6', '#c7d2fe', '#fed7aa'];
    
    foreach ($categories as $index => $cat) {
        $categoryDistributionData[] = [
            'label' => $cat['category'] ?: 'Без категории',
            'count' => (int)$cat['count'],
            'color' => $colors[$index % count($colors)],
        ];
    }
} catch (Exception $e) {
    // Если ошибка, оставляем пустой массив
}

// Количество тестов по категориям
$testsByCategoryData = [];
try {
    $stmt = $pdo->prepare('
        SELECT m.category, COUNT(t.id) as test_count,
               AVG((CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100) as avg_accuracy
        FROM maps m
        LEFT JOIN tests t ON m.id = t.map_id
        WHERE m.user_id = ? AND m.status = \'active\'
        GROUP BY m.category
        ORDER BY test_count DESC
        LIMIT 10
    ');
    $stmt->execute([$userId]);
    $testsByCategory = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($testsByCategory as $cat) {
        $testsByCategoryData[] = [
            'category' => $cat['category'] ?: 'Без категории',
            'tests' => (int)$cat['test_count'],
            'accuracy' => (int)($cat['avg_accuracy'] ?? 0),
        ];
    }
} catch (Exception $e) {
    // Если ошибка, оставляем пустой массив
}

// Гистограмма точности (распределение)
$accuracyDistributionData = [];
try {
    $stmt = $pdo->prepare('
        SELECT 
            COUNT(*) as count,
            CASE 
                WHEN (CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100 < 30 THEN \'0-30%\'
                WHEN (CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100 < 50 THEN \'30-50%\'
                WHEN (CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100 < 70 THEN \'50-70%\'
                WHEN (CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100 < 85 THEN \'70-85%\'
                ELSE \'85-100%\'
            END as accuracy_range
        FROM tests t
        JOIN maps m ON t.map_id = m.id
        WHERE m.user_id = ? AND t.last_result_json IS NOT NULL
        GROUP BY CASE 
                WHEN (CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100 < 30 THEN \'0-30%\'
                WHEN (CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100 < 50 THEN \'30-50%\'
                WHEN (CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100 < 70 THEN \'50-70%\'
                WHEN (CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100 < 85 THEN \'70-85%\'
                ELSE \'85-100%\'
            END
        ORDER BY accuracy_range
    ');
    $stmt->execute([$userId]);
    $accuracyBuckets = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Инициализируем все диапазоны
    $ranges = ['0-30%', '30-50%', '50-70%', '70-85%', '85-100%'];
    $bucketMap = array_column($accuracyBuckets, 'count', 'accuracy_range');

    foreach ($ranges as $range) {
        $accuracyDistributionData[] = [
            'range' => $range,
            'count' => $bucketMap[$range] ?? 0,
        ];
    }
} catch (Exception $e) {
    // Если ошибка, оставляем пустой массив
}

// Тренд точности за последние 7 дней
$accuracyTrendData = [];
try {
    $stmt = $pdo->prepare('
        SELECT 
            DATE(t.updated_at) as test_date,
            AVG((CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100) as avg_accuracy,
            COUNT(*) as test_count
        FROM tests t
        JOIN maps m ON t.map_id = m.id
        WHERE m.user_id = ? AND t.last_result_json IS NOT NULL 
              AND t.updated_at >= CURRENT_DATE - INTERVAL \'7 days\'
        GROUP BY DATE(t.updated_at)
        ORDER BY test_date ASC
    ');
    $stmt->execute([$userId]);
    $trendData = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($trendData as $day) {
        $date = new DateTime($day['test_date']);
        $accuracyTrendData[] = [
            'date' => $date->format('d.m'),
            'accuracy' => round((float)($day['avg_accuracy'] ?? 0), 1),
            'tests' => (int)$day['test_count'],
        ];
    }
} catch (Exception $e) {
    // Если ошибка, оставляем пустой массив
}

// 8. Активность по дням недели
$weekActivityData = [];
try {
    $stmt = $pdo->prepare('
        SELECT 
            CASE EXTRACT(DOW FROM t.updated_at)
                WHEN 1 THEN \'Пн\'
                WHEN 2 THEN \'Вт\'
                WHEN 3 THEN \'Ср\'
                WHEN 4 THEN \'Чт\'
                WHEN 5 THEN \'Пт\'
                WHEN 6 THEN \'Сб\'
                WHEN 0 THEN \'Вс\'
            END as day_name,
            COUNT(*) as test_count,
            AVG((CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100) as avg_accuracy
        FROM tests t
        JOIN maps m ON t.map_id = m.id
        WHERE m.user_id = ? AND t.last_result_json IS NOT NULL
        GROUP BY EXTRACT(DOW FROM t.updated_at)
        ORDER BY CASE EXTRACT(DOW FROM t.updated_at) WHEN 0 THEN 7 ELSE EXTRACT(DOW FROM t.updated_at) END
    ');
    $stmt->execute([$userId]);
    $weekData = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Инициализируем все дни недели
    $daysOfWeek = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'];
    $weekMap = array_column($weekData, null, 'day_name');
    
    foreach ($daysOfWeek as $day) {
        if (isset($weekMap[$day])) {
            $data = $weekMap[$day];
            $weekActivityData[] = [
                'day' => $day,
                'tests' => (int)$data['test_count'],
                'accuracy' => (int)($data['avg_accuracy'] ?? 0),
            ];
        } else {
            $weekActivityData[] = [
                'day' => $day,
                'tests' => 0,
                'accuracy' => 0,
            ];
        }
    }
} catch (Exception $e) {
    // Empty fallback
}

// 9. Прогресс по категориям (Новые/В процессе/Выучено)
$categoryProgressData = [];
try {
    $stmt = $pdo->prepare('
        SELECT 
            m.category,
            COUNT(CASE WHEN t.id IS NULL THEN 1 END) as new_count,
            COUNT(CASE WHEN t.next_repeat_at IS NOT NULL THEN 1 END) as learning_count,
            COUNT(CASE WHEN t.id IS NOT NULL AND t.next_repeat_at IS NULL THEN 1 END) as learned_count
        FROM maps m
        LEFT JOIN tests t ON m.id = t.map_id
        WHERE m.user_id = ? AND m.status = \'active\'
        GROUP BY m.category
        ORDER BY m.category
    ');
    $stmt->execute([$userId]);
    $catProgress = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($catProgress as $cat) {
        $categoryProgressData[] = [
            'category' => $cat['category'] ?: 'Без категории',
            'new' => (int)$cat['new_count'],
            'learning' => (int)$cat['learning_count'],
            'learned' => (int)$cat['learned_count'],
        ];
    }
} catch (Exception $e) {
    // Empty fallback
}

// 10. Средняя точность за последние 14 дней (более подробный тренд)
$detailedTrendData = [];
try {
    $stmt = $pdo->prepare('
        SELECT 
            DATE(t.updated_at) as test_date,
            COUNT(*) as test_count,
            AVG((CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100) as avg_accuracy
        FROM tests t
        JOIN maps m ON t.map_id = m.id
        WHERE m.user_id = ? AND t.last_result_json IS NOT NULL 
              AND t.updated_at >= CURRENT_DATE - INTERVAL \'14 days\'
        GROUP BY DATE(t.updated_at)
        ORDER BY test_date ASC
    ');
    $stmt->execute([$userId]);
    $trendData14 = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($trendData14 as $day) {
        $date = new DateTime($day['test_date']);
        $detailedTrendData[] = [
            'date' => $date->format('d.m'),
            'tests' => (int)$day['test_count'],
            'accuracy' => round((float)($day['avg_accuracy'] ?? 0), 1),
        ];
    }
} catch (Exception $e) {
    // Empty fallback
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Статистика — MindFlow</title>
    <meta name="description" content="Статистика обучения и повторений">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/settings.css">
    <link rel="stylesheet" href="assets/css/statistics-tests.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="assets/js/global-settings.js"></script>
    <script>
    // Данные для графиков (передаются из PHP)
    const chartData = <?php 
        echo json_encode([
            'accuracyDistribution' => $accuracyDistributionData,
            'accuracyTrend' => $accuracyTrendData,
            'categoryDistribution' => $categoryDistributionData,
            'testsByCategory' => $testsByCategoryData,
            'weekActivity' => $weekActivityData,
            'categoryProgress' => $categoryProgressData,
            'detailedTrend' => $detailedTrendData,
        ], JSON_UNESCAPED_UNICODE);
    ?>;
    </script>
</head>
<body>
<div class="page">
    <header class="site-header">
        <div class="container header-inner">
            <a class="brand" href="index.php">
                <span class="brand-mark">MF</span>
                <span class="brand-name">MindFlow</span>
            </a>

            <input type="checkbox" id="nav-toggle" class="nav-toggle">
            <label for="nav-toggle" class="nav-toggle-label" aria-label="Открыть меню">
                <span class="burger-line"></span>
                <span class="burger-line"></span>
                <span class="burger-line"></span>
            </label>

            <nav class="main-nav">
                <?php foreach ($menuItems as $item): ?>
                    <a class="nav-link <?= $item['active'] ? 'is-active' : '' ?>" href="<?= e($item['href']) ?>">
                        <?= e($item['label']) ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="nav-overlay"></div>

           <a class="profile-link" href="profile.php">
    <?php if (!empty($user['avatar'])): ?>
        <img src="<?= e($user['avatar']) ?>" alt="Аватар" class="profile-avatar-img">
    <?php else: ?>
        <div class="header-avatar-placeholder" style="width: 32px; height: 32px; background: #f1f5f9; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
            <svg viewBox="0 0 24 24" width="18" height="18" stroke="#718096" stroke-width="2" fill="none"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        </div>
    <?php endif; ?>
</a>
        </div>
    </header>

    <main class="statistics-main">
        <div class="container">
            <section class="statistics-header">
                <h1>Статистика обучения</h1>
                <p class="statistics-subtitle">Анализ вашего прогресса и эффективности повторений</p>
            </section>

            <!-- Общие показатели -->
            <section class="stats-overview">
                <div class="stat-card">
                    <div class="stat-icon stat-icon-cards">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24">
                            <rect x="3" y="3" width="18" height="18" rx="2"/>
                            <line x1="3" y1="9" x2="21" y2="9"/>
                            <line x1="9" y1="21" x2="9" y2="9"/>
                        </svg>
                    </div>
                    <div class="stat-info">
                        <span class="stat-value"><?= $statsData['totalCards'] ?></span>
                        <span class="stat-label">Всего карт</span>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon stat-icon-reviews">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24">
                            <polyline points="23 4 23 10 17 10"/>
                            <polyline points="1 20 1 14 7 14"/>
                            <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>
                        </svg>
                    </div>
                    <div class="stat-info">
                        <span class="stat-value"><?= $statsData['totalReviews'] ?></span>
                        <span class="stat-label">Повторений</span>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon stat-icon-accuracy">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                            <polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                    </div>
                    <div class="stat-info">
                        <span class="stat-value"><?= $statsData['accuracy'] ?>%</span>
                        <span class="stat-label">Точность</span>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon stat-icon-streak">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24">
                            <path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/>
                        </svg>
                    </div>
                    <div class="stat-info">
                        <span class="stat-value"><?= $statsData['streak'] ?></span>
                        <span class="stat-label">Дней подряд</span>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon stat-icon-time">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24">
                            <circle cx="12" cy="12" r="10"/>
                            <polyline points="12 6 12 12 16 14"/>
                        </svg>
                    </div>
                    <div class="stat-info">
                        <span class="stat-value"><?= floor($statsData['timeSpent'] / 60) ?>ч <?= $statsData['timeSpent'] % 60 ?>м</span>
                        <span class="stat-label">Время обучения</span>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon stat-icon-learned">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                            <polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                    </div>
                    <div class="stat-info">
                        <span class="stat-value"><?= $statsData['learnedCards'] ?></span>
                        <span class="stat-label">Выучено карт</span>
                    </div>
                </div>
            </section>

            <!-- Диаграммы -->
            <section class="charts-grid">
                <!-- Распределение точности -->
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>Распределение точности</h3>
                        <span class="chart-period">По диапазонам точности</span>
                    </div>
                    <div class="chart-container">
                        <canvas id="accuracyDistributionChart"></canvas>
                    </div>
                </div>

                <!-- Тренд точности -->
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>Тренд точности <span id="trendPeriodText">(7 дней)</span></h3>
                        <div class="chart-period-toggle">
                            <button class="period-btn active" data-period="7">7 дней</button>
                            <button class="period-btn" data-period="14">14 дней</button>
                        </div>
                    </div>
                    <div class="chart-container">
                        <canvas id="accuracyTrendChart"></canvas>
                    </div>
                </div>

                <!-- Распределение по категориям -->
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>Карты по категориям</h3>
                        <span class="chart-period">Распределение активных карт</span>
                    </div>
                    <div class="chart-container chart-container-pie">
                        <canvas id="categoryDistributionChart"></canvas>
                    </div>
                </div>

                <!-- Тесты по категориям -->
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>Тесты по категориям</h3>
                        <span class="chart-period">Количество тестов и средняя точность</span>
                    </div>
                    <div class="chart-container">
                        <canvas id="testsByCategoryChart"></canvas>
                    </div>
                </div>

                <!-- Активность по дням -->
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>Активность по дням</h3>
                        <span class="chart-period">Количество тестов и точность</span>
                    </div>
                    <div class="chart-container">
                        <canvas id="weekActivityChart"></canvas>
                    </div>
                </div>

                <!-- Прогресс по категориям -->
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>Прогресс по категориям</h3>
                        <span class="chart-period">Распределение статусов в каждой категории</span>
                    </div>
                    <div class="chart-container">
                        <canvas id="categoryProgressChart"></canvas>
                    </div>
                </div>
            </section>

            <!-- Детальная статистика по картам -->
            <section class="maps-stats">
                <h2>Детализация по картам</h2>
                <div class="maps-table-wrapper">
                    <table class="maps-stats-table">
                        <thead>
                            <tr>
                                <th>Название карты</th>
                                <th>Категория</th>
                                <th>Повторений</th>
                                <th>Точность</th>
                                <th>След. повторение</th>
                                <th>Статус</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            try {
                                $stmt = $pdo->prepare('
                                    SELECT m.id, m.title, m.category, m.description,
                                           COUNT(t.id) as test_count,
                                           COALESCE(AVG((CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100), 0) as avg_accuracy,
                                           MAX(t.next_repeat_at) as next_repeat,
                                           m.created_at, m.updated_at
                                    FROM maps m
                                    LEFT JOIN tests t ON m.id = t.map_id
                                    WHERE m.user_id = ? AND m.status = \'active\'
                                    GROUP BY m.id, m.title, m.category, m.description, m.created_at, m.updated_at
                                    ORDER BY m.updated_at DESC
                                    LIMIT 10
                                ');
                                $stmt->execute([$userId]);
                                $mapsStats = $stmt->fetchAll(PDO::FETCH_ASSOC);

                                if (empty($mapsStats)) {
                                    echo '<tr><td colspan="6" style="text-align: center; color: #999; padding: 20px;">Нет данных. Создайте карту, чтобы начать отслеживание статистики.</td></tr>';
                                } else {
                                    foreach ($mapsStats as $map):
                                        $accuracy = (int)$map['avg_accuracy'];
                                        $testCount = (int)$map['test_count'];
                                        
                                        // Определяем статус
                                        if ($testCount === 0) {
                                            $status = 'Новая';
                                            $statusClass = 'status-new';
                                        } elseif (!empty($map['next_repeat'])) {
                                            $status = 'В процессе';
                                            $statusClass = 'status-learning';
                                        } else {
                                            $status = 'Выучено';
                                            $statusClass = 'status-learned';
                                        }

                                        // Форматируем дату следующего повторения
                                        $nextRepeatText = '—';
                                        if (!empty($map['next_repeat'])) {
                                            try {
                                                $nextDate = new DateTime($map['next_repeat']);
                                                $today = new DateTime('today');
                                                $tomorrow = new DateTime('tomorrow');
                                                
                                                if ($nextDate < $today) {
                                                    $nextRepeatText = 'Просрочено';
                                                } elseif ($nextDate == $today) {
                                                    $nextRepeatText = 'Сегодня';
                                                } elseif ($nextDate == $tomorrow) {
                                                    $nextRepeatText = 'Завтра';
                                                } else {
                                                    $daysUntil = $today->diff($nextDate)->days;
                                                    $nextRepeatText = "Через $daysUntil дн.";
                                                }
                                            } catch (Exception $e) {
                                                $nextRepeatText = '—';
                                            }
                                        }
                                    ?>
                                    <tr class="map-row" data-map-id="<?= $map['id'] ?>" data-map-title="<?= e($map['title']) ?>" data-map-category="<?= e($map['category']) ?>" data-map-description="<?= e($map['description']) ?>" data-test-count="<?= $testCount ?>" data-avg-accuracy="<?= $accuracy ?>" data-created-at="<?= $map['created_at'] ?>" data-updated-at="<?= $map['updated_at'] ?>" onclick="showMapDetail(this)" style="cursor:pointer;">
                                        <td>
                                            <div class="map-cell">
                                                <span class="map-name"><?= e($map['title'] ?: 'Карта без названия') ?></span>
                                            </div>
                                        </td>
                                        <td><?= e($map['category'] ?: 'Без категории') ?></td>
                                        <td><?= $testCount ?></td>
                                        <td>
                                            <div class="accuracy-bar">
                                                <div class="accuracy-fill" style="width: <?= max(0, min(100, $accuracy)) ?>%"></div>
                                                <span class="accuracy-text"><?= $accuracy ?>%</span>
                                            </div>
                                        </td>
                                        <td><?= e($nextRepeatText) ?></td>
                                        <td><span class="status-badge <?= e($statusClass) ?>"><?= e($status) ?></span></td>
                                    </tr>
                                    <?php endforeach;
                                }
                            } catch (Exception $e) {
                                echo '<tr><td colspan="6" style="text-align: center; color: #e86f58; padding: 20px;">Ошибка загрузки данных</td></tr>';
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>
</div>


<script>
// Добавляем загрузчик при переходе на страницу повторений
document.addEventListener('DOMContentLoaded', function() {
    const reviewsLinks = document.querySelectorAll('a[href*="reviews.php"]');
    reviewsLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            if (typeof showPageLoader === 'function') {
                showPageLoader('Загружаем повторения...');
            }
        });
    });
});
<?php
// Добавляем данные для JavaScript графиков
$chartDataJson = json_encode([
    'accuracyDistribution' => $accuracyDistributionData,
    'accuracyTrend' => $accuracyTrendData,
    'categoryDistribution' => $categoryDistributionData,
    'testsByCategory' => $testsByCategoryData,
    'weekActivity' => $weekActivityData,
    'categoryProgress' => $categoryProgressData,
    'detailedTrend' => $detailedTrendData,
], JSON_UNESCAPED_UNICODE);
?>

<script>
const chartData = <?php echo $chartDataJson; ?>;
</script>
<script src="assets/js/statistics.js"></script>

<script>
// Добавляем загрузчик при переходе на страницу повторений
document.addEventListener('DOMContentLoaded', function() {
    const reviewsLinks = document.querySelectorAll('a[href*="reviews.php"]');
    reviewsLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            if (typeof showPageLoader === 'function') {
                showPageLoader('Загружаем повторения...');
            }
        });
    });

    // Обработчик кликов по строкам таблицы карт
    const mapRows = document.querySelectorAll('.map-row');
    mapRows.forEach(row => {
        row.addEventListener('click', function() {
            const mapId = this.dataset.mapId;
            const mapTitle = this.dataset.mapTitle;
            const mapCategory = this.dataset.mapCategory;
            const mapDescription = this.dataset.mapDescription;
            const testCount = this.dataset.testCount;
            const avgAccuracy = this.dataset.avgAccuracy;
            const createdAt = this.dataset.createdAt;
            const updatedAt = this.dataset.updatedAt;

            openMapDetailModal(mapId, mapTitle, mapCategory, mapDescription, testCount, avgAccuracy, createdAt, updatedAt);
        });
    });
});

// Функции для модального окна детальной информации по карте
function openMapDetailModal(mapId, title, category, description, testCount, avgAccuracy, createdAt, updatedAt) {
    document.getElementById('mapDetailTitle').textContent = title || 'Карта без названия';
    document.getElementById('detailTitle').textContent = title || 'Карта без названия';
    document.getElementById('detailCategory').textContent = category || 'Без категории';
    document.getElementById('detailDescription').textContent = description || 'Без описания';
    document.getElementById('detailTestCount').textContent = testCount;
    document.getElementById('detailAvgAccuracy').textContent = avgAccuracy + '%';
    document.getElementById('detailCreated').textContent = formatDate(createdAt);
    document.getElementById('detailUpdated').textContent = formatDate(updatedAt);

    // Определяем статус
    let statusText = 'Новая';
    if (parseInt(testCount) > 0) {
        statusText = 'В процессе';
    }
    document.getElementById('detailStatus').textContent = statusText;

    // Сохраняем ID карты для кнопки "Открыть карту"
    window.currentMapId = mapId;

    document.getElementById('mapDetailModal').style.display = 'block';
}

function closeMapDetailModal() {
    document.getElementById('mapDetailModal').style.display = 'none';
}

function openMapInDashboard() {
    if (window.currentMapId) {
        window.location.href = `dashboard.php?map=${window.currentMapId}`;
    }
}

function formatDate(dateString) {
    if (!dateString) return '—';
    try {
        const date = new Date(dateString);
        return date.toLocaleDateString('ru-RU', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    } catch (e) {
        return dateString;
    }
}
</script>
</body>
</html>