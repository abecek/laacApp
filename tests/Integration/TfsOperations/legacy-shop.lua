-- Run through legacy-world.py. Only the engine item/session functions are simulated.
local schema = assert(os.getenv('FIXTURE_DB'))
assert(schema:match('^laac_parity_%x+$'))
local function quoteShell(s) return "'" .. s:gsub("'", "'\\''") .. "'" end
local function query(sql)
    local command = 'mariadb --batch -h app-db -u "$FIXTURE_USER" "$FIXTURE_DB" -e ' .. quoteShell(sql)
    local pipe = assert(io.popen(command .. ' && echo __DONE__', 'r'))
    local lines = {}
    for line in pipe:lines() do lines[#lines + 1] = line end
    pipe:close()
    assert(table.remove(lines) == '__DONE__', 'fixture database operation failed')
    return lines
end
local function parts(line)
    local out = {}
    for value in (line .. '\t'):gmatch('([^\t]*)\t') do out[#out + 1] = value end
    return out
end
local function fetch(sql)
    local lines = query(sql)
    if #lines < 2 then return nil end
    return {columns=parts(lines[1]), lines=lines, at=2}
end
local function value(rows, key)
    local fields = parts(rows.lines[rows.at])
    for i, name in ipairs(rows.columns) do if name == key then return fields[i] end end
    error('unknown result column ' .. key)
end
local function quote(s) return "'" .. s:gsub("'", "''") .. "'" end
local units, mail, sid, failAfter, messages = {}, 0, 301, nil, 0
local engine = {
    query=query, storeQuery=fetch, getResultString=value, resultFree=function() end,
    resultNext=function(rows) rows.at=rows.at+1; return rows.at<=#rows.lines end,
    escapeString=quote, getTownName=function(town) return town == 1 and 'Town' end,
    getItemInfo=function(id)
        if id==2595 then return {maxItems=10} end
        if id==1988 then return {movable=true,maxItems=20} end
        if id==500 then return {movable=true,stackable=false} end
    end,
    freeDepotSlots=function() return 100 end, getPlayerByName=function() return 1000 end,
    getPlayerGuid=function() return 20 end, getPlayerAccountId=function() return 20 end,
    savePlayer=function() end, sendSystemMessage=function() messages=messages+1 end,
}
function engine.createItem(id, amount)
    units[#units+1]={id=id, amount=amount, children={}}
    return #units
end
function engine.insertItem(container, item)
    table.insert(units[container].children, item)
    return true
end
function engine.addItem(uid, id, n)
    local child = engine.createItem(id)
    table.insert(units[uid].children, child)
    units[child].amount=n
    return child
end
function engine.setItemAttribute(uid, key, v) units[uid][key]=v; return true end
function engine.sendMail(name, uid, town)
    assert(name=='Owner' and town==1)
    if failAfter and mail >= failAfter then return false end
    mail=mail+1
    sid=sid+1
    local container=units[uid]
    assert(container.text and #container.children>0 and #container.children<=10)
    if units[container.children[1]].id==1988 then
        local bundle=units[container.children[1]]
        assert(#bundle.children==2 and units[bundle.children[1]].aid==42)
    end
    query("INSERT INTO player_depotitems(player_id,pid,sid,itemtype,count,attributes) VALUES(20,101,"
        .. sid .. ",2596,1,CONCAT(CHAR(0)," .. quote(container.text) .. ",CHAR(0)))")
    return true
end
local callback
local bridge = {engine=engine, query=function(sql) query(sql); return true end,
    register=function(op, handler) assert(op=='delivery.parcel.v1'); callback=handler end,
    logError=function(_,_,code) error(code) end}
dofile('integrations/tfs/tfs-0.4/lua/shop_parcels.lua')(bridge,{allow_shop_delivery=true})
assert(callback)
local config={profile='tfs-0.4',server='primary',world_id=0}
query("INSERT INTO player_depotitems(player_id,pid,sid,itemtype,count,attributes) VALUES(20,1,101,2589,1,'')")
local function dispatch(id, order, bundle, qty, items, expected)
    query("SET @body=JSON_OBJECT('deliveryId'," .. quote(order) .. ",'playerId','20','accountId','20','townId','1',"
        .. "'containerId'," .. quote(bundle) .. ",'quantity'," .. quote(qty) .. ",'items'," .. quote(items) .. ");"
        .. "INSERT INTO laac_bridge_commands(id,protocol_version,server_key,profile,operation,payload,payload_hash,created_at,expires_at)"
        .. " VALUES(" .. quote(id) .. ",1,'primary','tfs-0.4','delivery.parcel.v1',@body,SHA2(@body,256),UNIX_TIMESTAMP(),UNIX_TIMESTAMP()+60)")
    callback(id, config)
    assert(value(fetch('SELECT result_code FROM laac_bridge_commands WHERE id=' .. quote(id)), 'result_code')==expected)
end
local function key(n) return string.format('%026d',n) end
dispatch(key(501),key(41),'0','1','500:11:', 'delivered')
assert(mail==2 and messages==1)
dispatch(key(502),key(41),'0','1','500:11:', 'delivered')
assert(mail==2 and messages==1)
dispatch(key(503),key(42),'1988','2','500:2:42','delivered')
assert(mail==4)
failAfter=5
dispatch(key(504),key(43),'0','1','500:11:', 'delivery_requires_review')
dispatch(key(505),key(43),'0','1','500:11:', 'delivery_requires_review')
assert(mail==5)
print('Legacy parcel SQL, quantities, bundles, confirmation, replay and partial delivery passed')

-- Stock single-item mail also works without the native bridge or a logged-in recipient.
db = {storeQuery=fetch, query=function(s) query(s); return true end, escapeString=quote}
result = {getDataString=value, free=function() end}
getConfigValue = function(key) if key=='worldId' then return 0 end return false end
getPlayerByName = function() return 0 end
getItemInfo = function() return {pickupable=true,stackable=true} end
doCreateItemEx, doAddContainerItem, doItemSetAttribute = engine.createItem, engine.addItem, engine.setItemAttribute
getContainerCap = function() return 10 end
getTownName = engine.getTownName
local standaloneMail = 0
function doPlayerSendMailByName(_, uid, town)
    local contents = units[uid].children
    assert(#contents==2 and town==1 and units[contents[1]].amount==3 and units[contents[1]].aid==42)
    local label = units[contents[2]]
    assert(label.text:match('^Owner\nTown\nLAAC '))
    query("INSERT INTO player_depotitems(player_id,pid,sid,itemtype,count,attributes) VALUES(20,101,801,2596,1,''),"
        .. "(20,801,802,2599,1,CONCAT(CHAR(0)," .. quote(label.text) .. "))")
    standaloneMail = standaloneMail + 1
    return true
end
query("INSERT INTO laac_parcel_deliveries(delivery_id,server_key,player_id,account_id,town_id,item_id,units,action_id)"
    .. " VALUES(" .. quote(key(98)) .. ",'primary',20,20,1,500,3,42)")
dofile('integrations/tfs/standalone-parcel/laac_parcel_04.lua')
assert(onThink(2000) and onThink(2000))
assert(standaloneMail == 1 and value(fetch('SELECT state FROM laac_parcel_deliveries'),'state')=='delivered')
print('Legacy standalone offline parcel, Action ID, stored receipt and replay passed')
