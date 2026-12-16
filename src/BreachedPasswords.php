<?php

declare(strict_types=1);

namespace AtlasDemo;

/** The breached-password list is missing or unreadable; sign-ups must be refused. */
final class BreachedListUnavailable extends \RuntimeException
{
}

/**
 * A bundled list of known leaked passwords (data/breached-passwords.txt, one
 * per line). Matching ignores letter case, so "Password1234567" is caught by
 * the "password1234567" entry. A missing or unreadable file is never treated
 * as an empty list: contains() throws BreachedListUnavailable instead.
 */
final class BreachedPasswords
{
    /** @var array<string, true>|null */
    private ?array $set = null;

    public function __construct(private string $file)
    {
    }

    /** contains reports whether the password (ignoring case) is on the list. */
    public function contains(#[\SensitiveParameter] string $password): bool
    {
        return isset($this->load()[strtolower($password)]);
    }

    /** @return array<string, true> */
    private function load(): array
    {
        if ($this->set !== null) {
            return $this->set;
        }
        $lines = is_file($this->file) && is_readable($this->file)
            ? @file($this->file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
            : false;
        if ($lines === false || $lines === []) {
            throw new BreachedListUnavailable('breached-password list unavailable');
        }
        $set = [];
        foreach ($lines as $line) {
            $line = rtrim($line, "\r");
            if ($line !== '') {
                $set[strtolower($line)] = true;
            }
        }
        return $this->set = $set;
    }
}
