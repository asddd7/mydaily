# MyDaily

MyDaily now runs on Laravel 13 and continues to use the existing MySQL database
and application tables. The Laravel front controller is in `public/index.php`.
All active user-facing templates, shared navigation, and reusable UI fragments
are Blade files under `resources/views`.

## Local setup

1. Use PHP 8.3 or newer with `pdo_mysql`, `mysqli`, and `gd` enabled.
2. Install Node.js and npm, then run `npm install`.
3. Run `composer install`.
4. Copy `.env.example` to `.env`, then set the database connection values for
   the existing `daily` database.
5. Run `php artisan key:generate`.
6. For local development, run `npm run dev` in one terminal and start the
   application with `php artisan serve` in another. For a production build,
   run `npm run build` before serving the application.

The Laravel bootstrap connects to the existing `daily` database; it does not
create, migrate, or delete application tables. Keep a database backup before
future schema changes. Vite compiles frontend assets from `resources/` into
`public/build/`; the favicon and other static files remain in `public/`. The
root Apache rewrite also supports a Laragon document root at the project
directory. Existing accounts and application data remain in place, but users
must sign in again because Laravel uses its own session format.

Initial table migrations are available under `database/migrations` for setting
up a **new, empty database**. They describe the current `daily` schema. Do not
run `php artisan migrate` against an existing `daily` database: its tables
already exist and these initial migrations are not a baseline/import operation.

The authentication, dashboard attendance, tasks (including recurring tasks,
subtasks, Excel import, and daily to-do checklists), finance, notes, profile,
file manager, calendar marks, clock settings, and admin database-structure
screens use Laravel routes, Blade views, validation, sessions and database
queries. Tasks and daily to-dos share the Tugas page while remaining in their
existing database tables; combining their interface does not migrate or alter
stored records.

Daily to-do checklists are stored separately for each user and date. The
Daily To-do tab lets users select dates in the current Monday-to-Sunday week.
To add the table on an existing deployment, back up the database and run:

```sh
php artisan migrate --path=database/migrations/2026_11_10_000001_create_daily_todos_table.php
```

## Receipt scanning

The finance page uses Tesseract.js to read receipt images in the user's
browser. No Tesseract executable or OCR PHP extension is required on the web
server. Receipt scans accept JPEG, PNG, and WebP images up to 10 MB. The image
is processed locally and is not uploaded to Laravel; Tesseract.js downloads
its worker, OCR core, and Indonesian/English language data from jsDelivr on
first use and caches language data in the browser. The browser needs internet
access for the initial download.

OCR only fills suggestions in the transaction form. Users must review the
fields and submit the form to save a transaction.

Money transactions can optionally include item names and prices. The browser
calculates the grand total, and the server recalculates it before saving the
transaction and its item details. Apply the new item-table migration when
deploying this change:

```sh
php artisan migrate --path=database/migrations/2026_10_14_000001_create_money_plan_items_table.php
```

Task images require this additive migration:

```sh
php artisan migrate --path=database/migrations/2026_10_16_000001_add_image_to_tugas_table.php
```

## Push notifications

Push reminders use Firebase Cloud Messaging (FCM) and require the deployed site
to use HTTPS. In Firebase Console, create a Web App, enable Cloud Messaging,
copy its Web App configuration to the `FIREBASE_*` settings in `.env`, and
create a Web Push certificate key pair. Set the certificate's public key as
`FIREBASE_VAPID_KEY`.

For server sending, create a service-account key with permission to send FCM
messages. Keep its JSON private: base64-encode the file and set the result as
`FIREBASE_SERVICE_ACCOUNT_BASE64` in the hosting environment. Do not commit the
JSON key or share it in chat. On Windows PowerShell, encode a local key file
with:

```powershell
[Convert]::ToBase64String([IO.File]::ReadAllBytes("firebase-service-account.json"))
```

Set `FIREBASE_PROJECT_ID` to the Firebase project ID and set `PUSH_CRON_SECRET`
to a unique random value of at least 32 characters. Generate a value with:

