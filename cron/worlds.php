<?php
// Every 5 minutes: create missing worlds, roll finished Seasonal/Blitz rounds
// over, then give the AI pilots and agency rivals their turn.
require __DIR__ . '/../src/bootstrap.php';
ensure_schema();
rotate_worlds();
foreach (worlds() as $world) {
    advance_standard_ai($world);
    advance_agency_ai($world);
}
