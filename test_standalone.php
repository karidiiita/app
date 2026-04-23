<?php

// Вспомогательные функции для работы с частями речи
function groupWordsByPartOfSpeech(string $text): array {
    // Извлекаем все слова
    preg_match_all('/\b[\p{L}]{3,}\b/u', $text, $matches);
    $words = array_map('mb_strtolower', $matches[0]);
    $words = array_unique($words);

    $groups = [
        'nouns' => [],      // существительные
        'adjectives' => [], // прилагательные
        'verbs' => [],      // глаголы
        'others' => []      // остальные
    ];

    foreach ($words as $word) {
        $pos = detectPartOfSpeech($word);
        $groups[$pos][] = $word;
    }

    return $groups;
}

function detectPartOfSpeech(string $word): string {
    $word = mb_strtolower($word);

    // Простые правила определения частей речи по окончаниям

    // Глаголы (инфинитив)
    if (preg_match('/(ать|ять|еть|ить|оть|уть|ыть|авать|евать|ивать|ывать|овать|евать|нуть|ать|сти|зти|чь)$/u', $word)) {
        return 'verbs';
    }

    // Прилагательные
    if (preg_match('/(ый|ий|ой|ая|яя|ое|ее|ые|ие|ого|его|ому|ему|ом|ем|ую|юю|ым|им|ых|их|ыми|ими)$/u', $word)) {
        return 'adjectives';
    }

    // Существительные (если не подошло под другие категории)
    // Большинство оставшихся слов - существительные
    return 'nouns';
}

function hasEnoughWordsForOptions(array $wordsByPos, string $correct): bool {
    $pos = detectPartOfSpeech($correct);
    $availableWords = array_filter($wordsByPos[$pos], function($word) use ($correct) {
        return mb_strtolower($word) !== mb_strtolower($correct);
    });

    return count($availableWords) >= 3;
}

function generateOptionsForWord(string $correct, array $wordsByPos): array {
    $pos = detectPartOfSpeech($correct);

    // Берем слова той же части речи
    $availableWords = array_filter($wordsByPos[$pos], function($word) use ($correct) {
        return mb_strtolower($word) !== mb_strtolower($correct);
    });

    if (count($availableWords) < 3) {
        // Если недостаточно слов той же части речи, берем из других категорий
        $allWords = array_merge(
            $wordsByPos['nouns'],
            $wordsByPos['adjectives'],
            $wordsByPos['verbs'],
            $wordsByPos['others']
        );
        $availableWords = array_filter($allWords, function($word) use ($correct) {
            return mb_strtolower($word) !== mb_strtolower($correct);
        });
    }

    if (count($availableWords) < 3) {
        return []; // Недостаточно вариантов
    }

    shuffle($availableWords);
    $options = array_slice($availableWords, 0, 3);
    $options[] = $correct;

    shuffle($options);
    return $options;
}

function generateDefaultQuestions(string $text): array {
    $questions = [];

    // Разбиваем текст на предложения
    $sentences = preg_split('/(?<=[.!?])\s+|\r?\n+/', $text, -1, PREG_SPLIT_NO_EMPTY);
    $sentences = array_map('trim', $sentences);

    // Собираем отдельные слова и группируем по частям речи
    $wordsByPos = groupWordsByPartOfSpeech($text);

    $usedKeys = [];
    $questionCount = 0;

    foreach ($sentences as $sentence) {
        if (mb_strlen($sentence) < 15 || $questionCount >= 3) {
            continue;
        }

        // Извлекаем слова из предложения
        preg_match_all('/\b[\p{L}]{4,}\b/u', $sentence, $words);
        $words = array_filter(array_map('trim', $words[0]));
        if (count($words) === 0) {
            continue;
        }

        // Выбираем самое длинное слово как правильный ответ
        usort($words, function ($a, $b) {
            return mb_strlen($b) <=> mb_strlen($a);
        });

        $correct = $words[0];
        if (mb_strlen($correct) < 4) {
            continue;
        }

        $questionText = preg_replace('/\b' . preg_quote($correct, '/') . '\b/u', '[_____]', $sentence, 1);
        if ($questionText === $sentence) {
            continue;
        }

        // Случайно выбираем тип вопроса: с вариантами или ввод текста
        $isMultipleChoice = (mt_rand(0, 1) === 1) && hasEnoughWordsForOptions($wordsByPos, $correct);

        if ($isMultipleChoice) {
            // Вопрос с вариантами - выбираем варианты той же части речи
            $options = generateOptionsForWord($correct, $wordsByPos);

            if (count($options) >= 4) {
                $key = md5($questionText . '|' . $correct . '|multiple');
                if (!isset($usedKeys[$key])) {
                    $usedKeys[$key] = true;
                    $questions[] = [
                        'question' => $questionText,
                        'options' => $options,
                        'correct' => $correct
                    ];
                    $questionCount++;
                }
            } else {
                // Если недостаточно вариантов, делаем вопрос на ввод текста
                $key = md5($questionText . '|' . $correct . '|text');
                if (!isset($usedKeys[$key])) {
                    $usedKeys[$key] = true;
                    $questions[] = [
                        'question' => $questionText,
                        'answer' => $correct
                    ];
                    $questionCount++;
                }
            }
        } else {
            // Вопрос на ввод текста
            $key = md5($questionText . '|' . $correct . '|text');
            if (!isset($usedKeys[$key])) {
                $usedKeys[$key] = true;
                $questions[] = [
                    'question' => $questionText,
                    'answer' => $correct
                ];
                $questionCount++;
            }
        }
    }

    return $questions;
}

// Тест
$text = 'Программирование - это процесс создания программ для компьютеров. Разработчик пишет код на языках программирования. PHP является популярным языком для веб-разработки. Функции помогают организовать код. Переменные хранят данные в памяти.';

echo "Тестовый текст: $text\n\n";

$wordsByPos = groupWordsByPartOfSpeech($text);
echo "Группировка слов по частям речи:\n";
print_r($wordsByPos);

echo "\nСгенерированные вопросы:\n";
$questions = generateDefaultQuestions($text);
echo json_encode($questions, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
?>