-- Source-owned war ledger. No application migration installs this file in the game database.
CREATE TABLE IF NOT EXISTS laac_bridge_wars (
    war_id INT NOT NULL PRIMARY KEY,
    server_key VARCHAR(64) NOT NULL,
    profile VARCHAR(64) NOT NULL,
    agreement_id BIGINT UNSIGNED NOT NULL,
    guild_one INT NOT NULL,
    guild_two INT NOT NULL,
    one_created BIGINT UNSIGNED NOT NULL,
    two_created BIGINT UNSIGNED NOT NULL,
    terms LONGTEXT NOT NULL CHECK (JSON_VALID(terms)),
    started_at BIGINT UNSIGNED NOT NULL,
    due_at BIGINT UNSIGNED NOT NULL,
    one_kills INT UNSIGNED NOT NULL DEFAULT 0,
    two_kills INT UNSIGNED NOT NULL DEFAULT 0,
    terminal_receipt LONGTEXT NULL CHECK (JSON_VALID(terminal_receipt)),
    ended_at BIGINT UNSIGNED NULL,
    runtime_version INT NOT NULL DEFAULT 1,
    refreshed_version INT NOT NULL DEFAULT 0,
    pending_runtime TINYINT AS (runtime_version>refreshed_version) VIRTUAL,
    UNIQUE KEY war_agreement (server_key,profile,agreement_id),
    INDEX war_due (server_key,profile,ended_at,due_at),
    INDEX war_pending (server_key,profile,pending_runtime,war_id),
    INDEX war_one (guild_one), INDEX war_two (guild_two)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS laac_bridge_war_commands (
    command_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    war_id INT NOT NULL,
    phase VARCHAR(8) NOT NULL,
    payload_hash CHAR(64) CHARACTER SET ascii NOT NULL,
    FOREIGN KEY (command_id) REFERENCES laac_bridge_commands(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS laac_bridge_war_deaths (
    event_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    event_hash CHAR(64) CHARACTER SET ascii NOT NULL,
    war_id INT NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    INDEX war_deaths (war_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS laac_bridge_war_notices (
    war_id INT NOT NULL,
    phase VARCHAR(8) NOT NULL,
    guild_id INT NOT NULL,
    character_id INT NOT NULL,
    account_id INT NOT NULL,
    attempted_at BIGINT UNSIGNED NULL,
    claim_token CHAR(36) CHARACTER SET ascii NULL,
    PRIMARY KEY (war_id,phase,guild_id,character_id),
    INDEX pending_notice (attempted_at,war_id)
) ENGINE=InnoDB;
-- character_id=0 is a separate once-only channel notice, including a guild with no online members.
DELIMITER $$
CREATE OR REPLACE PROCEDURE laac_bridge_war_notice_locked(IN war_key INT, IN notice_phase VARCHAR(8))
SQL SECURITY INVOKER
BEGIN
    IF @@in_transaction=0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='War notice needs transaction'; END IF;
    INSERT IGNORE INTO laac_bridge_war_notices(war_id,phase,guild_id,character_id,account_id)
      SELECT war_key,notice_phase,m.guild_id,p.id,p.account_id FROM guild_membership m
      JOIN players p ON p.id=m.player_id JOIN laac_bridge_wars w ON w.war_id=war_key
      WHERE m.guild_id IN (w.guild_one,w.guild_two);
    INSERT IGNORE INTO laac_bridge_war_notices(war_id,phase,guild_id,character_id,account_id)
      SELECT war_key,notice_phase,guild_one,0,0 FROM laac_bridge_wars WHERE war_id=war_key;
    INSERT IGNORE INTO laac_bridge_war_notices(war_id,phase,guild_id,character_id,account_id)
      SELECT war_key,notice_phase,guild_two,0,0 FROM laac_bridge_wars WHERE war_id=war_key;
END$$
CREATE OR REPLACE PROCEDURE laac_bridge_war_end_locked(
    IN war_key INT, IN end_cause VARCHAR(32), IN end_outcome VARCHAR(16), IN origin_key VARCHAR(80)
)
SQL SECURITY INVOKER
body: BEGIN
    DECLARE previous LONGTEXT;
    DECLARE score_one INT;
    DECLARE score_two INT;
    DECLARE started BIGINT;
    DECLARE end_time BIGINT;
    DECLARE final_outcome VARCHAR(16);
    IF @@in_transaction=0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='War end needs transaction'; END IF;
    SELECT terminal_receipt,one_kills,two_kills,started_at INTO previous,score_one,score_two,started
      FROM laac_bridge_wars WHERE war_id=war_key FOR UPDATE;
    IF previous IS NOT NULL THEN LEAVE body; END IF;
    IF started IS NULL OR COALESCE(end_cause,'') NOT IN
       ('peace','surrender','administrative','guild_deleted','time_limit','frag_limit') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid war end';
    END IF;
    SET final_outcome=IF(end_outcome='source',IF(score_one=score_two,'draw',IF(score_one>score_two,'one','two')),
                         end_outcome);
    IF COALESCE(final_outcome,'') NOT IN ('one','two','draw','unresolved')
       OR (final_outcome='unresolved' AND end_cause<>'administrative') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid war outcome';
    END IF;
    SET end_time=UNIX_TIMESTAMP();
    UPDATE laac_bridge_wars SET terminal_receipt=JSON_OBJECT('war_id',CAST(war_key AS CHAR),
        'started_at',CAST(started AS UNSIGNED),'ended_at',CAST(end_time AS UNSIGNED),
        'reason',end_cause,'outcome',final_outcome,
        'one_kills',CAST(score_one AS UNSIGNED),'two_kills',CAST(score_two AS UNSIGNED),'terminal_id',origin_key),
        ended_at=end_time,runtime_version=runtime_version+1
      WHERE war_id=war_key AND terminal_receipt IS NULL;
    UPDATE guild_wars SET status=4,ended=end_time WHERE id=war_key;
    UPDATE laac_bridge_war_notices SET attempted_at=end_time
      WHERE war_id=war_key AND phase='start' AND attempted_at IS NULL;
    CALL laac_bridge_war_notice_locked(war_key,'end');
END$$
CREATE OR REPLACE PROCEDURE laac_bridge_war_command_v1(
    IN command_key CHAR(26), IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64),
    IN allow_admin BOOLEAN
)
SQL SECURITY INVOKER
body: BEGIN
    DECLARE payload_body LONGTEXT;
    DECLARE command_operation VARCHAR(64);
    DECLARE deadline BIGINT;
    DECLARE current_state VARCHAR(16);
    DECLARE rejection VARCHAR(64) DEFAULT NULL;
    DECLARE one_id INT;
    DECLARE two_id INT;
    DECLARE one_birth BIGINT;
    DECLARE two_birth BIGINT;
    DECLARE one_owner INT;
    DECLARE two_owner INT;
    DECLARE current_birth BIGINT;
    DECLARE current_owner INT;
    DECLARE selected_war INT DEFAULT NULL;
    DECLARE agreement_key BIGINT;
    DECLARE rules LONGTEXT;
    DECLARE phase VARCHAR(8);
    DECLARE cause VARCHAR(32);
    DECLARE outcome VARCHAR(16);
    DECLARE actor_id INT;
    DECLARE actor_guild INT;
    DECLARE actual_start BIGINT;
    DECLARE original_rules LONGTEXT;
    DECLARE terminal LONGTEXT;
    DECLARE field_name VARCHAR(64);
    DECLARE field_value LONGTEXT;
    DECLARE field_names LONGTEXT;
    DECLARE field_index INT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
    IF @@in_transaction<>0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Standalone war CALL required'; END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB'
        AND TABLE_NAME IN ('guilds','players','guild_membership','account_bans','guild_wars','guildwar_kills',
          'laac_bridge_commands','laac_bridge_wars','laac_bridge_war_commands','laac_bridge_war_deaths',
          'laac_bridge_war_notices'))<>11 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='War writes require transactional source tables';
    END IF;
    START TRANSACTION;
    SELECT payload,operation,expires_at,state INTO payload_body,command_operation,deadline,current_state
      FROM laac_bridge_commands WHERE id=command_key AND protocol_version=1
      AND server_key=expected_server AND profile=expected_profile
      AND operation IN ('guild.war.start.v1','guild.war.end.v1')
      AND JSON_VALID(payload) AND BINARY SHA2(payload,256)=BINARY payload_hash FOR UPDATE;
    IF current_state IS NULL OR current_state<>'queued' THEN COMMIT; LEAVE body; END IF;
    IF EXISTS(SELECT 1 FROM laac_bridge_war_commands WHERE command_id=command_key) THEN
        COMMIT; LEAVE body;
    END IF;
    SET phase=IF(command_operation='guild.war.start.v1','start','end');
    IF OCTET_LENGTH(payload_body)>16384 OR JSON_TYPE(payload_body)<>'OBJECT'
       OR JSON_LENGTH(payload_body)<>8 THEN SET rejection='invalid_payload'; END IF;
    SET field_names='["agreement_id","identities.one.id","identities.two.id","identities.one.created",'
        '"identities.two.created","identities.one.owner","identities.two.owner"]';
    WHILE field_index<JSON_LENGTH(field_names) DO
        SET field_name=JSON_UNQUOTE(JSON_EXTRACT(field_names,CONCAT('$[',field_index,']')));
        SET field_value=JSON_UNQUOTE(JSON_EXTRACT(payload_body,CONCAT('$.',field_name)));
        IF COALESCE(JSON_TYPE(JSON_EXTRACT(payload_body,CONCAT('$.',field_name))),'')<>'STRING'
           OR field_value NOT REGEXP '^[0-9]{1,10}$' OR CAST(field_value AS UNSIGNED)>4294967295
           OR (field_name NOT LIKE '%.created' AND CAST(field_value AS UNSIGNED)=0) THEN
            SET rejection='invalid_payload';
        END IF;
        SET field_index=field_index+1;
    END WHILE;
    IF rejection IS NOT NULL THEN
        UPDATE laac_bridge_commands SET state='rejected',result_code=rejection,result_json='{}',
          completed_at=UNIX_TIMESTAMP() WHERE id=command_key;
        COMMIT; LEAVE body;
    END IF;
    SET one_id=JSON_UNQUOTE(JSON_EXTRACT(payload_body,'$.identities.one.id'));
    SET two_id=JSON_UNQUOTE(JSON_EXTRACT(payload_body,'$.identities.two.id'));
    SET one_birth=JSON_UNQUOTE(JSON_EXTRACT(payload_body,'$.identities.one.created'));
    SET two_birth=JSON_UNQUOTE(JSON_EXTRACT(payload_body,'$.identities.two.created'));
    SET one_owner=JSON_UNQUOTE(JSON_EXTRACT(payload_body,'$.identities.one.owner'));
    SET two_owner=JSON_UNQUOTE(JSON_EXTRACT(payload_body,'$.identities.two.owner'));
    SET agreement_key=JSON_UNQUOTE(JSON_EXTRACT(payload_body,'$.agreement_id'));
    SET rules=JSON_EXTRACT(payload_body,'$.terms');
    IF one_id=two_id THEN SET rejection='same_guild'; END IF;
    -- All war starts serialize the same ordered pair before inspecting source wars.
    IF rejection IS NULL THEN
        SELECT creationdata INTO current_birth FROM guilds WHERE id=LEAST(one_id,two_id) FOR UPDATE;
        SELECT creationdata INTO current_birth FROM guilds WHERE id=GREATEST(one_id,two_id) FOR UPDATE;
        SELECT war_id INTO selected_war FROM laac_bridge_wars
          WHERE server_key=expected_server AND profile=expected_profile AND agreement_id=agreement_key FOR UPDATE;
    END IF;
    IF rejection IS NULL AND phase='start' AND selected_war IS NULL THEN
        IF deadline<=UNIX_TIMESTAMP() THEN SET rejection='expired'; END IF;
        IF COALESCE(JSON_UNQUOTE(JSON_EXTRACT(payload_body,'$.mode')),'') NOT IN ('consensual','unilateral')
           OR COALESCE(JSON_TYPE(rules),'')<>'OBJECT'
           OR COALESCE(JSON_TYPE(JSON_EXTRACT(rules,'$.duration_days')),'')<>'INTEGER'
           OR COALESCE(JSON_TYPE(JSON_EXTRACT(rules,'$.frag_limit')),'')<>'INTEGER'
           OR JSON_EXTRACT(rules,'$.duration_days') NOT BETWEEN 1 AND 100000
           OR JSON_EXTRACT(rules,'$.frag_limit') NOT BETWEEN 1 AND 100000
           OR COALESCE(JSON_EXTRACT(rules,'$.stake'),'')<>JSON_OBJECT('type','none')
           OR JSON_LENGTH(rules)<>9
           OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(rules,'$.surrender_sides')),'')
                NOT IN ('both','aggressor','defender')
           OR COALESCE(JSON_TYPE(JSON_EXTRACT(rules,'$.surrender_after_days')),'')<>'INTEGER'
           OR JSON_EXTRACT(rules,'$.surrender_after_days') NOT BETWEEN 0 AND 100000
           OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(rules,'$.scoring_policy')),'')<>'bilateral-frags-v1'
           OR COALESCE(JSON_TYPE(JSON_EXTRACT(payload_body,'$.not_before')),'')<>'INTEGER'
           OR JSON_EXTRACT(payload_body,'$.not_before')>UNIX_TIMESTAMP() THEN
            SET rejection='invalid_rules';
        END IF;
        IF NOT EXISTS(SELECT 1 FROM guilds WHERE id=one_id AND ownerid=one_owner AND creationdata=one_birth)
           OR NOT EXISTS(SELECT 1 FROM guilds WHERE id=two_id AND ownerid=two_owner AND creationdata=two_birth) THEN
            SET rejection='guild_changed';
        END IF;
        IF EXISTS(SELECT 1 FROM players p LEFT JOIN account_bans b ON b.account_id=p.account_id
                  AND (b.expires_at=0 OR b.expires_at>UNIX_TIMESTAMP())
                  WHERE p.id IN (one_owner,two_owner) AND (p.deletion<>0 OR p.deleted<>0 OR b.account_id IS NOT NULL))
           OR (SELECT COUNT(*) FROM players WHERE id IN (one_owner,two_owner))<>2 THEN
            SET rejection='leader_ineligible';
        END IF;
        IF EXISTS(SELECT 1 FROM guild_wars WHERE status=1 AND ended=0
                  AND ((guild1=one_id AND guild2=two_id) OR (guild1=two_id AND guild2=one_id))) THEN
            SET rejection='pair_in_war';
        END IF;
        IF rejection IS NULL THEN
            INSERT INTO guild_wars(guild1,guild2,name1,name2,status,started,ended)
              SELECT one_id,two_id,a.name,b.name,1,UNIX_TIMESTAMP(),0 FROM guilds a JOIN guilds b
              WHERE a.id=one_id AND b.id=two_id;
            SET selected_war=LAST_INSERT_ID();
            INSERT INTO laac_bridge_wars(war_id,server_key,profile,agreement_id,guild_one,guild_two,
                one_created,two_created,terms,started_at,due_at)
              VALUES(selected_war,expected_server,expected_profile,agreement_key,one_id,two_id,
                one_birth,two_birth,rules,UNIX_TIMESTAMP(),
                UNIX_TIMESTAMP()+CAST(JSON_EXTRACT(rules,'$.duration_days') AS UNSIGNED)*86400);
            CALL laac_bridge_war_notice_locked(selected_war,'start');
        END IF;
    END IF;
    IF rejection IS NULL AND selected_war IS NULL THEN SET rejection='unknown_war'; END IF;
    IF rejection IS NULL THEN
        SELECT terminal_receipt,started_at,terms INTO terminal,actual_start,original_rules
          FROM laac_bridge_wars WHERE war_id=selected_war AND guild_one=one_id AND guild_two=two_id
          AND one_created=one_birth AND two_created=two_birth FOR UPDATE;
        IF actual_start IS NULL OR COALESCE(JSON_COMPACT(rules),'')<>JSON_COMPACT(original_rules) THEN
            SET rejection='war_identity_changed';
        END IF;
    END IF;
    IF rejection IS NULL AND phase='end' THEN
        IF COALESCE(JSON_TYPE(JSON_EXTRACT(payload_body,'$.started_at')),'')<>'INTEGER'
           OR JSON_EXTRACT(payload_body,'$.started_at')<>actual_start
           OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(payload_body,'$.external_war_id')),'')
                <>CAST(selected_war AS CHAR) THEN
            SET rejection='war_identity_changed';
        ELSEIF terminal IS NULL THEN
            IF deadline<=UNIX_TIMESTAMP() THEN SET rejection='expired'; END IF;
            SET cause=JSON_UNQUOTE(JSON_EXTRACT(payload_body,'$.requested_result.reason'));
            SET outcome=JSON_UNQUOTE(JSON_EXTRACT(payload_body,'$.requested_result.outcome'));
            SET actor_id=JSON_UNQUOTE(JSON_EXTRACT(payload_body,'$.requested_result.actor.character'));
            SET actor_guild=JSON_UNQUOTE(JSON_EXTRACT(payload_body,'$.requested_result.actor.guild'));
            IF cause IN ('peace','surrender') THEN
                SELECT ownerid INTO current_owner FROM guilds WHERE id=actor_guild;
                IF actor_id IS NULL OR actor_guild IS NULL OR current_owner IS NULL
                   OR actor_id<>current_owner OR actor_guild NOT IN (one_id,two_id)
                   OR NOT EXISTS(SELECT 1 FROM players p WHERE p.id=actor_id AND p.deletion=0 AND p.deleted=0
                       AND NOT EXISTS(SELECT 1 FROM account_bans b WHERE b.account_id=p.account_id
                         AND (b.expires_at=0 OR b.expires_at>UNIX_TIMESTAMP()))) THEN
                    SET rejection='authority_changed';
                END IF;
                IF cause='peace' AND outcome<>'draw' THEN SET rejection='invalid_outcome'; END IF;
                IF cause='surrender' AND (outcome<>IF(actor_guild=one_id,'two','one')
                   OR UNIX_TIMESTAMP()<actual_start+JSON_EXTRACT(original_rules,'$.surrender_after_days')*86400
                   OR (JSON_UNQUOTE(JSON_EXTRACT(original_rules,'$.surrender_sides'))<>'both'
                     AND JSON_UNQUOTE(JSON_EXTRACT(original_rules,'$.surrender_sides'))<>
                       IF(actor_guild=one_id,'aggressor','defender'))) THEN
                    SET rejection='surrender_forbidden'; END IF;
            ELSEIF cause='administrative' THEN
                IF allow_admin IS NOT TRUE
                   OR COALESCE(JSON_EXTRACT(payload_body,'$.requested_result.admin_id'),0)<1 THEN
                    SET rejection='admin_disabled';
                END IF;
            ELSEIF cause='time_limit' THEN
                IF outcome<>'source' OR NOT EXISTS(SELECT 1 FROM laac_bridge_wars
                    WHERE war_id=selected_war AND due_at<=UNIX_TIMESTAMP()) THEN SET rejection='not_due'; END IF;
            ELSEIF cause='guild_deleted' THEN
                IF EXISTS(SELECT 1 FROM guilds WHERE id=one_id AND creationdata=one_birth)
                   AND EXISTS(SELECT 1 FROM guilds WHERE id=two_id AND creationdata=two_birth) THEN
                    SET rejection='guild_still_exists';
                ELSE
                    SET outcome=IF(NOT EXISTS(SELECT 1 FROM guilds WHERE id=one_id AND creationdata=one_birth),
                        IF(NOT EXISTS(SELECT 1 FROM guilds WHERE id=two_id AND creationdata=two_birth),
                            'draw','two'),'one');
                END IF;
            ELSE
                SET rejection='no_authorized_end';
            END IF;
            IF rejection IS NULL THEN
                CALL laac_bridge_war_end_locked(selected_war,cause,outcome,CONCAT('command:',command_key));
            END IF;
        END IF;
    END IF;
    IF rejection IS NOT NULL THEN
        -- Validation precedes business writes; SQL errors roll back rather than masquerading as rejection.
        UPDATE laac_bridge_commands SET state='rejected',result_code=rejection,result_json='{}',
            completed_at=UNIX_TIMESTAMP() WHERE id=command_key;
    ELSE
        INSERT INTO laac_bridge_war_commands(command_id,war_id,phase,payload_hash)
          SELECT command_key,selected_war,phase,payload_hash FROM laac_bridge_commands WHERE id=command_key;
    END IF;
    COMMIT;
