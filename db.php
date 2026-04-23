<?php
declare(strict_types=1);

/**
 * Функция для подключения к базе данных PostgreSQL
 *
 * Использует переменную окружения DATABASE_URL (если задана Railway),
 * иначе собирает DSN из отдельных переменных PGHOST, PGPORT, PGDATABASE,
 * PGUSER, PGPASSWORD.
 */
function getDBConnection(): PDO
{
    $databaseUrl = getenv('DATABASE_URL');

    if ($databaseUrl !== false && $databaseUrl !== '') {
        // Parse the DATABASE_URL provided by Railway, e.g.:
        // postgresql://user:password@host:port/dbname
        $parts = parse_url($databaseUrl);

        $host = $parts['host'] ?? 'localhost';
        $port = isset($parts['port']) ? (string)$parts['port'] : '5432';
        $db   = isset($parts['path']) ? ltrim($parts['path'], '/') : '';
        $user = $parts['user'] ?? '';
        $pass = $parts['pass'] ?? '';
    } else {
        // Fall back to individual PG* environment variables
        $host = getenv('PGHOST')     ?: 'localhost';
        $port = getenv('PGPORT')     ?: '5432';
        $db   = getenv('PGDATABASE') ?: '';
        $user = getenv('PGUSER')     ?: '';
        $pass = getenv('PGPASSWORD') ?: '';
    }

    $dsn = "pgsql:host=$host;port=$port;dbname=$db";

    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    } catch (PDOException $e) {
        // Если подключение не удалось, выводим ошибку
        die("Ошибка подключения к БД: " . $e->getMessage());
    }
}

function ensureMapsStatusColumns(PDO $pdo): void
{
    try {
        $pdo->exec("ALTER TABLE maps ADD COLUMN IF NOT EXISTS status VARCHAR(20) DEFAULT 'active';");
        $pdo->exec("ALTER TABLE maps ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL;");
    } catch (PDOException $e) {
        // Игнорируем возможные ошибки, если таблица не существует или не поддерживает ALTER
    }
}

function getCacheDir(): string
{
    $dir = __DIR__ . '/cache';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return '';
    }
    return $dir;
}

function getCachePath(string $key): string
{
    $safeKey = preg_replace('/[^A-Za-z0-9_\-]/', '_', $key);
    $dir = getCacheDir();
    return $dir === '' ? '' : $dir . '/' . $safeKey . '.json';
}

function cacheSet(string $key, $value, int $ttl = 3600): bool
{
    $path = getCachePath($key);
    if ($path === '') {
        return false;
    }
    $payload = ['expires' => time() + $ttl, 'value' => $value];
    return file_put_contents($path, json_encode($payload, JSON_UNESCAPED_UNICODE)) !== false;
}

function cacheGet(string $key)
{
    $path = getCachePath($key);
    if ($path === '' || !is_file($path)) {
        return null;
    }

    $content = file_get_contents($path);
    if ($content === false) {
        return null;
    }

    $data = json_decode($content, true);
    if (!is_array($data) || !isset($data['expires']) || !array_key_exists('value', $data)) {
        @unlink($path);
        return null;
    }

    if (time() >= (int)$data['expires']) {
        @unlink($path);
        return null;
    }

    return $data['value'];
}

function cacheDelete(string $key): void
{
    $path = getCachePath($key);
    if ($path !== '' && is_file($path)) {
        @unlink($path);
    }
}

function cacheClearByPrefix(string $prefix): void
{
    $dir = getCacheDir();
    if ($dir === '') {
        return;
    }

    $safePrefix = preg_replace('/[^A-Za-z0-9_\-]/', '_', $prefix);
    foreach (glob($dir . '/' . $safePrefix . '*.json') as $file) {
        @unlink($file);
    }
}
