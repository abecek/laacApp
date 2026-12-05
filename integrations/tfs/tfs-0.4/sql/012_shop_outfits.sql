-- Rows in grants are consumed by the native full player save. Receipts survive independently.
CREATE TABLE IF NOT EXISTS laac_legacy_outfit_grants (
    world_id TINYINT UNSIGNED NOT NULL,
    player_id INT NOT NULL,
    account_id INT NOT NULL,
    outfit_id SMALLINT UNSIGNED NOT NULL,
    addons TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (player_id, account_id, world_id, outfit_id),
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS laac_legacy_outfit_receipts (
    server_key VARCHAR(64) NOT NULL,
    delivery_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    operation VARCHAR(64) NOT NULL,
    payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (server_key, delivery_id)
) ENGINE=InnoDB;

DELIMITER $$
CREATE OR REPLACE PROCEDURE laac_legacy_shop_outfit_v2(
    IN command_id CHAR(26), IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64),
    IN world_key TINYINT UNSIGNED, IN observed VARCHAR(32), IN outfit_key INT UNSIGNED, IN observed_sex INT UNSIGNED
)
SQL SECURITY INVOKER
delivery: BEGIN
    DECLARE body LONGTEXT DEFAULT NULL;
    DECLARE digest CHAR(64);
    DECLARE op VARCHAR(64);
    DECLARE deadline BIGINT;
    DECLARE order_key CHAR(26);
    DECLARE account_key INT;
    DECLARE player_key INT;
    DECLARE source_sex INT DEFAULT NULL;
    DECLARE addon_mask INT;
    DECLARE previous_digest CHAR(64);
    DECLARE previous_operation VARCHAR(64);
    DECLARE outcome VARCHAR(64) DEFAULT NULL;
    DECLARE receipt LONGTEXT DEFAULT '{}';
    DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;

    START TRANSACTION;
    SELECT c.operation,c.payload,c.payload_hash,c.expires_at INTO op,body,digest,deadline
        FROM laac_bridge_commands c WHERE c.id=command_id AND c.server_key=expected_server AND c.profile=expected_profile
        AND c.protocol_version=1 AND c.state='queued' AND c.operation IN ('delivery.outfit.v2','delivery.addon.v2') FOR UPDATE;
    IF body IS NULL THEN COMMIT; LEAVE delivery; END IF;
    IF BINARY SHA2(body,256)<>BINARY digest OR JSON_TYPE(body)<>'OBJECT' OR JSON_LENGTH(body)<>6
        OR NOT (JSON_TYPE(JSON_EXTRACT(body,'$.deliveryId')) <=> 'STRING')
        OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.deliveryId')),'') NOT REGEXP BINARY '^[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}$'
        OR NOT (JSON_TYPE(JSON_EXTRACT(body,'$.accountId')) <=> 'STRING')
        OR NOT (JSON_TYPE(JSON_EXTRACT(body,'$.playerId')) <=> 'STRING')
        OR NOT (JSON_TYPE(JSON_EXTRACT(body,'$.addon')) <=> 'STRING')
        OR NOT (JSON_TYPE(JSON_EXTRACT(body,'$.femaleLookType')) <=> 'STRING')
        OR NOT (JSON_TYPE(JSON_EXTRACT(body,'$.maleLookType')) <=> 'STRING')
        OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.accountId')),'') NOT REGEXP '^[1-9][0-9]{0,9}$'
        OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.playerId')),'') NOT REGEXP '^[1-9][0-9]{0,9}$'
        OR CAST(JSON_UNQUOTE(JSON_EXTRACT(body,'$.accountId')) AS UNSIGNED)>2147483647
        OR CAST(JSON_UNQUOTE(JSON_EXTRACT(body,'$.playerId')) AS UNSIGNED)>2147483647
        OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.addon')),'') NOT REGEXP '^[0-3]$'
        OR (op='delivery.outfit.v2')<>(JSON_UNQUOTE(JSON_EXTRACT(body,'$.addon'))='0')
        OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.femaleLookType')),'') NOT REGEXP '^[1-9][0-9]{0,4}$'
        OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.maleLookType')),'') NOT REGEXP '^[1-9][0-9]{0,4}$'
        OR CAST(JSON_UNQUOTE(JSON_EXTRACT(body,'$.femaleLookType')) AS UNSIGNED)>65535
        OR CAST(JSON_UNQUOTE(JSON_EXTRACT(body,'$.maleLookType')) AS UNSIGNED)>65535 THEN
        SET outcome='invalid_cosmetic';
    ELSE
        SET order_key=JSON_UNQUOTE(JSON_EXTRACT(body,'$.deliveryId')), addon_mask=JSON_UNQUOTE(JSON_EXTRACT(body,'$.addon')),
            account_key=JSON_UNQUOTE(JSON_EXTRACT(body,'$.accountId')), player_key=JSON_UNQUOTE(JSON_EXTRACT(body,'$.playerId'));
        SELECT p.sex INTO source_sex FROM players p JOIN accounts a ON a.id=p.account_id WHERE p.id=player_key
            AND p.account_id=account_key AND p.world_id=world_key AND p.deleted=0 AND p.group_id=1
            AND a.id<>1 AND a.group_id=1 AND a.blocked=0 FOR UPDATE;
        SELECT r.operation,r.payload_hash INTO previous_operation,previous_digest FROM laac_legacy_outfit_receipts r
            WHERE r.server_key=expected_server AND r.delivery_id=order_key FOR UPDATE;
        IF previous_digest IS NOT NULL THEN
            IF previous_digest<>digest OR previous_operation<>op THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Existing outfit receipt conflicts with this order';
            END IF;
        ELSEIF deadline<=UNIX_TIMESTAMP() THEN SET outcome='expired';
        ELSEIF source_sex IS NULL THEN SET outcome='recipient_changed';
        ELSEIF source_sex<>observed_sex OR observed='unknown' THEN
            COMMIT; LEAVE delivery;
        ELSEIF observed IN ('unknown_outfit','already_owned','outfit_required','outfit_storage_full') THEN SET outcome=observed;
        ELSEIF observed='ready' AND outfit_key BETWEEN 1 AND 32767 THEN
            INSERT INTO laac_legacy_outfit_grants VALUES(world_key,player_key,account_key,outfit_key,addon_mask)
                ON DUPLICATE KEY UPDATE addons=addons | VALUES(addons);
            INSERT INTO laac_legacy_outfit_receipts VALUES(expected_server,order_key,op,digest);
        ELSE SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unknown outfit inspection result';
        END IF;
        IF outcome IS NULL THEN
            SET receipt=JSON_OBJECT('deliveryId',order_key,'accountId',CAST(account_key AS CHAR),'playerId',CAST(player_key AS CHAR));
        END IF;
    END IF;
    UPDATE laac_bridge_commands SET state=IF(outcome IS NULL,'applied','rejected'),result_code=COALESCE(outcome,'delivered'),
        result_json=receipt,completed_at=UNIX_TIMESTAMP() WHERE id=command_id;
    COMMIT;
END$$
DELIMITER ;
