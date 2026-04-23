<?php
declare(strict_types=1);

require_once 'db.php';

$pdo = getDBConnection();

try {
    // Начало транзакции
    $pdo->beginTransaction();

    // Получить все карты с тестами
    $stmt = $pdo->prepare('
        SELECT id, review_questions_json, next_repeat_at, last_result_json 
        FROM maps 
        WHERE review_questions_json IS NOT NULL AND review_questions_json != \'\'
    ');
    $stmt->execute();
    $maps = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $migratedCount = 0;
    $skippedCount = 0;

    foreach ($maps as $map) {
        // Проверяем есть ли уже тест для этой карты
        $checkStmt = $pdo->prepare('SELECT id FROM tests WHERE map_id = ?');
        $checkStmt->execute([$map['id']]);
        
        if ($checkStmt->fetch()) {
            $skippedCount++;
            continue;
        }

        // Переносим данные в таблицу tests
        $insertStmt = $pdo->prepare('
            INSERT INTO tests (map_id, questions_json, next_repeat_at, last_result_json)
            VALUES (?, ?, ?, ?)
        ');
        
        $insertStmt->execute([
            $map['id'],
            $map['review_questions_json'],
            $map['next_repeat_at'],
            $map['last_result_json']
        ]);
        
        $migratedCount++;
    }

    // Фиксируем транзакцию
    $pdo->commit();

    echo "✓ Миграция завершена!\n";
    echo "  Перенесено тестов: $migratedCount\n";
    echo "  Пропущено (уже существуют): $skippedCount\n";

} catch (Exception $e) {
    $pdo->rollBack();
    echo "✗ Ошибка: " . $e->getMessage() . "\n";
    exit(1);
}
?>
