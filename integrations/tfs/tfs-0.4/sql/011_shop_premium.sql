-- TFS rev. 3777 stores whole premium days and the timestamp of the last elapsed-day boundary.
-- A retry can use another bridge command ID. The order ID remains the same.
CREATE TABLE IF NOT EXISTS laac_legacy_premium_deliveries (
    server_key VARCHAR(64) NOT NULL,
    delivery_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    account_id INT NOT NULL,
    days_added INT NOT NULL,
    premium_ends_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (server_key, delivery_id)
) ENGINE=InnoDB;

DELIMITER $$
CREATE OR REPLACE PROCEDURE laac_legacy_premium_v2(
    IN command_id CHAR(26), IN expected_server VARCHAR(64), IN expected_profile VARCHAR(64)
)
SQL SECURITY INVOKER
delivery: BEGIN
    DECLARE body LONGTEXT DEFAULT NULL;
    DECLARE digest CHAR(64);
    DECLARE deadline BIGINT;
    DECLARE order_key CHAR(26);
    DECLARE account_key INT;
    DECLARE requested_days INT;
    DECLARE native_days INT DEFAULT NULL;
    DECLARE boundary BIGINT;
    DECLARE expiry BIGINT DEFAULT NULL;
    DECLARE previous_account INT;
    DECLARE previous_days INT;
    DECLARE outcome VARCHAR(64) DEFAULT NULL;
    DECLARE receipt LONGTEXT DEFAULT '{}';
    DECLARE epoch BIGINT DEFAULT UNIX_TIMESTAMP();
    DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;

    START TRANSACTION;
    SELECT c.payload,c.payload_hash,c.expires_at INTO body,digest,deadline
        FROM laac_bridge_commands c WHERE c.id=command_id AND c.server_key=expected_server
        AND c.profile=expected_profile AND c.protocol_version=1 AND c.state='queued'
        AND c.operation='delivery.premium.v2' FOR UPDATE;
    IF body IS NULL THEN COMMIT; LEAVE delivery; END IF;
    IF BINARY SHA2(body,256)<>BINARY digest OR JSON_TYPE(body)<>'OBJECT' OR JSON_LENGTH(body)<>3
        OR NOT (JSON_TYPE(JSON_EXTRACT(body,'$.deliveryId')) <=> 'STRING')
        OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.deliveryId')),'') NOT REGEXP BINARY '^[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}$'
        OR NOT (JSON_TYPE(JSON_EXTRACT(body,'$.accountId')) <=> 'STRING')
        OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.accountId')),'') NOT REGEXP '^[1-9][0-9]{0,9}$'
        OR CAST(JSON_UNQUOTE(JSON_EXTRACT(body,'$.accountId')) AS UNSIGNED)>2147483647
        OR NOT (JSON_TYPE(JSON_EXTRACT(body,'$.value')) <=> 'STRING')
        OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(body,'$.value')),'') NOT REGEXP '^[1-9][0-9]{0,3}$'
        OR CAST(JSON_UNQUOTE(JSON_EXTRACT(body,'$.value')) AS UNSIGNED)>7300 THEN
        SET outcome='invalid_delivery';
    ELSE
        SET order_key=JSON_UNQUOTE(JSON_EXTRACT(body,'$.deliveryId'));
        SET account_key=CAST(JSON_UNQUOTE(JSON_EXTRACT(body,'$.accountId')) AS UNSIGNED);
        SET requested_days=CAST(JSON_UNQUOTE(JSON_EXTRACT(body,'$.value')) AS UNSIGNED);
        SELECT a.premdays,a.lastday INTO native_days,boundary FROM accounts a
            WHERE a.id=account_key AND a.id<>1 AND a.blocked=0 FOR UPDATE;
        SELECT d.account_id,d.days_added,d.premium_ends_at INTO previous_account,previous_days,expiry
            FROM laac_legacy_premium_deliveries d WHERE d.delivery_id=order_key AND d.server_key=expected_server FOR UPDATE;
        IF expiry IS NOT NULL THEN
            IF previous_account<>account_key OR previous_days<>requested_days THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Existing premium receipt conflicts with this order';
            END IF;
        ELSEIF deadline<=epoch THEN SET outcome='expired';
        ELSEIF native_days IS NULL THEN SET outcome='account_unavailable';
        ELSEIF native_days=65535 THEN SET outcome='already_permanent_premium';
        ELSEIF native_days<0 OR native_days>65535 OR boundary>epoch THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid native premium state';
        ELSE
            -- Preserve unused fractions of a day. Restart from now when the old entitlement has expired.
            IF boundary=0 THEN SET boundary=epoch; END IF;
            IF native_days=0 OR boundary+native_days*86400<=epoch THEN
                SET native_days=0, boundary=epoch;
            ELSE
                SET native_days=native_days-FLOOR((epoch-boundary)/86400),
                    boundary=epoch-MOD(epoch-boundary,86400);
            END IF;
            IF native_days+requested_days>65534 THEN SET outcome='premium_expiry_out_of_range';
            ELSE
                SET native_days=native_days+requested_days, expiry=boundary+native_days*86400;
                UPDATE accounts SET premdays=native_days,lastday=boundary WHERE id=account_key;
                INSERT INTO laac_legacy_premium_deliveries VALUES(expected_server,order_key,account_key,requested_days,expiry);
            END IF;
        END IF;
        IF outcome IS NULL THEN
            SET receipt=JSON_OBJECT('deliveryId',order_key,'accountId',CAST(account_key AS CHAR),'premiumEndsAt',CAST(expiry AS CHAR));
        END IF;
    END IF;
    UPDATE laac_bridge_commands SET state=IF(outcome IS NULL,'applied','rejected'),result_code=COALESCE(outcome,'delivered'),
        result_json=receipt,completed_at=epoch WHERE id=command_id;
    COMMIT;
END$$
DELIMITER ;
