# Beautician Authentication: Frontend Integration

Passwordless login for beauticians (pros). The backend owns the whole session: the frontend never reads, stores
or sends a token or session identifier itself. Only beauticians log in; clients book without an account.

## Endpoints

All request and response bodies are JSON. Error responses have an empty body unless stated otherwise. A `422`
body uses Symfony's validation format (`violations[].propertyPath`, `violations[].title`).

| Purpose | Request | Success | Errors |
| --- | --- | --- | --- |
| Request a login link | `POST /api/auth/login-link` `{"email": "..."}` | `202`, empty body | `422` malformed email |
| Confirm the login link | `POST /api/auth/login` `{"token": "..."}` | `204`, sets the session cookie | `401` invalid or expired link, `422` malformed token |
| Authentication status | `GET /api/auth/me` | `200` profile (below) | `401` not authenticated |
| Log out | `POST /api/auth/logout` | `204`, clears the cookie | none (`204` even without a session) |

Any state-changing request from an origin that is not allowed gets `403` (see Configuration).

`GET /api/auth/me` response:

```json
{
    "email": "salon@example.com",
    "link_slug": "salon-a",
    "display_name": "Salon A",
    "firstname": "Alice",
    "lastname": null
}
```

`link_slug` is the beautician's public page slug, or `null` while there is no public page. No database ID is returned.

## Login Flow

1. **Login page.** Send `POST /api/auth/login-link` with the email. On `202`, always show the same message,
   for example "If this email belongs to a confirmed account, you will receive a login link." The response is identical
   whether the email is unknown, unconfirmed, rate-limited or failed to send. Do not try to tell these apart.
2. **Email link.** The email links to `<DEFAULT_URI>/login/confirm#token=<token>`. The token is in the URL
   **fragment**, so it never reaches the frontend server or its logs.
3. **Confirmation page.** Read the token from `window.location.hash` (`token` parameter). Opening the page must
   not log in. Show a "Continue to login" button. Remove the fragment from the address bar
   (`history.replaceState`) once read.
4. **Continue to login.** Send `POST /api/auth/login` with `{"token": "<token>"}`.
   - `204`: logged in. Redirect to the dashboard.
   - `401`: the link is invalid or expired, or its account is deleted or unconfirmed. Show a message and a link back to
     the login page to request a new link.
   - `422`: the URL was truncated or altered; handle like `401`.

A link works for exactly 60 minutes after the request and is reusable during that time, including in other browsers:
each use opens a new session. Its expiry does not end the sessions already opened. Email confirmation links (see
`docs/pro-auth-registration.md`) are separate: they never expire and never log in.

Login link requests are limited silently. All limits apply together:

| Scope | Accepted requests | Sliding window |
| --- | --- | --- |
| Per account | 1 | 60 seconds |
| Per account | 24 | 1 hour |
| Per account | 60 | 5 hours |
| Per account | 120 | 24 hours |
| All accounts | 1,200 | 24 hours |

- Only accepted requests of confirmed accounts count, even when the email then fails to send. A refused request
  changes no counter, and capacity returns as soon as older requests leave the window.
- A limit never ends a session or disables a link already sent.
- Refused requests still answer `202`, so the frontend cannot tell. After a `202`, disable the "Send login link"
  button for 60 seconds, then allow a new request. Each accepted request creates a new link; earlier links stay valid
  until they expire.

Accepted tradeoffs: anyone holding a link can log in during its 60 minutes; the global limit can block login emails
for everyone; sessions have no server-side expiry.

## Pages

| Path | Purpose |
| --- | --- |
| `/login` | Request a link. `?logged_out=1` shows the signed-out message. |
| `/login/confirm` | Page of the emailed link, with the "Continue to login" button. |
| `/pro/dashboard/upcoming` | Connected dashboard, only in the `dev` environment. Elsewhere, login leads to `/`. |

## Session Handling

- The session lives in the `pro_session` cookie: HTTP-only, `SameSite=Lax`, `Secure` in production, path `/`.
  JavaScript cannot read it and must not try to.
- Send every API request with credentials so the browser sends the cookie:
  `fetch(url, { credentials: 'include' })` (or `withCredentials: true` with axios).
- Sessions do not expire automatically. They end on logout, or stop working when the account is deleted or no
  longer confirmed.
- On app load (and route guards), call `GET /api/auth/me`:
  - `200`: authenticated, show the dashboard (the body gives the profile to display).
  - `401`: not authenticated, redirect to the login page.
- Any protected endpoint can return `401` (for example after logout in another tab): redirect to the login page.

## Logout

Send `POST /api/auth/logout` with credentials, then redirect to the login page. It always returns `204` and
the session can never be used again.

## Protected Endpoints

These require the session cookie and return `401` without it. They act on the logged-in beautician only: do
not send `proId` / `pro_id`, which is ignored if present.

- `GET /api/auth/me`
- `GET /api/pro-admin/services`
- `GET /api/pro-admin/appointments/upcoming`, `GET /api/pro-admin/appointments/past`
- `GET /api/availabilities?month=YYYY-MM`
- `POST /api/upsert-week-availability`
- `GET /api/pro/timezone-location/geocode-address`, `PUT /api/pro/timezone-location/update`
- `POST /api/pro/service/new`, `PUT /api/pro/service/edit`, `DELETE /api/pro/service/delete`
- `POST /api/pro/service/category/new`, `DELETE /api/pro/service/category/delete`

Changing or deleting a service or category that belongs to another beautician is rejected (`400`/`403`).

Public endpoints need no session: `/api/pro-presentation/*` (presentation and public booking) and
`/api/tracking/*`.

## Configuration

Backend environment values the frontend depends on:

| Variable | Purpose |
| --- | --- |
| `DEFAULT_URI` | Public scheme and domain of the app, without a path. The emailed link is `/login/confirm` on this domain. |
| `AUTH_SESSION_COOKIE_NAME` | Name of the session cookie, for example `pro_session`. Required. |
| `AUTH_SESSION_COOKIE_SECURE` | `true` in production (HTTPS). Set `false` only for local HTTP development. |
| `AUTH_SESSION_COOKIE_SAMESITE` | `lax` by default. |

Requirements:

- **Same origin.** The frontend and the API must be served from the same origin (for example the frontend at
  `https://app.example.com` and the API under `https://app.example.com/api/`, behind a reverse proxy if needed).
  The API sends no CORS headers, so browsers block cross-origin calls.
- **CSRF.** State-changing requests that carry the session cookie, and every `POST /api/auth/*`, must come from
  the API's own origin (browsers send the `Origin` header automatically). Nothing extra is needed in the
  frontend: no CSRF token.
- In local development, all emails go to `MAILER_DEV_RECIPIENT`.
