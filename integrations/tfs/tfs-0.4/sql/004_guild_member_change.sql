-- Install manually in the GAME database. Requires 001_bridge.sql and transactional TFS 0.4 rev. 3777 source tables.
DELIMITER $$
CREATE OR REPLACE PROCEDURE laac_bridge_guild_member_change_v1(
    IN command_id CHAR(26), IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64),
    IN checked_character BIGINT UNSIGNED, IN engine_offline BOOLEAN, IN expected_world TINYINT UNSIGNED
)
SQL SECURITY INVOKER
command_body: BEGIN
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_operation VARCHAR(64);
    DECLARE v_body LONGTEXT;
    DECLARE v_hash CHAR(64);
    DECLARE v_deadline BIGINT;
    DECLARE v_action VARCHAR(16);
    DECLARE v_keys LONGTEXT;
    DECLARE v_key VARCHAR(32);
    DECLARE v_value VARCHAR(255);
    DECLARE v_index INT DEFAULT 0;
    DECLARE v_target BIGINT UNSIGNED;
    DECLARE v_account BIGINT UNSIGNED;
    DECLARE v_actor BIGINT UNSIGNED;
    DECLARE v_actor_account BIGINT UNSIGNED;
    DECLARE v_guild BIGINT UNSIGNED;
    DECLARE v_created BIGINT UNSIGNED;
    DECLARE v_expected_owner BIGINT UNSIGNED;
    DECLARE v_expected_rank BIGINT UNSIGNED;
    DECLARE v_owner BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_target_account BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_actor_source_account BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_rank BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_level INT DEFAULT NULL;
    DECLARE v_actor_level INT DEFAULT NULL;
    DECLARE v_new_rank BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_rank_count INT DEFAULT 0;
    DECLARE v_wars INT DEFAULT 0;
    DECLARE v_rejection VARCHAR(64) DEFAULT NULL;
    DECLARE v_result LONGTEXT DEFAULT '{}';
    DECLARE v_owns_transaction BOOLEAN DEFAULT FALSE;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        IF v_owns_transaction THEN ROLLBACK; END IF;
        RESIGNAL;
    END;
    IF @@in_transaction <> 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC bridge requires a standalone CALL';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
        AND TABLE_NAME IN ('players','accounts','guilds','guild_ranks',
                           'bans','guild_wars','laac_bridge_commands')) <> 7 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC member changes require transactional source tables';
    END IF;
    START TRANSACTION;
    SET v_owns_transaction = TRUE;
    SELECT state, operation, payload, payload_hash, expires_at INTO v_state,v_operation,v_body,v_hash,v_deadline
      FROM laac_bridge_commands WHERE id = command_id AND server_key = expected_server AND profile = expected_profile
      AND protocol_version = 1 AND operation IN ('guild.leave.v1','guild.kick.v1','guild.rank.change.v1') FOR UPDATE;
    IF v_state IS NULL OR v_state <> 'queued' THEN COMMIT; LEAVE command_body; END IF;
    SET v_action = JSON_UNQUOTE(JSON_EXTRACT(v_body, '$.action'));
    IF SHA2(v_body, 256) <> v_hash OR v_action IS NULL
       OR NOT ((v_operation = 'guild.leave.v1' AND v_action = 'leave')
           OR (v_operation = 'guild.kick.v1' AND v_action = 'kick')
           OR (v_operation = 'guild.rank.change.v1' AND v_action IN ('promote','demote'))) THEN
        SET v_rejection = 'invalid_payload';
    END IF;
    SET v_keys = '["character_id","account_id","actor_id","actor_account","guild_id",'
        '"guild_created","guild_owner","expected_rank"]';
    WHILE v_index < 8 AND v_rejection IS NULL DO
        SET v_key = JSON_UNQUOTE(JSON_EXTRACT(v_keys, CONCAT('$[',v_index,']')));
        SET v_value = JSON_UNQUOTE(JSON_EXTRACT(v_body, CONCAT('$.',v_key)));
        IF v_value IS NULL OR v_value NOT REGEXP '^[0-9]{1,10}$'
           OR JSON_TYPE(JSON_EXTRACT(v_body, CONCAT('$.',v_key))) <> 'STRING' THEN
            SET v_rejection = 'invalid_payload';
        ELSEIF CAST(v_value AS UNSIGNED) > 4294967295
            OR (v_key <> 'guild_created' AND CAST(v_value AS UNSIGNED) = 0) THEN
            SET v_rejection = 'invalid_payload';
        END IF;
        SET v_index = v_index + 1;
    END WHILE;
    IF v_rejection IS NULL THEN
        SET v_target = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.character_id'));
        SET v_account = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.account_id'));
        SET v_actor = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.actor_id'));
        SET v_actor_account = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.actor_account'));
        SET v_guild = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.guild_id'));
        SET v_created = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.guild_created'));
        SET v_expected_owner = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.guild_owner'));
        SET v_expected_rank = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.expected_rank'));
        IF v_deadline <= UNIX_TIMESTAMP() THEN SET v_rejection = 'expired';
        ELSEIF engine_offline IS NOT TRUE OR checked_character IS NULL OR checked_character <> v_target THEN
            SET v_rejection = 'character_online';
        END IF;
    END IF;
    IF v_rejection IS NULL THEN
        SELECT p.account_id INTO v_target_account FROM players p WHERE p.id = v_target AND p.world_id=expected_world FOR UPDATE;
        SELECT g.ownerid INTO v_owner FROM guilds g WHERE g.id = v_guild AND g.world_id=expected_world AND g.creationdata = v_created FOR UPDATE;
        SELECT p.account_id INTO v_actor_source_account FROM players p WHERE p.id = v_actor AND p.world_id=expected_world FOR UPDATE;
        SELECT m.rank_id,r.level INTO v_rank,v_level FROM players m
          JOIN guild_ranks r ON r.id = m.rank_id
          WHERE m.id = v_target AND r.guild_id = v_guild FOR UPDATE;
        SELECT r.level INTO v_actor_level FROM players m
          JOIN guild_ranks r ON r.id = m.rank_id
          WHERE m.id = v_actor AND r.guild_id = v_guild FOR UPDATE;
        IF v_owner IS NULL OR v_owner <> v_expected_owner THEN SET v_rejection = 'guild_changed';
        ELSEIF v_target_account IS NULL OR v_target_account <> v_account THEN SET v_rejection = 'ownership_changed';
        ELSEIF v_actor_source_account IS NULL OR v_actor_source_account <> v_actor_account
            OR v_actor_level IS NULL THEN SET v_rejection = 'authority_changed';
        ELSEIF v_rank IS NULL OR v_rank <> v_expected_rank THEN SET v_rejection = 'membership_changed';
        ELSEIF v_target = v_owner THEN SET v_rejection = 'leader_protected';
        ELSEIF v_level NOT IN (1,2) THEN SET v_rejection = 'rank_invalid';
        ELSEIF EXISTS (SELECT 1 FROM players o WHERE o.id = v_target AND o.online <> 0) THEN
            SET v_rejection = 'character_online';
        ELSEIF NOT EXISTS (SELECT 1 FROM players p JOIN accounts a ON a.id=p.account_id WHERE p.id=v_target AND p.group_id=1 AND a.group_id=1 AND a.id<>1
                           AND p.deleted = 0)
            OR NOT EXISTS (SELECT 1 FROM players p JOIN accounts a ON a.id=p.account_id WHERE p.id=v_actor AND p.group_id=1 AND a.group_id=1 AND a.id<>1
                           AND p.deleted = 0) THEN SET v_rejection = 'character_ineligible';
        ELSEIF EXISTS (SELECT 1 FROM bans b WHERE b.type=3 AND b.active=1 AND b.value=v_actor_account
                       AND (b.expires <= 0 OR b.expires > UNIX_TIMESTAMP())) THEN SET v_rejection = 'banned';
        ELSEIF v_action = 'leave' AND (v_actor <> v_target OR v_actor_account <> v_account) THEN
            SET v_rejection = 'authority_changed';
        ELSEIF v_action = 'kick' AND (v_actor = v_target
            OR NOT (v_actor = v_owner OR (v_actor_level = 2 AND v_level = 1))) THEN
            SET v_rejection = 'authority_changed';
        ELSEIF v_action IN ('promote','demote') AND (v_actor <> v_owner OR v_actor = v_target) THEN
            SET v_rejection = 'authority_changed';
        END IF;
    END IF;
    IF v_rejection IS NULL AND v_action IN ('leave','kick') THEN
        SELECT COUNT(*) INTO v_wars FROM guild_wars w WHERE (w.guild_id = v_guild OR w.enemy_id = v_guild)
          AND w.status IN (1,4) FOR UPDATE;
        IF v_wars > 0 THEN SET v_rejection = 'active_war'; END IF;
    END IF;
    IF v_rejection IS NULL AND v_action IN ('promote','demote') THEN
        IF v_level <> IF(v_action = 'promote',1,2) THEN SET v_rejection = 'membership_changed'; END IF;
        SELECT COUNT(*) INTO v_rank_count FROM guild_ranks r
          WHERE r.guild_id = v_guild AND r.level = IF(v_action = 'promote',2,1) FOR UPDATE;
        IF v_rank_count <> 1 THEN SET v_rejection = 'rank_invalid';
        ELSE SELECT r.id INTO v_new_rank FROM guild_ranks r
          WHERE r.guild_id = v_guild AND r.level = IF(v_action = 'promote',2,1) FOR UPDATE;
        END IF;
    END IF;
    IF v_rejection IS NULL THEN
        IF v_action IN ('leave','kick') THEN
            UPDATE players SET rank_id=0,guildnick='' WHERE id=v_target AND rank_id=v_rank;
        ELSE
            UPDATE players SET rank_id=v_new_rank WHERE id=v_target AND rank_id=v_rank;
            SET v_result = JSON_OBJECT('rank_id',CAST(v_new_rank AS CHAR));
        END IF;
    END IF;
    UPDATE laac_bridge_commands SET state = IF(v_rejection IS NULL,'applied','rejected'),
      result_code = COALESCE(v_rejection,IF(v_action IN ('leave','kick'),'member_removed','rank_changed')),
      result_json = v_result, completed_at = UNIX_TIMESTAMP() WHERE id = command_id;
    COMMIT;
END$$
DELIMITER ;
