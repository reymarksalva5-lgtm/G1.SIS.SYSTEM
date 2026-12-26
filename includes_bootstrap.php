<?php
/**
 * includes_bootstrap.php  -  the first line of every page loads this file.
 * It loads configuration, database, helpers and login handling in the right order.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/includes_helpers.php';
require_once __DIR__ . '/includes_auth.php';
require_once __DIR__ . '/includes_queries.php';
