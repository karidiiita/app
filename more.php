<?php
declare(strict_types=1);

session_start();

$isLoggedIn = isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$profileHref = $isLoggedIn ? 'profile.php' : 'login.php';

$menuItems = [
    ['label' => 'Главная',    'href' => 'index.php',      'active' => false, 'dot' => false],
    ['label' => 'Дашборд',    'href' => 'dashboard.php',  'active' => false, 'dot' => false],
    ['label' => 'Повторения', 'href' => 'reviews.php',    'active' => false, 'dot' => false],
    ['label' => 'Статистика', 'href' => 'statistics.php', 'active' => false, 'dot' => false],
    ['label' => 'Профиль',    'href' => $profileHref,     'active' => false, 'dot' => false],
];

$blocks = [
    [
        'title' => 'О проекте',
 'text'  => 'MindFlow — веб‑приложение для конспектирования в формате ментальных карт. Оно объединяет два подхода: структурирование знаний (через карту) и долговременное запоминание (через интервальные повторения). Цель — сделать учебный процесс более управляемым: быстрее находить нужное в конспекте и проще удерживать материал в памяти.',    ],
    [
        'title' => 'Ментальная карта как конспект',
        'text'  => 'Вместо линейного текста используется древовидная структура: тема → подтемы → узлы. Такой формат упрощает навигацию по материалу и быстрее восстанавливает контекст при повторении.',
        'list'  => [
            'узлы отражают ключевые понятия и факты',
            'связи показывают зависимости и логику темы',
            'допускаются краткие заметки и примеры',
        ],
    ],
    [
       'title' => 'Адаптивные интервальные повторения',
        'text'  => 'Интервальные повторения строятся на принципе “повторять вовремя”: материал предлагается тогда, когда он начинает забываться. При уверенном ответе интервал увеличивается, при ошибке — уменьшается. Благодаря адаптации сложные фрагменты повторяются чаще, а хорошо усвоенные — реже (ориентир — алгоритм SM‑2).',
    ],
   
    [
        'title' => 'Статистика и прогресс',
          'text'  => 'Прогресс отображается через показатели активности и качества повторений. Это помогает увидеть “узкие места”: какие темы требуют внимания и где возникает перегруз по количеству повторений.',
        'list'  => [
            'сколько материала запланировано на сегодня',
            'точность и динамика по времени',
            'проблемные темы и карты, где чаще возникают ошибки',
        ],
    ],
];
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>Подробнее — MindFlow</title>
    <meta name="description" content="Информация о MindFlow: ментальные карты, интервальные повторения и эргономика." />

    <link rel="stylesheet" href="assets/css/style.css" />
    <link rel="stylesheet" href="assets/css/settings.css" />
    <link rel="stylesheet" href="assets/css/more.css" />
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
                    <a class="<?= e(implode(' ', $classes)) ?>"
                       href="<?= e($item['href']) ?>"
                       <?= $item['active'] ? 'aria-current="page"' : '' ?>>
                        <?= e($item['label']) ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="nav-overlay"></div>

            <a class="profile-link" href="<?= e($profileHref) ?>" aria-label="Профиль">
                <?php if ($isLoggedIn): ?>
                    <img
                        src="https://img.freepik.com/free-photo/portrait-white-student-isolated-pink_176420-20087.jpg"
                        alt="Аватар"
                        class="profile-avatar-img"
                    >
                <?php else: ?>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="login-icon">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                        <circle cx="12" cy="7" r="4"/>
                    </svg>
                <?php endif; ?>
            </a>
        </div>
    </header>

    <main>
        <section class="more-top">
            <div class="container">
                <div class="more-wrap">
                    <div class="more-breadcrumbs">
                        <a class="more-crumb-link" href="index.php">Главная</a>
                        <span class="more-crumb-sep">/</span>
                        <span class="more-crumb-current">Подробнее</span>
                    </div>

                    <h1 class="more-title">Подробнее</h1>
                    <p class="more-lead">
                    Проект направлен на повышение эффективности самостоятельного обучения за счёт сочетания визуального конспектирования и адаптивного планирования повторений.
                </p>
                    <figure class="more-figure" aria-label="Пример ментальной карты">
    <div class="more-figure-frame">
        <svg class="mindmap-illustration" viewBox="0 0 920 360" role="img" aria-label="Схема ментальной карты">
            <!-- линии -->
            <g stroke="#252525" stroke-opacity="0.35" stroke-width="2" fill="none">
                <path d="M460 180 C 360 120, 290 105, 220 95" />
                <path d="M460 180 C 360 210, 290 230, 220 255" />
                <path d="M460 180 C 560 120, 630 105, 700 95" />
                <path d="M460 180 C 560 210, 630 230, 604 224" />
                <path d="M460 180 C 460 120, 460 95, 460 87" />
            </g>

            <!-- узлы -->
            <g font-family="Segoe UI, Tahoma, Geneva, Verdana, sans-serif">
                <!-- центральный узел -->
                <rect x="370" y="142" rx="18" ry="18" width="180" height="76"
                      fill="#fbfaf6" stroke="#252525" stroke-width="2"/>
                <text x="460" y="176" text-anchor="middle" font-size="18" font-weight="700" fill="#101010">
                    Тема
                </text>
                <text x="460" y="198" text-anchor="middle" font-size="13" fill="#525252">
                    “Краткий конспект”
                </text>

                <!-- верхний центральный -->
                <rect x="384" y="32" rx="16" ry="16" width="152" height="56"
                      fill="rgba(134,211,212,0.22)" stroke="#252525" stroke-width="2"/>
                <text x="460" y="65" text-anchor="middle" font-size="14" font-weight="600" fill="#101010">
                    Определения
                </text>

                <!-- левый верх -->
                <rect x="120" y="62" rx="16" ry="16" width="200" height="62"
                      fill="#fbfaf6" stroke="#252525" stroke-width="2"/>
                <text x="220" y="92" text-anchor="middle" font-size="14" font-weight="600" fill="#101010">
                    Термины
                </text>
                <text x="220" y="112" text-anchor="middle" font-size="13" fill="#525252">
                    ключевые понятия
                </text>

                <!-- левый низ -->
                <rect x="120" y="222" rx="16" ry="16" width="200" height="62"
                      fill="#fbfaf6" stroke="#252525" stroke-width="2"/>
                <text x="220" y="252" text-anchor="middle" font-size="14" font-weight="600" fill="#101010">
                    Примеры
                </text>
                <text x="220" y="272" text-anchor="middle" font-size="13" fill="#525252">
                    практические случаи
                </text>

                <!-- правый верх -->
                <rect x="600" y="62" rx="16" ry="16" width="200" height="62"
                      fill="#fbfaf6" stroke="#252525" stroke-width="2"/>
                <text x="700" y="92" text-anchor="middle" font-size="14" font-weight="600" fill="#101010">
                    Связи
                </text>
                <text x="700" y="112" text-anchor="middle" font-size="13" fill="#525252">
                    логика и причины
                </text>

                <!-- правый низ -->
                <rect x="600" y="222" rx="16" ry="16" width="200" height="62"
                      fill="rgba(134,211,212,0.18)" stroke="#252525" stroke-width="2"/>
                <text x="700" y="252" text-anchor="middle" font-size="14" font-weight="600" fill="#101010">
                    Формулы
                </text>
                <text x="700" y="272" text-anchor="middle" font-size="13" fill="#525252">
                    краткие правила
                </text>
            </g>
        </svg>
    </div>

    <figcaption class="more-figcaption">
        Пример создаваемого конспекта с помощью веб-приложения MindFlow.
    </figcaption>
</figure>
                </div>
            </div>
        </section>

        <section class="more-content">
            <div class="container">
                <div class="more-wrap">
                    <?php foreach ($blocks as $b): ?>
                        <article class="info-block">
                            <h2 class="info-title"><?= e($b['title']) ?></h2>
                            <p class="info-text"><?= e($b['text']) ?></p>

                            <?php if (!empty($b['list']) && is_array($b['list'])): ?>
                                <ul class="info-list">
                                    <?php foreach ($b['list'] as $li): ?>
                                        <li><?= e((string)$li) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    </main>
</div>

<script src="assets/js/global-settings.js"></script>
</body>
</html>