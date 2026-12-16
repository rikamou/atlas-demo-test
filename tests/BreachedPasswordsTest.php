<?php

declare(strict_types=1);

use AtlasDemo\BreachedListUnavailable;
use AtlasDemo\BreachedPasswords;

return [
    'breached list contains the bundled leaked passwords' => function () {
        $list = new BreachedPasswords(__DIR__ . '/../data/breached-passwords.txt');
        check($list->contains('password1234567'), 'password1234567');
        check($list->contains('passwordpassword'), 'passwordpassword');
        check($list->contains('123456789012345'), '123456789012345');
    },
    'breached list ignores letter case' => function () {
        $list = new BreachedPasswords(__DIR__ . '/../data/breached-passwords.txt');
        check($list->contains('Password1234567'), 'Password1234567');
        check($list->contains('PASSWORDPASSWORD'), 'PASSWORDPASSWORD');
    },
    'breached list does not contain an unlisted password' => function () {
        $list = new BreachedPasswords(__DIR__ . '/../data/breached-passwords.txt');
        check(!$list->contains(testPassword()), 'unlisted password');
    },
    'bundled breached list has only entries of 14 or more characters' => function () {
        foreach (file(__DIR__ . '/../data/breached-passwords.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            check(strlen($line) >= 14, "entry shorter than 14 characters: line of length " . strlen($line));
        }
    },
    'breached list throws when the file is missing' => function () {
        $list = new BreachedPasswords(sys_get_temp_dir() . '/no-such-list-' . bin2hex(random_bytes(4)) . '.txt');
        try {
            $list->contains('password1234567');
        } catch (BreachedListUnavailable) {
            return;
        }
        throw new RuntimeException('expected BreachedListUnavailable');
    },
];
