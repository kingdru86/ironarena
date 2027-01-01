CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  callsign VARCHAR(18) NOT NULL UNIQUE,
  username VARCHAR(18) NOT NULL UNIQUE,
  email VARCHAR(254) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  ip_hash CHAR(64) NULL UNIQUE,
  server_id VARCHAR(32) NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS servers (
  id VARCHAR(32) PRIMARY KEY,
  mode ENUM('seasonal','blitz','eternal') NOT NULL,
  round_no INT UNSIGNED NOT NULL DEFAULT 1,
  started_at DATETIME NOT NULL,
  ends_at DATETIME NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  KEY (is_active, mode)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS saves (
  user_id INT UNSIGNED NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  payload LONGTEXT NOT NULL,
  revision INT UNSIGNED NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (user_id, server_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Vault contents kept while a roster has no characters.
CREATE TABLE IF NOT EXISTS vaults (
  user_id INT UNSIGNED NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  payload LONGTEXT NOT NULL,
  PRIMARY KEY (user_id, server_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS play_context (
  user_id INT UNSIGNED NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  pilot TINYINT UNSIGNED NOT NULL,
  destination VARCHAR(32) NOT NULL,
  PRIMARY KEY (user_id, server_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS battles (
  id CHAR(36) PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  pilot TINYINT UNSIGNED NOT NULL,
  character_id CHAR(36) NOT NULL,
  state MEDIUMTEXT NOT NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  status VARCHAR(10) NOT NULL,
  outcome VARCHAR(10) NULL,
  claimed_at DATETIME NULL,
  updated_at DATETIME(6) NOT NULL,
  KEY (user_id, server_id, pilot, character_id, updated_at),
  KEY (updated_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
  attempt_key CHAR(64) NOT NULL,
  attempted_at DATETIME NOT NULL,
  KEY (attempt_key, attempted_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity (
  id VARCHAR(80) PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  server_id VARCHAR(32) NULL,
  pilot TINYINT UNSIGNED NULL,
  category VARCHAR(16) NOT NULL,
  title VARCHAR(160) NOT NULL,
  detail VARCHAR(255) NOT NULL,
  amount BIGINT NULL,
  unit VARCHAR(8) NULL,
  character_id CHAR(36) NULL,
  occurred_at DATETIME(6) NOT NULL,
  KEY (user_id, server_id, pilot, occurred_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS announcements (
  id CHAR(36) PRIMARY KEY,
  server_id VARCHAR(32) NULL,
  title VARCHAR(160) NOT NULL,
  body TEXT NOT NULL,
  published_at DATETIME NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS presence (
  user_id INT UNSIGNED PRIMARY KEY,
  server_id VARCHAR(32) NOT NULL,
  last_seen DATETIME NOT NULL,
  KEY (last_seen),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
