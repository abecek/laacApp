-- 3777 records multiple penalty types together. Only type 3 affects account login.
CREATE OR REPLACE SQL SECURITY INVOKER VIEW laac_legacy_account_bans AS
    SELECT value AS account_id,comment AS reason,added AS banned_at,GREATEST(0,expires) AS expires_at,
           admin_id AS banned_by FROM bans WHERE type=3 AND active=1;

-- Stock rows have no removal date. Capture subsequent transitions from both the engine and LAAC.
CREATE TABLE IF NOT EXISTS laac_legacy_ban_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,account_id INT UNSIGNED NOT NULL,reason TEXT NOT NULL,
    banned_at INT UNSIGNED NOT NULL,expired_at BIGINT UNSIGNED NOT NULL,banned_by INT UNSIGNED NOT NULL
) ENGINE=InnoDB;
DELIMITER $$
CREATE OR REPLACE TRIGGER laac_archive_account_ban AFTER UPDATE ON bans FOR EACH ROW
BEGIN
    IF OLD.type=3 AND OLD.active=1 AND NEW.active=0 THEN
        INSERT INTO laac_legacy_ban_history(account_id,reason,banned_at,expired_at,banned_by)
         VALUES(OLD.value,OLD.comment,OLD.added,IF(OLD.expires>0,LEAST(OLD.expires,UNIX_TIMESTAMP()),
             UNIX_TIMESTAMP()),OLD.admin_id);
    END IF;
