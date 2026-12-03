# Vexo

## Overview

Vexo is an in-development Laravel backend for phone-number-based messaging. It provides registration and login, Sanctum bearer-token authentication, conversation and message operations, and an initial private-channel broadcasting path. The repository also contains a minimal Blade chat view and Cashier/Stripe schema and configuration, but does not implement a billing workflow.

## Project Status

Vexo is a prototype and is **not production-ready**. Core account and chat endpoints exist, and message creation is now validated and participant-checked, message deletion works, conversation routes are restricted to the actions the controller implements, and the broadcast path is queued with Reverb as the default broadcaster. Phone OTP verification was removed (it was never real) and is a roadmap item requiring an SMS provider. Review the limitations below before exposing the API to users.

### Implemented

- Phone-based registration and login with Egyptian mobile-number normalization.
- Sanctum personal access tokens and authenticated API routes.
- Conversation listing (paginated), participant-scoped retrieval/deletion, message status lifecycle (`send` → `received` → `seen`), and validated, participant-checked message creation/update/deletion.
- A private broadcast event for newly sent messages, dispatched after commit and queued via `ShouldBroadcast`, with channel authorization and Reverb as the default broadcaster.
- Login, registration, and send-message rate limits.

### Partial or not implemented

- Phone OTP verification is not implemented: the previous fake OTP flow (generated and returned in the response, never stored, sent, or verified) was removed. Real verification is a roadmap item requiring an SMS provider.
- Cashier tables and configuration are present, but no application billing flow is implemented.
- The chat view uses the authenticated user's ID, but the client still reads its bearer token from browser `localStorage` (prototype-only; see the note in `resources/js/echo.js`).

## Features

- Public registration and login using phone numbers and passwords.
- Authentication via Sanctum personal access tokens.
- Conversation listing (paginated) and participant-restricted conversation access, with a paginated per-conversation message endpoint.
- Validated message sending with participant authorization and duplicate-conversation protection, sender-only message update/deletion, and the `send`/`received`/`seen` status lifecycle.
- A private `chat.{receiver_id}` channel and `message.sent` broadcast event, dispatched after commit through the queue.
- A minimal authenticated `/api/v1/chat` Blade view.

## Technology Stack

- PHP `^8.3` (the project has been run with PHP 8.5).
- Laravel `^13.17` (installed version verified as 13.32.0).
- Laravel Sanctum `^4.0` for personal access tokens.
- Laravel Reverb `^1.11` and Laravel Echo/Pusher JS packages for the configured broadcast path. Reverb is the default broadcaster (`.env.example` sets `BROADCAST_CONNECTION=reverb`); a queue worker must be running for delivery (`php artisan queue:work`).
- Laravel Cashier `^16.8` for Stripe-related schema/configuration only.
- Pest `^5.2` with PHPUnit. The test suite runs on SQLite in-memory (`phpunit.xml`); no MySQL server is needed to run the tests.

## Architecture Overview

The application follows Laravel's standard HTTP structure:

- `routes/api.php` defines `/api/v1` endpoints and groups protected operations behind `auth:sanctum`.
- Authentication controllers use Form Requests and `PhoneNormalizeService`.
- `ConversationController` and `MessageController` implement chat operations using Eloquent models.
- `ConversationResource` and `MessageResource` shape conversation and message responses; conversation responses show the *other* party's name and phone.
- Policies express participant/owner checks for conversations and messages.
- `MessageSent` broadcasts through the queue to a private receiver channel. The dead `SendMessage` listener was removed.
- `routes/web.php` serves Laravel's welcome page at `/`; the application also registers Laravel's `/up` health route.

## Database Design

The migrations define these principal tables:

