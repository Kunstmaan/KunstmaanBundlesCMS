<?php

namespace Kunstmaan\AdminBundle\Helper\VersionCheck;

use GuzzleHttp\Client;
use Kunstmaan\AdminBundle\Helper\VersionCheck\Exception\ParseException;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class VersionChecker
{
    public const CACHE_KEY = 'version_check';

    private const FAILURE_CACHE_TIMEFRAME = 300;
    private const MAX_CONCURRENT_REQUESTS = 10;
    private const USER_AGENT = 'KunstmaanBundlesCMS (+https://github.com/Kunstmaan/KunstmaanBundlesCMS)';

    /** @var AdapterInterface */
    private $cache;

    /** @var string */
    private $webserviceUrl;

    /** @var int */
    private $cacheTimeframe;

    /** @var bool */
    private $enabled;

    /** @var HttpClientInterface */
    private $httpClient;

    /** @var TranslatorInterface */
    private $translator;

    /** @var string */
    private $projectDir;

    /**
     * @param string              $webserviceUrl
     * @param int                 $cacheTimeframe
     * @param bool                $enabled
     * @param string              $projectDir
     * @param HttpClientInterface $httpClient
     */
    public function __construct(
        AdapterInterface $cache,
        TranslatorInterface $translator,
        /* string */ $webserviceUrl,
        /* int */ $cacheTimeframe,
        /* bool */ $enabled,
        /* string */ $projectDir,
        /* HttpClientInterface */ $httpClient = null,
    ) {
        if ($webserviceUrl instanceof RequestStack) {
            trigger_deprecation('kunstmaan/admin-bundle', '7.4', 'The "$requestStack" and "$websiteTitle" arguments of "%s()" are deprecated and will be removed in 8.0.', __METHOD__);

            $webserviceUrl = $cacheTimeframe;
            $cacheTimeframe = $enabled;
            $enabled = $projectDir;
            $projectDir = $httpClient;
            $httpClient = \func_num_args() > 8 ? func_get_arg(8) : null;
        }

        if (!$httpClient instanceof HttpClientInterface) {
            trigger_deprecation('kunstmaan/admin-bundle', '7.4', 'Not passing a "%s" as the "$httpClient" argument of "%s()" is deprecated and will be required in 8.0.', HttpClientInterface::class, __METHOD__);
        }

        $this->cache = $cache;
        $this->translator = $translator;
        $this->webserviceUrl = $webserviceUrl;
        $this->cacheTimeframe = $cacheTimeframe;
        $this->enabled = $enabled;
        $this->projectDir = $projectDir;
        $this->httpClient = $httpClient ?? HttpClient::create();
    }

    /**
     * Check that the version check is enabled.
     *
     * @return bool
     */
    public function isEnabled()
    {
        return $this->enabled;
    }

    /**
     * Check if we recently did a version check, if not do one now.
     *
     * @throws ParseException
     */
    public function periodicallyCheck()
    {
        if (!$this->isEnabled()) {
            return;
        }

        $cacheItem = $this->cache->getItem(self::CACHE_KEY);
        if (!$cacheItem->isHit()) {
            $this->check();
        }
    }

    /**
     * Get the version details of the installed bundles from the package repository.
     *
     * @return array|false|null a list of bundles if available
     *
     * @throws ParseException
     */
    public function check()
    {
        if (!$this->isEnabled()) {
            return;
        }

        $bundles = $this->parseComposer();

        $data = [];
        $failures = 0;
        foreach (array_chunk($bundles, self::MAX_CONCURRENT_REQUESTS) as $chunk) {
            $isUnavailable = $failures > 0 && $failures === \count($data);

            $responses = [];
            foreach ($chunk as $bundle) {
                $responses[$bundle['name']] = $isUnavailable ? null : $this->requestPackageMetadata($bundle['name']);
            }

            foreach ($chunk as $bundle) {
                $versions = $this->getPackageVersions($bundle['name'], $responses[$bundle['name']]);
                if (null === $versions) {
                    ++$failures;
                }
                $data[] = $this->resolveStatus($bundle, $versions);
            }
        }

        if ($failures === \count($bundles)) {
            $data = false;
        }

        // Save the result in the cache to make sure we don't do the check too often
        $cacheItem = $this->cache->getItem(self::CACHE_KEY);
        $cacheItem->expiresAfter($failures > 0 ? min(self::FAILURE_CACHE_TIMEFRAME, $this->cacheTimeframe) : $this->cacheTimeframe);
        $cacheItem->set($data);

        $this->cache->save($cacheItem);

        return $data;
    }

    /**
     * @deprecated since 7.4, will be removed in 8.0
     *
     * @return Client
     */
    public function getClient()
    {
        trigger_deprecation('kunstmaan/admin-bundle', '7.4', 'Method "%s" is deprecated and will be removed in 8.0.', __METHOD__);

        return new Client(['connect_timeout' => 3, 'timeout' => 1]);
    }

    /**
     * @deprecated since 7.4, will be removed in 8.0. Pass a HttpClientInterface to the constructor instead.
     *
     * @param Client $client
     */
    public function setClient($client)
    {
        trigger_deprecation('kunstmaan/admin-bundle', '7.4', 'Method "%s" is deprecated and will be removed in 8.0, pass a "%s" to the constructor instead.', __METHOD__, HttpClientInterface::class);
    }

    private function requestPackageMetadata(string $packageName): ?ResponseInterface
    {
        try {
            return $this->httpClient->request('GET', str_replace('%s', $packageName, $this->webserviceUrl), [
                'headers' => ['User-Agent' => self::USER_AGENT],
                'timeout' => 3,
                'max_duration' => 5,
            ]);
        } catch (ExceptionInterface $e) {
            return null;
        }
    }

    /**
     * @return array|null the stable versions of the package, null when the metadata could not be fetched or understood
     */
    private function getPackageVersions(string $packageName, ?ResponseInterface $response): ?array
    {
        if (null === $response) {
            return null;
        }

        try {
            if (404 === $response->getStatusCode()) {
                return [];
            }

            $metadata = $response->toArray()['packages'][$packageName] ?? null;
        } catch (ExceptionInterface $e) {
            return null;
        }

        if (!\is_array($metadata)) {
            return null;
        }

        $versions = [];
        $isReadable = [] === $metadata;
        foreach ($this->expandMinifiedVersions($metadata) as $version) {
            if (!\is_string($version['version'] ?? null)) {
                continue;
            }

            $isReadable = true;
            $versionNumber = ltrim($version['version'], 'v');
            if (!preg_match('/^\d+\.\d+\.\d+$/', $versionNumber)) {
                continue;
            }

            $reference = $version['source']['reference'] ?? null;
            $time = $version['time'] ?? null;
            $versions[] = [
                'version' => $versionNumber,
                'reference' => \is_string($reference) ? $reference : null,
                'time' => \is_string($time) && false !== date_create($time) ? $time : null,
            ];
        }

        return $isReadable ? $versions : null;
    }

    /**
     * Determine the update status of an installed bundle based on the stable versions of the package.
     */
    private function resolveStatus(array $bundle, ?array $versions): array
    {
        $installedVersion = ltrim($bundle['version'], 'v');
        if (!$versions || !preg_match('/^\d+\.\d+\.\d+$/', $installedVersion)) {
            return $bundle + ['status' => 'UNKNOWN'];
        }

        $latest = null;
        foreach ($versions as $version) {
            if (null === $latest || version_compare($version['version'], $latest['version'], '>')) {
                $latest = $version;
            }
        }

        if (version_compare($latest['version'], $installedVersion, '<')) {
            return $bundle + ['status' => 'UNKNOWN'];
        }

        if (version_compare($latest['version'], $installedVersion, '=')) {
            return $bundle + ['status' => 'UP_TO_DATE'];
        }

        return $bundle + [
            'status' => 'TO_UPDATE',
            'new_version' => $latest['version'],
            'new_reference' => $latest['reference'],
            'new_date' => $latest['time'],
        ];
    }

    /**
     * Expand the minified composer v2 metadata, where each version only contains the keys that changed
     * compared to the previous version.
     */
    private function expandMinifiedVersions(array $versions): array
    {
        $expanded = [];
        $previous = [];
        foreach ($versions as $version) {
            if (!\is_array($version)) {
                continue;
            }

            foreach ($version as $key => $value) {
                if ('__unset' === $value) {
                    unset($previous[$key]);
                } else {
                    $previous[$key] = $value;
                }
            }

            $expanded[] = $previous;
        }

        return $expanded;
    }

    /**
     * Returns the absolute path to the composer.lock file.
     *
     * @return string
     */
    protected function getLockPath()
    {
        return $this->projectDir . '/composer.lock';
    }

    /**
     * Returns a list of composer packages.
     *
     * @return array
     *
     * @throws ParseException
     */
    protected function getPackages()
    {
        $composerPath = $this->getLockPath();
        if (!file_exists($composerPath)) {
            throw new ParseException($this->translator->trans('settings.version.composer_lock_not_found'));
        }

        $json = file_get_contents($composerPath);
        $result = json_decode($json, true);

        $errorMessage = $this->translator->trans('settings.version.error_parsing_composer');
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new ParseException($errorMessage . ' (#' . json_last_error() . ')');
        }

        if (\array_key_exists('packages', $result) && \is_array($result['packages'])) {
            return $result['packages'];
        }

        // No package list in JSON structure
        throw new ParseException($errorMessage);
    }

    /**
     * Parse the composer.lock file to get the currently used versions of the kunstmaan bundles.
     *
     * @return array
     *
     * @throws ParseException
     */
    protected function parseComposer()
    {
        $bundles = [];
        foreach ($this->getPackages() as $package) {
            if (!strncmp($package['name'], 'kunstmaan/', \strlen('kunstmaan/'))) {
                $bundles[] = [
                    'name' => $package['name'],
                    'version' => $package['version'],
                    'reference' => $package['source']['reference'] ?? null,
                ];
            }
        }

        return $bundles;
    }
}
