<?php

declare(strict_types=1);

namespace AtlasDemo;

final class InvalidMessage extends \RuntimeException
{
}

/**
 * The message needs more SMS segments than allowed.
 */
final class TooManySegments extends \RuntimeException
{
    public function __construct(public readonly int $segments, public readonly int $max)
    {
        parent::__construct(sprintf('the message needs %d segments, the maximum is %d', $segments, $max));
    }
}

/**
 * Sends SMS through a (fake) carrier and keeps their status.
 */
final class SmsService
{
    public const MAX_SEGMENTS = 3;

    public function __construct(private MessageStore $store)
    {
    }

    /** @return array<string, mixed> the stored message */
    public function send(string $to, string $text, string $from = 'ATLAS'): array
    {
        $number = Phone::normalize($to);
        if ($number === null) {
            throw new InvalidMessage('the recipient is not a valid phone number');
        }
        if (trim($text) === '') {
            throw new InvalidMessage('the message text is empty');
        }
        $parts = Segments::split($text);
        $segments = count($parts);
        if ($segments > self::MAX_SEGMENTS) {
            throw new TooManySegments($segments, self::MAX_SEGMENTS);
        }
        $message = [
            'id' => $this->store->nextId(),
            'from' => $from,
            'to' => $number,
            'text' => $text,
            'encoding' => Segments::encoding($text),
            'segments' => $segments,
            'parts' => array_map('mb_strlen', $parts),
            'status' => 'accepted',
        ];
        $this->store->save($message);
        // Never log the recipient number or the message text.
        Log::info(sprintf('sent message %s (%d segments, %s)', $message['id'], $segments, $message['encoding']));
        return $message;
    }

    /** @return array<string, mixed>|null */
    public function status(string $id): ?array
    {
        return $this->store->find($id);
    }
}
