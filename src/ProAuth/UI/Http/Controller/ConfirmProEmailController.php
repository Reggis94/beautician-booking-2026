<?php

namespace App\ProAuth\UI\Http\Controller;

use App\ProAuth\Application\Command\ConfirmProEmailCommand;
use App\ProAuth\Application\CommandHandler\ConfirmProEmailCommandHandler;
use App\ProAuth\Application\Exception\InvalidEmailConfirmationTokenException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * POST /api/auth/email-confirmation
 *
 * Confirms a beautician's email address. Opening the emailed link does not confirm: only this request, sent when
 * the beautician clicks the button of the confirmation page, does. It does not sign the beautician in.
 *
 * JSON request body:
 * - token: required token, read by the confirmation page from the link URL fragment (#token=...).
 *
 * Successful response:
 * - HTTP 204 with an empty body, also when the email was already confirmed (the first confirmation time is kept).
 *
 * Error responses:
 * - HTTP 404 with an empty body when no active beautician holds the token.
 * - HTTP 422 when the token is missing or malformed.
 * - HTTP 403 with an empty body when the request does not come from the application's own origin.
 */
#[Route('/api/auth/email-confirmation', name: 'api_auth_confirm_pro_email', methods: ['POST'])]
final class ConfirmProEmailController
{
    public function __invoke(
        #[MapRequestPayload] ConfirmProEmailCommand $command,
        ConfirmProEmailCommandHandler $handler
    ): Response {
        try {
            $handler($command);
        } catch (InvalidEmailConfirmationTokenException) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        return new Response('', Response::HTTP_NO_CONTENT);
    }
}
