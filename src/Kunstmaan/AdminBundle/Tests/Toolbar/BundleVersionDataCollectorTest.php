<?php

namespace Kunstmaan\AdminBundle\Tests\Toolbar;

use Kunstmaan\AdminBundle\Helper\VersionCheck\Exception\ParseException;
use Kunstmaan\AdminBundle\Helper\VersionCheck\VersionChecker;
use Kunstmaan\AdminBundle\Toolbar\BundleVersionDataCollector;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class BundleVersionDataCollectorTest extends TestCase
{
    public function testFailingVersionCheckDoesNotBreakTheToolbar()
    {
        $versionChecker = $this->createMock(VersionChecker::class);
        $versionChecker->method('isEnabled')->willReturn(true);
        $versionChecker->expects($this->once())->method('periodicallyCheck')->willThrowException(new ParseException('composer.lock not found'));

        $collector = new BundleVersionDataCollector($versionChecker, new ArrayAdapter());
        $collector->collect(new Request(), new Response());

        $this->assertSame(['data' => false], $collector->getTemplateData());
    }
}
