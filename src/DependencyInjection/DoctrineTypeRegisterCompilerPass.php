<?php

declare(strict_types=1);

namespace BuronDigital\SelfAwareNormalizers\DependencyInjection;

use BuronDigital\SelfAwareNormalizers\Doctrine\ArrayNormalizableThroughLookupType;
use BuronDigital\SelfAwareNormalizers\Doctrine\BoolNormalizableThroughLookupType;
use BuronDigital\SelfAwareNormalizers\Doctrine\FloatNormalizableThroughLookupType;
use BuronDigital\SelfAwareNormalizers\Doctrine\IntNormalizableThroughLookupType;
use BuronDigital\SelfAwareNormalizers\Doctrine\StringNormalizableThroughLookupType;
use BuronDigital\SelfAwareNormalizers\Serializer\ArrayNormalizable;
use BuronDigital\SelfAwareNormalizers\Serializer\BoolNormalizable;
use BuronDigital\SelfAwareNormalizers\Serializer\FloatNormalizable;
use BuronDigital\SelfAwareNormalizers\Serializer\IntNormalizable;
use BuronDigital\SelfAwareNormalizers\Serializer\StringNormalizable;
use Doctrine\DBAL\Types\Type;
use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * Added with the priority -5 of the type "before optimization" (see SelfAwareNormalizersBundle): after the compiler passes of other
 * bundles with the default priority 0 (e.g. buron-digital/date-time-precision), which add their types to the type configuration, and
 * before the RegisterDbalTypePass of the DoctrineBundle (priority -10), which reads the type configuration and the tagged services.
 *
 * @internal
 *
 * @codeCoverageIgnore
 */
