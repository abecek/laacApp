-- Guild runtime v2. Install once after 001-006; v1 routines remain untouched for queued legacy work.
-- The SQL transaction commits business state and immutable runtime evidence together, not a false final success.
CREATE TABLE IF NOT EXISTS laac_bridge_guild_executions (
    command_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    payload_hash CHAR(64) CHARACTER SET ascii NOT NULL,
    guild_id INT UNSIGNED NOT NULL,
    guild_created BIGINT UNSIGNED NOT NULL,
    action VARCHAR(16) NOT NULL,
    source_code VARCHAR(64) NOT NULL,
    source_result LONGTEXT NOT NULL CHECK (JSON_VALID(source_result)),
    runtime_done_at BIGINT UNSIGNED NULL,
    last_error VARCHAR(64) NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    FOREIGN KEY (command_id) REFERENCES laac_bridge_commands(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS laac_bridge_guild_notifications (
    command_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    character_id INT UNSIGNED NOT NULL,
    account_id INT UNSIGNED NOT NULL,
    event_key VARCHAR(32) NOT NULL,
    arguments LONGTEXT NOT NULL CHECK (JSON_VALID(arguments)),
    attempted_at BIGINT UNSIGNED NULL,
    claim_token CHAR(36) CHARACTER SET ascii NULL,
    PRIMARY KEY (command_id, character_id),
    FOREIGN KEY (command_id) REFERENCES laac_bridge_guild_executions(command_id)
) ENGINE=InnoDB;
DELIMITER $$
CREATE OR REPLACE PROCEDURE laac_bridge_guild_record_v2(
    IN command_key CHAR(26), IN guild_key INT UNSIGNED, IN birth BIGINT UNSIGNED,
    IN change_action VARCHAR(16), IN code VARCHAR(64), IN outcome LONGTEXT,
    IN target_key INT UNSIGNED, IN actor_key INT UNSIGNED, IN next_rank INT UNSIGNED
)
SQL SECURITY INVOKER
BEGIN
    DECLARE args LONGTEXT;
    IF @@in_transaction = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Guild evidence requires the owning transaction';
    END IF;
    INSERT INTO laac_bridge_guild_executions
        (command_id,payload_hash,guild_id,guild_created,action,source_code,source_result,created_at)
        SELECT id,payload_hash,guild_key,birth,change_action,code,outcome,UNIX_TIMESTAMP()
        FROM laac_bridge_commands WHERE id=command_key;
    SET args = JSON_OBJECT('guild', (SELECT name FROM guilds WHERE id=guild_key),
        'character', COALESCE((SELECT name FROM players WHERE id=target_key),''),
        'actor', COALESCE((SELECT name FROM players WHERE id=actor_key),''),
        'rank', COALESCE((SELECT name FROM guild_ranks WHERE id=next_rank),''));
    -- Personal notices take precedence; one logical message per command and recipient.
    INSERT INTO laac_bridge_guild_notifications (command_id,character_id,account_id,event_key,arguments)
        SELECT command_key,id,account_id,CONCAT(change_action,'_self'),args FROM players WHERE id=target_key;
    INSERT IGNORE INTO laac_bridge_guild_notifications (command_id,character_id,account_id,event_key,arguments)
        SELECT command_key,id,account_id,CONCAT(change_action,'_actor'),args FROM players WHERE id=actor_key;
    -- Preserve the former roster before a removal or dissolution deletes it.
    INSERT IGNORE INTO laac_bridge_guild_notifications (command_id,character_id,account_id,event_key,arguments)
        SELECT command_key,p.id,p.account_id,CONCAT(change_action,'_guild'),args
        FROM guild_membership m JOIN players p ON p.id=m.player_id WHERE m.guild_id=guild_key;
END$$
CREATE OR REPLACE PROCEDURE laac_bridge_guild_join_v2(
    IN command_id CHAR(26), IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64),
    IN checked_character BIGINT UNSIGNED, IN runtime_ready BOOLEAN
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
                           'account_bans','laac_bridge_commands',
                           'laac_bridge_guild_executions','laac_bridge_guild_notifications')) <> 10 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC bridge requires transactional source tables';
    END IF;
    START TRANSACTION;
    SET owns_transaction = TRUE;
    SELECT state, payload, expires_at, payload_hash INTO command_state, body, deadline, expected_hash
      FROM laac_bridge_commands
      WHERE id = command_id AND server_key = expected_server AND profile = expected_profile
        AND protocol_version = 1 AND operation = 'guild.join.v2' FOR UPDATE;
    IF command_state IS NULL OR command_state <> 'queued' THEN
        COMMIT;
        LEAVE command_body;
    END IF;
    IF BINARY SHA2(body,256)=BINARY expected_hash AND EXISTS (
        SELECT 1 FROM laac_bridge_guild_executions e
        WHERE e.command_id=command_id AND BINARY e.payload_hash=BINARY expected_hash
    ) THEN COMMIT; LEAVE command_body; END IF;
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
    IF rejection IS NULL AND (runtime_ready IS NOT TRUE OR checked_character IS NULL
                             OR checked_character <> target_id) THEN
        SET rejection = 'runtime_unavailable';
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
        CALL laac_bridge_guild_record_v2(command_id,guild_id,guild_created,
            'join','joined','{}',target_id,actor_id,rank_id);
        INSERT INTO guild_membership (player_id, guild_id, rank_id, nick) VALUES (target_id, guild_id, rank_id, '');
        DELETE FROM guild_invites WHERE player_id = target_id;
    END IF;
    UPDATE laac_bridge_commands SET state = IF(rejection IS NULL,'queued','rejected'),
      result_code = COALESCE(rejection,'runtime_pending'),
      result_json = IF(rejection IS NULL,JSON_OBJECT('guild_committed',1,'runtime','pending'),'{}'),
      completed_at = IF(rejection IS NULL,NULL,UNIX_TIMESTAMP()) WHERE id=command_id;
    COMMIT;
