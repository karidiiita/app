<?php
declare(strict_types=1);

require_once 'db.php';

$pdo = getDBConnection();

try {
    // Создание таблицы users
    $sql = "
    CREATE TABLE IF NOT EXISTS users (
        id SERIAL PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        email VARCHAR(255) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        register_date DATE NOT NULL,
        avatar TEXT,
        info TEXT
    );
    ";
    $pdo->exec($sql);
    echo "Таблица users создана успешно.\n";

    // Создание таблицы maps
    $sql = "
    CREATE TABLE IF NOT EXISTS maps (
        id SERIAL PRIMARY KEY,
        user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        title VARCHAR(255) NOT NULL,
        category VARCHAR(100),
        description TEXT,
        content_json TEXT NOT NULL,
        thumbnail TEXT,
        review_questions_json TEXT,
        next_repeat_at TIMESTAMP NULL,
        last_result_json TEXT,
        status VARCHAR(20) DEFAULT 'active',
        deleted_at TIMESTAMP NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    );
    ";
    $pdo->exec($sql);
    echo "Таблица maps создана успешно.\n";

    // Создание индекса
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_maps_user_id ON maps(user_id);");
    echo "Индекс создан.\n";

    // Создание таблицы tests
    $sql = "
    CREATE TABLE IF NOT EXISTS tests (
        id SERIAL PRIMARY KEY,
        map_id INTEGER NOT NULL REFERENCES maps(id) ON DELETE CASCADE,
        questions_json TEXT NOT NULL,
        next_repeat_at TIMESTAMP NULL,
        last_result_json TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    );
    ";
    $pdo->exec($sql);
    echo "Таблица tests создана успешно.\n";

    // Создание индекса
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_tests_map_id ON tests(map_id);");
    echo "Индекс на tests создан.\n";

} catch (Exception $e) {
    echo "Ошибка: " . $e->getMessage() . "\n";
}
?>