<?php

declare(strict_types=1);

namespace BuronDigital\SelfAwareNormalizers\DependencyInjection;

use BuronDigital\SelfAwareNormalizers\Doctrine\IntNormalizableThroughLookupType;
use BuronDigital\SelfAwareNormalizers\Doctrine\StringNormalizableThroughLookupType;
use BuronDigital\SelfAwareNormalizers\Test\ValueObject\CustomerName;
use BuronDigital\SelfAwareNormalizers\Test\ValueObject\Limit;
use BuronDigital\SelfAwareNormalizers\Test\ValueObject\SearchTerm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

#[CoversClass(DoctrineTypeRegisterCompilerPass::class)]
final class DoctrineTypeRegisterCompilerPassTest extends TestCase
{
    #[Test]
    public function process_registers_configured_directories_as_resources(): void
    {
        // -- Arrange
        $implementationDirectory = (string) realpath(__DIR__.'/../Test/ValueObject');
        $doctrineTypeDirectory = (string) realpath(__DIR__.'/../Test/Doctrine');

        $container = new ContainerBuilder();
        $container->setParameter('doctrine.dbal.connection_factory.types', []);
        $container->setParameter(Configuration::IMPLEMENTATION_DIRECTORIES_CONFIGURATION_PARAMETER, [$implementationDirectory]);
        $container->setParameter(Configuration::DOCTRINE_TYPE_DIRECTORIES_CONFIGURATION_PARAMETER, [$doctrineTypeDirectory]);

        $compilerPass = new DoctrineTypeRegisterCompilerPass();

        // -- Act
        $compilerPass->process($container);

        // -- Assert
        $directoryResources = array_values(array_filter(
            $container->getResources(),
            static fn (object $resource): bool => $resource instanceof DirectoryResource,
        ));

        self::assertEquals([
            new DirectoryResource($implementationDirectory, '/\.php$/'),
            new DirectoryResource($doctrineTypeDirectory, '/\.php$/'),
        ], $directoryResources);
    }

    #[Test]
    public function process_registers_types_as_services_with_their_class(): void
    {
        // -- Arrange
        $container = self::containerWithImplementationDirectory();

        $compilerPass = new DoctrineTypeRegisterCompilerPass(registerTypeServices: true);

        // -- Act
        $compilerPass->process($container);

        // -- Assert
        $stringTypeService = $container->getDefinition(sprintf('self_aware_normalizers.doctrine_type.%s', SearchTerm::class));
        $intTypeService = $container->getDefinition(sprintf('self_aware_normalizers.doctrine_type.%s', Limit::class));

        self::assertSame(StringNormalizableThroughLookupType::class, $stringTypeService->getClass());
        self::assertSame([SearchTerm::class], $stringTypeService->getArguments());
        self::assertSame([['type_name' => SearchTerm::class]], $stringTypeService->getTag('doctrine.dbal.type'));
        self::assertFalse($stringTypeService->isPublic());

        self::assertSame(IntNormalizableThroughLookupType::class, $intTypeService->getClass());
        self::assertSame([Limit::class], $intTypeService->getArguments());
        self::assertSame([['type_name' => Limit::class]], $intTypeService->getTag('doctrine.dbal.type'));

        // Still registered through the configuration for the global type registry
        $typeDefinitions = $container->getParameter('doctrine.dbal.connection_factory.types');
        self::assertIsArray($typeDefinitions);
        self::assertSame(['class' => StringNormalizableThroughLookupType::class], $typeDefinitions[SearchTerm::class] ?? null);
        self::assertSame(['class' => IntNormalizableThroughLookupType::class], $typeDefinitions[Limit::class] ?? null);
    }

    #[Test]
    public function process_does_not_register_types_as_services_without_support_of_the_doctrine_bundle(): void
    {
        // -- Arrange
        $container = self::containerWithImplementationDirectory();

        $compilerPass = new DoctrineTypeRegisterCompilerPass(registerTypeServices: false);

        // -- Act
        $compilerPass->process($container);

        // -- Assert
        self::assertSame([], $container->findTaggedServiceIds('doctrine.dbal.type'));

        $typeDefinitions = $container->getParameter('doctrine.dbal.connection_factory.types');
        self::assertIsArray($typeDefinitions);
        self::assertSame(['class' => StringNormalizableThroughLookupType::class], $typeDefinitions[SearchTerm::class] ?? null);
    }

    #[Test]
    public function process_does_not_register_types_as_services_that_are_registered_already(): void
    {
        // -- Arrange
        $container = self::containerWithImplementationDirectory();

        // Configured in the doctrine.yaml
        $container->setParameter('doctrine.dbal.connection_factory.types', [
            SearchTerm::class => [
                'class' => StringNormalizableThroughLookupType::class,
            ],
        ]);

        // Tagged by the app (e.g. through #[AsDbalType])
        $container->setDefinition('app.customer_name_type', new Definition(StringNormalizableThroughLookupType::class, [CustomerName::class]))
            ->addTag('doctrine.dbal.type', [
                'type_name' => CustomerName::class,
            ]);

        $compilerPass = new DoctrineTypeRegisterCompilerPass(registerTypeServices: true);

        // -- Act
        $compilerPass->process($container);

        // -- Assert
        self::assertFalse($container->hasDefinition(sprintf('self_aware_normalizers.doctrine_type.%s', SearchTerm::class)));
        self::assertFalse($container->hasDefinition(sprintf('self_aware_normalizers.doctrine_type.%s', CustomerName::class)));
        self::assertTrue($container->hasDefinition(sprintf('self_aware_normalizers.doctrine_type.%s', Limit::class)));
    }

    private static function containerWithImplementationDirectory(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('doctrine.dbal.connection_factory.types', []);
        $container->setParameter(Configuration::IMPLEMENTATION_DIRECTORIES_CONFIGURATION_PARAMETER, [
            (string) realpath(__DIR__.'/../Test/ValueObject'),
        ]);
        $container->setParameter(Configuration::DOCTRINE_TYPE_DIRECTORIES_CONFIGURATION_PARAMETER, []);

        return $container;
    }
}
