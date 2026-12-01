SELECT COUNT(*) AS pending,
COALESCE(MAX(UNIX_TIMESTAMP()-created_at),0) AS oldest_seconds,
COALESCE(SUM(expires_at<=UNIX_TIMESTAMP()),0) AS expired,
COALESCE(SUM(operation IN ('guild.activity.v1','house.premium.notice.v1','house.sale.notice.v1')),0) AS notifications,
COALESCE(SUM(operation LIKE 'account.ban.%' OR operation='character.kick.v1'),0) AS `security`
FROM laac_bridge_commands WHERE state='queued' AND server_key='primary' AND profile='test'
