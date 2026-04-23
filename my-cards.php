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
ensureMapsStatusColumns($pdo);

$userCacheKey = sprintf('maps_list_user_%d', $userId);
$userMapsRaw = cacheGet($userCacheKey);
if ($userMapsRaw === null) {
    $stmt = $pdo->prepare("SELECT id, title, category, description, content_json, thumbnail, status, created_at, updated_at FROM maps WHERE user_id = ? AND COALESCE(status, 'active') <> 'deleted' ORDER BY updated_at DESC");
    $stmt->execute([$userId]);
    $userMapsRaw = $stmt->fetchAll(PDO::FETCH_ASSOC);
    cacheSet($userCacheKey, $userMapsRaw, 300);
}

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
    ['label' => 'Главная',    'href' => 'index.php',    'active' => false, 'dot' => false],
    ['label' => 'Дашборд',    'href' => 'dashboard.php', 'active' => false, 'dot' => false],
    ['label' => 'Повторения', 'href' => 'reviews.php',  'active' => false, 'dot' => false],
    ['label' => 'Статистика', 'href' => 'statistics.php', 'active' => false, 'dot' => false],
    ['label' => 'Профиль',    'href' => 'profile.php',  'active' => false, 'dot' => false],
];

// Загрузка карт пользователя
if ($userMapsRaw === null) {
    $stmt = $pdo->prepare("SELECT id, title, category, description, content_json, thumbnail, status, created_at, updated_at FROM maps WHERE user_id = ? AND COALESCE(status, 'active') <> 'deleted' ORDER BY updated_at DESC");
    $stmt->execute([$userId]);
    $userMapsRaw = $stmt->fetchAll(PDO::FETCH_ASSOC);
    cacheSet($cacheKey, $userMapsRaw, 300);
}

// Преобразование в формат для шаблона
$userMaps = array_map(function($map) {
    // Подсчёт узлов: просто длина JSON как приближение
    $nodesCount = strlen($map['content_json']) / 100; // грубая оценка
    return [
        'id' => $map['id'],
        'title' => $map['title'],
        'category' => $map['category'] ?: 'Без категории',
        'description' => $map['description'] ?: 'Без описания',
        'nodesCount' => (int)$nodesCount,
        'lastModified' => date('Y-m-d H:i', strtotime($map['updated_at'])),
        'createdAt' => date('Y-m-d', strtotime($map['created_at'])),
        'status' => $map['status'] ?: 'active',
        'reviewsDue' => 0, // TODO: реализовать
        'thumbnail' => $map['thumbnail'] ?: 'https://images.unsplash.com/photo-1555066931-4365d14bab8c?w=400&h=280&fit=crop',
    ];
}, $userMapsRaw);

