<?php

class SearchEngine
{
    private PDO $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Film qidirish
     */
    public function searchFilms(string $query): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) return [];

        // 1. FULLTEXT
        try {
            $stmt = $this->db->prepare("
                SELECT *, MATCH(name, description, genre) AGAINST (? IN BOOLEAN MODE) AS score
                FROM films
                WHERE MATCH(name, description, genre) AGAINST (? IN BOOLEAN MODE)
                ORDER BY score DESC, views DESC
                LIMIT " . MAX_RESULTS
            );
            $stmt->execute([$query . '*', $query . '*']);
            $results = $stmt->fetchAll();
            if (!empty($results)) return $results;
        } catch (PDOException $e) {}

        // 2. LIKE
        $like = '%' . $query . '%';
        $stmt = $this->db->prepare("
            SELECT * FROM films
            WHERE name LIKE ? OR description LIKE ?
            ORDER BY views DESC, created_at DESC
            LIMIT " . MAX_RESULTS
        );
        $stmt->execute([$like, $like]);
        $results = $stmt->fetchAll();
        if (!empty($results)) return $results;

        // 3. Har bir so'z
        $words = array_filter(preg_split('/\s+/', $query), fn($w) => mb_strlen($w) >= 2);
        if (empty($words)) return [];

        $conds  = array_fill(0, count($words), "name LIKE ?");
        $params = array_map(fn($w) => '%' . $w . '%', $words);
        $stmt = $this->db->prepare(
            "SELECT * FROM films WHERE " . implode(' OR ', $conds) .
            " ORDER BY views DESC LIMIT " . MAX_RESULTS
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Film mavsumlarini olish
     */
    public function getSeasons(int $filmId): array
    {
        $stmt = $this->db->prepare("
            SELECT s.*, COUNT(e.id) as episode_count
            FROM seasons s
            LEFT JOIN episodes e ON e.season_id = s.id
            WHERE s.film_id = ?
            GROUP BY s.id
            ORDER BY s.season_number
        ");
        $stmt->execute([$filmId]);
        return $stmt->fetchAll();
    }

    /**
     * Mavsum qismlarini olish
     */
    public function getEpisodes(int $seasonId): array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM episodes WHERE season_id = ? ORDER BY episode_number
        ");
        $stmt->execute([$seasonId]);
        return $stmt->fetchAll();
    }

    /**
     * Bitta qismni olish
     */
    public function getEpisode(int $seasonId, int $episodeNum): ?array
    {
        $stmt = $this->db->prepare("
            SELECT e.*, s.film_id, s.season_number, f.name as film_name
            FROM episodes e
            JOIN seasons s ON s.id = e.season_id
            JOIN films f ON f.id = s.film_id
            WHERE e.season_id = ? AND e.episode_number = ?
            LIMIT 1
        ");
        $stmt->execute([$seasonId, $episodeNum]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Film to'liq ma'lumotlari
     */
    public function getFilm(int $filmId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM films WHERE id = ? LIMIT 1");
        $stmt->execute([$filmId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Eng ko'p ko'rilgan filmlar
     */
    public function getTopFilms(int $limit = 10): array
    {
        $stmt = $this->db->prepare("SELECT * FROM films ORDER BY views DESC LIMIT " . (int)$limit);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Barcha filmlar
     */
    public function getAllFilms(int $page = 1, int $perPage = 10): array
    {
        $offset = ($page - 1) * $perPage;
        $stmt = $this->db->prepare("
            SELECT f.*, COUNT(e.id) as total_episodes
            FROM films f
            LEFT JOIN seasons s ON s.film_id = f.id
            LEFT JOIN episodes e ON e.season_id = s.id
            GROUP BY f.id
            ORDER BY f.name
            LIMIT $perPage OFFSET $offset
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getTotalFilms(): int
    {
        return (int)$this->db->query("SELECT COUNT(*) FROM films")->fetchColumn();
    }

    /**
     * Ko'rishlar sonini oshirish
     */
    public function incrementViews(int $filmId, int $episodeId): void
    {
        $this->db->prepare("UPDATE films SET views = views + 1 WHERE id = ?")->execute([$filmId]);
        $this->db->prepare("UPDATE episodes SET views = views + 1 WHERE id = ?")->execute([$episodeId]);
    }

    /**
     * Qidiruv tarixi
     */
    public function logSearch(int $userId, string $query, int $count): void
    {
        try {
            $this->db->prepare("INSERT INTO search_log (user_id, query, results) VALUES (?, ?, ?)")
                     ->execute([$userId, $query, $count]);
        } catch (PDOException $e) {}
    }
}
