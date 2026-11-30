<?php

declare(strict_types=1);

namespace BuronDigital\SelfAwareNormalizers\Test\DoctrineKernel;

use BuronDigital\SelfAwareNormalizers\SelfAwareNormalizersBundle;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel;

/**
 * Kernel of an app using the automatic Doctrine types with the DoctrineBundle and an SQLite connection in memory (no database needed).
 * Without the ORM, the DoctrineBundle (from 3.4, with doctrine/dbal 4.6) gives each connection a type provider of its own, like it
 * does with doctrine/orm 3.8.
 */
final class DoctrineTestKernel extends Kernel
{
    /**
     * Unique per test run, so a container of an earlier run (with other code) is never reused.
     */
    private static ?string $runDirectory = null;

    public function __construct(
        string $environment = 'doctrine_test',
        bool $debug = true,
    ) {
        parent::__construct($environment, $debug);
    }

    /**
     * @return iterable<BundleInterface>
     */
    #[\Override]
    public function registerBundles(): iterable
    {
        return [
            new FrameworkBundle(),
            new DoctrineBundle(),
            new SelfAwareNormalizersBundle(),
        ];
    }

    #[\Override]
    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(static function (ContainerBuilder $container): void {
            $container->loadFromExtension('framework', [
                'test' => true,
                'secret' => 'test',
                'http_method_override' => false,
                'handle_all_throwables' => true,
                'php_errors' => [
                    'log' => true,
                ],
            ]);

            $container->loadFromExtension('doctrine', [
                'dbal' => [
                    'driver' => 'pdo_sqlite',
                    'memory' => true,
                ],
            ]);

            $container->loadFromExtension('self_aware_normalizers', [
                'implementation_directories' => [
                    __DIR__.'/ValueObject',
                ],
            ]);
        });
    }

    #[\Override]
    public function getProjectDir(): string
    {
        return dirname(__DIR__, 3);
    }

    #[\Override]
    public function getCacheDir(): string
    {
        return sprintf('%s/cache/%s', self::runDirectory(), $this->environment);
    }

    #[\Override]
    public function getLogDir(): string
    {
        return sprintf('%s/log', self::runDirectory());
    }

    private static function runDirectory(): string
    {
        return self::$runDirectory ??= sprintf('%s/self-aware-normalizers-doctrine-%s', sys_get_temp_dir(), bin2hex(random_bytes(4)));
    }
}
