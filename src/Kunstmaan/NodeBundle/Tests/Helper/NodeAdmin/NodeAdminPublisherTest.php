<?php

namespace Kunstmaan\NodeBundle\Tests\Helper\NodeAdmin;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Kunstmaan\AdminBundle\Entity\User;
use Kunstmaan\AdminBundle\Helper\CloneHelper;
use Kunstmaan\AdminBundle\Helper\Security\Acl\Permission\PermissionMap;
use Kunstmaan\NodeBundle\Entity\HasNodeInterface;
use Kunstmaan\NodeBundle\Entity\Node;
use Kunstmaan\NodeBundle\Entity\NodeTranslation;
use Kunstmaan\NodeBundle\Entity\NodeVersion;
use Kunstmaan\NodeBundle\Entity\QueuedNodeTranslationAction;
use Kunstmaan\NodeBundle\Event\Events;
use Kunstmaan\NodeBundle\Helper\NodeAdmin\NodeAdminPublisher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

class NodeAdminPublisherTest extends TestCase
{
    /** @var Node */
    private $node;

    /** @var NodeTranslation */
    private $nodeTranslation;

    /** @var EventDispatcher */
    private $eventDispatcher;

    /** @var object[] */
    private $removed = [];

    /** @var object[] */
    private $persisted = [];

    protected function setUp(): void
    {
        $nodeVersion = $this->createMock(NodeVersion::class);
        $nodeVersion->method('getType')->willReturn('public');
        $nodeVersion->method('getRef')->willReturn($this->createMock(HasNodeInterface::class));

        $this->node = new Node();
        $this->nodeTranslation = (new NodeTranslation())
            ->setNode($this->node)
            ->setLang('en')
            ->setPublicNodeVersion($nodeVersion);
        $this->eventDispatcher = new EventDispatcher();
    }

    /**
     * @dataProvider grantedPermissionProvider
     */
    public function testUnSchedulePublishRemovesQueuedAction(string $action, string $permission): void
    {
        $queuedAction = $this->createQueuedAction($action);

        $this->createPublisher($queuedAction, [$permission])->unSchedulePublish($this->nodeTranslation);

        $this->assertSame([$queuedAction], $this->removed);
    }

    public static function grantedPermissionProvider(): iterable
    {
        yield 'publish' => [QueuedNodeTranslationAction::ACTION_PUBLISH, PermissionMap::PERMISSION_PUBLISH];
        yield 'unpublish' => [QueuedNodeTranslationAction::ACTION_UNPUBLISH, PermissionMap::PERMISSION_UNPUBLISH];
    }

    /**
     * @dataProvider deniedPermissionProvider
     */
    public function testUnSchedulePublishRequiresPermissionOfQueuedAction(string $action, array $permissions): void
    {
        $publisher = $this->createPublisher($this->createQueuedAction($action), $permissions);

        try {
            $publisher->unSchedulePublish($this->nodeTranslation);
            $this->fail('Expected an access denied exception');
        } catch (AccessDeniedException $e) {
            $this->assertSame([], $this->removed);
        }
    }

    public static function deniedPermissionProvider(): iterable
    {
        yield 'publish with view and edit' => [QueuedNodeTranslationAction::ACTION_PUBLISH, [PermissionMap::PERMISSION_VIEW, PermissionMap::PERMISSION_EDIT]];
        yield 'publish with unpublish' => [QueuedNodeTranslationAction::ACTION_PUBLISH, [PermissionMap::PERMISSION_UNPUBLISH]];
        yield 'unpublish with view and edit' => [QueuedNodeTranslationAction::ACTION_UNPUBLISH, [PermissionMap::PERMISSION_VIEW, PermissionMap::PERMISSION_EDIT]];
        yield 'unpublish with publish' => [QueuedNodeTranslationAction::ACTION_UNPUBLISH, [PermissionMap::PERMISSION_PUBLISH]];
    }

