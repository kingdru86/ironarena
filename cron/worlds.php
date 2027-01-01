<?php
// Every 5 minutes: create missing worlds and roll finished Seasonal/Blitz rounds over.
require __DIR__ . '/../src/support.php';
require __DIR__ . '/../src/worlds.php';
rotate_worlds();
