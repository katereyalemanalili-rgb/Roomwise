<?php
// Central settings. NEVER put this file on GitHub with real keys.
define('DB_HOST', 'localhost');
define('DB_NAME', 'roomwise');
define('DB_USER', 'root');     // XAMPP default
define('DB_PASS', '');         // XAMPP default is empty

define('BASE_URL', '/roomwise');   // folder name inside htdocs

// Device is considered OFFLINE if no data for this many seconds
define('DEVICE_OFFLINE_AFTER', 60);

// AI key stays on the SERVER only (never in JavaScript)
define('AI_API_KEY', 'PUT_YOUR_KEY_HERE');