END$$
DELIMITER ;
-- Install in the GAME database after 001_bridge.sql. No dynamic SQL; every command is an immutable whitelist.
CREATE TABLE IF NOT EXISTS laac_bridge_account_executions (
    command_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    account_id INT UNSIGNED NOT NULL,
    character_id INT UNSIGNED NULL,
    engine_instance VARCHAR(96) CHARACTER SET ascii NULL,
    sessions LONGTEXT NULL CHECK (sessions IS NULL OR JSON_VALID(sessions)),
    created_at BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

DELIMITER $$
CREATE OR REPLACE PROCEDURE laac_bridge_account_action_v1(
    IN requested_command CHAR(26), IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64), IN expected_world TINYINT UNSIGNED
)
SQL SECURITY INVOKER
command_body: BEGIN
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_operation VARCHAR(64);
    DECLARE v_body LONGTEXT;
    DECLARE v_hash CHAR(64);
    DECLARE v_deadline BIGINT;
    DECLARE v_account INT UNSIGNED;
    DECLARE v_character INT UNSIGNED DEFAULT NULL;
    DECLARE v_name VARCHAR(255) DEFAULT NULL;
    DECLARE v_email VARCHAR(255);
    DECLARE v_type INT;
    DECLARE v_before LONGTEXT;
    DECLARE v_after LONGTEXT;
    DECLARE v_current LONGTEXT DEFAULT NULL;
    DECLARE v_reason VARCHAR(255);
    DECLARE v_banned BIGINT UNSIGNED;
    DECLARE v_expiry BIGINT UNSIGNED;
    DECLARE v_moderator INT UNSIGNED;
    DECLARE v_rejection VARCHAR(64) DEFAULT NULL;
    DECLARE v_index INT DEFAULT 0;
    DECLARE v_key VARCHAR(32);
    DECLARE v_value LONGTEXT;
    DECLARE v_row LONGTEXT;
    DECLARE v_owns_transaction BOOLEAN DEFAULT FALSE;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        IF v_owns_transaction THEN ROLLBACK; END IF;
        RESIGNAL;
    END;
    IF @@in_transaction <> 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC account actions require a standalone CALL';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
        AND TABLE_NAME IN ('players','accounts','bans','laac_legacy_ban_history',
                          'laac_bridge_commands','laac_bridge_account_executions')) <> 6 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC account actions require transactional source tables';
    END IF;
    START TRANSACTION;
    SET v_owns_transaction = TRUE;
    SELECT state,operation,payload,payload_hash,expires_at INTO v_state,v_operation,v_body,v_hash,v_deadline
      FROM laac_bridge_commands WHERE id = requested_command AND server_key = expected_server
      AND profile = expected_profile AND protocol_version = 1
      AND operation IN ('account.ban.impose.v1','account.ban.shorten.v1','account.ban.lift.v1','character.kick.v1')
      FOR UPDATE;
    IF v_state IS NULL OR v_state <> 'queued' THEN COMMIT; LEAVE command_body; END IF;
    -- This row and the source mutation commit together. Never repeat the mutation after a lost acknowledgement.
    IF EXISTS (SELECT 1 FROM laac_bridge_account_executions e WHERE e.command_id = requested_command) THEN
        COMMIT; LEAVE command_body;
    END IF;
    IF BINARY SHA2(v_body,256) <> BINARY v_hash OR JSON_TYPE(v_body) <> 'OBJECT' THEN
        SET v_rejection = 'invalid_payload';
    ELSEIF v_deadline <= UNIX_TIMESTAMP() THEN SET v_rejection = 'expired';
    END IF;
    SET v_value = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.account_id'));
    IF v_value IS NULL OR v_value NOT REGEXP '^[1-9][0-9]{0,9}$' OR CAST(v_value AS UNSIGNED) > 4294967295
        OR JSON_TYPE(JSON_EXTRACT(v_body,'$.account_id')) <> 'STRING' THEN
        SET v_rejection = 'invalid_payload';
    ELSE SET v_account = CAST(v_value AS UNSIGNED);
    END IF;
    IF v_rejection IS NULL THEN
        SELECT a.name,a.email,a.group_id INTO v_name,v_email,v_type FROM accounts a WHERE a.id = v_account FOR UPDATE;
        IF v_name IS NULL OR v_type <> 1 OR v_account=1 THEN SET v_rejection = 'account_protected';
        ELSEIF NOT (BINARY SHA2(LOWER(TRIM(v_name)),256) <=> BINARY JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.name_hash')))
            OR NOT (BINARY SHA2(LOWER(TRIM(v_email)),256) <=> BINARY JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.email_hash'))) THEN
            SET v_rejection = 'identity_changed';
        END IF;
    END IF;
    IF v_rejection IS NULL AND v_operation = 'character.kick.v1' THEN
        SET v_value = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.character_id'));
        IF v_value IS NULL OR v_value NOT REGEXP '^[1-9][0-9]{0,9}$'
            OR CAST(v_value AS UNSIGNED) > 4294967295
            OR JSON_TYPE(JSON_EXTRACT(v_body,'$.character_id')) <> 'STRING' THEN
            SET v_rejection = 'invalid_payload';
        ELSE SET v_character = CAST(v_value AS UNSIGNED);
        END IF;
        IF v_rejection IS NULL AND NOT EXISTS (SELECT 1 FROM players p WHERE p.id = v_character
            AND p.account_id = v_account AND p.group_id=1 AND p.deleted=0 AND p.world_id=expected_world
            AND BINARY SHA2(LOWER(TRIM(p.name)),256) = BINARY JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.character_name_hash'))
            FOR UPDATE) THEN SET v_rejection = 'character_changed_or_protected';
        END IF;
    ELSEIF v_rejection IS NULL THEN
        IF EXISTS (SELECT 1 FROM players p WHERE p.account_id = v_account AND p.group_id <> 1
            FOR UPDATE) THEN SET v_rejection = 'account_protected'; END IF;
        SET v_before = JSON_EXTRACT(v_body,'$.before');
        SET v_after = JSON_EXTRACT(v_body,'$.after');
        IF v_before IS NULL OR v_after IS NULL THEN SET v_rejection = 'invalid_payload'; END IF;
        -- Validate numeric bounds before casts; reject truncation, objects, booleans and coerced negative values.
        WHILE v_index < 2 AND v_rejection IS NULL DO
            SET v_row = IF(v_index = 0,v_before,v_after);
            IF JSON_TYPE(v_row) <> 'NULL' THEN
                IF JSON_TYPE(v_row) <> 'OBJECT' OR JSON_LENGTH(v_row) <> 4
                    OR COALESCE(JSON_TYPE(JSON_EXTRACT(v_row,'$.reason')),'MISSING') <> 'STRING'
                    OR CHAR_LENGTH(JSON_UNQUOTE(JSON_EXTRACT(v_row,'$.reason'))) NOT BETWEEN 1 AND 255 THEN
                    SET v_rejection = 'invalid_payload';
                END IF;
                BEGIN
                    DECLARE v_number_index INT DEFAULT 0;
                    WHILE v_number_index < 3 AND v_rejection IS NULL DO
                        SET v_key = ELT(v_number_index + 1,'banned_at','expires_at','banned_by');
                        SET v_value = JSON_UNQUOTE(JSON_EXTRACT(v_row,CONCAT('$.',v_key)));
                        IF v_value IS NULL OR v_value NOT REGEXP '^[0-9]{1,10}$'
                            OR CAST(v_value AS UNSIGNED) > 4294967295
                            OR (v_key = 'banned_by' AND CAST(v_value AS UNSIGNED) = 0) THEN
                            SET v_rejection = 'invalid_payload';
                        END IF;
                        SET v_number_index = v_number_index + 1;
                    END WHILE;
                END;
            END IF;
            SET v_index = v_index + 1;
        END WHILE;
        SELECT JSON_OBJECT('reason',b.reason,'banned_at',b.banned_at,'expires_at',b.expires_at,
                           'banned_by',CAST(b.banned_by AS CHAR)) INTO v_current
          FROM laac_legacy_account_bans b WHERE b.account_id = v_account FOR UPDATE;
        IF v_rejection IS NULL THEN
            IF JSON_TYPE(v_before) = 'NULL' THEN
                IF v_current IS NOT NULL THEN SET v_rejection = 'ban_changed'; END IF;
            ELSEIF v_current IS NULL
                OR NOT (BINARY JSON_UNQUOTE(JSON_EXTRACT(v_before,'$.reason'))
                    <=> BINARY JSON_UNQUOTE(JSON_EXTRACT(v_current,'$.reason')))
                OR NOT (JSON_UNQUOTE(JSON_EXTRACT(v_before,'$.banned_at'))
                    <=> JSON_UNQUOTE(JSON_EXTRACT(v_current,'$.banned_at')))
                OR NOT (JSON_UNQUOTE(JSON_EXTRACT(v_before,'$.expires_at'))
                    <=> JSON_UNQUOTE(JSON_EXTRACT(v_current,'$.expires_at')))
                OR NOT (JSON_UNQUOTE(JSON_EXTRACT(v_before,'$.banned_by'))
                    <=> JSON_UNQUOTE(JSON_EXTRACT(v_current,'$.banned_by'))) THEN SET v_rejection = 'ban_changed';
            END IF;
        END IF;
        IF v_rejection IS NULL AND v_operation = 'account.ban.impose.v1' THEN
            IF JSON_TYPE(v_before) <> 'NULL' OR JSON_TYPE(v_after) <> 'OBJECT' THEN
                SET v_rejection = 'invalid_transition';
            END IF;
        ELSEIF v_rejection IS NULL THEN
            IF JSON_TYPE(v_before) <> 'OBJECT'
                OR (JSON_EXTRACT(v_before,'$.expires_at') <> 0
                    AND JSON_EXTRACT(v_before,'$.expires_at') < UNIX_TIMESTAMP()) THEN
                SET v_rejection = 'ban_inactive';
            ELSEIF v_operation = 'account.ban.lift.v1' AND JSON_TYPE(v_after) <> 'NULL' THEN
                SET v_rejection = 'invalid_transition';
            ELSEIF v_operation = 'account.ban.shorten.v1' AND (
                JSON_TYPE(v_after) <> 'OBJECT'
                OR NOT (BINARY JSON_UNQUOTE(JSON_EXTRACT(v_before,'$.reason'))
                    <=> BINARY JSON_UNQUOTE(JSON_EXTRACT(v_after,'$.reason')))
                OR NOT (JSON_UNQUOTE(JSON_EXTRACT(v_before,'$.banned_at'))
                    <=> JSON_UNQUOTE(JSON_EXTRACT(v_after,'$.banned_at')))
                OR NOT (JSON_UNQUOTE(JSON_EXTRACT(v_before,'$.banned_by'))
                    <=> JSON_UNQUOTE(JSON_EXTRACT(v_after,'$.banned_by')))
                OR JSON_EXTRACT(v_after,'$.expires_at') > 2147483647
                OR JSON_EXTRACT(v_after,'$.expires_at') <= UNIX_TIMESTAMP()
                OR (JSON_EXTRACT(v_before,'$.expires_at') <> 0
                    AND JSON_EXTRACT(v_after,'$.expires_at') >= JSON_EXTRACT(v_before,'$.expires_at'))
            ) THEN SET v_rejection = 'invalid_transition';
            END IF;
        END IF;
        IF v_rejection IS NULL AND JSON_TYPE(v_after) = 'OBJECT' THEN
            SET v_reason = JSON_UNQUOTE(JSON_EXTRACT(v_after,'$.reason'));
            SET v_banned = JSON_EXTRACT(v_after,'$.banned_at');
            SET v_expiry = JSON_EXTRACT(v_after,'$.expires_at');
            SET v_moderator = JSON_UNQUOTE(JSON_EXTRACT(v_after,'$.banned_by'));
            IF v_expiry > 2147483647 OR (v_expiry <> 0 AND v_expiry <= UNIX_TIMESTAMP()) THEN SET v_rejection = 'ban_inactive';
            ELSEIF v_operation = 'account.ban.impose.v1' AND NOT EXISTS (
                SELECT 1 FROM players p WHERE p.id = v_moderator AND p.group_id IN (4,5,6) AND p.deleted=0 AND p.world_id=expected_world FOR UPDATE
            ) THEN SET v_rejection = 'moderator_invalid';
            END IF;
        END IF;
    END IF;
    IF v_rejection IS NOT NULL THEN
        UPDATE laac_bridge_commands SET state = 'rejected',result_code = v_rejection,
            result_json = '{}',completed_at = UNIX_TIMESTAMP() WHERE id = requested_command;
        COMMIT; LEAVE command_body;
    END IF;
    IF v_operation = 'account.ban.impose.v1' THEN
        INSERT INTO bans(type,value,param,comment,added,expires,admin_id)
            VALUES(3,v_account,0,v_reason,v_banned,IF(v_expiry=0,-1,v_expiry),v_moderator);
    ELSEIF v_operation = 'account.ban.shorten.v1' THEN
        UPDATE bans SET expires=v_expiry WHERE type=3 AND active=1 AND value=v_account;
    ELSEIF v_operation = 'account.ban.lift.v1' THEN
        UPDATE bans SET active=0 WHERE type=3 AND active=1 AND value=v_account;
    END IF;
    INSERT INTO laac_bridge_account_executions(command_id,account_id,character_id,created_at)
        VALUES(requested_command,v_account,v_character,UNIX_TIMESTAMP());
    UPDATE laac_bridge_commands SET
        state = IF(v_operation IN ('account.ban.shorten.v1','account.ban.lift.v1'),'applied','queued'),
        result_code = IF(v_operation = 'character.kick.v1','kick_prepared','ban_committed'),
        result_json = JSON_OBJECT('ban_committed',IF(v_operation = 'character.kick.v1',0,1),
            'enforcement',IF(v_operation IN ('account.ban.shorten.v1','account.ban.lift.v1'),'not_required','pending')),
        completed_at = IF(v_operation IN ('account.ban.shorten.v1','account.ban.lift.v1'),UNIX_TIMESTAMP(),NULL)
      WHERE id = requested_command;
    COMMIT;
END$$
DELIMITER ;

