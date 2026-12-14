<?php

declare(strict_types=1);

// A tiny test runner (no Composer, so it runs offline): every file
// tests/*Test.php returns an array of name => callable; a test fails by
// throwing. Exit code 1 when anything fails.

require __DIR__ . '/../src/Phone.php';
require __DIR__ . '/../src/Segments.php';
require __DIR__ . '/../src/MessageStore.php';
require __DIR__ . '/../src/Log.php';
require __DIR__ . '/../src/SmsService.php';

function check(bool $ok, string $what): void
{
    if (!$ok) {
        throw new RuntimeException($what);
    }
}

function same(mixed $expected, mixed $actual, string $what = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf('%s: expected %s, got %s', $what ?: 'value', var_export($expected, true), var_export($actual, true)));
    }
}

$passed = $failed = 0;
foreach (glob(__DIR__ . '/*Test.php') as $file) {
    foreach (require $file as $name => $test) {
        try {
            $test();
            $passed++;
            echo "ok   - $name\n";
        } catch (Throwable $e) {
            $failed++;
            echo "FAIL - $name: {$e->getMessage()}\n";
        }
    }
}
echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
