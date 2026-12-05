"""Exercise the 3777 bridge on a new disposable schema in the local Compose database.

Run from the repository root with the clean engine's schemas/mysql.sql as the only argument.
"""

import argparse
import json
import os
from pathlib import Path
import subprocess
from uuid import uuid4

schema = "laac_parity_" + uuid4().hex
base = [
    "docker", "compose", "exec", "-T", "app-db", "sh", "-c",
    'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot --batch --skip-column-names "$@"', "mariadb",
]


def sql(statement, use_fixture=True):
    command = base + ([schema] if use_fixture else [])
    process = subprocess.run(command, input=statement, text=True, capture_output=True)
    if process.returncode:
        raise RuntimeError(process.stderr[-1500:])
    return process.stdout.strip()


def dispatch(operation, payload, procedure, arguments=""):
    command_id = uuid4().hex[:26].upper()
    body = json.dumps(payload).encode().hex()
    sql(f"""
        SET @body=CONVERT(UNHEX('{body}') USING utf8mb4);
        INSERT INTO laac_bridge_commands
            (id,protocol_version,server_key,profile,operation,payload,payload_hash,created_at,expires_at)
        VALUES ('{command_id}',1,'primary','tfs-0.4','{operation}',@body,SHA2(@body,256),UNIX_TIMESTAMP(),UNIX_TIMESTAMP()+600)
    """)
    suffix = "," + arguments if arguments else ""
    call = f"CALL {procedure}('{command_id}','primary','tfs-0.4'{suffix})"
    sql(call)
    sql(call)
    return sql(f"SELECT result_code FROM laac_bridge_commands WHERE id='{command_id}'")


def run_profile_adapters():
    user = "laac_test_" + uuid4().hex[:12]
    password = uuid4().hex
    sql(f"CREATE USER '{user}'@'%' IDENTIFIED BY '{password}'", False)
    try:
        sql(f"GRANT SELECT, INSERT, UPDATE, DELETE ON {schema}.* TO '{user}'@'%'", False)
        compose = ["docker", "compose", "exec", "-T"]
        subprocess.run(
            compose + ["-e", "MYSQL_PWD", "-e", "FIXTURE_USER", "-e", "FIXTURE_DB",
                       "php-fpm", "lua5.1", "tests/Integration/TfsOperations/legacy-shop.lua"],
            env={**os.environ, "MYSQL_PWD": password, "FIXTURE_USER": user, "FIXTURE_DB": schema}, check=True,
        )
        subprocess.run(
            compose + ["php-fpm", "php", "-d", "zend.assertions=1", "-d", "assert.exception=1",
                       "tests/Integration/TfsOperations/legacy-character.php"],
            input=json.dumps([schema, user, password]).encode(), check=True,
        )
    finally:
        sql(f"DROP USER '{user}'@'%'", False)


def install_and_seed(schema_file):
    sql(schema_file.read_text())
    root = Path('integrations/tfs')
    scripts = [*(root / 'shared/sql').glob('*.sql'), *(root / 'tfs-0.4/sql').glob('*.sql')]
    for script in sorted(scripts, key=lambda path: path.name):
        sql(script.read_text())
    sql("""
        INSERT INTO accounts(id,name,password) VALUES(20,'owner','x'),(30,'next','x');
        INSERT INTO players(id,account_id,name,conditions) VALUES(20,20,'Owner',''),(30,30,'Successor','');
        INSERT INTO guilds(id,world_id,name,ownerid,creationdata,checkdata,motd) VALUES(10,0,'Crew',20,1000,0,'');
        UPDATE players SET rank_id=(SELECT id FROM guild_ranks WHERE guild_id=10 AND level=IF(players.id=20,3,2)) WHERE id IN (20,30);
    """)