| Table | Purpose and relevant fields |
| --- | --- |
| `users` | String primary key (UUID values are created at registration), nullable `name`, unique `phone`, password, remember token, timestamps. |
| `conversations` | Auto-incrementing ID, `sender_id` and `receiver_id` foreign keys to users, timestamps. Deleting either user cascades to the conversation. A unique index on (`sender_id`, `receiver_id`) prevents exact duplicate pairs; the application also checks both directions before creating a conversation. |
| `messages` | Auto-incrementing ID, sender/receiver user foreign keys, conversation foreign key, text body, status enum (`send`, `received`, `seen`, default `send`), timestamps. Parent deletion cascades. Status lifecycle: `send` → `received` (when the receiver opens the conversation list) → `seen` (when the receiver opens the conversation). |
| `personal_access_tokens` | Sanctum token records with UUID morph columns, token hash, abilities, last-used and optional expiry metadata. |
| `subscriptions`, `subscription_items` | Cashier/Stripe subscription metadata. No application subscription workflow is connected. |
| `jobs`, `job_batches`, `failed_jobs`, `cache`, `sessions`, `password_reset_tokens` | Laravel infrastructure tables. |

`User` has many conversations through `sender()` and `receiver()`, and messages through `senderMessages()` and `receiverMessages()`. `Conversation` belongs to a sender and receiver and has many messages. `Message` belongs to its sender, receiver, and conversation. There is no separate participant table. Duplicate conversations between the same two users are prevented by `Conversation::findOrCreateBetween()` (checks both directions) plus a unique index on (`sender_id`, `receiver_id`).

## Authentication

Registration and login are public. Login validates the normalized phone against the users table and checks the password through Laravel authentication. A successful login deletes the user's existing personal access tokens before creating a token named `auth_personal`; logging in therefore invalidates tokens from other sessions/devices. Protected API routes require `Authorization: Bearer <token>` through `auth:sanctum`. Logout deletes the current access token.

Phone normalization removes non-digits, prefixes local numbers beginning with `0` with `+2`, and prefixes numbers beginning with `20` with `+`. Registration and login then validate the `+20` mobile-number pattern for prefixes `10`, `11`, `12`, or `15`.

## Authorization and User Ownership

- Conversation listing queries conversations where the authenticated user is either sender or receiver.
- Conversation retrieval and deletion are scoped to either conversation participant; the policy methods also allow either participant.
- Opening a conversation changes messages addressed to the current user to `seen`. Listing conversations changes messages addressed to the current user from `send` to `received`.
- Message update and deletion look the message up by ID and authorize through the policy (sender-only); a non-author receives `403`, a missing message `404`.
- Message creation validates its inputs with a Form Request, verifies that a supplied `conversation_id` belongs to the authenticated user, derives the receiver from the conversation's participants (never from caller input alone), and reuses the existing conversation for a pair instead of creating duplicates. Creation and the broadcast run inside/after a database transaction.
- The `UserPolicy` is defined but is not used by the current API controllers.

## API Documentation

All application API routes are under `/api/v1`, except Laravel's broadcast authorization endpoint at `/api/broadcasting/auth`. Responses are JSON for API requests, except `/api/v1/chat`, which returns an HTML view. Validation errors use Laravel's standard response format rather than a project-specific error envelope.

### Web and Health Routes

- `GET /` renders Laravel's default welcome view.
- `GET /up` is Laravel's configured health endpoint.

### API Endpoints

