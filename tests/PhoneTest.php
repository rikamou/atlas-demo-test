<?php

declare(strict_types=1);

use AtlasDemo\Phone;

return [
    'normalises spaces and dashes' => fn () => same('+4791234567', Phone::normalize('+47 912-34 567')),
    'turns a leading 00 into +' => fn () => same('+4791234567', Phone::normalize('004791234567')),
    'rejects numbers without a country code' => fn () => same(null, Phone::normalize('91234567')),
    'rejects letters' => fn () => same(null, Phone::normalize('+47ABC')),
];
