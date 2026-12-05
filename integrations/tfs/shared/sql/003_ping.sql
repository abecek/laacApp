-- Optional diagnostic handler. Install in the GAME database after 001_bridge.sql; never alters game data.
DELIMITER $$
CREATE OR REPLACE PROCEDURE laac_bridge_ping_v1(
    IN command_id CHAR(26), IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64)
)
SQL SECURITY INVOKER
BEGIN
    IF @@in_transaction <> 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC bridge requires a standalone CALL';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'laac_bridge_commands' AND ENGINE = 'InnoDB') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC bridge requires a transactional command table';
    END IF;
    -- One atomic statement, no business writes or result sets. Terminal acknowledgements are immutable on replay.
    UPDATE laac_bridge_commands
       SET state = IF(expires_at <= UNIX_TIMESTAMP(), 'rejected', 'applied'),
           result_code = IF(expires_at <= UNIX_TIMESTAMP(), 'expired', 'pong'),
           result_json = '{}', completed_at = UNIX_TIMESTAMP()
     WHERE id = command_id AND server_key = expected_server AND profile = expected_profile
       AND protocol_version = 1 AND operation = 'bridge.ping.v1' AND state = 'queued'
       AND BINARY SHA2(payload, 256) = BINARY payload_hash;
END$$
DELIMITER ;
