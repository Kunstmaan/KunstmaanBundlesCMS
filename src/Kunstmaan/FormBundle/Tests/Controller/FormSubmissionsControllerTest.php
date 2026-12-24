<?php

namespace Kunstmaan\FormBundle\Tests\Controller;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Kunstmaan\AdminBundle\Helper\Security\Acl\Permission\PermissionMap;
use Kunstmaan\AdminListBundle\AdminList\AdminList;
use Kunstmaan\AdminListBundle\AdminList\AdminListFactory;
use Kunstmaan\AdminListBundle\AdminList\ExportList;
use Kunstmaan\AdminListBundle\Service\ExportService;
use Kunstmaan\FormBundle\Controller\FormSubmissionsController;
use Kunstmaan\FormBundle\Entity\FormSubmission;
use Kunstmaan\NodeBundle\Entity\Node;
use Kunstmaan\NodeBundle\Entity\NodeTranslation;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

class FormSubmissionsControllerTest extends TestCase
{
    private const VIEWABLE_ID = 1;
    private const RESTRICTED_ID = 2;
    private const UNKNOWN_ID = 3;

    /** @var FormSubmissionsController */
    private $controller;

    protected function setUp(): void
    {
        $viewableNode = (new Node())->setId(10);
        $restrictedNode = (new Node())->setId(20);

        $nodeTranslations = [
            self::VIEWABLE_ID => (new NodeTranslation())->setNode($viewableNode)->setLang('en'),
            self::RESTRICTED_ID => (new NodeTranslation())->setNode($restrictedNode)->setLang('en'),
        ];
        $submissions = [
            self::VIEWABLE_ID => (new FormSubmission())->setNode($viewableNode),
            self::RESTRICTED_ID => (new FormSubmission())->setNode($restrictedNode),
        ];

        $nodeTranslationRepository = $this->createMock(EntityRepository::class);
        $nodeTranslationRepository->method('find')->willReturnCallback(static function ($id) use ($nodeTranslations) {
            return $nodeTranslations[$id] ?? null;
        });

        $submissionRepository = $this->createMock(EntityRepository::class);
        $submissionRepository->method('find')->willReturnCallback(static function ($id) use ($submissions) {
            return $submissions[$id] ?? null;
        });
        $submissionRepository->method('findOneBy')->willReturnCallback(static function (array $criteria) use ($submissions) {
            $submission = $submissions[$criteria['id']] ?? null;

            return null !== $submission && $submission->getNode() === $criteria['node'] ? $submission : null;
        });

        $em = $this->createMock(EntityManager::class);
        $em->method('getRepository')->willReturnMap([
            [NodeTranslation::class, $nodeTranslationRepository],
            [FormSubmission::class, $submissionRepository],
        ]);

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(static function ($attribute, $subject = null) use ($viewableNode) {
            return PermissionMap::PERMISSION_VIEW === $attribute && $subject === $viewableNode;
        });

        $adminListFactory = $this->createMock(AdminListFactory::class);
        $adminListFactory->method('createList')->willReturn($this->createMock(AdminList::class));
        $adminListFactory->method('createExportList')->willReturn($this->createMock(ExportList::class));

        $exportService = $this->createMock(ExportService::class);
        $exportService->method('getDownloadableResponse')->willReturn(new Response('export'));

        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willReturn('rendered');

        $requestStack = new RequestStack();
        $requestStack->push(new Request());

        $container = new Container();
        $container->setParameter('kunstmaan_form.deletable_formsubmissions', false);
        $container->set('parameter_bag', new ContainerBag($container));
        $container->set('security.authorization_checker', $authorizationChecker);
        $container->set('kunstmaan_adminlist.factory', $adminListFactory);
        $container->set('kunstmaan_adminlist.service.export', $exportService);
        $container->set('translator', $this->createMock(TranslatorInterface::class));
        $container->set('request_stack', $requestStack);
        $container->set('twig', $twig);

        $this->controller = new FormSubmissionsController($em);
        $this->controller->setContainer($container);
    }

    /**
     * @dataProvider dataActions
     */
    public function testActionIsAllowedWithViewPermission(callable $action)
    {
        $this->assertSame(200, $action($this->controller, self::VIEWABLE_ID)->getStatusCode());
    }

    /**
     * @dataProvider dataActions
     */
    public function testActionIsDeniedWithoutViewPermission(callable $action)
    {
        $this->expectException(AccessDeniedException::class);

        $action($this->controller, self::RESTRICTED_ID);
    }

    /**
     * @dataProvider dataActions
     */
    public function testActionReturnsNotFoundForUnknownNodeTranslation(callable $action)
    {
        $this->expectException(NotFoundHttpException::class);

        $action($this->controller, self::UNKNOWN_ID);
    }

    public function dataActions(): array
    {
        return [
            'list' => [static function (FormSubmissionsController $controller, int $id) {
                return $controller->listAction(new Request(), $id);
            }],
            'edit' => [static function (FormSubmissionsController $controller, int $id) {
                return $controller->editAction($id, $id);
            }],
            'export' => [static function (FormSubmissionsController $controller, int $id) {
                return $controller->exportAction($id, 'csv');
            }],
        ];
    }

    public function testSubmissionOfAnotherNodeIsNotFound()
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller->editAction(self::VIEWABLE_ID, self::RESTRICTED_ID);
    }

    public function testUnknownSubmissionIsNotFound()
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller->editAction(self::VIEWABLE_ID, self::UNKNOWN_ID);
    }
}
