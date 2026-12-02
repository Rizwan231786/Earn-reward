<?php
// ============================================================
//  ZAVI COLLECTION - storefront database settings
//  Database: clothing_store_db  (NEW, independent - Germanyshop
//  data is never read or written).
//
//  Safer on a live server: copy this file ONE folder ABOVE your
//  website folder as  zavi-config.php  (outside public_html) and
//  put the real password there. That file is used automatically
//  when it exists. Environment variables ZV_DB_* also work.
// ============================================================
return array(
    'db_host' => getenv('ZV_DB_HOST') ?: '127.0.0.1',
    'db_port' => (int)(getenv('ZV_DB_PORT') ?: 3306),
    'db_name' => getenv('ZV_DB_NAME') ?: 'clothing_store_db',
    'db_user' => getenv('ZV_DB_USER') ?: 'root',
    'db_pass' => getenv('ZV_DB_PASS') !== false ? getenv('ZV_DB_PASS') : '',
    // Create the database automatically if it does not exist yet
    // (needs a MySQL user allowed to CREATE DATABASE; on shared
    // hosting create it in cPanel first and this is skipped).
    'auto_create_db' => true,
);
