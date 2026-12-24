# ProAuth 0001 - Retry the Confirmation Email Once

## Context
The registration email is sent once, during the request, after the account is saved. If sending fails, the failure is
logged and `confirmation_token_sent_at` stays `NULL`. The beautician still sees "Check your email", and registering
again sends nothing because the email is taken. This should rarely happen.

## Improvement
When sending fails, pause briefly in the same request, then send the same email once more.

Possible implementation, in `RegistrationEmailConfirmationMailer` so the command handler does not change:
- Catch only Symfony Mailer's `TransportExceptionInterface`, wait about one second, and send again with the same token.
- Retry once only. If the second attempt fails, let its exception through: the handler already logs it.
- Set a short timeout on the mail provider call first. Otherwise a provider that does not answer makes the beautician
  wait for two full timeouts.

## Limits
- It fixes short problems (network error, provider briefly unavailable). It does not fix a wrong API key, an unverified
  domain or a long outage: these accounts still need a resend.
- If the first attempt timed out after the provider accepted it, the beautician gets two emails. This is harmless: both
  contain the same link.

## Reason
It is a small change that needs no queue or worker, and it runs after the commit, so no database lock is held during
the pause.
