# atlas-demo

A small SMS service in PHP 8.3 for the ATLAS demo. No dependencies (no
Composer): it runs with PHP's built-in server and tests itself offline.

- API: [`openapi.yaml`](openapi.yaml) — `POST /messages`, `GET /messages/{id}`, `GET /health`.
- Code: `public/index.php` (HTTP), `src/SmsService.php` (sending), `src/Phone.php`
  (E.164 numbers), `src/Segments.php` (GSM-7 / UCS-2 segments), `src/MessageStore.php`, `src/Log.php`.
- Run: `php -S 127.0.0.1:8080 -t public`
- Test: `php tests/run.php`

Demo code: the carrier is fake, messages are kept in a JSON file.