| Method | URL | Authentication | Behavior |
| --- | --- | --- | --- |
| `POST` | `/api/v1/register` | None; 10 requests/minute | Validate and create an account. |
| `POST` | `/api/v1/login` | None; 5 requests/minute | Authenticate by phone/password and return a bearer token. |
| `POST` | `/api/v1/logout` | Sanctum | Delete the current token. |
| `GET` | `/api/v1/conversation` | Sanctum | List conversations involving the authenticated user (paginated, 15 per page). |
| `GET` | `/api/v1/conversation/{conversation}` | Sanctum | Return a participant's conversation and mark messages addressed to them as seen. |
| `GET` | `/api/v1/conversation/{conversation}/messages` | Sanctum | List the conversation's messages (paginated, 50 per page, newest first). |
| `DELETE` | `/api/v1/conversation/{conversation}` | Sanctum | Delete a participant's conversation and its cascading messages. |
| `POST` | `/api/v1/send-message` | Sanctum; 100 requests/minute | Validate and create a message in the supplied conversation, or find/create the conversation for the receiver. |
| `PUT` | `/api/v1/update-message/{id}` | Sanctum; 100 requests/minute | Update a message authored by the current user. |
| `DELETE` | `/api/v1/delete-message/{id}` | Sanctum; 100 requests/minute | Delete a message authored by the current user. |
| `GET` | `/api/v1/chat` | Sanctum | Render the minimal chat Blade view. |
| `GET\|POST\|HEAD` | `/api/broadcasting/auth` | Sanctum | Laravel's broadcast authorization endpoint for private channels. Echo uses `POST`. |

`Route::apiResource('/conversation', ...)` is restricted to `only(['index', 'show', 'destroy'])`; there is no `POST /api/v1/conversation` or `PUT|PATCH /api/v1/conversation/{conversation}` route. Phone OTP verification was removed: there is no `/api/v1/send-otp` endpoint; see the roadmap note in Future Improvements.

### Endpoint Details and Examples

#### `POST /api/v1/register`

Request body:

```json
{
  "name": "Ahmed",
  "phone": "01012345678",
  "password": "password123"
}
```

`name` is optional, a string up to 50 characters. `phone` is required, normalized, unique, and must match the configured Egyptian mobile pattern. `password` is required and 8-20 characters. On success the endpoint returns `201` with `message` and `user`. Duplicate normalized phone values fail the Form Request's `unique` validation with `422`. Registration is limited to 10 requests per minute.

#### `POST /api/v1/login`

Request body:

```json
{
  "phone": "01012345678",
  "password": "password123"
}
```

On success, `200` returns `access_token`, `token_type` (`Bearer`), and `user`. Invalid request fields return `422`. A valid registered phone with a wrong password, or an unknown phone, returns `401`. The route is limited to 5 requests per minute.

#### `POST /api/v1/logout`

Requires a Sanctum bearer token. Success is `200`:

```json
{
  "message": "success logout"
}
```

An unauthenticated request is rejected with `401`.

#### `GET /api/v1/conversation`

Requires Sanctum authentication. Success returns a Laravel resource collection under the `data` key, paginated at 15 conversations per page. Each item includes `conversation`, `sender_id`, `receiver_id`, `conversation_name`, `other_party`, `receiver_number`, `messages_count`, and `latest_message`. `conversation_name` and `receiver_number` always describe the *other* party, including when the authenticated user is the receiver. Conversations are ordered newest first. Listing also marks messages addressed to the authenticated user from `send` to `received`.

#### `GET /api/v1/conversation/{conversation}`

Requires Sanctum authentication and participation in the conversation. Success returns one conversation resource under the `data` key with the fields above. Messages in that conversation whose `receiver_id` is the authenticated user and whose status is `send` or `received` are updated to `seen`. Nonexistent or non-participant conversations return `404` due to the participant-scoped lookup.

#### `GET /api/v1/conversation/{conversation}/messages`

Requires Sanctum authentication and participation in the conversation. Success returns the conversation's messages as a paginated `MessageResource` collection (50 per page, newest first), with `meta` pagination data. Each message includes `id`, `sender_id`, `receiver_id`, `conversation_id`, `message`, `status`, and timestamps. A non-participant or nonexistent conversation returns `404`.

#### `DELETE /api/v1/conversation/{conversation}`

Requires Sanctum authentication and participation. Success returns `200` with `{"message":"success deleted"}`. A conversation and its messages are removed via database cascade. A non-participant or nonexistent ID returns `404`.

#### `POST /api/v1/send-message`

