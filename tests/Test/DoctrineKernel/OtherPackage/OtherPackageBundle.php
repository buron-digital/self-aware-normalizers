<?php

declare(strict_types=1);

namespace BuronDigital\SelfAwareNormalizers\Test\DoctrineKernel\OtherPackage;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Bundle of another package that registers a type of its own, added (like buron-digital/date-time-precision) with the default type and
 * priority of compiler passes and registered after the SelfAwareNormalizersBundle.
 */
final class OtherPackageBundle extends Bundle
{
    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new OtherPackageDoctrineTypeRegisterCompilerPass());
    }
}
