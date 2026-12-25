# Beautician Registration and Email Confirmation (ProAuth)

A beautician registers with an email, a first name and a last name, then confirms the email deliberately. Login
and its enforcement of the confirmation are separate (#67).

## Pages and Endpoints

| Purpose | Request | Success | Errors |
| --- | --- | --- | --- |
| Registration page | `GET /register` | `200` | |
| Register | `POST /api/auth/registration` `{"email", "firstName", "lastName"}` | `202`, empty body | `422` invalid field, `503` lock timeout |
| Confirmation page (emailed link) | `GET /register/confirm-email#token=<token>` | `200`, confirms nothing | |
| Confirm the email | `POST /api/auth/email-confirmation` `{"token"}` | `204`, empty body | `404` unknown token, `422` malformed token |
| Success page | `GET /register/email-confirmed` | `200` | |

State-changing `/api/auth/*` requests from another origin get `403` (Origin, or Referer when Origin is missing).

- Registration answers `202` whether the account was created or the email is taken, and whether the email was
  delivered. A taken email (an active account with the same trimmed, case-insensitive email, or any account with
  exactly this email) changes nothing and sends no email.
- If the email cannot be delivered, the account stays without a confirmation email: registering again sends nothing
  and there is no resend. This should be rare; see the
  [planned retry](future-improvements/pro-auth/pro-auth-0001-retry-confirmation-email.md).
- Opening the link never confirms: only the button of the confirmation page sends the `POST`. The token is in the
  URL fragment, so it never reaches the server logs or `Referer` headers.
- Links never expire and stay reusable: confirming again answers `204` and keeps the first `confirmed_at`.
- Registration and confirmation each lock, check, then write in one transaction (ADR 0025), so concurrent requests
  create one account and keep the first `confirmed_at`. The email is sent after the commit.
- Registration does not create the public page link: `link_slug` stays `NULL` until a later step sets it.
- The beautician stays signed out and sees the success page: the dev-only `/login` route is the legacy Symfony
  login link flow, not a compatible login page, and `/login-page` is a static preview.
- Other domains read the confirmation state through `App\ProAuth\Public\Query\ProEmailIsConfirmedQueryInterface`.

## Configuration

Registration has global rolling limits of 30 committed accounts per 60 minutes and
60 per 24 hours (#65). Both windows must have capacity. Every `pro.created_at`
counts, including legacy, incomplete, unconfirmed, confirmed and soft-deleted
accounts, regardless of email delivery. No rejected-attempt history is stored.
The bounds are `(database UTC now - window, database UTC now]`. Confirmation and
other state changes never refresh creation time or restore capacity.

The handler takes a global transaction advisory lock before the email lock,
eligibility check, counts and insert. PostgreSQL's clock is sampled after the
lock, and creation uses `clock_timestamp()` rather than the transaction start.
Both registration locks set `SET LOCAL lock_timeout = '5s'` before acquisition.
Each lock wait is bounded to five seconds, not the transaction's total duration
or the holder's lifetime. On expiry, the transaction is rolled back, no account
is created and no email is sent. The endpoint returns an empty `503` with
`Retry-After: 5` and logs a warning without personal data. The timeout resets
when the transaction ends; email confirmation locking is a separate flow.
The indexed aggregate reads all account states. The current application has no
hard-delete operation; any future one must preserve counting evidence until it
leaves both windows. Administrative writes must preserve original creation times.

At capacity, registration still returns `202` with an empty body and sends no
email or limit headers. Global capacity can temporarily run out for everyone;
reads and incoming traffic remain possible. This is registration admission
control, not traffic protection. Limits and window seconds are configured by
`pro_auth.registration_*` parameters in `config/services.yaml`; other features
have no integration. Manual QA belongs in [registration rate-limit issue #65](https://github.com/Reggis94/beautician-booking-2026/issues/65).

| Variable | Example | Notes |
| --- | --- | --- |
| `DEFAULT_URI` | `http://localhost:8000` | Required. Public scheme and domain of the app, without a path, per environment. The emailed link is the confirmation page route on this domain, never derived from the request `Host`. |
| `MAILER_DSN` | `mandrill+api://KEY@default` | Required. |
| `MAILER_DEV_RECIPIENT` | `you@example.com` | Required in `dev`: every email goes to this address. |

The sender (`contact@glam4style.com`, `Glam4Style`) is set in `config/services.yaml` and is the same in every environment.

The routes are loaded in every environment.

## Data

Stored on `pro` (`data/update.sql`, section `PROAUTH-66`):

- `link_slug`: now nullable. `NULL` means the account has no public page link yet.
- `confirmed_at`: set once, on the first deliberate confirmation. `NULL` means unconfirmed.
- `confirmation_token`: the emailed token, stored as is. It only confirms an email address and never signs in; a token
  that gives access to an account must be stored hashed.
- `confirmation_token_sent_at`: when the email was delivered; `NULL` with a token means the delivery failed (the
  failure is logged without the token or the email address). It never causes expiry.
- `created_at`: `TIMESTAMPTZ` instant of the registration (UTC).
- `uq_pro_active_email_normalized`: one active account per `LOWER(TRIM(email))`, also under concurrency.
- `uq_pro_confirmation_token`: a token belongs to one account only.
- A confirmation proves ownership of one email address only. Nothing resets it automatically: any flow or SQL that
  changes an email must also set `confirmed_at`, `confirmation_token` and `confirmation_token_sent_at` to `NULL`.

## Rollout for Existing Accounts

1. Before applying `data/update.sql`, check that no active accounts share a normalized email (the unique index
   cannot be created otherwise), and merge or delete duplicates first:

   ```sql
   SELECT LOWER(TRIM(email)) AS normalized_email, array_agg(id ORDER BY id) AS pro_ids
     FROM pro
    WHERE deleted_at IS NULL
    GROUP BY LOWER(TRIM(email))
   HAVING COUNT(*) > 1;
   ```

2. Apply the `PROAUTH-66` section. Existing and administrator-created accounts get no confirmation: they stay
   unconfirmed (`confirmed_at IS NULL`). A `confirmed_at` already set before this flow is kept as it is.
3. List the accounts that will need a confirmation before #67 refuses unconfirmed accounts:

   ```sql
   SELECT id, email, created_at, confirmation_token IS NOT NULL AS has_link
     FROM pro
    WHERE deleted_at IS NULL
      AND confirmed_at IS NULL
    ORDER BY id;
   ```

4. Sending confirmation links to these accounts is not part of this flow (no resend): decide how they receive one
   before enabling #67's enforcement. Never set `confirmed_at` for them by SQL.
