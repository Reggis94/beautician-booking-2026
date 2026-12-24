# ADR 0024: Database Writes Return Void by Default

## Context
Methods that insert or update rows sometimes returned a value that the caller did not need to do its work, such as an
ID used only in a log entry. The return value makes the method look like it also answers a question, and invites
callers to depend on it.

## Decision
DAO and repository methods that only insert, update or delete return `void` by default.

A write may return data only when the caller needs it to continue its work and cannot know it beforehand, for example
the generated ID of a row that other rows must reference. The return type is then non-nullable. Logging or a possible
future use is not a reason.

This applies to new code and to code being modified. Existing methods do not need a dedicated cleanup pass.

## Consequences
- The signature shows that the method only writes.
- Success is the absence of an exception; see ADR 0023.
- Code that needs to read data back does it with a separate, explicitly named query.
