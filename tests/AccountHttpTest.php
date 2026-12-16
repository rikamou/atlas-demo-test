<?php

declare(strict_types=1);

// Tests for AccountHttp::signUp (the POST /accounts handler). Each request
// runs tests/fixtures/signup-request.php in a PHP subprocess so its stderr
// (the log) can be checked too. This is the only HTTP-level sign-up test file.

use AtlasDemo\AccountStore;

/** accountHttpStoreFile returns a path for a fresh, not yet existing store file. */
function accountHttpStoreFile(): string
{
    $file = tempnam(sys_get_temp_dir(), 'acct');
    unlink($file);
    return $file;
}

/**
 * accountHttpPost runs AccountHttp::signUp with $rawBody in a subprocess and
 * returns [status, body, stderr].
 *
 * @return array{int, mixed, string}
 */
function accountHttpPost(string $storeFile, string $rawBody, ?string $listFile = null): array
{
    $proc = proc_open(
        [PHP_BINARY, '-d', 'display_errors=stderr', __DIR__ . '/fixtures/signup-request.php', $storeFile, $listFile ?? dirname(__DIR__) . '/data/breached-passwords.txt'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    check(is_resource($proc), 'subprocess started');
    fwrite($pipes[0], $rawBody);
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $result = json_decode($out, true);
    check(is_array($result) && isset($result['status']), "subprocess output is {status, body}: $out $err");
    accountHttpNoStoredHash($storeFile, $out . $err);
    return [$result['status'], $result['body'], $err];
}

/** accountHttpNoStoredHash checks no password hash held in the store appears in $output. */
function accountHttpNoStoredHash(string $storeFile, string $output): void
{
    $all = is_file($storeFile) ? json_decode((string) file_get_contents($storeFile), true) : [];
    foreach (is_array($all) ? $all : [] as $account) {
        $hash = (string) ($account['password_hash'] ?? '');
        check($hash !== '' && !str_contains($output, $hash), 'stored hash not in stdout or stderr');
    }
}

/** accountHttpCount returns how many accounts the store holds for $email (0 or 1). */
function accountHttpCount(string $storeFile, string $email): int
{
    return (new AccountStore($storeFile))->find($email) === null ? 0 : 1;
}

/** accountHttpNoLeak checks the password and the full email appear in neither body nor stderr. */
function accountHttpNoLeak(mixed $body, string $stderr, string $password, string $email, bool $emailInBody = false): void
{
    $json = (string) json_encode($body);
    $needles = ['password' => $password, 'password prefix' => substr($password, 0, 10)];
    foreach ($needles as $what => $needle) {
        check(!str_contains($json, $needle), "$what not in body");
        check(!str_contains($stderr, $needle), "$what not in stderr");
    }
    check(!str_contains($json, '$2y$') && !str_contains($json, '$argon'), 'no hash in body');
    check(!str_contains($stderr, '$2y$') && !str_contains($stderr, '$argon'), 'no hash in stderr');
    $normalized = AccountStore::normalize($email);
    if ($normalized !== '') {
        check(!str_contains(strtolower($stderr), $normalized), 'full email not in stderr');
        if (!$emailInBody) {
            check(!str_contains(strtolower($json), $normalized), 'email not in body');
        }
    }
}

define('ACCOUNT_HTTP_PASSWORD', testPassword());

return [
    'POST /accounts creates an account: 201 {id, email}, log has only the masked email' => function () {
        $file = accountHttpStoreFile();
        $body = json_encode(['email' => 'a@example.com', 'password' => ACCOUNT_HTTP_PASSWORD]);
        [$status, $out, $err] = accountHttpPost($file, $body);
        same(201, $status, 'status');
        same(['id' => '1', 'email' => 'a@example.com'], $out, 'body');
        check(str_contains($err, 'a***@example.com'), 'masked email logged');
        accountHttpNoLeak($out, $err, ACCOUNT_HTTP_PASSWORD, 'a@example.com', true);
        same(1, accountHttpCount($file, 'a@example.com'), 'account stored');
    },
    'POST /accounts with an invalid email gives 422 invalid_email' => function () {
        $file = accountHttpStoreFile();
        [$status, $out, $err] = accountHttpPost($file, json_encode(['email' => 'not-an-email', 'password' => ACCOUNT_HTTP_PASSWORD]));
        same(422, $status, 'status');
        same(['error' => 'invalid_email'], $out, 'body');
        accountHttpNoLeak($out, $err, ACCOUNT_HTTP_PASSWORD, 'not-an-email');
        same(0, accountHttpCount($file, 'not-an-email'), 'no account');
    },
    'POST /accounts with a short password gives 422 password_too_short' => function () {
        $file = accountHttpStoreFile();
        $password = testPassword(13);
        [$status, $out, $err] = accountHttpPost($file, json_encode(['email' => 'a@example.com', 'password' => $password]));
        same(422, $status, 'status');
        same(['error' => 'password_too_short'], $out, 'body');
        accountHttpNoLeak($out, $err, $password, 'a@example.com');
        same(0, accountHttpCount($file, 'a@example.com'), 'no account');
    },
    'POST /accounts accepts a password of exactly 72 UTF-8 bytes' => function () {
        $file = accountHttpStoreFile();
        $password = testPassword(60) . 'ääääää';
        same(72, strlen($password), 'byte length');
        [$status, $out, $err] = accountHttpPost($file, json_encode(['email' => 'a@example.com', 'password' => $password]));
        same(201, $status, 'status');
        same(['id' => '1', 'email' => 'a@example.com'], $out, 'body');
        accountHttpNoLeak($out, $err, $password, 'a@example.com', true);
        same(1, accountHttpCount($file, 'a@example.com'), 'account stored');
        foreach ([testPassword(70) . 'é', testPassword(72)] as $i => $password) {
            same(72, strlen($password), 'byte length');
            $email = "b$i@example.com";
            [$status, $out, $err] = accountHttpPost($file, json_encode(['email' => $email, 'password' => $password]));
            same(201, $status, "status for $email");
            accountHttpNoLeak($out, $err, $password, $email, true);
            same(1, accountHttpCount($file, $email), "account stored for $email");
        }
    },
    'POST /accounts with a password over 72 bytes gives 422 password_too_long' => function () {
        $file = accountHttpStoreFile();
        foreach ([testPassword(73), testPassword(71) . 'ä', testPassword(71) . 'é'] as $password) {
            [$status, $out, $err] = accountHttpPost($file, json_encode(['email' => 'a@example.com', 'password' => $password]));
            same(422, $status, 'status');
            same(['error' => 'password_too_long'], $out, 'body');
            accountHttpNoLeak($out, $err, $password, 'a@example.com');
        }
        same(0, accountHttpCount($file, 'a@example.com'), 'no account');
    },
    'POST /accounts with a NUL or control character gives 422 password_invalid_characters' => function () {
        $file = accountHttpStoreFile();
        foreach (['\u0000', '\u0007', '\u007f', '\u0085'] as $escape) {
            $password = testPassword(16);
            $raw = '{"email":"a@example.com","password":"' . $password . $escape . $password . '"}';
            [$status, $out, $err] = accountHttpPost($file, $raw);
            same(422, $status, "status for $escape");
            same(['error' => 'password_invalid_characters'], $out, "body for $escape");
            accountHttpNoLeak($out, $err, $password, 'a@example.com');
        }
        foreach (["\0", "\t", "\u{0085}"] as $control) {
            $password = testPassword(16) . $control . testPassword(16);
            [$status, $out, $err] = accountHttpPost($file, json_encode(['email' => 'a@example.com', 'password' => $password]));
            same(422, $status, 'status for a json_encode body');
            same(['error' => 'password_invalid_characters'], $out, 'body for a json_encode body');
            accountHttpNoLeak($out, $err, $password, 'a@example.com');
            check(!str_contains($err, 'ValueError') && !str_contains($err, 'Fatal'), 'no error raised');
        }
        same(0, accountHttpCount($file, 'a@example.com'), 'no account');
    },
    'POST /accounts with a breached password gives 422 password_breached' => function () {
        $file = accountHttpStoreFile();
        [$status, $out, $err] = accountHttpPost($file, json_encode(['email' => 'a@example.com', 'password' => 'password1234567']));
        same(422, $status, 'status');
        same(['error' => 'password_breached'], $out, 'body');
        accountHttpNoLeak($out, $err, 'password1234567', 'a@example.com');
        same(0, accountHttpCount($file, 'a@example.com'), 'no account');
    },
    'POST /accounts for a taken email (also trimmed, other case) gives 409 email_taken' => function () {
        $file = accountHttpStoreFile();
        accountHttpPost($file, json_encode(['email' => 'a@example.com', 'password' => ACCOUNT_HTTP_PASSWORD]));
        $other = testPassword();
        foreach (['a@example.com', ' A@Example.com '] as $email) {
            [$status, $out, $err] = accountHttpPost($file, json_encode(['email' => $email, 'password' => $other]));
            same(409, $status, "status for '$email'");
            same(['error' => 'email_taken'], $out, "body for '$email'");
            accountHttpNoLeak($out, $err, $other, $email);
        }
        $all = json_decode((string) file_get_contents($file), true);
        same(1, count($all), 'only one account');
    },
    'POST /accounts with a non-JSON body gives 400' => function () {
        $file = accountHttpStoreFile();
        foreach (['not json', '"a string"', ''] as $raw) {
            [$status, $out] = accountHttpPost($file, $raw);
            same(400, $status, "status for '$raw'");
            same(['error' => 'the body must be JSON'], $out, "body for '$raw'");
        }
        check(!is_file($file), 'no account store written');
    },
    'POST /accounts with a missing or non-string field gives 422 naming it' => function () {
        $file = accountHttpStoreFile();
        $cases = [
            'email' => ['password' => ACCOUNT_HTTP_PASSWORD],
            'password' => ['email' => 'a@example.com'],
        ];
        foreach ($cases as $field => $in) {
            [$status, $out] = accountHttpPost($file, json_encode($in));
            same(422, $status, "status without $field");
            same(['error' => "$field is required"], $out, "body without $field");
        }
        [$status, $out] = accountHttpPost($file, json_encode(['email' => 'a@example.com', 'password' => 12345678901234567]));
        same(['error' => 'password is required'], $out, 'non-string password');
        check(!is_file($file), 'no account store written');
    },
    'POST /accounts refuses sign-up when the breached list cannot be loaded' => function () {
        $file = accountHttpStoreFile();
        [$status, $out, $err] = accountHttpPost($file, json_encode(['email' => 'a@example.com', 'password' => ACCOUNT_HTTP_PASSWORD]), sys_get_temp_dir() . '/no-such-breached-list.txt');
        same(503, $status, 'status');
        same(['error' => 'signup_unavailable'], $out, 'body');
        check(str_contains($err, 'breached-password list unavailable'), 'failure logged');
        accountHttpNoLeak($out, $err, ACCOUNT_HTTP_PASSWORD, 'a@example.com');
        same(0, accountHttpCount($file, 'a@example.com'), 'no account');
    },
    'POST /accounts gives a fixed 503 without PII when the store cannot be opened' => function () {
        $file = sys_get_temp_dir() . '/no-such-dir-' . getmypid() . '/accounts.json';
        [$status, $out, $err] = accountHttpPost($file, json_encode(['email' => 'a@example.com', 'password' => ACCOUNT_HTTP_PASSWORD]));
        same(503, $status, 'status');
        same(['error' => 'signup_unavailable'], $out, 'body');
        check(str_contains($err, 'account store unavailable'), 'failure logged');
        check(!str_contains($err, 'AccountService->signUp'), 'no stack trace in stderr');
        accountHttpNoLeak($out, $err, ACCOUNT_HTTP_PASSWORD, 'a@example.com');
        check(!is_file($file), 'no account stored');
    },
];
