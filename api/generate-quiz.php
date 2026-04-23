<?php
declare(strict_types=1);

if (!defined('GENERATE_QUIZ_NO_RUN')) {
    header('Content-Type: application/json; charset=utf-8');

    try {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input) || !isset($input['text'])) {
            throw new RuntimeException('Неверный формат запроса');
        }

        $text = trim((string)$input['text']);
        if ($text === '') {
            throw new RuntimeException('Пустой текст для генерации теста');
        }
        
        // Очищаем текст от сносок и ударений
        $text = cleanText($text);

        $method = $input['method'] ?? 'combined';

        switch ($method) {
            case 'cloze':
                $questions = generateClozeQuestions($text);
                break;
            case 'key_sentences':
                $questions = generateKeySentencesQuestions($text);
                break;
            case 'default':
                $questions = generateDefaultQuestions($text);
                break;
            case 'combined':
            default:
                $questions = generateCombinedQuestions($text);
                break;
        }

        if (empty($questions)) {
            throw new RuntimeException('Не удалось сформировать вопросы. Добавьте больше текста.');
        }

        // Отправляем до 15 случайных вопросов.
        shuffle($questions);
        $questions = array_slice($questions, 0, min(15, count($questions)));

        echo json_encode(array_values($questions), JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Throwable $e) {
        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// Функция для очистки текста (удаление сносок и ударений)
function cleanText(string $text): string {
    // Удаляем цифры в квадратных скобках [1], [2], и т.д.
    $text = preg_replace('/\[\d+\]/u', '', $text);
    
    // Удаляем символы ударения (Unicode combining acute accent U+0301)
    $text = preg_replace('/\x{0301}/u', '', $text);
    
    return $text;
}

// Функция для определения рода слова (мужской, женский, средний)
function getGenderFromWord(string $word): string {
    $lower = mb_strtolower($word);
    
    // Женский род: окончания -а, -я, -ь (существительные), -ая, -яя (прилагательные)
    if (preg_match('/(а|я|ь|ная|яная|ому|ем)$/u', $lower)) {
        return 'feminine';
    }
    // Средний род: -о, -е, -ое, -ее
    if (preg_match('/(о|е|ое|ее)$/u', $lower)) {
        return 'neuter';
    }
    // Мужской род: все остальное
    return 'masculine';
}

// Функция для проверки причастия
function isParticiple(string $word): bool {
    $lower = mb_strtolower($word);
    // Причастия: -ущий, -ящий, -вший, -нный, -анный, -яемый, -ваемый и т.д.
    return preg_match('/(ущ|ящ|вш|нн|анн|яем|ваем|уемый|емый|имый).*[ый|ой|ая|яя|ое|ее|ого|его|ому|ему|ую|юю|ым|ом|ем|их|ых]$/u', $lower) === 1;
}

// Функция для извлечения первого существительного после тире
function extractFirstNounAfterDash(string $definition): ?string {
    $words = preg_split('/\s+/u', trim($definition));
    foreach ($words as $word) {
        $cleanWord = preg_replace('/[[:punct:]]/u', '', $word);
        if (getWordPosCategory($cleanWord) === 'noun' && !isParticiple($cleanWord)) {
            return mb_strtolower($cleanWord);
        }
    }
    return null;
}

function getWordPosCategory(string $word): string {
    $lower = mb_strtolower(trim($word));
    
    // Жесткий список стоп-слов, которые никогда не должны попадать в вопросы
    $stopWords = ['как', 'так', 'что', 'это', 'при', 'для', 'на', 'по', 'со', 'из', 'от', 'до', 'без', 'над', 'под', 'за', 'об', 'или', 'но', 'да', 'если', 'где', 'кто', 'чей', 'там', 'тут', 'все', 'всё', 'они', 'мы', 'вы', 'он', 'она', 'оно', 'их', 'нас', 'вас', 'мне', 'тебе', 'ему', 'ей', 'им', 'кем', 'чем', 'тем', 'этим', 'этой', 'этого', 'того', 'тот', 'эта', 'эти', 'быть', 'был', 'была', 'было', 'были', 'один', 'два', 'три'];
    
    if (mb_strlen($lower) <= 3 || in_array($lower, $stopWords, true)) {
        return 'other';
    }

    // Глаголы (добавлены инфинитивы: ать, ять, ить, еть, уть, ти, чь)
    if (preg_match('/(ать|ять|ить|еть|уть|оть|ыть|ти|чь|аться|яться|иться|еться|уется|аются|яется|ится|ется|уют|ют|ет|ут|ил|ла|ло|ли|ено|ен|ешь|ите|ю)$/u', $lower)) {
        return 'verb';
    }
    // Прилагательные
    if (preg_match('/(?<!ц)(?:ый|ой|ий|ая|яя|ое|ее|ые|ие|ого|его|ому|ему|ую|юю|им|ым|ыми|ими|их|ых)$/u', $lower)) {
        return 'adjective';
    }
    // Всё остальное (длиннее 3 букв) считаем существительным
    return 'noun';
}

function getMorphologicalSignature(string $word): string {
    $lower = mb_strtolower($word);
    
    // Множественное число и сложные падежи
    if (preg_match('/(ами|ями|ах|ях|ов|ев|ей|ий|ых|их|ыми|ими|ые|ие)$/u', $lower, $m)) return $m[1];
    // Прилагательные падежи
    if (preg_match('/(ого|его|ому|ему|ую|юю|ым|им|ом|ем|ая|яя|ое|ее)$/u', $lower, $m)) return $m[1];
    // Существительные сложные окончания
    if (preg_match('/(ость|ения|ений|ение|ия|ии|ию|ией|ью|ти|ки|ги|хи|цы|ши|щи|жи|чи)$/u', $lower, $m)) return $m[1];
    
    // Если ничего не подошло, берем последние 2 буквы
    return mb_substr($lower, -2);
}

function countParagraphs(string $text): int {
    $paragraphs = preg_split('/\r?\n\s*\r?\n/', $text, -1, PREG_SPLIT_NO_EMPTY);
    return count($paragraphs);
}

function isHyphenatedTerm(string $term): bool {
    return preg_match('/[\p{Pd}]/u', $term) === 1;
}

function isValidTermDefinitionPair(string $term, string $definition): bool {
    // 1. Длина термина: не более 4 слов
    $termWords = preg_split('/\s+/u', trim($term));
    if (count($termWords) > 4) {
        return false;
    }

    // 2. Стоп-слова: проверяем наличие в term или definition
    $stopWords = ['я', 'мы', 'который', 'когда-то'];
    $combinedText = mb_strtolower($term . ' ' . $definition);
    foreach ($stopWords as $stop) {
        if (mb_strpos($combinedText, $stop) !== false) {
            return false;
        }
    }

    // 3. Грамматический признак: термин должен быть существительным (проверяем первое слово)
    $firstWord = $termWords[0] ?? '';
    if (getWordPosCategory($firstWord) !== 'noun') {
        return false;
    }

    // 4. Маркеры определения: приоритет, если definition начинается с 'это', 'есть', 'называется', 'представляет собой'
    $definitionLower = mb_strtolower(trim($definition));
    $markers = ['это', 'есть', 'называется', 'представляет собой'];
    $hasMarker = false;
    foreach ($markers as $marker) {
        if (mb_strpos($definitionLower, $marker) === 0) {
            $hasMarker = true;
            break;
        }
    }
    // Если маркера нет, но определение короткое, можно принять; иначе - строже
    if (!$hasMarker && count(preg_split('/\s+/u', $definition)) > 10) {
        return false;
    }

    // 5. Длина определения: не более 25 слов
    $defWords = preg_split('/\s+/u', trim($definition));
    if (count($defWords) > 25) {
        return false;
    }

    return true;
}

function generateCombinedQuestions(string $text): array {
    $multipleChoiceQuestions = generateDefaultQuestions($text);
    $textQuestions = array_merge(
        generateClozeQuestions($text),
        generateKeySentencesQuestions($text),
        generateEnumerationQuestions($text)
    );

    shuffle($multipleChoiceQuestions);
    shuffle($textQuestions);

    $totalAvailable = count($multipleChoiceQuestions) + count($textQuestions);
    if ($totalAvailable === 0) {
        return [];
    }

    $targetSize = min(15, $totalAvailable);

    // Определяем баланс: если несколько текстов (абзацев > 1), то больше multiple-choice
    $paragraphCount = countParagraphs($text);
    if ($paragraphCount > 1) {
        $targetMultipleChoice = intdiv($targetSize * 7, 10); // 70% multiple-choice
        $targetText = $targetSize - $targetMultipleChoice;
    } else {
        $targetText = intdiv($targetSize, 2);
        $targetMultipleChoice = $targetSize - $targetText;
    }

    if (count($multipleChoiceQuestions) < $targetMultipleChoice) {
        $targetMultipleChoice = count($multipleChoiceQuestions);
        $targetText = $targetSize - $targetMultipleChoice;
    }

    if (count($textQuestions) < $targetText) {
        $targetText = count($textQuestions);
        $targetMultipleChoice = $targetSize - $targetText;
    }

    // Обеспечиваем минимальный баланс: если есть вопросы обоих типов, включаем хотя бы по одному
    if ($targetMultipleChoice > 0 && $targetText > 0) {
        $targetMultipleChoice = max(1, $targetMultipleChoice);
        $targetText = max(1, $targetText);
        if ($targetMultipleChoice + $targetText > $targetSize) {
            if ($paragraphCount > 1) {
                $targetText = $targetSize - $targetMultipleChoice;
            } else {
                $targetMultipleChoice = $targetSize - $targetText;
            }
        }
    }

    // Гарантируем минимум 1 текстовый вопрос, если они есть
    if (count($textQuestions) > 0 && $targetText === 0) {
        $targetText = 1;
        $targetMultipleChoice = max(0, $targetSize - $targetText);
    }

    $selected = [];
    $selected = array_merge($selected, array_slice($multipleChoiceQuestions, 0, $targetMultipleChoice));
    $selected = array_merge($selected, array_slice($textQuestions, 0, $targetText));

    // Если не удалось собрать нужный объем, дополняем оставшимися вопросами
    if (count($selected) < $targetSize) {
        $remaining = array_merge(
            array_slice($multipleChoiceQuestions, $targetMultipleChoice),
            array_slice($textQuestions, $targetText)
        );
        shuffle($remaining);
        $selected = array_merge($selected, array_slice($remaining, 0, $targetSize - count($selected)));
    }

    // Убираем дубликаты по вопросу
    $uniqueQuestions = [];
    $seen = [];
    foreach ($selected as $q) {
        $answer = $q['answer'] ?? $q['correct'] ?? '';
        $key = md5($q['question'] . '|' . $answer);
        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $uniqueQuestions[] = $q;
        }
    }

    return array_slice($uniqueQuestions, 0, $targetSize);
}

