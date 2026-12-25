<?php

namespace App\ProAuth\UI\Http\Controller;

use App\ProAuth\Application\Command\RegisterProCommand;
use App\ProAuth\Application\CommandHandler\RegisterProCommandHandler;
use App\ProAuth\Application\Exception\RegistrationBusyException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * POST /api/auth/registration
 *
 * Creates an unconfirmed beautician account and emails its confirmation link. The beautician stays signed out.
 *
 * JSON request body:
 * - email: required email address, compared trimmed and case-insensitively.
 * - firstName: required, at most 50 characters.
 * - lastName: required, at most 50 characters.
 *
 * Successful response:
 * - HTTP 202 with an empty body, whether the account was created or the email is already used (which changes
 *   nothing and sends no email), and whether or not the email could be delivered. The response never reveals any
 *   of these. Global registration capacity exhaustion also answers this way, without creating an account or email.
 *
 * Error responses:
 * - HTTP 503 with an empty body and Retry-After: 5 when a registration lock times out.
 * - HTTP 422 when a field is missing, blank, too long or the email is malformed.
 * - HTTP 403 with an empty body when the request does not come from the application's own origin.
 */
#[Route('/api/auth/registration', name: 'api_auth_register_pro', methods: ['POST'])]
final class RegisterProController
{
    public function __invoke(
        #[MapRequestPayload] RegisterProCommand $command,
        RegisterProCommandHandler $handler
    ): Response {
        try {
            $handler($command);
        } catch (RegistrationBusyException) {
            return new Response('', Response::HTTP_SERVICE_UNAVAILABLE, ['Retry-After' => '5']);
        }

        return new Response('', Response::HTTP_ACCEPTED);
    }
}
