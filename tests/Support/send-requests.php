<?php

// Run as a separate process by ConcurrencyTest:
// php send-requests.php <method> <uri> <json body> <count>
// Prints "ready" once booted, then one status code per request.

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

[, $method, $uri, $body, $count] = $argv;

echo "ready\n";

for ($i = 0; $i < (int) $count; $i++) {
    $request = Request::create($uri, $method, server: ['CONTENT_TYPE' => 'application/json'], content: $body);

    echo $kernel->handle($request)->getStatusCode()."\n";
}
