<?php
declare(strict_types=1);

session_start();

require_once 'db.php';

// Проверка авторизации
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || !isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];
$pdo = getDBConnection();

$message = $_SESSION['message'] ?? '';
$msg_type = $_SESSION['msg_type'] ?? 'success';
unset($_SESSION['message'], $_SESSION['msg_type']);

// Получаем текущие данные из БД
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$dbUser = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$dbUser) {
    session_destroy();
    header('Location: login.php');
    exit;
}

// ==========================================
// ОБРАБОТКА ФОРМЫ СОХРАНЕНИЯ
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $newName = trim($_POST['full_name'] ?? '');
    $newInfo = trim($_POST['info'] ?? ''); 
    $newEmail = trim($_POST['email'] ?? '');
    
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['new_password_confirm'] ?? '';

    $updateSuccess = false;
    $errorMsg = '';

    // Текущий аватар из БД
    $avatarPath = $dbUser['avatar'];

    // --- ЛОГИКА ЗАГРУЗКИ АВАТАРА ---
    // Проверяем, был ли выбран файл и нет ли системных ошибок (UPLOAD_ERR_NO_FILE = 4 - файл не выбран)
    if (isset($_FILES['avatar_file']) && $_FILES['avatar_file']['error'] !== UPLOAD_ERR_NO_FILE) {
        
        $fileError = $_FILES['avatar_file']['error'];
        
        if ($fileError === UPLOAD_ERR_OK) {
            $fileTmpPath = $_FILES['avatar_file']['tmp_name'];
            $fileName = $_FILES['avatar_file']['name'];
            $fileSize = $_FILES['avatar_file']['size'];
            $fileType = mime_content_type($fileTmpPath);
            
            $allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
            
            if (!in_array($fileType, $allowedTypes)) {
                $errorMsg = "Ошибка: Разрешены только изображения (JPG, PNG, WEBP, GIF).";
            } elseif ($fileSize > 5 * 1024 * 1024) {
                $errorMsg = "Ошибка: Размер файла превышает 5МБ.";
            } else {
                // Используем абсолютный путь для создания папки на сервере
                $uploadDirAbsolute = __DIR__ . '/uploads/avatars/';
                $uploadDirRelative = 'uploads/avatars/'; // Это запишем в БД
                
                // Создаем папку, если её нет
                if (!is_dir($uploadDirAbsolute)) {
                    if (!mkdir($uploadDirAbsolute, 0777, true)) {
                        $errorMsg = "Ошибка сервера: Не удалось создать папку для загрузки.";
                    }
                }
                
                if (empty($errorMsg)) {
                    $fileExtension = pathinfo($fileName, PATHINFO_EXTENSION);
                    $newFileName = 'user_' . $userId . '_' . time() . '.' . $fileExtension;
                    $destPathAbsolute = $uploadDirAbsolute . $newFileName;
                    $destPathRelative = $uploadDirRelative . $newFileName;
                    
                    if (move_uploaded_file($fileTmpPath, $destPathAbsolute)) {
                        // Если был старый файл (и это не дефолтная картинка), удаляем его с диска
                        if ($avatarPath && file_exists(__DIR__ . '/' . $avatarPath) && strpos($avatarPath, 'http') === false) {
                            unlink(__DIR__ . '/' . $avatarPath);
                        }
                        $avatarPath = $destPathRelative; // Сохраняем новый относительный путь
                    } else {
                        $errorMsg = "Ошибка сервера: Не удалось сохранить файл. Проверьте права на запись.";
                    }
                }
            }
        } else {
            // Распознаем код ошибки PHP
            $errorMsg = "Произошла ошибка при загрузке файла (Код: $fileError). Возможно, файл слишком велик.";
        }
    }

    // Обновляем текстовые данные
    if (empty($errorMsg)) {
        if (!empty($newName) && filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $updateSql = "UPDATE users SET name = ?, info = ?, email = ?, avatar = ? WHERE id = ?";
            $stmt = $pdo->prepare($updateSql);
            $stmt->execute([$newName, $newInfo, $newEmail, $avatarPath, $userId]);
            
            $_SESSION['user_name'] = $newName;
            $_SESSION['user_email'] = $newEmail;
            $updateSuccess = true;
        } else {
            $errorMsg = "Ошибка: Имя и Email обязательны и должны быть корректными.";
        }
    }

    // Обновляем пароль (если нужно)
    if (!empty($newPassword) && empty($errorMsg)) {
        if (password_verify($currentPassword, (string)$dbUser['password_hash'])) {
            if ($newPassword === $confirmPassword && strlen($newPassword) >= 6) {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $passStmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                $passStmt->execute([$newHash, $userId]);
                $updateSuccess = true;
            } else {
                $errorMsg = "Ошибка: Новые пароли не совпадают или длина меньше 6 символов.";
            }
        } else {
            $errorMsg = "Ошибка: Старый пароль введен неверно.";
        }
    }

    if ($errorMsg) {
        $_SESSION['message'] = $errorMsg;
        $_SESSION['msg_type'] = 'error';
    } elseif ($updateSuccess) {
        $_SESSION['message'] = "Профиль успешно обновлен!";
        $_SESSION['msg_type'] = 'success';
    }
    header("Location: profile.php");
    exit;
}

