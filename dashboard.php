<?php
declare(strict_types=1);

session_start();

// 1. Подключаем файл с БД
require_once 'db.php';

$isLoggedIn = isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;

if (!$isLoggedIn || !isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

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

// 3. Обработка загрузки карты по ID
$initialData = 'null';
$currentMapId = null;
$currentMapData = null;
$userId = null;
if ($isLoggedIn && isset($_SESSION['user_id'])) {
    $userId = (int)$_SESSION['user_id'];
}
if ($userId !== null && isset($_GET['map'])) {
    $mapId = (int)$_GET['map'];
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT id, title, category, description, content_json FROM maps WHERE id = ? AND user_id = ? AND COALESCE(status, 'active') <> 'deleted'");
    $stmt->execute([$mapId, $userId]);
    $map = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($map) {
        $initialData = $map['content_json'] ?: 'null';
        $currentMapId = $map['id'];
        $currentMapData = $map;
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Дашборд — MindFlow</title>
    <meta name="description" content="Создание ментальных карт">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/settings.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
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
                <a class="nav-link" href="index.php">Главная</a>
                <a class="nav-link is-active" href="dashboard.php">Дашборд</a>
                <a class="nav-link" href="reviews.php">Повторения</a>
                <a class="nav-link" href="statistics.php">Статистика</a>
                <a class="nav-link" href="profile.php">Профиль</a>
            </nav>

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

    <div class="nav-overlay"></div>

    <div class="editor-container">
        <!-- Панель инструментов слева -->
        <aside class="toolbar-side">
            <button class="tool-btn active" id="t-select" onclick="setMode('select')" title="Выделение">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M3 3l7.07 16.97 2.51-7.39 7.39-2.51L3 3z"/>
                    <path d="M13 13l6 6"/>
                </svg>
            </button>
            <button class="tool-btn" id="t-draw" onclick="setMode('draw')" title="Рисование">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M12 19l7-7 3 3-7 7-3-3z"/>
                    <path d="M18 13l-1.5-7.5L2 3l3 14.5L9 21l9-9z"/>
                    <path d="M2 3l7.586 7.586"/>
                    <circle cx="11" cy="11" r="2"/>
                </svg>
            </button>
            <button class="tool-btn" onclick="addText()" title="Текст">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M4 7V4h16v3"/>
                    <path d="M9 20h6"/>
                    <path d="M12 4v16"/>
                </svg>
            </button>
            <button class="tool-btn" onclick="addNote()" title="Заметка">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                    <polyline points="14,2 14,8 20,8"/>
                    <line x1="16" y1="13" x2="8" y2="13"/>
                    <line x1="16" y1="17" x2="8" y2="17"/>
                    <polyline points="10,9 9,9 8,9"/>
                </svg>
            </button>
            
            <div class="tool-sep"></div>
            
            <!-- Блок-схемы -->
            <div class="tool-btn-group">
                <button class="tool-btn dropdown-btn" onclick="toggleDropdown('flowchart-menu')" title="Блок-схемы">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="6" y="2" width="12" height="5" rx="1"/>
                        <line x1="12" y1="12" x2="12" y2="7"/>
                        <rect x="6" y="12" width="12" height="5" rx="1"/>
                        <line x1="12" y1="17" x2="12" y2="22"/>
                        <line x1="10" y1="20" x2="14" y2="20"/>
                    </svg>
                </button>
                <div class="dropdown-menu" id="flowchart-menu">
                    <button type="button" onclick="addFlowNode('process')">Процесс</button>
                    <button type="button" onclick="addFlowNode('decision')">Условие</button>
                    <button type="button" onclick="addFlowNode('terminator')">Начало/Конец</button>
                    <button type="button" onclick="addFlowNode('data')">Данные</button>
                </div>
            </div>
            
            <div class="tool-btn-group">
                <button class="tool-btn dropdown-btn" onclick="toggleDropdown('templates-menu')" title="Шаблоны">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="2" y="3" width="20" height="18" rx="1"/>
                        <line x1="2" y1="9" x2="22" y2="9"/>
                        <line x1="2" y1="12" x2="22" y2="12"/>
                        <rect x="4" y="4" width="5" height="4" fill="currentColor" opacity="0.3"/>
                    </svg>
                </button>
                <div class="dropdown-menu" id="templates-menu">
                    <button type="button" onclick="loadTemplate('swot')">SWOT-анализ</button>
                    <button type="button" onclick="loadTemplate('mindmap')">Ментальная карта</button>
                    <button type="button" onclick="loadTemplate('flowchart')">Блок-схема</button>
                </div>
            </div>
            
            <div class="tool-sep"></div>
            <div class="tool-btn-group">
                <button class="tool-btn dropdown-btn" onclick="toggleDropdown('shapes-menu')" title="Фигуры">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="7" height="7" rx="1"/>
                        <circle cx="17" cy="7.5" r="3.5"/>
                        <polygon points="11,17 15,11 19,17"/>
                    </svg>
                </button>
                <div class="dropdown-menu" id="shapes-menu">
                    <button type="button" onclick="addShape('rect')" title="Квадрат">
                        <svg width="70" height="28" viewBox="0 0 70 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <rect x="2" y="6" width="24" height="16" stroke="currentColor" stroke-width="2"/>
                        </svg>
                    </button>
                    <button type="button" onclick="addShape('circle')" title="Круг">
                        <svg width="70" height="28" viewBox="0 0 70 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <circle cx="14" cy="14" r="10" stroke="currentColor" stroke-width="2"/>
                        </svg>
                    </button>
                    <button type="button" onclick="addShape('ellipse')" title="Овал">
                        <svg width="70" height="28" viewBox="0 0 70 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <ellipse cx="14" cy="14" rx="12" ry="8" stroke="currentColor" stroke-width="2"/>
                        </svg>
                    </button>
                    <button type="button" onclick="addShape('triangle')" title="Треугольник">
                        <svg width="70" height="28" viewBox="0 0 70 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M2 22L14 6L26 22H2Z" stroke="currentColor" stroke-width="2"/>
                        </svg>
                    </button>
                    <button type="button" onclick="addShape('diamond')" title="Ромб">
                        <svg width="70" height="28" viewBox="0 0 70 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M14 6L26 14L14 22L2 14L14 6Z" stroke="currentColor" stroke-width="2"/>
                        </svg>
                    </button>
                    <button type="button" onclick="addShape('rounded')" title="Скруглённый">
                        <svg width="70" height="28" viewBox="0 0 70 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <rect x="2" y="6" width="24" height="16" rx="4" stroke="currentColor" stroke-width="2"/>
                        </svg>
                    </button>
                    <button type="button" onclick="addShape('hexagon')" title="Шестиугольник">
                        <svg width="70" height="28" viewBox="0 0 70 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M20 10L17 5L11 5L8 10L11 15L17 15Z" stroke="currentColor" stroke-width="2"/>
                        </svg>
                    </button>
                    <button type="button" onclick="addShape('star')" title="Звезда">
                        <svg width="70" height="28" viewBox="0 0 70 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M14 6L16 12L22 12L17 16L19 22L14 18L9 22L11 16L6 12L12 12L14 6Z" stroke="currentColor" stroke-width="2"/>
                        </svg>
                    </button>
                    <button type="button" onclick="addShape('pentagon')" title="Пятиугольник">
                        <svg width="70" height="28" viewBox="0 0 70 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M14 6L24 10L22 18L6 18L4 10L14 6Z" stroke="currentColor" stroke-width="2"/>
                        </svg>
                    </button>
                    <button type="button" onclick="addShape('trapezoid')" title="Трапеция">
                        <svg width="70" height="28" viewBox="0 0 70 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M8 6L18 6L24 18L2 18Z" stroke="currentColor" stroke-width="2"/>
                        </svg>
                    </button>
                </div>
            </div>
            <div class="tool-btn-group">
                <button class="tool-btn dropdown-btn" onclick="toggleDropdown('arrows-menu')" title="Стрелки">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M5 12h14"/>
                        <path d="M12 5l7 7-7 7"/>
                    </svg>
                </button>
                <div class="dropdown-menu" id="arrows-menu">
                    <button type="button" onclick="setCurrentArrowStyle('solid')" title="Стрелка">
                        <svg width="70" height="18" viewBox="0 0 70 18" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M6 9H54" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                            <path d="M54 9L46 3M54 9L46 15" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                    </button>
                    <button type="button" onclick="setCurrentArrowStyle('dashed')" title="Пунктирная стрелка">
                        <svg width="70" height="18" viewBox="0 0 70 18" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M6 9H54" stroke="currentColor" stroke-width="2" stroke-dasharray="6 4" stroke-linecap="round"/>
                            <path d="M54 9L46 3M54 9L46 15" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                    </button>
                    <button type="button" onclick="setCurrentArrowStyle('line')" title="Обычная линия">
                        <svg width="70" height="18" viewBox="0 0 70 18" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M6 9H54" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                    </button>
                    <button type="button" onclick="setCurrentArrowStyle('dashed-line')" title="Пунктирная линия">
                        <svg width="70" height="18" viewBox="0 0 70 18" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M6 9H54" stroke="currentColor" stroke-width="2" stroke-dasharray="6 4" stroke-linecap="round"/>
                        </svg>
                    </button>
                    <button type="button" onclick="setCurrentArrowStyle('double')" title="Двойная стрелка">
                        <svg width="70" height="18" viewBox="0 0 70 18" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M6 7H54" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                            <path d="M6 11H54" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                            <path d="M54 9L46 3M54 9L46 15" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                    </button>
                </div>
            </div>
            
            <div class="tool-sep"></div>
            
            <button class="tool-btn" onclick="document.getElementById('imgInput').click()" title="Фото">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                    <circle cx="9" cy="9" r="2"/>
                    <path d="M21 15l-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>
                </svg>
            </button>
            <input type="file" id="imgInput" hidden onchange="uploadImage(this)">
            
            <button class="tool-btn" onclick="toggleGrid()" title="Сетка" id="grid-btn">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="3" y1="3" x2="21" y2="3"/>
                    <line x1="3" y1="9" x2="21" y2="9"/>
                    <line x1="3" y1="15" x2="21" y2="15"/>
                    <line x1="3" y1="21" x2="21" y2="21"/>
                    <line x1="3" y1="3" x2="3" y2="21"/>
                    <line x1="9" y1="3" x2="9" y2="21"/>
                    <line x1="15" y1="3" x2="15" y2="21"/>
                    <line x1="21" y1="3" x2="21" y2="21"/>
                </svg>
            </button>
            
            <div class="tool-sep"></div>
            
            <div class="tool-bottom">
                <button class="tool-btn" onclick="saveDashboard()" title="Сохранить">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
                        <polyline points="17 21 17 13 7 13 7 21"/>
                        <polyline points="7 3 7 8 15 8"/>
                    </svg>
                </button>
                <button class="tool-btn danger" onclick="clearCanvas()" title="Очистить">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M3 6h18"/>
                        <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                        <line x1="10" y1="11" x2="10" y2="17"/>
                        <line x1="14" y1="11" x2="14" y2="17"/>
                    </svg>
                </button>
            </div>
        </aside>

        <main class="canvas-area">
            <!-- Панель настроек объекта (сверху) -->
            <div id="controls" class="floating-controls">
                <div class="control-group" id="color-fill-row">
                    <div class="sub-control-group">
                        <label>Обводка</label>
                        <input type="color" id="color-picker" value="#4a90e2" onchange="applyColor(this.value)">
                    </div>
                    <div class="sub-control-group" id="fill-color-control" style="display:none">
                        <label>Заливка</label>
                        <input type="color" id="fill-color-picker" value="#ffffff" onchange="applyFillColor(this.value)">
                    </div>
                </div>
                <div class="control-group" id="arrow-thickness-control" style="display:none">
                    <label>Толщина стрелки</label>
                    <select id="arrow-thickness" onchange="applyArrowThickness(this.value)">
                        <option value="1">Тонкая (1px)</option>
                        <option value="2" selected>Средняя (2px)</option>
                        <option value="3">Толстая (3px)</option>
                        <option value="4">Очень толстая (4px)</option>
                    </select>
                </div>
                <div class="control-sep"></div>
                <div class="control-group" id="font-control" style="display:none">
                    <label>Шрифт</label>
                    <div class="font-control-row">
                        <select id="font-family" onchange="applyFontFamily(this.value)">
                            <option value="Arial">Arial</option>
                            <option value="Times New Roman">Times New Roman</option>
                            <option value="Courier New">Courier New</option>
                            <option value="Georgia">Georgia</option>
                            <option value="Verdana">Verdana</option>
                        </select>
                        <input type="number" id="font-size" min="8" max="120" value="20" onchange="applyFontSize(this.value)" oninput="applyFontSize(this.value); resizeFontSizeInput(this);" placeholder="px">
                    </div>
                </div>
                <div class="control-group" id="text-format-control" style="display:none">
                    <label>Формат</label>
                    <div class="text-format-buttons">
                        <button class="format-btn" id="bold-btn" onclick="toggleBold()" title="Жирный">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M6 4h8a4 4 0 0 1 4 4 4 4 0 0 1-4 4H6z"/>
                                <path d="M6 12h9a4 4 0 0 1 4 4 4 4 0 0 1-4 4H6z"/>
                            </svg>
                        </button>
                        <button class="format-btn" id="italic-btn" onclick="toggleItalic()" title="Курсив">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2">
                                <line x1="19" y1="4" x2="10" y2="4"/>
                                <line x1="14" y1="20" x2="5" y2="20"/>
                                <line x1="15" y1="4" x2="9" y2="20"/>
                            </svg>
                        </button>
                        <button class="format-btn" id="underline-btn" onclick="toggleUnderline()" title="Подчеркивание">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M6 3v7a6 6 0 0 0 6 6 6 6 0 0 0 6-6V3"/>
                                <line x1="4" y1="21" x2="20" y2="21"/>
                            </svg>
                        </button>
                    </div>
                </div>
                <div class="control-sep"></div>
                <button class="btn-min" onclick="downloadPNG()">PNG</button>
                <button class="btn-min" onclick="downloadPDF()">PDF</button>
                <div class="export-sep"></div>
                <div class="undo-redo-controls">
                    <button class="undo-redo-btn" onclick="undoAction()" id="undo-btn" disabled title="Отменить (Ctrl+X)">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M7 7l-4 4 4 4" />
                            <path d="M3 11h12c2.209 0 4 1.791 4 4s-1.791 4-4 4H10" />
                        </svg>
                    </button>
                    <button class="undo-redo-btn" onclick="redoAction()" id="redo-btn" disabled title="Вернуть (Ctrl+Y)">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M17 7l4 4-4 4" />
                            <path d="M21 11H9c-2.209 0-4 1.791-4 4s1.791 4 4 4h7" />
                        </svg>
                    </button>
                </div>
                <button class="btn-min danger" id="delete-btn" onclick="deleteSelected()" style="display:none" title="Удалить (Delete)">Delete</button>
            </div>

            <div id="wrapper" class="canvas-wrapper">
                <div class="grid-overlay"></div>
                <canvas id="c"></canvas>
            </div>
        </main>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/fabric.js/5.3.1/fabric.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script>
        window.initialData = <?php echo $initialData; ?>;
        window.currentMapId = <?= $currentMapId ?? 'null' ?>;
        window.currentMapData = <?= json_encode($currentMapData, JSON_UNESCAPED_UNICODE) ?>;
    </script>
    <script src="assets/js/global-settings.js"></script>
    <script src="assets/js/dashboard.js"></script>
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

<!-- Модальное окно для сохранения карты -->
<div id="save-modal" class="modal" style="display: none;">
    <div class="modal-content">
        <h2>Сохранить карту</h2>
        <form id="save-form">
            <div class="form-group">
                <label for="map-title">Название карты</label>
                <input type="text" id="map-title">
            </div>
            <div class="form-group">
                <label for="map-category">Категория</label>
                <select id="map-category" required>
                    <option value="" disabled selected>Выберите категорию</option>
                    <option value="Образование">Образование</option>
                    <option value="Работа">Работа</option>
                    <option value="Планирование">Планирование</option>
                    <option value="Личное">Личное</option>
                    <option value="Другое">Другое</option>
                </select>
            </div>
            <div class="form-group">
                <label>Обложка карты</label>
                <div class="cover-options">
                    <label id="cover-keep-label"><input type="radio" id="cover-keep" name="coverOption" value="keep"> Оставить текущую обложку</label>
                    <label><input type="radio" id="cover-screenshot" name="coverOption" value="screenshot"> Текущее состояние карты</label>
                    <label><input type="radio" id="cover-default" name="coverOption" value="default"> Стандартная обложка</label>
                </div>
            </div>
            <div class="form-group">
                <label for="map-description">Описание</label>
                <textarea id="map-description" rows="3" placeholder="Краткое описание карты"></textarea>
            </div>
            <div class="modal-actions">
                <button type="button" onclick="closeModal()">Отмена</button>
                <button type="submit" class="primary">Сохранить</button>
            </div>
        </form>
    </div>
</div>