# ADR 0025: Separate Checks From Writes, Under a Lock

## Context
Some write methods also enforced a rule: creating an account detected that the email was already taken, and confirming
an email silently skipped accounts that were deleted or already confirmed. The rule was hidden in the SQL of a method
whose name only announced a write.

Moving the check to its own method makes it visible, but two concurrent requests can then both pass the check before
either one writes.

## Decision
A write method only writes. A rule that decides whether to write is checked by a separate method named as a question
(e.g. `isEmailTaken()`), called by the application handler.

When a concurrent request could change the answer between the check and the write, the handler does the following in one
transaction:
1. Take a lock, with its own method (e.g. `lockEmailForRegistration()`).
2. Check the rule.
3. Write, then commit.

The lock is a `SELECT ... FOR UPDATE` when the row exists, and a PostgreSQL transaction-level advisory lock
(`pg_advisory_xact_lock`) when there is no row to lock yet. The lock and the check are separate SQL statements: a check
in the same statement could miss what the previous holder of the lock committed.

Slow work, such as sending an email, happens after the commit so the lock is held briefly. Unique indexes stay in place
as a safety net for writes that do not take the lock.

This applies to new code and to code being modified.

## Consequences
- Handlers show the rules and their order; DAO methods do one thing each.
- A write method is safe only when its caller has locked and checked first.
- An advisory lock protects only against code that takes the same lock. Other writes that break the rule fail on the
  unique index.
