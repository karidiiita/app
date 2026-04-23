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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';
    $agree = isset($_POST['agree']);
    
    // Валидация данных
    if (empty($name) || empty($email) || empty($password)) {
        $error = 'Заполните все обязательные поля';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Введите корректный адрес электронной почты';
    } elseif ($password !== $passwordConfirm) {
        $error = 'Пароли не совпадают';
    } elseif (strlen($password) < 6) {
        $error = 'Пароль должен быть не менее 6 символов';
    } elseif (!$agree) {
        $error = 'Необходимо принять условия использования';
    } else {
        try {
            $pdo = getDBConnection();
            
            // Проверяем, не занят ли email
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            
            if ($stmt->fetch()) {
                $error = 'Пользователь с таким email уже существует';
            } else {
                // Хешируем пароль
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $registerDate = date('Y-m-d'); // Текущая дата
                
                // Вставляем ТОЛЬКО 4 обязательных поля. 
                // avatar и info автоматически останутся пустыми или примут дефолтное значение
                $sql = "INSERT INTO users (name, email, password_hash, register_date) 
                        VALUES (?, ?, ?, ?) RETURNING id";
                
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$name, $email, $passwordHash, $registerDate]);
                
                $userId = (int)$stmt->fetchColumn();
                
                // Авторизуем пользователя сразу после регистрации
                $_SESSION['logged_in'] = true;
                $_SESSION['user_id'] = $userId;
                $_SESSION['user_email'] = $email;
                $_SESSION['user_name'] = $name;
                
                // Отправляем в профиль
                header('Location: profile.php');
                exit;
            }
        } catch (PDOException $e) {
            $error = 'Ошибка базы данных: ' . $e->getMessage();
        }
    }
}

/**
 * Функция для безопасного вывода текста (XSS защита)
 */
function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Регистрация — MindFlow</title>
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
        </div>
    </header>

    <main class="auth-main">
        <div class="auth-container auth-container-centered">
            <div class="auth-card">
                
                <div class="auth-header">
                    <h1>Создать аккаунт</h1>
                    <p>Присоединяйтесь к MindFlow</p>
                </div>

                <?php if ($error): ?>
                    <div style="color: #c53030; background: #fff5f5; border: 1px solid #feb2b2; padding: 12px; border-radius: 8px; margin-bottom: 20px; font-size: 0.95rem; text-align: center;">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form action="" method="POST" class="auth-form">
                    <div class="form-group">
                        <label class="form-label">Имя (ФИО)</label>
                        <input type="text" name="name" class="form-input" required value="<?= e($_POST['name'] ?? '') ?>" placeholder="Иван Иванов">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-input" required value="<?= e($_POST['email'] ?? '') ?>" placeholder="name@example.com">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Пароль (мин. 6 символов)</label>
                        <input type="password" name="password" class="form-input" required placeholder="••••••••">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Подтвердите пароль</label>
                        <input type="password" name="password_confirm" class="form-input" required placeholder="••••••••">
                    </div>
                    
                    <div class="form-options">
                        <label class="checkbox-label">
                            <input type="checkbox" name="agree" class="checkbox-input" required <?= isset($_POST['agree']) ? 'checked' : '' ?>> 
                            <span>Я согласен с <a href="terms.php" class="link-inline" target="_blank">условиями использования</a></span>
                        </label>
                    </div>
                    
                    <button type="submit" class="button primary auth-submit">Зарегистрироваться</button>
                </form>
                
                <p class="auth-footer">Уже есть аккаунт? <a href="login.php" class="auth-link">Войти</a></p>
            </div>
        </div>
    </main>
</div>
</body>
</html>