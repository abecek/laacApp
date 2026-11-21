-- Install in the game database with TFS stopped. Independent of the LAAC bridge schema.
CREATE TABLE IF NOT EXISTS engine_operations (
    id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    operation VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    request_data TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    result_state VARCHAR(16) CHARACTER SET ascii NOT NULL,
    result_code VARCHAR(64) CHARACTER SET ascii NOT NULL,
    result_data TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    INDEX engine_operations_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS engine_bank_reservations (
    id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    player_id INT UNSIGNED NOT NULL,
    account_id INT UNSIGNED NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    state VARCHAR(16) CHARACTER SET ascii NOT NULL,
    type VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    last_operation_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    updated_at BIGINT UNSIGNED NOT NULL,
    INDEX engine_bank_holder (account_id, player_id, state)
) ENGINE=InnoDB;

-- No cascading FK: deleting a player must not erase escrow or evidence needed for recovery.
-- No automatic pruning: request IDs and terminal reservation IDs must never become reusable.
