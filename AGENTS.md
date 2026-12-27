# Agent Instructions

## Documentation Use

Always consult `README.md` when making or reviewing changes, to ensure alignment with current architecture guidance and conventions.
When a future improvement in `docs/future-improvements` is implemented, delete its file to keep the backlog accurate.

## Coding Standard

All PHP code must be PSR-12 compliant.

## Changing Existing Tests

Existing tests document the expected behavior (see ADR 0020). Do not change a test just because the code changed:
a failing test is a signal that the change may break a requirement, so let it fail and report it.
Never modify, weaken, skip or delete an existing test without first asking the user for permission and explaining
why the test should change.

Never change an existing value in tests or configuration, whatever it is (business rule or technical setting), without
first telling the developer the current value, the proposed value and the files affected, and getting their explicit
consent (see ADR 0026).

## ADR Usage

Follow the ADRs in `docs/adr` as much as possible.
When a new ADR is created, update the README ADR list to keep the index in sync.

## v1 Ticket Deliverables and Reminders

For every v1 change, follow `docs/testing-guidelines.md`. Manual QA steps belong in the
feature's GitHub issue. Production checklists belong in a dedicated GitHub production
issue. Keep reusable process instructions in the repository; do not commit ticket-specific
QA documents or production checklists, including additions to pending production checks.
Local drafts may be kept uncommitted until they are transferred to the issues.

Before requesting a review from any AI, committing, or pushing:
- Check that the feature issue contains QA steps matching the final implementation.
- Identify any production checks and the GitHub production issue that contains them.
- Proactively remind the user of missing or outdated issue content at that moment;
  do not wait until a production deployment is requested. Include this reminder in
  any review handoff prompt so another AI knows which issue deliverables are pending.
- Inspect the proposed commit for ticket-specific QA or production files and exclude them.
- Report issue links and what remains pending. A local Markdown draft does not mean
  an issue was created or updated. If GitHub access or authorization is missing,
  provide paste-ready issue content and state that publishing is still pending.

Use existing authorization for issue updates; request permission only when required.
A commit or branch push is not a production deployment. Before deployment, the production
issue must include `DEFAULT_URI` and `data/update.sql` checks and any blocked checks,
including log monitoring while no production log tool is available.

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
- For v1, record production-specific checks in the GitHub production issue, following
  "v1 Ticket Deliverables and Reminders" above. Do not commit ticket-specific pending checks.
- When a push to production is being prepared, remind the user to create a production ticket first. It must include
  checking the production URL (`DEFAULT_URI`) and the database schema update (`data/update.sql`).

## README Architecture Summary

Keep `README.md` short and only include necessary architectural information. Update it when architectural choices change or new ones are introduced.

Add or update the README when:
- A new domain is created. Include whether it uses full DDD or DDD-lite.
- Partial or full hexagonal (ports and adapters) patterns are introduced in a domain. Note this briefly.
