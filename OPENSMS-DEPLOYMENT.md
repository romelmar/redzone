# Redzone OpenSMS.dev payment reminders

Uses https://opensms.dev, not opensms.io or opensms.cloud. Official API: https://opensms.dev/docs/api-reference.

## Setup

1. Create an OpenSMS.dev account and API key, install its Android gateway on your own phone with an SMS SIM, and pair it following https://opensms.dev/docs/getting-started. Keep the gateway online. Carrier charges, multipart SMS segments, SIM restrictions and provider rate limits still apply; this integration does not promise unlimited SMS.
2. Deploy backend and rebuilt frontend. Back up production before `php artisan migrate --force`. Local reminder migrations are already applied; no new migration is needed for switching the active provider. Keep existing migration files and historical TextBee records.
3. Configure backend variables:

```dotenv
OPENSMS_ENABLED=false
OPENSMS_API_KEY=
OPENSMS_DEVICE_ID=
OPENSMS_SCHEDULED_REMINDERS=false
```

API_KEY stays on the backend. DEVICE_ID is optional; if blank, OpenSMS chooses an available gateway on your account. Set ENABLED=true only when ready to send real SMS, then run `php artisan config:clear` and `php artisan config:cache`. Obsolete TEXTBEE settings are unused; remove them from the production environment after switching. Credentials are not transferred between providers automatically.

4. Open SMS reminder from Billing & statements or Subscriptions. Confirm a valid Philippine mobile number, record subscriber opt-in and save the preference. It applies across that subscriber's subscriptions. A changed phone requires fresh confirmation. Disable it when they ask to stop; automatic inbound STOP handling is not included. Accepted messages may still be sent after disabling.
5. Preview and send only to a test subscriber with your own phone number first. There is no SMS sandbox switch in this integration. Acceptance means queued, not delivered. Sent means the gateway reported sending; OpenSMS does not report carrier delivery in the documented status lifecycle. Historical delivered statuses from TextBee remain visible.

## Scheduling and recovery

OPENSMS_SCHEDULED_REMINDERS=true enables a daily 09:00 Asia/Manila job for active subscriptions due that day, with a balance and matching opt-in. Paid, opted-out and invalid-phone accounts are skipped. Month-end due dates follow existing billing rules. Laravel cron must run `php artisan schedule:run` every minute.

```text
php artisan sms:reminders
php artisan sms:reminders --send
php artisan sms:reminders --sync
```

Without options this previews eligibility only, without creating payment links or submitting messages. --send submits real due-date SMS when configured. --sync reads OpenSMS statuses without resending. Automatic status checks run every five minutes for unresolved OpenSMS messages from the last seven days. TextBee IDs are never checked using OpenSMS credentials.

Messages contain the server-calculated balance, subscription and due date. Configured PayMongo links are included and marked [TEST] for sandbox payment links. Preview can create or reuse a local payment-link record but never creates a provider checkout or sends an SMS. Refresh preview after bill/phone/link changes. Long URLs can require multiple SMS segments.

At most one submission per subscription per Philippine calendar day, shared by manual and scheduled sends. A database unique constraint and subscription lock protect local submissions. Requests also carry a stable Idempotency-Key; OpenSMS documents a 24-hour deduplication window for the same key and body. Timeouts, ambiguous failures and interrupted submissions require review, not blind retry. Do not delete records to force resending.

Phone, consent notes and message text are encrypted at rest. Keep APP_KEY stable. Disable Telescope on production/public deployments and protect HTTP debug logs and API responses, which can contain personal details and private payment links. No API key belongs in frontend VITE settings.

The active adapter is OpenSmsClient and config/opensms.php. TextBee's adapter/configuration have been removed. Existing provider metadata and migration history remain intact. No messages are sent by installation, migration or automated tests. Run `php artisan test` and `npm run build`; tests fake provider requests and use in-memory SQLite.
