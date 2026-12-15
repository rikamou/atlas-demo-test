<?php

declare(strict_types=1);

require __DIR__ . '/../src/Phone.php';
require __DIR__ . '/../src/Segments.php';
require __DIR__ . '/../src/MessageStore.php';
require __DIR__ . '/../src/Log.php';
require __DIR__ . '/../src/SmsService.php';

use AtlasDemo\InvalidMessage;
use AtlasDemo\MessageStore;
use AtlasDemo\SmsService;
use AtlasDemo\TooManySegments;

function respond(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body);
}

$store = new MessageStore(getenv('SMS_STORE') ?: sys_get_temp_dir() . '/atlas-demo-messages.json');
$sms = new SmsService($store);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($method === 'POST' && $path === '/messages') {
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) {
        respond(400, ['error' => 'the body must be JSON']);
        return;
    }
    try {
        $m = $sms->send((string) ($in['to'] ?? ''), (string) ($in['text'] ?? ''), (string) ($in['from'] ?? 'ATLAS'));
        respond(202, ['id' => $m['id'], 'status' => $m['status'], 'segments' => $m['segments'], 'encoding' => $m['encoding'], 'parts' => $m['parts']]);
    } catch (InvalidMessage $e) {
        respond(422, ['error' => $e->getMessage()]);
    } catch (TooManySegments $e) {
        respond(413, ['error' => 'too_many_segments', 'segments' => $e->segments, 'max' => $e->max]);
    }
    return;
}

if ($method === 'POST' && $path === '/delivery-reports') {
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) {
        respond(400, ['error' => 'the body must be JSON']);
        return;
    }
    // Only messageId, status and reportedAt are read; other fields (such as to or text) are ignored.
    $field = static fn (string $name): string => is_int($in[$name] ?? null) || is_string($in[$name] ?? null) ? (string) $in[$name] : '';
    try {
        $msg = $sms->deliveryReport($field('messageId'), $field('status'), $field('reportedAt'));
    } catch (InvalidMessage $e) {
        respond(422, ['error' => $e->getMessage()]);
        return;
    }
    if ($msg === null) {
        respond(404, ['error' => 'message not found']);
        return;
    }
    respond(202, ['id' => $msg['id'], 'status' => $msg['status']]);
    return;
}

if ($method === 'GET' && preg_match('#^/messages/([0-9]+)$#', $path, $m)) {
    $msg = $sms->status($m[1]);
    if ($msg === null) {
        respond(404, ['error' => 'message not found']);
        return;
    }
    respond(200, ['id' => $msg['id'], 'to' => $msg['to'], 'status' => $msg['status'], 'segments' => $msg['segments'], 'reports' => $msg['reports'] ?? []]);
    return;
}

if ($method === 'GET' && $path === '/health') {
    respond(200, ['status' => 'ok']);
    return;
}

respond(404, ['error' => 'not found']);