def check_house_market():
    # Simulate the native dispatcher boundary. The procedures, player balances, escrow, ownership
    # triggers and receipts use the same MariaDB schema as a 3777 game.
    sql("INSERT INTO houses(id,world_id,owner,name,size,town) VALUES(95,0,0,'Market Flat',20,1),(95,1,30,'Other world',20,1)")
    sql("UPDATE players SET balance=1000 WHERE id IN (20,30)")
    bid = dict(accountId='20', playerId='20', reservationId='0'*25+'1', amount='100', houseId='95',
               houseSize='20', townId='1', minimumLevel='1', premiumRequired='0', maximumPerCharacter='20',
               maximumPerAccount='20', guildSharedLimit='1', maximumGuildChar='20', maximumGuildAccount='20',
               houseKind='house', guildId='0', auctionId='1')

    def execute(op, payload, banks=None, owner=None, cmd=None, want='completed'):
        cmd = cmd or uuid4().hex[:26].upper()
        body = json.dumps(payload).encode().hex()
        sql(f"""SET @b=CONVERT(UNHEX('{body}') USING utf8mb4);
          INSERT INTO laac_bridge_commands(id,protocol_version,server_key,profile,operation,payload,payload_hash,created_at,expires_at)
          VALUES('{cmd}',1,'primary','tfs-0.4','house.{op}.v1',@b,SHA2(@b,256),UNIX_TIMESTAMP(),UNIX_TIMESTAMP()+600)""")
        ticket = str(uuid4())
        prepare = f"CALL laac_legacy_house_prepare('{cmd}','primary',0,'{ticket}',0)"
        sql(prepare)
        state = sql(f"SELECT CONCAT(state,':',code) FROM laac_legacy_house_operations WHERE command_id='{cmd}'")
        if banks is None:
            assert state=='rejected:'+want, (op,state)
            return
        assert state=='executing:house_execution_unconfirmed', (op,state)
        old_ticket = ticket
        # Recovery rotates an unused ticket and never rotates a claimed ticket.
        ticket = str(uuid4())
        sql(f"CALL laac_legacy_house_prepare('{cmd}','primary',0,'{ticket}',0)")
        assert sql(f"SELECT nonce FROM laac_legacy_house_operations WHERE command_id='{cmd}'")==ticket
        sql(f"UPDATE laac_legacy_house_operations SET run_token=UUID() WHERE command_id='{cmd}' AND nonce='{old_ticket}' AND run_token IS NULL")
        assert sql(f"SELECT run_token IS NULL FROM laac_legacy_house_operations WHERE command_id='{cmd}'")=='1'
        sql(f"UPDATE laac_legacy_house_operations SET run_token=UUID() WHERE command_id='{cmd}' AND nonce='{ticket}' AND run_token IS NULL")
        sql(prepare)
        assert sql(f"SELECT nonce FROM laac_legacy_house_operations WHERE command_id='{cmd}'")==ticket
        if owner is not None:
            sql(f"UPDATE houses SET owner={owner} WHERE world_id=0 AND id=95")
        finish = f"CALL laac_legacy_house_finish('{cmd}','{ticket}',{banks})"
        sql(finish)
        sql(prepare)
        assert sql(f"SELECT CONCAT(state,':',code) FROM laac_legacy_house_operations WHERE command_id='{cmd}'")=='applied:'+want
        return cmd

    execute('reserve',bid,'1000,900,0,0')
    execute('reserve',dict(bid,amount='150'),'900,850,0,0')
    execute('release',dict(bid,amount='150'),'850,1000,0,0')
    bid.update(reservationId='0'*25+'2')
    execute('reserve',bid,'1000,900,0,0')
    buy=execute('purchase',bid,'900,900,0,0',20)
    rev=sql('SELECT revision FROM laac_legacy_house_purchases WHERE world_id=0 AND house_id=95')
    fee_id='0'*25+'3'
    fee=dict(houseId='95',playerId='20',accountId='20',auctionId='2',houseSize='20',amount='10',
             ownershipRevision=rev,reservationId=fee_id)
    execute('listing_fee.reserve',fee,'900,890,0,0',cmd=fee_id)
    execute('listing_fee.capture',fee,'890,890,0,0')
    execute('listing_fee.refund',fee,'890,900,0,0')
    resale=dict(bid,playerId='30',accountId='30',reservationId='0'*25+'4',amount='300',auctionId='2',
                sellerGuid='20',sellerAccountId='20',sellerGuildId='0',sellerGuildBirth='0',
                sellerOwnershipRevision=rev,sellerAcquisitionId=buy,listingRevision='1',buyNow='0',expectedHeld='0')
    execute('sale.reserve',resale,'1000,700,0,0')
    execute('sale.settle',dict(resale,amount='400',expectedHeld='300',buyNow='1'),'700,600,900,1300',30)
    revision=sql('SELECT revision FROM laac_legacy_house_purchases WHERE world_id=0 AND house_id=95')
    rent=dict(accountId='30',playerId='30',houseId='95',amount='50',guildId='0',ownershipRevision=revision,
              intervalSeconds='86400',warn='0')
    execute('rent.debit',rent,'600,550,0,0',want='rent_paid')
    execute('rent.debit',dict(rent,ownershipRevision=rev),want='ownership_changed')
    execute('repossess',dict(houseId='95',playerId='30',accountId='30',ownershipRevision=revision,
                             reason='rent',eventAt='1'),'550,550,0,0',0,want='repossessed')
    assert sql("SELECT GROUP_CONCAT(balance ORDER BY id) FROM players WHERE id IN (20,30)")=='1300,550'
    assert sql("SELECT owner FROM houses WHERE id=95 AND world_id=1")=='30'


