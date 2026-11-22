-- Install with TFS stopped. Ownership/receipts and bank escrow must all use InnoDB.
CREATE TABLE IF NOT EXISTS engine_house_claims (
    reservation_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    house_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    account_id INT UNSIGNED NOT NULL,
    house_kind VARCHAR(16) NOT NULL,
    guild_id INT UNSIGNED NOT NULL DEFAULT 0,
    auction_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    INDEX house_claim_capacity (account_id, player_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS engine_house_owners (
    house_id INT UNSIGNED NOT NULL PRIMARY KEY,
    player_id INT UNSIGNED NOT NULL,
    guild_id INT UNSIGNED NOT NULL DEFAULT 0,
    house_kind VARCHAR(16) NOT NULL,
    primary_price BIGINT UNSIGNED NOT NULL,
    acquisition_price BIGINT UNSIGNED NOT NULL,
    operation_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    acquired_at BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

-- Evidence has no cascading character/guild FK and must not be pruned to make a request reusable.
CREATE INDEX IF NOT EXISTS engine_house_guild_owner ON engine_house_owners (guild_id, house_kind);
