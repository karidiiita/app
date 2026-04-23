<?php
declare(strict_types=1);

session_start();

// 1. Подключаем файл с БД
require_once 'db.php';

$isLoggedIn = isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;

// 2. Получаем аватар из БД, если пользователь вошел
$userAvatar = '';
if ($isLoggedIn && isset($_SESSION['user_id'])) {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $dbUser = $stmt->fetch(PDO::FETCH_ASSOC);
    $userAvatar = $dbUser['avatar'] ?? '';
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$profileHref = $isLoggedIn ? 'profile.php' : 'login.php';
// ... далее ваш массив $menuItems и $featureCards без изменений ...

$menuItems = [
    ['label' => 'Главная',    'href' => 'index.php',      'active' => true,  'dot' => false],
    ['label' => 'Дашборд',    'href' => 'dashboard.php',  'active' => false, 'dot' => false],
    ['label' => 'Повторения', 'href' => 'reviews.php',    'active' => false, 'dot' => false],
    ['label' => 'Статистика', 'href' => 'statistics.php', 'active' => false, 'dot' => false],
    ['label' => 'Профиль',    'href' => $profileHref,     'active' => false, 'dot' => false],
];
//dot-жук
// Карточки возможностей платформы
$featureCards = [
    [
        'title' => "Создание\nментальных карт",
        'description' => 'Визуальный редактор с узлами, связями, эмодзи, заметками и фигурами для структурирования знаний',
        'href' => 'dashboard.php',
    ],
    [
        'title' => "Интервальные\nповторения",
        'description' => 'Автоматическая система повторений по алгоритму SM-2 для эффективного запоминания информации',
        'href' => 'reviews.php',
    ],
    [
        'title' => "Статистика\nи прогресс",
        'description' => 'Отслеживание точности ответов, времени обучения и прогресса по каждой ментальной карте',
        'href' => 'statistics.php',
    ],
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MindFlow — ментальные карты с интервальными повторениями</title>
    <meta name="description" content="Веб-приложение для конспектирования с адаптивной системой интервальных повторений.">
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

           <a class="profile-link" href="<?= e($profileHref) ?>" aria-label="Профиль">
    <?php if ($isLoggedIn): ?>
        <?php if (!empty($userAvatar)): ?>
            <!-- Если аватарка есть в БД -->
            <img src="<?= e($userAvatar) ?>" alt="Аватар" class="profile-avatar-img">
        <?php else: ?>
            <!-- Если пользователь вошел, но фото еще не загрузил (заглушка) -->
            <div class="header-avatar-placeholder" style="width: 32px; height: 32px; background: #f1f5f9; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                <svg viewBox="0 0 24 24" width="18" height="18" stroke="#718096" stroke-width="2" fill="none"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <!-- Если не авторизован — иконка входа -->
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="login-icon" width="24" height="24">
            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
            <circle cx="12" cy="7" r="4"/>
        </svg>
    <?php endif; ?>
</a>
        </div>
    </header>

    <main>
        <section class="hero">
            <div class="container hero-grid">
                <div class="hero-content">
                    <h1>
                        <span>Создавайте ментальные</span>
                        <span>карты с интервальными</span>
                        <span>повторениями</span>
                    </h1>

                    <p>
                        MindFlow помогает визуализировать мысли, структурировать знания и запоминать 
                        информацию надолго с помощью научно обоснованного метода интервальных повторений.
                    </p>

                    <div class="hero-actions">
                        <a class="button primary" href="register.php">Начать бесплатно</a>
                        <a class="button secondary" href="more.php">Узнать больше</a>
                    </div>
                </div>

                <div class="hero-visual">
                    <img 
                        src="https://static.vecteezy.com/system/resources/previews/001/861/326/non_2x/online-education-concept-illustration-vector.jpg" 
                        alt="Иллюстрация платформы для обучения"
                        class="hero-image"
                        loading="lazy"
                    >
                </div>
            </div>
        </section>

        <section class="features" id="features">
            <div class="container">
                <h2>Возможности платформы</h2>

                <div class="feature-grid">
                    <?php foreach ($featureCards as $card): ?>
                        <article class="feature-card">
                            <h3><?= e($card['title']) ?></h3>
                            <p><?= e($card['description']) ?></p>
                            <a class="card-link" href="<?= e($card['href']) ?>">Открыть</a>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    </main>
</div>

<script src="assets/js/global-settings.js"></script>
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
</script>
</body>
</html>