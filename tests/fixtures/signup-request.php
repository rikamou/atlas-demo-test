<?php

declare(strict_types=1);

// Runs one POST /accounts request through AccountHttp::signUp for
// tests/AccountHttpTest.php: argv is [store file, breached-list file], the raw
// request body comes on stdin, and {"status": ..., "body": ...} goes to stdout.
// Log lines go to stderr, as in the service.

foreach (['Log', 'AccountStore', 'BreachedPasswords', 'AccountService', 'AccountHttp'] as $f) {
    require __DIR__ . "/../../src/$f.php";
}

[$status, $body] = AtlasDemo\AccountHttp::signUp(
    new AtlasDemo\AccountService(new AtlasDemo\AccountStore($argv[1]), new AtlasDemo\BreachedPasswords($argv[2])),
    (string) stream_get_contents(STDIN),
);
echo json_encode(['status' => $status, 'body' => $body]);
