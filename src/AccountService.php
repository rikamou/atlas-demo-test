<?php

declare(strict_types=1);

namespace AtlasDemo;

/**
 * The sign-up request is invalid; $error is the machine-readable code
 * (invalid_email, password_too_short, password_too_long,
 * password_invalid_characters or password_breached).
 */
final class InvalidAccount extends \RuntimeException
{
    public function __construct(public readonly string $error)
    {
        parent::__construct($error);
    }
}

/** The email address already has an account. */
final class AccountExists extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('email_taken');
    }
}

/**
 * Creates accounts from an email address and a password. The password is
 * stored only as a password_hash() hash and never logged or returned; the
 * email is logged only masked.
 */
final class AccountService
{
    public const MIN_PASSWORD_LENGTH = 14;

    /** bcrypt (PASSWORD_DEFAULT) uses only the first 72 bytes, so longer passwords are refused. */
    public const MAX_PASSWORD_BYTES = 72;

    public function __construct(private AccountStore $store, private BreachedPasswords $breached)
    {
    }

    /**
     * signUp validates the email and password and creates the account.
     *
     * @return array{id: string, email: string}
     * @throws InvalidAccount when the email or password is not acceptable
     * @throws AccountExists when the email already has an account
     * @throws BreachedListUnavailable when the breached-password list can't be loaded (nothing is stored)
     * @throws \RuntimeException when the account store can't be opened, locked or written
     */
    public function signUp(#[\SensitiveParameter] string $email, #[\SensitiveParameter] string $password): array
    {
        $email = AccountStore::normalize($email);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidAccount('invalid_email');
        }
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new InvalidAccount('password_too_short');
        }
        if (strlen($password) > self::MAX_PASSWORD_BYTES) {
            throw new InvalidAccount('password_too_long');
        }
        // NUL, C0 controls, DEL and UTF-8-encoded C1 controls; byte-level so bad UTF-8 can't make it fail.
        if (preg_match('/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]/', $password) === 1) {
            throw new InvalidAccount('password_invalid_characters');
        }
        if ($this->breached->contains($password)) {
            throw new InvalidAccount('password_breached');
        }
        $id = $this->store->create([
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'created_at' => gmdate('c'),
        ]);
        if ($id === null) {
            throw new AccountExists();
        }
        // Never log the password, its hash or the full email.
        Log::info(sprintf('created account %s (%s)', $id, self::mask($email)));
        return ['id' => $id, 'email' => $email];
    }

    /** mask hides an email's local part except its first character: a***@example.com. */
    public static function mask(#[\SensitiveParameter] string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false || $at === 0) {
            return '***';
        }
        return substr($email, 0, 1) . '***' . substr($email, $at);
    }
}
