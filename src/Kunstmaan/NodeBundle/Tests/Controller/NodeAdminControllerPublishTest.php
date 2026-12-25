<?php

namespace Kunstmaan\NodeBundle\Tests\Controller;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Kunstmaan\AdminBundle\Helper\DomainConfigurationInterface;
use Kunstmaan\NodeBundle\Controller\NodeAdminController;
use Kunstmaan\NodeBundle\Entity\Node;
use Kunstmaan\NodeBundle\Entity\NodeTranslation;
use Kunstmaan\NodeBundle\Helper\NodeAdmin\NodeAdminPublisher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class NodeAdminControllerPublishTest extends TestCase
{
    private const PUBLISHER_METHODS = ['handlePublish', 'handleUnpublish', 'unSchedulePublish'];

    /**
     * @dataProvider actionProvider
     */
    public function testActionOnlyAcceptsPost(string $action): void
    {
        $attributes = (new \ReflectionMethod(NodeAdminController::class, $action))->getAttributes(Route::class, \ReflectionAttribute::IS_INSTANCEOF);

        $this->assertCount(1, $attributes);
        $this->assertSame(['POST'], $attributes[0]->getArguments()['methods'] ?? null);
    }

    /**
     * @dataProvider invalidTokenProvider
     */
    public function testActionRequiresValidCsrfToken(string $action, array $query, array $body): void
    {
        $publisher = $this->createMock(NodeAdminPublisher::class);
        foreach (self::PUBLISHER_METHODS as $method) {
            $publisher->expects($this->never())->method($method);
        }

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Invalid CSRF token.');

        $this->createController($publisher)->$action(new Request($query, $body), 1);
    }

    public static function invalidTokenProvider(): iterable
    {
        foreach (self::actionProvider() as $name => [$action, $tokenId]) {
            yield $name . ' without token' => [$action, [], []];
            yield $name . ' with invalid token' => [$action, [], ['token' => 'invalid']];
            yield $name . ' with token of another action' => [$action, [], ['token' => 'valid-node-delete']];
            yield $name . ' with token in query' => [$action, ['token' => 'valid-' . $tokenId], []];
        }
    }

    /**
     * @dataProvider actionProvider
     */
    public function testActionWithValidCsrfToken(string $action, string $tokenId, string $publisherMethod): void
    {
        $publisher = $this->createMock(NodeAdminPublisher::class);
        $publisher->expects($this->once())->method($publisherMethod);

        $response = $this->createController($publisher)->$action(new Request([], ['token' => 'valid-' . $tokenId]), 1);

        $this->assertSame('/edit', $response->getTargetUrl());
    }

    public static function actionProvider(): iterable
    {
        yield 'publish' => ['publishAction', 'node-publish', 'handlePublish'];
        yield 'unpublish' => ['unPublishAction', 'node-unpublish', 'handleUnpublish'];
        yield 'unschedule' => ['unSchedulePublishAction', 'node-unschedule-publish', 'unSchedulePublish'];
    }

    private function createController(NodeAdminPublisher $publisher): NodeAdminController
    {
        $node = $this->createMock(Node::class);
        $node->method('getId')->willReturn(1);
        $node->method('getNodeTranslation')->willReturn(new NodeTranslation());

        $repository = $this->createMock(EntityRepository::class);
        $repository->method('find')->with(1)->willReturn($node);

        $em = $this->createMock(EntityManager::class);
        $em->method('getRepository')->with(Node::class)->willReturn($repository);

        $csrfTokenManager = $this->createMock(CsrfTokenManagerInterface::class);
        $csrfTokenManager->method('isTokenValid')->willReturnCallback(static function (CsrfToken $token) {
            return $token->getValue() === 'valid-' . $token->getId();
        });

        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->with('KunstmaanNodeBundle_nodes_edit', ['id' => 1])->willReturn('/edit');

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $sessionRequest = new Request();
        $sessionRequest->setSession(new Session(new MockArraySessionStorage()));
        $requestStack = new RequestStack();
        $requestStack->push($sessionRequest);

        $container = new Container();
        foreach (array_keys(NodeAdminController::getSubscribedServices()) as $id) {
            $container->set($id, new \stdClass());
        }
        $container->set('kunstmaan_node.admin_node.publisher', $publisher);
        $container->set('security.csrf.token_manager', $csrfTokenManager);
        $container->set('security.token_storage', new TokenStorage());
        $container->set('router', $router);
        $container->set('request_stack', $requestStack);
        $container->set('translator', $translator);

        $controller = new NodeAdminController($this->createMock(DomainConfigurationInterface::class), $em);
        $controller->setContainer($container);

        return $controller;
    }
}
