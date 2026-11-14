SELECT COUNT(*) AS pending,
COALESCE(MAX(UNIX_TIMESTAMP()-created_at),0) AS oldest_seconds,
COALESCE(SUM(expires_at<=UNIX_TIMESTAMP()),0) AS expired,
COALESCE(SUM(operation='guild.activity.v1'),0) AS notifications,
COALESCE(SUM(operation LIKE 'account.ban.%' OR operation='character.kick.v1'),0) AS `security`
FROM laac_bridge_commands WHERE state='queued' AND server_key='primary' AND profile='test'