def check_house_history():
    sql("INSERT INTO houses(id,world_id,owner,name) VALUES(90,0,20,'Town Flat'),(90,1,30,'Other World Flat')")
    sql('UPDATE houses SET owner=30 WHERE id=90 AND world_id=0')
    assert sql('SELECT COUNT(*) FROM laac_legacy_house_ownership_events WHERE house_id=90 AND world_id=0') == '2'
    assert sql('SELECT COUNT(*) FROM laac_legacy_house_ownership_events WHERE house_id=90 AND world_id=1') == '1'


def check_guild_lifecycle():
    rank = sql('SELECT rank_id FROM players WHERE id=30')
    body = dict(
        mode='user',
        action='transfer',
        guild_id='10',
        guild_created='1000',
        guild_owner='20',
        owner_account='20',
        target_id='30',
        target_account='30',
        target_rank=rank
    )
    sql("INSERT INTO houses(id,world_id,guild,owner,name) VALUES(91,0,1,10,'Guildhall'),(91,1,1,10,'Other hall')")
    for world, want in [(1, 'guild_changed'), (0, 'leadership_transferred')]:
        result = dispatch('guild.leadership.v1', body, 'laac_bridge_guild_lifecycle_v1', f'10,1,0,{world},1')
        assert result == want, (result, want)
    assert sql('SELECT ownerid FROM guilds WHERE id=10') == '30'
    assert sql("SELECT CONCAT(world_id,':',house_id,':',previous_owner,':',new_owner) FROM laac_legacy_house_ownership_events WHERE representative=1") == '0:91:20:30'
    assert sql("SELECT JSON_UNQUOTE(JSON_EXTRACT(result_json,'$.house_representative_count')) FROM laac_bridge_commands WHERE result_code='leadership_transferred'") == '1'
    body.update(action='dissolve', guild_owner='30', owner_account='30', target_id='0', target_account='0', target_rank='0')
    assert dispatch('guild.dissolve.v1', body, 'laac_bridge_guild_lifecycle_v1', '10,1,0,0,1') == 'guild_house_owned'
    sql("UPDATE houses SET owner=0 WHERE world_id=0 AND id=91")
    assert dispatch('guild.dissolve.v1', body, 'laac_bridge_guild_lifecycle_v1', '10,1,0,0,1') == 'guild_dissolved'
    assert sql('SELECT SUM(rank_id) FROM players WHERE id IN (20,30)') == '0'


def check_moderation():
    sql("""
        INSERT INTO bans(type,value,expires,added,comment) VALUES(3,30,0,1,'test');
        UPDATE bans SET active=0 WHERE value=30;
        UPDATE bans SET active=1 WHERE value=30;
        UPDATE bans SET active=0 WHERE value=30;
    """)
    assert sql('SELECT COUNT(*) FROM laac_legacy_ban_history WHERE account_id=30') == '2'
    body = dict(account_id='30', character_id=None, restriction_id='0' * 26, reason='security_report', message='Held')
    code = dispatch('character.login.restrict.v1', body, 'laac_character_login_restriction_v1', '0,0')
    assert code == 'restricted', code
    assert sql('SELECT COUNT(*) FROM laac_legacy_login_restrictions WHERE world_id=0 AND account_id=30') == '1'


