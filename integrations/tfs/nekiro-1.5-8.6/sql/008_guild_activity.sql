-- Install in the TFS database. Read-side refresh retries never replay a ban or a membership mutation.
CREATE TABLE IF NOT EXISTS laac_bridge_ban_guild_refresh (
    guild_id INT UNSIGNED NOT NULL,
    guild_created BIGINT UNSIGNED NOT NULL,
    last_attempt_at BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (guild_id, guild_created),
    INDEX refresh_pending (last_attempt_at)
) ENGINE=InnoDB;