END$$
-- The context-free entry point fails closed; old scripts must never reattribute retries using current membership.
CREATE OR REPLACE PROCEDURE laac_bridge_war_death_v1(
    IN death_key CHAR(36), IN victim_id INT, IN killer_id INT,
    IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64)
)
SQL SECURITY INVOKER
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Frozen war death context v2 required';
END$$
CREATE OR REPLACE PROCEDURE laac_bridge_war_death_v2(
    IN death_key CHAR(36), IN war_key INT, IN war_started BIGINT, IN occurred_at BIGINT,
    IN victim_id INT, IN killer_id INT, IN victim_guild INT, IN killer_guild INT,
    IN victim_name VARCHAR(255), IN killer_name VARCHAR(255),
    IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64)
)
SQL SECURITY INVOKER
body: BEGIN
    DECLARE native_start BIGINT;
    DECLARE native_state INT;
    DECLARE native_end BIGINT;
    DECLARE original_one INT;
    DECLARE original_two INT;
    DECLARE event_digest CHAR(64);
    DECLARE original_digest CHAR(64);
    DECLARE terminal LONGTEXT;
    DECLARE due BIGINT;
    DECLARE rule_limit INT;
    DECLARE total INT;
    DECLARE managed BOOLEAN DEFAULT FALSE;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
    IF @@in_transaction<>0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Standalone death CALL required'; END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB'
        AND TABLE_NAME IN ('guild_wars','guildwar_kills','laac_bridge_wars',
            'laac_bridge_war_deaths','laac_bridge_war_notices'))<>5 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='War deaths require transactional source tables';
    END IF;
    IF COALESCE(death_key,'') NOT REGEXP '^[a-fA-F0-9-]{36}$'
       OR COALESCE(victim_id,0)<1 OR COALESCE(killer_id,0)<1 OR victim_id=killer_id
       OR COALESCE(victim_guild,0)<1 OR COALESCE(killer_guild,0)<1 OR victim_guild=killer_guild
       OR COALESCE(war_key,0)<1 OR COALESCE(war_started,0)<1
       OR COALESCE(occurred_at,0)<war_started OR occurred_at>UNIX_TIMESTAMP()+5
       OR NULLIF(TRIM(victim_name),'') IS NULL OR NULLIF(TRIM(killer_name),'') IS NULL
       OR NULLIF(expected_server,'') IS NULL OR NULLIF(expected_profile,'') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid frozen death context';
    END IF;
    SET event_digest=SHA2(JSON_OBJECT('war',war_key,'started',war_started,'occurred',occurred_at,
        'victim',victim_id,'killer',killer_id,'victim_guild',victim_guild,'killer_guild',killer_guild,
        'victim_name',victim_name,'killer_name',killer_name,'server',expected_server,'profile',expected_profile),256);
    START TRANSACTION;
    SELECT event_hash INTO original_digest FROM laac_bridge_war_deaths WHERE event_id=death_key FOR UPDATE;
    IF original_digest IS NOT NULL THEN
        IF BINARY original_digest<>BINARY event_digest THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Death identity reused';
        END IF;
        COMMIT; LEAVE body;
    END IF;
    SELECT started,status,ended,guild1,guild2 INTO native_start,native_state,native_end,original_one,original_two
      FROM guild_wars WHERE id=war_key FOR UPDATE;
    IF native_start IS NULL OR native_start<>war_started
       OR NOT ((original_one=killer_guild AND original_two=victim_guild)
         OR (original_two=killer_guild AND original_one=victim_guild)) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Original war identity unavailable';
    END IF;
    SET managed=EXISTS(SELECT 1 FROM laac_bridge_wars WHERE war_id=war_key);
    IF managed THEN
        SELECT terminal_receipt,due_at,JSON_EXTRACT(terms,'$.frag_limit') INTO terminal,due,rule_limit
          FROM laac_bridge_wars WHERE war_id=war_key AND server_key=expected_server
          AND profile=expected_profile AND started_at=war_started FOR UPDATE;
        IF due IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Foreign war scope'; END IF;
    END IF;
    -- Deduplicate even an ignored late event, but never alter a committed result or redirect it to another war.
    INSERT INTO laac_bridge_war_deaths(event_id,event_hash,war_id,created_at)
      VALUES(death_key,event_digest,war_key,occurred_at);
    IF native_state<>1 OR native_end<>0 OR terminal IS NOT NULL THEN
        COMMIT; LEAVE body;
    END IF;
    IF managed AND occurred_at>=due THEN
        CALL laac_bridge_war_end_locked(war_key,'time_limit','source',CONCAT('deadline:',war_key));
        COMMIT; LEAVE body;
    END IF;
    INSERT INTO guildwar_kills(killer,target,killerguild,targetguild,warid,time)
      VALUES(killer_name,victim_name,killer_guild,victim_guild,war_key,occurred_at);
    IF managed THEN
        UPDATE laac_bridge_wars SET one_kills=one_kills+IF(guild_one=killer_guild,1,0),
            two_kills=two_kills+IF(guild_two=killer_guild,1,0) WHERE war_id=war_key;
        SELECT GREATEST(one_kills,two_kills) INTO total FROM laac_bridge_wars WHERE war_id=war_key;
        IF total>=rule_limit THEN
            CALL laac_bridge_war_end_locked(war_key,'frag_limit','source',CONCAT('death:',death_key));
        ELSEIF due<=UNIX_TIMESTAMP() THEN
            CALL laac_bridge_war_end_locked(war_key,'time_limit','source',CONCAT('deadline:',war_key));
        END IF;
    END IF;
    COMMIT;
