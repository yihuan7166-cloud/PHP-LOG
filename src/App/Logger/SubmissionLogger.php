<?php

declare(strict_types=1);

namespace App\Logger;

use DateTimeImmutable;
use DateTimeInterface;
use JsonException;

class SubmissionLogger
{
    private string $storageFile;

    public function __construct(string $storageFile)
    {
        $this->storageFile = $storageFile;
        $directory = dirname($this->storageFile);

        if (!is_dir($directory)) {
            if (!mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new \RuntimeException(sprintf('Unable to create directory: %s', $directory));
            }
        }
    }

    /**
     * @param string   $venueName  Venue name provided by the client.
     * @param string   $venueId    Venue identifier provided by the client.
     * @param string[] $ticketIds  Sanitised ticket identifiers.
     * @param mixed    $payload    Additional payload as provided by the client.
     *
     * @return array<string, mixed>
     */
    public function logSubmission(string $venueName, string $venueId, array $ticketIds, mixed $payload = null): array
    {
        $timestamp = new DateTimeImmutable('now');

        $record = [
            'submission_date' => $timestamp->format('Y-m-d'),
            'submission_time' => $timestamp->format(DateTimeInterface::ATOM),
            'venue_name' => $venueName,
            'venue_id' => $venueId,
            'ticket_ids' => array_values($ticketIds),
        ];

        if ($payload !== null) {
            $record['data'] = $payload;
        }

        $this->appendRecord($record);

        return $record;
    }

    /**
     * @param array<string, mixed> $record
     */
    private function appendRecord(array $record): void
    {
        $handle = fopen($this->storageFile, 'c+');
        if ($handle === false) {
            throw new \RuntimeException(sprintf('Unable to open storage file: %s', $this->storageFile));
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Unable to acquire file lock.');
            }

            if (rewind($handle) === false) {
                throw new \RuntimeException('Failed to rewind storage file for reading.');
            }

            $existingData = stream_get_contents($handle);
            if ($existingData === false) {
                throw new \RuntimeException('Failed to read from storage file.');
            }

            $records = [];
            if ($existingData !== '') {
                $records = $this->decodeRecords($existingData);
            }

            $records[] = $record;

            $this->writeRecords($handle, $records);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function decodeRecords(string $json): array
    {
        try {
            $records = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new \RuntimeException('Failed to decode existing log file: ' . $exception->getMessage(), 0, $exception);
        }

        if (!is_array($records)) {
            throw new \RuntimeException('Log file format is invalid.');
        }

        return $records;
    }

    /**
     * @param resource               $handle
     * @param array<int, array<string, mixed>> $records
     */
    private function writeRecords($handle, array $records): void
    {
        $json = json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException('Failed to encode records as JSON.');
        }

        if (ftruncate($handle, 0) === false) {
            throw new \RuntimeException('Failed to truncate storage file.');
        }

        if (rewind($handle) === false) {
            throw new \RuntimeException('Failed to rewind storage file.');
        }

        $bytesWritten = fwrite($handle, $json);
        if ($bytesWritten === false || $bytesWritten < strlen($json)) {
            throw new \RuntimeException('Failed to write complete record to storage file.');
        }

        fflush($handle);
    }
}
