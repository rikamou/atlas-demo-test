<?php

declare(strict_types=1);

use AtlasDemo\AccountStore;

/** accountStoreFile returns a path for a store file that doesn't exist yet. */
function accountStoreFile(): string
{
    $file = tempnam(sys_get_temp_dir(), 'acct');
    unlink($file);
    return $file;
}

return [
    'account store creates and finds an account' => function () {
        $store = new AccountStore(accountStoreFile());
        $hash = password_hash('a long enough secret', PASSWORD_DEFAULT);
        same('1', $store->create(['email' => 'a@example.com', 'password_hash' => $hash]), 'id');
        $account = $store->find('a@example.com');
        same('1', $account['id'] ?? null, 'stored id');
        same('a@example.com', $account['email'] ?? null, 'stored email');
        check(password_verify('a long enough secret', $account['password_hash'] ?? ''), 'hash verifies');
        same(null, $store->find('b@example.com'), 'unknown email');
    },
    'account store assigns increasing ids' => function () {
        $store = new AccountStore(accountStoreFile());
        same('1', $store->create(['email' => 'a@example.com', 'password_hash' => 'h']), 'first id');
        same('2', $store->create(['email' => 'b@example.com', 'password_hash' => 'h']), 'second id');
    },
    'account store refuses a duplicate email' => function () {
        $store = new AccountStore(accountStoreFile());
        same('1', $store->create(['email' => 'a@example.com', 'password_hash' => 'h1']), 'first create');
        same(null, $store->create(['email' => 'a@example.com', 'password_hash' => 'h2']), 'duplicate create');
        same('h1', $store->find('a@example.com')['password_hash'] ?? null, 'original kept');
    },
    'account store normalises email case and spaces' => function () {
        $store = new AccountStore(accountStoreFile());
        same('1', $store->create(['email' => ' A@Example.com ', 'password_hash' => 'h']), 'create');
        same('a@example.com', $store->find('a@example.com')['email'] ?? null, 'stored normalised');
        same(null, $store->create(['email' => 'a@EXAMPLE.com', 'password_hash' => 'h']), 'duplicate ignoring case');
    },
    'account store creates its file with mode 0600' => function () {
        $file = accountStoreFile();
        (new AccountStore($file))->create(['email' => 'a@example.com', 'password_hash' => 'h']);
        clearstatcache();
        same('600', sprintf('%o', fileperms($file) & 0777), 'permissions');
    },
    'account store refuses to overwrite an unparseable file' => function () {
        $file = accountStoreFile();
        file_put_contents($file, '{"a@example.com":{"id":"1","em');
        $store = new AccountStore($file);
        try {
            $store->create(['email' => 'b@example.com', 'password_hash' => 'h']);
        } catch (RuntimeException $e) {
            same('{"a@example.com":{"id":"1","em', file_get_contents($file), 'file left untouched');
            return;
        }
        throw new RuntimeException('expected RuntimeException');
    },
    'account store writes atomically and leaves no temp files' => function () {
        $file = accountStoreFile();
        $store = new AccountStore($file);
        $store->create(['email' => 'a@example.com', 'password_hash' => 'h']);
        $store->create(['email' => 'b@example.com', 'password_hash' => 'h']);
        same([], glob($file . '.tmp-*'), 'temp files');
        same(2, count(json_decode((string) file_get_contents($file), true)), 'accounts kept');
        clearstatcache();
        same('600', sprintf('%o', fileperms($file) & 0777), 'permissions after rewrite');
    },
    'account store throws when the file cannot be opened' => function () {
        $store = new AccountStore(sys_get_temp_dir() . '/no-such-dir-' . bin2hex(random_bytes(4)) . '/accounts.json');
        try {
            $store->create(['email' => 'a@example.com', 'password_hash' => 'h']);
        } catch (RuntimeException $e) {
            same('account store unavailable', $e->getMessage(), 'message');
            return;
        }
        throw new RuntimeException('expected RuntimeException');
    },
];
