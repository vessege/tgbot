<?php

class TelegramAPI
{
    public static function call(string $method, array $params = []): ?array
    {
        $ch = curl_init(TELEGRAM_API . '/' . $method);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($params),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 35,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $response = curl_exec($ch);
        $error    = curl_error($ch);

        if ($error) { botLog("cURL xatosi ($method): $error"); return null; }
        if (!$response) return null;

        $data = json_decode((string)$response, true);
        if (!is_array($data) || !($data['ok'] ?? false)) {
            botLog("API xatosi ($method): " . ($data['description'] ?? '?'));
            return null;
        }
        $result = $data['result'];
        if ($result === true) return [];
        return is_array($result) ? $result : null;
    }

    public static function getUpdates(int $offset = 0, int $timeout = 30): array
    {
        return self::call('getUpdates', [
            'offset'          => $offset,
            'timeout'         => $timeout,
            'limit'           => 100,
            'allowed_updates' => ['message', 'channel_post', 'callback_query'],
        ]) ?? [];
    }

    public static function sendMessage(int|string $chatId, string $text, array $extra = []): ?array
    {
        return self::call('sendMessage', array_merge([
            'chat_id'    => $chatId,
            'text'       => $text,
            'parse_mode' => 'HTML',
        ], $extra));
    }

    public static function editMessageText(int|string $chatId, int $messageId, string $text, array $extra = []): ?array
    {
        return self::call('editMessageText', array_merge([
            'chat_id'    => $chatId,
            'message_id' => $messageId,
            'text'       => $text,
            'parse_mode' => 'HTML',
        ], $extra));
    }

    public static function sendVideo(int|string $chatId, string $fileId, string $caption = '', array $extra = []): ?array
    {
        return self::call('sendVideo', array_merge([
            'chat_id'            => $chatId,
            'video'              => $fileId,
            'caption'            => mb_substr($caption, 0, 1024),
            'parse_mode'         => 'HTML',
            'supports_streaming' => true,
        ], $extra));
    }

    public static function copyMessage(int|string $toChatId, int|string $fromChatId, int $messageId): ?array
    {
        return self::call('copyMessage', [
            'chat_id'      => $toChatId,
            'from_chat_id' => $fromChatId,
            'message_id'   => $messageId,
        ]);
    }

    public static function answerCallback(string $id, string $text = '', bool $alert = false): void
    {
        self::call('answerCallbackQuery', ['callback_query_id' => $id, 'text' => $text, 'show_alert' => $alert]);
    }

    public static function deleteMessage(int|string $chatId, int $messageId): void
    {
        self::call('deleteMessage', ['chat_id' => $chatId, 'message_id' => $messageId]);
    }

    public static function getMe(): ?array { return self::call('getMe'); }

    /**
     * Broadcast uchun: xato turini qaytaradi
     * return: array|'blocked'|'rate_limit'|null
     */
    public static function callRaw(string $method, array $params = []): array|string|null
    {
        $ch = curl_init(TELEGRAM_API . '/' . $method);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($params),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $response = curl_exec($ch);
        if (!$response) return null;

        $data = json_decode((string)$response, true);
        if (!is_array($data)) return null;

        if ($data['ok'] ?? false) return $data['result'] ?? [];

        $errCode = $data['error_code'] ?? 0;
        $desc    = $data['description'] ?? '';

        // Foydalanuvchi botni bloklagan
        if ($errCode === 403 || str_contains($desc, 'blocked') || str_contains($desc, 'deactivated')) {
            return 'blocked';
        }
        // Rate limit
        if ($errCode === 429) {
            return 'rate_limit';
        }

        return null;
    }
}
