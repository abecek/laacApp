-- Run against the GAME database as an installation administrator, never as an app migration.
CREATE TABLE IF NOT EXISTS laac_bridge_commands (
    id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    protocol_version INT UNSIGNED NOT NULL,
    server_key VARCHAR(64) NOT NULL,
    profile VARCHAR(64) NOT NULL,
    operation VARCHAR(64) NOT NULL,
    payload LONGTEXT NOT NULL CHECK (JSON_VALID(payload)),
    payload_hash CHAR(64) CHARACTER SET ascii NOT NULL,
    state VARCHAR(16) NOT NULL DEFAULT 'queued',
    result_code VARCHAR(64) NULL,
    result_json LONGTEXT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    completed_at BIGINT UNSIGNED NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    last_attempt_at BIGINT UNSIGNED NOT NULL DEFAULT 0,
    INDEX bridge_pending (server_key, profile, state, last_attempt_at, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS laac_bridge_status (
    server_key VARCHAR(64) PRIMARY KEY,
    profile VARCHAR(64) NOT NULL,
    protocol_version INT UNSIGNED NOT NULL,
    bridge_version VARCHAR(32) NOT NULL,
    capabilities LONGTEXT NOT NULL CHECK (JSON_VALID(capabilities)),
    checked_at BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

-- Active LAAC restrictions; releasing one operation deletes only that restriction.
CREATE TABLE IF NOT EXISTS laac_character_login_restrictions (
    id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    account_id INT UNSIGNED NOT NULL,
    character_id INT UNSIGNED NULL,
    reason VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    message VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL,
    priority INT UNSIGNED NOT NULL DEFAULT 0,
    INDEX character_login_restrictions_lookup (account_id, character_id, priority, id)
) ENGINE=InnoDB;