END$$

CREATE OR REPLACE PROCEDURE laac_bridge_guild_member_change_v2(
    IN command_id CHAR(26), IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64),
    IN checked_character BIGINT UNSIGNED, IN runtime_ready BOOLEAN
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
        AND TABLE_NAME IN ('players','accounts','guilds','guild_ranks','guild_membership',
                           'account_bans','guild_wars','laac_bridge_commands',
                           'laac_bridge_guild_executions','laac_bridge_guild_notifications')) <> 10 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC member changes require transactional source tables';
    END IF;
    START TRANSACTION;
    SET v_owns_transaction = TRUE;
    SELECT state, operation, payload, payload_hash, expires_at INTO v_state,v_operation,v_body,v_hash,v_deadline
      FROM laac_bridge_commands WHERE id = command_id AND server_key = expected_server AND profile = expected_profile
      AND protocol_version = 1 AND operation IN ('guild.leave.v2','guild.kick.v2','guild.rank.change.v2') FOR UPDATE;
    IF v_state IS NULL OR v_state <> 'queued' THEN COMMIT; LEAVE command_body; END IF;
    IF BINARY SHA2(v_body,256)=BINARY v_hash AND EXISTS (
        SELECT 1 FROM laac_bridge_guild_executions e
        WHERE e.command_id=command_id AND BINARY e.payload_hash=BINARY v_hash
    ) THEN COMMIT; LEAVE command_body; END IF;
    SET v_action = JSON_UNQUOTE(JSON_EXTRACT(v_body, '$.action'));
    IF SHA2(v_body, 256) <> v_hash OR v_action IS NULL
       OR NOT ((v_operation = 'guild.leave.v2' AND v_action = 'leave')
           OR (v_operation = 'guild.kick.v2' AND v_action = 'kick')
           OR (v_operation = 'guild.rank.change.v2' AND v_action IN ('promote','demote'))) THEN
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
        ELSEIF runtime_ready IS NOT TRUE OR checked_character IS NULL OR checked_character <> v_target THEN
            SET v_rejection = 'runtime_unavailable';
        END IF;
    END IF;
    IF v_rejection IS NULL THEN
        SELECT p.account_id INTO v_target_account FROM players p WHERE p.id = v_target FOR UPDATE;
        SELECT g.ownerid INTO v_owner FROM guilds g WHERE g.id = v_guild AND g.creationdata = v_created FOR UPDATE;
        SELECT p.account_id INTO v_actor_source_account FROM players p WHERE p.id = v_actor FOR UPDATE;
        SELECT m.rank_id,r.level INTO v_rank,v_level FROM guild_membership m
          JOIN guild_ranks r ON r.id = m.rank_id AND r.guild_id = m.guild_id
          WHERE m.player_id = v_target AND m.guild_id = v_guild FOR UPDATE;
        SELECT r.level INTO v_actor_level FROM guild_membership m
          JOIN guild_ranks r ON r.id = m.rank_id AND r.guild_id = m.guild_id
          WHERE m.player_id = v_actor AND m.guild_id = v_guild FOR UPDATE;
        IF v_owner IS NULL OR v_owner <> v_expected_owner THEN SET v_rejection = 'guild_changed';
        ELSEIF v_target_account IS NULL OR v_target_account <> v_account THEN SET v_rejection = 'ownership_changed';
        ELSEIF v_actor_source_account IS NULL OR v_actor_source_account <> v_actor_account
            OR v_actor_level IS NULL THEN SET v_rejection = 'authority_changed';
        ELSEIF v_rank IS NULL OR v_rank <> v_expected_rank THEN SET v_rejection = 'membership_changed';
        ELSEIF v_target = v_owner THEN SET v_rejection = 'leader_protected';
        ELSEIF v_level NOT IN (1,2) THEN SET v_rejection = 'rank_invalid';
        ELSEIF NOT EXISTS (SELECT 1 FROM players p WHERE p.id = v_target AND p.group_id IN (1,2,3)
                           AND p.deleted = 0 AND p.deletion = 0)
            OR NOT EXISTS (SELECT 1 FROM players p WHERE p.id = v_actor AND p.group_id IN (1,2,3)
                           AND p.deleted = 0 AND p.deletion = 0) THEN SET v_rejection = 'character_ineligible';
        ELSEIF EXISTS (SELECT 1 FROM account_bans b WHERE b.account_id = v_actor_account
                       AND (b.expires_at = 0 OR b.expires_at > UNIX_TIMESTAMP())) THEN SET v_rejection = 'banned';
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
        SELECT COUNT(*) INTO v_wars FROM guild_wars w WHERE (w.guild1 = v_guild OR w.guild2 = v_guild)
          AND w.status = 1 AND w.ended = 0 FOR UPDATE;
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
        SET v_result = IF(v_action IN ('leave','kick'),'{}',JSON_OBJECT('rank_id',CAST(v_new_rank AS CHAR)));
        CALL laac_bridge_guild_record_v2(command_id,v_guild,v_created,v_action,
            IF(v_action IN ('leave','kick'),'member_removed','rank_changed'),v_result,v_target,v_actor,v_new_rank);
        IF v_action IN ('leave','kick') THEN
            DELETE FROM guild_membership WHERE player_id = v_target AND guild_id = v_guild;
        ELSE
            UPDATE guild_membership SET rank_id = v_new_rank WHERE player_id = v_target AND guild_id = v_guild;
            SET v_result = JSON_OBJECT('rank_id',CAST(v_new_rank AS CHAR));
        END IF;
    END IF;
    UPDATE laac_bridge_commands SET state = IF(v_rejection IS NULL,'queued','rejected'),
      result_code = COALESCE(v_rejection,'runtime_pending'),
      result_json = IF(v_rejection IS NULL,JSON_OBJECT('guild_committed',1,'runtime','pending'),'{}'),
      completed_at = IF(v_rejection IS NULL,NULL,UNIX_TIMESTAMP()) WHERE id=command_id;
    COMMIT;
