<?php

// .env o'qish (local)
foreach ([__DIR__ . '/.env', __DIR__ . '/../.env'] as $_ep) {
    if (file_exists($_ep)) {
        foreach (file($_ep, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $_line) {
            if (str_starts_with(trim($_line), '#')) continue;
            if (str_contains($_line, '=')) {
                [$_k, $_v] = explode('=', $_line, 2);
                $_ENV[trim($_k)] = trim($_v);
            }
        }
        break;
    }
}

// Railway / Docker environment variables (getenv orqali)
foreach (['BOT_TOKEN','CHANNEL_ID','ADMIN_IDS','DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASSWORD','DB_PASS','ANTHROPIC_KEY'] as $_k) {
    if (empty($_ENV[$_k]) && getenv($_k) !== false) {
        $_ENV[$_k] = getenv($_k);
    }
}

define('BOT_TOKEN',    $_ENV['BOT_TOKEN']    ?? '');
define('CHANNEL_ID',   $_ENV['CHANNEL_ID']   ?? '');
define('DB_HOST',      $_ENV['DB_HOST']      ?? '127.0.0.1');
define('DB_PORT',      $_ENV['DB_PORT']      ?? '3306');
define('DB_NAME',      $_ENV['DB_NAME']      ?? 'telegram_bot');
define('DB_USER',      $_ENV['DB_USER']      ?? 'root');
define('DB_PASS',      $_ENV['DB_PASS'] ?? $_ENV['DB_PASSWORD'] ?? '');

// Admin Telegram ID lari (vergul bilan ajratilgan)
// Masalan: ADMIN_IDS=123456789,987654321
$_adminIds = explode(',', $_ENV['ADMIN_IDS'] ?? '');
define('ADMIN_IDS', array_filter(array_map('trim', $_adminIds)));

define('TELEGRAM_API', 'https://api.telegram.org/bot' . BOT_TOKEN);
define('MAX_RESULTS',   5);
define('LOG_FILE',      __DIR__ . '/logs/bot.log');

// Anthropic API (AI caption tahlil uchun, ixtiyoriy)
define('ANTHROPIC_KEY', $_ENV['ANTHROPIC_KEY'] ?? '');
