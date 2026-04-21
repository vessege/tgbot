<?php
/**
 * setup_webhook.php — Webhook o'rnatish / o'chirish skripti
 *
 * Ishlatish usullari:
 *
 *   Brauzerdan:
 *     https://sizning-saytingiz.com/setup_webhook.php?action=set&url=https://sizning-saytingiz.com/webhook.php
 *     https://sizning-saytingiz.com/setup_webhook.php?action=delete
 *     https://sizning-saytingiz.com/setup_webhook.php?action=info
 *
 *   Terminaldan:
 *     php setup_webhook.php set https://sizning-saytingiz.com/webhook.php
 *     php setup_webhook.php delete
 *     php setup_webhook.php info
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/config.php';

// CLI yoki veb aniqlash
$isCli = (php_sapi_name() === 'cli');

// Parametrlarni olish
if ($isCli) {
    $action     = $argv[1] ?? 'info';
    $webhookUrl = $argv[2] ?? '';
} else {
    $action     = $_GET['action'] ?? 'info';
    $webhookUrl = $_GET['url'] ?? '';
    // Veb uchun HTML sarlavha
    header('Content-Type: text/html; charset=utf-8');
    echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>Webhook Setup</title>";
    echo "<style>body{font-family:monospace;padding:20px;background:#1a1a1a;color:#e0e0e0}";
    echo ".ok{color:#4caf50}.err{color:#f44336}.info{color:#2196f3}.box{background:#2a2a2a;padding:15px;border-radius:8px;margin:10px 0}</style></head><body>";
}

function out(string $msg, string $type = 'info'): void
{
    global $isCli;
    if ($isCli) {
        echo $msg . PHP_EOL;
    } else {
        echo "<div class='box $type'>" . nl2br(htmlspecialchars($msg)) . "</div>";
    }
}

function apiCall(string $method, array $params = []): array
{
    $url = 'https://api.telegram.org/bot' . BOT_TOKEN . '/' . $method;
    $ch  = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($params),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) return ['ok' => false, 'description' => "cURL xatosi: $err"];
    return json_decode((string)$res, true) ?: ['ok' => false, 'description' => 'JSON parse xatosi'];
}

// Token tekshirish
if (empty(BOT_TOKEN)) {
    out("❌ BOT_TOKEN .env faylida yo'q!", 'err');
    exit(1);
}

out("🤖 Token: " . substr(BOT_TOKEN, 0, 10) . "***");

switch (strtolower($action)) {

    // ── Webhook o'rnatish ──────────────────────────────
    case 'set':
        if (empty($webhookUrl)) {
            out("❌ Webhook URL ko'rsatilmagan!\n\nMisol:\n  php setup_webhook.php set https://sizning-sayt.com/webhook.php\n  yoki brauzerdan: ?action=set&url=https://sizning-sayt.com/webhook.php", 'err');
            break;
        }

        if (!str_starts_with($webhookUrl, 'https://')) {
            out("❌ Webhook URL https:// bilan boshlanishi SHART! (Telegram faqat HTTPS qabul qiladi)", 'err');
            break;
        }

        out("📡 Webhook o'rnatilmoqda: $webhookUrl");

        $result = apiCall('setWebhook', [
            'url'             => $webhookUrl,
            'allowed_updates' => ['message', 'channel_post', 'callback_query'],
            'drop_pending_updates' => true,
        ]);

        if ($result['ok'] ?? false) {
            out("✅ Webhook muvaffaqiyatli o'rnatildi!\n\nURL: $webhookUrl\n\nEndi bot webhook orqali ishlaydi.\nbot.php ni ishlatmaslik kerak.", 'ok');
        } else {
            out("❌ Xato: " . ($result['description'] ?? 'Noma\'lum xato'), 'err');
        }
        break;

    // ── Webhook o'chirish ──────────────────────────────
    case 'delete':
    case 'remove':
        out("🗑  Webhook o'chirilmoqda...");

        $result = apiCall('deleteWebhook', ['drop_pending_updates' => false]);

        if ($result['ok'] ?? false) {
            out("✅ Webhook o'chirildi.\n\nEndi long-polling (bot.php) bilan ishlashingiz mumkin.", 'ok');
        } else {
            out("❌ Xato: " . ($result['description'] ?? 'Noma\'lum xato'), 'err');
        }
        break;

    // ── Webhook ma'lumotlari ──────────────────────────
    case 'info':
    default:
        $result = apiCall('getWebhookInfo');

        if (!($result['ok'] ?? false)) {
            out("❌ API xatosi: " . ($result['description'] ?? '?'), 'err');
            break;
        }

        $info = $result['result'];
        $url  = $info['url'] ?? '';

        if (empty($url)) {
            out("ℹ️  Webhook hozir O'RNATILMAGAN\n\nBot long-polling rejimida ishlaydi (bot.php).", 'info');
        } else {
            $pending = $info['pending_update_count'] ?? 0;
            $lastErr = $info['last_error_message'] ?? '';
            $lastDate = isset($info['last_error_date'])
                ? date('d.m.Y H:i:s', $info['last_error_date'])
                : '';

            $msg  = "✅ Webhook FAOL\n\n";
            $msg .= "URL: $url\n";
            $msg .= "Kutayotgan yangilanishlar: $pending\n";
            if ($lastErr) {
                $msg .= "\n⚠️  Oxirgi xato ($lastDate):\n$lastErr";
            }
            out($msg, 'ok');
        }

        // Bot ma'lumotlari
        $me = apiCall('getMe');
        if ($me['ok'] ?? false) {
            $bot = $me['result'];
            out("🤖 Bot: @{$bot['username']} (ID: {$bot['id']})", 'info');
        }

        // Foydalanish yo'riqnomasi
        if (!$isCli) {
            $currentUrl = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['PHP_SELF'];
            $webhookPath = dirname($currentUrl) . '/webhook.php';
            echo "<div class='box'>";
            echo "<b>📌 Buyruqlar:</b><br><br>";
            echo "O'rnatish: <a href='?action=set&url=" . urlencode($webhookPath) . "' style='color:#64b5f6'>?action=set&url=$webhookPath</a><br>";
            echo "O'chirish: <a href='?action=delete' style='color:#ef9a9a'>?action=delete</a><br>";
            echo "Ma'lumot: <a href='?action=info' style='color:#a5d6a7'>?action=info</a>";
            echo "</div>";
        }

        break;
}

if (!$isCli) {
    echo "</body></html>";
}
