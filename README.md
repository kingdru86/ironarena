# IRONCLAD Robot Arena (PHP edition)

PHP 8.3, MariaDB/MySQL, Bootstrap 5 and cron. No Node.js on the server. The game screens are
the original browser JavaScript; every rule that matters (loot, combat, rewards) runs in PHP.

## Run on a NAS with Docker Compose

Paste `docker-compose.yml` into your NAS app and deploy, then open `http://<nas-address>:8008`.
Nothing to edit or copy: it downloads the code from this repository, creates the passwords once,
sets up the database and checks for code updates every 5 minutes. The first start takes a few
minutes. Changes to the compose file or the database tables need a redeploy (new tables are only
created on an empty database).

Deleting the project's volumes deletes all player data.
Back up with: `docker compose exec db sh -c 'mariadb-dump -u ironclad -p"$(cat /secrets/db_password)" ironclad' > backup.sql`

Put an HTTPS reverse proxy in front before letting anyone outside your home network play, and
set `TRUST_PROXY` to `"1"` (only behind a proxy: otherwise players could fake their address).

As in the original, each connection address can register one account. To let several people on
your home network sign up, set `ONE_ACCOUNT_PER_IP` to `"0"` in the compose file. Some NAS Docker setups show every visitor
with the same address, which has the same effect.

ChatGPT Sites cannot run PHP or MySQL, so this edition needs a host such as your NAS.

## Cron jobs (the `cron` container)

- every 5 minutes: `cron/worlds.php` rolls Seasonal (8 months) and Blitz (5 months) rounds over
- daily: `cron/cleanup.php` removes old login attempts, battle records and activity

Round 1 of each timed world starts the day you first run it.

## The design

Page markup follows the original. `public/assets/css/` holds the original stylesheets, compiled
once with Tailwind, so the server needs no Node. Bootstrap 5 is loaded underneath them, so the
original styles win. `public/game/` is copied unchanged.

## Status

Moved: home, sign in, sign up, account recovery page, server select, character select and
creation, newspaper, garage, inventory, vault, trader, crafting, salvage, loadouts, rebirth,
turn-based arena with rewards,
Hall of Fame, Actives. The account with username `kingdru` is the administrator.

Not moved yet: Wastelands, AI rivals, public robot profiles, admin tools, friendly multiplayer,
the real-time arena's result recording, world announcements.

Different from the original: there is no "Continue with ChatGPT"; you sign in with a username or
email and password.

## Tests

    node tests/parity.js public/game > /tmp/js.jsonl && php tests/parity.php /tmp/js.jsonl
    php tests/smoke.php http://127.0.0.1:8080

The first compares the PHP rules with the original JavaScript (Node is only needed for this test).
The second plays through a fresh account against a running server.
