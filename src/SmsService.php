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
    public const REPORT_STATUSES = ['delivered', 'failed', 'expired'];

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

    /**
     * Stores a carrier delivery report and sets the message's status from the
     * report with the newest reportedAt. Returns null (and stores nothing)
     * when the message does not exist.
     *
     * @return array<string, mixed>|null the stored message
     */
    public function deliveryReport(string $messageId, string $status, string $reportedAt): ?array
    {
        // Error messages are fixed and never echo the input.
        if (preg_match('/^\d+$/', $messageId) !== 1) {
            throw new InvalidMessage('messageId is missing or invalid');
        }
        if (!in_array($status, self::REPORT_STATUSES, true)) {
            throw new InvalidMessage('status must be one of delivered, failed, expired');
        }
        if (self::parseTimestamp($reportedAt) === null) {
            throw new InvalidMessage('reportedAt is missing or not an ISO-8601 timestamp');
        }

        $message = $this->store->find($messageId);
        if ($message === null) {
            return null;
        }
        $reports = $message['reports'] ?? [];
        foreach ($reports as $report) {
            if ($report['status'] === $status && $report['reportedAt'] === $reportedAt) {
                return $message;
            }
        }
        // Only these three fields are stored; anything else the carrier sends is dropped.
        $reports[] = ['messageId' => $messageId, 'status' => $status, 'reportedAt' => $reportedAt];

        // The newest reportedAt wins; on equal times the earlier-stored report is kept.
        $latest = null;
        $latestAt = null;
        foreach ($reports as $report) {
            $at = self::parseTimestamp($report['reportedAt']);
            if ($at !== null && ($latestAt === null || $at > $latestAt)) {
                $latest = $report;
                $latestAt = $at;
            }
        }
        $message['reports'] = $reports;
        $message['status'] = $latest['status'];
        $this->store->save($message);
        // Never log the report payload: only the message id and the new status.
        Log::info(sprintf('delivery report for message %s, status %s', $message['id'], $message['status']));
        return $message;
    }

    private static function parseTimestamp(string $value): ?\DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/', $value) !== 1) {
            return null;
        }
        try {
            $at = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
        $errors = \DateTimeImmutable::getLastErrors();
        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            return null;
        }
        return $at;
    }
}
