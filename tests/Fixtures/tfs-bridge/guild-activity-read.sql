SELECT JSON_TYPE(payload) AS body_type,
JSON_LENGTH(payload) AS field_count,
(expires_at<=UNIX_TIMESTAMP()) AS expired,
UUID() AS token,
JSON_UNQUOTE(JSON_EXTRACT(payload,'$.guild_id')) AS `guild_id`,
JSON_UNQUOTE(JSON_EXTRACT(payload,'$.guild_created')) AS `guild_created`,
JSON_UNQUOTE(JSON_EXTRACT(payload,'$.event')) AS `event`,
JSON_UNQUOTE(JSON_EXTRACT(payload,'$.actor')) AS `actor`,
JSON_UNQUOTE(JSON_EXTRACT(payload,'$.character')) AS `character`,
JSON_UNQUOTE(JSON_EXTRACT(payload,'$.details')) AS `details`,
JSON_UNQUOTE(JSON_EXTRACT(payload,'$.occurred_at')) AS `occurred_at`,
(COALESCE(JSON_TYPE(JSON_EXTRACT(payload,'$.guild_id'))='STRING',0)
AND COALESCE(JSON_TYPE(JSON_EXTRACT(payload,'$.guild_created'))='STRING',0)
AND COALESCE(JSON_TYPE(JSON_EXTRACT(payload,'$.event'))='STRING',0)
AND COALESCE(JSON_TYPE(JSON_EXTRACT(payload,'$.actor'))='STRING',0)
AND COALESCE(JSON_TYPE(JSON_EXTRACT(payload,'$.character'))='STRING',0)
AND COALESCE(JSON_TYPE(JSON_EXTRACT(payload,'$.details'))='STRING',0)
AND COALESCE(JSON_TYPE(JSON_EXTRACT(payload,'$.occurred_at'))='STRING',0)) AS valid_types,
(SELECT CAST(g.creationdata AS CHAR) FROM guilds g
WHERE g.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.guild_id')) AS UNSIGNED)) AS current_created,
(SELECT g.name FROM guilds g
WHERE g.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.guild_id')) AS UNSIGNED)) AS guild_name,
(SELECT CAST(g.ownerid AS CHAR) FROM guilds g
WHERE g.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.guild_id')) AS UNSIGNED)) AS current_leader
FROM laac_bridge_commands
WHERE id='AAAAAAAAAAAAAAAAAAAAAAAAAA' AND state='queued'
AND operation='guild.activity.v1' AND protocol_version=1 AND server_key='primary' AND profile='nekiro-1.5-8.6'
AND JSON_VALID(payload) AND BINARY SHA2(payload,256)=BINARY payload_hash
