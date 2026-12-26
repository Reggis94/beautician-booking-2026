# Testing guidelines for v1 MVP

Apply this guide to every v1 ticket. Tests are living documentation: name them
after observable business rules, use deterministic fixtures and dates, and keep a
small set of smoke and safety checks that explain what must remain true.

## Branch workflow

`v1-2026-12-mvp` is the only v1 parent and integration branch; `v1-mvp` is not a
separate branch. It starts from the latest `dev-v0-mvp-ddd`. Keep it current by
merging subsequent v0 changes into it without resetting away v1 commits. Issue
#70 is the first standalone documentation commit, developed on
`DOCS-70-testing-guidelines`. All later feature branches, beginning with #66 and
then #65, start from and return to `v1-2026-12-mvp` after this commit is present.
Include the issue number in every issue branch name.

## GitHub issue deliverables

Manual QA steps belong in the feature's GitHub issue. Production checks belong in a
dedicated GitHub production issue, using the reusable template in
[production-tickets.md](production-tickets.md). For v1, this replaces collecting
ticket-specific checks in that file's pending section. Do not commit QA documents or
production checklists for individual tickets. Keep local drafts uncommitted if needed;
reusable process documentation and automated tests remain in the repository.

Before requesting review from any AI, committing, or pushing, check the issue content
against the final changes and proactively remind the user of any missing QA or production
issue updates. Include the issue links and pending work in review handoff prompts.
Check staged files to exclude ticket-specific drafts. State clearly when content is only
drafted locally rather than published to GitHub. Follow the reminder and authorization
rules in [AGENTS.md](../AGENTS.md#v1-ticket-deliverables-and-reminders).

Before production deployment, ensure the production issue covers `DEFAULT_URI`,
`data/update.sql`, and any blocked checks. Preserve log-monitoring notes as blocked
until a production log tool is available. Run deliberate contention tests only on
the dedicated disposable QA database.

## Choose useful coverage

- Prioritize duplicate prevention, unauthorized access, ownership, unintended
  overwrites, invalid state transitions, idempotency and concurrent operations.
- Test an invariant at the lowest layer that proves it, using real operations.
  Avoid repeating the same assertion across domain, application and HTTP layers.
- Skip routine field validation, normalization and implementation details unless
  they protect an important invariant. For example, equivalent email addresses
  must not create duplicate accounts; testing every trimming operation adds little.
- Skip automated tests that would contain mocks or make API calls, including HTTP
  calls to this application. Keep HTTP examples and external integrations in manual
  QA documentation. Existing tests are historical examples, not exceptions to this
  policy for new v1 work.
- For time-sensitive rules, use fixed instants or an explicit clock input. Follow
  [ADR 0013](adr/0013-datetime-timezone-policy.md): appointment instants are UTC;
  availability dates and times are professional-local. Cover timezone boundaries
  and daylight-saving transitions when they affect the invariant.

## Run tests

Install the locked development dependencies with `composer install`. Run from the
repository root; PHPUnit 12 requires PHP 8.3 or newer even though the application's
minimum PHP version is 8.2. No PHPUnit XML configuration is currently provided, so
specify the autoloader and test path:

```sh
php vendor/phpunit/phpunit/phpunit --bootstrap vendor/autoload.php tests
php vendor/phpunit/phpunit/phpunit --bootstrap vendor/autoload.php --filter it_returns_availabilities_indexed_by_local_date tests
php vendor/phpunit/phpunit/phpunit --bootstrap vendor/autoload.php --display-skipped tests
```

Check failures, errors and skipped counts. `S` in progress output and the skipped
summary mean a test did not run; `--display-skipped` explains why. `DatabaseTestCase`
reports `The test database is not available: ...` when setup fails. A green
run with database tests skipped is not database verification. Make PostgreSQL and
the required driver available, correct configuration or schema errors, and rerun
until the relevant database tests execute.

## Database isolation and lifecycle

Use a dedicated PostgreSQL test database, never development or production data.
Before any destructive setup or cleanup, verify the resolved host, port and
database name against an explicitly approved local/test target. A `_test` suffix
alone does not prove isolation. Check `SELECT current_database(),
inet_server_addr(), inet_server_port();` on every connection and fail closed on a
mismatch. Use credentials restricted to the test environment. Do not print secrets.

At the start of each run, rebuild the isolated database/schema from the checked-out
branch's `data/update.sql`. Do not repeatedly apply that script to a populated
schema: some statements are not idempotent. Do not run independent test processes
against the same database while either can rebuild or truncate it; allocate a
separate verified test database per worker if parallel execution is needed.

Every database test must:

1. Create its own minimal fixtures without relying on existing rows or test order.
2. Execute the real DAO or application operation against PostgreSQL.
3. Assert the result and persisted state, including unchanged rows after rejection.
4. Clean up even when setup, the operation or an assertion fails. In teardown or
   `finally`, roll back open transactions on every connection, remove committed
   fixtures in foreign-key order (or truncate only the verified isolated database),
   and close all extra connections and the primary connection. Ensure one cleanup
   failure cannot prevent the remaining connections from being closed.

For concurrency, use separate DBAL connections to the same verified test database;
two calls on one connection do not model independent transactions. Commit shared
fixtures before the competing session reads them. Coordinate overlapping operations
with an explicit barrier or lock, use bounded lock/statement timeouts, then assert
the final committed state from another session. Sequential retries prove
idempotency, not a race. Roll back transactions in all sessions before cleanup.

## Available code

- [DatabaseTestCase](../tests/DatabaseTestCase.php): base class for every database test. It applies the isolation and
  cleanup rules above: it recreates the `_test` database from `data/update.sql` once per run, accepts only a local
  server, and truncates and closes every connection after each test. Use `openOtherConnection()` and
  `assertWaitsForTheFirstTransaction()` for concurrency.
- [ProRegistrationDaoTest](../tests/ProAuth/Infrastructure/Dao/ProRegistrationDaoTest.php) and
  [ConfirmProEmailCommandHandlerTest](../tests/ProAuth/Application/CommandHandler/ConfirmProEmailCommandHandlerTest.php):
  examples with minimal fixtures, real operations and concurrent sessions.

## Concise data-integrity example

Recipe behind `equivalent_email_addresses_cannot_create_duplicate_accounts` in
`ProRegistrationDaoTest`:

```text
Setup: verify the isolated test database; start a transaction.
       Create an account with alice@example.com using the real account operation.
Act:   Try to create another with " Alice@Example.com " using that operation.
Check: Assert the documented duplicate outcome; query persisted accounts and
       assert exactly one canonical alice@example.com account, with its original
       ID and details unchanged.
Finally: roll back any open transactions, delete any committed fixtures,
         and close all connections, even if an assertion fails.
```

If the rejected write aborts a PostgreSQL transaction, roll back to a savepoint
before querying persisted state. If the operation commits internally, verify from
a separate connection and explicitly remove its committed fixtures in `finally`.

## Manual QA for each ticket

Publish these steps in the feature's GitHub issue, rather than a committed QA file.

Follow "QA Test Responses" in [AGENTS.md](../AGENTS.md): as few tests as possible, from
the interface whenever a user can do or see it, and backend requests or SQL only for
what the interface cannot prove. Never use development or production data for
destructive QA setup or cleanup.
