<?php

declare(strict_types=1);

use AtlasDemo\InvalidMessage;
use AtlasDemo\MessageStore;
use AtlasDemo\SmsService;
use AtlasDemo\TooManySegments;

function service(): SmsService
{
    $file = tempnam(sys_get_temp_dir(), 'sms');
    unlink($file);
    return new SmsService(new MessageStore($file));
}

return [
    'sends and stores a message' => function () {
        $sms = service();
        $m = $sms->send('+47 912 34 567', 'Your code is 4821');
        same('+4791234567', $m['to'], 'to');
        same(1, $m['segments'], 'segments');
        same('accepted', $sms->status($m['id'])['status'], 'status');
    },
    'rejects an invalid number' => function () {
        try {
            service()->send('12', 'hi');
        } catch (InvalidMessage) {
            return;
        }
        throw new RuntimeException('no error for an invalid number');
    },
    'rejects empty text' => function () {
        try {
            service()->send('+4791234567', '  ');
        } catch (InvalidMessage) {
            return;
        }
        throw new RuntimeException('no error for empty text');
    },
    'returns the length of each part' => function () {
        $text = str_repeat('a', 200);
        $m = service()->send('+4791234567', $text);
        same([153, 47], $m['parts'], 'parts');
        same(mb_strlen($text), array_sum($m['parts']), 'sum of parts');
        same(2, $m['segments'], 'segments');
    },
    'returns one part for a short message' => function () {
        $m = service()->send('+4791234567', 'Hei på deg €');
        same([mb_strlen('Hei på deg €')], $m['parts'], 'parts');
    },
    'accepts a message needing exactly 3 segments' => function () {
        $m = service()->send('+4791234567', str_repeat('a', 459));
        same(3, $m['segments'], 'segments');
        same([153, 153, 153], $m['parts'], 'parts');
    },
    'rejects a message needing 4 segments' => function () {
        $sms = service();
        try {
            $sms->send('+4791234567', str_repeat('a', 460));
        } catch (TooManySegments $e) {
            same(4, $e->segments, 'segments');
            same(3, $e->max, 'max');
            same(null, $sms->status('1'), 'nothing stored');
            return;
        }
        throw new RuntimeException('no error for a message needing 4 segments');
    },
    'a message has status accepted and no reports before any report' => function () {
        $sms = service();
        $m = $sms->send('+4791234567', 'hi');
        same('accepted', $sms->status($m['id'])['status'], 'status');
        same(false, array_key_exists('reports', $sms->status($m['id'])), 'no reports key');
        same([], $sms->status($m['id'])['reports'] ?? [], 'reports default');
    },
    'a delivery report updates the status and is stored' => function () {
        $sms = service();
        $m = $sms->send('+4791234567', 'hi');
        $r = $sms->deliveryReport($m['id'], 'delivered', '2026-12-15T10:00:00Z');
        same('delivered', $r['status'], 'returned status');
        $stored = $sms->status($m['id']);
        same('delivered', $stored['status'], 'status');
        same([['messageId' => $m['id'], 'status' => 'delivered', 'reportedAt' => '2026-12-15T10:00:00Z']], $stored['reports'], 'reports');
    },
    'a newer report replaces the status' => function () {
        $sms = service();
        $m = $sms->send('+4791234567', 'hi');
        $sms->deliveryReport($m['id'], 'delivered', '2026-12-15T10:00:00Z');
        $sms->deliveryReport($m['id'], 'failed', '2026-12-15T10:05:00Z');
        same('failed', $sms->status($m['id'])['status'], 'status');
        same(2, count($sms->status($m['id'])['reports']), 'reports');
    },
    'an older report is stored but does not change the status' => function () {
        $sms = service();
        $m = $sms->send('+4791234567', 'hi');
        $sms->deliveryReport($m['id'], 'failed', '2026-12-15T10:05:00Z');
        $sms->deliveryReport($m['id'], 'delivered', '2026-12-15T10:00:00Z');
        same('failed', $sms->status($m['id'])['status'], 'status');
        same(2, count($sms->status($m['id'])['reports']), 'reports');
    },
    'the latest report is chosen by time, not by time zone notation' => function () {
        $sms = service();
        $m = $sms->send('+4791234567', 'hi');
        $sms->deliveryReport($m['id'], 'delivered', '2026-12-15T10:30:00Z');
        // 11:00+02:00 is 09:00Z, so older.
        $sms->deliveryReport($m['id'], 'expired', '2026-12-15T11:00:00+02:00');
        same('delivered', $sms->status($m['id'])['status'], 'status');
    },
    'on equal times the earlier-stored report wins' => function () {
        $sms = service();
        $m = $sms->send('+4791234567', 'hi');
        $sms->deliveryReport($m['id'], 'delivered', '2026-12-15T10:00:00Z');
        $sms->deliveryReport($m['id'], 'failed', '2026-12-15T10:00:00Z');
        same('delivered', $sms->status($m['id'])['status'], 'status');
    },
    'a duplicate report changes nothing' => function () {
        $sms = service();
        $m = $sms->send('+4791234567', 'hi');
        $sms->deliveryReport($m['id'], 'failed', '2026-12-15T10:05:00Z');
        $sms->deliveryReport($m['id'], 'delivered', '2026-12-15T10:00:00Z');
        $before = $sms->status($m['id']);
        $r = $sms->deliveryReport($m['id'], 'delivered', '2026-12-15T10:00:00Z');
        same($before, $r, 'returned message');
        same($before, $sms->status($m['id']), 'stored message');
    },
    'a report for an unknown message stores nothing' => function () {
        $sms = service();
        same(null, $sms->deliveryReport('99', 'delivered', '2026-12-15T10:00:00Z'), 'result');
        same(null, $sms->status('99'), 'nothing stored');
    },
    'rejects invalid report fields with fixed messages' => function () {
        $sms = service();
        $m = $sms->send('+4791234567', 'hi');
        $cases = [
            ['', 'delivered', '2026-12-15T10:00:00Z', 'messageId is missing or invalid'],
            ['+4791234567', 'delivered', '2026-12-15T10:00:00Z', 'messageId is missing or invalid'],
            [$m['id'], 'accepted', '2026-12-15T10:00:00Z', 'status must be one of delivered, failed, expired'],
            [$m['id'], '', '2026-12-15T10:00:00Z', 'status must be one of delivered, failed, expired'],
            [$m['id'], 'delivered', '', 'reportedAt is missing or not an ISO-8601 timestamp'],
            [$m['id'], 'delivered', 'yesterday', 'reportedAt is missing or not an ISO-8601 timestamp'],
            [$m['id'], 'delivered', '2026-12-15 10:00:00', 'reportedAt is missing or not an ISO-8601 timestamp'],
            [$m['id'], 'delivered', '2026-02-30T10:00:00Z', 'reportedAt is missing or not an ISO-8601 timestamp'],
        ];
        foreach ($cases as [$id, $status, $at, $error]) {
            try {
                $sms->deliveryReport($id, $status, $at);
            } catch (InvalidMessage $e) {
                same($error, $e->getMessage(), 'error');
                foreach ([$id, $status, $at] as $input) {
                    if ($input !== '' && !in_array($input, ['delivered', $m['id']], true)) {
                        check(!str_contains($e->getMessage(), $input), 'error does not echo the input');
                    }
                }
                continue;
            }
            throw new RuntimeException('no error for an invalid report');
        }
        same('accepted', $sms->status($m['id'])['status'], 'status unchanged');
        same(false, array_key_exists('reports', $sms->status($m['id'])), 'nothing stored');
    },
];
