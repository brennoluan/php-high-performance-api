<?php

declare(strict_types=1);

use App\Core\Application\Application;
use App\Core\Http\RequestFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

/** @var callable(): Application $bootstrap */
$bootstrap = require dirname(__DIR__) . '/bootstrap/app.php';
$app = $bootstrap();

$request = RequestFactory::fromGlobals();
$response = $app->handle($request);

http_response_code($response->status->value);
foreach ($response->headers as $name => $value) {
    header(sprintf('%s: %s', $name, $value), true);
}

echo $response->body;