Requires Sanctum authentication; limited to 100 requests per minute. Inputs are validated by the `StoreMessage` Form Request: `receiver_phone` is required, normalized, and must belong to a registered user; `message` is required, a string of 1-500 characters; `conversation_id` is optional and must reference an existing conversation. The response on the successful path is `201` with `message` (`message sent successfully`) and `data` (the created message resource). A `MessageSent` event is dispatched after the transaction commits.

Example request for a new conversation (the receiver phone must already exist exactly as stored):

```json
{
  "receiver_phone": "+201003334444",
  "message": "Hello"
}
```

The successful response has this shape; IDs and timestamps depend on the inserted records:

```json
{
  "message": "message sent successfully",
  "data": {
    "id": 1,
    "sender_id": "<authenticated-user-id>",
    "receiver_id": "<receiver-user-id>",
    "conversation_id": 1,
    "message": "Hello",
    "status": "send",
    "created_at": "<timestamp>",
    "updated_at": "<timestamp>"
  }
}
```

When `conversation_id` is supplied, the caller must be a participant of that conversation (otherwise `403`), and `receiver_phone` must be the conversation's other participant (otherwise `422`). When it is omitted, the existing conversation for the pair is reused, so repeated sends never create duplicate conversations. Sending a message to yourself returns `422`. Invalid input returns `422` with Laravel's validation errors; unauthenticated requests return `401`.

#### `PUT /api/v1/update-message/{id}`

Requires Sanctum authentication and a message sent by the current user. Request body:

```json
{
  "message": "Updated message text"
}
```

The message must be a string of 1-500 characters. Success returns `200` with `message` (`Successfully updated`) and `data` containing the updated message resource. Invalid body data is rejected with `422`; a message sent by someone else is rejected with `403`; a missing message returns `404`.

#### `DELETE /api/v1/delete-message/{id}`

Requires Sanctum authentication and a message sent by the current user. Success returns `200` with `{"message":"successful deleted"}`. A message sent by someone else is rejected with `403`; a missing message returns `404`.

#### `GET /api/v1/chat`

Requires Sanctum authentication and returns an HTML Blade view rather than a JSON API response. The view uses the authenticated user's ID and renders an incoming event's message text; it is a development stub, not a multi-user chat interface.

#### `GET|POST|HEAD /api/broadcasting/auth`

Laravel's broadcast authorization route is registered with `api` and `auth:sanctum` middleware. It authorizes `chat.{receiver_id}` only when the authenticated user's ID equals the channel receiver ID. The route follows Laravel's broadcasting protocol; it is not a custom API response contract.

## Error Handling

- Unauthenticated protected-route requests: `401`.
- Form Request validation errors: Laravel `422` response.
- Scoped model lookup misses: `404`.
- Policy denials: Laravel authorization response, normally `403`.
- Configured rate-limit responses: `429`.
- Wrong password or unknown phone on login: `401`.
- Error responses are not normalized into a custom application format.

## Installation and Setup

Prerequisites: PHP `^8.3`, Composer, a database supported by Laravel's configured drivers, and Node.js/npm if building the chat view assets.

```sh
composer install
cp .env.example .env
php artisan key:generate
```

Set the database connection and credentials in `.env`, then run migrations:

```sh
php artisan migrate
```

`.env.example` selects MySQL, while its host, port, database, username, and password entries are commented out. Configure valid MySQL connection details in `.env` before migrating. The seeder creates one demo user (`Test User`, phone `+201012345678`, password `password` via the factory default); run it with `php artisan db:seed`.

For frontend assets:

```sh
npm install
npm run build
```

## Environment Configuration

Configure at least `APP_KEY`, `APP_URL`, `DB_CONNECTION`, and the database-specific settings (`DB_DATABASE`, plus host/port/username/password for network databases). Do not commit secrets. A previously committed `.env.testing` file that contained a real MySQL password was removed from tracking; **rotate that password and rewrite git history** (see the repository history note in Known Limitations) before treating the repository as clean.

