-- Engine writes periodic numeric snapshots; LAAC needs SELECT only.
CREATE TABLE IF NOT EXISTS laac_bridge_metrics (
    server_key VARCHAR(64) NOT NULL,
    profile VARCHAR(64) NOT NULL,
    checked_at BIGINT UNSIGNED NOT NULL,
    metrics LONGTEXT NOT NULL CHECK (JSON_VALID(metrics)),
    PRIMARY KEY (server_key, profile)
) ENGINE=InnoDB;
CREATE INDEX IF NOT EXISTS bridge_completed_metrics
    ON laac_bridge_commands (server_key, profile, completed_at);
