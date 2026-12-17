CREATE DATABASE IF NOT EXISTS game_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE game_db;

CREATE TABLE IF NOT EXISTS cards (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    rarity VARCHAR(10) NOT NULL,
    weight INT NOT NULL DEFAULT 10,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS user_cards (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    card_id INT NOT NULL,
    acquired_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (card_id) REFERENCES cards(id) ON DELETE CASCADE
);

INSERT INTO cards (name, rarity, weight) VALUES
('伝説のドラゴン', 'SSR', 5),
('炎の騎士', 'SR', 20),
('水のエルフ', 'SR', 20),
('見習い魔法使い', 'R', 55),
('スライム', 'R', 100);

INSERT INTO user_cards (user_id, card_id) VALUES
(1, 4),
(1, 5);