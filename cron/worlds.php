<?php
// Every 5 minutes: create missing worlds, roll finished Seasonal/Blitz rounds
// over, then give the AI pilots and agency rivals their turn.
require __DIR__ . '/../src/bootstrap.php';
ensure_schema();
$failed = false;
$report = function (?string $worldId, string $job, Throwable $error) use (&$failed): void {
    $failed = true;
    fwrite(STDERR, "$job: {$error->getMessage()}\n");
    system_event('error', $worldId, "$job failed: " . get_class($error) . ': ' . $error->getMessage());
};
try {
    rotate_worlds();
} catch (Throwable $error) {
    $report(null, 'Round rollover', $error);
}
foreach (worlds() as $world) {
    try {
        advance_standard_ai($world);
        // The rivals train once a minute, so make up the turns since the last run.
        for ($minute = 4; $minute >= 0; $minute--) {
            advance_agency_ai($world, now_ms() - $minute * 60000);
        }
    } catch (Throwable $error) {
        $report($world['id'], "{$world['name']} AI training", $error);
    }
}
query("REPLACE INTO meta(name,value) VALUES ('cron_last',?)", [gmdate('Y-m-d H:i') . ' UTC' . ($failed ? ' (with errors)' : '')]);
exit($failed ? 1 : 0);
