<?php

namespace Kunstmaan\AdminBundle\Tests\EventListener;

use Kunstmaan\AdminBundle\EventListener\AdminAccessListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher\PathRequestMatcher;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\AccessMap;

class AdminAccessListenerTest extends TestCase
{
    /**
     * @dataProvider uncoveredAdminUrlProvider
     */
    public function testDeniesUncoveredAdminUrls(string $uri, string $prefix = 'admin'): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->dispatch($uri, 'some_route', $this->createLanguagePrefixedAccessMap(), false, $prefix);
    }

    public function uncoveredAdminUrlProvider(): iterable
    {
        yield 'admin homepage' => ['/admin'];
        yield 'form submissions export' => ['/admin/formsubmissions/export/1.csv'];
        yield 'preview' => ['/admin/preview/some-page'];
        yield 'encoded prefix' => ['/%61dmin/formsubmissions/export/1.csv'];
        yield 'custom admin prefix' => ['/en/vip/nodes', 'vip'];
    }

    public function testAllowsAdminUsersOnUncoveredAdminUrls(): void
    {
        $this->dispatch('/admin/nodes', 'some_route', $this->createLanguagePrefixedAccessMap(), true);
    }

    /**
     * @dataProvider ignoredRequestProvider
     */
    public function testIgnoresRequest(string $uri, string $route, int $requestType = HttpKernelInterface::MAIN_REQUEST): void
    {
        $this->dispatch($uri, $route, $this->createLanguagePrefixedAccessMap(), null, 'admin', $requestType);
    }

    public function ignoredRequestProvider(): iterable
    {
        yield 'login' => ['/admin/login', 'kunstmaan_admin_login'];
        yield 'logout' => ['/admin/logout', 'kunstmaan_admin_logout'];
        yield 'password reset' => ['/admin/password-reset/request', 'kunstmaan_admin_reset_password'];
        yield 'password reset confirm' => ['/admin/password-reset/confirm/token', 'kunstmaan_admin_reset_password_confirm'];
        yield 'url covered by access_control' => ['/en/admin/nodes', 'some_route'];
        yield 'public url' => ['/contact', 'some_route'];
        yield 'public url with admin as start of a segment' => ['/administration', 'some_route'];
        yield 'public page' => ['/admin/page', '_slug'];
        yield 'sub request' => ['/admin/nodes', 'some_route', HttpKernelInterface::SUB_REQUEST];
    }

    public function testRespectsPublicAccessControlRule(): void
    {
        $accessMap = new AccessMap();
        $accessMap->add(new PathRequestMatcher('^/admin/sso'), ['PUBLIC_ACCESS']);

        $this->dispatch('/admin/sso', 'some_route', $accessMap, null);
    }

    public function testDeniesWhenRuleOnlyRequiresChannel(): void
    {
        $accessMap = new AccessMap();
        $accessMap->add(new PathRequestMatcher('^/'), [], 'https');

        $this->expectException(AccessDeniedException::class);

        $this->dispatch('/admin/nodes', 'some_route', $accessMap, false);
    }

    private function createLanguagePrefixedAccessMap(): AccessMap
    {
        $accessMap = new AccessMap();
        $accessMap->add(new PathRequestMatcher('^/([^/]*)/admin'), ['ROLE_ADMIN']);

        return $accessMap;
    }

    private function dispatch(string $uri, string $route, AccessMap $accessMap, ?bool $isAdmin, string $prefix = 'admin', int $requestType = HttpKernelInterface::MAIN_REQUEST): void
    {
        $request = Request::create($uri);
        $request->attributes->set('_route', $route);

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker
            ->expects(null === $isAdmin ? $this->never() : $this->once())
            ->method('isGranted')
            ->with('ROLE_ADMIN')
            ->willReturn((bool) $isAdmin);

        $listener = new AdminAccessListener($accessMap, $authorizationChecker, $prefix);
        $listener->onKernelRequest(new RequestEvent($this->createMock(HttpKernelInterface::class), $request, $requestType));
    }
}
