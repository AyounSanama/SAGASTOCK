<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Le site est-il en pause ? Si oui, on montre la page de pause.
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// On charge les bibliothèques.
require __DIR__.'/../vendor/autoload.php';

// On démarre Laravel et on répond à la demande.
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
