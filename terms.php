<?php
declare(strict_types=1);

/**
 * Функция для безопасного вывода текста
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
    <title>Условия использования — MindFlow</title>
    <!-- Подключаем общие стили -->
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

    <main class="text-page-main">
        <div class="container">
            <div class="document-container">
                <h1>Условия использования</h1>
                <div class="document-meta">
                    Последнее обновление: <?php echo date('d.m.Y'); ?>
                </div>

                <div class="document-content">
                    <p>Добро пожаловать в MindFlow! Пожалуйста, внимательно прочитайте эти условия перед использованием нашего сервиса.</p>

                    <h2>1. Общие положения</h2>
                    <p>Настоящее Соглашение определяет условия использования сервиса MindFlow. Регистрируясь на сайте, вы подтверждаете, что прочитали, поняли и согласны с настоящими условиями.</p>

                    <h2>2. Регистрация аккаунта</h2>
                    <ul>
                        <li>Для использования полного функционала платформы необходимо создать аккаунт.</li>
                        <li>Вы обязуетесь предоставить достоверную информацию (включая актуальный email) при регистрации.</li>
                        <li>Вы несете ответственность за безопасность вашего пароля и сохранность данных авторизации.</li>
                    </ul>

                    <h2>3. Правила поведения</h2>
                    <p>Пользователям сервиса MindFlow запрещается:</p>
                    <ul>
                        <li>Публиковать оскорбительный, незаконный или нарушающий авторские права контент.</li>
                        <li>Использовать платформу для рассылки спама или вредоносного ПО.</li>
                        <li>Пытаться получить несанкционированный доступ к аккаунтам других пользователей.</li>
                    </ul>

                    <h2>4. Конфиденциальность данных</h2>
                    <p>Мы с уважением относимся к вашим личным данным. Ваш email и другая личная информация используются исключительно для обеспечения работы сервиса и не передаются третьим лицам без вашего согласия, за исключением случаев, предусмотренных законодательством.</p>

                    <h2>5. Изменение условий</h2>
                    <p>Мы оставляем за собой право обновлять данные Условия использования в любое время. Изменения вступают в силу с момента их публикации на этой странице. Продолжение использования платформы после изменений означает ваше согласие с новыми правилами.</p>
                </div>

                <div class="document-footer">
                    <a onclick="goBackSafely()" class="back-link">
                        ← Вернуться на страницу регистрации
                    </a>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
    function goBackSafely() {
        if (window.history.length <= 1) {
            window.close();
            setTimeout(function() {
                window.location.href = 'register.php';
            }, 300);
        } else {
            window.history.back();
        }
    }
</script>
</body>
</html>