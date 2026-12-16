<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$root = is_file(__DIR__.'/../bootstrap/app.php') ? dirname(__DIR__) : __DIR__.'/../portal-backend';

if (is_file($maintenance = $root.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $root.'/vendor/autoload.php';

(require $root.'/bootstrap/app.php')->handleRequest(Request::capture());
