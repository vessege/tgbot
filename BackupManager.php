<?php

/**
 * Avtomatik backup tizimi
 * Har 3 kunda bazani SQL dump qilib adminга yuboradi
 */
class BackupManager
{
    private PDO    $db;
    private string $backupDir;

    public function __construct()
    {
        $this->db        = Database::getInstance();
        $this->backupDir = __DIR__ . '/../backups';

        if (!is_dir($this->backupDir)) {
            mkdir($this->backupDir, 0755, true);
        }
    }

    /**
     * Oxirgi backup vaqtini tekshirish va kerak bo'lsa yuborish
     * Bot sikli har tekshirganda chaqiriladi
     */
    public function checkAndRun(): void
    {
        $lastBackup = $this->getLastBackupTime();
        $now        = time();
        $interval   = 3 * 24 * 3600; // 3 kun

        if ($now - $lastBackup >= $interval) {
            botLog("Backup vaqti keldi, boshlanmoqda...");
            $this->runBackup();
        }
    }

    /**
     * Backupni bajarish va adminlarga yuborish
     */
    public function runBackup(): void
    {
        $date     = date('Y-m-d_H-i');
        $filename = "backup_{$date}.sql";
        $filepath = $this->backupDir . '/' . $filename;

        // SQL dump yaratish
        $ok = $this->createSqlDump($filepath);

        if (!$ok || !file_exists($filepath)) {
            botLog("Backup yaratishda xato!");
            return;
        }

        $size = $this->formatSize(filesize($filepath));
        botLog("Backup yaratildi: $filename ($size)");

        // Adminlarga yuborish
        $stats   = $this->getStats();
        $caption = "🗄 <b>Avtomatik backup</b>\n\n"
                 . "📅 Sana: " . date('d.m.Y H:i') . "\n"
                 . "📦 Hajm: $size\n\n"
                 . "📊 <b>Ma'lumotlar:</b>\n"
                 . "🎬 Filmlar: {$stats['films']}\n"
                 . "📹 Qismlar: {$stats['episodes']}\n"
                 . "👥 Foydalanuvchilar: {$stats['users']}\n\n"
                 . "♻️ Tiklash uchun:\n"
                 . "<code>mariadb -u root -p telegram_bot &lt; backup.sql</code>";

        $sent = false;
        foreach (ADMIN_IDS as $adminId) {
            $result = $this->sendFile((int)$adminId, $filepath, $filename, $caption);
            if ($result) $sent = true;
        }

        if ($sent) {
            $this->saveLastBackupTime();
            botLog("Backup adminlarga yuborildi.");
        }

        // Eski backuplarni tozalash (5 tadan ko'p bo'lsa)
        $this->cleanOldBackups();
    }

    /**
     * PHP orqali SQL dump yaratish (mysqldump o'rniga)
     * Termuxda mysqldump yo'q bo'lishi mumkin
     */
    private function createSqlDump(string $filepath): bool
    {
        $tables = ['films', 'seasons', 'episodes', 'users', 'bot_state', 'search_log', 'broadcast_queue'];

        $sql  = "-- Telegram Bot Backup\n";
        $sql .= "-- Sana: " . date('Y-m-d H:i:s') . "\n";
        $sql .= "-- ==========================================\n\n";
        $sql .= "SET NAMES utf8mb4;\n";
        $sql .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";

        foreach ($tables as $table) {
            try {
                $sql .= $this->dumpTable($table);
            } catch (PDOException $e) {
                botLog("Dump xatosi ($table): " . $e->getMessage());
            }
        }

        $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";

        return file_put_contents($filepath, $sql) !== false;
    }

    private function dumpTable(string $table): string
    {
        $sql = "-- Table: $table\n";
        $sql .= "TRUNCATE TABLE `$table`;\n";

        $rows = $this->db->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rows)) {
            return $sql . "\n";
        }

        $columns = '`' . implode('`, `', array_keys($rows[0])) . '`';
        $sql    .= "INSERT INTO `$table` ($columns) VALUES\n";

        $values = [];
        foreach ($rows as $row) {
            $escaped = array_map(function ($val) {
                if ($val === null) return 'NULL';
                return "'" . addslashes((string)$val) . "'";
            }, $row);
            $values[] = '(' . implode(', ', $escaped) . ')';
        }

        $sql .= implode(",\n", $values) . ";\n\n";
        return $sql;
    }

    /**
     * Faylni Telegram ga yuborish
     */
    private function sendFile(int $chatId, string $filePath, string $fileName, string $caption): bool
    {
        $ch = curl_init(TELEGRAM_API . '/sendDocument');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => [
                'chat_id'  => $chatId,
                'caption'  => mb_substr($caption, 0, 1024),
                'parse_mode' => 'HTML',
                'document' => new CURLFile($filePath, 'application/sql', $fileName),
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
        ]);

        $response = curl_exec($ch);
        $data     = json_decode((string)$response, true);
        return $data['ok'] ?? false;
    }

    /**
     * Eski backuplarni o'chirish (faqat 5 tasi qoladi)
     */
    private function cleanOldBackups(): void
    {
        $files = glob($this->backupDir . '/backup_*.sql');
        if (!$files || count($files) <= 5) return;

        sort($files);
        $toDelete = array_slice($files, 0, count($files) - 5);
        foreach ($toDelete as $file) {
            @unlink($file);
            botLog("Eski backup o'chirildi: " . basename($file));
        }
    }

    private function getLastBackupTime(): int
    {
        try {
            $stmt = $this->db->prepare("SELECT `value` FROM bot_state WHERE `key` = 'last_backup'");
            $stmt->execute();
            $row = $stmt->fetch();
            return $row ? (int)$row['value'] : 0;
        } catch (PDOException $e) { return 0; }
    }

    private function saveLastBackupTime(): void
    {
        $this->db->prepare("
            INSERT INTO bot_state (`key`, `value`) VALUES ('last_backup', ?)
            ON DUPLICATE KEY UPDATE `value` = ?
        ")->execute([time(), time()]);
    }

    private function getStats(): array
    {
        return [
            'films'    => $this->db->query("SELECT COUNT(*) FROM films")->fetchColumn(),
            'episodes' => $this->db->query("SELECT COUNT(*) FROM episodes")->fetchColumn(),
            'users'    => $this->db->query("SELECT COUNT(*) FROM users WHERE is_blocked=0")->fetchColumn(),
        ];
    }

    private function formatSize(int $bytes): string
    {
        if ($bytes >= 1_048_576) return round($bytes / 1_048_576, 1) . ' MB';
        if ($bytes >= 1_024)     return round($bytes / 1_024, 1) . ' KB';
        return $bytes . ' B';
    }
}
