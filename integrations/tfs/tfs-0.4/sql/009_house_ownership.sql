-- Install with TFS stopped. House IDs can repeat in different worlds on the same legacy database.
CREATE TABLE IF NOT EXISTS laac_legacy_house_ownership_events (
    revision BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    world_id TINYINT UNSIGNED NOT NULL,
    house_id INT UNSIGNED NOT NULL,
    previous_owner INT UNSIGNED NULL,
    new_owner INT UNSIGNED NULL,
    recorded_at BIGINT UNSIGNED NOT NULL,
    representative BOOLEAN NOT NULL DEFAULT FALSE,
    command_ref CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NULL,
    UNIQUE KEY transferred_house (command_ref,world_id,house_id),
    INDEX house_revision (world_id,house_id,revision)
) ENGINE=InnoDB;

INSERT INTO laac_legacy_house_ownership_events (world_id,house_id,previous_owner,new_owner,recorded_at)
    SELECT h.world_id,h.id,NULL,NULLIF(h.owner,0),UNIX_TIMESTAMP() FROM houses h
    WHERE NOT EXISTS (SELECT 1 FROM laac_legacy_house_ownership_events j WHERE j.world_id=h.world_id AND j.house_id=h.id);

DELIMITER $$
-- A stock guildhall is owned by guild ID. Changing rank changes its representative without moving any contents.
CREATE OR REPLACE PROCEDURE laac_legacy_record_hall_transfer(
    IN cmd CHAR(26), IN scope_world TINYINT UNSIGNED, IN guild_key INT, IN old_leader INT, IN new_leader INT,
    INOUT receipt LONGTEXT
)
SQL SECURITY INVOKER
BEGIN
    DECLARE affected INT;
    IF @@in_transaction=0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Guild transfer transaction required'; END IF;
    INSERT INTO laac_legacy_house_ownership_events
        (world_id,house_id,previous_owner,new_owner,recorded_at,representative,command_ref)
        SELECT scope_world,id,old_leader,new_leader,UNIX_TIMESTAMP(),TRUE,cmd FROM houses
            WHERE world_id=scope_world AND guild<>0 AND owner=guild_key;
    SET affected=ROW_COUNT();
    IF affected>0 THEN SET receipt=JSON_SET(receipt,'$.house_representative_count',CAST(affected AS CHAR)); END IF;
END$$

CREATE OR REPLACE TRIGGER laac_legacy_house_created AFTER INSERT ON houses FOR EACH ROW
BEGIN
    INSERT INTO laac_legacy_house_ownership_events(world_id,house_id,new_owner,recorded_at)
        VALUES(NEW.world_id,NEW.id,NULLIF(NEW.owner,0),UNIX_TIMESTAMP());
END$$

CREATE OR REPLACE TRIGGER laac_legacy_house_owner_changed AFTER UPDATE ON houses FOR EACH ROW
BEGIN
    IF OLD.world_id<>NEW.world_id OR OLD.id<>NEW.id THEN
        INSERT INTO laac_legacy_house_ownership_events(world_id,house_id,previous_owner,recorded_at)
            VALUES(OLD.world_id,OLD.id,NULLIF(OLD.owner,0),UNIX_TIMESTAMP());
        INSERT INTO laac_legacy_house_ownership_events(world_id,house_id,new_owner,recorded_at)
            VALUES(NEW.world_id,NEW.id,NULLIF(NEW.owner,0),UNIX_TIMESTAMP());
    ELSEIF OLD.owner<>NEW.owner OR OLD.guild<>NEW.guild THEN
        INSERT INTO laac_legacy_house_ownership_events(world_id,house_id,previous_owner,new_owner,recorded_at)
            VALUES(NEW.world_id,NEW.id,NULLIF(OLD.owner,0),NULLIF(NEW.owner,0),UNIX_TIMESTAMP());
    END IF;
END$$

CREATE OR REPLACE TRIGGER laac_legacy_house_removed AFTER DELETE ON houses FOR EACH ROW
BEGIN
    INSERT INTO laac_legacy_house_ownership_events(world_id,house_id,previous_owner,recorded_at)
        VALUES(OLD.world_id,OLD.id,NULLIF(OLD.owner,0),UNIX_TIMESTAMP());
END$$
DELIMITER ;