function generateDefaultQuestions(string $text): array {
    $questions = [];
    $sentences = preg_split('/(?<=[.!?])\s+|\r?\n+/', $text, -1, PREG_SPLIT_NO_EMPTY);
    $sentences = array_map('trim', $sentences);

    $posBuckets = ['noun' => [], 'verb' => [], 'adjective' => [], 'other' => []];

    preg_match_all('/\b[\p{L}\-]+[\p{L}]+\b/u', $text, $matches);
    foreach ($matches[0] as $word) {
        $posBuckets[getWordPosCategory($word)][] = mb_strtolower($word);
    }

    foreach ($posBuckets as &$bucket) {
        $bucket = array_values(array_unique($bucket));
    }
    unset($bucket);

    $usedKeys = [];
    $questionCount = 0;

    foreach ($sentences as $sentence) {
        if (mb_strlen($sentence) < 15 || $questionCount >= 10) continue;

        preg_match_all('/\b[\p{L}\-]+[\p{L}]+\b/u', $sentence, $words);
        $words = array_filter(array_map('trim', $words[0]));
        
        usort($words, function ($a, $b) {
            return mb_strlen($b) <=> mb_strlen($a);
        });

        foreach ($words as $correct) {
            if (mb_strlen($correct) < 5) continue;

            $correctLower = mb_strtolower($correct);
            $posCategory = getWordPosCategory($correctLower);
            
            // Берем ТОЛЬКО существительные и прилагательные! Никаких глаголов.
            if (!in_array($posCategory, ['noun', 'adjective'])) continue;

            $signature = getMorphologicalSignature($correctLower);

            // Ищем варианты ответа
            $available = array_values(array_filter($posBuckets[$posCategory], function ($item) use ($correctLower, $signature, $sentence) {
                // 1. Слово не должно быть правильным ответом
                // 2. Окончание должно совпадать
                // 3. ЭТОГО СЛОВА НЕ ДОЛЖНО БЫТЬ В ТЕКУЩЕМ ПРЕДЛОЖЕНИИ (чтобы не было бага как на скрине 3)
                return $item !== $correctLower 
                    && getMorphologicalSignature($item) === $signature 
                    && mb_stripos($sentence, $item) === false;
            }));

            if (count($available) >= 2) {
                $questionText = preg_replace('/\b' . preg_quote($correct, '/') . '\b/u', '[_____]', $sentence, 1);
                
                shuffle($available);
                // Приводим все варианты к нижнему регистру, чтобы правильный ответ не выделялся заглавной буквой
                $options = array_merge([$correctLower], array_slice($available, 0, min(3, count($available))));
                shuffle($options);

                $key = md5($questionText . '|' . $correctLower);
                if (!isset($usedKeys[$key])) {
                    $usedKeys[$key] = true;
                    $questions[] = [
                        'question' => $questionText,
                        'options' => $options,
                        'correct' => $correctLower // Ответ теперь всегда в нижнем регистру
                    ];
                    $questionCount++;
                    break;
                }
            }
        }
    }
    return $questions;
}