The scaffold `.env.example` sets `BROADCAST_CONNECTION=reverb` with example `REVERB_*` values and the corresponding `VITE_REVERB_*` client values used in `resources/js/echo.js`. Set real values in `.env` before running Reverb. The client reads a bearer token from browser `localStorage` under `access_token` — prototype-only; see the note in `resources/js/echo.js`.

## Database Migration and Seeding

Apply schema changes with:

```sh
php artisan migrate
```

The repository includes `DatabaseSeeder` and `UserFactory`, which now generate valid users (UUID id, Egyptian mobile phone, hashed password). Seed with:

```sh
php artisan db:seed
```

## Running the Application

```sh
php artisan serve
```

The API base path is `/api/v1`. When using the browser chat stub, build the Vite assets first. To run a Reverb server, configure the environment as described above and run:

```sh
php artisan reverb:start
```

The broadcast client and Blade view are prototype code; the client reads its bearer token from `localStorage` (see the note in `resources/js/echo.js`). This does not constitute a complete chat client setup. To receive broadcasts, run a queue worker alongside Reverb:

```sh
php artisan queue:work
```

## Running Tests

Run the suite with:

```sh
php artisan test
```

The suite runs on SQLite in-memory (configured in `phpunit.xml`), so no MySQL server is needed. Tests cover registration (including the removed OTP flow and throttling), login success/failure status codes, message send/update/delete (happy path, validation, non-participant and non-author authorization), conversation listing (pagination, received marking, other-party naming), conversation show/delete, the paginated message endpoint, and broadcast channel authorization. Run `php artisan migrate` first when running against a real database (the unique conversation-pair index is a new migration).

## Known Limitations

- The API is a prototype and has not received a production security or operational readiness review.
- **Credential history:** a MySQL password was previously committed in `.env.testing` and the file has been removed from tracking, but the password remains in git history until history is rewritten. Rotate the password in MySQL, then rewrite history (see below) and force-push. Until then, treat the old password as compromised.
- Phone OTP verification is not implemented; it is a roadmap item requiring an SMS provider.
- The chat client reads its bearer token from browser `localStorage` (prototype-only; a production client must not persist tokens there).
- No account recovery, message-history/audit model, or soft deletes are implemented.
- Cashier/Stripe database and configuration support exists without subscription or checkout application flows.
- The `users.email_verified_at` column remains in the schema as unused scaffolding.

### Rotating the committed password and rewriting history

```sh
# 1. Rotate the MySQL password first (replace NEW_STRONG_PASSWORD):
mysql -u root -p -e "ALTER USER 'mohamed'@'127.0.0.1' IDENTIFIED BY 'NEW_STRONG_PASSWORD'; FLUSH PRIVILEGES;"

# 2. Rewrite history so the old password no longer appears in any commit:
pip install git-filter-repo
git clone --mirror https://github.com/mohamedragabdev/vexo.git vexo-mirror.git
cd vexo-mirror.git
git filter-repo --replace-text <(printf '%s==>***ROTATED***\n' '<old-password-from-.env.testing>') --force
git remote add origin https://github.com/mohamedragabdev/vexo.git
git push --force --all
git push --force --tags
```

Replace `<old-password-from-.env.testing>` with the password value that was committed (do not paste it into chat or any shared document). After the force-push, everyone working on the repository must re-clone it; old clones still contain the password.

## Future Improvements

Potential next steps, not currently implemented, include implementing phone OTP verification with an SMS provider (stored hashed codes, expiry, attempt limits), implementing account recovery or billing flows only if required, adding soft deletes and a message-history/audit model, and adding a production chat client that does not store tokens in `localStorage`.

## Contributing

Contributions should include focused tests for changed behavior, preserve existing Laravel conventions, and document API contract changes. Do not treat the currently passing suite as comprehensive authorization or production-readiness coverage.

## License

The project declares the MIT License in `composer.json`; see [`LICENSE`](LICENSE).