END$$

CREATE OR REPLACE PROCEDURE laac_bridge_guild_lifecycle_v2(
    IN command_id CHAR(26), IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64),
    IN checked_guild BIGINT UNSIGNED, IN runtime_ready BOOLEAN, IN admin_allowed BOOLEAN
)
SQL SECURITY INVOKER
command_body: BEGIN
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_operation VARCHAR(64);
    DECLARE v_body LONGTEXT;
    DECLARE v_hash CHAR(64);
    DECLARE v_deadline BIGINT;
    DECLARE v_mode VARCHAR(16);
    DECLARE v_action VARCHAR(16);
    DECLARE v_keys LONGTEXT;
    DECLARE v_key VARCHAR(32);
    DECLARE v_value VARCHAR(255);
    DECLARE v_index INT DEFAULT 0;
    DECLARE v_guild BIGINT UNSIGNED;
    DECLARE v_created BIGINT UNSIGNED;
    DECLARE v_owner BIGINT UNSIGNED;
    DECLARE v_account BIGINT UNSIGNED;
    DECLARE v_target BIGINT UNSIGNED;
    DECLARE v_target_account BIGINT UNSIGNED;
    DECLARE v_target_rank BIGINT UNSIGNED;
    DECLARE v_actual_owner BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_owner_account BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_actual_account BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_actual_rank BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_role INT DEFAULT NULL;
    DECLARE v_leader_rank BIGINT UNSIGNED;
    DECLARE v_vice_rank BIGINT UNSIGNED;
    DECLARE v_count INT DEFAULT 0;
    DECLARE v_candidate_count INT DEFAULT 0;
    DECLARE v_expected_count INT DEFAULT 0;
    DECLARE v_known BOOLEAN DEFAULT FALSE;
    DECLARE v_best BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_rejection VARCHAR(64) DEFAULT NULL;
    DECLARE v_result LONGTEXT DEFAULT '{}';
    DECLARE v_house_count INT UNSIGNED DEFAULT 0;
    DECLARE v_transaction BOOLEAN DEFAULT FALSE;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        IF v_transaction THEN ROLLBACK; END IF;
        RESIGNAL;
    END;
    IF @@in_transaction <> 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC bridge requires a standalone CALL';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB'
        AND TABLE_NAME IN ('players','accounts','guilds','guild_ranks','guild_membership','guild_invites',
                           'account_bans','guild_wars','laac_bridge_commands',
                           'laac_bridge_guild_executions','laac_bridge_guild_notifications')) <> 11 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC lifecycle requires transactional source tables';
    END IF;
    START TRANSACTION;
    SET v_transaction = TRUE;
    SELECT state,operation,payload,payload_hash,expires_at INTO v_state,v_operation,v_body,v_hash,v_deadline
      FROM laac_bridge_commands WHERE id=command_id AND server_key=expected_server AND profile=expected_profile
      AND protocol_version=1 AND operation IN
        ('guild.leadership.v2','guild.dissolve.v2','guild.lifecycle.admin.v2') FOR UPDATE;
    IF v_state IS NULL OR v_state <> 'queued' THEN COMMIT; LEAVE command_body; END IF;
    IF BINARY SHA2(v_body,256)=BINARY v_hash AND EXISTS (
        SELECT 1 FROM laac_bridge_guild_executions e
        WHERE e.command_id=command_id AND BINARY e.payload_hash=BINARY v_hash
    ) THEN COMMIT; LEAVE command_body; END IF;
    SET v_mode = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.mode'));
    SET v_action = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.action'));
    IF SHA2(v_body,256) <> v_hash OR v_mode IS NULL OR v_action IS NULL
       OR v_mode NOT IN ('user','admin','system') OR v_action NOT IN ('transfer','dissolve')
       OR (v_mode='system' AND v_action<>'transfer')
       OR (v_mode='admin' AND (v_operation<>'guild.lifecycle.admin.v2' OR admin_allowed IS NOT TRUE))
       OR (v_mode<>'admin' AND v_operation<>IF(v_action='transfer','guild.leadership.v2','guild.dissolve.v2')) THEN
        SET v_rejection='invalid_payload';
    END IF;
    SET v_keys='["guild_id","guild_created","guild_owner","owner_account","target_id","target_account","target_rank"]';
    WHILE v_index<7 AND v_rejection IS NULL DO
        SET v_key=JSON_UNQUOTE(JSON_EXTRACT(v_keys,CONCAT('$[',v_index,']')));
        SET v_value=JSON_UNQUOTE(JSON_EXTRACT(v_body,CONCAT('$.',v_key)));
        IF v_value IS NULL OR v_value NOT REGEXP '^[0-9]{1,10}$'
           OR JSON_TYPE(JSON_EXTRACT(v_body,CONCAT('$.',v_key)))<>'STRING'
           OR CAST(v_value AS UNSIGNED)>4294967295
           OR (v_key NOT IN ('guild_created','target_id','target_account','target_rank')
               AND CAST(v_value AS UNSIGNED)=0)
           OR (v_action='transfer' AND v_key IN ('target_id','target_account','target_rank')
               AND CAST(v_value AS UNSIGNED)=0) THEN SET v_rejection='invalid_payload'; END IF;
        SET v_index=v_index+1;
    END WHILE;
    IF v_rejection IS NULL THEN
        SET v_guild=JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.guild_id'));
        SET v_created=JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.guild_created'));
        SET v_owner=JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.guild_owner'));
        SET v_account=JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.owner_account'));
        SET v_target=JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.target_id'));
        SET v_target_account=JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.target_account'));
        SET v_target_rank=JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.target_rank'));
        IF v_deadline<=UNIX_TIMESTAMP() THEN SET v_rejection='expired';
        ELSEIF checked_guild IS NULL OR checked_guild<>v_guild OR runtime_ready IS NOT TRUE THEN
            SET v_rejection='runtime_unavailable'; END IF;
    END IF;
    IF v_rejection IS NULL THEN
        SELECT ownerid INTO v_actual_owner FROM guilds WHERE id=v_guild AND creationdata=v_created FOR UPDATE;
        SELECT account_id INTO v_owner_account FROM players WHERE id=v_owner FOR UPDATE;
        SELECT COUNT(*) INTO v_count FROM guild_membership WHERE guild_id=v_guild FOR UPDATE;
        IF v_actual_owner IS NULL OR v_actual_owner<>v_owner OR v_owner_account IS NULL
           OR v_owner_account<>v_account THEN
            SET v_rejection='guild_changed';
        ELSEIF v_mode='user' AND (NOT EXISTS (SELECT 1 FROM players WHERE id=v_owner AND deletion=0 AND deleted=0
                    AND group_id IN (1,2,3)) OR EXISTS (SELECT 1 FROM account_bans WHERE account_id=v_account
                    AND (expires_at=0 OR expires_at>UNIX_TIMESTAMP()))) THEN SET v_rejection='authority_changed';
        END IF;
    END IF;
    IF v_rejection IS NULL AND v_mode='system' THEN
        IF COALESCE(JSON_TYPE(JSON_EXTRACT(v_body,'$.ban.started')),'')<>'STRING'
           OR COALESCE(JSON_TYPE(JSON_EXTRACT(v_body,'$.ban.moderator')),'')<>'STRING'
           OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.ban.started')),'') NOT REGEXP '^[0-9]{1,10}$'
           OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.ban.moderator')),'') NOT REGEXP '^[0-9]{1,10}$'
           OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.ban.reason_hash')),'') NOT REGEXP '^[a-f0-9]{64}$' THEN
            SET v_rejection='invalid_payload';
        ELSEIF NOT EXISTS (SELECT 1 FROM account_bans b WHERE b.account_id=v_account AND b.expires_at=0
                AND b.banned_at=CAST(JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.ban.started')) AS UNSIGNED)
                AND b.banned_by=CAST(JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.ban.moderator')) AS UNSIGNED)
                AND BINARY SHA2(b.reason,256)=BINARY JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.ban.reason_hash'))) THEN
            SET v_rejection='ban_changed';
        END IF;
    END IF;
    IF v_rejection IS NULL AND v_action='transfer' THEN
        SELECT p.account_id,m.rank_id,r.level INTO v_actual_account,v_actual_rank,v_role
          FROM players p JOIN guild_membership m ON m.player_id=p.id
          JOIN guild_ranks r ON r.id=m.rank_id AND r.guild_id=m.guild_id
          WHERE p.id=v_target AND m.guild_id=v_guild FOR UPDATE;
        IF v_actual_account IS NULL OR v_actual_account<>v_target_account OR v_actual_rank<>v_target_rank
           OR v_target=v_owner OR (v_mode<>'admin' AND v_role<>2)
           OR NOT EXISTS (SELECT 1 FROM players WHERE id=v_target AND deletion=0 AND deleted=0 AND group_id IN (1,2,3))
           OR EXISTS (SELECT 1 FROM account_bans WHERE account_id=v_target_account
                       AND (expires_at=0 OR expires_at>UNIX_TIMESTAMP()))
           OR EXISTS (SELECT 1 FROM guilds WHERE ownerid=v_target AND id<>v_guild) THEN
            SET v_rejection=IF(v_mode='system','candidate_changed','character_ineligible');
        END IF;
        SELECT COUNT(*) INTO v_count FROM guild_ranks WHERE guild_id=v_guild AND level=3 FOR UPDATE;
        IF v_count<>1 THEN SET v_rejection='rank_invalid'; END IF;
        SELECT COUNT(*) INTO v_count FROM guild_ranks WHERE guild_id=v_guild AND level=2 FOR UPDATE;
        IF v_count<>1 THEN SET v_rejection='rank_invalid'; END IF;
        SELECT id INTO v_leader_rank FROM guild_ranks WHERE guild_id=v_guild AND level=3 LIMIT 1;
        SELECT id INTO v_vice_rank FROM guild_ranks WHERE guild_id=v_guild AND level=2 LIMIT 1;
        IF NOT EXISTS (SELECT 1 FROM guild_membership WHERE guild_id=v_guild AND player_id=v_owner) THEN
            SET v_rejection='membership_changed'; END IF;
    END IF;
    IF v_rejection IS NULL AND v_mode='system' THEN
        -- Date provenance is portal-owned; current membership, eligibility and level remain engine-authoritative.
        IF COALESCE(JSON_TYPE(JSON_EXTRACT(v_body,'$.candidates')),'')<>'ARRAY'
           OR JSON_LENGTH(JSON_EXTRACT(v_body,'$.candidates'))<1
           OR JSON_LENGTH(JSON_EXTRACT(v_body,'$.candidates'))>100000 THEN SET v_rejection='invalid_payload';
        ELSE
            SELECT COUNT(*),COUNT(DISTINCT CAST(j.id AS UNSIGNED)),COUNT(j.joined_at)=COUNT(*)
              INTO v_expected_count,v_count,v_known
              FROM JSON_TABLE(v_body,'$.candidates[*]' COLUMNS(
                id VARCHAR(10) PATH '$.id', joined_at BIGINT PATH '$.joined_at' NULL ON EMPTY NULL ON ERROR)) j;
            IF v_count<>v_expected_count THEN SET v_rejection='invalid_payload'; END IF;
            SELECT COUNT(*) INTO v_count
              FROM JSON_TABLE(v_body,'$.candidates[*]' COLUMNS(
                id VARCHAR(10) PATH '$.id', joined_at BIGINT PATH '$.joined_at' NULL ON EMPTY NULL ON ERROR)) j
              WHERE j.id REGEXP '^[1-9][0-9]{0,9}$' AND CAST(j.id AS UNSIGNED)<=4294967295
                AND (j.joined_at IS NULL OR j.joined_at BETWEEN v_created AND UNIX_TIMESTAMP());
            IF v_count<>v_expected_count THEN SET v_rejection='invalid_payload'; END IF;
            SELECT COUNT(*) INTO v_candidate_count FROM guild_membership m
              JOIN guild_ranks r ON r.id=m.rank_id AND r.guild_id=m.guild_id
              JOIN players p ON p.id=m.player_id JOIN accounts a ON a.id=p.account_id
              WHERE m.guild_id=v_guild AND r.level=2 AND p.id<>v_owner AND p.group_id IN (1,2,3)
                AND p.deletion=0 AND p.deleted=0 AND NOT EXISTS (SELECT 1 FROM account_bans b
                  WHERE b.account_id=p.account_id AND (b.expires_at=0 OR b.expires_at>UNIX_TIMESTAMP()));
            IF v_candidate_count<>v_expected_count THEN SET v_rejection='candidate_changed'; END IF;
            SELECT COUNT(*) INTO v_count FROM guild_membership m
              JOIN guild_ranks r ON r.id=m.rank_id AND r.guild_id=m.guild_id
              JOIN players p ON p.id=m.player_id
              JOIN JSON_TABLE(v_body,'$.candidates[*]' COLUMNS(id VARCHAR(10) PATH '$.id')) j
                ON CAST(j.id AS UNSIGNED)=p.id
              WHERE m.guild_id=v_guild AND r.level=2 AND p.id<>v_owner AND p.group_id IN (1,2,3)
                AND p.deletion=0 AND p.deleted=0 AND NOT EXISTS (SELECT 1 FROM account_bans b
                  WHERE b.account_id=p.account_id AND (b.expires_at=0 OR b.expires_at>UNIX_TIMESTAMP()));
            IF v_count<>v_expected_count THEN SET v_rejection='candidate_changed'; END IF;
            SELECT p.id INTO v_best FROM guild_membership m
              JOIN guild_ranks r ON r.id=m.rank_id AND r.guild_id=m.guild_id
              JOIN players p ON p.id=m.player_id
              JOIN JSON_TABLE(v_body,'$.candidates[*]' COLUMNS(
                id VARCHAR(10) PATH '$.id', joined_at BIGINT PATH '$.joined_at' NULL ON EMPTY NULL ON ERROR)) j
                ON CAST(j.id AS UNSIGNED)=p.id
              WHERE m.guild_id=v_guild AND r.level=2 AND p.id<>v_owner AND p.group_id IN (1,2,3)
                AND p.deletion=0 AND p.deleted=0 AND NOT EXISTS (SELECT 1 FROM account_bans b
                  WHERE b.account_id=p.account_id AND (b.expires_at=0 OR b.expires_at>UNIX_TIMESTAMP()))
              ORDER BY IF(v_known,j.joined_at,0),p.level DESC,p.id LIMIT 1 FOR UPDATE;
            IF v_best IS NULL OR v_best<>v_target THEN SET v_rejection='candidate_changed'; END IF;
        END IF;
    END IF;
    IF v_rejection IS NULL AND EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                                    AND TABLE_NAME='engine_house_owners') THEN
        SELECT COUNT(*) INTO v_house_count FROM engine_house_owners e
          JOIN houses h ON h.id=e.house_id AND h.owner=e.player_id
          WHERE e.guild_id=v_guild AND e.acquired_at>=v_created AND e.house_kind='guild_house'
            AND h.owner<>0 FOR UPDATE;
        IF v_house_count>0 THEN
            IF v_action='dissolve' THEN
                SET v_rejection='guild_house_owned';
            ELSEIF runtime_ready<>2 OR NOT EXISTS (SELECT 1 FROM information_schema.TABLES
                       WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='engine_house_representative_transfers') THEN
                SET v_rejection='guild_house_runtime_required';
            ELSEIF EXISTS (SELECT 1 FROM engine_house_owners e JOIN houses h ON h.id=e.house_id AND h.owner=e.player_id
                       WHERE e.guild_id=v_guild AND e.acquired_at>=v_created AND e.house_kind='guild_house'
                         AND (h.owner<>v_owner OR e.ownership_revision IS NULL
                           OR NOT (e.ownership_revision <=> (SELECT MAX(j.revision)
                           FROM engine_house_ownership_events j WHERE j.house_id=h.id)))) THEN
                SET v_rejection='guild_house_ownership_changed';
            END IF;
        END IF;
    END IF;
    IF v_rejection IS NULL AND v_action='dissolve' THEN
        IF EXISTS (SELECT 1 FROM guild_wars WHERE (guild1=v_guild OR guild2=v_guild)
                   AND status=1 AND ended=0) THEN
            IF EXISTS (SELECT 1 FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE()
                       AND ROUTINE_NAME='laac_bridge_war_dissolve_locked') THEN
                IF EXISTS (SELECT 1 FROM guild_wars g LEFT JOIN laac_bridge_wars w ON w.war_id=g.id
                    WHERE (g.guild1=v_guild OR g.guild2=v_guild) AND g.status=1 AND g.ended=0
                    AND (w.war_id IS NULL OR w.server_key<>expected_server OR w.profile<>expected_profile)) THEN
                    SET v_rejection='active_war';
                END IF;
                -- Commit the loss together with actual dissolution, never when merely scheduling it.
            ELSE
                SET v_rejection='active_war';
            END IF;
        END IF;
    END IF;
    IF v_rejection IS NULL THEN
        SET v_result = IF(v_action='transfer',JSON_OBJECT('owner_id',CAST(v_target AS CHAR)),'{}');
        CALL laac_bridge_guild_record_v2(command_id,v_guild,v_created,v_action,
            IF(v_action='transfer','leadership_transferred','guild_dissolved'),v_result,
            IF(v_action='transfer',v_target,0),v_owner,NULL);
        IF v_action='transfer' THEN
            IF v_house_count>0 THEN
                INSERT INTO engine_house_representative_transfers (command_id,house_id,previous_owner,new_owner)
                  SELECT command_id,h.id,h.owner,v_target FROM engine_house_owners e
                  JOIN houses h ON h.id=e.house_id AND h.owner=e.player_id
                  WHERE e.guild_id=v_guild AND e.acquired_at>=v_created AND e.house_kind='guild_house' AND h.owner<>0;
                UPDATE houses h JOIN engine_house_representative_transfers t ON t.house_id=h.id
                  SET h.owner=t.new_owner WHERE t.command_id=command_id AND h.owner=t.previous_owner;
                UPDATE engine_house_owners e JOIN engine_house_representative_transfers t ON t.house_id=e.house_id
                  SET e.player_id=t.new_owner WHERE t.command_id=command_id AND e.player_id=t.previous_owner;
                UPDATE engine_house_representative_transfers t JOIN engine_house_owners e ON e.house_id=t.house_id
                  SET t.ownership_revision=e.ownership_revision WHERE t.command_id=command_id;
                UPDATE laac_bridge_guild_executions e SET e.source_result=JSON_SET(e.source_result,
                  '$.house_representative_count',CAST(v_house_count AS CHAR)) WHERE e.command_id=command_id;
            END IF;
            UPDATE guild_membership SET rank_id=v_vice_rank WHERE guild_id=v_guild AND player_id=v_owner;
            UPDATE guild_membership SET rank_id=v_leader_rank WHERE guild_id=v_guild AND player_id=v_target;
            UPDATE guilds SET ownerid=v_target WHERE id=v_guild AND creationdata=v_created AND ownerid=v_owner;
            SET v_result=JSON_OBJECT('owner_id',CAST(v_target AS CHAR));
        ELSE
            IF EXISTS (SELECT 1 FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE()
                       AND ROUTINE_NAME='laac_bridge_war_dissolve_locked') THEN
                CALL laac_bridge_war_dissolve_locked(v_guild,v_created,command_id);
            END IF;
            DELETE FROM guild_invites WHERE guild_id=v_guild;
            DELETE FROM guild_membership WHERE guild_id=v_guild;
            DELETE FROM guild_ranks WHERE guild_id=v_guild;
            DELETE FROM guilds WHERE id=v_guild AND creationdata=v_created AND ownerid=v_owner;
        END IF;
    END IF;
    UPDATE laac_bridge_commands SET state = IF(v_rejection IS NULL,'queued','rejected'),
      result_code = COALESCE(v_rejection,'runtime_pending'),
      result_json = IF(v_rejection IS NULL,JSON_OBJECT('guild_committed',1,'runtime','pending'),'{}'),
      completed_at = IF(v_rejection IS NULL,NULL,UNIX_TIMESTAMP()) WHERE id=command_id;
    COMMIT;
END$$
CREATE OR REPLACE PROCEDURE laac_bridge_guild_create_v1(
    IN command_key CHAR(26), IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64),
    IN checked_character BIGINT UNSIGNED, IN runtime_ready BOOLEAN
)
SQL SECURITY INVOKER
creation: BEGIN
    DECLARE command_state VARCHAR(16) DEFAULT NULL;
    DECLARE body LONGTEXT;
    DECLARE fingerprint CHAR(64);
    DECLARE deadline BIGINT;
    DECLARE founder BIGINT UNSIGNED;
    DECLARE founder_account BIGINT UNSIGNED;
    DECLARE locked_account BIGINT UNSIGNED DEFAULT NULL;
    DECLARE actual_account BIGINT UNSIGNED DEFAULT NULL;
    DECLARE guild_name VARCHAR(255);
    DECLARE birth BIGINT UNSIGNED;
    DECLARE guild_key INT UNSIGNED;
    DECLARE leader_rank INT UNSIGNED;
    DECLARE minimum_level BIGINT;
    DECLARE minimum_age BIGINT;
    DECLARE age_column_present BOOLEAN;
    DECLARE maximum_led BIGINT;
    DECLARE premium_required BOOLEAN;
    DECLARE rejection VARCHAR(64) DEFAULT NULL;
    DECLARE owns_transaction BOOLEAN DEFAULT FALSE;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        IF owns_transaction THEN ROLLBACK; END IF;
        RESIGNAL;
    END;

    IF @@in_transaction <> 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC bridge requires a standalone CALL';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB'
        AND TABLE_NAME IN ('players','accounts','guilds','guild_ranks','guild_membership','guild_invites',
                           'account_bans','laac_bridge_commands','laac_bridge_guild_executions',
                           'laac_bridge_guild_notifications')) <> 10 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC bridge requires transactional source tables';
    END IF;
    -- Eligibility reads after the locks must observe winners that committed while this command waited.
    SET TRANSACTION ISOLATION LEVEL READ COMMITTED;
    START TRANSACTION;
    SET owns_transaction = TRUE;
    SELECT state, payload, payload_hash, expires_at INTO command_state, body, fingerprint, deadline
        FROM laac_bridge_commands WHERE id=command_key AND server_key=expected_server
        AND profile=expected_profile AND protocol_version=1 AND operation='guild.create.v1' FOR UPDATE;
    IF command_state IS NULL OR command_state <> 'queued' THEN
        COMMIT;
        LEAVE creation;
    END IF;
    IF BINARY SHA2(body,256)=BINARY fingerprint AND EXISTS (
        SELECT 1 FROM laac_bridge_guild_executions e
        WHERE e.command_id=command_key AND BINARY e.payload_hash=BINARY fingerprint
    ) THEN COMMIT; LEAVE creation; END IF;

    IF BINARY SHA2(body,256) <> BINARY fingerprint OR NOT JSON_VALID(body)
        OR NOT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.character_id')) REGEXP '^[1-9][0-9]{0,9}$',FALSE)
        OR NOT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.account_id')) REGEXP '^[1-9][0-9]{0,9}$',FALSE)
        OR NOT COALESCE(JSON_TYPE(JSON_EXTRACT(body,'$.name')) = 'STRING',FALSE)
        OR NOT COALESCE(JSON_TYPE(JSON_EXTRACT(body,'$.created_at')) = 'INTEGER',FALSE)
        OR NOT COALESCE(JSON_TYPE(JSON_EXTRACT(body,'$.minimum_level')) = 'INTEGER',FALSE)
        OR NOT COALESCE(JSON_TYPE(JSON_EXTRACT(body,'$.minimum_age_days')) = 'INTEGER',FALSE)
        OR NOT COALESCE(JSON_TYPE(JSON_EXTRACT(body,'$.maximum_led')) = 'INTEGER',FALSE)
        OR NOT COALESCE(JSON_TYPE(JSON_EXTRACT(body,'$.premium_required')) = 'BOOLEAN',FALSE)
        OR NOT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.name'))
            REGEXP '^[A-Za-z0-9]+([ ''-][A-Za-z0-9]+)*$',FALSE)
        OR NOT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.name')) REGEXP '[A-Za-z]',FALSE)
        OR CHAR_LENGTH(JSON_UNQUOTE(JSON_EXTRACT(body,'$.name'))) > 255 THEN
        SET rejection='invalid_payload';
    ELSEIF deadline <= UNIX_TIMESTAMP() THEN
        SET rejection='expired';
    ELSE
        SET founder=JSON_UNQUOTE(JSON_EXTRACT(body,'$.character_id'));
        SET founder_account=JSON_UNQUOTE(JSON_EXTRACT(body,'$.account_id'));
        SET guild_name=JSON_UNQUOTE(JSON_EXTRACT(body,'$.name'));
        SET minimum_level=JSON_EXTRACT(body,'$.minimum_level');
        SET minimum_age=JSON_EXTRACT(body,'$.minimum_age_days');
        SET maximum_led=JSON_EXTRACT(body,'$.maximum_led');
        SET premium_required=JSON_EXTRACT(body,'$.premium_required') = true;

        IF NOT COALESCE(JSON_EXTRACT(body,'$.created_at') BETWEEN 1 AND deadline,FALSE)
            OR founder > 4294967295 OR founder_account > 4294967295
            OR minimum_level NOT BETWEEN 1 AND 4294967295 OR minimum_age NOT BETWEEN 0 AND 36500
            OR maximum_led NOT BETWEEN 1 AND 4294967295 THEN
            SET rejection='invalid_payload';
        ELSEIF runtime_ready IS NOT TRUE OR NOT (checked_character <=> founder) THEN
            SET rejection='runtime_unavailable';
        ELSE
            SET birth=JSON_EXTRACT(body,'$.created_at');
        END IF;
    END IF;

    IF rejection IS NULL THEN
        -- Serialize account leadership checks and share the founder lock with guild admission.
        SELECT a.id INTO locked_account FROM accounts a WHERE a.id=founder_account FOR UPDATE;
        SELECT p.account_id INTO actual_account FROM players p WHERE p.id=founder FOR UPDATE;
        IF locked_account IS NULL OR NOT (actual_account <=> founder_account) THEN
            SET rejection='ownership_changed';
        ELSEIF NOT EXISTS (SELECT 1 FROM players p WHERE p.id=founder AND p.group_id IN (1,2,3)
                            AND p.level >= minimum_level AND p.deletion=0) THEN
            SET rejection='character_ineligible';
        ELSEIF EXISTS (SELECT 1 FROM guild_membership m WHERE m.player_id=founder) THEN
            SET rejection='already_member';
        ELSEIF EXISTS (SELECT 1 FROM account_bans b WHERE b.account_id=founder_account
                       AND (b.expires_at=0 OR b.expires_at>UNIX_TIMESTAMP())) THEN
            SET rejection='banned';
        ELSEIF premium_required AND NOT EXISTS (SELECT 1 FROM accounts a WHERE a.id=founder_account
                                                AND a.premium_ends_at>UNIX_TIMESTAMP()) THEN
            SET rejection='premium_required';
        ELSEIF (SELECT COUNT(*) FROM guilds g JOIN players p ON p.id=g.ownerid
                WHERE p.account_id=founder_account) >= maximum_led THEN
            SET rejection='leadership_limit';
        ELSEIF EXISTS (SELECT 1 FROM guilds g WHERE g.name=guild_name) THEN
            SET rejection='name_taken';
        END IF;
    END IF;

    -- Some source variants omit these optional legacy character columns.
    IF rejection IS NULL AND EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='players' AND COLUMN_NAME='deleted') THEN
        EXECUTE IMMEDIATE 'SELECT COALESCE(deleted,0) INTO @laac_founder_deleted FROM players WHERE id=?' USING founder;
        IF @laac_founder_deleted <> 0 THEN SET rejection='character_ineligible'; END IF;
    END IF;
    IF rejection IS NULL AND minimum_age > 0 THEN
        SELECT EXISTS (SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='players' AND COLUMN_NAME='create_date')
            INTO age_column_present;
        SET @laac_founder_age_eligible=0;
        IF age_column_present THEN
            EXECUTE IMMEDIATE 'SELECT COALESCE(create_date>0 AND CAST(create_date AS SIGNED)
                <= UNIX_TIMESTAMP()-?*86400,0) INTO @laac_founder_age_eligible FROM players WHERE id=?'
                USING minimum_age,founder;
        END IF;
        IF @laac_founder_age_eligible <> 1 THEN SET rejection='character_too_new'; END IF;
    END IF;

    IF rejection IS NULL THEN
        SAVEPOINT guild_creation;
        BEGIN
            DECLARE CONTINUE HANDLER FOR 1062 SET rejection='creation_conflict';
            INSERT INTO guilds (name,ownerid,creationdata,motd) VALUES (guild_name,founder,birth,'');
        END;
        IF rejection IS NULL THEN
            SET guild_key=LAST_INSERT_ID();
            INSERT INTO guild_ranks (guild_id,name,level)
                SELECT guild_key, defaults.name, defaults.level
                FROM (SELECT 'Member' AS name, 1 AS level UNION ALL SELECT 'Vice-Leader',2
                      UNION ALL SELECT 'Leader',3) defaults
                WHERE NOT EXISTS (SELECT 1 FROM guild_ranks r
                                  WHERE r.guild_id=guild_key AND r.level=defaults.level);
            IF (SELECT COUNT(*) FROM guild_ranks r WHERE r.guild_id=guild_key AND r.level IN (1,2,3)) <> 3
                OR (SELECT COUNT(DISTINCT r.level) FROM guild_ranks r
                    WHERE r.guild_id=guild_key AND r.level IN (1,2,3)) <> 3 THEN
                SET rejection='rank_invalid';
            ELSE
                SELECT r.id INTO leader_rank FROM guild_ranks r WHERE r.guild_id=guild_key AND r.level=3;
                BEGIN
                    DECLARE CONTINUE HANDLER FOR 1062 SET rejection='creation_conflict';
                    INSERT INTO guild_membership (player_id,guild_id,rank_id,nick)
                        VALUES (founder,guild_key,leader_rank,'');
                END;
            END IF;
        END IF;
        IF rejection IS NOT NULL THEN
            ROLLBACK TO SAVEPOINT guild_creation;
        ELSE
            DELETE FROM guild_invites WHERE player_id=founder;
            CALL laac_bridge_guild_record_v2(command_key,guild_key,birth,'create','created',
                JSON_OBJECT('guild_id',CAST(guild_key AS CHAR),'guild_created',CAST(birth AS UNSIGNED),
                            'character_id',CAST(founder AS CHAR)),founder,founder,leader_rank);
        END IF;
    END IF;
    UPDATE laac_bridge_commands SET state=IF(rejection IS NULL,'queued','rejected'),
        result_code=COALESCE(rejection,'runtime_pending'),
        result_json=IF(rejection IS NULL,JSON_OBJECT('guild_committed',1,'runtime','pending'),'{}'),
        completed_at=IF(rejection IS NULL,NULL,UNIX_TIMESTAMP()) WHERE id=command_key;
    COMMIT;
END$$
DELIMITER ;