function generateClozeQuestions(string $text): array {
    $questions = [];

    // Разбиваем текст на предложения
    $sentences = preg_split('/(?<=[.!?])\s+|\r?\n+/', $text, -1, PREG_SPLIT_NO_EMPTY);
    $sentences = array_map('trim', $sentences);

    // Собираем слова разных частей речи для вариантов ответов
    $posBuckets = [
        'noun' => [],
        'verb' => [],
        'adjective' => [],
        'other' => [],
    ];

    preg_match_all('/\b[\p{L}\-]+[\p{L}]+\b/u', $text, $matches);
    foreach ($matches[0] as $word) {
        $word = mb_strtolower($word);
        $posBuckets[getWordPosCategory($word)][] = $word;
    }

    foreach ($posBuckets as &$bucket) {
        $bucket = array_unique($bucket);
        $bucket = array_values($bucket);
    }

    $usedKeys = [];

    foreach ($sentences as $sentence) {
        // Ищем определения понятий в предложении
        $patterns = [
            '/\*\*([^*\n]+)\*\*\s+[—\-:|]\s+([^.!?]*?)(?=\.|\?|\!|$)/u', // **понятие** - определение
            '/([^*\n]+)\s+[—\-:|]\s+\*\*([^*\n]+)\*\*/u', // понятие - **определение**
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $sentence, $match)) {
                if (count($match) >= 3) {
                    $term = trim($match[1]);
                    $definition = trim($match[2]);

                    // Проверяем, что определение содержит текст
                    if (isHyphenatedTerm($term)) {
                        continue;
                    }
                    // Дополнительная фильтрация пары термин-определение
                    if (!isValidTermDefinitionPair($term, $definition)) {
                        continue;
                    }

                    $termLower = mb_strtolower($term);
                    $termPos = getWordPosCategory($termLower);

                    // Проверяем, что term - значимое слово (не служебное)
                    if (!in_array($termPos, ['noun', 'verb', 'adjective'])) {
                        continue;
                    }

                    // Игнорируем причастия
                    if (isParticiple($termLower)) {
                        continue;
                    }

                    // Создаем cloze вопрос: заменяем term на [_____]
                    $questionText = preg_replace('/\b' . preg_quote($termLower, '/') . '\b/ui', '[_____]', $sentence, 1);
                    if ($questionText === $sentence) {
                        continue; // Не удалось заменить
                    }

                    // Используем морфологическую сигнатуру для поиска вариантов
                    $signature = getMorphologicalSignature($termLower);
                    
                    // Собираем варианты ответа: слова той же части речи и сигнатуры
                    $available = array_values(array_filter($posBuckets[$termPos], function ($item) use ($termLower, $signature) {
                        if ($item === $termLower) {
                            return false;
                        }
                        // Должны иметь ту же морфологическую сигнатуру
                        return getMorphologicalSignature($item) === $signature;
                    }));
                    
                    if (count($available) < 2) {
                        continue;
                    }

                    shuffle($available);
                    $options = array_merge([$termLower], array_slice($available, 0, min(3, count($available))));
                    shuffle($options);

                    $key = md5($questionText . '|' . $termLower);
                    if (isset($usedKeys[$key])) {
                        continue;
                    }

                    $usedKeys[$key] = true;
                    $questions[] = [
                        'question' => $questionText,
                        'answer' => $termLower
                    ];

                    if (count($questions) >= 5) {
                        break 2;
                    }
                }
            }
        }
    }

    return $questions;
}

