<?php

namespace Kunstmaan\DashboardBundle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Kunstmaan\DashboardBundle\Controller\GoogleAnalyticsAJAXController;
use Kunstmaan\DashboardBundle\Controller\GoogleAnalyticsController;
use Kunstmaan\DashboardBundle\Helper\Google\Analytics\ConfigHelper;
use Kunstmaan\DashboardBundle\Helper\Google\ClientHelper;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class GoogleAnalyticsAuthorizationTest extends TestCase
{
    private const SETUP_READ_ACTIONS = [
        'getAccountsAction',
        'getPropertiesAction',
        'getProfilesAction',
        'getConfigAction',
    ];

    private const SETUP_WRITE_ACTIONS = [
        'saveAccountAction',
        'savePropertyAction',
        'saveProfileAction',
        'saveConfigAction',
        'removeConfigAction',
        'addSegmentAction',
        'deleteSegmentAction',
        'editSegmentAction',
    ];

    private const RESET_ACTIONS = ['resetProfileAction', 'resetPropertyAction'];

    /**
     * @dataProvider setupActionProvider
     */
    public function testSetupActionsRequireSuperAdmin(string $class, string $action): void
    {
        $controller = $this->createController($class, ['ROLE_ADMIN']);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Access Denied.');

        $controller->$action(new Request([], ['token' => 'valid']));
    }

    public static function setupActionProvider(): iterable
    {
        foreach ([...self::SETUP_READ_ACTIONS, ...self::SETUP_WRITE_ACTIONS] as $action) {
            yield $action => [GoogleAnalyticsAJAXController::class, $action];
        }

        foreach (self::RESET_ACTIONS as $action) {
            yield $action => [GoogleAnalyticsController::class, $action];
        }
    }

    /**
     * @dataProvider stateChangingActionProvider
     */
    public function testStateChangingActionsRequireValidCsrfToken(string $class, string $action): void
    {
        $controller = $this->createController($class, ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN']);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Invalid CSRF token.');

        $controller->$action(new Request(['token' => 'valid'], ['token' => 'invalid']));
    }

    /**
     * @dataProvider stateChangingActionProvider
     */
    public function testStateChangingActionsOnlyAcceptPost(string $class, string $action): void
    {
        $attributes = (new \ReflectionMethod($class, $action))->getAttributes(Route::class, \ReflectionAttribute::IS_INSTANCEOF);

        $this->assertCount(1, $attributes);
        $this->assertSame(['POST'], $attributes[0]->getArguments()['methods'] ?? null);
    }

    public static function stateChangingActionProvider(): iterable
    {
        foreach (['runUpdateAction', ...self::SETUP_WRITE_ACTIONS] as $action) {
            yield $action => [GoogleAnalyticsAJAXController::class, $action];
        }

        foreach (self::RESET_ACTIONS as $action) {
            yield $action => [GoogleAnalyticsController::class, $action];
        }
    }

    public function testSuperAdminCanSaveAccountWithValidToken(): void
    {
        $configHelper = $this->createMock(ConfigHelper::class);
        $configHelper->expects($this->once())->method('saveAccountId')->with('123');

        $controller = $this->createController(GoogleAnalyticsAJAXController::class, ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN'], $configHelper);
        $response = $controller->saveAccountAction(new Request([], ['id' => '123', 'token' => 'valid']));

        $this->assertSame(200, $response->getStatusCode());
    }

    private function createController(string $class, array $grantedRoles, ?ConfigHelper $configHelper = null): AbstractController
    {
        $configHelper ??= $this->createMock(ConfigHelper::class);
        $em = $this->createMock(EntityManagerInterface::class);

        if ($class === GoogleAnalyticsAJAXController::class) {
            $controller = new GoogleAnalyticsAJAXController($this->createMock(KernelInterface::class), $configHelper, $em, $this->createMock(TranslatorInterface::class));
        } else {
            $controller = new GoogleAnalyticsController($configHelper, $this->createMock(ClientHelper::class), $em);
        }

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(static fn ($role) => \in_array($role, $grantedRoles, true));

        $tokenManager = $this->createMock(CsrfTokenManagerInterface::class);
        $tokenManager->method('isTokenValid')->willReturnCallback(static fn (CsrfToken $token) => $token->getId() === 'google-analytics' && $token->getValue() === 'valid');

        $container = new Container();
        $container->set('security.authorization_checker', $authorizationChecker);
        $container->set('security.csrf.token_manager', $tokenManager);
        $controller->setContainer($container);

        return $controller;
    }
}
