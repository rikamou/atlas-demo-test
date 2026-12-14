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
];
