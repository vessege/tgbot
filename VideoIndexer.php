<?php

class VideoIndexer
{
    private PDO $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Kanal xabaridan video indekslash
     */
    public function index(array $message): bool
    {
        $video = $message['video'] ?? null;
        if (!$video) return false;

        $caption = trim($message['caption'] ?? '');
        [$filmName, $seasonNum, $episodeNum] = CaptionParser::parse($caption);

        if (!$filmName) {
            botLog("Caption tahlil qilinmadi: " . mb_substr($caption, 0, 50));
            return false;
        }

        try {
            // Film topish yoki yaratish
            $filmId = $this->findOrCreateFilm($filmName);

            // Mavsum topish yoki yaratish
            $seasonId = $this->findOrCreateSeason($filmId, $seasonNum);

            // Qism saqlash
            $this->saveEpisode($seasonId, $episodeNum, $message, $video);

            botLog("Indekslandi: '$filmName' $seasonNum-mavsum $episodeNum-qism");
            return true;

        } catch (PDOException $e) {
            botLog("DB xatosi (index): " . $e->getMessage() . " | filmName bytes: " . bin2hex(mb_substr($filmName, 0, 10)));
            return false;
        }
    }

    /**
     * Caption dan film nomi, mavsum, qism raqamini ajratish
     * Format:
     *   Film nomi
     *   1-qism
     *
     *   yoki:
     *   Film nomi
     *   2-mavsum 3-qism
     */
    private function parseCaption(string $caption): array
    {
        $lines = array_filter(array_map('trim', explode("\n", $caption)));
        $lines = array_values($lines);

        if (empty($lines)) return [null, 1, 1];

        $filmName   = null;
        $seasonNum  = 1;
        $episodeNum = 1;

        // Birinchi qator — film nomi (emoji va maxsus belgilarni tozalash)
        $filmName = $this->cleanName($lines[0]);

        // Qolgan qatorlardan mavsum va qism qidirish
        foreach ($lines as $line) {
            // "2-mavsum 3-qism" yoki "2-fasl 3-qism"
            if (preg_match('/(\d+)[-\s]*(mavsum|fasl|season)/ui', $line, $m)) {
                $seasonNum = (int)$m[1];
            }
            // "5-qism" yoki "episode 5" yoki "ep5"
            if (preg_match('/(\d+)[-\s]*(qism|episode|ep|series)/ui', $line, $m)) {
                $episodeNum = (int)$m[1];
            } elseif (preg_match('/(qism|episode|ep)\s*[-:]?\s*(\d+)/ui', $line, $m)) {
                $episodeNum = (int)$m[2];
            }
        }

        return [$filmName ?: null, $seasonNum, $episodeNum];
    }

    /**
     * Nomni emoji va ortiqcha belgilardan tozalash
     */
    private function cleanName(string $text): string
    {
        // Emoji olib tashlash
        $text = preg_replace('/[\x{1F000}-\x{1FFFF}]|[\x{2600}-\x{27FF}]|[\x{2B00}-\x{2BFF}]/u', '', $text);
        // ➺ → va boshqa maxsus belgilan
        $text = preg_replace('/[➺►▶»«\-–—|:]+/', ' ', $text);
        // Ko'p bo'shliq
        $text = preg_replace('/\s+/', ' ', $text);
        return trim($text);
    }

    private function findOrCreateFilm(string $name): int
    {
        // Case-insensitive qidirish
        $stmt = $this->db->prepare("SELECT id FROM films WHERE LOWER(name) = LOWER(?) LIMIT 1");
        $stmt->execute([$name]);
        $row = $stmt->fetch();

        if ($row) return (int)$row['id'];

        $stmt = $this->db->prepare("INSERT INTO films (name) VALUES (?)");
        $stmt->execute([$name]);
        return (int)$this->db->lastInsertId();
    }

    private function findOrCreateSeason(int $filmId, int $seasonNum): int
    {
        $stmt = $this->db->prepare("SELECT id FROM seasons WHERE film_id = ? AND season_number = ? LIMIT 1");
        $stmt->execute([$filmId, $seasonNum]);
        $row = $stmt->fetch();

        if ($row) return (int)$row['id'];

        $stmt = $this->db->prepare("INSERT INTO seasons (film_id, season_number) VALUES (?, ?)");
        $stmt->execute([$filmId, $seasonNum]);
        return (int)$this->db->lastInsertId();
    }

    private function saveEpisode(int $seasonId, int $episodeNum, array $message, array $video): void
    {
        $thumbFileId = $video['thumbnail']['file_id'] ?? $video['thumb']['file_id'] ?? '';

        $stmt = $this->db->prepare("
            INSERT INTO episodes
                (season_id, episode_number, message_id, chat_id, file_id, file_unique_id, duration, file_size, thumb_file_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                file_id = VALUES(file_id),
                message_id = VALUES(message_id),
                duration = VALUES(duration),
                file_size = VALUES(file_size)
        ");
        $stmt->execute([
            $seasonId,
            $episodeNum,
            $message['message_id'],
            $message['chat']['id'],
            $video['file_id'],
            $video['file_unique_id'],
            $video['duration']  ?? 0,
            $video['file_size'] ?? 0,
            $thumbFileId,
        ]);
    }

    public function getFilmCount(): int
    {
        return (int)$this->db->query("SELECT COUNT(*) FROM films")->fetchColumn();
    }

    public function getEpisodeCount(): int
    {
        return (int)$this->db->query("SELECT COUNT(*) FROM episodes")->fetchColumn();
    }
}
