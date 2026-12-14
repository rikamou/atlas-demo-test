<?php

declare(strict_types=1);

namespace AtlasDemo;

final class Log
{
    public static function info(string $message): void
    {
        file_put_contents('php://stderr', '[' . gmdate('c') . '] INFO ' . $message . PHP_EOL);
    }

    public static function error(string $message): void
    {
        file_put_contents('php://stderr', '[' . gmdate('c') . '] ERROR ' . $message . PHP_EOL);
    }
}
