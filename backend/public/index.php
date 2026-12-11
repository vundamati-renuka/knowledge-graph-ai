<?php
declare(strict_types=1);

use GraphMind\App;
use GraphMind\Config\Env;
use GraphMind\Exceptions\HttpException;
use GraphMind\Http\Request;
use GraphMind\Http\Response;

require dirname(__DIR__) . '/vendor/autoload.php';

ini_set('display_errors', '0');
error_reporting(E_ALL);

$app = App::fromEnv(dirname(__DIR__));

// CORS: allow only the configured frontend origin.
header('Access-Control-Allow-Origin: ' . Env::get('ALLOWED_ORIGIN', 'http://localhost:5173'));
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Vary: Origin');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    return;
}

try {
    $request = Request::fromGlobals(Env::get('TRUST_PROXY', '') === '1');
} catch (HttpException $e) {
    Response::error($e->getMessage(), $e->status())->send();
    return;
}

$app->handle($request)->send();
