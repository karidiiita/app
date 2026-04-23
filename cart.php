<?php
declare(strict_types=1);

session_start();

// 1. Подключаем файл с БД
require_once 'db.php';

$isLoggedIn = isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;

// 2. Получаем актуальный аватар из БД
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

$menuItems = [
    ['label' => 'Главная',    'href' => 'index.php',       'active' => false],
    ['label' => 'Дашборд',    'href' => 'dashboard.php',   'active' => false],
    ['label' => 'Повторения', 'href' => 'reviews.php',     'active' => false],
    ['label' => 'Статистика', 'href' => 'statistics.php',  'active' => false],
    ['label' => 'Профиль',    'href' => $isLoggedIn ? 'profile.php' : 'login.php', 'active' => false],
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Корзина — MindFlow</title>
    <meta name="description" content="Удалённые ментальные карты">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/settings.css">
    <link rel="stylesheet" href="assets/css/cart.css">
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

            <a class="profile-link" href="<?= e($isLoggedIn ? 'profile.php' : 'login.php') ?>" aria-label="Профиль">
    <?php if ($isLoggedIn): ?>
        <?php if (!empty($userAvatar)): ?>
            <!-- Аватарка из базы данных -->
            <img src="<?= e($userAvatar) ?>" alt="Аватар" class="profile-avatar-img">
        <?php else: ?>
            <!-- Заглушка, если фото не загружено -->
            <div class="header-avatar-placeholder" style="width: 32px; height: 32px; background: #f1f5f9; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                <svg viewBox="0 0 24 24" width="18" height="18" stroke="#718096" stroke-width="2" fill="none">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                </svg>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <!-- Иконка входа, если не авторизован -->
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="login-icon" width="24" height="24">
            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
            <circle cx="12" cy="7" r="4"/>
        </svg>
    <?php endif; ?>
</a>
        </div>
    </header>

    <main class="cart-main">
        <div class="container">
            <section class="cart-header">
                <h1>Корзина</h1>
                <p class="cart-subtitle">Удалённые карты хранятся 30 дней перед окончательным удалением</p>
            </section>

            <div class="cart-info-banner" id="cartInfoBanner">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                    <circle cx="12" cy="12" r="10"/>
                    <line x1="12" y1="16" x2="12" y2="12"/>
                    <line x1="12" y1="8" x2="12.01" y2="8"/>
                </svg>
                <span>Карты в корзине будут автоматически удалены через 30 дней</span>
            </div>

            <div class="cart-content">
                <!-- Список удалённых карт -->
                <section class="cart-items" id="cartItems">
                    <!-- Карты будут добавлены через JS -->
                </section>

                <!-- Пустая корзина -->
                <section class="cart-empty" id="cartEmpty" style="display: none;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="80" height="80" class="cart-empty-icon">
                        <polyline points="3 6 5 6 21 6"/>
                        <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                    </svg>
                    <h2>Корзина пуста</h2>
                    <p>Удалённые карты появятся здесь</p>
                    <a href="my-cards.php" class="button primary">Перейти к картам</a>
                </section>

                <!-- Итого -->
                <aside class="cart-summary" id="cartSummary">
                    <div class="summary-card">
                        <h3>Информация</h3>
                        
                        <div class="summary-row">
                            <span>Всего карт</span>
                            <span id="summaryCount">0</span>
                        </div>
                        
                        <div class="summary-row">
                            <span>Дней до очистки</span>
                            <span id="summaryDays">30</span>
                        </div>
                        
                        <div class="summary-divider"></div>

                        <button type="button" class="button secondary clear-cart-btn" id="clearCartBtn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18">
                                <polyline points="3 6 5 6 21 6"/>
                                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                            </svg>
                            Очистить корзину
                        </button>

                        <button type="button" class="button primary restore-all-btn" id="restoreAllBtn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18">
                                <polyline points="1 4 1 10 7 10"/>
                                <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>
                            </svg>
                            Восстановить все
                        </button>
                    </div>
                </aside>
            </div>
        </div>
    </main>
</div>

<script src="assets/js/global-settings.js"></script>
<script src="assets/js/cart.js"></script>
</body>
</html>