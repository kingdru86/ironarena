<?php
// Daily: drop old login attempts and battle records. Unclaimed victories and
// Wastelands site clears are kept: location progress is read back from them.
require __DIR__ . '/../src/support.php';
require __DIR__ . '/../src/schema.php';
ensure_schema();
query('DELETE FROM login_attempts WHERE attempted_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
query("DELETE FROM battles WHERE updated_at < UTC_TIMESTAMP() - INTERVAL 30 DAY AND NOT (status='finished' AND outcome='victory' AND claimed_at IS NULL) AND state NOT LIKE '%\"locationId\"%'");
query('DELETE FROM activity WHERE occurred_at < UTC_TIMESTAMP() - INTERVAL 90 DAY');
query('DELETE FROM system_events WHERE occurred_at < UTC_TIMESTAMP() - INTERVAL 90 DAY');
query('DELETE FROM match_encounters WHERE expires_ms < ?', [(time() - 86400) * 1000]);
query('DELETE FROM friend_rooms WHERE expires_ms < ?', [time() * 1000]);