    public function testUnSchedulePublishWithoutQueuedAction(): void
    {
        $this->createPublisher(null, [])->unSchedulePublish($this->nodeTranslation);

        $this->assertSame([], $this->removed);
    }

    public function testPublishOnlyRequiresPublishPermission(): void
    {
        $queuedAction = $this->createQueuedAction(QueuedNodeTranslationAction::ACTION_UNPUBLISH);
        $published = false;
        $this->eventDispatcher->addListener(Events::POST_PUBLISH, static function () use (&$published) {
            $published = true;
        });

        $this->createPublisher($queuedAction, [PermissionMap::PERMISSION_PUBLISH])->publish($this->nodeTranslation, new User());

        $this->assertTrue($this->nodeTranslation->isOnline());
        $this->assertSame([$queuedAction], $this->removed);
        $this->assertTrue($published);
    }

    public function testUnPublishOnlyRequiresUnpublishPermission(): void
    {
        $queuedAction = $this->createQueuedAction(QueuedNodeTranslationAction::ACTION_PUBLISH);
        $unpublished = false;
        $this->eventDispatcher->addListener(Events::POST_UNPUBLISH, static function () use (&$unpublished) {
            $unpublished = true;
        });

        $this->createPublisher($queuedAction, [PermissionMap::PERMISSION_UNPUBLISH])->unPublish($this->nodeTranslation);

        $this->assertFalse($this->nodeTranslation->isOnline());
        $this->assertSame([$queuedAction], $this->removed);
        $this->assertTrue($unpublished);
    }

    /**
     * @dataProvider rescheduleProvider
     */
    public function testReschedulingReplacesQueuedAction(string $method, string $permission, string $queued, string $expected): void
    {
        $queuedAction = $this->createQueuedAction($queued);

        $this->createPublisher($queuedAction, [$permission])->{$method}($this->nodeTranslation, new \DateTime('+1 day'));

        $this->assertSame([$queuedAction], $this->removed);
        $this->assertCount(1, $this->persisted);
        $this->assertSame($expected, $this->persisted[0]->getAction());
    }

    public static function rescheduleProvider(): iterable
    {
        yield 'publish later' => ['publishLater', PermissionMap::PERMISSION_PUBLISH, QueuedNodeTranslationAction::ACTION_UNPUBLISH, QueuedNodeTranslationAction::ACTION_PUBLISH];
        yield 'unpublish later' => ['unPublishLater', PermissionMap::PERMISSION_UNPUBLISH, QueuedNodeTranslationAction::ACTION_PUBLISH, QueuedNodeTranslationAction::ACTION_UNPUBLISH];
    }

    private function createQueuedAction(string $action): QueuedNodeTranslationAction
    {
        return (new QueuedNodeTranslationAction())
            ->setNodeTranslation($this->nodeTranslation)
            ->setAction($action);
    }

    private function createPublisher(?QueuedNodeTranslationAction $queuedAction, array $permissions): NodeAdminPublisher
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findOneBy')->with(['nodeTranslation' => $this->nodeTranslation])->willReturn($queuedAction);

        $em = $this->createMock(EntityManager::class);
        $em->method('getRepository')->with(QueuedNodeTranslationAction::class)->willReturn($repository);
        $em->method('remove')->willReturnCallback(function ($entity) {
            $this->removed[] = $entity;
        });
        $em->method('persist')->willReturnCallback(function ($entity) {
            $this->persisted[] = $entity;
        });

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(function ($permission, $subject) use ($permissions) {
            return $subject === $this->node && \in_array($permission, $permissions, true);
        });

        $user = new User();
        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', []));

        return new NodeAdminPublisher(
            $em,
            $tokenStorage,
            $authorizationChecker,
            $this->eventDispatcher,
            $this->createMock(CloneHelper::class),
            $this->createMock(TranslatorInterface::class)
        );
    }
}
