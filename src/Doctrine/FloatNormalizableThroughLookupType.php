<?php

declare(strict_types=1);

namespace BuronDigital\SelfAwareNormalizers\Doctrine;

use BuronDigital\SelfAwareNormalizers\Serializer\FloatNormalizable;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

final class FloatNormalizableThroughLookupType extends Type
{
    /**
     * @var class-string<FloatNormalizable>|null
     */
    private ?string $className;

    /**
     * The bundle passes the class the type converts to the types it registers. Without it (e.g. for a type registered with only its
     * class), the class is looked up through the name the type instance is registered under in the global type registry. That lookup
     * is deprecated since doctrine/dbal 4.6 and only finds the instance that is registered there.
     *
     * @param class-string<FloatNormalizable>|null $className
     *
     * @throws Exception\InvalidTypeName
     */
    public function __construct(?string $className = null)
    {
        if ($className !== null
            && !class_exists($className)
        ) {
            throw new Exception\InvalidTypeName($className);
        }

        $this->className = $className;
    }

    #[\Override]
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        $className = $this->getClassName();
        $reflectionClass = new \ReflectionClass($className);

        if ($reflectionClass->implementsInterface(NormalizableTypeWithSQLDeclaration::class)) {
            /**
             * @var NormalizableTypeWithSQLDeclaration $className
             */
            return $className::getSQLDeclaration($column, $platform);
        }

        return $platform->getFloatDeclarationSQL($column);
    }

    /**
     * @param float|string|null $value
     */
    #[\Override]
    public function convertToPHPValue($value, AbstractPlatform $platform): ?FloatNormalizable
    {
        if ($value === null) {
            return null;
        }

        $className = $this->getClassName();

        return $className::denormalize((float) $value);
    }

    /**
     * @param FloatNormalizable|float|null $value
     */
    #[\Override]
    public function convertToDatabaseValue($value, AbstractPlatform $platform): ?float
    {
        if ($value === null) {
            return null;
        }

        if (is_float($value)) {
            return $value;
        }

        return $value->normalize();
    }

    /**
     * Without a class name from the constructor, the class name is looked up once per type instance, as the lookup in the global type
     * registry is expensive and deprecated since doctrine/dbal 4.6 (every call triggers a deprecation).
     *
     * @return class-string<FloatNormalizable>
     */
    private function getClassName(): string
    {
        return $this->className ??= $this->lookupClassName();
    }

    /**
     * Only finds the type instance that is registered in the global type registry. The types of the type provider of a connection
     * (doctrine/doctrine-bundle 3.4 with doctrine/dbal 4.6) or of a previous container (after a reboot of the kernel) aren't.
     *
     * @return class-string<FloatNormalizable>
     */
    private function lookupClassName(): string
    {
        /**
         * @var class-string<FloatNormalizable> $className
         */
        $className = self::lookupName($this);
        if (!class_exists($className)) {
            throw new Exception\InvalidTypeName($className);
        }

        return $className;
    }
}
