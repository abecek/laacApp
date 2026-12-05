CREATE TABLE IF NOT EXISTS laac_legacy_login_restrictions (
    id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    world_id TINYINT UNSIGNED NOT NULL,
    account_id INT UNSIGNED NOT NULL,
    character_id INT UNSIGNED NULL,
    reason VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    message VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL,
    priority INT UNSIGNED NOT NULL DEFAULT 0,
    INDEX character_login_restrictions_lookup (world_id, account_id, character_id, priority, id)
) ENGINE=InnoDB;

DELIMITER $$
CREATE OR REPLACE PROCEDURE laac_character_login_restriction_v1(
    IN command_id CHAR(26), IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64), IN is_online BOOLEAN, IN expected_world TINYINT UNSIGNED
)
SQL SECURITY INVOKER
action_body: BEGIN
    DECLARE body LONGTEXT DEFAULT NULL;
    DECLARE operation_name VARCHAR(64);
    DECLARE deadline BIGINT;
    DECLARE command_hash CHAR(64);
    DECLARE character_key INT UNSIGNED DEFAULT NULL;
    DECLARE account_key INT UNSIGNED DEFAULT 0;
    DECLARE matched_account INT UNSIGNED DEFAULT NULL;
    DECLARE matched_character INT UNSIGNED DEFAULT NULL;
    DECLARE old_name VARCHAR(255);
    DECLARE current_name VARCHAR(255);
    DECLARE new_name VARCHAR(255);
    DECLARE restriction_id CHAR(26);
    DECLARE restriction_reason VARCHAR(64);
    DECLARE player_message VARCHAR(255);
    DECLARE result VARCHAR(64) DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT c.payload,c.operation,c.expires_at,c.payload_hash INTO body,operation_name,deadline,command_hash
        FROM laac_bridge_commands c WHERE c.id=command_id AND c.protocol_version=1 AND c.state='queued'
        AND c.server_key=expected_server AND c.profile=expected_profile
        AND c.operation IN ('character.login.restrict.v1','character.login.release.v1','character.rename.v1')
        FOR UPDATE;
    IF body IS NULL THEN COMMIT; LEAVE action_body; END IF;
    IF deadline <= UNIX_TIMESTAMP() AND NOT (operation_name='character.login.restrict.v1'
        AND JSON_UNQUOTE(JSON_EXTRACT(body,'$.reason')) <=> 'security_report') THEN
        SET result='expired';
    ELSEIF BINARY SHA2(body,256) <> BINARY command_hash
        OR (JSON_TYPE(JSON_EXTRACT(body,'$.character_id')) <> 'NULL'
            AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.character_id')),'') NOT REGEXP '^[1-9][0-9]{0,9}$')
        OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.account_id')),'') NOT REGEXP '^[1-9][0-9]{0,9}$'
        OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.restriction_id')),'') NOT REGEXP '^[0-9A-HJKMNP-TV-Z]{26}$'
        OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.reason')),'') NOT REGEXP '^[a-z][a-z0-9_]{1,63}$'
        OR CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(body,'$.character_id')),'null') AS UNSIGNED)>4294967295
        OR CAST(JSON_UNQUOTE(JSON_EXTRACT(body,'$.account_id')) AS UNSIGNED)>4294967295 THEN
        SET result='invalid_payload';
    ELSE
        SET character_key=CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(body,'$.character_id')),'null') AS UNSIGNED);
        SET account_key=CAST(JSON_UNQUOTE(JSON_EXTRACT(body,'$.account_id')) AS UNSIGNED);
        SET restriction_id=JSON_UNQUOTE(JSON_EXTRACT(body,'$.restriction_id'));
        SET restriction_reason=JSON_UNQUOTE(JSON_EXTRACT(body,'$.reason'));
        IF operation_name <> 'character.login.release.v1' THEN
            IF character_key IS NULL AND restriction_reason='security_report' AND operation_name<>'character.rename.v1' THEN
                SELECT a.id INTO matched_account FROM accounts a WHERE a.id=account_key AND a.id<>1 AND a.group_id=1 FOR UPDATE;
                IF matched_account IS NULL THEN SET result='character_changed'; END IF;
            ELSE
                SELECT p.id,p.name INTO matched_character,current_name FROM players p
                    JOIN accounts a ON a.id=p.account_id WHERE p.id=character_key AND p.account_id=account_key
                    AND p.group_id=1 AND p.world_id=expected_world AND p.deleted=0 AND a.id<>1 AND a.group_id=1 FOR UPDATE;
                IF matched_character IS NULL THEN SET result='character_changed'; END IF;
            END IF;
        END IF;
    END IF;

    IF result IS NULL AND operation_name='character.login.restrict.v1' THEN
        IF CHAR_LENGTH(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.message')),'')) NOT BETWEEN 1 AND 255 THEN
            SET result='invalid_payload';
        ELSE
            SET player_message=JSON_UNQUOTE(JSON_EXTRACT(body,'$.message'));
            INSERT IGNORE INTO laac_legacy_login_restrictions (id,world_id,account_id,character_id,reason,message,priority)
                VALUES (restriction_id,expected_world,account_key,character_key,restriction_reason,player_message,
                    IF(restriction_reason='security_report',10,0));
            IF NOT EXISTS(SELECT 1 FROM laac_legacy_login_restrictions r WHERE r.id=restriction_id AND r.world_id=expected_world
                AND r.account_id=account_key AND (r.character_id <=> character_key) AND r.reason=restriction_reason) THEN
                SET result='restriction_changed';
            END IF;
        END IF;
    END IF;
    IF result IS NULL AND operation_name='character.rename.v1' THEN
        SET old_name=JSON_UNQUOTE(JSON_EXTRACT(body,'$.old_name'));
        SET new_name=JSON_UNQUOTE(JSON_EXTRACT(body,'$.name'));
        IF is_online OR EXISTS(SELECT 1 FROM players WHERE id=character_key AND online<>0) THEN
            SET result='character_online';
        ELSEIF NOT (BINARY current_name <=> BINARY old_name) OR NOT EXISTS(
            SELECT 1 FROM laac_legacy_login_restrictions r WHERE r.id=restriction_id AND r.world_id=expected_world
            AND r.account_id=account_key AND r.character_id=character_key AND r.reason='name_strike') THEN
            SET result='restriction_changed';
        ELSEIF new_name IS NULL OR new_name NOT REGEXP '^[A-Za-z][A-Za-z .''-]{0,254}$'
            OR BINARY new_name=BINARY current_name THEN
            SET result='invalid_payload';
        ELSEIF EXISTS(SELECT 1 FROM players p WHERE p.name=new_name AND p.id<>character_key) THEN
            SET result='name_taken';
        ELSE
            INSERT INTO player_namelocks(player_id,name,new_name,date) VALUES(character_key,old_name,new_name,UNIX_TIMESTAMP());
            UPDATE players SET name=new_name WHERE id=character_key;
        END IF;
    END IF;
    IF result IS NULL AND operation_name IN ('character.rename.v1','character.login.release.v1') THEN
        DELETE FROM laac_legacy_login_restrictions
            WHERE id=restriction_id AND world_id=expected_world AND account_id=account_key AND (character_id <=> character_key) AND reason=restriction_reason;
    END IF;
    UPDATE laac_bridge_commands SET state=IF(result IS NULL,'applied','rejected'),
        result_code=COALESCE(result,CASE operation_name WHEN 'character.rename.v1' THEN 'renamed'
            WHEN 'character.login.restrict.v1' THEN 'restricted' ELSE 'released' END),
        completed_at=UNIX_TIMESTAMP() WHERE id=command_id;
    COMMIT;
END$$
DELIMITER ;
