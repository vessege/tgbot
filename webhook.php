<?php
/**
 * webhook.php — Telegram Webhook entry point
 *
 * Bu fayl veb-serverda ishlaydi (Apache/Nginx).
 * Telegram har bir yangilanishni POST so'rov orqali shu sahifaga yuboradi.
 *
 * O'rnatish:
 *   1. Barcha fayllarni serverga yuklang
 *   2. .env faylini to'ldiring
 *   3. setup_webhook.php ni brauzerda ochib webhook o'rnating
 *      yoki: php setup_webhook.php
 */

error_reporting(0);
ini_set('display_errors', 0);
ini_set('memory_limit', '256M');

require_once __DIR__ . '/config.php';

// Log funksiyasi
function botLog(string $msg): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
    $logDir = dirname(LOG_FILE);
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}

// Faqat POST so'rovlarni qabul qilish
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(200);
    echo 'Bot is running (webhook mode).';
    exit;
}

// So'rov tanasini o'qish
$input = file_get_contents('php://input');
if (empty($input)) {
    http_response_code(200);
    exit;
}

$update = json_decode($input, true);
if (!is_array($update)) {
    http_response_code(200);
    exit;
}

// Telegram ga darhol 200 javob qaytarish (timeout oldini olish)
http_response_code(200);
header('Content-Type: text/plain');
echo 'OK';

// Output buferini tozalab, fon jarayonni davom ettirish
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    // Apache/mod_php uchun
    if (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
}

// ===== Asosiy ishlov berish =====
try {
    require_once __DIR__ . '/Database.php';
    require_once __DIR__ . '/TelegramAPI.php';
    require_once __DIR__ . '/CaptionParser.php';
    require_once __DIR__ . '/VideoIndexer.php';
    require_once __DIR__ . '/SearchEngine.php';
    require_once __DIR__ . '/Keyboard.php';
    require_once __DIR__ . '/PdfGenerator.php';
    require_once __DIR__ . '/Broadcaster.php';
    require_once __DIR__ . '/BackupManager.php';
    require_once __DIR__ . '/MessageHandler.php';

    Database::migrate();

    $handler = new MessageHandler();
    $handler->handle($update);

} catch (Throwable $e) {
    botLog('XATO: ' . $e->getMessage() . ' | ' . $e->getFile() . ':' . $e->getLine());
}
