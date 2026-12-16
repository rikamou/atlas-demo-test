<?php

declare(strict_types=1);

namespace AtlasDemo;

/**
 * The POST /accounts handler. Maps a raw request body to [status, body];
 * no response or log line ever holds the password, its hash or the full email.
 */
final class AccountHttp
{
    /**
     * signUp parses the JSON body and creates the account.
     *
     * @return array{int, array<string, string>}
     */
    public static function signUp(AccountService $accounts, #[\SensitiveParameter] string $rawBody): array
    {
        $in = json_decode($rawBody, true);
        if (!is_array($in)) {
            return [400, ['error' => 'the body must be JSON']];
        }
        foreach (['email', 'password'] as $field) {
            if (!isset($in[$field]) || !is_string($in[$field])) {
                return [422, ['error' => "$field is required"]];
            }
        }
        try {
            $account = $accounts->signUp($in['email'], $in['password']);
            return [201, ['id' => $account['id'], 'email' => $account['email']]];
        } catch (InvalidAccount $e) {
            return [422, ['error' => $e->error]];
        } catch (AccountExists) {
            return [409, ['error' => 'email_taken']];
        } catch (BreachedListUnavailable) {
            Log::error('sign-up refused: breached-password list unavailable');
            return [503, ['error' => 'signup_unavailable']];
        } catch (\RuntimeException) {
            // The account store couldn't be opened, locked or written. The
            // exception is not logged as is, so no trace with arguments leaks.
            Log::error('sign-up failed: account store unavailable');
            return [503, ['error' => 'signup_unavailable']];
        }
    }
}
