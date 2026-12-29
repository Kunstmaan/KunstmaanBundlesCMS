<?php

namespace Kunstmaan\AdminBundle\Toolbar;

use Kunstmaan\AdminBundle\Helper\Toolbar\AbstractDataCollector;
use Kunstmaan\AdminBundle\Helper\VersionCheck\VersionChecker;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class BundleVersionDataCollector extends AbstractDataCollector
{
    /** @var VersionChecker */
    private $versionChecker;

    /** @var AdapterInterface */
    private $cache;

    public function __construct(VersionChecker $versionChecker, AdapterInterface $cache)
    {
        $this->versionChecker = $versionChecker;
        $this->cache = $cache;
    }

    /**
     * @return array
     */
    public function getAccessRoles()
    {
        return ['ROLE_SUPER_ADMIN'];
    }

    /**
     * @return array
     */
    public function collectData()
    {
        try {
            $this->versionChecker->periodicallyCheck();
        } catch (\Exception $e) {
            return ['data' => false];
        }

        $cacheItem = $this->cache->getItem(VersionChecker::CACHE_KEY);
        $collectorData = [];
        if ($cacheItem->isHit()) {
            $collectorData = $cacheItem->get() ?? [];
        }

        return [
            'data' => $collectorData,
        ];
    }

    /**
     * @return void
     */
    public function collect(Request $request, Response $response, ?\Throwable $exception = null)
    {
        if (!$this->isEnabled()) {
            $this->data = [];
        } else {
            $this->data = $this->collectData();
        }
    }

    /**
     * Gets the data for template
     *
     * @return array The request events
     */
    public function getTemplateData()
    {
        return $this->data;
    }

    /**
     * @return string
     */
    public function getName()
    {
        return 'kuma_bundle_versions';
    }

    /**
     * @return bool
     */
    public function isEnabled()
    {
        return $this->versionChecker->isEnabled();
    }

    /**
     * @return void
     */
    public function reset()
    {
        $this->data = [];
    }
}
