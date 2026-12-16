# atlas-demo

A small SMS service in PHP 8.3 for the ATLAS demo. No dependencies (no
Composer): it runs with PHP's built-in server and tests itself offline.

- API: [`openapi.yaml`](openapi.yaml) — `POST /messages`, `GET /messages/{id}`, `GET /health`.
- Code: `public/index.php` (HTTP), `src/SmsService.php` (sending), `src/Phone.php`
  (E.164 numbers), `src/Segments.php` (GSM-7 / UCS-2 segments), `src/MessageStore.php`, `src/Log.php`.
- Run: `php -S 127.0.0.1:8080 -t public`
- Test: `php tests/run.php`

Demo code: the carrier is fake, messages are kept in a JSON file.

## Breached-password list

`data/breached-passwords.txt` is bundled with the service (it has no network
access). It holds common leaked passwords of 14 or more characters — shorter
ones are rejected by the length rule anyway — compiled from the patterns that
top public leaked-password lists (such as RockYou and SecLists' common
credentials) are full of: keyboard walks, repeated words and digit runs. It
must include `password1234567`. Matching ignores letter case, so entries are
stored in lower case. If the file is missing or unreadable, sign-ups are refused.

To update it, add or replace lines (one password per line, lower case, at
least 14 characters, no duplicates), for example from a larger list:

    awk 'length >= 14' leaked.txt | tr 'A-Z' 'a-z' | sort -u > data/breached-passwords.txt

then run `php tests/run.php`; a test checks that every entry is at least 14 characters.
