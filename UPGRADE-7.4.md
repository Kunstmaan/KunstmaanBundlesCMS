UPGRADE FROM 7.3 to 7.4
========================

AdminBundle
-----------

- The bundle version check no longer posts installation data (host, project name, installed bundles) to
  `kunstmaancms.be`, which stopped working. The released versions of each installed `kunstmaan/*` package
  are now fetched from the static Packagist metadata (`https://repo.packagist.org/p2/<package>.json`) and
  compared locally against the versions in your `composer.lock`.

  The `version_checker.url` parameter now contains a `%s` placeholder for the package name and is requested
  with a `GET` request. If you overrode this parameter, update it accordingly (for example to point to a
  private Packagist or Satis mirror). The check can still be disabled with the `version_checker.enabled`
  parameter.

- A missing or invalid `composer.lock` no longer breaks the admin login or the toolbar. The error is logged on login.

- The `VersionChecker` now uses the Symfony HttpClient instead of Guzzle.
  - The `$requestStack` and `$websiteTitle` constructor arguments of
    `Kunstmaan\AdminBundle\Helper\VersionCheck\VersionChecker` are deprecated and will be removed in 8.0.
    Not passing a `Symfony\Contracts\HttpClient\HttpClientInterface` as the new last argument is deprecated
    and will be required in 8.0.

    Before:
    ```php
    $versionChecker = new VersionChecker($cache, $translator, $requestStack, $webserviceUrl, $cacheTimeframe, $enabled, $projectDir, $websiteTitle);
    ```

    After:
    ```php
    $versionChecker = new VersionChecker($cache, $translator, $webserviceUrl, $cacheTimeframe, $enabled, $projectDir, $httpClient);
    ```

    If you redefined the `kunstmaan_admin.versionchecker` service, update its arguments accordingly.
  - `VersionChecker::getClient()` and `VersionChecker::setClient()` are deprecated and will be removed in 8.0.
    `setClient()` no longer has any effect.
  - The `guzzlehttp/guzzle` dependency will be removed in 8.0. Require it in your project if you rely on it.