def check_guild_war():
    sql('UPDATE players SET online=1,level=25 WHERE id=20')
    body = dict(
        name='New Guild',
        character_id='20',
        account_id='20',
        created_at=1001,
        minimum_level=1,
        minimum_age_days=0,
        premium_required=False,
        maximum_led=1
    )
    code = dispatch('guild.create.v1', body, 'laac_bridge_guild_create_v1', '20,1,0')
    assert code == 'runtime_pending', code
    assert sql('SELECT COUNT(*) FROM guilds WHERE ownerid=20 AND world_id=0') == '1'
    sql("INSERT INTO guilds(id,world_id,name,ownerid,creationdata,checkdata,motd) VALUES(50,0,'Opponent',30,1002,0,'');")
    first = sql('SELECT id FROM guilds WHERE ownerid=20')
    terms = dict(
        duration_days=1,
        frag_limit=1,
        notice_minutes=0,
        proposal_ttl_hours=24,
        peace_ttl_hours=24,
        surrender_after_days=0,
        surrender_sides='both',
        scoring_policy='bilateral-frags-v1',
        stake=dict(type='none')
    )
    war = dict(
        agreement_id='1',
        identities={
            'one': dict(id=first, created='1001', owner='20', name='New Guild'),
            'two': dict(id='50', created='1002', owner='30', name='Opponent'),
        },
        terms=terms,
        mode='consensual',
        started_at=None,
        not_before=1,
        external_war_id=None,
        requested_result=None
    )
    dispatch('guild.war.start.v1', war, 'laac_bridge_war_command_v1', '1,0')
    assert sql('SELECT COUNT(*) FROM laac_bridge_wars') == '1', sql("SELECT result_code FROM laac_bridge_commands WHERE operation='guild.war.start.v1'")
    wid = sql('SELECT war_id FROM laac_bridge_wars')
    sql(f'START TRANSACTION; INSERT INTO player_deaths(id,player_id,date,level) VALUES(9,30,UNIX_TIMESTAMP(),20); INSERT INTO guild_kills(guild_id,war_id,death_id) VALUES({first},{wid},9); COMMIT;')
    assert sql("SELECT CONCAT(status,':',guild_kills,':',enemy_kills) FROM guild_wars") == '5:1:0'
    assert sql("SELECT JSON_UNQUOTE(JSON_EXTRACT(terminal_receipt,'$.reason')) FROM laac_bridge_wars") == 'frag_limit'
    war['agreement_id'] = '2'
    dispatch('guild.war.start.v1', war, 'laac_bridge_war_command_v1', '1,0')
    guild_end = dict(mode='user', action='dissolve', guild_id=first, guild_created='1001', guild_owner='20',
                    owner_account='20', target_id='0', target_account='0', target_rank='0')
    sql('UPDATE players SET online=0 WHERE id=20')
    assert dispatch('guild.dissolve.v1', guild_end, 'laac_bridge_guild_lifecycle_v1', f'{first},1,0,0,1') == 'guild_dissolved'
    assert sql('SELECT COUNT(*) FROM guild_wars') == '0'
    assert sql("SELECT CONCAT(name_one,':',name_two,':',JSON_UNQUOTE(JSON_EXTRACT(terminal_receipt,'$.reason'))) FROM laac_bridge_wars WHERE agreement_id=2") == 'New Guild:Opponent:guild_deleted'



def check_premium():
    receipt = dict(deliveryId='0' * 25 + '1', accountId='30', value='3')
    for _ in range(2):
        assert dispatch('delivery.premium.v2', receipt, 'laac_legacy_premium_v2', '') == 'delivered'
    assert sql('SELECT premdays FROM accounts WHERE id=30') == '3'
    assert sql('SELECT COUNT(*) FROM laac_legacy_premium_deliveries') == '1'
    sql('UPDATE accounts SET lastday=UNIX_TIMESTAMP()-90000 WHERE id=30')
    receipt['deliveryId'] = '0' * 25 + '2'
    assert dispatch('delivery.premium.v2', receipt, 'laac_legacy_premium_v2', '') == 'delivered'
    assert sql('SELECT premdays FROM accounts WHERE id=30') == '5'
    sql('UPDATE accounts SET premdays=65535 WHERE id=30')
    receipt['deliveryId'] = '0' * 25 + '3'
    assert dispatch('delivery.premium.v2', receipt, 'laac_legacy_premium_v2', '') == 'already_permanent_premium'


def check_outfit():
    outfit = dict(
        deliveryId='0' * 25 + '4',
        playerId='20',
        accountId='20',
        femaleLookType='137',
        maleLookType='129',
        addon='0'
    )
    sex = sql('SELECT sex FROM players WHERE id=20')
    assert dispatch('delivery.outfit.v2', outfit, 'laac_legacy_shop_outfit_v2', "0,'ready',2," + sex) == 'delivered'
    assert dispatch('delivery.outfit.v2', outfit, 'laac_legacy_shop_outfit_v2', "0,'already_owned',2," + sex) == 'delivered'
    assert sql('SELECT COUNT(*) FROM laac_legacy_outfit_receipts') == '1'
    outfit.update(deliveryId='0' * 25 + '5', addon='1')
    assert dispatch('delivery.addon.v2', outfit, 'laac_legacy_shop_outfit_v2', "0,'outfit_required',3," + sex) == 'outfit_required'
    outfit.update(deliveryId='0' * 25 + '6')
    assert dispatch('delivery.addon.v2', outfit, 'laac_legacy_shop_outfit_v2', "0,'ready',2," + sex) == 'delivered'
    assert sql('SELECT addons FROM laac_legacy_outfit_grants WHERE player_id=20 AND outfit_id=2') == '1'
if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stock_schema', type=Path)
    args = parser.parse_args()
    sql('CREATE DATABASE ' + schema, False)
    try:
        install_and_seed(args.stock_schema)
        sql(Path('integrations/tfs/standalone-parcel/install.sql').read_text())
        check_house_market()
        check_house_history()
        check_guild_lifecycle()
        check_moderation()
        check_guild_war()
        run_profile_adapters()
        check_premium()
        check_outfit()
    finally:
        sql('DROP DATABASE ' + schema, False)
    print('3777 stock schema and LAAC bridge transaction checks passed')
