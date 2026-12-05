-- Install manually in the GAME database. Never replace a live version with unresolved commands.
DELIMITER $$
-- The native guild FK cascades its wars. Close managed agreements and preserve their receipt before deletion.
CREATE OR REPLACE PROCEDURE laac_legacy_prepare_guild_dissolution(
    IN guild_key INT, IN birth BIGINT, IN cmd CHAR(26), IN scope_world TINYINT UNSIGNED,
    IN source_key VARCHAR(64), IN profile_key VARCHAR(64), INOUT reason VARCHAR(64)
)
SQL SECURITY INVOKER
body: BEGIN
    IF @@in_transaction=0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Guild transaction required'; END IF;
    IF NOT EXISTS(SELECT 1 FROM guild_wars WHERE (guild_id=guild_key OR enemy_id=guild_key)
                  AND (status IN (1,4) OR (status=0 AND payment>0)) FOR UPDATE) THEN LEAVE body; END IF;
    IF NOT EXISTS(SELECT 1 FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE()
                  AND ROUTINE_NAME='laac_bridge_war_dissolve_locked') THEN
        SET reason='active_war';
        LEAVE body;
    END IF;
    IF EXISTS(SELECT 1 FROM guild_wars n LEFT JOIN laac_bridge_wars w ON w.war_id=n.id
              AND w.server_key=source_key AND w.profile=profile_key AND w.world_id=scope_world
              AND ((w.guild_one=guild_key AND w.one_created=birth) OR (w.guild_two=guild_key AND w.two_created=birth))
              WHERE (n.guild_id=guild_key OR n.enemy_id=guild_key) AND (n.status IN (1,4) OR (n.status=0 AND n.payment>0))
              AND (w.war_id IS NULL OR w.terminal_receipt IS NOT NULL)) THEN
        SET reason='active_war';
    ELSE
        CALL laac_bridge_war_dissolve_locked(guild_key,birth,cmd);
    END IF;
