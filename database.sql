-- Telegram Video Bot v2 - Ma'lumotlar bazasi
CREATE DATABASE IF NOT EXISTS telegram_bot CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE telegram_bot;

-- Filmlar jadvali
CREATE TABLE IF NOT EXISTS films (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(500) NOT NULL,
    description  TEXT DEFAULT '',
    year         VARCHAR(10) DEFAULT '',
    genre        VARCHAR(255) DEFAULT '',
    poster_file_id TEXT DEFAULT '',
    views        INT DEFAULT 0,
    created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
    FULLTEXT KEY ft_films (name, description, genre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mavsum jadvali
CREATE TABLE IF NOT EXISTS seasons (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    film_id       INT NOT NULL,
    season_number INT NOT NULL DEFAULT 1,
    UNIQUE KEY unique_season (film_id, season_number),
    FOREIGN KEY (film_id) REFERENCES films(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Qismlar jadvali
CREATE TABLE IF NOT EXISTS episodes (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    season_id      INT NOT NULL,
    episode_number INT NOT NULL DEFAULT 1,
    message_id     BIGINT NOT NULL,
    chat_id        BIGINT NOT NULL,
    file_id        TEXT NOT NULL,
    file_unique_id VARCHAR(255) NOT NULL,
    duration       INT DEFAULT 0,
    file_size      BIGINT DEFAULT 0,
    thumb_file_id  TEXT DEFAULT '',
    views          INT DEFAULT 0,
    created_at     DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_episode (season_id, episode_number),
    UNIQUE KEY unique_file (file_unique_id),
    FOREIGN KEY (season_id) REFERENCES seasons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bot holati (offset)
CREATE TABLE IF NOT EXISTS bot_state (
    `key`   VARCHAR(100) PRIMARY KEY,
    `value` TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Qidiruv tarixi
CREATE TABLE IF NOT EXISTS search_log (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     BIGINT NOT NULL,
    query       VARCHAR(500) NOT NULL,
    results     INT DEFAULT 0,
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Foydalanuvchilar jadvali
CREATE TABLE IF NOT EXISTS users (
    id         BIGINT PRIMARY KEY,
    username   VARCHAR(255) DEFAULT '',
    first_name VARCHAR(255) DEFAULT '',
    is_blocked TINYINT DEFAULT 0,
    joined_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_seen  DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Broadcast navbati
CREATE TABLE IF NOT EXISTS broadcast_queue (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    BIGINT NOT NULL,
    message    TEXT NOT NULL,
    status     ENUM('pending','sent','failed') DEFAULT 'pending',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    sent_at    DATETIME NULL,
    KEY idx_status (status),
    KEY idx_user   (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
