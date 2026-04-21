<?php

/**
 * Broadcast tizimi
 * 100k+ foydalanuvchiga tez yuborish uchun:
 * - Batch (to'plamda) ishlaydi
 * - Rate limit: 30 xabar/soniya
 * - Bloklangan foydalanuvchilarni avtomatik belgilaydi
 * - Progress kuzatish
 */
class Broadcaster
{
    private PDO $db;

    // Telegram rate limit: 30 req/sec
    private const BATCH_SIZE    = 25;   // Har partiyada nechta
    private const BATCH_DELAY   = 1000000; // 1 soniya (microsecond)
    private const RETRY_DELAY   = 5;    // 429 xatoda kutish (soniya)

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Foydalanuvchini saqlash/yangilash
     */
    public function saveUser(array $from): void
    {
        try {
            $this->db->prepare("
                INSERT INTO users (id, username, first_name, last_seen)
                VALUES (?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    username   = VALUES(username),
                    first_name = VALUES(first_name),
                    last_seen  = NOW(),
                    is_blocked = 0
            ")->execute([
                $from['id'],
                $from['username']   ?? '',
                $from['first_name'] ?? '',
            ]);
        } catch (PDOException $e) {
            botLog("saveUser xatosi: " . $e->getMessage());
        }
    }

    /**
     * Broadcast navbatiga qo'shish
     */
    public function queueBroadcast(string $message): int
    {
        // Oldingi pending larni o'chirish
        $this->db->exec("DELETE FROM broadcast_queue WHERE status = 'pending'");

        // Barcha foydalanuvchilarni navbatga qo'shish
        $stmt = $this->db->prepare("
            INSERT INTO broadcast_queue (user_id, message)
            SELECT id, ? FROM users WHERE is_blocked = 0
        ");
        $stmt->execute([$message]);

        return (int)$this->db->lastInsertId()
            ? (int)$this->db->query("SELECT COUNT(*) FROM broadcast_queue WHERE status='pending'")->fetchColumn()
            : 0;
    }

    /**
     * Broadcast navbatini bajarish (background)
     * Bu funksiya alohida jarayonda ishlatilishi kerak
     */
    public function processBroadcast(int|string $adminChatId): void
    {
        $total   = (int)$this->db->query("SELECT COUNT(*) FROM broadcast_queue WHERE status='pending'")->fetchColumn();
        $sent    = 0;
        $failed  = 0;

        botLog("Broadcast boshlandi: $total ta foydalanuvchi");

        while (true) {
            // Batch olish
            $stmt = $this->db->prepare("
                SELECT id, user_id, message
                FROM broadcast_queue
                WHERE status = 'pending'
                ORDER BY id
                LIMIT " . self::BATCH_SIZE
            );
            $stmt->execute();
            $batch = $stmt->fetchAll();

            if (empty($batch)) break;

            $ids = array_column($batch, 'id');

            foreach ($batch as $item) {
                $result = $this->sendToUser($item['user_id'], $item['message']);

                if ($result === 'ok') {
                    $sent++;
                    $this->updateStatus($item['id'], 'sent');
                } elseif ($result === 'blocked') {
                    $failed++;
                    $this->updateStatus($item['id'], 'failed');
                    $this->markBlocked($item['user_id']);
                } elseif ($result === 'rate_limit') {
                    // 429 — kutish
                    botLog("Rate limit! $sent yuborildi, kutilmoqda...");
                    sleep(self::RETRY_DELAY);
                    // Bu itemni qayta urinish
                    continue;
                } else {
                    $failed++;
                    $this->updateStatus($item['id'], 'failed');
                }
            }

            // Har 1000 ta da progress yuborish
            if ($sent % 1000 === 0 && $sent > 0) {
                $pct = round($sent / $total * 100);
                TelegramAPI::sendMessage($adminChatId,
                    "📤 Broadcast: $sent/$total ($pct%) yuborildi..."
                );
            }

            // Rate limit uchun kutish
            usleep(self::BATCH_DELAY);
        }

        // Yakuniy hisobot
        TelegramAPI::sendMessage($adminChatId,
            "✅ <b>Broadcast tugadi!</b>\n\n"
            . "📤 Yuborildi: <b>$sent</b>\n"
            . "❌ Xato: <b>$failed</b>\n"
            . "👥 Jami: <b>$total</b>"
        );

        botLog("Broadcast tugadi: sent=$sent, failed=$failed");
    }

    /**
     * Foydalanuvchiga xabar yuborish
     * return: 'ok' | 'blocked' | 'rate_limit' | 'error'
     */
    private function sendToUser(int $userId, string $message): string
    {
        $result = TelegramAPI::callRaw('sendMessage', [
            'chat_id'    => $userId,
            'text'       => $message,
            'parse_mode' => 'HTML',
        ]);

        if ($result === null) return 'error';
        if ($result === 'blocked') return 'blocked';
        if ($result === 'rate_limit') return 'rate_limit';
        return 'ok';
    }

    private function updateStatus(int $queueId, string $status): void
    {
        $this->db->prepare("
            UPDATE broadcast_queue SET status = ?, sent_at = NOW() WHERE id = ?
        ")->execute([$status, $queueId]);
    }

    private function markBlocked(int $userId): void
    {
        $this->db->prepare("UPDATE users SET is_blocked = 1 WHERE id = ?")->execute([$userId]);
    }

    /**
     * Statistika
     */
    public function getUserCount(): int
    {
        return (int)$this->db->query("SELECT COUNT(*) FROM users WHERE is_blocked = 0")->fetchColumn();
    }

    public function getBroadcastStatus(): array
    {
        $row = $this->db->query("
            SELECT
                SUM(status='pending') as pending,
                SUM(status='sent')    as sent,
                SUM(status='failed')  as failed
            FROM broadcast_queue
        ")->fetch();
        return $row ?: ['pending' => 0, 'sent' => 0, 'failed' => 0];
    }
}
