<?php

namespace App\ProAuth\UI\Http\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * CSRF protection of the ProAuth API: every state-changing `/api/auth/*` request must come from the application
 * itself, checked with the Origin header (or the Referer header when Origin is missing). No CORS headers are sent,
 * so browsers also block cross-origin reads.
 *
 * Same rule as the `/api/auth/*` part of AUTH-55's FrontendOriginSubscriber: remove this class when that one is
 * merged, as it then covers these endpoints.
 */
final class AuthApiOriginSubscriber implements EventSubscriberInterface
{
    private const AUTH_PATH_PREFIX = '/api/auth/';
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public static function getSubscribedEvents(): array
    {
        return [
            // Before the router (32) and the firewall (8).
            KernelEvents::REQUEST => ['onKernelRequest', 64],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (
            !$event->isMainRequest()
            || !str_starts_with($request->getPathInfo(), self::AUTH_PATH_PREFIX)
            || in_array($request->getMethod(), self::SAFE_METHODS, true)
        ) {
            return;
        }

        if (!$this->isSameOrigin($request)) {
            $event->setResponse(new Response('', Response::HTTP_FORBIDDEN));
        }
    }

    private function isSameOrigin(Request $request): bool
    {
        $origin = $request->headers->get('Origin') ?? $this->originOf($request->headers->get('Referer'));

        return $origin !== null && $origin === $request->getSchemeAndHttpHost();
    }

    private function originOf(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $origin = $parts['scheme'] . '://' . $parts['host'];

        return isset($parts['port']) ? $origin . ':' . $parts['port'] : $origin;
    }
}
