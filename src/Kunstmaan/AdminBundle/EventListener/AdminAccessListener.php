<?php

namespace Kunstmaan\AdminBundle\EventListener;

use Kunstmaan\NodeBundle\Router\SlugRouter;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\AccessMapInterface;

/**
 * Requires ROLE_ADMIN on admin urls that are not matched by any access_control rule of the project.
 *
 * @internal
 */
final class AdminAccessListener
{
    private const PUBLIC_ROUTES = [
        'kunstmaan_admin_login',
        'kunstmaan_admin_logout',
        'kunstmaan_admin_reset_password',
        'kunstmaan_admin_reset_password_confirm',
    ];

    public function __construct(
        private readonly AccessMapInterface $accessMap,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly string $adminPrefix,
    ) {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $route = $request->attributes->get('_route');
        if ($route === SlugRouter::$SLUG || \in_array($route, self::PUBLIC_ROUTES, true)) {
            return;
        }

        $adminPattern = sprintf('{^/([^/]*/)?%s(/|$)}', preg_quote($this->adminPrefix, '{'));
        if (preg_match($adminPattern, rawurldecode($request->getPathInfo())) !== 1) {
            return;
        }

        [$attributes] = $this->accessMap->getPatterns($request);
        if (!empty($attributes)) {
            return;
        }

        if (!$this->authorizationChecker->isGranted('ROLE_ADMIN')) {
            throw new AccessDeniedException();
        }
    }
}
