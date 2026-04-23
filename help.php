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


$faqItems = [
    [
        'id' => 1,
        'category' => 'general',
        'question' => 'Что такое MindFlow?',
        'answer' => 'MindFlow — это веб-приложение для создания ментальных карт с интегрированной системой интервальных повторений.',
        'popular' => true,
    ],
    [
        'id' => 2,
        'category' => 'general',
        'question' => 'Как работает система интервальных повторений?',
        'answer' => 'Система основана на алгоритме SM-2. После каждого повторения вы оцениваете материал (Снова/Трудно/Хорошо/Легко).',
        'popular' => true,
    ],
    [
        'id' => 3,
        'category' => 'general',
        'question' => 'Это бесплатно?',
        'answer' => 'Да, базовый функционал MindFlow полностью бесплатен.',
        'popular' => true,
    ],
    [
        'id' => 4,
        'category' => 'account',
        'question' => 'Как зарегистрироваться?',
        'answer' => 'Нажмите кнопку "Начать бесплатно" на главной странице или перейдите на страницу регистрации.',
        'popular' => false,
    ],
    [
        'id' => 5,
        'category' => 'account',
        'question' => 'Как изменить данные профиля?',
        'answer' => 'Перейдите в Профиль и нажмите кнопку "Изменить информацию".',
        'popular' => false,
    ],
    [
        'id' => 6,
        'category' => 'maps',
        'question' => 'Как создать ментальную карту?',
        'answer' => 'Перейдите в Дашборд из профиля. Нажмите "Добавить узел" или выберите инструмент на панели.',
        'popular' => true,
    ],
    [
        'id' => 7,
        'category' => 'maps',
        'question' => 'Как добавить дочерний узел?',
        'answer' => 'Выберите родительский узел и нажмите Enter или кнопку "Дочерний".',
        'popular' => false,
    ],
    [
        'id' => 8,
        'category' => 'reviews',
        'question' => 'Как часто нужно повторять?',
        'answer' => 'Частота зависит от ваших оценок. Рекомендуется заниматься ежедневно.',
        'popular' => true,
    ],
];

$popularFaqs = array_filter($faqItems, fn($item) => $item['popular']);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Помощь — MindFlow</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/settings.css">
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
            <!-- Если аватарка есть в базе данных -->
            <img src="<?= e($userAvatar) ?>" alt="Аватар" class="profile-avatar-img">
        <?php else: ?>
            <!-- Заглушка, если пользователь вошел, но фото еще нет -->
            <div class="header-avatar-placeholder" style="width: 32px; height: 32px; background: #f1f5f9; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                <svg viewBox="0 0 24 24" width="18" height="18" stroke="#718096" stroke-width="2" fill="none">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                </svg>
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

    <main class="help-main">
        <div class="container">
            <section class="help-header">
                <h1>Центр помощи</h1>
                <p class="help-subtitle">Найдите ответы на часто задаваемые вопросы</p>
                
                <div class="help-search">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24" class="search-icon">
                        <circle cx="11" cy="11" r="8"/>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" class="help-search-input" id="faqSearch" placeholder="Поиск по вопросам..." autocomplete="off">
                </div>
            </section>

            <?php if (!empty($popularFaqs)): ?>
            <section class="popular-faqs">
                <h2>🔥 Популярные вопросы</h2>
                <div class="popular-faqs-grid">
                    <?php foreach (array_slice($popularFaqs, 0, 4) as $faq): ?>
                        <button type="button" class="popular-faq-item" data-faq-id="<?= $faq['id'] ?>">
                            <span class="popular-faq-question"><?= e($faq['question']) ?></span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                                <polyline points="9 18 15 12 9 6"/>
                            </svg>
                        </button>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <section class="faq-categories">
                <div class="category-tabs">
                    <button type="button" class="category-tab active" data-category="all">Все вопросы</button>
                    <button type="button" class="category-tab" data-category="general">Общие</button>
                    <button type="button" class="category-tab" data-category="account">Аккаунт</button>
                    <button type="button" class="category-tab" data-category="maps">Карты</button>
                    <button type="button" class="category-tab" data-category="reviews">Повторения</button>
                </div>

                <div class="faq-list" id="faqList">
                    <?php foreach ($faqItems as $faq): ?>
                        <div class="faq-item" data-category="<?= e($faq['category']) ?>" data-id="<?= $faq['id'] ?>">
                            <button type="button" class="faq-question" aria-expanded="false">
                                <span class="question-text"><?= e($faq['question']) ?></span>
                                <svg class="question-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                                    <polyline points="6 9 12 15 18 9"/>
                                </svg>
                            </button>
                            <div class="faq-answer">
                                <p><?= e($faq['answer']) ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="support-section">
                <div class="support-card">
                    <div class="support-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="40" height="40">
                            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                        </svg>
                    </div>
                    <h2>Не нашли ответ?</h2>
                    <p>Наша команда поддержки готова помочь вам</p>
                    <a href="mailto:support@mindflow.com" class="button primary">Написать в поддержку</a>
                </div>
            </section>
        </div>
    </main>
</div>

<script src="assets/js/help.js"></script>
<script src="assets/js/global-settings.js"></script>
</body>
</html>