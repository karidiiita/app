<?php
declare(strict_types=1);

session_start();

// 1. Подключаем БД
require_once 'db.php';

$isLoggedIn = isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;

// 2. Получаем аватар из БД
$userAvatar = '';
if ($isLoggedIn && isset($_SESSION['user_id'])) {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $dbUser = $stmt->fetch(PDO::FETCH_ASSOC);
    $userAvatar = $dbUser['avatar'] ?? '';
}

function e(?string $value): string {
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
<!-- Убрали статические data-атрибуты, их будет ставить JS -->
<html lang="ru"> 
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Настройки — MindFlow</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/settings.css">
    <!-- КРИТИЧНО: Этот скрипт должен быть в head, чтобы тема не "мигала" при загрузке -->
    <script src="assets/js/global-settings.js"></script>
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

            <a class="profile-link" href="<?= e($isLoggedIn ? 'profile.php' : 'login.php') ?>">
                <?php if ($isLoggedIn): ?>
                    <?php if (!empty($userAvatar)): ?>
                        <img src="<?= e($userAvatar) ?>" alt="Аватар" class="profile-avatar-img">
                    <?php else: ?>
                        <div class="header-avatar-placeholder" style="width:32px; height:32px; background:#f1f5f9; border-radius:50%; display:flex; align-items:center; justify-content:center;">
                            <svg viewBox="0 0 24 24" width="18" height="18" stroke="#718096" stroke-width="2" fill="none"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="login-icon" width="24" height="24">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                    </svg>
                <?php endif; ?>
            </a>
        </div>
    </header>

    <main class="settings-main">
        <div class="container">
            <section class="settings-header">
                <h1>Настройки</h1>
                <p class="settings-subtitle">Настройте приложение под себя</p>
            </section>

            <div class="settings-grid">
                <!-- Внешний вид -->
                <section class="settings-section">
                    <div class="section-header">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24">
                            <circle cx="12" cy="12" r="3"/>
                            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
                        </svg>
                        <h2>Внешний вид</h2>
                    </div>

                    <div class="setting-item">
                        <div class="setting-info">
                            <label class="setting-label">Тема оформления</label>
                            <p class="setting-description">Выберите светлую, тёмную или системную тему</p>
                        </div>
                        <div class="setting-control theme-selector">
                            <button type="button" class="theme-btn active" data-theme="light" title="Светлая">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                                    <circle cx="12" cy="12" r="5"/>
                                    <line x1="12" y1="1" x2="12" y2="3"/>
                                    <line x1="12" y1="21" x2="12" y2="23"/>
                                    <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/>
                                    <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>
                                    <line x1="1" y1="12" x2="3" y2="12"/>
                                    <line x1="21" y1="12" x2="23" y2="12"/>
                                    <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/>
                                    <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>
                                </svg>
                            </button>
                            <button type="button" class="theme-btn" data-theme="dark" title="Тёмная">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
                                </svg>
                            </button>
                            <button type="button" class="theme-btn" data-theme="system" title="Системная">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                                    <rect x="2" y="3" width="20" height="14" rx="2" ry="2"/>
                                    <line x1="8" y1="21" x2="16" y2="21"/>
                                    <line x1="12" y1="17" x2="12" y2="21"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="setting-item">
                        <div class="setting-info">
                            <label class="setting-label">Размер кнопок</label>
                            <p class="setting-description">Выберите удобный размер элементов управления</p>
                        </div>
                        <div class="setting-control button-size-selector">
                            <button type="button" class="size-btn" data-size="small">Маленькие</button>
                            <button type="button" class="size-btn active" data-size="medium">Средние</button>
                            <button type="button" class="size-btn" data-size="large">Большие</button>
                        </div>
                    </div>

                    <div class="setting-item">
                        <div class="setting-info">
                            <label class="setting-label">Размер шрифта</label>
                            <p class="setting-description">Настройте размер текста для удобства чтения</p>
                        </div>
                        <div class="setting-control font-size-selector">
                            <button type="button" class="size-btn" data-font="small">A-</button>
                            <button type="button" class="size-btn active" data-font="medium">A</button>
                            <button type="button" class="size-btn" data-font="large">A+</button>
                        </div>
                    </div>
                </section>

                <!-- Уведомления -->
                <section class="settings-section">
                    <div class="section-header">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                        </svg>
                        <h2>Уведомления</h2>
                    </div>

                    <div class="setting-item">
                        <div class="setting-info">
                            <label class="setting-label">Уведомления о повторениях</label>
                            <p class="setting-description">Получать напоминания о предстоящих повторениях</p>
                        </div>
                        <div class="setting-control">
                            <label class="toggle-switch">
                                <input type="checkbox" id="notificationReviews" checked>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                    </div>

                    <div class="setting-item">
                        <div class="setting-info">
                            <label class="setting-label">Звуковые уведомления</label>
                            <p class="setting-description">Воспроизводить звук при завершении сессии</p>
                        </div>
                        <div class="setting-control">
                            <label class="toggle-switch">
                                <input type="checkbox" id="notificationSound">
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                    </div>

                    <div class="setting-item">
                        <div class="setting-info">
                            <label class="setting-label">Email уведомления</label>
                            <p class="setting-description">Получать уведомления на email</p>
                        </div>
                        <div class="setting-control">
                            <label class="toggle-switch">
                                <input type="checkbox" id="notificationEmail">
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                    </div>
                </section>

               
            </div>

            <!-- Сохранение -->
<!-- Подсказка -->
<section class="settings-hint">
    <p>✓ Настройки применяются автоматически при изменении</p>
</section>
        </div>
    </main>
</div>

<script src="assets/js/settings.js"></script>
<script src="assets/js/global-settings.js"></script>
</body>
</html>