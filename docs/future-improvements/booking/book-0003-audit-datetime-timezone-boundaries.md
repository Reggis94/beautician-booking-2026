# Audit Datetime Timezone Boundaries

## Context
ADR 0013 defines the timezone policy:
- Appointments are stored as UTC instants.
- Availabilities are professional-local schedules based on `pro.timezone_iana`.
- A professional appointment's local display time is derived by converting the
  UTC appointment datetime to that professional's IANA timezone.

Some current code paths should be double-checked before relying on them for
production timezone correctness.

## Improvement
Audit and adjust appointment and availability datetime handling.

Check at least:
- Appointment upcoming/past SQL comparisons against "now".
- Appointment response formatting for ProAdmin display.
- Appointment overlap checks that cast UTC parameters to SQL timestamps.
- Availability local-window generation through `pro.timezone_iana`.
- Availability filtering for today's local date and local time.
- DST transition behavior for professional timezones.

## Testing
Add automated tests covering:
- A professional in a non-UTC timezone.
- An appointment that is upcoming in UTC but could be misclassified if compared
  against the database session timezone.
- Availability windows crossing daylight-saving boundaries.
- ProAdmin appointment display converted from UTC to the professional's local
  timezone.

## QA Notes
Follow "QA Test Responses" in `AGENTS.md`. The main risk to cover is an appointment
stored or displayed at the wrong time for a professional outside UTC. Verify the
stored UTC values of `appointment.start_dt` and `appointment.end_dt` with SQL, since
no screen shows them.