END$$
CREATE OR REPLACE PROCEDURE laac_bridge_war_due_v1(
    IN war_key INT, IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64)
)
SQL SECURITY INVOKER
body: BEGIN
    DECLARE due BIGINT;
    DECLARE terminal LONGTEXT;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
    IF @@in_transaction<>0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Standalone deadline CALL required'; END IF;
    START TRANSACTION;
    SELECT due_at,terminal_receipt INTO due,terminal FROM laac_bridge_wars
      WHERE war_id=war_key AND server_key=expected_server AND profile=expected_profile FOR UPDATE;
    IF terminal IS NULL AND due<=UNIX_TIMESTAMP() THEN
        CALL laac_bridge_war_end_locked(war_key,'time_limit','source',CONCAT('deadline:',war_key));
    END IF;
    COMMIT;
END$$
CREATE OR REPLACE PROCEDURE laac_bridge_war_dissolve_locked(
    IN guild_key INT, IN birth BIGINT, IN origin_key CHAR(26)
)
SQL SECURITY INVOKER
BEGIN
    DECLARE finished BOOLEAN DEFAULT FALSE;
    DECLARE war_key INT;
    DECLARE winner VARCHAR(16);
    DECLARE wars CURSOR FOR SELECT war_id,IF(guild_one=guild_key,'two','one') FROM laac_bridge_wars
      WHERE terminal_receipt IS NULL AND ((guild_one=guild_key AND one_created=birth)
        OR (guild_two=guild_key AND two_created=birth)) ORDER BY war_id FOR UPDATE;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET finished=TRUE;
    IF @@in_transaction=0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Dissolution needs transaction'; END IF;
    IF (SELECT COUNT(*) FROM laac_bridge_wars WHERE terminal_receipt IS NULL
        AND (guild_one=guild_key OR guild_two=guild_key))>100 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Dissolution war bound exceeded';
    END IF;
    OPEN wars;
    war_loop: LOOP
        FETCH wars INTO war_key,winner;
        IF finished THEN LEAVE war_loop; END IF;
        CALL laac_bridge_war_end_locked(war_key,'guild_deleted',winner,CONCAT('dissolution:',origin_key));
    END LOOP;
    CLOSE wars;