// Данные пользователя для вывода
$user = [
    'full_name'     => $dbUser['name'],
    'motto'         => $dbUser['info'] ?: 'Расскажите о себе...',
    'email'         => $dbUser['email'],
    'avatar'        => $dbUser['avatar'],
    'registered_at' => $dbUser['register_date'], 
];

function e(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Получаем реальную статистику
try {
    // Общее количество карт
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM maps WHERE user_id = ? AND status = \'active\'');
    $stmt->execute([$userId]);
    $totalMaps = (int)$stmt->fetchColumn();

    // Средняя точность
    $stmt = $pdo->prepare('
        SELECT COALESCE(AVG((CAST(t.last_result_json::json -> \'score\' ->> \'correct\' AS FLOAT) / NULLIF(CAST(t.last_result_json::json -> \'score\' ->> \'total\' AS FLOAT), 0)) * 100), 0) as avg_accuracy
        FROM tests t
        JOIN maps m ON t.map_id = m.id
        WHERE m.user_id = ?
    ');
    $stmt->execute([$userId]);
    $avgAccuracy = round((float)$stmt->fetchColumn(), 1);

    // Общее количество тестов
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM tests t JOIN maps m ON t.map_id = m.id WHERE m.user_id = ?');
    $stmt->execute([$userId]);
    $totalTests = (int)$stmt->fetchColumn();

    // Дней в приложении
    $registerDate = new DateTime($dbUser['register_date']);
    $now = new DateTime();
    $daysInApp = $registerDate->diff($now)->days;

    $profileStats = [
        ['value' => $totalMaps, 'label' => 'карт создано'],
        ['value' => $avgAccuracy . '%', 'label' => 'средняя точность'],
        ['value' => $totalTests, 'label' => 'тестов пройдено'],
        ['value' => $daysInApp, 'label' => 'дней в приложении'],
    ];
} catch (Exception $e) {
    // Fallback на демо-данные
    $profileStats = [
        ['value' => '7', 'label' => 'карт создано'],
        ['value' => '87%', 'label' => 'средняя точность'],
        ['value' => '42', 'label' => 'тестов пройдено'],
        ['value' => '76', 'label' => 'дней в приложении'],
    ];
}

// Получаем последнюю активность
try {
    $lastActivity = [];

    // Последние тесты
    $stmt = $pdo->prepare('
        SELECT m.title, t.updated_at, \'test\' as type
        FROM tests t
        JOIN maps m ON t.map_id = m.id
        WHERE m.user_id = ?
        ORDER BY t.updated_at DESC
        LIMIT 3
    ');
    $stmt->execute([$userId]);
    $recentTests = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($recentTests as $test) {
        $timeAgo = getTimeAgo($test['updated_at']);
        $lastActivity[] = [
            'text' => 'Пройден тест по "' . $test['title'] . '"',
            'time' => $timeAgo
        ];
    }

    // Последние созданные карты
    $stmt = $pdo->prepare('
        SELECT title, created_at
        FROM maps
        WHERE user_id = ? AND status = \'active\'
        ORDER BY created_at DESC
        LIMIT 2
    ');
    $stmt->execute([$userId]);
    $recentMaps = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($recentMaps as $map) {
        $timeAgo = getTimeAgo($map['created_at']);
        $lastActivity[] = [
            'text' => 'Создана карта "' . $map['title'] . '"',
            'time' => $timeAgo
        ];
    }

    // Сортируем по времени и берем топ 3
    usort($lastActivity, function($a, $b) {
        return strtotime($b['time']) <=> strtotime($a['time']);
    });
    $lastActivity = array_slice($lastActivity, 0, 3);

    if (empty($lastActivity)) {
        $lastActivity = [
            ['text' => 'Активность отсутствует', 'time' => '—'],
        ];
    }
} catch (Exception $e) {
    // Fallback
    $lastActivity = [
        ['text' => 'Пройден тест по ООП', 'time' => '1 час назад'],
        ['text' => 'Создана новая карта "Математический анализ"', 'time' => 'вчера'],
        ['text' => 'Завершена сессия повторений', 'time' => '2 дня назад'],
    ];
}

function getTimeAgo($dateString) {
    $date = new DateTime($dateString);
    $now = new DateTime();
    $diff = $now->diff($date);

    if ($diff->days == 0) {
        if ($diff->h > 0) {
            return $diff->h . ' час' . ($diff->h > 1 ? 'ов' : '') . ' назад';
        } elseif ($diff->i > 0) {
            return $diff->i . ' минут' . ($diff->i > 1 ? '' : 'у') . ' назад';
        } else {
            return 'только что';
        }
    } elseif ($diff->days == 1) {
        return 'вчера';
    } elseif ($diff->days < 7) {
        return $diff->days . ' дня назад';
    } else {
        return $date->format('d.m.Y');
    }
}

$menuItems = [
    ['label' => 'Главная',    'href' => 'index.php',      'active' => false, 'dot' => false],
    ['label' => 'Дашборд',    'href' => 'dashboard.php',  'active' => false, 'dot' => false],
    ['label' => 'Повторения', 'href' => 'reviews.php',    'active' => false, 'dot' => false],
    ['label' => 'Статистика', 'href' => 'statistics.php', 'active' => false, 'dot' => false],
    ['label' => 'Профиль',    'href' => 'profile.php',    'active' => true,  'dot' => false],
];
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Профиль — MindFlow</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/settings.css">
    <link rel="stylesheet" href="assets/css/profile.css">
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
                    <?php
                    $classes = ['nav-link'];
                    if ($item['active']) $classes[] = 'is-active';
                    if ($item['dot']) $classes[] = 'has-dot';
                    ?>
                    <a class="<?= e(implode(' ', $classes)) ?>" href="<?= e($item['href']) ?>">
                        <?= e($item['label']) ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="nav-overlay"></div>

            <a class="profile-link" href="profile.php">
                <?php if (!empty($user['avatar'])): ?>
                    <img src="<?= e($user['avatar']) ?>" alt="Аватар" class="profile-avatar-img">
                <?php else: ?>
                    <div class="header-avatar-placeholder">
                        <svg viewBox="0 0 24 24" width="20" height="20" stroke="#718096" stroke-width="2" fill="none"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    </div>
                <?php endif; ?>
            </a>
        </div>
    </header>

    <main class="profile-main">
        <div class="container">

            <?php if ($message): ?>
                <div class="alert-message <?= $msg_type === 'success' ? 'success' : 'error' ?>">
                    <?= e($message) ?>
                </div>
            <?php endif; ?>

            <section class="profile-head">
                <div class="profile-head-inner">
                    <div class="profile-avatar-xl">
                        <?php if (!empty($user['avatar'])): ?>
                            <img src="<?= e($user['avatar']) ?>" alt="Аватар" class="profile-avatar-xl-img">
                        <?php else: ?>
                            <div class="avatar-placeholder">
                                <svg viewBox="0 0 24 24" width="48" height="48" stroke="currentColor" stroke-width="1.5" fill="none"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="profile-info">
                        <div class="profile-name-row">
                            <h1 class="profile-name"><?= e($user['full_name']) ?></h1>
                            <div class="profile-registered">
                                На сайте с <?= e(date('d.m.Y', strtotime((string)$user['registered_at']))) ?>
                            </div>
                        </div>
                        <div class="profile-motto"><?= e($user['motto']) ?></div>
                        <div class="profile-email"><?= e($user['email']) ?></div>
                        <button class="button primary profile-edit-btn" type="button" data-open-modal="editProfile">
                            Редактировать профиль
                        </button>
                    </div>
                </div>
            </section>

            <div class="profile-layout">
              
                <aside class="profile-sidebar" aria-label="Меню">
                    <div class="profile-sidebar-section">
                        <div class="profile-sidebar-title">Основные</div>
                        <a class="profile-sidebar-link" href="dashboard.php">Дашборд</a>
                        <a class="profile-sidebar-link" href="my-cards.php">Мои карты</a>
                        <a class="profile-sidebar-link" href="reviews.php">Повторения</a>
                        <a class="profile-sidebar-link" href="statistics.php">Статистика</a>
                        <a class="profile-sidebar-link" href="cart.php">Корзина</a>
                    </div>

                    <div class="profile-sidebar-section">
                        <div class="profile-sidebar-title">Настройки</div>
                        <a class="profile-sidebar-link" href="settings.php">Настройки</a>
                        <a class="profile-sidebar-link" href="help.php">Помощь</a>
                    </div>

                    <a class="profile-logout profile-logout-spaced" href="logout.php">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                            <polyline points="16 17 21 12 16 7"/>
                            <line x1="21" y1="12" x2="9" y2="12"/>
                        </svg>
                        Выйти
                    </a>
                </aside>

                <!-- ПОЛНОЦЕННЫЙ КОНТЕНТ (статистика и активность) -->
                <section class="profile-content">
                    <div class="profile-card">
                        <h2 class="profile-section-title">Статистика</h2>
                        <div class="profile-stats-grid">
                            <?php foreach ($profileStats as $s): ?>
                                <div class="profile-stat-card">
                                    <div class="profile-stat-value"><?= e($s['value']) ?></div>
                                    <div class="profile-stat-label"><?= e($s['label']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="profile-card">
                        <h2 class="profile-section-title">Последняя активность</h2>
                        <div class="profile-activity">
                            <?php foreach ($lastActivity as $a): ?>
                                <div class="activity-item">
                                    <div class="activity-text"><?= e($a['text']) ?></div>
                                    <div class="activity-time"><?= e($a['time']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </main>
</div>

<!-- Модальное окно редактирования профиля -->
<div class="modal-overlay" id="editProfile" aria-hidden="true">
    <div class="modal-content" role="dialog">
        <div class="modal-header">
            <h2>Редактирование профиля</h2>
            <button type="button" class="modal-close" data-close-modal>×</button>
        </div>

        <form class="modal-form" method="POST" action="" enctype="multipart/form-data">
            <input type="hidden" name="update_profile" value="1">

            <!-- Загрузка аватара -->
            <div class="avatar-upload-wrapper" onclick="document.getElementById('avatarInput').click()" title="Нажмите, чтобы загрузить фото">
                <?php if (!empty($user['avatar'])): ?>
                    <img src="<?= e($user['avatar']) ?>" id="avatarPreview">
                <?php else: ?>
                    <div class="avatar-placeholder" id="avatarPreviewContainer">
                        <svg viewBox="0 0 24 24" width="40" height="40" stroke="currentColor" stroke-width="1.5" fill="none"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    </div>
                    <img src="" id="avatarPreview" style="display: none;">
                <?php endif; ?>
                <div class="avatar-upload-overlay">Загрузить<br>фото</div>
            </div>
            
            <input type="file" name="avatar_file" id="avatarInput" class="hidden-file-input" accept="image/png, image/jpeg, image/webp, image/gif">

            <div class="form-group">
                <label class="form-label">ФИО</label>
                <input class="form-input" name="full_name" value="<?= e($user['full_name']) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label">Мой девиз</label>
                <input class="form-input" name="info" value="<?= e($user['motto'] === 'Расскажите о себе...' ? '' : $user['motto']) ?>">
            </div>

            <div class="form-group">
                <label class="form-label">Email</label>
                <input class="form-input" name="email" value="<?= e($user['email']) ?>" type="email" required>
            </div>

            <div class="modal-section-title">Смена пароля (оставьте пустым, если не меняете)</div>

            <div class="form-group">
                <label class="form-label">Старый пароль</label>
                <input class="form-input" name="current_password" type="password">
            </div>

            <div class="form-group">
                <label class="form-label">Новый пароль</label>
                <input class="form-input" name="new_password" type="password">
            </div>

            <div class="form-group">
                <label class="form-label">Повторите пароль</label>
                <input class="form-input" name="new_password_confirm" type="password">
            </div>

            <div class="modal-actions">
                <button type="button" class="button secondary" data-close-modal>Отмена</button>
                <button type="submit" class="button primary">Сохранить</button>
            </div>
        </form>
    </div>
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
</script>
<script src="assets/js/profile.js"></script>

</body>
</html>