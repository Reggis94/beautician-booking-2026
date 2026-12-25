# Agent Instructions

## Documentation Use

Always consult `README.md` when making or reviewing changes, to ensure alignment with current architecture guidance and conventions.
When a future improvement in `docs/future-improvements` is implemented, delete its file to keep the backlog accurate.

## Coding Standard

All PHP code must be PSR-12 compliant.

## ADR Usage

Follow the ADRs in `docs/adr` as much as possible.
When a new ADR is created, update the README ADR list to keep the index in sync.

## QA Test Responses

The goal is to save testing time: write the fewest QA tests that show the feature works and its data stays correct.

### What to test

- Start with the main flow from the interface, usually one test.
- Then add a test only if its failure would leave wrong data in the source of truth or cause a serious bug, directly
  or indirectly. Typical cases: duplicates, a repeated or out-of-order action, a stale page or link, two people acting
  at once, access to someone else's data, two places showing different values, a case the code does not handle.
- Never test field validation: number of characters, formats, required fields, or error message wording.
- Give each test one line, "Risk covered", naming what would go wrong. If there is no such risk, drop the test
  (the main flow is the only exception).

### Interface or backend

- Anything a user can do or see is tested from the interface only.
- Write a backend test (request or SQL) only for what the interface cannot trigger or show, such as simultaneous
  requests, direct access to another account's data, or an endpoint without a screen. Say in one line why the
  interface cannot prove it.
- Never prove the same thing twice: if an interface test proves it, write no backend test for it.
- Use setup SQL only for a state that cannot be created from the interface, and verification SQL only for a result the
  interface does not show.
- If no backend test is needed, leave the backend section out.

### Format

Write QA so it can be pasted directly into a GitHub issue:

- Preconditions, only if there are any.
- Interface tests: page to open, numbered user actions, expected result on screen, risk covered.
- Backend tests, only if needed: why the interface cannot prove it, setup SQL if needed, request, expected status and
  relevant body fields, verification SQL if needed, cleanup SQL if useful, risk covered.

Give each backend request in two forms:

- Postman: HTTP method, URL using `{{base_url}}`, required headers, JSON body when applicable.
- cURL: directly runnable on localhost, with environment variables for secrets, for example
  `Authorization: Bearer ${CLIENT_TOKEN}`. Omit authentication headers for unauthenticated endpoints.

For date/time flows, name the timezone and say whether each value is pro-local or UTC.

## Production Tickets

Follow `docs/production-tickets.md`:
- When a change could behave differently in production, add what to check to its pending production checks.
- When a push to production is being prepared, remind the user to create a production ticket first. It must include
  checking the production URL (`DEFAULT_URI`) and the database schema update (`data/update.sql`).

## README Architecture Summary

Keep `README.md` short and only include necessary architectural information. Update it when architectural choices change or new ones are introduced.

Add or update the README when:
- A new domain is created. Include whether it uses full DDD or DDD-lite.
- Partial or full hexagonal (ports and adapters) patterns are introduced in a domain. Note this briefly.