```sh
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

After changing environment values, clear Laravel's cached configuration if
your deployment uses it. Apply the push tables and build frontend assets when
deploying:

```sh
php artisan migrate --path=database/migrations/2026_10_19_000001_create_push_notification_tables.php
php artisan migrate --path=database/migrations/2026_10_21_000001_add_reminders_to_tugas_table.php
npm run build
```

Users can opt in to device notifications from the bell menu after signing in.
The app sends due-date reminders at 08:00 Asia/Jakarta and user-scheduled task
reminders at their selected date and time, only for unfinished main tasks.
InfinityFree free hosting does not provide a reliable scheduled PHP process
and blocks PHP requests to Cloudflare Workers. For scheduled task reminders
there is an optional Cloudflare Worker under `cloudflare/push-worker/`; the
website can remain on InfinityFree. Laravel returns a short-lived signed sync
ticket and the authenticated browser sends the current reminders and FCM tokens
directly to the Worker. The Worker uses D1 for that snapshot and sends due
pushes from its Cron Trigger. Its D1 delivery rows are the source of delivery
state; the MySQL `tugas.reminder_sent_at` field is not updated by the Worker.

To deploy the Worker:

1. Create a D1 database named `mydaily-reminders` and run
   `cloudflare/push-worker/schema.sql` in the D1 SQL console.
2. Deploy `cloudflare/push-worker/src/index.js` as the Worker entrypoint.
3. Add a D1 binding named `DB` pointing to `mydaily-reminders`.
4. Add a Cron Trigger with `* * * * *` (once per minute).
5. Add Worker secrets `FIREBASE_SERVICE_ACCOUNT_JSON` (the raw Firebase
   service-account JSON) and `SYNC_SECRET` (a random secret of at least 32
   characters). Add the Worker variable `FIREBASE_PROJECT_ID`.
6. Set `CLOUDFLARE_PUSH_WORKER_URL` to the Worker `workers.dev` URL and
   `CLOUDFLARE_PUSH_SYNC_SECRET` to the same value as `SYNC_SECRET` in the
   Laravel environment. Do not expose either secret in frontend code.
7. After deploying those Laravel settings and the latest frontend build, open
   MyDaily while signed in and activate push on each device. The authenticated
   browser synchronizes existing reminders and registered FCM tokens on page
   load. New or edited reminders synchronize after the task form returns to
   the app. The short-lived ticket is scoped to the signed-in user and is
   signed by the shared secret; never expose that secret in frontend code.

The Worker checks due reminders once per minute. Its D1 table
`task_reminder_deliveries` records successful device sends, and
`task_reminders.completed_at` indicates that all registered devices and the
linked Telegram chat were handled.
InfinityFree's cron feature and its browser security challenge make a third-
party cron call to the Laravel endpoint unreliable. On another host, the
Laravel endpoint `/notifications/cron/due-tasks` still accepts POST requests
with `Authorization: Bearer <PUSH_CRON_SECRET>`.

The same Worker can receive Telegram updates at `/telegram/webhook` and queue
them in D1, so it does not need to call InfinityFree. Re-run
`cloudflare/push-worker/schema.sql` in the existing D1 database to add the
Telegram queue table; the SQL is safe to run alongside the existing push
tables. Apply the additive Worker migration for Telegram push delivery:

```sh
npx wrangler d1 migrations apply mydaily-reminders --remote --config cloudflare/push-worker/wrangler.toml
```

Worker migration `0004_telegram_media_uploads.sql` adds file metadata to the
pending update queue. The Wrangler migration command above applies it to an
existing D1 database.

The Worker sends task reminders and a daily task/to-do summary to linked
Telegram chats from its Cron Trigger, even when MyDaily is closed. Open MyDaily
after changing tasks or linking Telegram so the signed browser snapshot can
refresh in D1. Incoming Telegram POST updates still wait in the existing queue
until MyDaily is opened and processes them. Add Worker secrets
`TELEGRAM_BOT_TOKEN` (the active bot token) and
`TELEGRAM_WEBHOOK_SECRET` (the same value as Laravel's setting), then deploy
the updated Worker. Keep the existing `SYNC_SECRET` unchanged; Laravel uses it
to sign short-lived, per-user browser tickets.
MySQL remains the source of truth. D1 stores the current reminder snapshot,
delivery markers, and temporary Telegram queue entries.

The same Worker also serves `GET /games/arknights` for the Game page. It calls
the public Arknights global news API, parses active event durations, caches the
response in D1 for 15 minutes, and returns the last cache if the API is
temporarily unavailable. The browser reads this endpoint directly from the
Worker, so InfinityFree does not need to make an outbound API request. Apply
the additive `0005_arknights_news_cache.sql` migration before using this route.

Build the latest frontend assets with `npm run build`, then upload the changed
Laravel files and the complete `public/build` directory to InfinityFree.

Register the webhook from a local project copy whose `.env` has the active bot
token and matching webhook secret:

```sh
php artisan config:clear
php artisan telegram:webhook-register https://<worker-host>/telegram/webhook
php artisan telegram:webhook-info
```

While a user is signed in, MyDaily checks that user's Telegram queue on page
load and when the page regains focus. Laravel processes only updates for that
user's linked chat (or active pairing code), then the Worker sends the reply
back to Telegram. Messages stay queued for up to seven days, but they are not
processed while MyDaily is closed; open MyDaily and sign in to process them.
Pairing codes still expire after 10 minutes, so open MyDaily while the code is
valid to complete a new link.

Push delivery also requires each user to grant browser permission on each
device. iPhone users need iOS 16.4 or newer and must add the site to the Home
Screen before enabling web notifications.

Sessions expire after 15 minutes without a request, and the browser session
cookie expires when the browser is closed. Apply the remember-token activity
migration so the “Ingat saya” option follows the same 15-minute idle timeout:

```sh
php artisan migrate --path=database/migrations/2026_10_17_000001_add_last_used_at_to_remember_tokens.php
```

The old daily-quest toggle endpoint has no corresponding tables in the active
database (`daily_quest` and `achievements` are absent), so it is not exposed as
a working Laravel feature without its intended schema.

## WhatsApp bot

The WhatsApp Cloud API integration supports text commands for listing,
creating, editing, completing, and deleting the signed-in user's tasks and
daily to-dos. Account linking uses a one-time code that expires after 10
minutes. Deletion commands require the explicit `KONFIRMASI` suffix. The bot
does not migrate or replace task or to-do records; it adds separate tables for
linked phone numbers and webhook message deduplication.

On an existing database, back up the database and apply the additive
migrations. The daily-to-do migration is needed if it has not already been
applied:

```sh
php artisan migrate --path=database/migrations/2026_11_10_000001_create_daily_todos_table.php
php artisan migrate --path=database/migrations/2026_11_13_000001_create_whatsapp_bot_tables.php
```

In the Meta developer dashboard, configure a WhatsApp Cloud API phone number
and a webhook callback to `https://your-domain.example/webhooks/whatsapp`.
Subscribe the webhook to the `messages` field. Set these server-side environment
variables; never commit or share the access token or app secret:

```dotenv
WHATSAPP_ACCESS_TOKEN=
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_APP_SECRET=
WHATSAPP_VERIFY_TOKEN=
WHATSAPP_GRAPH_API_VERSION=
```

Use the Graph API version currently supported by the Meta app. Configure the
same random `WHATSAPP_VERIFY_TOKEN` in Meta and the Laravel environment. The
webhook verification challenge is checked against that token, and each POST
request is authenticated with Meta's `X-Hub-Signature-256` HMAC before it is
processed. The callback must be reachable over HTTPS. The hosting environment
must also allow outbound HTTPS to `graph.facebook.com` for bot replies; verify
this capability with the host because outbound connectivity can vary.

After deployment, sign in to MyDaily, open **WhatsApp Bot**, generate a code,
and send `TAUTKAN <kode>` to the bot number. Then use `BANTUAN` for available
commands. Task completion reuses MyDaily's recurring-task behavior.

## Telegram bot

The Telegram bot accepts dedicated slash commands for daily to-dos, including
recurring schedules. It only accepts private chats, links through a one-time
code, and deduplicates Telegram updates before processing them. Existing task
commands remain available.

Create a bot with Telegram's `@BotFather`, then configure these environment
values on the server. Keep the bot token and webhook secret private. The secret
must contain only letters, numbers, underscores, or hyphens:

```dotenv
TELEGRAM_BOT_TOKEN=
TELEGRAM_BOT_USERNAME=
TELEGRAM_WEBHOOK_SECRET=
```

Apply the Telegram schema migrations and deploy the application over HTTPS.
The first migration creates the tables if it has not already run; the second
adds retry-safe reply data to an existing installation. The third adds the
temporary state used by interactive finance commands:

```sh
php artisan migrate --path=database/migrations/2026_12_08_000001_create_telegram_bot_tables.php
php artisan migrate --path=database/migrations/2026_12_08_000002_add_reply_data_to_telegram_inbound_updates.php
php artisan migrate --path=database/migrations/2026_12_12_000001_create_telegram_command_sessions_table.php
```

Configure the Cloudflare Worker as described above, then register its webhook
URL from a local project copy with the bot token and webhook secret in `.env`:

```sh
php artisan telegram:webhook-register https://<worker-host>/telegram/webhook
php artisan telegram:webhook-info
```

Webhook registration also publishes the command menu in Telegram. To-do
commands include `/todo [YYYY-MM-DD]`, `/todo_add <judul>`,
`/todo_add_date YYYY-MM-DD <judul>`, `/todo_done <id>`, `/todo_undo <id>`,
`/todo_edit <id> [satu|semua] <judul>`,
`/todo_repeat <id> <none|daily|weekly|monthly|yearly|days:senin,rabu>`, and
`/todo_delete <id> [satu|semua] KONFIRMASI`. Use `/help` in Telegram for the
full command guide. Editing or deleting a recurring series supports `semua`;
`satu` affects only the selected occurrence.

Task commands include `/tasks`, `/task_add <judul>` (deadline today),
`/task_add_date YYYY-MM-DD <judul>`, `/task_add_no_deadline <judul>`,
`/task_edit <id> <judul>`, `/task_deadline <id> YYYY-MM-DD|hapus`,
`/task_repeat <id> <none|daily|weekly|monthly|yearly>`, `/task_done <id>`, `/task_undo <id>`, and
`/task_delete <id> KONFIRMASI` (also removes subtasks).

Finance commands include `/money_summary [YYYY-MM]`,
`/money_history [YYYY-MM]`,
`/money_add` opens buttons to choose income/expense and cash/online, then asks
for the amount and category, and offers an optional payment receipt photo.
The full form
`/money_add <income|expense> <cash|online> <jumlah> [YYYY-MM-DD] <kategori> [| catatan]`
is still supported. Other commands include `/money_delete <id> KONFIRMASI` and
`/money_limit <cash|online> <jumlah>`. Transaction amounts use digits with an
optional decimal point, such as `25000` or `25000.50`.

Send `/upload` to see the file upload guide, then send a supported photo,
video, or document in the private bot chat. Files are saved to the linked
account's root in File Manager; supported types follow File Manager's allowlist
and Telegram's hosted Bot API download limit is 20 MB per file.

Then open the same page as a user, create a link code, and send
`/start <kode>` to the bot. When `TELEGRAM_BOT_USERNAME` is set, the page also
provides a direct link that starts the bot with the code. Telegram sends
updates to the Worker; the authenticated browser transfers eligible updates to
Laravel, and the Worker sends replies through Telegram's API. This avoids
InfinityFree's outbound-connection and JavaScript-challenge restrictions.
