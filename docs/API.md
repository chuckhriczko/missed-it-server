# Puzzle Garden API v1

Base URL: `https://missedit.chain-reaction-game.com/api/v1`

The API supports native game clients. It uses Laravel Sanctum bearer tokens, not browser cookies or CSRF tokens. Create an account on the website first. For local development, use the URL of your local Laravel server with `/api/v1` appended.

## Authentication

Players can log into the website and select **Game API** (`/account/tokens`) to create/revoke device tokens. A plaintext token is shown only when created; the database stores its SHA-256 hash. Tokens expire after 90 days and allow publishing/removing the owner's puzzles. There are up to 10 active tokens per account. Never embed a shared publisher token in a released game: each player uses their own account and token.

Alternatively, the game can obtain a token using the player's existing credentials:

```http
POST /api/v1/tokens
Content-Type: application/json
Accept: application/json

{"email":"player@example.com","password":"the player's password","name":"Pip on my desktop"}
```

Successful response (`201 Created`, `Cache-Control: no-store`):

```json
{
  "token_type": "Bearer",
  "token": "TOKEN_RETURNED_ONLY_ONCE",
  "expires_at": "2027-02-09T18:00:00+00:00"
}
```

The expiry above is illustrative. Use the actual returned timestamp. Store the token in the platform's credential storage; do not persist the password. Send authenticated requests with:

```http
Authorization: Bearer YOUR_TOKEN
Accept: application/json
```

`GET /me` checks a token and returns `{"data":{"name":"Creator name"}}`. `DELETE /tokens/current` revokes the current token (`204 No Content`). Expired/revoked tokens receive `401`; the player should sign in or create a new token. Only `POST /me/token` extends a token, and only while it is still valid.

## Endpoints

All paths below are relative to `/api/v1`. `{id}` is the UUID `data.id` returned by the API, not the game's internal `Id` property.

| Method | Path | Authentication | Result |
| --- | --- | --- | --- |
| POST | `/tokens` | Email/password in body | New bearer token |
| POST | `/players` | Public, `name` in body | New name-only player and bearer token |
| GET | `/me` | Bearer | Current creator name |
| PATCH | `/me` | Bearer, `puzzles:write` ability | Change the creator name shown on all of this account's puzzles |
| DELETE | `/tokens/current` | Bearer | Revoke this device token |
| GET | `/puzzles` | Public | Paginated puzzle metadata |
| GET | `/puzzles/{id}` | Public | Metadata plus original `puzzle_json` string |
| GET | `/puzzles/{id}/download` | Public | Original JSON file, increments downloads |
| POST | `/puzzles/{id}/clears` | Public | A player landed HOME on a downloaded copy; increments `clears` (once per address per puzzle a day) |
| GET | `/me/puzzles` | Bearer | Current user's paginated puzzles |
| POST | `/puzzles` | Bearer, `puzzles:write` ability | Publish puzzle; return metadata/share URL |
| DELETE | `/puzzles/{id}` | Bearer, `puzzles:write` ability | Remove an owned puzzle (`204`) |
| POST | `/feedback` | Public | A player's feedback, forwarded to Logalyzer (`202`, or `503` if it couldn't be) |
| POST | `/reports` | Public | Game error reports, forwarded to Logalyzer (`202`) |
| POST | `/logs` | Public, or Bearer to add the player's id | Game log entries, forwarded to Logalyzer's game channel (`202`) |

## Game error reports

`POST /api/v1/reports` takes error reports from the game and forwards them to Logalyzer with the server's own token (see the README's Logalyzer section). Nothing is stored on this server.

```json
{
  "environment": "production",
  "context": {"version": "0.151.0", "platform": "Android", "os_version": "15", "device": "Pixel 7", "engine": "4.7.2-stable (official)", "screen": "1080x2400", "scene": "Level 15"},
  "entries": [
    {"severity": "error", "message": "NullReferenceException: ...", "source_file": "Board.cs", "line_number": 120, "count": 3, "trace": "at MissedIt.Board.Shoot() ...", "occurred_at": "2026-11-12T11:21:13Z"}
  ]
}
```

