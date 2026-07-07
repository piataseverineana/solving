-- Chess Solving Contest - Schema Baza de Date
-- Ruleaza prin phpMyAdmin (tab SQL) sau CLI:
--   mysql -u sahclubdrobeta -p sahclubdrobeta_solving < install.sql
--
-- IMPORTANT: Baza de date 'sahclubdrobeta_solving' trebuie creata in prealabil din cPanel
-- (pe hosting-ul shared se creeaza din cPanel > MySQL Databases)

-- Utilizatori
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    reset_token VARCHAR(64) NULL DEFAULT NULL,
    reset_token_expires DATETIME NULL DEFAULT NULL,
    total_score INT DEFAULT 0,
    total_attempted INT DEFAULT 0,
    total_correct INT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Probleme importate din YACPDB
CREATE TABLE IF NOT EXISTS puzzles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    yacpdb_id INT NOT NULL,
    category VARCHAR(20) NOT NULL DEFAULT 'mat2',
    fen VARCHAR(200) NOT NULL,
    solution_move VARCHAR(20) NOT NULL,
    solution_from VARCHAR(5) NOT NULL,
    solution_to VARCHAR(5) NOT NULL,
    solution_full TEXT,
    authors VARCHAR(500),
    source_info VARCHAR(500),
    difficulty TINYINT DEFAULT 1,
    used TINYINT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_yacpdb_cat (yacpdb_id, category)
) ENGINE=InnoDB;

-- Problemele zilei (5 probleme selectate zilnic per categorie la 02:00 GMT)
CREATE TABLE IF NOT EXISTS daily_puzzles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    puzzle_date DATE NOT NULL,
    category VARCHAR(20) NOT NULL DEFAULT 'mat2',
    puzzle_id INT NOT NULL,
    puzzle_order TINYINT NOT NULL,
    UNIQUE KEY uniq_date_cat_order (puzzle_date, category, puzzle_order),
    FOREIGN KEY (puzzle_id) REFERENCES puzzles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Sesiuni zilnice (o singura sesiune per utilizator per zi per categorie)
CREATE TABLE IF NOT EXISTS daily_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    session_date DATE NOT NULL,
    category VARCHAR(20) NOT NULL DEFAULT 'mat2',
    score INT DEFAULT 0,
    current_puzzle_order TINYINT DEFAULT 1,
    started_at DATETIME,
    completed_at DATETIME,
    total_time_seconds INT DEFAULT 0,
    puzzle_views INT DEFAULT 0,
    UNIQUE KEY uniq_user_date_cat (user_id, session_date, category),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Raspunsuri per problema zilnica
CREATE TABLE IF NOT EXISTS daily_answers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    daily_puzzle_id INT NOT NULL,
    user_move_from VARCHAR(10),
    user_move_to VARCHAR(10),
    is_correct TINYINT DEFAULT 0,
    points_earned INT DEFAULT 0,
    time_spent_seconds INT DEFAULT 0,
    answered_at DATETIME,
    UNIQUE KEY uniq_session_puzzle (session_id, daily_puzzle_id),
    FOREIGN KEY (session_id) REFERENCES daily_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (daily_puzzle_id) REFERENCES daily_puzzles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Indexuri pentru performanta
CREATE INDEX idx_users_score ON users(total_score DESC);
CREATE INDEX idx_puzzles_category ON puzzles(category, used);
CREATE INDEX idx_daily_puzzles_date_cat ON daily_puzzles(puzzle_date, category);
CREATE INDEX idx_daily_sessions_date ON daily_sessions(session_date, category);
CREATE INDEX idx_daily_sessions_user ON daily_sessions(user_id);

-- ============================================================
-- MIGRARE baze de date EXISTENTE (ruleaza manual in phpMyAdmin):
-- ============================================================
-- ALTER TABLE puzzles ADD COLUMN category VARCHAR(20) NOT NULL DEFAULT 'mat2' AFTER yacpdb_id;
-- ALTER TABLE puzzles DROP INDEX yacpdb_id;
-- ALTER TABLE puzzles ADD UNIQUE KEY uniq_yacpdb_cat (yacpdb_id, category);
-- CREATE INDEX idx_puzzles_category ON puzzles(category, used);
--
-- ALTER TABLE daily_puzzles ADD COLUMN category VARCHAR(20) NOT NULL DEFAULT 'mat2' AFTER puzzle_date;
-- ALTER TABLE daily_puzzles DROP INDEX uniq_date_order;
-- ALTER TABLE daily_puzzles ADD UNIQUE KEY uniq_date_cat_order (puzzle_date, category, puzzle_order);
--
-- ALTER TABLE daily_sessions ADD COLUMN category VARCHAR(20) NOT NULL DEFAULT 'mat2' AFTER session_date;
-- ALTER TABLE daily_sessions DROP INDEX uniq_user_date;
-- ALTER TABLE daily_sessions ADD UNIQUE KEY uniq_user_date_cat (user_id, session_date, category);
--
-- Recuperare parola (ruleaza in phpMyAdmin daca baza de date exista deja):
-- ALTER TABLE users ADD COLUMN reset_token VARCHAR(64) NULL DEFAULT NULL AFTER password_hash;
-- ALTER TABLE users ADD COLUMN reset_token_expires DATETIME NULL DEFAULT NULL AFTER reset_token;