function generateEnumerationQuestions(string $text): array {
    $questions = [];

    // Ищем слова, выделенные жирным шрифтом **слово**
    preg_match_all('/\*\*([^*\n]+)\*\*/u', $text, $matches);
    $boldWords = $matches[1];

    if (count($boldWords) < 3) {
        return $questions; // Нужно минимум 3 понятия
    }

    // Приводим всё к нижнему регистру, убираем пробелы и дефисы
    $keyTerms = array_map(function($term) {
        return mb_strtolower(trim($term));
    }, $boldWords);

    $keyTerms = array_filter($keyTerms, function (string $term) {
        return !isHyphenatedTerm($term);
    });

    // УДАЛЯЕМ ДУБЛИКАТЫ (теперь "азимут" и "Азимут" схлопнутся в одно слово)
    $keyTerms = array_unique($keyTerms);
    
    // Берем до 5 уникальных понятий
    $keyTerms = array_slice(array_values($keyTerms), 0, 5);

    if (count($keyTerms) < 3) {
        return []; // Проверяем еще раз после фильтрации
    }

    $questionText = 'Перечислите основные понятия из текста (через запятую):';
    $correctAnswer = implode(', ', $keyTerms);

    $questions[] = [
        'question' => $questionText,
        'answer' => $correctAnswer
    ];

    return $questions;
}

