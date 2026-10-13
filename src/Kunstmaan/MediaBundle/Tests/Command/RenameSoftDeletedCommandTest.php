<?php

namespace Kunstmaan\MediaBundle\Tests\Command;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Gaufrette\Adapter\Local;
use Gaufrette\Filesystem;
use Kunstmaan\MediaBundle\Command\RenameSoftDeletedCommand;
use Kunstmaan\MediaBundle\Entity\Media;
use Kunstmaan\MediaBundle\Helper\File\FileHandler;
use Kunstmaan\MediaBundle\Helper\MediaManager;
use Kunstmaan\UtilitiesBundle\Helper\Slugifier;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem as SymfonyFilesystem;
use Symfony\Component\Mime\MimeTypes;

class RenameSoftDeletedCommandTest extends TestCase
{
    /** @var string */
    private $mediaRoot;

    protected function setUp(): void
    {
        $this->mediaRoot = sys_get_temp_dir() . '/kunstmaan-media-' . uniqid();
        mkdir($this->mediaRoot . '/abc123', 0777, true);
    }

    protected function tearDown(): void
    {
        (new SymfonyFilesystem())->remove($this->mediaRoot);
    }

    public function testOriginalOptionDoesNotRestoreABlacklistedExtension()
    {
        file_put_contents($this->mediaRoot . '/abc123/5f0c1a.txt', '<?php echo "pwned";');

        $media = new Media();
        $media->setUuid('abc123');
        $media->setOriginalFilename('shell.php');
        $media->setUrl('/uploads/media/abc123/5f0c1a.txt');
        $media->setLocation('local');
        $media->setDeleted(true);

        $this->runCommand($media, ['--original' => true]);

        $this->assertSame('/uploads/media/abc123/shell.txt', $media->getUrl());
        $this->assertFileExists($this->mediaRoot . '/abc123/shell.txt');
        $this->assertFileDoesNotExist($this->mediaRoot . '/abc123/shell.php');
    }

    public function testOriginalOptionRestoresTheOriginalFileName()
    {
        file_put_contents($this->mediaRoot . '/abc123/5f0c1a.jpg', 'dummy content');

        $media = new Media();
        $media->setUuid('abc123');
        $media->setOriginalFilename('Holiday.JPG');
        $media->setUrl('/uploads/media/abc123/5f0c1a.jpg');
        $media->setLocation('local');
        $media->setDeleted(true);

        $this->runCommand($media, ['--original' => true]);

        $this->assertSame('/uploads/media/abc123/holiday.jpg', $media->getUrl());
        $this->assertFileExists($this->mediaRoot . '/abc123/holiday.jpg');
    }

    private function runCommand(Media $media, array $input): void
    {
        $handler = new FileHandler(0, new MimeTypes());
        $handler->setSlugifier(new Slugifier());
        $handler->setMediaPath('/uploads/media/');
        $handler->setBlacklistedExtensions(['php']);
        $handler->setFileSystem(new Filesystem(new Local($this->mediaRoot, true)));

        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findAll')->willReturn([$media]);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        $mediaManager = $this->createMock(MediaManager::class);
        $mediaManager->method('getHandler')->willReturn($handler);

        (new CommandTester(new RenameSoftDeletedCommand($em, $mediaManager)))->execute($input);
    }
}
