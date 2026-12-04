-- TFS 1.5 downgrade by Nekiro (8.60). Choose an inaccessible, ordinary mailbox tile on this world.
local serverKey = "primary"
local mailboxPosition = {x = 0, y = 0, z = 0}
local batchSize = 5

local function row(sql, columns)
    local handle = db.storeQuery(sql)
    if not handle then return nil end
    local values = {}
    for _, column in ipairs(columns) do
        values[column] = result.getString(handle, column)
    end
    result.free(handle)
    return values
end

local function finish(order, state, code)
    return db.query("UPDATE laac_parcel_deliveries SET state=" .. db.escapeString(state)
        .. ",result_code=" .. db.escapeString(code) .. " WHERE delivery_id=" .. db.escapeString(order.delivery_id)
        .. " AND claim=" .. db.escapeString(order.claim) .. " AND state='applying'")
end

-- TFS saves offline recipients internally. The mailbox return value does not prove that the save committed.
local function durableParcel(order)
    local proof = row("SELECT EXISTS(SELECT 1 FROM player_depotlockeritems p"
        .. " JOIN player_depotlockeritems l ON l.player_id=p.player_id AND l.pid=p.sid"
        .. " WHERE p.player_id=" .. tonumber(order.player_id) .. " AND p.pid=" .. tonumber(order.town_id)
        .. " AND p.itemtype=" .. (ITEM_PARCEL + 1) .. " AND l.itemtype=" .. ITEM_LABEL
        .. " AND LOCATE(" .. db.escapeString("LAAC " .. order.claim) .. ",l.attributes)>0) AS found", {"found"})
    return proof and proof.found == "1"
end

local function prepareParcel(order, name, town)
    local kind = ItemType(tonumber(order.item_id))
    local units = tonumber(order.units)
    if not kind or kind:getId() ~= tonumber(order.item_id) or not kind:isPickupable()
        or not units or units < 1 or units > 9 then return nil end
    -- Stage in an unattached backpack so the engine owns the parcel throughout its move to the mailbox.
    local staging = Game.createItem(1987)
    local parcel = staging and staging:addItem(ITEM_PARCEL)
    if not parcel then return nil end
    local stack = kind:isStackable()
    local slots = stack and 1 or units
    if slots + 1 > parcel:getCapacity() then return nil end
    for i = 1, slots do
        local item = parcel:addItem(tonumber(order.item_id), stack and units or 1)
        if not item then return nil end
        if order.has_action == "1" then item:setActionId(tonumber(order.action_id)) end
    end
    local label = parcel:addItem(ITEM_LABEL)
    if not label then return nil end
    label:setAttribute(ITEM_ATTRIBUTE_TEXT, name .. "\n" .. town:getName() .. "\nLAAC " .. order.claim)
    return parcel
end

local function deliver(order, tile)
    local target = row("SELECT COALESCE((SELECT name FROM players WHERE id=" .. tonumber(order.player_id)
        .. " AND account_id=" .. tonumber(order.account_id) .. "), '') AS name", {"name"})
    if not target then return end
    local townId = tonumber(order.town_id)
    local town = townId > 0 and townId < 100 and Town(townId)
    if target.name == "" or not town then
        finish(order, "refused", "invalid_destination")
        return
    end
    local player = Player(target.name)
    if player and (player:getGuid() ~= tonumber(order.player_id) or player:getAccountId() ~= tonumber(order.account_id)) then
        finish(order, "refused", "recipient_changed")
        return
    end
    local parcel = prepareParcel(order, target.name, town)
    if not parcel then
        finish(order, "refused", "invalid_parcel_contents")
        return
    end
    -- From this point on the outcome can be ambiguous. Never move a second parcel for this delivery.
    parcel:moveTo(tile)
    if player then player:save() end
    if durableParcel(order) then
        if finish(order, "delivered", "parcel_delivered") and player then
            player:sendTextMessage(MESSAGE_EVENT_ADVANCE, "[Shop] Your parcel arrived at the depot in " .. town:getName() .. ".")
        end
    else
        finish(order, "review", "parcel_save_unconfirmed")
    end
end

local function consume(tile, scope)
    local fields = {"delivery_id", "player_id", "account_id", "town_id", "item_id", "units", "action_id", "has_action", "claim"}
    local order = row("SELECT delivery_id,player_id,account_id,town_id,item_id,units,COALESCE(action_id,0) AS action_id,"
        .. "(action_id IS NOT NULL) AS has_action,UUID() AS claim FROM laac_parcel_deliveries WHERE server_key="
        .. scope .. " AND state='queued' ORDER BY delivery_id LIMIT 1", fields)
    if not order then return false end
    local identity = "delivery_id=" .. db.escapeString(order.delivery_id)
    if not db.query("UPDATE laac_parcel_deliveries SET state='applying',started_at=UNIX_TIMESTAMP(),claim="
        .. db.escapeString(order.claim) .. " WHERE " .. identity .. " AND state='queued'") then return false end
    if row("SELECT 1 AS owned FROM laac_parcel_deliveries WHERE " .. identity .. " AND state='applying' AND claim="
        .. db.escapeString(order.claim), {"owned"}) then deliver(order, tile) end
    return true
end

function onThink(interval)
    local scope = db.escapeString(serverKey)
    -- Recover interrupted callbacks using positive depot evidence only.
    local interrupted = row("SELECT delivery_id,player_id,town_id,claim FROM laac_parcel_deliveries WHERE server_key="
        .. scope .. " AND state='applying' AND started_at < UNIX_TIMESTAMP()-60 ORDER BY delivery_id LIMIT 1",
        {"delivery_id", "player_id", "town_id", "claim"})
    if interrupted then
        if durableParcel(interrupted) then finish(interrupted, "delivered", "parcel_delivered")
        else finish(interrupted, "review", "interrupted_delivery") end
    end
    local tile = Tile(mailboxPosition)
    if not tile or not tile:hasFlag(TILESTATE_MAILBOX) or tile:hasFlag(TILESTATE_TELEPORT)
        or tile:hasFlag(TILESTATE_TRASHHOLDER) then return true end
    if not db.query("INSERT INTO laac_parcel_consumers (server_key,protocol,heartbeat) VALUES ("
        .. scope .. ",1,UNIX_TIMESTAMP()) ON DUPLICATE KEY UPDATE protocol=1,heartbeat=VALUES(heartbeat)") then return true end
    for i = 1, batchSize do
        if not consume(tile, scope) then break end
    end
    return true
end
