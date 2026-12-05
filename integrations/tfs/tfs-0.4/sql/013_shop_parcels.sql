-- A claim survives both an interrupted TFS tick and a replacement bridge command.
CREATE TABLE IF NOT EXISTS laac_legacy_shop_parcels (
    server_key VARCHAR(64) NOT NULL,
    delivery_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    claim CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    parcel_count SMALLINT UNSIGNED NOT NULL,
    town_name VARCHAR(255) NOT NULL,
    started_at BIGINT UNSIGNED NOT NULL,
    state ENUM('applying','delivered','review') NOT NULL,
    PRIMARY KEY (server_key, delivery_id)
) ENGINE=InnoDB;
