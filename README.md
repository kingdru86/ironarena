# IRONCLAD Robot Arena (PHP edition)

PHP 8.3, MariaDB/MySQL, Bootstrap 5 and cron. No Node.js on the server. The game screens are
the original browser JavaScript; every rule that matters (loot, combat, rewards) runs in PHP.

## Run on a NAS with Docker Compose

Paste `docker-compose.yml` into your NAS app and deploy, then open `http://<nas-address>:8008`.
Nothing to edit or copy: it downloads the code from this repository, creates the passwords once,
sets up the database and checks for code updates every 5 minutes. The first start takes a few
minutes. Changes to the compose file need a redeploy; code and new database tables apply by themselves.

Deleting the project's volumes deletes all player data.
Back up with: `docker compose exec db sh -c 'mariadb-dump -u ironclad -p"$(cat /secrets/db_password)" ironclad' > backup.sql`

Put an HTTPS reverse proxy in front before letting anyone outside your home network play, and
set `TRUST_PROXY` to `"1"` (only behind a proxy: otherwise players could fake their address).

Each connection address can register up to 5 accounts (`ACCOUNTS_PER_IP` in the compose file;
`0` means no limit). Some NAS Docker setups show every visitor with the same address, in which
case the 5 are shared by everyone.

ChatGPT Sites cannot run PHP or MySQL, so this edition needs a host such as your NAS.

## Cron jobs (the `cron` container)

- every 5 minutes: `cron/worlds.php` rolls Seasonal (8 months) and Blitz (5 months) rounds over,
  and gives the AI pilots and agency rivals their training turns
- daily: `cron/cleanup.php` removes old login attempts, battle records and activity

Round 1 of each timed world starts the day you first run it.

## Administrator

The account with username `kingdru` is the administrator; open **Account → Admin**. To use other
accounts, set `ADMIN_USERS` (comma separated usernames) on the `web` service.

### Staff and player tools
- **Staff ranks** (`/admin/staff`): Administrator, Moderator and Support, plus your own. Ranks start
  with no permissions; tick what each may do, then give one to an account at `/admin/staff/manage`.
- **Edit a character** (`/admin/users`, open a player, then a robot): name, level, rebirth, XP,
  attributes, credits, supplies and equipment. Each change needs a reason and is logged.
- **Suspend an account** (same player page): blocks sign-in without deleting anything.
- **Round control** (`/admin/tools/round-control`, owner only): move the day a Seasonal or Blitz
  round ends. It has to be at least 24 hours away.
- **System events** (`/admin/tools/system-events`): round changes, scheduled job failures and the
  last scheduled run.


## The design

Page markup follows the original. `public/assets/css/` holds the original stylesheets, compiled
once with Tailwind, so the server needs no Node. Bootstrap 5 is loaded underneath them, so the
original styles win. `public/game/` is the original client, with these changes:

- Equipped items are no longer listed in the backpack (the Forge still lists them for upgrades).
- A fight picked from the bounty board or "Fight enemy" starts directly. An unfinished fight waits
  behind "Resume fight" (picking a new one asks first), an old result behind "View last fight".
- The Arena Gate names the opponent "Fight enemy" will start, and the choice is saved.
- Combat skills show their cost and effect, and the Build Lab shows what one more point gives.
- A "First steps" guide walks new pilots through six tasks and can be hidden.
- Turn-based fights appear in Match History.
- Enhance +1 shows what it will change, trader gear is labelled TRADER and playable Arena modes
  come first.

Rule changes after the first beta test (`src/Combat.php` and `public/game/turn-combat.js`, plus
`src/api/battle.php` for the drop): regular enemies have 50% Life at level 1, rising 10% a level
to full at level 6, and a character's first victory always drops a piece of equipment and gives
enough XP to reach level 2.

## What is included

Accounts, server and character select, newspaper, garage, inventory, vault, trader, crafting,
salvage, loadouts, rebirth, turn-based and real-time arena with match records, Wastelands with
dungeons and secrets, agency rivals and AI pilots, friendly multiplayer rooms, Hall of Fame,
Actives, public robot profiles, world announcements and the full admin panel.

Screens marked "setup" or "planned" in the admin panel are read-only there too.

Different from the original: there is no "Continue with ChatGPT"; you sign in with a username or
email and password.

## Tests

    node tests/parity.js public/game > /tmp/js.jsonl && php tests/parity.php /tmp/js.jsonl
    php tests/smoke.php http://127.0.0.1:8080

The first compares the PHP rules with the original JavaScript (Node is only needed for this test).
The second plays through a fresh account against a running server.