END$$
CREATE OR REPLACE PROCEDURE laac_bridge_war_ack_v1(IN command_key CHAR(26))
SQL SECURITY INVOKER
BEGIN
    UPDATE laac_bridge_commands c JOIN laac_bridge_war_commands e ON e.command_id=c.id
      JOIN laac_bridge_wars w ON w.war_id=e.war_id
      SET c.state='applied',c.completed_at=UNIX_TIMESTAMP(),
        c.result_code=IF(w.terminal_receipt IS NOT NULL,
          IF(JSON_UNQUOTE(JSON_EXTRACT(w.terminal_receipt,'$.terminal_id'))=CONCAT('command:',c.id),
             'war_ended','war_already_ended'),'war_started'),
        c.result_json=IF(w.terminal_receipt IS NOT NULL,
          JSON_SET(w.terminal_receipt,'$.runtime','applied','$.already_ended',
            JSON_UNQUOTE(JSON_EXTRACT(w.terminal_receipt,'$.terminal_id'))<>CONCAT('command:',c.id)),
          JSON_OBJECT('war_id',CAST(w.war_id AS CHAR),'started_at',w.started_at,'runtime','applied'))
      WHERE c.id=command_key AND c.state='queued' AND w.refreshed_version=w.runtime_version
        AND BINARY e.payload_hash=BINARY c.payload_hash AND BINARY SHA2(c.payload,256)=BINARY c.payload_hash
        AND (e.phase='start' OR w.terminal_receipt IS NOT NULL);
END$$
DELIMITER ;