- `environment`: `production` or `development`.
- `context`: only the keys shown are kept (each a short string); anything else is dropped.
- `entries`: 1–20, each `warning`, `error` or `critical`, message up to 2,000 characters, trace up to 4,000. `count` is how many times the game saw that error.
- The reply is `202` with `accepted` and `forwarded` (false when Logalyzer isn't configured). Bad input is `422`.
- Limited to 10 a minute and 200 a day per IP address.
- They arrive in the **Nearly Home Frontend** channel (see "Logalyzer channels" below).

## Game logs

`POST /api/v1/logs` takes the game's own log entries: notable events and problems the game decides to note, with a short context. It forwards them to Logalyzer with the server's token, like `/reports`, and stores nothing here. The game never holds a Logalyzer token. Errors that Godot or C# raise go to `/reports` instead.

A player token is optional. Without one, the entry is anonymous. With a valid one (`Authorization: Bearer <token>`, from `POST /players`), the server adds the player's numeric id as `player_id`. An invalid or expired token isn't refused: the entry is sent as anonymous.

```json
{
  "channel": "frontend",
  "environment": "production",
  "context": {"version": "0.229.0", "platform": "Android", "os_version": "15", "device": "Pixel 7", "engine": "4.7.2-stable (official)", "screen": "1080x2400", "scene": "Space Earth 3"},
  "entries": [
    {"severity": "notice", "message": "Leaderboard refused scores", "section": "Leaderboard", "occurred_at": "2026-12-15T11:21:13Z", "context": {"code": 422, "rooms": 2}}
  ]
}
```

- `channel`: optional. The only channel the game may write to is `frontend`, which is also the default. The server's own channels can't be named here.
- `environment`: `production` or `development`.
- `context`: optional. Only the keys shown are kept, each a short string, and anything else is dropped. The values are the same as for `/reports`.
- `entries`: 1–20 per request.
  - `severity`: one of `info`, `notice`, `warning`, `error` or `critical`.
  - `message`: up to 1,000 characters.
  - `section`: optional, up to 40 letters, digits, spaces, dots, dashes or underscores. The default is `Game`.
  - `occurred_at`: optional. A time in the future, or more than seven days old, is replaced with the time the server received the entry.
  - `context`: optional, at most 12 keys and 2,048 bytes of JSON. Keys are lowercase (`^[a-z][a-z0-9_]{0,39}$`). Values are numbers, `true`/`false`, `null`, or text of up to 200 characters. Nested objects are refused.
- **What is stripped before forwarding:**
  - Context keys that could hold personal or secret data are dropped. These include any key with a part such as `token`, `password`, `secret`, `auth`, `cookie`, `session`, `email`, `phone`, `ip`, `address`, `serial`, `uuid`, `location` or `purchase`, and device, install, account or player ids.
  - Email addresses, bearer and Sanctum tokens, long secrets and IP addresses in messages and text values are masked, for example `[email]`.
  - The caller's address, user agent and request body are never forwarded.
- The reply is `202` with `accepted` and `forwarded`. `forwarded` is false when Logalyzer isn't configured. Bad input is `422`.
- **Rate limits:** with a token, 6 a minute and 300 a day per player. Every request also counts toward 12 a minute and 500 a day per IP address. A `429` is logged to the server's own channel as "Game logs rate-limited", without the address.

## Feedback

`POST /api/v1/feedback` takes what a player chose to send from the game's Send feedback form. It is forwarded to the frontend channel in the section `Feedback`, and nothing is stored here. No token is read, so it is always anonymous. Limits: 5 a minute and 30 a day per address.

```json
{"environment": "production", "kind": "hard", "comment": "The second moon is too fast", "room": "ring-04", "difficulty": "standard", "rooms": 12, "context": {"version": "0.282.0", "device": "Pixel 7"}}
```

- `kind`: `fun`, `hard` or `broken`.
- `comment`: optional, up to 500 characters. Emails, tokens and addresses in it are masked.
- `room`, `difficulty`, `rooms` and `context` are optional. `context` takes the same keys as `/reports`.

The answer waits for Logalyzer: `202` means the feedback arrived, and `503` means it didn't and can be sent again.

## Logalyzer channels

The server sends to four Logalyzer log groups, named the way the other sites name theirs (Chain Reaction uses `<App>`, `<App> Exceptions`, `<App> Server` and `<App> Frontend`). Logalyzer creates each group the first time an entry arrives for it. Set `LOGALYZER_APP_NAME` to change the base name (the default is `Nearly Home`), or override a single group with its own variable.

| Channel | Log group | What goes there | Override |
| --- | --- | --- | --- |
| app | Nearly Home | The Laravel log stack, `info` and above. This includes player and puzzle events, puzzle refusals, rate-limit hits (section `Rate limit`) and leaderboard ceiling rejections (section `Leaderboard`). | `LOGALYZER_LOG_NAME` |
| exceptions | Nearly Home Exceptions | Each reported exception, with the route, route name and player id, sent after the response. It includes no address, query string or body. | `LOGALYZER_EXCEPTIONS_LOG_NAME` |
| server | Nearly Home Server | `monitor:health`, which checks the database, storage, disk, load and memory every minute. It sends an entry only when the status changes, every 15 minutes while a warning or error lasts, and once a day while healthy. The channel also gets `monitor:deployed` `monitor:deployed` after each deploy or failed deploy. If `LOGALYZER_HEARTBEAT_URL` is set, the heartbeat monitor is pinged every minute. | `LOGALYZER_SERVER_LOG_NAME` |
| frontend | Nearly Home Frontend | The game: `/reports` and `/logs`. | `LOGALYZER_GAME_LOG_NAME` |

To create all four groups at once on a configured server, run `php artisan logalyzer:channels`. It sends one "Channel ready" notice to each group and prints `ok` or `FAILED` per group. To set up the heartbeat, create a Heartbeat monitor in Logalyzer's dashboard, for example "Nearly Home Server" expecting a ping every minute. Put its ping URL in `LOGALYZER_HEARTBEAT_URL`, then run `php artisan config:cache`.

## Share from the game without an account

The game's **Share online** uses name-only players, so players never need a website account:

1. The first share sends `POST /api/v1/players` with `{"name": "Fern"}` (1–40 characters, not blank). The reply is `201` with `token_type`, `token`, `expires_at` and `name`. The game keeps the token and the name on the device.
2. When the player shares under a different name, the game sends `PATCH /api/v1/me` with the new name. The name changes on all of that player's puzzles.
3. The game uploads with `POST /api/v1/puzzles` as below. If the token is rejected (`401`, for example after five years without a renewal), the game creates a new player once and retries.

A player is an ordinary user with a placeholder email (`player-<uuid>@players.missedit.invalid`) and a random password, so it can never sign in on the website. New players are limited to 3 a minute and 10 a day per IP address.

## Upload from the game

Send the game's **original serialized export as a string** in the `puzzle_json` field. Do not parse and reserialize it into a nested JSON object: keeping its original text preserves numeric precision, formatting, and replay hashes.

```http
POST /api/v1/puzzles
Authorization: Bearer YOUR_TOKEN
Content-Type: application/json
Accept: application/json

{
  "puzzle_json": "{\"Version\":1,\"Id\":\"...\",\"Title\":\"My sky garden\",...}",
  "difficulty": "tricky",
  "notes": "Try skimming the left side."
}
```

The abbreviated puzzle text above is illustrative, not a valid export. Use a complete `WorkshopDocument.Serialize()` result. Required `difficulty` is `gentle`, `tricky`, or `expert`. Optional `notes` has a 2,000-character limit. Title, objective, replay data, and mechanisms come from the export. The authenticated account supplies ownership; a client cannot choose another creator.

Alternatively, send `multipart/form-data` with a `puzzle_file` part and the same metadata. Send exactly one of `puzzle_json` or `puzzle_file`. Exports are limited to **100,000 bytes**, matching the website, and `Boss` and `Gift` to 8,000 bytes each. One creator can keep 50 puzzles; the next gives `422` until one is removed. Uploads are limited to 10 a minute per player, and 30 an hour and 60 a day per IP address. Invalid files return `422` with an `errors.puzzle_json` entry. The API shares the website's structural validation; physics and replay verification remain in the game.

On creation, the API returns `201`, a `Location` header pointing to the metadata endpoint, and:

```json
{
  "data": {
    "id": "63e7b2a3-b846-42f9-9796-787aa8702b2f",
    "title": "Borrow the bend",
    "brief": "Deliver Pip HOME.",
    "notes": "Try skimming the left side.",
    "difficulty": "tricky",
    "mechanics": ["Gravity"],
    "has_replay": false,
    "downloads": 0,
    "clears": 0,
    "sha256": "SHA256_OF_ORIGINAL_EXPORT",
    "creator": {"name": "Player"},
    "created_at": "2026-11-11T18:00:00+00:00",
    "share_url": "https://missedit.chain-reaction-game.com/puzzles/63e7b2a3-b846-42f9-9796-787aa8702b2f",
    "api_url": "https://missedit.chain-reaction-game.com/api/v1/puzzles/63e7b2a3-b846-42f9-9796-787aa8702b2f",
    "download_url": "https://missedit.chain-reaction-game.com/api/v1/puzzles/63e7b2a3-b846-42f9-9796-787aa8702b2f/download"
  },
  "created": true
}
```

Display or copy `data.share_url` after upload. Retrying the exact same export under the same account returns **200** with `created: false` and the existing puzzle. It does not overwrite existing notes or difficulty. Downloads reproduce the submitted bytes exactly; `data.sha256` can be checked client-side. `has_replay` means replay data was included, not that the server verified the solution.

### C# upload example

For a Godot C# project, an asynchronous `HttpClient` call can send the exported string without modifying the puzzle:

```csharp
using System.Net.Http;
using System.Net.Http.Headers;
using System.Net.Http.Json;
using System.Text.Json;

// Reuse this client for the lifetime of the game/service, rather than per upload.
static readonly HttpClient PuzzleApi = new()
{
    BaseAddress = new Uri("https://missedit.chain-reaction-game.com/api/v1/"),
    Timeout = TimeSpan.FromSeconds(30)
};

static async Task<string> SharePuzzleAsync(
    string exportedJson, string playerToken, CancellationToken cancellationToken)
{
    using var request = new HttpRequestMessage(HttpMethod.Post, "puzzles");
    request.Headers.Authorization = new AuthenticationHeaderValue("Bearer", playerToken);
    request.Headers.Accept.Add(new MediaTypeWithQualityHeaderValue("application/json"));
    request.Content = JsonContent.Create(new
    {
        puzzle_json = exportedJson,
        difficulty = "tricky"
    });
    using var response = await PuzzleApi.SendAsync(request, cancellationToken);
    var body = await response.Content.ReadAsStringAsync(cancellationToken);
    if (!response.IsSuccessStatusCode)
        throw new HttpRequestException($"Puzzle upload failed ({(int)response.StatusCode}): {body}");
    using var result = JsonDocument.Parse(body);
    return result.RootElement.GetProperty("data").GetProperty("share_url").GetString()!;
}
```

Pass `Document.Serialize()` as `exportedJson`. Connect this method to the game's UI and show validation errors without discarding the current local puzzle. The server changes do not automatically modify the Godot game. Production client code should handle the statuses below and keep token values out of logs.

## Browse and download

`GET /puzzles` and `GET /me/puzzles` accept:

| Parameter | Values |
| --- | --- |
| `q` | Title, objective, or creator search, at most 100 characters |
| `difficulty` | `gentle`, `tricky`, `expert` |
| `mechanic` | `Gravity`, `Repulsor`, `Accelerator`, `Orbiter`, `Capture`, `Bumper`, `Portals`, `Surfaces`, `Rivers`, `Blossoms` |
| `sort` | `newest` (default), `oldest`, `popular` (most downloads), `cleared` (most clears) |
| `per_page` | 1–50 (default 24) |
| `page` | Positive page number |

Responses contain `data`, pagination `links`, and `meta` (`current_page`, `last_page`, `per_page`, `total`, etc.). Listings omit the large puzzle export; fetch its detail or download URL when selected. Only the download endpoint increments the download count.

`POST /puzzles/{id}/clears` takes no body and returns `{"data":{"id":"…","clears":5}}`. The game sends it once when a player lands HOME on an unchanged downloaded copy. Each address counts once per puzzle a day (a repeat gets `429`), and at most 60 clears an hour.

## Nearly Home leaderboards

The space game ranks players on each campaign room, each chapter and the whole campaign. Players are the same name-only players as sharing (`POST /players`); the game keeps one token for both.

| Method | Path | Auth | Purpose |
|---|---|---|---|
| POST | `/scores` | Player token | Submit room bests: `{"game_version":"0.227.0","scores":[{"room":"cinder-01","difficulty":"standard","score":450,"stars":2}]}` (1–100 entries). Replies `{"accepted":n,"rejected":[rooms]}`. |
| GET | `/leaderboards/{board}` | Optional token | `board` is `overall`, a chapter (`cinder`, `ring`, `wormhole`, `enceladus`, `daphnis`, `rhea`, `dione`, `earth`) or a room (`cinder-01`). `?field=ranked` (default; Standard and Expert together) or `cruise`, and `?limit=1..100` (default 50). Replies `{board, field, players, data:[{rank,name,score,rooms}], me}`; `me` is the caller's own rank when a token is sent. On a room's board, tied players share a rank, and `me.next` is the next score to beat, `{rank, score}`, or `null` at the top. |
| GET | `/leaderboards/daily-2026-12-21` | Optional token | A room-of-the-day board, readable for 60 days. The plain key is the Expert version; `daily-2026-12-21-standard` is the Standard version. Scores for both are submitted as difficulty `standard`, for yesterday, today and tomorrow (UTC), and don't count towards `overall`. |
| POST | `/me/token` | Player token | Gives the current token another five years (90 days for a website account's token) and returns it, so a player keeps their name and scores. The token stays the same, so a lost reply or a second phone with a restored backup does no harm. The game refreshes when fewer than 30 days remain. |

The server keeps each player's best score and best stars per room and difficulty. A board ranks players by the sum of their best score in each room on it; ties go to whoever reached it first, except on a campaign room's own board, where tied players share a rank. A score above the room's ceiling (`config/leaderboard-rooms.php`, generated from the game's campaign audit by `missedit/scripts/Export-ScoreCeilings.ps1`) is refused and logged. Submissions allow 20 a minute per player and 300 an hour per address. Player names are checked against `config/leaderboard.php`'s blocked words, and `php artisan board:hide <id or name>` (`--show` to undo) removes a player from every board while keeping their scores.

## Errors and limits

API errors are JSON even if the client omits the `Accept` header:

- `401`: missing, invalid, expired, or revoked bearer token.
- `403`: token lacks the write ability, or the puzzle belongs to another account.
- `404`: puzzle no longer exists.
- `422`: invalid login credentials, request fields, puzzle format, or active-token limit. Read `message` and the field-to-message-arrays map in `errors`.
- `429`: rate limit reached; wait for the `Retry-After` header before retrying.
- `413`: web-server/PHP request body limit exceeded; the upstream's error body may be HTML.

Token login allows 5 attempts/minute per IP. Public API browsing/details/downloads share a 60/minute IP limit. Authenticated operations share a 60/minute per-user limit, with uploads capped at 10/minute per user and 30/hour per IP across web and API. Name-only players allow 3/minute and 10/day per IP. Website token creation allows 5/minute per user. Upload retry deduplication applies to the same account and exact file bytes, not arbitrary client idempotency keys.

## Deployment

```bash
cd /var/www/sites/missed-it/server
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
```

The new migration adds `personal_access_tokens`. Keep the existing `.env` and database. This workspace has already applied the migration when delivered. No new Nginx rule is required: `/api/v1/*` routes through Laravel's existing front controller. `auth:sanctum` uses bearer tokens only (`sanctum.guard` is empty); browser sessions continue using the separate web guard. Expired tokens can be cleaned periodically with `php artisan sanctum:prune-expired --hours=24`; expiry enforcement works without a scheduled cleanup job.
