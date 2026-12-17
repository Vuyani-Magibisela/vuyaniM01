<?php
// Front controller for PHP's built-in server, used only by tools/mcp-test.php.
if (PHP_SAPI !== 'cli-server' || getenv('DB_NAME') !== 'worklog_test') exit(1);
$path = ltrim((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
if ($path !== '' && is_file(dirname(__DIR__) . '/public/' . $path)) return false;
if ($path !== '') $_GET['url'] = $path;
require dirname(__DIR__) . '/public/index.php';
