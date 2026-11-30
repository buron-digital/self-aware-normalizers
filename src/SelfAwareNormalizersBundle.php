<?php

namespace BuronDigital\SelfAwareNormalizers;

use BuronDigital\SelfAwareNormalizers\DependencyInjection\DoctrineTypeRegisterCompilerPass;
use BuronDigital\SelfAwareNormalizers\DependencyInjection\KnownConstructionNormalizerCompilerPass;
use BuronDigital\SelfAwareNormalizers\DependencyInjection\KnownConstructionNormalizerProfilerPass;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * @codeCoverageIgnore
 */
final class SelfAwareNormalizersBundle extends Bundle
{
    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // After the compiler passes of other bundles with the default priority 0 (e.g. buron-digital/date-time-precision), which add
        // their types to the type configuration, so their lookup types are registered as services as well, and before the
        // RegisterDbalTypePass of the DoctrineBundle (priority -10), which reads the type configuration and the tagged services.
        $container->addCompilerPass(new DoctrineTypeRegisterCompilerPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -5);
        // Before the services are removed, so it sees the final (autowired and bound) arguments of the fallback normalizer
        $container->addCompilerPass(new KnownConstructionNormalizerCompilerPass(), PassConfig::TYPE_BEFORE_REMOVING);
        // Before the ProfilerPass of the FrameworkBundle (priority 0), which collects the data collectors
        $container->addCompilerPass(new KnownConstructionNormalizerProfilerPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
    }
}
