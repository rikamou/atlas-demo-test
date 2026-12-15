<?php

declare(strict_types=1);

// Benchmark runner: `php bench/run.php`. Each benchmark prints one line:
// BENCH <name> <time per operation> ns/op

require __DIR__ . '/../src/Phone.php';
require __DIR__ . '/../src/Segments.php';
require __DIR__ . '/../src/MessageStore.php';
require __DIR__ . '/../src/Log.php';
require __DIR__ . '/../src/SmsService.php';

use AtlasDemo\MessageStore;
use AtlasDemo\Segments;
use AtlasDemo\SmsService;

/** Runs $fn repeatedly for about $budgetNs and prints the best ns/op over several rounds. */
function bench(string $name, callable $fn, int $rounds = 5, int $budgetNs = 200_000_000): void
{
    // Warm up and calibrate iterations per round.
    $iters = 1;
    while (true) {
        $start = hrtime(true);
        for ($i = 0; $i < $iters; $i++) {
            $fn();
        }
        $elapsed = hrtime(true) - $start;
        if ($elapsed >= $budgetNs / $rounds / 4 || $iters >= 1 << 24) {
            break;
        }
        $iters *= 2;
    }
    $best = PHP_FLOAT_MAX;
    for ($r = 0; $r < $rounds; $r++) {
        $start = hrtime(true);
        for ($i = 0; $i < $iters; $i++) {
            $fn();
        }
        $best = min($best, (hrtime(true) - $start) / $iters);
    }
    printf("BENCH %s %.1f ns/op\n", $name, $best);
}

$inputs = [
    'short_gsm7' => 'Your verification code is 482193. It expires in 10 minutes.',
    'long_gsm7' => str_repeat('Your order #12345 has shipped and will arrive on Monday. ', 7),
    'long_gsm7_extended' => str_repeat('Total: 12€ [promo {SAVE10}] ~ thanks! ', 10),
    'long_ucs2' => str_repeat('Ваш заказ отправлен 📦 ', 9),
];

foreach ($inputs as $label => $text) {
    bench("Segments_count_$label", static fn () => Segments::count($text));
}

if (method_exists(Segments::class, 'split')) {
    foreach ($inputs as $label => $text) {
        bench("Segments_split_$label", static fn () => Segments::split($text));
    }
}

// SmsService::send (validation, segmentation, store, log). The store file is
// reset before each send so every operation does the same work. Only inputs
// that fit in at most 3 segments are used, so the accepted path is measured.
$storeFile = sys_get_temp_dir() . '/atlas-demo-bench-' . getmypid() . '.json';
$sms = new SmsService(new MessageStore($storeFile));
$sendInputs = [
    'short_gsm7' => $inputs['short_gsm7'],
    'long_gsm7' => $inputs['long_gsm7'],
    'long_gsm7_extended' => str_repeat('Total: 12€ [promo {SAVE10}] ~ thanks! ', 8),
    'long_ucs2' => str_repeat('Ваш заказ отправлен 📦 ', 8),
];
foreach ($sendInputs as $label => $text) {
    bench("SmsService_send_$label", static function () use ($sms, $storeFile, $text) {
        @unlink($storeFile);
        $sms->send('+47 912 34 567', $text);
    });
}
@unlink($storeFile);

// SmsService::deliveryReport (validation, newest-report selection, store, log)
// on a message that already has a few reports. The store is reset before each
// report so every operation does the same work.
if (method_exists(SmsService::class, 'deliveryReport')) {
    $seed = $sms->send('+47 912 34 567', $inputs['short_gsm7']);
    $seed['reports'] = [
        ['messageId' => $seed['id'], 'status' => 'expired', 'reportedAt' => '2026-12-15T09:00:00Z'],
        ['messageId' => $seed['id'], 'status' => 'failed', 'reportedAt' => '2026-12-15T09:30:00+01:00'],
        ['messageId' => $seed['id'], 'status' => 'delivered', 'reportedAt' => '2026-12-15T09:45:00.123Z'],
    ];
    $seedJson = json_encode([$seed['id'] => $seed]);
    bench('SmsService_deliveryReport', static function () use ($sms, $storeFile, $seedJson, $seed) {
        file_put_contents($storeFile, $seedJson);
        $sms->deliveryReport($seed['id'], 'delivered', '2026-12-15T10:00:00Z');
    });
    @unlink($storeFile);
}
