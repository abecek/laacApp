CREATE TABLE IF NOT EXISTS laac_parcel_consumers (
    server_key VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL PRIMARY KEY,
    protocol SMALLINT UNSIGNED NOT NULL,
    heartbeat BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS laac_parcel_deliveries (
    delivery_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    server_key VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    account_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    town_id INT UNSIGNED NOT NULL,
    item_id SMALLINT UNSIGNED NOT NULL,
    units SMALLINT UNSIGNED NOT NULL,
    action_id BIGINT NULL,
    state ENUM('queued','applying','delivered','refused','review') NOT NULL DEFAULT 'queued',
    claim CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    started_at BIGINT UNSIGNED NULL,
    result_code VARCHAR(64) NULL,
    INDEX parcel_work (server_key, state, delivery_id)
) ENGINE=InnoDB;
