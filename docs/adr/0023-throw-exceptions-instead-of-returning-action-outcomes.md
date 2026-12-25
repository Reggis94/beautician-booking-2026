# ADR 0023: Throw Exceptions Instead of Returning Action Outcomes

## Context
Some methods named after an action (`create...`, `confirm...`, `send...`) also reported through their return value
whether the action worked: `null` or `false` meant that it did not. For example, `createUnconfirmedPro(): ?int`
returned `null` when the email was already taken. The signature does not say what `null` means, the caller has to
read the documentation to find out, and a forgotten check silently ignores the failure.

## Decision
A method either performs an action or answers a question, never both:
- An action does what its name says or throws. It returns `void`, or the data its caller needs as a non-nullable type
  (database writes: see ADR 0024). It never returns `bool`, `null` or an error object to report that it did not work.
- Each expected failure has its own specific exception, named after the reason (e.g.
  `InvalidEmailConfirmationTokenException`) and declared with `@throws`.
- A question has a name that reads as one (`is...`, `has...`, `find...`), changes nothing, and may return `bool`, or
  `null` when there is nothing to find.

This applies to new code and to code being modified. Existing methods do not need a dedicated cleanup pass.

## Consequences
- Signatures state what a method does, and failures are named at the place that handles them.
- Callers catch only the specific exception they expect, so unrelated errors are not hidden.
- Rules that decide whether to write are checked separately, under a lock when concurrency matters; see ADR 0025.
