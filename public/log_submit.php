<?php

declare(strict_types=1);

use App\Logger\SubmissionLogger;

require __DIR__ . '/../src/autoload.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'status' => 'error',
        'message' => 'Method Not Allowed',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$venueName = sanitiseScalar($_POST['name'] ?? null);
$venueId = sanitiseScalar($_POST['ID'] ?? null);
$ticketIds = sanitiseTickets($_POST['ticket_id'] ?? []);
$payload = sanitisePayload($_POST['data'] ?? null);

$errors = [];

if ($venueName === null) {
    $errors['name'] = 'The venue name is required.';
}

if ($venueId === null) {
    $errors['ID'] = 'The venue ID is required.';
}

if ($ticketIds === []) {
    $errors['ticket_id'] = 'At least one ticket ID must be provided.';
}

if ($errors !== []) {
    http_response_code(422);
    echo json_encode([
        'status' => 'error',
        'message' => 'Validation failed.',
        'errors' => $errors,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$storagePath = __DIR__ . '/../storage/logs/submissions.json';
$logger = new SubmissionLogger($storagePath);

try {
    $record = $logger->logSubmission($venueName, $venueId, $ticketIds, $payload);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to record submission.',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

echo json_encode([
    'status' => 'ok',
    'record' => $record,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

/**
 * @param mixed $value
 */
function sanitiseScalar(mixed $value): ?string
{
    if (is_array($value)) {
        foreach ($value as $item) {
            $candidate = sanitiseScalar($item);
            if ($candidate !== null) {
                return $candidate;
            }
        }

        return null;
    }

    if (!is_scalar($value)) {
        return null;
    }

    $stringValue = trim((string) $value);
    if ($stringValue === '') {
        return null;
    }

    $sanitised = filter_var(
        $stringValue,
        FILTER_UNSAFE_RAW,
        FILTER_FLAG_STRIP_LOW | FILTER_FLAG_STRIP_BACKTICK
    );

    if ($sanitised === false) {
        return null;
    }

    return $sanitised;
}

/**
 * @param mixed $value
 * @return string[]
 */
function sanitiseTickets(mixed $value): array
{
    $values = [];

    $items = is_array($value) ? $value : [$value];

    foreach ($items as $item) {
        if (is_array($item)) {
            $item = reset($item);
        }

        if (!is_scalar($item)) {
            continue;
        }

        $ticket = sanitiseScalar($item);
        if ($ticket !== null) {
            $values[] = $ticket;
        }
    }

    $values = array_values(array_unique($values));

    return $values;
}

/**
 * @param mixed $value
 * @return mixed
 */
function sanitisePayload(mixed $value): mixed
{
    if ($value === null) {
        return null;
    }

    if (is_array($value)) {
        $result = [];

        foreach ($value as $key => $item) {
            $sanitisedValue = sanitisePayload($item);

            if ($sanitisedValue === null || $sanitisedValue === []) {
                continue;
            }

            if (is_string($key)) {
                $sanitisedKey = sanitiseScalar($key);
                $key = $sanitisedKey ?? $key;
            }

            $result[$key] = $sanitisedValue;
        }

        return $result === [] ? null : $result;
    }

    if (!is_scalar($value)) {
        return null;
    }

    return sanitiseScalar($value);
}
