<?php

namespace Kunstmaan\GeneratorBundle\Tests\Generator;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher\PathRequestMatcher;
use Symfony\Component\Yaml\Yaml;

class SecurityConfigSkeletonTest extends TestCase
{
    /**
     * @dataProvider urlProvider
     */
    public function testAccessControl(string $file, string $publicRole, string $url, ?string $expectedRole): void
    {
        $config = Yaml::parseFile(__DIR__ . '/../../Resources/SensioGeneratorBundle/skeleton/config/' . $file);

        $role = null;
        foreach ($config['security']['access_control'] as $rule) {
            if ((new PathRequestMatcher($rule['path']))->matches(Request::create($url))) {
                $role = $rule['role'];

                break;
            }
        }

        $this->assertSame('public' === $expectedRole ? $publicRole : $expectedRole, $role);
    }

    public function urlProvider(): iterable
    {
        foreach (['security_sf5.yaml' => 'IS_AUTHENTICATED_ANONYMOUSLY', 'security_sf6.yaml' => 'PUBLIC_ACCESS'] as $file => $publicRole) {
            foreach (['', '/en'] as $prefix) {
                yield [$file, $publicRole, $prefix . '/admin', 'ROLE_ADMIN'];
                yield [$file, $publicRole, $prefix . '/admin/', 'ROLE_ADMIN'];
                yield [$file, $publicRole, $prefix . '/admin/formsubmissions/export/1.csv', 'ROLE_ADMIN'];
                yield [$file, $publicRole, $prefix . '/admin/login', 'public'];
                yield [$file, $publicRole, $prefix . '/admin/password-reset/request', 'public'];
                yield [$file, $publicRole, $prefix . '/contact', null];
                yield [$file, $publicRole, $prefix . '/administration', null];
            }
        }
    }
}
