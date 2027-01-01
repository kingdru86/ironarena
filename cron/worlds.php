<?php
// Every 5 minutes: create missing worlds, roll finished Seasonal/Blitz rounds
// over, then give the AI pilots and agency rivals their turn.
require __DIR__ . '/../src/bootstrap.php';
ensure_schema();
rotate_worlds();
foreach (worlds() as $world) {
    advance_standard_ai($world);
    // The rivals train once a minute, so make up the turns since the last run.
    for ($minute = 4; $minute >= 0; $minute--) {
        advance_agency_ai($world, now_ms() - $minute * 60000);
    }
}
