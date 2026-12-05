-- Install in the game database with TFS stopped. A command claimed by the native dispatcher must never be replayed.
CREATE TABLE IF NOT EXISTS laac_legacy_house_holds (
    world_id TINYINT UNSIGNED NOT NULL, reservation_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    kind ENUM('bid','fee') NOT NULL, state ENUM('held','released','captured') NOT NULL,
    house_id INT UNSIGNED NOT NULL, auction_id BIGINT UNSIGNED NOT NULL, player_id INT UNSIGNED NOT NULL,
    account_id INT UNSIGNED NOT NULL, guild_id INT UNSIGNED NOT NULL, amount BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (world_id,reservation_id), INDEX capacity (world_id,account_id,state)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS laac_legacy_house_purchases (
    world_id TINYINT UNSIGNED NOT NULL, house_id INT UNSIGNED NOT NULL, owner_id INT UNSIGNED NOT NULL,
    guild_id INT UNSIGNED NOT NULL, primary_price BIGINT UNSIGNED NOT NULL, acquisition_price BIGINT UNSIGNED NOT NULL,
    revision BIGINT UNSIGNED NOT NULL, acquisition_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (world_id,house_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS laac_legacy_house_operations (
    command_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    nonce CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    world_id TINYINT UNSIGNED NOT NULL, house_id INT UNSIGNED NOT NULL, player_id INT UNSIGNED NOT NULL,
    seller_id INT UNSIGNED NOT NULL, operation VARCHAR(64) NOT NULL, payload_hash CHAR(64) NOT NULL,
    state ENUM('executing','applied','rejected') NOT NULL, code VARCHAR(64) NOT NULL,
    receipt LONGTEXT NOT NULL CHECK(JSON_VALID(receipt)), plan LONGTEXT NOT NULL CHECK(JSON_VALID(plan)),
    run_token CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    INDEX house_pending (world_id,state,house_id)
) ENGINE=InnoDB;

DELIMITER $$
-- This procedure owns the once-only claim. Stage source checks and all amounts before the game touches a live object.
CREATE OR REPLACE PROCEDURE laac_legacy_house_prepare(
    IN cmd CHAR(26), IN scope_key VARCHAR(64), IN wid TINYINT UNSIGNED, IN ticket CHAR(36), IN guild_halls BOOLEAN
)
SQL SECURITY INVOKER
body: BEGIN
    DECLARE op, digest, failure, hold_state, hold_kind, desired_kind VARCHAR(64);
    DECLARE payload, evidence, work LONGTEXT;
    DECLARE expiry, epoch, gold, held, auction, revision, stored_revision, paid, next_paid, due, player_cap, account_cap BIGINT UNSIGNED;
    DECLARE hid, guid, acct, owner_key, owner_guid, owner_acct, gid, seller, seller_acct, seller_guild, area, town, player_level INT UNSIGNED;
    DECLARE hold_house, hold_guid, hold_acct, hold_guild INT UNSIGNED;
    DECLARE hold_auction BIGINT UNSIGNED;
    DECLARE reservation, acquisition CHAR(26);
    DECLARE debit DECIMAL(20,0) DEFAULT 0;
    DECLARE credit DECIMAL(20,0) DEFAULT 0;
    DECLARE disposition, transfer_owner, guild_house, share_limits, sale, fee, active_ban BOOLEAN DEFAULT FALSE;
    DECLARE payment_state VARCHAR(16);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;

    START TRANSACTION;
    SELECT c.operation,c.payload,c.payload_hash,c.expires_at INTO op,payload,digest,expiry
      FROM laac_bridge_commands c WHERE c.id=cmd AND c.protocol_version=1 AND c.server_key=scope_key
      AND c.profile='tfs-0.4' AND c.state='queued' AND JSON_VALID(c.payload) AND BINARY SHA2(c.payload,256)=BINARY c.payload_hash FOR UPDATE;
    IF op IS NULL OR op NOT IN ('house.reserve.v1','house.release.v1','house.purchase.v1','house.sale.reserve.v1',
        'house.sale.settle.v1','house.listing_fee.reserve.v1','house.listing_fee.release.v1','house.listing_fee.refund.v1',
        'house.listing_fee.capture.v1','house.rent.debit.v1','house.repossess.v1','house.repossess.guild.v1','house.repossess.guild.premium.v1') THEN
        ROLLBACK; LEAVE body;
    END IF;
    -- Rotate an unused ticket under the command lock and recheck all current source predicates.
    -- The native claim UPDATE races on this same row and verifies its ticket before any side effects.
    DELETE FROM laac_legacy_house_operations WHERE command_id=cmd AND world_id=wid AND payload_hash=digest
        AND state='executing' AND run_token IS NULL;
    IF EXISTS(SELECT 1 FROM laac_legacy_house_operations WHERE command_id=cmd) THEN COMMIT; LEAVE body; END IF;
    SET epoch=UNIX_TIMESTAMP(), sale=op LIKE 'house.sale.%', fee=op LIKE 'house.listing_fee.%',
        disposition=op LIKE 'house.repossess.%', transfer_owner=disposition OR op IN ('house.purchase.v1','house.sale.settle.v1');
    -- Lua verifies the exact field set and string types. Numeric fields must be canonical before conversion.
    IF EXISTS(SELECT 1 FROM JSON_TABLE(JSON_KEYS(payload),'$[*]' COLUMNS(k VARCHAR(64) PATH '$')) j
        WHERE j.k NOT IN ('reservationId','sellerAcquisitionId','houseKind','reason','warn')
        AND (JSON_VALUE(payload,CONCAT('$.',j.k)) NOT REGEXP '^(0|[1-9][0-9]{0,15})$'
        OR CAST(JSON_VALUE(payload,CONCAT('$.',j.k)) AS DECIMAL(20))>9007199254740991)) THEN
        SET failure='invalid_payload';
    END IF;
    IF failure IS NOT NULL THEN
        UPDATE laac_bridge_commands SET state='rejected',result_code=failure,result_json='{}',completed_at=epoch WHERE id=cmd;
        COMMIT; LEAVE body;
    END IF;
    SET hid=JSON_VALUE(payload,'$.houseId'), guid=JSON_VALUE(payload,'$.playerId'), acct=JSON_VALUE(payload,'$.accountId'),
        gid=COALESCE(JSON_VALUE(payload,'$.guildId'),0), gold=COALESCE(JSON_VALUE(payload,'$.amount'),0),
        auction=COALESCE(JSON_VALUE(payload,'$.auctionId'),0), reservation=JSON_VALUE(payload,'$.reservationId'),
        seller=0,seller_acct=0,seller_guild=COALESCE(JSON_VALUE(payload,'$.sellerGuildId'),0),held=0,
        evidence=JSON_OBJECT('playerId',CAST(guid AS CHAR),'accountId',CAST(acct AS CHAR),'houseId',CAST(hid AS CHAR),
            'guildId',CAST(gid AS CHAR),'amount',CAST(gold AS CHAR),'recordedAt',CAST(epoch AS CHAR));
    SELECT h.owner,h.size,h.town,h.paid,(h.guild<>0 AND guild_halls) INTO owner_key,area,town,paid,guild_house
        FROM houses h WHERE h.world_id=wid AND h.id=hid FOR UPDATE;
    SELECT MAX(e.revision) INTO revision FROM laac_legacy_house_ownership_events e WHERE e.world_id=wid AND e.house_id=hid;
    SELECT p.level,IF(a.premdays=65535,4294967295,IF(a.lastday=0 AND a.premdays>0,epoch,a.lastday)+86400*a.premdays),
        EXISTS(SELECT 1 FROM laac_legacy_account_bans b WHERE b.account_id=acct AND (b.expires_at=0 OR b.expires_at>epoch))
        INTO player_level,due,active_ban FROM players p JOIN accounts a ON a.id=p.account_id
        WHERE p.id=guid AND p.account_id=acct AND p.world_id=wid AND a.id<>1 AND a.group_id=1 AND p.group_id=1
            AND (p.deleted=0 OR op='house.release.v1' OR fee OR disposition) FOR UPDATE;
    SET owner_guid=owner_key;
    IF guild_house THEN SELECT MAX(g.ownerid) INTO owner_guid FROM guilds g WHERE g.world_id=wid AND g.id=owner_key; END IF;
    SELECT MAX(p.account_id) INTO owner_acct FROM players p WHERE p.world_id=wid AND p.id=owner_guid;
    IF expiry<=epoch THEN SET failure='expired';
    ELSEIF owner_key IS NULL OR revision IS NULL THEN SET failure='house_changed';
    ELSEIF player_level IS NULL THEN SET failure='protected_or_missing_character';
    ELSEIF EXISTS(SELECT 1 FROM house_auctions a WHERE a.world_id=wid AND a.house_id=hid)
           AND op NOT IN ('house.release.v1','house.listing_fee.release.v1','house.listing_fee.refund.v1') THEN SET failure='native_auction_active';
    END IF;
    IF failure IS NULL AND (sale OR fee OR op IN ('house.reserve.v1','house.release.v1','house.purchase.v1')) THEN
        IF reservation IS NULL OR reservation NOT REGEXP BINARY '^[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}$' OR auction=0 OR gold=0 THEN
            SET failure='invalid_payload';
        END IF;
        SET desired_kind=IF(fee,'fee','bid');
        SELECT h.kind,h.state,h.amount,h.house_id,h.auction_id,h.player_id,h.account_id,h.guild_id
          INTO hold_kind,hold_state,held,hold_house,hold_auction,hold_guid,hold_acct,hold_guild FROM laac_legacy_house_holds h
          WHERE h.world_id=wid AND h.reservation_id=reservation FOR UPDATE;
        IF hold_state IS NOT NULL AND (hold_kind<>desired_kind OR hold_house<>hid OR hold_auction<>auction OR hold_guid<>guid
            OR hold_acct<>acct OR hold_guild<>gid) THEN SET failure='reservation_conflict'; END IF;
        SET evidence=JSON_SET(evidence,'$.previousAmount',CAST(held AS CHAR),'$.auctionId',CAST(auction AS CHAR),
            '$.reservationId',reservation);
    END IF;
    IF failure IS NULL AND (sale OR op IN ('house.reserve.v1','house.purchase.v1')) THEN
        IF active_ban OR EXISTS(SELECT 1 FROM accounts WHERE id=acct AND blocked<>0) THEN SET failure='account_banned';
        ELSEIF town<>JSON_VALUE(payload,'$.townId') OR area<>JSON_VALUE(payload,'$.houseSize') OR
                JSON_VALUE(payload,'$.houseKind')<>IF(guild_house,'guild_house','house') THEN SET failure='house_changed';
        ELSEIF player_level<JSON_VALUE(payload,'$.minimumLevel') THEN SET failure='minimum_level_required';
        ELSEIF JSON_VALUE(payload,'$.premiumRequired')='1' AND due<=epoch THEN SET failure='premium_required';
        ELSEIF guild_house AND NOT EXISTS(SELECT 1 FROM guilds WHERE id=gid AND ownerid=guid AND world_id=wid) THEN SET failure='guild_leader_required';
        ELSEIF NOT guild_house AND gid<>0 THEN SET failure='invalid_payload';
        ELSEIF NOT sale AND owner_key<>0 THEN SET failure='house_owned';
        END IF;
        IF sale THEN
            SET seller=COALESCE(owner_guid,0), seller_acct=COALESCE(owner_acct,0);
            SELECT MAX(acquisition_id),MAX(e.revision) INTO acquisition,stored_revision FROM laac_legacy_house_purchases e
                WHERE e.world_id=wid AND e.house_id=hid AND e.owner_id=owner_key;
            IF seller=0 OR seller_acct=0 OR seller_acct=acct OR seller_guild<>IF(guild_house,owner_key,0)
                OR (NOT guild_house AND (seller<>JSON_VALUE(payload,'$.sellerGuid') OR seller_acct<>JSON_VALUE(payload,'$.sellerAccountId')))
                OR (guild_house AND NOT EXISTS(SELECT 1 FROM guilds WHERE id=seller_guild AND world_id=wid AND creationdata=JSON_VALUE(payload,'$.sellerGuildBirth')))
                OR (revision<>JSON_VALUE(payload,'$.sellerOwnershipRevision') AND NOT (guild_house AND acquisition IS NOT NULL
                    AND acquisition=JSON_VALUE(payload,'$.sellerAcquisitionId') AND JSON_VALUE(payload,'$.sellerOwnershipRevision') BETWEEN stored_revision AND revision
                    AND NOT EXISTS(SELECT 1 FROM laac_legacy_house_ownership_events e WHERE e.world_id=wid AND e.house_id=hid
                        AND e.revision>stored_revision AND e.representative=0)))
                OR (JSON_VALUE(payload,'$.sellerAcquisitionId')<>'0' AND NOT (acquisition <=> JSON_VALUE(payload,'$.sellerAcquisitionId')))
                THEN SET failure='seller_changed'; END IF;
            IF held<>JSON_VALUE(payload,'$.expectedHeld') THEN SET failure='reservation_conflict'; END IF;
            SET evidence=JSON_SET(evidence,'$.sellerGuid',CAST(seller AS CHAR),'$.sellerAccountId',CAST(seller_acct AS CHAR),
                '$.sellerGuildId',CAST(seller_guild AS CHAR),'$.listingRevision',JSON_VALUE(payload,'$.listingRevision'));
        END IF;
        SET share_limits=JSON_VALUE(payload,'$.guildSharedLimit')='1',
            player_cap=JSON_VALUE(payload,IF(guild_house AND NOT share_limits,'$.maximumGuildChar','$.maximumPerCharacter')),
            account_cap=JSON_VALUE(payload,IF(guild_house AND NOT share_limits,'$.maximumGuildAccount','$.maximumPerAccount'));
        IF EXISTS(SELECT 1 FROM (
            SELECT IF(guild_halls AND h.guild<>0,g.ownerid,h.owner) AS pid FROM houses h
                LEFT JOIN guilds g ON g.id=h.owner AND g.world_id=h.world_id
                WHERE h.world_id=wid AND h.owner<>0 AND (share_limits OR (guild_halls AND h.guild<>0)=guild_house)
            UNION ALL SELECT player_id FROM laac_legacy_house_holds r WHERE r.world_id=wid AND r.kind='bid' AND r.state='held'
                AND r.reservation_id<>reservation AND (share_limits OR (r.guild_id<>0)=guild_house)
        ) ownership JOIN players p ON p.id=ownership.pid WHERE p.account_id=acct
          HAVING COUNT(*)>=account_cap OR COALESCE(SUM(p.id=guid),0)>=player_cap) THEN SET failure='house_limit'; END IF;
    END IF;
    IF failure IS NULL THEN
        CASE
        WHEN op IN ('house.reserve.v1','house.sale.reserve.v1') THEN
            IF (hold_state IS NOT NULL AND hold_state<>'held') OR gold<=held THEN SET failure='bid_not_increased';
            ELSE SET debit=gold-held,payment_state='held'; END IF;
        WHEN op='house.release.v1' THEN
            IF NOT (hold_state <=> 'held') OR held<>gold THEN SET failure='reservation_conflict';
            ELSE SET debit=-CAST(gold AS DECIMAL(20)),payment_state='released'; END IF;
        WHEN op IN ('house.purchase.v1','house.sale.settle.v1') THEN
            IF held>gold OR (hold_state IS NOT NULL AND hold_state<>'held') OR
                ((op='house.purchase.v1' OR JSON_VALUE(payload,'$.buyNow')='0') AND (hold_state IS NULL OR held<>gold)) THEN
                SET failure='reservation_conflict';
            ELSE SET debit=gold-held,credit=IF(sale,gold,0),payment_state='captured',
                evidence=JSON_SET(evidence,'$.ownerId',CAST(guid AS CHAR)); END IF;
        WHEN fee THEN
            IF op='house.listing_fee.reserve.v1' THEN
                IF reservation<>cmd OR hold_state IS NOT NULL OR owner_guid<>guid OR owner_guid IS NULL OR
                    area<>JSON_VALUE(payload,'$.houseSize') OR revision<>JSON_VALUE(payload,'$.ownershipRevision') THEN SET failure='listing_changed';
                ELSE SET debit=gold,payment_state='held'; END IF;
            ELSEIF NOT (hold_state <=> IF(op='house.listing_fee.refund.v1','captured','held')) OR gold<>held OR NOT EXISTS(
                SELECT 1 FROM laac_legacy_house_operations o WHERE o.command_id=reservation AND o.world_id=wid
                AND o.operation='house.listing_fee.reserve.v1' AND o.payload_hash=digest AND o.state='applied') THEN SET failure='reservation_conflict';
            ELSE SET payment_state=IF(op='house.listing_fee.capture.v1','captured','released'),
                debit=IF(payment_state='released',-CAST(gold AS DECIMAL(20)),0); END IF;
            SET evidence=JSON_SET(evidence,'$.reservationState',payment_state);
        WHEN disposition OR op='house.rent.debit.v1' THEN
            IF owner_guid IS NULL OR owner_guid<>guid OR owner_acct<>acct OR gid<>IF(guild_house,owner_key,0)
                OR revision<>JSON_VALUE(payload,'$.ownershipRevision') THEN SET failure='ownership_changed';
            ELSEIF disposition THEN
                CASE JSON_VALUE(payload,'$.reason')
                WHEN 'guild_premium' THEN IF op<>'house.repossess.guild.premium.v1' OR NOT guild_house OR due>epoch OR due<>JSON_VALUE(payload,'$.eventAt') THEN SET failure='eligibility_restored'; END IF;
                WHEN 'premium' THEN IF op<>'house.repossess.v1' OR guild_house OR due>epoch OR due<>JSON_VALUE(payload,'$.eventAt') THEN SET failure='eligibility_restored'; END IF;
                WHEN 'ban' THEN IF op<>'house.repossess.v1' OR guild_house OR NOT EXISTS(SELECT 1 FROM laac_legacy_account_bans b WHERE b.account_id=acct AND b.expires_at=0 AND b.banned_at=JSON_VALUE(payload,'$.eventAt')) THEN SET failure='eligibility_restored'; END IF;
                WHEN 'rent' THEN IF op<>'house.repossess.v1' OR guild_house THEN SET failure='eligibility_restored'; END IF;
                WHEN 'guild_rent' THEN IF op<>'house.repossess.guild.v1' OR NOT guild_house THEN SET failure='eligibility_restored'; END IF;
                ELSE SET failure='invalid_payload'; END CASE;
            ELSEIF gold=0 OR JSON_VALUE(payload,'$.intervalSeconds') NOT BETWEEN 1 AND 315360000 THEN SET failure='invalid_payload';
            ELSE SET debit=gold,next_paid=GREATEST(epoch,paid)+CAST(JSON_VALUE(payload,'$.intervalSeconds') AS UNSIGNED),
                evidence=JSON_SET(evidence,'$.paidUntil',CAST(next_paid AS CHAR)); END IF;
        END CASE;
    END IF;
    IF EXISTS(SELECT 1 FROM laac_legacy_house_operations o WHERE o.world_id=wid AND o.state='executing'
        AND (o.house_id=hid OR o.player_id IN(guid,seller) OR (o.seller_id>0 AND o.seller_id IN(guid,seller)))) THEN
        ROLLBACK; LEAVE body;
    END IF;
    SET work=JSON_OBJECT('account',acct,'sellerAccount',seller_acct,'owner',owner_key,'guildHall',IF(guild_house,1,0),
        'newOwner',IF(transfer_owner,IF(disposition,0,guid),NULL),'ownerAfter',IF(disposition,0,IF(guild_house,gid,guid)),
        'debit',debit,'credit',credit,'paid',next_paid,'previousPaid',paid,'hold',payment_state,'kind',desired_kind);
    INSERT INTO laac_legacy_house_operations VALUES(cmd,ticket,wid,hid,guid,seller,op,digest,
        IF(failure IS NULL,'executing','rejected'),COALESCE(failure,'house_execution_unconfirmed'),evidence,work,NULL);
    COMMIT;
END$$
DELIMITER ;
DELIMITER $$
-- A single source commit records both bank balances, escrow, acquisition provenance and the final receipt.
CREATE OR REPLACE PROCEDURE laac_legacy_house_finish(
    IN cmd CHAR(26), IN ticket CHAR(36), IN prior_bank DECIMAL(20,0), IN next_bank DECIMAL(20,0),
    IN prior_seller_bank DECIMAL(20,0), IN next_seller_bank DECIMAL(20,0)
)
SQL SECURITY INVOKER
body: BEGIN
    DECLARE op VARCHAR(64);
    DECLARE work, proof LONGTEXT;
    DECLARE wid, hid, guid, acct, seller, gid, expected_owner INT UNSIGNED;
    DECLARE gold, rev BIGINT UNSIGNED;
    DECLARE bank_value DECIMAL(20,0);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
    START TRANSACTION;
    SELECT o.world_id,o.house_id,o.player_id,o.seller_id,o.operation,o.plan,o.receipt INTO wid,hid,guid,seller,op,work,proof
        FROM laac_legacy_house_operations o WHERE o.command_id=cmd AND o.nonce=ticket AND o.state='executing' AND o.run_token IS NOT NULL FOR UPDATE;
    IF op IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='House execution claim missing'; END IF;
    SET acct=JSON_VALUE(proof,'$.accountId'), gid=JSON_VALUE(proof,'$.guildId'), gold=JSON_VALUE(proof,'$.amount');
    IF JSON_VALUE(work,'$.debit')<>0 THEN
        SELECT balance INTO bank_value FROM players WHERE id=guid AND account_id=acct AND world_id=wid FOR UPDATE;
        IF bank_value IS NULL OR prior_bank IS NULL OR bank_value<>prior_bank OR next_bank IS NULL
            OR next_bank<>prior_bank-CAST(JSON_VALUE(work,'$.debit') AS DECIMAL(20,0)) OR next_bank NOT BETWEEN 0 AND 9223372036854775807 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Buyer bank changed during native execution'; END IF;
        UPDATE players SET balance=next_bank WHERE world_id=wid AND id=guid AND account_id=acct;
    END IF;
    IF JSON_VALUE(work,'$.credit')>0 THEN
        SET bank_value=NULL;
        SELECT balance INTO bank_value FROM players WHERE id=seller AND account_id=JSON_VALUE(work,'$.sellerAccount') AND world_id=wid FOR UPDATE;
        IF bank_value IS NULL OR prior_seller_bank IS NULL OR bank_value<>prior_seller_bank OR next_seller_bank IS NULL
            OR next_seller_bank<>prior_seller_bank+CAST(JSON_VALUE(work,'$.credit') AS DECIMAL(20,0)) OR next_seller_bank NOT BETWEEN 0 AND 9223372036854775807 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Seller bank changed during native execution'; END IF;
        UPDATE players SET balance=next_seller_bank WHERE world_id=wid AND id=seller AND account_id=JSON_VALUE(work,'$.sellerAccount');
    END IF;
    IF JSON_VALUE(work,'$.hold') IS NOT NULL THEN
        INSERT INTO laac_legacy_house_holds(world_id,reservation_id,kind,state,house_id,auction_id,player_id,account_id,guild_id,amount)
            VALUES(wid,JSON_VALUE(proof,'$.reservationId'),JSON_VALUE(work,'$.kind'),JSON_VALUE(work,'$.hold'),hid,
                JSON_VALUE(proof,'$.auctionId'),guid,acct,gid,gold)
            ON DUPLICATE KEY UPDATE state=VALUES(state),amount=VALUES(amount);
    END IF;
    IF op IN ('house.purchase.v1','house.sale.settle.v1') THEN
        SET expected_owner=JSON_VALUE(work,'$.ownerAfter');
        IF NOT EXISTS(SELECT 1 FROM houses WHERE id=hid AND world_id=wid AND owner=expected_owner FOR UPDATE) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Native ownership transfer unconfirmed'; END IF;
        SELECT MAX(e.revision) INTO rev FROM laac_legacy_house_ownership_events e WHERE e.world_id=wid AND e.house_id=hid;
        INSERT INTO laac_legacy_house_purchases VALUES(wid,hid,expected_owner,gid,gold,gold,rev,cmd)
            ON DUPLICATE KEY UPDATE owner_id=VALUES(owner_id),guild_id=VALUES(guild_id),revision=VALUES(revision),
                primary_price=IF(op='house.purchase.v1',gold,primary_price),acquisition_price=gold,acquisition_id=cmd;
    ELSEIF op='house.rent.debit.v1' THEN
        UPDATE houses SET paid=JSON_VALUE(work,'$.paid'),warnings=0,lastwarning=0 WHERE world_id=wid AND id=hid
            AND owner=JSON_VALUE(work,'$.owner') AND paid=JSON_VALUE(work,'$.previousPaid');
        IF ROW_COUNT()<>1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='House rent state changed'; END IF;
    ELSEIF op LIKE 'house.repossess.%' AND NOT EXISTS(SELECT 1 FROM houses WHERE world_id=wid AND id=hid AND owner=0) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Native repossession unconfirmed';
    END IF;
    UPDATE laac_legacy_house_operations SET state='applied',code=CASE WHEN op LIKE 'house.repossess.%' THEN 'repossessed'
        WHEN op='house.rent.debit.v1' THEN 'rent_paid' ELSE 'completed' END WHERE command_id=cmd;
    COMMIT;
END$$
DELIMITER ;
