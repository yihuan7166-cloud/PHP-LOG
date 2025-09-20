# PHP Submission Logger

This project exposes a simple HTTP endpoint for recording venue submission data.

## Endpoint

- **URL:** `public/log_submit.php`
- **Method:** `POST`
- **Parameters:**
  - `name` – Venue name (string or array where the first value is used).
  - `ID` – Venue identifier (string or array where the first value is used).
  - `ticket_id` – Ticket numbers (string or array of strings).
  - `data` – Optional additional payload (string or array).

All parameters are validated and sanitised before being persisted to `storage/logs/submissions.json`.

## Storage

Submissions are appended to the JSON file with the following fields:

- `submission_date`
- `submission_time`
- `venue_name`
- `venue_id`
- `ticket_ids`
- `data` (when present)

`DateTimeImmutable` is used to generate the submission timestamp.
