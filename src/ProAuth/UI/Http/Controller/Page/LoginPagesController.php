<?php

namespace App\ProAuth\UI\Http\Controller\Page;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * English beautician login pages, served under English URLs without a language prefix.
 * Both pages are static shells: every authentication step is a same-origin call to the
 * ProAuth API from the browser (see docs/pro-auth-frontend-integration.md).
 *
 * The priority keeps these paths ahead of the public `/{proLinkSlug}` catch-all route.
 */
final class LoginPagesController extends AbstractController
{
    private const DASHBOARD_ROUTE = 'pro_admin_appointments_upcoming';

    /**
     * Login page: requests a login link by email.
     */
    #[Route('/login', name: 'pro_auth_login_page', methods: ['GET'], priority: 10)]
    public function login(Request $request): Response
    {
        return $this->render('pro_auth/login.html.twig', [
            'dashboardUrl' => $this->dashboardUrl(),
            'loggedOut' => $request->query->getBoolean('logged_out'),
        ]);
    }

    /**
     * Confirmation page targeted by the emailed link (built by SymfonyLoginLinkMailer).
     * The token is in the URL fragment,
     * so it never reaches this controller. Opening the page does not log in.
     */
    #[Route('/login/confirm', name: 'pro_auth_confirm_login_page', methods: ['GET'], priority: 10)]
    public function confirm(): Response
    {
        return $this->render('pro_auth/confirm_login.html.twig', [
            'dashboardUrl' => $this->dashboardUrl(),
        ]);
    }

    /**
     * The backend-connected dashboard is only loaded in dev for now: fall back to the home page.
     */
    private function dashboardUrl(): string
    {
        try {
            return $this->generateUrl(self::DASHBOARD_ROUTE);
        } catch (RouteNotFoundException) {
            return $this->generateUrl('glam4style_home');
        }
    }
}
