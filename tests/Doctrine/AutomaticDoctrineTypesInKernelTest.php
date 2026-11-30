<?php

declare(strict_types=1);

namespace BuronDigital\SelfAwareNormalizers\Doctrine;

use BuronDigital\SelfAwareNormalizers\DependencyInjection\DoctrineTypeRegisterCompilerPass;
use BuronDigital\SelfAwareNormalizers\Test\DoctrineKernel\DoctrineTestKernel;
use BuronDigital\SelfAwareNormalizers\Test\DoctrineKernel\ValueObject\HorseName;
use BuronDigital\SelfAwareNormalizers\Test\DoctrineKernel\ValueObject\StableNumber;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Types\Type;
use Doctrine\Deprecations\Deprecation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The automatic Doctrine types as an app uses them: registered by the bundle and resolved through the type provider of the connection
 * of the DoctrineBundle.
 */
#[CoversClass(StringNormalizableThroughLookupType::class)]
#[CoversClass(IntNormalizableThroughLookupType::class)]
#[CoversClass(DoctrineTypeRegisterCompilerPass::class)]
final class AutomaticDoctrineTypesInKernelTest extends TestCase
{
    private const string DBAL_TYPE_REGISTRY_DEPRECATION = 'https://github.com/doctrine/dbal/pull/7342';

    /**
     * @var list<DoctrineTestKernel>
     */
    private array $kernels = [];

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->kernels as $kernel) {
            $kernel->shutdown();
        }

        $this->kernels = [];
    }

    /**
     * A reboot of the kernel (e.g. in tests that reboot it between requests) creates new type instances and puts them into the global
     * type registry of doctrine/dbal. A type instance of the previous container (e.g. still referenced by the ORM) must keep
     * converting values, even when it never converted a value before.
     */
    #[Test]
    public function type_instance_of_a_previous_kernel_still_converts_after_a_reboot(): void
    {
        // -- Arrange
        $platform = new SQLitePlatform();

        $typeOfFirstKernel = $this->typeOfConnection($this->bootKernel(), HorseName::class);

        // The second kernel creates new type instances and registers them when its connection is created
        $this->typeOfConnection($this->bootKernel(), HorseName::class);

        // -- Act
        $convertedValue = $typeOfFirstKernel->convertToPHPValue('Lucky', $platform);

        // -- Assert
        self::assertEquals(new HorseName('Lucky'), $convertedValue);
    }

    #[Test]
    public function types_of_the_connection_convert_without_lookup_in_the_global_type_registry(): void
    {
        // -- Arrange
        Deprecation::enableTrackingDeprecations();

        $platform = new SQLitePlatform();
        $connection = $this->connection($this->bootKernel());

        $deprecationsBefore = Deprecation::getTriggeredDeprecations()[self::DBAL_TYPE_REGISTRY_DEPRECATION] ?? 0;

        // -- Act
        $stringType = $connection->getConfiguration()->getTypeProvider()->get(HorseName::class);
        $intType = $connection->getConfiguration()->getTypeProvider()->get(StableNumber::class);

        $convertedString = $connection->convertToPHPValue('Lucky', HorseName::class);
        $convertedInt = $connection->convertToPHPValue(7, StableNumber::class);
        $stringSqlDeclaration = $stringType->getSQLDeclaration([], $platform);
        $intSqlDeclaration = $intType->getSQLDeclaration([], $platform);

        $deprecationsAfter = Deprecation::getTriggeredDeprecations()[self::DBAL_TYPE_REGISTRY_DEPRECATION] ?? 0;

        // -- Assert
        self::assertInstanceOf(StringNormalizableThroughLookupType::class, $stringType);
        self::assertInstanceOf(IntNormalizableThroughLookupType::class, $intType);
        self::assertEquals(new HorseName('Lucky'), $convertedString);
        self::assertEquals(new StableNumber(7), $convertedInt);
        self::assertSame('VARCHAR(255)', $stringSqlDeclaration);
        self::assertSame('INTEGER', $intSqlDeclaration);
        self::assertSame(0, $deprecationsAfter - $deprecationsBefore);
    }

    /**
     * Code resolving the types through the deprecated global type registry (e.g. Type::getType()) still finds them.
     */
    #[Test]
    public function types_are_still_available_in_the_global_type_registry(): void
    {
        // -- Arrange
        $platform = new SQLitePlatform();
        $this->connection($this->bootKernel());

        // -- Act
        $type = Type::getType(HorseName::class);
        $convertedValue = $type->convertToPHPValue('Lucky', $platform);

        // -- Assert
        self::assertInstanceOf(StringNormalizableThroughLookupType::class, $type);
        self::assertEquals(new HorseName('Lucky'), $convertedValue);
    }

    private function bootKernel(): DoctrineTestKernel
    {
        $kernel = new DoctrineTestKernel();
        $kernel->boot();

        $this->kernels[] = $kernel;

        return $kernel;
    }

    private function connection(DoctrineTestKernel $kernel): Connection
    {
        $connection = $kernel->getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function typeOfConnection(DoctrineTestKernel $kernel, string $typeName): Type
    {
        return $this->connection($kernel)->getConfiguration()->getTypeProvider()->get($typeName);
    }
}
