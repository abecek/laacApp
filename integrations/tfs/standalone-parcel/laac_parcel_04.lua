-- TFS 0.4 rev. 3777. Match this key to one LAAC world and its dedicated consumer.
local serverKey = "primary"
local worldId = 0
local batchSize = 5
local parcelId, labelId = 2595, 2599

local function row(sql, columns)
    local handle = db.storeQuery(sql)
    if not handle then return nil end
    local values = {}
    for _, column in ipairs(columns) do
        values[column] = result.getDataString(handle, column)
    end
    result.free(handle)
    return values
end

local function finish(order, state, code)
    return db.query("UPDATE laac_parcel_deliveries SET state=" .. db.escapeString(state)
        .. ",result_code=" .. db.escapeString(code) .. " WHERE delivery_id=" .. db.escapeString(order.delivery_id)
        .. " AND claim=" .. db.escapeString(order.claim) .. " AND state='applying'")
end

-- In 3777 the root depot row has pid=town, the stamped parcel is its child and the label its grandchild.
local function durableParcel(order)
    local proof = row("SELECT EXISTS(SELECT 1 FROM player_depotitems d"
        .. " JOIN player_depotitems p ON p.player_id=d.player_id AND p.pid=d.sid"
        .. " JOIN player_depotitems l ON l.player_id=p.player_id AND l.pid=p.sid"
        .. " WHERE d.player_id=" .. tonumber(order.player_id) .. " AND d.pid=" .. tonumber(order.town_id)
        .. " AND p.itemtype=" .. (parcelId + 1) .. " AND l.itemtype=" .. labelId
        .. " AND LOCATE(" .. db.escapeString("LAAC " .. order.claim) .. ",l.attributes)>0) AS found", {"found"})
    return proof and proof.found == "1"
end

local function prepareParcel(order, name, town)
    local itemId, units = tonumber(order.item_id), tonumber(order.units)
    local kind = getItemInfo(itemId)
    if not kind or not kind.pickupable or units < 1 or units > 9 then return nil end
    local parcel = doCreateItemEx(parcelId)
    local slots = kind.stackable and 1 or units
    if not parcel or parcel == 0 or slots + 1 > getContainerCap(parcel) then return nil end
    for i = 1, slots do
        local item = doAddContainerItem(parcel, itemId, kind.stackable and units or 1)
        if not item or item == 0 then return nil end
        if order.has_action == "1" and not doItemSetAttribute(item, "aid", tonumber(order.action_id)) then return nil end
    end
    local label = doAddContainerItem(parcel, labelId, 1)
    if not label or label == 0 or not doItemSetAttribute(label, "text", name .. "\n" .. town .. "\nLAAC " .. order.claim) then return nil end
    return parcel
end

local function deliver(order)
    local target = row("SELECT COALESCE((SELECT p.name FROM players p JOIN accounts a ON a.id=p.account_id"
        .. " WHERE p.id=" .. tonumber(order.player_id) .. " AND p.account_id=" .. tonumber(order.account_id)
        .. " AND p.world_id=" .. worldId .. " AND p.group_id=1 AND p.deleted=0 AND a.group_id=1 AND a.id<>1),'') AS name", {"name"})
    if not target then return end
    local townId = tonumber(order.town_id)
    local town = townId > 0 and townId < 100 and getTownName(townId)
    if target.name == "" or not town or town == "" then
        finish(order, "refused", "invalid_destination")
        return
    end
    local player = getPlayerByName(target.name)
    if player == 0 then player = nil end
    if player and (getPlayerGUID(player) ~= tonumber(order.player_id) or getPlayerAccountId(player) ~= tonumber(order.account_id)) then
        finish(order, "refused", "recipient_changed")
        return
    end
    local parcel = prepareParcel(order, target.name, town)
    if not parcel then
        finish(order, "refused", "invalid_parcel_contents")
        return
    end
    -- playerMail can report failure after moving the item. Only stored depot evidence settles this claim.
    doPlayerSendMailByName(target.name, parcel, townId)
    if player then doPlayerSave(player) end
    if durableParcel(order) then
        if finish(order, "delivered", "parcel_delivered") and player then
            doPlayerSendTextMessage(player, MESSAGE_EVENT_ADVANCE, "[Shop] Your parcel arrived at the depot in " .. town .. ".")
        end
    else
        finish(order, "review", "parcel_save_unconfirmed")
    end
end

local function consume(scope)
    local fields = {"delivery_id", "player_id", "account_id", "town_id", "item_id", "units", "action_id", "has_action", "claim"}
    local order = row("SELECT delivery_id,player_id,account_id,town_id,item_id,units,COALESCE(action_id,0) AS action_id,"
        .. "(action_id IS NOT NULL) AS has_action,UUID() AS claim FROM laac_parcel_deliveries WHERE server_key="
        .. scope .. " AND state='queued' ORDER BY delivery_id LIMIT 1", fields)
    if not order then return false end
    local identity = "delivery_id=" .. db.escapeString(order.delivery_id)
    if not db.query("UPDATE laac_parcel_deliveries SET state='applying',started_at=UNIX_TIMESTAMP(),claim="
        .. db.escapeString(order.claim) .. " WHERE " .. identity .. " AND state='queued'") then return false end
    if row("SELECT 1 AS owned FROM laac_parcel_deliveries WHERE " .. identity .. " AND state='applying' AND claim="
        .. db.escapeString(order.claim), {"owned"}) then deliver(order) end
    return true
end

function onThink(interval)
    local clones = getConfigValue("allowClones")
    if tonumber(getConfigValue("worldId")) ~= worldId or not (clones == false or clones == "false" or clones == 0 or clones == "0") then return true end
    local scope = db.escapeString(serverKey)
    -- Recover interrupted callbacks using positive depot evidence only.
    local interrupted = row("SELECT delivery_id,player_id,town_id,claim FROM laac_parcel_deliveries WHERE server_key="
        .. scope .. " AND state='applying' AND started_at < UNIX_TIMESTAMP()-60 ORDER BY delivery_id LIMIT 1",
        {"delivery_id", "player_id", "town_id", "claim"})
    if interrupted then
        if durableParcel(interrupted) then finish(interrupted, "delivered", "parcel_delivered")
        else finish(interrupted, "review", "interrupted_delivery") end
    end
    if not db.query("INSERT INTO laac_parcel_consumers (server_key,protocol,heartbeat) VALUES ("
        .. scope .. ",1,UNIX_TIMESTAMP()) ON DUPLICATE KEY UPDATE protocol=1,heartbeat=VALUES(heartbeat)") then return true end
    for i = 1, batchSize do
        if not consume(scope) then break end
    end
    return true
end
