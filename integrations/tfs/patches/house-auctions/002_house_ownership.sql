-- Install after the auction storage with TFS stopped. The event journal survives source row removal.
CREATE TABLE IF NOT EXISTS engine_house_ownership_events (
    revision BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    house_id INT UNSIGNED NOT NULL,
    previous_owner INT UNSIGNED NULL,
    new_owner INT UNSIGNED NULL,
    recorded_at BIGINT UNSIGNED NOT NULL,
    INDEX engine_house_ownership_revision (house_id, revision)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS engine_house_representative_transfers (
    command_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    house_id INT UNSIGNED NOT NULL,
    previous_owner INT UNSIGNED NOT NULL,
    new_owner INT UNSIGNED NOT NULL,
    ownership_revision BIGINT UNSIGNED NULL,
    PRIMARY KEY (command_id, house_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS engine_house_market_holds (
    house_id INT UNSIGNED NOT NULL,
    guild_id INT UNSIGNED NOT NULL,
    ownership_revision BIGINT UNSIGNED NOT NULL,
    blocked_at BIGINT UNSIGNED NOT NULL,
    released_at BIGINT UNSIGNED NULL,
    released_by VARCHAR(255) NULL,
    release_reason VARCHAR(1000) NULL,
    PRIMARY KEY (house_id, ownership_revision),
    INDEX active_house_market_hold (house_id, released_at)
) ENGINE=InnoDB;

ALTER TABLE engine_house_owners
    ADD COLUMN IF NOT EXISTS ownership_revision BIGINT UNSIGNED NULL,
    MODIFY COLUMN primary_price BIGINT UNSIGNED NULL,
    MODIFY COLUMN acquisition_price BIGINT UNSIGNED NULL;

INSERT INTO engine_house_ownership_events (house_id, previous_owner, new_owner, recorded_at)
SELECT h.id, NULL, h.owner, UNIX_TIMESTAMP() FROM houses h
WHERE NOT EXISTS (SELECT 1 FROM engine_house_ownership_events e WHERE e.house_id=h.id);

-- Bind legacy evidence once. Zero permanently marks an unmatched observation.
UPDATE engine_house_owners e LEFT JOIN houses h ON h.id=e.house_id AND h.owner=e.player_id
SET e.ownership_revision=COALESCE((SELECT MAX(j.revision) FROM engine_house_ownership_events j
    WHERE j.house_id=h.id HAVING COUNT(*)=1),0)
WHERE e.ownership_revision IS NULL;

DELIMITER $$
CREATE OR REPLACE TRIGGER laac_house_ownership_on_insert AFTER INSERT ON houses FOR EACH ROW
BEGIN
    INSERT INTO engine_house_ownership_events (house_id, previous_owner, new_owner, recorded_at)
    VALUES (NEW.id, NULL, NEW.owner, UNIX_TIMESTAMP());
END$$

CREATE OR REPLACE TRIGGER laac_house_ownership_on_update AFTER UPDATE ON houses FOR EACH ROW
BEGIN
    IF OLD.owner<>0 AND (OLD.owner<>NEW.owner OR OLD.id<>NEW.id) THEN
        INSERT IGNORE INTO engine_house_market_holds (house_id,guild_id,ownership_revision,blocked_at)
        SELECT OLD.id,e.guild_id,e.ownership_revision,UNIX_TIMESTAMP()
        FROM engine_house_owners e LEFT JOIN guilds g ON g.id=e.guild_id AND g.creationdata<=e.acquired_at
        WHERE e.house_id=OLD.id AND e.player_id=OLD.owner AND e.guild_id>0
          AND e.ownership_revision>0 AND g.id IS NULL
          AND e.ownership_revision=(SELECT MAX(j.revision) FROM engine_house_ownership_events j WHERE j.house_id=OLD.id);
    END IF;
    IF OLD.id<>NEW.id THEN
        INSERT INTO engine_house_ownership_events (house_id, previous_owner, new_owner, recorded_at)
        VALUES (OLD.id, OLD.owner, NULL, UNIX_TIMESTAMP()), (NEW.id, NULL, NEW.owner, UNIX_TIMESTAMP());
    ELSEIF OLD.owner<>NEW.owner THEN
        INSERT INTO engine_house_ownership_events (house_id, previous_owner, new_owner, recorded_at)
        VALUES (NEW.id, OLD.owner, NEW.owner, UNIX_TIMESTAMP());
    END IF;
END$$

CREATE OR REPLACE TRIGGER laac_house_ownership_on_delete AFTER DELETE ON houses FOR EACH ROW
BEGIN
    INSERT IGNORE INTO engine_house_market_holds (house_id,guild_id,ownership_revision,blocked_at)
    SELECT OLD.id,e.guild_id,e.ownership_revision,UNIX_TIMESTAMP()
    FROM engine_house_owners e LEFT JOIN guilds g ON g.id=e.guild_id AND g.creationdata<=e.acquired_at
    WHERE e.house_id=OLD.id AND e.player_id=OLD.owner AND OLD.owner<>0 AND e.guild_id>0
      AND e.ownership_revision>0 AND g.id IS NULL
      AND e.ownership_revision=(SELECT MAX(j.revision) FROM engine_house_ownership_events j WHERE j.house_id=OLD.id);
    INSERT INTO engine_house_ownership_events (house_id, previous_owner, new_owner, recorded_at)
    VALUES (OLD.id, OLD.owner, NULL, UNIX_TIMESTAMP());
END$$

-- MariaDB skips child-table triggers on foreign-key cascades. Source reads also check for absent guilds.
CREATE OR REPLACE TRIGGER laac_house_guild_removed AFTER DELETE ON guilds FOR EACH ROW
BEGIN
    INSERT IGNORE INTO engine_house_market_holds (house_id,guild_id,ownership_revision,blocked_at)
    SELECT h.id,e.guild_id,e.ownership_revision,UNIX_TIMESTAMP()
    FROM houses h JOIN engine_house_owners e ON e.house_id=h.id AND e.player_id=h.owner
    WHERE e.guild_id=OLD.id AND e.acquired_at>=OLD.creationdata AND h.owner<>0 AND e.ownership_revision>0
      AND e.ownership_revision=(SELECT MAX(j.revision) FROM engine_house_ownership_events j WHERE j.house_id=h.id);
END$$

-- A reviewed orphan can return to the free market only after source ownership and escrow are resolved.
CREATE OR REPLACE PROCEDURE laac_release_house_market_hold(
    IN reviewed_house INT UNSIGNED,
    IN reviewed_revision BIGINT UNSIGNED,
    IN reviewed_by VARCHAR(255),
    IN reason VARCHAR(1000)
) SQL SECURITY INVOKER
BEGIN
    IF reviewed_by IS NULL OR TRIM(reviewed_by)='' OR reason IS NULL OR TRIM(reason)='' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='A reviewer and release reason are required';
    END IF;
    UPDATE engine_house_market_holds b JOIN houses h ON h.id=b.house_id
    SET b.released_at=UNIX_TIMESTAMP(),b.released_by=TRIM(reviewed_by),b.release_reason=TRIM(reason)
    WHERE b.house_id=reviewed_house AND b.ownership_revision=reviewed_revision AND b.released_at IS NULL
      AND h.owner=0 AND h.bid_end=0
      AND NOT EXISTS (
          SELECT 1 FROM engine_house_claims c JOIN engine_bank_reservations r ON r.id=c.reservation_id
          WHERE c.house_id=reviewed_house AND r.state='held'
      );
    IF ROW_COUNT()<>1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='No matching hold or source ownership or escrow remains';
    END IF;
END$$

-- Native settlement writes the house owner first and acquisition evidence in the same transaction.
CREATE OR REPLACE TRIGGER laac_house_evidence_on_insert BEFORE INSERT ON engine_house_owners FOR EACH ROW
BEGIN
    SET NEW.ownership_revision=COALESCE((SELECT MAX(j.revision) FROM engine_house_ownership_events j
        JOIN houses h ON h.id=j.house_id AND h.owner=NEW.player_id WHERE j.house_id=NEW.house_id),0);
END$$

CREATE OR REPLACE TRIGGER laac_house_evidence_on_update BEFORE UPDATE ON engine_house_owners FOR EACH ROW
BEGIN
    IF OLD.operation_id<>NEW.operation_id OR OLD.player_id<>NEW.player_id THEN
        SET NEW.ownership_revision=COALESCE((SELECT MAX(j.revision) FROM engine_house_ownership_events j
            JOIN houses h ON h.id=j.house_id AND h.owner=NEW.player_id WHERE j.house_id=NEW.house_id),0);
    END IF;
END$$
DELIMITER ;