END$$
CREATE OR REPLACE PROCEDURE laac_bridge_guild_lifecycle_v1(
    IN command_id CHAR(26), IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64),
    IN checked_guild BIGINT UNSIGNED, IN engine_offline BOOLEAN, IN admin_allowed BOOLEAN, IN expected_world TINYINT UNSIGNED, IN guild_halls BOOLEAN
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
        AND TABLE_NAME IN ('players','accounts','guilds','guild_ranks','guild_invites',
                           'houses','bans','guild_wars','laac_bridge_commands')) <> 9 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAAC lifecycle requires transactional source tables';
    END IF;
    START TRANSACTION;
    SET v_transaction = TRUE;
    SELECT state,operation,payload,payload_hash,expires_at INTO v_state,v_operation,v_body,v_hash,v_deadline
      FROM laac_bridge_commands WHERE id=command_id AND server_key=expected_server AND profile=expected_profile
      AND protocol_version=1 AND operation IN
        ('guild.leadership.v1','guild.dissolve.v1','guild.lifecycle.admin.v1') FOR UPDATE;
    IF v_state IS NULL OR v_state <> 'queued' THEN COMMIT; LEAVE command_body; END IF;
    SET v_mode = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.mode'));
    SET v_action = JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.action'));
    IF SHA2(v_body,256) <> v_hash OR v_mode IS NULL OR v_action IS NULL
       OR v_mode NOT IN ('user','admin','system') OR v_action NOT IN ('transfer','dissolve')
       OR (v_mode='system' AND v_action<>'transfer')
       OR (v_mode='admin' AND (v_operation<>'guild.lifecycle.admin.v1' OR admin_allowed IS NOT TRUE))
       OR (v_mode<>'admin' AND v_operation<>IF(v_action='transfer','guild.leadership.v1','guild.dissolve.v1')) THEN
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
        ELSEIF checked_guild IS NULL OR checked_guild<>v_guild OR engine_offline IS NOT TRUE THEN
            SET v_rejection=IF(v_action='dissolve','guild_online','character_online'); END IF;
    END IF;
    IF v_rejection IS NULL THEN
        SELECT ownerid INTO v_actual_owner FROM guilds WHERE id=v_guild AND world_id=expected_world AND creationdata=v_created FOR UPDATE;
        SELECT account_id INTO v_owner_account FROM players WHERE id=v_owner AND world_id=expected_world FOR UPDATE;
        SELECT COUNT(*) INTO v_count FROM laac_legacy_membership WHERE guild_id=v_guild FOR UPDATE;
        IF v_actual_owner IS NULL OR v_actual_owner<>v_owner OR v_owner_account IS NULL
           OR v_owner_account<>v_account THEN
            SET v_rejection='guild_changed';
        ELSEIF v_mode='user' AND (NOT EXISTS (SELECT 1 FROM players WHERE world_id=expected_world AND account_id<>1 AND account_id IN (SELECT id FROM accounts WHERE group_id=1) AND id=v_owner AND deleted=0
                    AND group_id=1) OR EXISTS (SELECT 1 FROM laac_legacy_account_bans WHERE account_id=v_account
                    AND (expires_at=0 OR expires_at>UNIX_TIMESTAMP()))) THEN SET v_rejection='authority_changed';
        ELSEIF EXISTS (SELECT 1 FROM players o JOIN laac_legacy_membership m ON m.player_id=o.id AND o.online>0
                WHERE m.guild_id=v_guild AND (v_action='dissolve' OR o.id IN (v_owner,v_target))) THEN
            SET v_rejection=IF(v_action='dissolve','guild_online','character_online');
        END IF;
    END IF;
    IF v_rejection IS NULL AND v_mode='system' THEN
        IF COALESCE(JSON_TYPE(JSON_EXTRACT(v_body,'$.ban.started')),'')<>'STRING'
           OR COALESCE(JSON_TYPE(JSON_EXTRACT(v_body,'$.ban.moderator')),'')<>'STRING'
           OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.ban.started')),'') NOT REGEXP '^[0-9]{1,10}$'
           OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.ban.moderator')),'') NOT REGEXP '^[0-9]{1,10}$'
           OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.ban.reason_hash')),'') NOT REGEXP '^[a-f0-9]{64}$' THEN
            SET v_rejection='invalid_payload';
        ELSEIF NOT EXISTS (SELECT 1 FROM laac_legacy_account_bans b WHERE b.account_id=v_account AND b.expires_at=0
                AND b.banned_at=CAST(JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.ban.started')) AS UNSIGNED)
                AND b.banned_by=CAST(JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.ban.moderator')) AS UNSIGNED)
                AND BINARY SHA2(b.reason,256)=BINARY JSON_UNQUOTE(JSON_EXTRACT(v_body,'$.ban.reason_hash'))) THEN
            SET v_rejection='ban_changed';
        END IF;
    END IF;
    IF v_rejection IS NULL AND v_action='transfer' THEN
        SELECT p.account_id,m.rank_id,r.level INTO v_actual_account,v_actual_rank,v_role
          FROM players p JOIN laac_legacy_membership m ON m.player_id=p.id
          JOIN guild_ranks r ON r.id=m.rank_id AND r.guild_id=m.guild_id
          WHERE p.id=v_target AND m.guild_id=v_guild FOR UPDATE;
        IF v_actual_account IS NULL OR v_actual_account<>v_target_account OR v_actual_rank<>v_target_rank
           OR v_target=v_owner OR (v_mode<>'admin' AND v_role<>2)
           OR NOT EXISTS (SELECT 1 FROM players WHERE world_id=expected_world AND account_id<>1 AND account_id IN (SELECT id FROM accounts WHERE group_id=1) AND id=v_target AND deleted=0 AND group_id=1)
           OR EXISTS (SELECT 1 FROM laac_legacy_account_bans WHERE account_id=v_target_account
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
        IF NOT EXISTS (SELECT 1 FROM laac_legacy_membership WHERE guild_id=v_guild AND player_id=v_owner) THEN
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
            SELECT COUNT(*) INTO v_candidate_count FROM laac_legacy_membership m
              JOIN guild_ranks r ON r.id=m.rank_id AND r.guild_id=m.guild_id
              JOIN players p ON p.id=m.player_id JOIN accounts a ON a.id=p.account_id
              WHERE m.guild_id=v_guild AND r.level=2 AND p.id<>v_owner AND p.group_id=1
                AND p.deleted=0 AND p.account_id<>1 AND p.account_id IN (SELECT id FROM accounts WHERE group_id=1) AND NOT EXISTS (SELECT 1 FROM laac_legacy_account_bans b
                  WHERE b.account_id=p.account_id AND (b.expires_at=0 OR b.expires_at>UNIX_TIMESTAMP()));
            IF v_candidate_count<>v_expected_count THEN SET v_rejection='candidate_changed'; END IF;
            SELECT COUNT(*) INTO v_count FROM laac_legacy_membership m
              JOIN guild_ranks r ON r.id=m.rank_id AND r.guild_id=m.guild_id
              JOIN players p ON p.id=m.player_id
              JOIN JSON_TABLE(v_body,'$.candidates[*]' COLUMNS(id VARCHAR(10) PATH '$.id')) j
                ON CAST(j.id AS UNSIGNED)=p.id
              WHERE m.guild_id=v_guild AND r.level=2 AND p.id<>v_owner AND p.group_id=1
                AND p.deleted=0 AND p.account_id<>1 AND p.account_id IN (SELECT id FROM accounts WHERE group_id=1) AND NOT EXISTS (SELECT 1 FROM laac_legacy_account_bans b
                  WHERE b.account_id=p.account_id AND (b.expires_at=0 OR b.expires_at>UNIX_TIMESTAMP()));
            IF v_count<>v_expected_count THEN SET v_rejection='candidate_changed'; END IF;
            SELECT p.id INTO v_best FROM laac_legacy_membership m
              JOIN guild_ranks r ON r.id=m.rank_id AND r.guild_id=m.guild_id
              JOIN players p ON p.id=m.player_id
              JOIN JSON_TABLE(v_body,'$.candidates[*]' COLUMNS(
                id VARCHAR(10) PATH '$.id', joined_at BIGINT PATH '$.joined_at' NULL ON EMPTY NULL ON ERROR)) j
                ON CAST(j.id AS UNSIGNED)=p.id
              WHERE m.guild_id=v_guild AND r.level=2 AND p.id<>v_owner AND p.group_id=1
                AND p.deleted=0 AND p.account_id<>1 AND p.account_id IN (SELECT id FROM accounts WHERE group_id=1) AND NOT EXISTS (SELECT 1 FROM laac_legacy_account_bans b
                  WHERE b.account_id=p.account_id AND (b.expires_at=0 OR b.expires_at>UNIX_TIMESTAMP()))
              ORDER BY IF(v_known,j.joined_at,0),p.level DESC,p.id LIMIT 1 FOR UPDATE;
            IF v_best IS NULL OR v_best<>v_target THEN SET v_rejection='candidate_changed'; END IF;
        END IF;
    END IF;
    IF v_rejection IS NULL THEN
        IF v_action='dissolve' AND guild_halls AND EXISTS(SELECT 1 FROM houses WHERE world_id=expected_world
            AND guild<>0 AND owner=v_guild FOR UPDATE) THEN SET v_rejection='guild_house_owned'; END IF;
        IF EXISTS(SELECT 1 FROM players p JOIN guild_ranks r ON r.id=p.rank_id WHERE r.guild_id=v_guild
            AND p.world_id<>expected_world FOR UPDATE) THEN SET v_rejection='membership_changed'; END IF;
    END IF;
    IF v_rejection IS NULL AND v_action='dissolve' THEN
        CALL laac_legacy_prepare_guild_dissolution(v_guild,v_created,command_id,expected_world,
            expected_server,expected_profile,v_rejection);
    END IF;
    IF v_rejection IS NULL THEN
        IF v_action='transfer' THEN
            UPDATE players SET rank_id=v_vice_rank WHERE world_id=expected_world AND id=v_owner;
            UPDATE players SET rank_id=v_leader_rank WHERE world_id=expected_world AND id=v_target;
            UPDATE guilds SET ownerid=v_target WHERE id=v_guild AND world_id=expected_world AND creationdata=v_created AND ownerid=v_owner;
            SET v_result=JSON_OBJECT('owner_id',CAST(v_target AS CHAR));
            IF guild_halls THEN
                CALL laac_legacy_record_hall_transfer(command_id,expected_world,v_guild,v_owner,v_target,v_result);
            END IF;
        ELSE
            DELETE FROM guild_invites WHERE guild_id=v_guild;
            -- ondelete_guilds clears players.rank_id before the rank FK cascades.
            DELETE FROM guilds WHERE id=v_guild AND world_id=expected_world AND creationdata=v_created AND ownerid=v_owner;
        END IF;
    END IF;
    UPDATE laac_bridge_commands SET state=IF(v_rejection IS NULL,'applied','rejected'),
      result_code=COALESCE(v_rejection,IF(v_action='transfer','leadership_transferred','guild_dissolved')),
      result_json=v_result,completed_at=UNIX_TIMESTAMP() WHERE id=command_id;
    COMMIT;
END$$
DELIMITER ;