function generateKeySentencesQuestions(string $text): array {
    $questions = [];
    $sentences = preg_split('/(?<=[.!?])\s+|\r?\n+/', $text, -1, PREG_SPLIT_NO_EMPTY);
    $usedKeys = [];

    // Триггеры, которые отделяют термин от определения
    $triggers = [' — ', ' - ', ' это ', ' представляет собой ', ' называется '];

    foreach ($sentences as $sentence) {
        $sentence = trim($sentence);
        $term = null;
        $definition = null;

        foreach ($triggers as $trigger) {
            $pos = mb_stripos($sentence, $trigger);
            if ($pos !== false && $pos > 3) {
                $leftPart = trim(mb_substr($sentence, 0, $pos));
                $definition = trim(mb_substr($sentence, $pos + mb_strlen($trigger)));
                
                // Очищаем левую часть от Markdown
                $leftPart = str_replace(['*', '_', '«', '»', '"'], '', $leftPart);
                
                // Разбиваем левую часть на слова
                $leftWords = preg_split('/\s+/u', $leftPart);
                
                // Берем самое последнее слово перед тире/это
                $term = array_pop($leftWords); 
                
                // Если перед ним стоит прилагательное (например "Картографическая проекция"), берем и его
                if (!empty($leftWords)) {
                    $prevWord = array_pop($leftWords);
                    if (getWordPosCategory($prevWord) === 'adjective') {
                        $term = $prevWord . ' ' . $term;
                    }
                }
                break; // Нашли триггер, дальше не ищем
            }
        }

        if ($term && $definition) {
            $wordCount = count(preg_split('/\s+/u', $definition));
            
            if (mb_strlen($term) >= 3 && mb_strlen($definition) >= 10 && $wordCount <= 25) {
                $questionText = 'Введите термин, который соответствует данному определению: «' . $definition . '»';

                $key = md5($questionText . '|' . $definition);
                if (!isset($usedKeys[$key])) {
                    $usedKeys[$key] = true;
                    $questions[] = [
                        'question' => $questionText,
                        'answer' => mb_strtolower($term)
                    ];
                    if (count($questions) >= 5) break;
                }
            }
        }
    }

    return $questions;
}

