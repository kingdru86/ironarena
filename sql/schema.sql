CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  callsign VARCHAR(18) NOT NULL UNIQUE,
  username VARCHAR(18) NOT NULL UNIQUE,
  email VARCHAR(254) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  ip_hash CHAR(64) NULL,
  server_id VARCHAR(32) NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB;

-- Older installs allowed one account per address through a unique index.
ALTER TABLE users DROP INDEX IF EXISTS ip_hash;
CREATE INDEX IF NOT EXISTS users_ip ON users (ip_hash);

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

-- Wastelands. Timestamps are ISO-8601 UTC strings.
CREATE TABLE IF NOT EXISTS wl_locations (
  id CHAR(36) PRIMARY KEY,
  server_id VARCHAR(32) NOT NULL,
  name VARCHAR(80) NOT NULL,
  region VARCHAR(32) NOT NULL,
  kind VARCHAR(32) NOT NULL,
  description VARCHAR(600) NOT NULL,
  minimum_level INT NOT NULL DEFAULT 1,
  discovery_chance INT NOT NULL DEFAULT 100,
  visibility VARCHAR(12) NOT NULL DEFAULT 'draft',
  reveal_mode VARCHAR(8) NOT NULL DEFAULT 'rumor',
  reset_mode VARCHAR(8) NOT NULL DEFAULT 'never',
  created_by VARCHAR(40) NOT NULL,
  created_at VARCHAR(30) NOT NULL,
  updated_at VARCHAR(30) NOT NULL,
  KEY (server_id, visibility, region)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wl_discoveries (
  location_id CHAR(36) PRIMARY KEY,
  server_id VARCHAR(32) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  character_id CHAR(36) NOT NULL,
  character_name VARCHAR(40) NOT NULL,
  callsign VARCHAR(18) NOT NULL,
  discovered_at VARCHAR(30) NOT NULL,
  KEY (server_id, discovered_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wl_player_discoveries (
  user_id INT UNSIGNED NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  location_id CHAR(36) NOT NULL,
  character_id CHAR(36) NOT NULL,
  discovered_at VARCHAR(30) NOT NULL,
  PRIMARY KEY (user_id, server_id, location_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wl_cooldowns (
  user_id INT UNSIGNED NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  explored_at_ms BIGINT NOT NULL,
  PRIMARY KEY (user_id, server_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wl_scan_log (
  id CHAR(36) PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  character_id CHAR(36) NOT NULL,
  title VARCHAR(160) NOT NULL,
  detail TEXT NOT NULL,
  occurred_at VARCHAR(30) NOT NULL,
  KEY (user_id, server_id, character_id, occurred_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wl_events (
  event_key VARCHAR(100) PRIMARY KEY,
  server_id VARCHAR(32) NOT NULL,
  location_id CHAR(36) NULL,
  event_type VARCHAR(20) NOT NULL,
  title VARCHAR(160) NOT NULL,
  body VARCHAR(600) NOT NULL,
  occurred_at VARCHAR(30) NOT NULL,
  KEY (server_id, occurred_at),
  KEY (location_id, event_type)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wl_secret_branches (
  id CHAR(36) PRIMARY KEY,
  server_id VARCHAR(32) NOT NULL,
  parent_location_id CHAR(36) NOT NULL UNIQUE,
  name VARCHAR(80) NOT NULL,
  chance INT NULL,
  access_requirement VARCHAR(16) NOT NULL DEFAULT 'none',
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  revision INT NOT NULL DEFAULT 1,
  created_by VARCHAR(40) NOT NULL,
  created_at VARCHAR(30) NOT NULL,
  updated_at VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wl_secret_outcomes (
  branch_id CHAR(36) NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  character_id CHAR(36) NOT NULL,
  cycle VARCHAR(100) NOT NULL,
  revealed TINYINT(1) NOT NULL,
  rolled_at VARCHAR(30) NOT NULL,
  PRIMARY KEY (branch_id, character_id, cycle),
  KEY (user_id, server_id, character_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wl_dungeon_links (
  id CHAR(36) PRIMARY KEY,
  server_id VARCHAR(32) NOT NULL,
  source_location_id CHAR(36) NOT NULL UNIQUE,
  target_location_id CHAR(36) NOT NULL,
  chance INT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  revision INT NOT NULL DEFAULT 1,
  created_by VARCHAR(40) NOT NULL,
  created_at VARCHAR(30) NOT NULL,
  updated_at VARCHAR(30) NOT NULL,
  KEY (server_id, target_location_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wl_link_outcomes (
  link_id CHAR(36) NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  character_id CHAR(36) NOT NULL,
  cycle VARCHAR(100) NOT NULL,
  revealed TINYINT(1) NOT NULL,
  rolled_at VARCHAR(30) NOT NULL,
  PRIMARY KEY (link_id, character_id, cycle),
  KEY (user_id, server_id, character_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wl_secret_caches (
  id CHAR(36) PRIMARY KEY,
  server_id VARCHAR(32) NOT NULL,
  location_id CHAR(36) NOT NULL UNIQUE,
  chance INT NULL,
  scrap_amount INT NULL,
  grant_equipment TINYINT(1) NOT NULL DEFAULT 0,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  revision INT NOT NULL DEFAULT 1,
  created_by VARCHAR(40) NOT NULL,
  created_at VARCHAR(30) NOT NULL,
  updated_at VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wl_cache_outcomes (
  cache_id CHAR(36) NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  character_id CHAR(36) NOT NULL,
  cycle VARCHAR(100) NOT NULL,
  revealed TINYINT(1) NOT NULL,
  scrap_awarded INT NOT NULL DEFAULT 0,
  equipment_item_id VARCHAR(80) NULL,
  equipment_name VARCHAR(100) NULL,
  rolled_at VARCHAR(30) NOT NULL,
  PRIMARY KEY (cache_id, character_id, cycle),
  KEY (user_id, server_id, character_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wl_objectives (
  server_id VARCHAR(32) NOT NULL,
  location_id CHAR(36) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  character_id CHAR(36) NOT NULL,
  cycle VARCHAR(100) NOT NULL,
  objective VARCHAR(16) NOT NULL,
  earned_at VARCHAR(30) NOT NULL,
  PRIMARY KEY (server_id, location_id, character_id, cycle, objective),
  KEY (user_id, server_id, character_id)
) ENGINE=InnoDB;

-- Real-time arena results.
CREATE TABLE IF NOT EXISTS match_encounters (
  id CHAR(36) PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  pilot TINYINT UNSIGNED NOT NULL,
  character_id CHAR(36) NOT NULL,
  mode VARCHAR(12) NOT NULL,
  difficulty VARCHAR(10) NOT NULL,
  enemy_tier VARCHAR(10) NOT NULL,
  snapshot TEXT NOT NULL,
  started_ms BIGINT NOT NULL,
  expires_ms BIGINT NOT NULL,
  KEY (user_id, server_id, pilot),
  KEY (expires_ms)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS match_history (
  id CHAR(36) PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  pilot TINYINT UNSIGNED NOT NULL,
  summary TEXT NOT NULL,
  replay MEDIUMTEXT NULL,
  created_at VARCHAR(30) NOT NULL,
  loot_claimed_at VARCHAR(30) NULL,
  KEY (user_id, server_id, pilot, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS combat_records (
  user_id INT UNSIGNED NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  character_id CHAR(36) NOT NULL,
  encounters INT NOT NULL DEFAULT 0,
  wins INT NOT NULL DEFAULT 0,
  losses INT NOT NULL DEFAULT 0,
  draws INT NOT NULL DEFAULT 0,
  regular_kills INT NOT NULL DEFAULT 0,
  elite_kills INT NOT NULL DEFAULT 0,
  enhanced_kills INT NOT NULL DEFAULT 0,
  boss_kills INT NOT NULL DEFAULT 0,
  uber_kills INT NOT NULL DEFAULT 0,
  world_kills INT NOT NULL DEFAULT 0,
  total_damage DOUBLE NOT NULL DEFAULT 0,
  fastest_victory DOUBLE NULL,
  updated_at VARCHAR(30) NOT NULL,
  PRIMARY KEY (user_id, server_id, character_id)
) ENGINE=InnoDB;

-- AI pilots (slots 0-9) and agency rivals (slots 10-15).
CREATE TABLE IF NOT EXISTS ai_pilots (
  server_id VARCHAR(32) NOT NULL,
  slot TINYINT UNSIGNED NOT NULL,
  state MEDIUMTEXT NOT NULL,
  last_action_at VARCHAR(30) NOT NULL,
  PRIMARY KEY (server_id, slot)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ai_ticks (
  server_id VARCHAR(32) NOT NULL,
  kind VARCHAR(8) NOT NULL,
  next_tick_ms BIGINT NOT NULL,
  PRIMARY KEY (server_id, kind)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS agency_results (
  battle_id CHAR(36) PRIMARY KEY,
  server_id VARCHAR(32) NOT NULL,
  ai_slot TINYINT UNSIGNED NOT NULL,
  player_character_id CHAR(36) NOT NULL,
  agency_outcome VARCHAR(8) NOT NULL,
  completed_at VARCHAR(30) NOT NULL,
  KEY (server_id, ai_slot)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS friend_rooms (
  code CHAR(8) PRIMARY KEY,
  server_id VARCHAR(32) NOT NULL,
  host_user INT UNSIGNED NOT NULL,
  guest_user INT UNSIGNED NULL,
  host_build MEDIUMTEXT NOT NULL,
  guest_build MEDIUMTEXT NULL,
  guest_input TEXT NULL,
  guest_seq BIGINT NOT NULL DEFAULT 0,
  state MEDIUMTEXT NULL,
  state_seq BIGINT NOT NULL DEFAULT 0,
  status VARCHAR(10) NOT NULL,
  updated_ms BIGINT NOT NULL,
  expires_ms BIGINT NOT NULL,
  KEY (expires_ms)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
  id CHAR(36) PRIMARY KEY,
  actor_user_id INT UNSIGNED NOT NULL,
  action VARCHAR(48) NOT NULL,
  target_type VARCHAR(32) NOT NULL,
  target_id VARCHAR(100) NOT NULL,
  world_id VARCHAR(32) NULL,
  summary VARCHAR(255) NOT NULL,
  occurred_at VARCHAR(30) NOT NULL,
  KEY (occurred_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_ranks (
  id VARCHAR(36) PRIMARY KEY,
  name VARCHAR(32) NOT NULL,
  permissions TEXT NOT NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

INSERT IGNORE INTO staff_ranks(id,name,permissions,is_default) VALUES
  ('administrator','Administrator','[]',1),
  ('moderator','Moderator','[]',1),
  ('support','Support','[]',1);

CREATE TABLE IF NOT EXISTS staff_assignments (
  user_id INT UNSIGNED PRIMARY KEY,
  rank_id VARCHAR(36) NOT NULL,
  assigned_by INT UNSIGNED NOT NULL,
  assigned_at VARCHAR(30) NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS suspensions (
  user_id INT UNSIGNED PRIMARY KEY,
  reason VARCHAR(200) NOT NULL,
  suspended_by INT UNSIGNED NOT NULL,
  suspended_at VARCHAR(30) NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS account_notes (
  id CHAR(36) PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  author_user_id INT UNSIGNED NOT NULL,
  body VARCHAR(2000) NOT NULL,
  created_at VARCHAR(30) NOT NULL,
  KEY (user_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS system_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(16) NOT NULL,
  world_id VARCHAR(32) NULL,
  message VARCHAR(255) NOT NULL,
  occurred_at DATETIME NOT NULL,
  KEY (occurred_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS first_steps_visits (
  user_id INT UNSIGNED NOT NULL,
  server_id VARCHAR(32) NOT NULL,
  character_id CHAR(36) NOT NULL,
  PRIMARY KEY (user_id, server_id, character_id)
) ENGINE=InnoDB;
