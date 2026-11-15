-- Requires MariaDB 10.6+, transactional TFS tables, and an installation account with CREATE ROUTINE.
-- Install only after 001_bridge.sql. No standard TFS table or core file is altered.
DELIMITER $$
CREATE OR REPLACE PROCEDURE laac_bridge_guild_join_v1(
    IN command_id CHAR(26), IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64),
    IN checked_character BIGINT UNSIGNED, IN engine_offline BOOLEAN
)
SQL SECURITY INVOKER
command_body: BEGIN
    DECLARE command_state VARCHAR(16) DEFAULT NULL;
    DECLARE body LONGTEXT;
    DECLARE deadline BIGINT;
    DECLARE expected_hash CHAR(64);
    DECLARE target_id BIGINT UNSIGNED;
    DECLARE account_id BIGINT UNSIGNED;
    DECLARE guild_id BIGINT UNSIGNED;
    DECLARE guild_created BIGINT UNSIGNED;
    DECLARE source_owner BIGINT UNSIGNED DEFAULT NULL;
    DECLARE actor_id BIGINT UNSIGNED;
    DECLARE actor_account BIGINT UNSIGNED;
    DECLARE rank_id BIGINT UNSIGNED DEFAULT NULL;
    DECLARE member_total BIGINT UNSIGNED;
    DECLARE minimum_level BIGINT UNSIGNED;
    DECLARE maximum_members BIGINT UNSIGNED;
    DECLARE premium_required BOOLEAN;
    DECLARE authority VARCHAR(16);
    DECLARE rejection VARCHAR(64) DEFAULT NULL;
    DECLARE locked_account BIGINT UNSIGNED DEFAULT NULL;
    DECLARE owns_transaction BOOLEAN DEFAULT FALSE;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        IF owns_transaction THEN ROLLBACK; END IF;
        RESIGNAL;
    END;

    IF @@in_transaction <> 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC bridge requires a standalone CALL';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
        AND TABLE_NAME IN ('players','accounts','guilds','guild_ranks','guild_membership','guild_invites',
                           'account_bans','laac_bridge_commands')) <> 8 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC bridge requires transactional source tables';
    END IF;
    START TRANSACTION;
    SET owns_transaction = TRUE;
    SELECT state, payload, expires_at, payload_hash INTO command_state, body, deadline, expected_hash
      FROM laac_bridge_commands
      WHERE id = command_id AND server_key = expected_server AND profile = expected_profile
        AND protocol_version = 1 AND operation = 'guild.join.v1' FOR UPDATE;
    IF command_state IS NULL OR command_state <> 'queued' THEN
        COMMIT;
        LEAVE command_body;
    END IF;
    -- Validate JSON types before casts; do not let permissive MySQL casts interpret arbitrary text as IDs.
    IF SHA2(body, 256) <> expected_hash
       OR NOT (JSON_UNQUOTE(JSON_EXTRACT(body, '$.character_id')) REGEXP '^[1-9][0-9]{0,9}$')
       OR NOT (JSON_UNQUOTE(JSON_EXTRACT(body, '$.account_id')) REGEXP '^[1-9][0-9]{0,9}$')
       OR NOT (JSON_UNQUOTE(JSON_EXTRACT(body, '$.guild_id')) REGEXP '^[1-9][0-9]{0,9}$')
       OR NOT (JSON_UNQUOTE(JSON_EXTRACT(body, '$.guild_created')) REGEXP '^[0-9]{1,10}$')
       OR NOT (JSON_UNQUOTE(JSON_EXTRACT(body, '$.actor_id')) REGEXP '^[1-9][0-9]{0,9}$')
       OR NOT (JSON_UNQUOTE(JSON_EXTRACT(body, '$.actor_account')) REGEXP '^[1-9][0-9]{0,9}$')
       OR JSON_EXTRACT(body, '$.character_id') IS NULL
       OR JSON_EXTRACT(body, '$.account_id') IS NULL OR JSON_EXTRACT(body, '$.guild_id') IS NULL
       OR JSON_EXTRACT(body, '$.guild_created') IS NULL OR JSON_EXTRACT(body, '$.actor_id') IS NULL
       OR JSON_EXTRACT(body, '$.actor_account') IS NULL
       OR JSON_TYPE(JSON_EXTRACT(body, '$.minimum_level')) <> 'INTEGER'
       OR JSON_TYPE(JSON_EXTRACT(body, '$.maximum_members')) <> 'INTEGER'
       OR JSON_TYPE(JSON_EXTRACT(body, '$.premium_required')) <> 'BOOLEAN'
       OR JSON_EXTRACT(body, '$.minimum_level') IS NULL OR JSON_EXTRACT(body, '$.maximum_members') IS NULL
       OR JSON_EXTRACT(body, '$.premium_required') IS NULL
       OR JSON_EXTRACT(body, '$.authority') IS NULL
       OR JSON_UNQUOTE(JSON_EXTRACT(body, '$.authority')) NOT IN ('owner', 'officer') THEN
        SET rejection = 'invalid_payload';
    ELSE
        SET target_id = JSON_UNQUOTE(JSON_EXTRACT(body, '$.character_id'));
        SET account_id = JSON_UNQUOTE(JSON_EXTRACT(body, '$.account_id'));
        SET guild_id = JSON_UNQUOTE(JSON_EXTRACT(body, '$.guild_id'));
        SET guild_created = JSON_UNQUOTE(JSON_EXTRACT(body, '$.guild_created'));
        SET actor_id = JSON_UNQUOTE(JSON_EXTRACT(body, '$.actor_id'));
        SET actor_account = JSON_UNQUOTE(JSON_EXTRACT(body, '$.actor_account'));
        SET authority = JSON_UNQUOTE(JSON_EXTRACT(body, '$.authority'));
        SET minimum_level = JSON_EXTRACT(body, '$.minimum_level');
        SET maximum_members = JSON_EXTRACT(body, '$.maximum_members');
        SET premium_required = JSON_EXTRACT(body, '$.premium_required') = true;
        IF minimum_level < 1 OR minimum_level > 1000000 OR maximum_members < 1 OR maximum_members > 100000 THEN
            SET rejection = 'invalid_payload';
        END IF;
    END IF;
    IF rejection IS NULL AND deadline <= UNIX_TIMESTAMP() THEN SET rejection = 'expired'; END IF;
    IF rejection IS NULL AND (engine_offline IS NOT TRUE OR checked_character IS NULL
                             OR checked_character <> target_id) THEN
        SET rejection = 'character_online';
    END IF;
    IF rejection IS NULL THEN
        -- Serialize rival admissions on the target row; guild lock serializes member capacity.
        SELECT p.account_id INTO locked_account FROM players p WHERE p.id = target_id FOR UPDATE;
        SELECT g.ownerid INTO source_owner FROM guilds g
          WHERE g.id = guild_id AND g.creationdata = guild_created FOR UPDATE;
        IF source_owner IS NULL THEN SET rejection = 'guild_changed';
        ELSEIF locked_account IS NULL OR locked_account <> account_id THEN SET rejection = 'ownership_changed';
        ELSEIF NOT EXISTS (SELECT 1 FROM players p WHERE p.id = target_id AND p.level >= minimum_level
                            AND p.group_id IN (1,2,3) AND p.deletion = 0 AND p.deleted = 0) THEN
            SET rejection = 'character_ineligible';
        ELSEIF EXISTS (SELECT 1 FROM players_online o WHERE o.player_id = target_id) THEN
            SET rejection = 'character_online';
        ELSEIF EXISTS (SELECT 1 FROM guild_membership m WHERE m.player_id = target_id) THEN
            SET rejection = 'already_member';
        ELSEIF EXISTS (SELECT 1 FROM account_bans b WHERE b.account_id IN (account_id, actor_account)
                         AND (b.expires_at = 0 OR b.expires_at > UNIX_TIMESTAMP())) THEN SET rejection = 'banned';
        ELSEIF NOT EXISTS (SELECT 1 FROM accounts a WHERE a.id = account_id
                            AND (NOT premium_required OR a.premium_ends_at > UNIX_TIMESTAMP())) THEN
            SET rejection = 'premium_required';
        ELSEIF authority = 'owner' AND (actor_id <> target_id OR actor_account <> account_id) THEN
            SET rejection = 'authority_changed';
        ELSEIF authority = 'officer' AND NOT EXISTS (
            SELECT 1 FROM players p LEFT JOIN guild_membership m ON m.player_id = p.id AND m.guild_id = guild_id
            LEFT JOIN guild_ranks r ON r.id = m.rank_id AND r.guild_id = guild_id
            WHERE p.id = actor_id AND p.account_id = actor_account AND p.group_id IN (1,2,3)
              AND p.deletion = 0 AND p.deleted = 0 AND (p.id = source_owner OR r.level = 2)
        ) THEN SET rejection = 'authority_changed';
        END IF;
    END IF;
    IF rejection IS NULL THEN
        SELECT COUNT(*) INTO member_total FROM guild_membership m WHERE m.guild_id = guild_id;
        IF member_total >= maximum_members THEN SET rejection = 'guild_full'; END IF;
        IF (SELECT COUNT(*) FROM guild_ranks r WHERE r.guild_id = guild_id AND r.level = 1) <> 1 THEN
            SET rejection = 'rank_invalid';
        ELSE
            SELECT r.id INTO rank_id FROM guild_ranks r WHERE r.guild_id = guild_id AND r.level = 1;
        END IF;
    END IF;
    IF rejection IS NULL THEN
        INSERT INTO guild_membership (player_id, guild_id, rank_id, nick) VALUES (target_id, guild_id, rank_id, '');
        DELETE FROM guild_invites WHERE player_id = target_id;
    END IF;
    UPDATE laac_bridge_commands SET state = IF(rejection IS NULL, 'applied', 'rejected'),
      result_code = COALESCE(rejection, 'joined'), result_json = '{}', completed_at = UNIX_TIMESTAMP()
      WHERE id = command_id;
    COMMIT;
END$$
DELIMITER ;