/**
 * SM-2 алгоритм интервальных повторений (Spaced Repetition System)
 * 
 * @param string $subjectiveDifficulty 'easy', 'normal', или 'hard'
 * @param float $objectiveScore 0-1 (правильные / всего)
 * @param int $currentInterval текущий интервал в днях
 * @param float $currentEaseFactor текущий коэффициент простоты (обычно 2.5)
 * @param int $repetitionCount количество успешных повторений
 * @return array {nextReviewDate, nextInterval, nextEaseFactor, nextRepetitionCount}
 */
function calculateNextReview(
    string $subjectiveDifficulty,
    float $objectiveScore,
    int $currentInterval = 1,
    float $currentEaseFactor = 2.5,
    int $repetitionCount = 0
): array {
    // Качество ответа от 0 до 5, где:
    // 0-2: полный отказ / неправильный ответ
    // 3: минимальный ответ, с колебаниями
    // 4: правильный ответ с некоторыми размышлениями
    // 5: идеальный ответ
    
    // Комбинируем субъективную оценку и объективный результат
    // 60% = субъективная сложность, 40% = результат теста
    
    $subjectiveQuality = 3; // базовое значение
    if ($subjectiveDifficulty === 'hard') {
        $subjectiveQuality = 2; // сложно = низкое качество
    } elseif ($subjectiveDifficulty === 'normal') {
        $subjectiveQuality = 3; // нормально = среднее
    } elseif ($subjectiveDifficulty === 'easy') {
        $subjectiveQuality = 4; // легко = хорошее
    }
    
    // Преобразуем objectiveScore (0-1) в качество (0-5)
    // 0.0-0.4 = 1, 0.4-0.6 = 2, 0.6-0.8 = 3, 0.8-1.0 = 5
    $objectiveQuality = 0;
    if ($objectiveScore >= 0.8) {
        $objectiveQuality = 5;
    } elseif ($objectiveScore >= 0.6) {
        $objectiveQuality = 3;
    } elseif ($objectiveScore >= 0.4) {
        $objectiveQuality = 2;
    } else {
        $objectiveQuality = 1;
    }
    
    // Взвешенное качество
    $quality = 0.6 * $subjectiveQuality + 0.4 * $objectiveQuality;
    
    $newEaseFactor = $currentEaseFactor;
    $newInterval = $currentInterval;
    $newRepetitionCount = $repetitionCount;
    
    if ($quality < 3) {
        // Неудача: сброс прогресса
        $newRepetitionCount = 0;
        $newInterval = 1; // повторить завтра
        $newEaseFactor = max(1.3, $currentEaseFactor - 0.20);
    } else {
        // Успех: увеличиваем интервал
        $newEaseFactor = max(1.3, $currentEaseFactor + ($quality - 3) * 0.1);
        
        if ($newRepetitionCount === 0) {
            $newInterval = 1; // первое повторение: через 1 день
        } elseif ($newRepetitionCount === 1) {
            $newInterval = 6; // второе повторение: через 6 дней
        } else {
            // Последующие: предыдущий интервал * коэффициент
            $newInterval = (int)round($currentInterval * $newEaseFactor);
        }
        
        $newRepetitionCount += 1;
    }
    
    // Максимальный интервал: 365 дней
    if ($newInterval > 365) {
        $newInterval = 365;
    }
    
    // Рассчитываем дату следующего повторения
    $nextReviewDate = date('c', time() + ($newInterval * 24 * 60 * 60));
    
    return [
        'nextReviewDate' => $nextReviewDate,
        'nextInterval' => $newInterval,
        'nextEaseFactor' => round($newEaseFactor, 2),
        'nextRepetitionCount' => $newRepetitionCount,
    ];
}

/**
 * SM-2 алгоритм интервальных повторений (Spaced Repetition System)
 */
