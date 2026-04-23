<?php
declare(strict_types=1);

session_start();

// Подключаем БД
require_once 'db.php';

// Если уже авторизован — redirect на профиль
if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    header('Location: profile.php');
    exit;
}

$error = null;

// Обработка формы входа
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = getDBConnection();

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        $error = 'Введите Email и пароль';
    } else {
        try {
            // Ищем пользователя по email
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // Проверяем существование пользователя и совпадение хеша
            if ($user && password_verify($password, $user['password_hash'])) {
                
                $_SESSION['logged_in'] = true;
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_email'] = $user['email'];
                
                header('Location: profile.php');
                exit;
            } else {
                $error = 'Неверный Email или пароль';
            }
        } catch (PDOException $e) {
            $error = 'Ошибка базы данных: ' . $e->getMessage();
        }
    }
}

function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Вход — MindFlow</title>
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
        </div>
    </header>

    <main class="auth-main">
        <div class="auth-container auth-container-centered">
            <div class="auth-card">
                
                <div class="auth-header">
                    <h1>Вход в аккаунт</h1>
                    <p>Введите свои данные для входа в систему</p>
                </div>

                <!-- Вывод ошибки -->
                <?php if ($error): ?>
                    <div style="color: #c53030; background: #fff5f5; border: 1px solid #feb2b2; padding: 12px; border-radius: 8px; margin-bottom: 20px; font-size: 0.95rem; text-align: center; display: flex; align-items: center; justify-content: center; gap: 8px;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" y1="8" x2="12" y2="12"/>
                            <line x1="12" y1="16" x2="12.01" y2="16"/>
                        </svg>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <!-- ФОРМА ВХОДА -->
                <form class="auth-form" action="" method="POST">
                    <div class="form-group">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" id="email" name="email" class="form-input" placeholder="name@example.com" required value="<?= e($_POST['email'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label for="password" class="form-label">Пароль</label>
                        <input type="password" id="password" name="password" class="form-input" placeholder="••••••••" required>
                    </div>

                    <div class="form-options">
                        <label class="checkbox-label">
                            <input type="checkbox" name="remember" class="checkbox-input">
                            <span>Запомнить меня</span>
                        </label>
                    </div>

                    <button type="submit" class="button primary auth-submit">Войти</button>
                </form>

                <p class="auth-footer" style="margin-top: 24px; text-align: center;">
                    Нет аккаунта? <a href="register.php" class="auth-link">Зарегистрироваться</a>
                </p>

            </div>
        </div>
    </main>
</div>
</body>
</html>