<?php

namespace App\ProAuth\UI\Http\Controller\Page;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * English beautician registration pages, served under English URLs without a language prefix. They are
 * static shells: each step is a same-origin call to the ProAuth API from the browser.
 *
 * After confirmation the beautician is shown a success page, not sent to a login page: the dev-only `/login`
 * route is the legacy Symfony login link flow, which is not compatible, and `/login-page` is a static preview.
 *
 * The priority keeps these paths ahead of the public `/{proLinkSlug}` catch-all route.
 */
final class RegistrationPagesController extends AbstractController
{
    #[Route('/register', name: 'pro_auth_register_page', methods: ['GET'], priority: 10)]
    public function register(): Response
    {
        return $this->render('pro_auth/registration/register.html.twig');
    }

    /**
     * Page opened by the emailed link. The token is in the URL fragment, so it never
     * reaches this controller, and opening the page confirms nothing.
     */
    #[Route('/register/confirm-email', name: 'pro_auth_confirm_email_page', methods: ['GET'], priority: 10)]
    public function confirmEmail(): Response
    {
        return $this->render('pro_auth/registration/confirm_email.html.twig');
    }

    #[Route('/register/email-confirmed', name: 'pro_auth_email_confirmed_page', methods: ['GET'], priority: 10)]
    public function emailConfirmed(): Response
    {
        return $this->render('pro_auth/registration/email_confirmed.html.twig');
    }
}
