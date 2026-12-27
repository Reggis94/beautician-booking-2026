# ADR 0026: Plain Business Values in Tests

## Context
Business values such as the login link lifetime are set in `config/services.yaml` so they are easy to change. A test
that reads them from there passes whatever the value is, and no longer tells the reader what the rule is.

ADR 0020 already requires written-out numbers in ProAuth tests. The same need exists in every domain.

## Decision
Tests are the source of truth for business values, in all domains:
- A test writes the exact value used by the application, for example `3600` for the login link lifetime. It does not
  read it from the configuration or from a constant shared with production code, and does not use an invented value.
- To change a business value, change the tests first, then the configuration, in the same commit.
- An AI assistant never changes any existing value on its own, in the tests or in the configuration. It first prompts the
  developer with the current value, the proposed value and the files affected, and waits for their explicit consent.
- No test compares the configuration with the expected values.

The AI consent rule applies to every value, including technical settings (e.g. a lock timeout). The other rules apply to
business decisions only, in new tests and in tests being modified.

## Consequences
- Tests document the current rules, and a rule change is visible in their history.
- A value changed only in the configuration does not fail any test. This is accepted to keep the tests simple:
  reviewers check that a changed business value is also changed in the tests.
