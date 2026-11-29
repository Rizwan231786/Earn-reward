<?php
// =====================================================================
//  Store configuration — the ONLY place database credentials live.
//  This file is never sent to the browser (see config/.htaccess).
//  It points at the NEW, independent database `clothing_store_db`.
// =====================================================================
return [
    'db' => [
        'host'    => getenv('CS_DB_HOST') ?: '127.0.0.1',
        'port'    => (int)(getenv('CS_DB_PORT') ?: 3306),
        'name'    => getenv('CS_DB_NAME') ?: 'clothing_store_db',
        'user'    => getenv('CS_DB_USER') ?: 'root',       // XAMPP default
        'pass'    => getenv('CS_DB_PASS') !== false ? getenv('CS_DB_PASS') : '', // XAMPP default: empty
        'charset' => 'utf8mb4',
    ],
    // Show detailed PHP/SQL errors. Keep false on a live server.
    'debug' => false,
    // Upload limits
    'max_upload_mb' => 5,
    // Clean URLs (/product/linen-shirt). 'auto' = on when Apache mod_rewrite + .htaccess are active.
    'clean_urls' => 'auto',
];
