<?php

declare(strict_types=1);

namespace AtlasDemo;

/**
 * A JSON-file account store keyed by normalised email (trimmed, lower case).
 * Each account holds an id, the normalised email and a password hash; the
 * plain password is never stored. The file is created with mode 0600.
 */
final class AccountStore
{
    public function __construct(private string $file)
    {
    }

    /** normalize trims an email and lower-cases it so lookups ignore case. */
    public static function normalize(string $email): string
    {
        return strtolower(trim($email));
    }

    /** @return array<string, array<string, mixed>> */
    private function load(): array
    {
        if (!is_file($this->file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($this->file), true);
        return is_array($data) ? $data : [];
    }

    /** @return array<string, mixed>|null */
    public function find(string $email): ?array
    {
        return $this->load()[self::normalize($email)] ?? null;
    }

    /**
     * create stores a new account and returns its assigned id, or null when
     * the email already has an account. The read, the duplicate check, the id
     * assignment and the write all happen under one exclusive lock on a
     * sidecar ".lock" file. The new contents are written to a temp file and
     * renamed into place, so a crash never leaves partial JSON behind. A
     * non-empty store that doesn't decode is refused rather than overwritten.
     *
     * @param array<string, mixed> $account must contain 'email' and 'password_hash'
     * @throws \RuntimeException when the store can't be opened, locked, read or written
     */
    public function create(#[\SensitiveParameter] array $account): ?string
    {
        $lock = @fopen($this->file . '.lock', 'c');
        if ($lock === false) {
            throw new \RuntimeException('account store unavailable');
        }
        $tmp = null;
        try {
            @chmod($this->file . '.lock', 0600);
            if (!flock($lock, LOCK_EX)) {
                throw new \RuntimeException('account store unavailable');
            }

            $all = [];
            clearstatcache(true, $this->file);
            if (is_file($this->file)) {
                $raw = @file_get_contents($this->file);
                if ($raw === false) {
                    throw new \RuntimeException('account store unavailable');
                }
                if (trim($raw) !== '') {
                    $data = json_decode($raw, true);
                    if (!is_array($data)) {
                        throw new \RuntimeException('account store unreadable');
                    }
                    $all = $data;
                }
            }

            $email = self::normalize((string) $account['email']);
            if (isset($all[$email])) {
                return null;
            }
            $id = (string) (count($all) + 1);
            $all[$email] = ['id' => $id, 'email' => $email] + $account;

            $json = (string) json_encode($all);
            $tmp = $this->file . '.tmp-' . bin2hex(random_bytes(6));
            $out = @fopen($tmp, 'x');
            if ($out === false) {
                $tmp = null;
                throw new \RuntimeException('account store unavailable');
            }
            @chmod($tmp, 0600);
            $written = fwrite($out, $json) === strlen($json) && fflush($out);
            fclose($out);
            if (!$written || !@rename($tmp, $this->file)) {
                throw new \RuntimeException('account store unavailable');
            }
            $tmp = null;
            return $id;
        } finally {
            if ($tmp !== null) {
                @unlink($tmp);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
