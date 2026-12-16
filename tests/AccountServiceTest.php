<?php

declare(strict_types=1);

use AtlasDemo\AccountExists;
use AtlasDemo\AccountService;
use AtlasDemo\AccountStore;
use AtlasDemo\BreachedListUnavailable;
use AtlasDemo\BreachedPasswords;
use AtlasDemo\InvalidAccount;

/**
 * accountService returns a service over a fresh store file and the bundled
 * breached list (or $listFile), plus the store so tests can inspect it.
 *
 * @return array{AccountService, AccountStore}
 */
function accountService(?string $listFile = null): array
{
    $file = tempnam(sys_get_temp_dir(), 'acct');
    unlink($file);
    $store = new AccountStore($file);
    $list = new BreachedPasswords($listFile ?? __DIR__ . '/../data/breached-passwords.txt');
    return [new AccountService($store, $list), $store];
}

/** expectInvalidAccount runs $fn and checks it throws InvalidAccount with $code. */
function expectInvalidAccount(string $code, callable $fn): void
{
    try {
        $fn();
    } catch (InvalidAccount $e) {
        same($code, $e->error, 'error code');
        return;
    }
    throw new RuntimeException("expected InvalidAccount($code)");
}

/** expectAccountExists runs $fn and checks it throws AccountExists. */
function expectAccountExists(callable $fn): void
{
    try {
        $fn();
    } catch (AccountExists $e) {
        same('email_taken', $e->getMessage(), 'message');
        return;
    }
    throw new RuntimeException('expected AccountExists');
}

return [
    'sign-up creates an account and returns only id and email' => function () {
        [$service, $store] = accountService();
        $password = testPassword();
        $result = $service->signUp('a@example.com', $password);
        same(['id' => '1', 'email' => 'a@example.com'], $result, 'result');
        $account = $store->find('a@example.com');
        check(password_verify($password, $account['password_hash'] ?? ''), 'stored hash verifies');
        check(!str_contains((string) json_encode($account), $password), 'plain password not stored');
        check(is_string($account['created_at'] ?? null), 'created_at stored');
    },
    'sign-up stores the email trimmed and in lower case' => function () {
        [$service, $store] = accountService();
        same(['id' => '1', 'email' => 'a@example.com'], $service->signUp(' A@Example.com ', testPassword()), 'result');
        same('1', $store->find('a@example.com')['id'] ?? null, 'stored id');
    },
    'sign-up rejects an invalid email and stores nothing' => function () {
        [$service, $store] = accountService();
        expectInvalidAccount('invalid_email', fn () => $service->signUp('not-an-email', testPassword()));
        same(null, $store->find('not-an-email'), 'stored');
    },
    'sign-up rejects a 13-character password and stores nothing' => function () {
        [$service, $store] = accountService();
        expectInvalidAccount('password_too_short', fn () => $service->signUp('a@example.com', 'abcdefghijklm'));
        same(null, $store->find('a@example.com'), 'stored');
    },
    'sign-up accepts a 14-character password' => function () {
        [$service] = accountService();
        same('1', $service->signUp('a@example.com', testPassword(14))['id'], 'id');
    },
    'sign-up counts password length in characters, not bytes' => function () {
        [$service] = accountService();
        expectInvalidAccount('password_too_short', fn () => $service->signUp('a@example.com', 'ääääääääääääa'));
    },
    'sign-up accepts a password of exactly 72 UTF-8 bytes' => function () {
        [$service, $store] = accountService();
        $password = testPassword(60) . 'ääääää'; // 60 + 6 * 2 = 72 bytes
        same(72, strlen($password), 'byte length');
        same('1', $service->signUp('a@example.com', $password)['id'], 'id');
        check(password_verify($password, $store->find('a@example.com')['password_hash'] ?? ''), 'stored hash verifies');
        foreach ([testPassword(70) . 'é', testPassword(72)] as $i => $password) {
            same(72, strlen($password), 'byte length');
            $email = "b$i@example.com";
            check($service->signUp($email, $password)['id'] !== '', 'id');
            check(password_verify($password, $store->find($email)['password_hash'] ?? ''), 'stored hash verifies');
        }
    },
    'sign-up rejects a password of 73 or more UTF-8 bytes and stores nothing' => function () {
        [$service, $store] = accountService();
        foreach ([testPassword(73), testPassword(71) . 'ä', testPassword(71) . 'é', testPassword(1000)] as $password) {
            expectInvalidAccount('password_too_long', fn () => $service->signUp('a@example.com', $password));
        }
        same(null, $store->find('a@example.com'), 'stored');
    },
    'sign-up rejects control characters and stores nothing' => function () {
        [$service, $store] = accountService();
        foreach (["\0", "\t", "\n", "\x1F", "\x7F", "\u{0080}", "\u{0085}", "\u{009F}"] as $control) {
            $password = testPassword(10) . $control . testPassword(10);
            expectInvalidAccount('password_invalid_characters', fn () => $service->signUp('a@example.com', $password));
        }
        same(null, $store->find('a@example.com'), 'stored');
    },
    'sign-up rejects a breached password and stores nothing' => function () {
        [$service, $store] = accountService();
        expectInvalidAccount('password_breached', fn () => $service->signUp('a@example.com', 'password1234567'));
        same(null, $store->find('a@example.com'), 'stored');
    },
    'sign-up refuses a duplicate email and keeps one account' => function () {
        [$service, $store] = accountService();
        $service->signUp('a@example.com', testPassword());
        $hash = $store->find('a@example.com')['password_hash'];
        expectAccountExists(fn () => $service->signUp('a@example.com', testPassword()));
        expectAccountExists(fn () => $service->signUp(' A@Example.com ', testPassword()));
        same($hash, $store->find('a@example.com')['password_hash'] ?? null, 'original kept');
        same(null, $store->find('b@example.com'), 'no other account');
    },
    'sign-up is refused when the breached list is missing' => function () {
        [$service, $store] = accountService(sys_get_temp_dir() . '/no-such-list-' . bin2hex(random_bytes(4)) . '.txt');
        try {
            $service->signUp('a@example.com', testPassword());
        } catch (BreachedListUnavailable) {
            same(null, $store->find('a@example.com'), 'stored');
            return;
        }
        throw new RuntimeException('expected BreachedListUnavailable');
    },
    'store failure trace shows neither password nor email' => function () {
        $store = new AccountStore(sys_get_temp_dir() . '/no-such-dir-' . bin2hex(random_bytes(4)) . '/accounts.json');
        $service = new AccountService($store, new BreachedPasswords(__DIR__ . '/../data/breached-passwords.txt'));
        $password = testPassword();
        try {
            $service->signUp('alice@example.com', $password);
        } catch (RuntimeException $e) {
            $text = $e->getMessage() . "\n" . $e->getTraceAsString() . "\n" . print_r($e->getTrace(), true);
            check(!str_contains($text, substr($password, 0, 10)), 'password in trace');
            check(!str_contains($text, 'alice'), 'email in trace');
            return;
        }
        throw new RuntimeException('expected RuntimeException');
    },
    'mask hides the local part of an email' => function () {
        same('a***@example.com', AccountService::mask('alice@example.com'), 'mask');
        same('***', AccountService::mask('no-at-sign'), 'no @');
    },
];
