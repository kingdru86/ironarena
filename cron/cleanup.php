<?php
// Daily: drop old login attempts and battle records. Unclaimed victories are kept.
require __DIR__ . '/../src/support.php';
query('DELETE FROM login_attempts WHERE attempted_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
query("DELETE FROM battles WHERE updated_at < UTC_TIMESTAMP() - INTERVAL 30 DAY AND NOT (status='finished' AND outcome='victory' AND claimed_at IS NULL)");
query('DELETE FROM activity WHERE occurred_at < UTC_TIMESTAMP() - INTERVAL 90 DAY');