$stats = [
    'total' => count($userMaps),
    'active' => count(array_filter($userMaps, fn($m) => $m['status'] === 'active')),
    'archived' => count(array_filter($userMaps, fn($m) => $m['status'] === 'archived')),
    'totalReviews' => array_sum(array_column($userMaps, 'reviewsDue')),
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Мои карты — MindFlow</title>
    <meta name="description" content="Все ваши ментальные карты">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/settings.css">
</head>
<body>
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
                    <a class="<?= e(implode(' ', $classes)) ?>" href="<?= e($item['href']) ?>" <?= $item['active'] ? 'aria-current="page"' : '' ?>>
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

    <main class="cards-main">
        <div class="container">
            <section class="cards-header">
                <div class="header-content">
                    <h1>Мои карты</h1>
                    <p class="header-subtitle">Управляйте всеми своими ментальными картами</p>
                </div>
                
                <a href="dashboard.php" class="button primary create-card-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                        <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
                    </svg>
                    Создать карту
                </a>
            </section>

            <section class="cards-stats">
                <div class="stat-item">
                    <span class="stat-value"><?= $stats['total'] ?></span>
                    <span class="stat-label">Всего карт</span>
                </div>
                <div class="stat-item stat-active">
                    <span class="stat-value"><?= $stats['active'] ?></span>
                    <span class="stat-label">Активные</span>
                </div>
                <div class="stat-item stat-archived">
                    <span class="stat-value"><?= $stats['archived'] ?></span>
                    <span class="stat-label">Архив</span>
                </div>
                <div class="stat-item stat-reviews">
                    <span class="stat-value"><?= $stats['totalReviews'] ?></span>
                    <span class="stat-label">Повторений</span>
                </div>
            </section>

            <section class="cards-filters">
                <div class="search-box">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20" class="search-icon">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" class="search-input" id="searchCards" placeholder="Поиск карт...">
                </div>

                <div class="filter-group">
                    <select class="filter-select" id="filterStatus">
                        <option value="all">Все статусы</option>
                        <option value="active">Активные</option>
                        <option value="archived">Архив</option>
                    </select>

                    <select class="filter-select" id="filterCategory">
                        <option value="all">Все категории</option>
                        <option value="Образование">Образование</option>
                        <option value="Работа">Работа</option>
                        <option value="Планирование">Планирование</option>
                        <option value="Личное">Личное</option>
                        <option value="Другое">Другое</option>
                    </select>

                    <select class="filter-select" id="sortBy">
                        <option value="modified">По дате изменения</option>
                        <option value="created">По дате создания</option>
                        <option value="name">По названию</option>
                        <option value="nodes">По количеству узлов</option>
                    </select>

                    <div class="view-toggle">
                        <button class="view-btn active" data-view="grid" title="Плитка">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                                <rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/>
                                <rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>
                            </svg>
                        </button>
                        <button class="view-btn" data-view="list" title="Список">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                                <line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/>
                                <line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>
                            </svg>
                        </button>
                    </div>
                </div>
            </section>

            <section class="cards-grid view-grid" id="cardsGrid">
                <?php foreach ($userMaps as $map): ?>
                    <article class="card-item" style="cursor:pointer;" data-map-id="<?= $map['id'] ?>" data-map-href="dashboard.php?map=<?= $map['id'] ?>"
                        data-category="<?= e($map['category']) ?>"
                        data-status="<?= $map['status'] ?>"
                        data-created-at="<?= $map['createdAt'] ?>"
                        data-modified-at="<?= $map['lastModified'] ?>"
                        data-nodes="<?= $map['nodesCount'] ?>">
                        <div class="card-thumbnail">
                            <img src="<?= e($map['thumbnail']) ?>" alt="Превью карты <?= e($map['title']) ?>" class="thumbnail-image" loading="lazy">
                            <div class="thumbnail-overlay"></div>
                            <span class="card-type-badge"><?= e($map['category']) ?></span>
                            <?php if ($map['reviewsDue'] > 0): ?>
                                <span class="reviews-badge"><?= $map['reviewsDue'] ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="card-content">
                            <div class="card-header">
                                <h3 class="card-title"><?= e($map['title']) ?></h3>
                                <span class="card-status status-<?= $map['status'] ?>">
                                    <?= $map['status'] === 'active' ? 'Активна' : 'Архив' ?>
                                </span>
                            </div>

                            <p class="card-description"><?= e($map['description']) ?></p>

                            <div class="card-meta">
                                <span class="meta-item">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16">
                                        <circle cx="12" cy="12" r="3"/>
                                        <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
                                    </svg>
                                    <?= $map['nodesCount'] ?> узлов
                                </span>
                                <span class="meta-item">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16">
                                        <circle cx="12" cy="12" r="10"/>
                                        <polyline points="12 6 12 12 16 14"/>
                                    </svg>
                                    <?= date('d.m.Y', strtotime($map['lastModified'])) ?>
                                </span>
                            </div>
                        </div>

                        <div class="card-actions">
                            <a href="dashboard.php?map=<?= $map['id'] ?>" class="action-btn btn-edit" title="Редактировать">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18">
                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                </svg>
                            </a>
                            <button type="button" class="action-btn btn-archive" title="Архивировать" data-map-id="<?= $map['id'] ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18">
                                    <polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/>
                                    <line x1="10" y1="12" x2="14" y2="12"/>
                                </svg>
                            </button>
                            <button type="button" class="action-btn btn-delete" title="Удалить" data-map-id="<?= $map['id'] ?>" data-map-title="<?= e($map['title']) ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18">
                                    <polyline points="3 6 5 6 21 6"/>
                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                                </svg>
                            </button>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>

            <section class="cards-empty" id="emptyState" style="display: none;">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="80" height="80" class="empty-icon">
                    <rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>
                </svg>
                <h3>Карты не найдены</h3>
                <p>Создайте свою первую ментальную карту</p>
                <a href="dashboard.php" class="button primary">Создать карту</a>
            </section>
        </div>
    </main>

    <!-- Модальное окно подтверждения удаления -->
    <div class="modal-overlay" id="deleteModal">
        <div class="modal-content delete-modal">
            <div class="modal-header">
                <h2>Удаление карты</h2>
                <button type="button" class="modal-close" id="closeDeleteModal">×</button>
            </div>
            <div class="modal-body">
                <p>Вы уверены, что хотите удалить карту <strong id="deleteMapName"></strong>?</p>
                <p class="warning-text">Это действие нельзя отменить. Все данные будут потеряны.</p>
            </div>
            <div class="modal-actions">
                <button type="button" class="button secondary" id="cancelDelete">Отмена</button>
                <button type="button" class="button danger" id="confirmDelete">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18">
                        <polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                    </svg>
                    Удалить
                </button>
            </div>
        </div>
    </div>
</div>

<script src="assets/js/my-cards.js"></script>
<script src="assets/js/global-settings.js"></script>
</body>
</html>