final readonly class DoctrineTypeRegisterCompilerPass implements CompilerPassInterface
{
    private const string TYPE_DEFINITION_PARAMETER = 'doctrine.dbal.connection_factory.types';
    private const string TYPE_NAME_METHOD_NAME = 'getTypeName';
    private const string PHP_FILE_PATTERN = '/\.php$/';
    private const string DBAL_TYPE_TAG = 'doctrine.dbal.type';
    private const string TYPE_SERVICE_ID_PREFIX = 'self_aware_normalizers.doctrine_type.';

    /**
     * Types that look up the class they convert through their name in the global type registry unless they get the class.
     */
    private const array LOOKUP_TYPE_CLASSES = [
        StringNormalizableThroughLookupType::class,
        ArrayNormalizableThroughLookupType::class,
        BoolNormalizableThroughLookupType::class,
        FloatNormalizableThroughLookupType::class,
        IntNormalizableThroughLookupType::class,
    ];

    /**
     * Only exists from doctrine/doctrine-bundle 3.4 on. From that version on, services tagged with "doctrine.dbal.type" are registered
     * as the instances built by the container (on the type provider of each connection with doctrine/dbal 4.6 and doctrine/orm 3.8 or
     * without the ORM, otherwise in the global type registry). Before, the tag marked resources whose class was registered without
     * arguments, and a service with the tag broke the build of the container.
     */
    private const string DOCTRINE_BUNDLE_3_4_CLASS = 'Doctrine\\Bundle\\DoctrineBundle\\Dbal\\TypeProviderGlobalFallback';

    /**
     * @param bool|null $registerTypeServices Whether the types are registered as services that know the class they convert as well.
     *                                        Detected through the version of doctrine/doctrine-bundle when null.
     */
    public function __construct(
        private ?bool $registerTypeServices = null,
    ) {
    }

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        /**
         * @var array<string, array{class: class-string}> $typeDefinitions
         */
        $typeDefinitions = $container->getParameter(self::TYPE_DEFINITION_PARAMETER);

        /**
         * @var list<string> $interfaceDirectories
         */
        $interfaceDirectories = $container->getParameter(Configuration::IMPLEMENTATION_DIRECTORIES_CONFIGURATION_PARAMETER);

        $registerTypeServices = $this->registerTypeServices ?? class_exists(self::DOCTRINE_BUNDLE_3_4_CLASS);
        $typeNamesOfTaggedServices = $registerTypeServices
            ? $this->findTypeNamesOfTaggedServices($container)
            : [];

        foreach ($interfaceDirectories as $interfaceDirectory) {
            // Rebuild the container when files in the directory are added, changed or removed.
            $container->addResource(new DirectoryResource($interfaceDirectory, self::PHP_FILE_PATTERN));

            $classes = $this->findClassesImplementingInterfacesInDirectory($interfaceDirectory);

            foreach ($classes as $implementation) {
                $className = $implementation['className'];
                $typeClass = match ($implementation['interface']) {
                    StringNormalizable::class => StringNormalizableThroughLookupType::class,
                    ArrayNormalizable::class => ArrayNormalizableThroughLookupType::class,
                    BoolNormalizable::class => BoolNormalizableThroughLookupType::class,
                    FloatNormalizable::class => FloatNormalizableThroughLookupType::class,
                    IntNormalizable::class => IntNormalizableThroughLookupType::class,
                };

                if (array_key_exists($className, $typeDefinitions)) {
                    continue;
                }

                // The class is registered by the type configuration of the DoctrineBundle, which puts the types into the global type
                // registry, so they stay available for code that resolves them there (e.g. through Type::getType()). That type instance
                // looks up its class through its name in the global type registry.
                $typeDefinitions[$className] = ['class' => $typeClass];
            }
        }

        /**
         * @var list<string> $doctrineTypeDirectories
         */
        $doctrineTypeDirectories = $container->getParameter(Configuration::DOCTRINE_TYPE_DIRECTORIES_CONFIGURATION_PARAMETER);

        foreach ($doctrineTypeDirectories as $doctrineTypeDirectory) {
            // Rebuild the container when files in the directory are added, changed or removed.
            $container->addResource(new DirectoryResource($doctrineTypeDirectory, self::PHP_FILE_PATTERN));

            $classes = $this->findTypesInDirectory($doctrineTypeDirectory);

            foreach ($classes as $type) {
                $typeName = $type['name'];
                $typeClass = $type['class'];

                if (array_key_exists($typeName, $typeDefinitions)) {
                    continue;
                }

                $typeDefinitions[$typeName] = ['class' => $typeClass];
            }
        }

        $container->setParameter(self::TYPE_DEFINITION_PARAMETER, $typeDefinitions);

        if ($registerTypeServices) {
            $this->registerLookupTypesAsServices($container, $typeDefinitions, $typeNamesOfTaggedServices);
        }
    }

    /**
     * Registers every lookup type of the type configuration as a service that knows the class it converts. Not only the types of the
     * implementation directories, but also the ones configured by the app (doctrine.yaml) or other bundles (e.g. by
     * buron-digital/date-time-precision through a compiler pass).
     *
     * The service takes precedence over the type configuration where the DoctrineBundle resolves the types (the type provider of each
     * connection or the global type registry). It knows the class it converts, so it doesn't depend on the deprecated lookup of its name
     * in the global type registry, which doesn't find instances of the type provider of a connection or of a previous container (after a
     * reboot of the kernel).
     *
     * Every lookup type of the configuration needs the service: the DoctrineBundle builds the type provider of a connection from the
     * configured types and the tagged services. As soon as there is a single tagged service, it gets a service locator of its own
     * (instead of sharing the one of the global type registry) with instances of its own of the configured types. Those instances
     * aren't registered in the global type registry, so without the class they can't convert anything.
     *
     * @param array<string, array{class: string}> $typeDefinitions
     * @param array<string, true>                 $typeNamesOfTaggedServices
     */
    private function registerLookupTypesAsServices(
        ContainerBuilder $container,
        array $typeDefinitions,
        array $typeNamesOfTaggedServices,
    ): void {
        foreach ($typeDefinitions as $typeName => $typeDefinition) {
            // Types tagged by the app or other bundles (e.g. with #[AsDbalType]) take precedence
            if (array_key_exists($typeName, $typeNamesOfTaggedServices)) {
                continue;
            }

            // The lookup types only convert the class of their type name
            if (!class_exists($typeName)) {
                continue;
            }

            // The class might still be a parameter placeholder at this stage
            $typeClass = $container->getParameterBag()->resolveValue($typeDefinition['class']);
            if (!is_string($typeClass)
                || !self::isLookupType($typeClass)
            ) {
                continue;
            }

            $container->setDefinition(
                self::TYPE_SERVICE_ID_PREFIX.$typeName,
                new Definition($typeClass, [$typeName])
                    ->setPublic(false)
                    ->addTag(self::DBAL_TYPE_TAG, [
                        'type_name' => $typeName,
                    ]),
            );
        }
    }

    private static function isLookupType(string $typeClass): bool
    {
        foreach (self::LOOKUP_TYPE_CLASSES as $lookupTypeClass) {
            if (is_a($typeClass, $lookupTypeClass, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Type names of the services the app or other bundles tagged as types themselves. They take precedence, like the types configured
     * in the doctrine.yaml.
     *
     * @return array<string, true>
     */
    private function findTypeNamesOfTaggedServices(ContainerBuilder $container): array
    {
        $typeNames = [];
        foreach ($container->findTaggedServiceIds(self::DBAL_TYPE_TAG) as $id => $tags) {
            /**
             * @var array{type_name?: string} $tag
             */
            foreach ($tags as $tag) {
                $typeNames[$tag['type_name'] ?? $id] = true;
            }
        }

        return $typeNames;
    }

    /**
     * @return \Generator<int, array{interface: class-string, className: string}>
     */
    private function findClassesImplementingInterfacesInDirectory(string $pathToDoctrineTypeDirectory): iterable
    {
        $classNames = ConstructFinder::findClassNames($pathToDoctrineTypeDirectory);
        foreach ($classNames as $className) {
            $reflectionClass = new \ReflectionClass($className);

            if ($reflectionClass->implementsInterface(StringNormalizable::class)) {
                yield [
                    'interface' => StringNormalizable::class,
                    'className' => $className,
                ];
                continue;
            }

            if ($reflectionClass->implementsInterface(ArrayNormalizable::class)) {
                yield [
                    'interface' => ArrayNormalizable::class,
                    'className' => $className,
                ];
                continue;
            }

            if ($reflectionClass->implementsInterface(BoolNormalizable::class)) {
                yield [
                    'interface' => BoolNormalizable::class,
                    'className' => $className,
                ];
                continue;
            }

            if ($reflectionClass->implementsInterface(FloatNormalizable::class)) {
                yield [
                    'interface' => FloatNormalizable::class,
                    'className' => $className,
                ];
                continue;
            }

            if ($reflectionClass->implementsInterface(IntNormalizable::class)) {
                yield [
                    'interface' => IntNormalizable::class,
                    'className' => $className,
                ];
            }
        }

        $enumNames = ConstructFinder::findEnumNames($pathToDoctrineTypeDirectory);
        foreach ($enumNames as $enumName) {
            $reflectionEnum = new \ReflectionEnum($enumName);

            /**
             * @psalm-suppress TypeDoesNotContainType
             */
            if ($reflectionEnum->implementsInterface(StringNormalizable::class)) {
                yield [
                    'interface' => StringNormalizable::class,
                    'className' => $enumName,
                ];
            }

            /**
             * @psalm-suppress TypeDoesNotContainType
             */
            if ($reflectionEnum->implementsInterface(IntNormalizable::class)) {
                yield [
                    'interface' => IntNormalizable::class,
                    'className' => $enumName,
                ];
            }
        }
    }

    /**
     * @return \Generator<int, array{class: class-string, name: string}>
     */
    private function findTypesInDirectory(string $pathToDoctrineTypeDirectory): iterable
    {
        $classNames = ConstructFinder::findClassNames($pathToDoctrineTypeDirectory);

        foreach ($classNames as $className) {
            $reflection = new \ReflectionClass($className);
            if (!$reflection->isSubclassOf(Type::class)) {
                continue;
            }

            // Don't register parent types
            if ($reflection->isAbstract()) {
                continue;
            }

            // Only register types that have the relevant method
            if (!$reflection->hasMethod(self::TYPE_NAME_METHOD_NAME)) {
                continue;
            }

            $typeName = call_user_func([$className, self::TYPE_NAME_METHOD_NAME]);

            yield [
                'class' => $reflection->getName(),
                'name' => $typeName,
            ];
        }
    }
}
