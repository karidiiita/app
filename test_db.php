<?php
declare(strict_types=1);

echo "start\n";

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once 'db.php';

echo "db.php loaded\n";

try {
    $pdo = getDBConnection();
    echo "Подключение к базе данных успешно!\n";
    
    // Test query
    $stmt = $pdo->query("SELECT version()");
    $result = $stmt->fetch();
    echo "Версия PostgreSQL: " . $result['version'] . "\n";
} catch (PDOException $e) {
    echo "Ошибка подключения: " . $e->getMessage() . "\n";
} catch (Exception $e) {
    echo "Общая ошибка: " . $e->getMessage() . "\n";
}
?>