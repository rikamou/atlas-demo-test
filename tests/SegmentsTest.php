<?php

declare(strict_types=1);

use AtlasDemo\Segments;

return [
    'short GSM-7 text is one segment' => fn () => same(1, Segments::count('Your code is 4821')),
    '161 GSM-7 characters need two segments' => fn () => same(2, Segments::count(str_repeat('a', 161))),
    'emoji switches to UCS-2' => fn () => same('UCS-2', Segments::encoding('Hi 👋')),
    '71 UCS-2 characters need two segments' => fn () => same(2, Segments::count(str_repeat('ж', 71))),
    'the euro sign counts twice in GSM-7' => fn () => same(2, Segments::count(str_repeat('€', 81))),
    'split keeps a short message in one part' => fn () => same(['Your code is 4821'], Segments::split('Your code is 4821')),
    'split of empty text is one empty part' => fn () => same([''], Segments::split('')),
    'split keeps 160 GSM-7 characters in one part' => fn () => same(1, count(Segments::split(str_repeat('a', 160)))),
    'split of 161 GSM-7 characters gives 153 + 8' => function () {
        $parts = Segments::split(str_repeat('a', 161));
        same([str_repeat('a', 153), str_repeat('a', 8)], $parts);
        same(Segments::count(str_repeat('a', 161)), count($parts));
    },
    'joining the parts gives back the original text' => function () {
        foreach ([
            str_repeat('Hello {world} ~ ', 40),
            str_repeat('€', 200),
            str_repeat('Привет 👋 ', 30),
            'short',
        ] as $text) {
            same($text, implode('', Segments::split($text)));
            same(Segments::count($text), count(Segments::split($text)));
        }
    },
    'an extended character at a part boundary is not split' => function () {
        $text = str_repeat('a', 152) . '€' . str_repeat('a', 10);
        $parts = Segments::split($text);
        same([str_repeat('a', 152), '€' . str_repeat('a', 10)], $parts);
        same(count($parts), Segments::count($text));
    },
    'count agrees with split when extended characters push into an extra part' => function () {
        // 306 units: ceil(306/153) would be 2, but no '€' may straddle a
        // boundary, so the parts are 152 'a' | 76 '€' | 1 '€'.
        $text = str_repeat('a', 152) . str_repeat('€', 77);
        same(3, count(Segments::split($text)));
        same(3, Segments::count($text));
        same($text, implode('', Segments::split($text)));
    },
    'UCS-2 splits at 67 characters' => function () {
        same([str_repeat('ж', 70)], Segments::split(str_repeat('ж', 70)));
        $parts = Segments::split(str_repeat('ж', 71));
        same([str_repeat('ж', 67), str_repeat('ж', 4)], $parts);
        same(2, Segments::count(str_repeat('ж', 71)));
    },
];
