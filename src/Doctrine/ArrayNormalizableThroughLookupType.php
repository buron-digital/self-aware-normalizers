<?php

declare(strict_types=1);

namespace BuronDigital\SelfAwareNormalizers\Doctrine;

use BuronDigital\SelfAwareNormalizers\Serializer\ArrayNormalizable;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

final class ArrayNormalizableThroughLookupType extends Type
{
    /**
     * @var class-string<ArrayNormalizable>|null
     */
    private ?string $className;

    /**
     * The bundle passes the class the type converts to the types it registers. Without it (e.g. for a type registered with only its
     * class), the class is looked up through the name the type instance is registered under in the global type registry. That lookup
     * is deprecated since doctrine/dbal 4.6 and only finds the instance that is registered there.
     *
     * @param class-string<ArrayNormalizable>|null $className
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

        return $platform->getJsonbTypeDeclarationSQL($column);
    }

    /**
     * @param ?string $value
     */
    #[\Override]
    public function convertToPHPValue($value, AbstractPlatform $platform): ?ArrayNormalizable
    {
        if ($value === null) {
            return null;
        }

        $className = $this->getClassName();

        $array = json_decode($value, true, 512, JSON_THROW_ON_ERROR);

        return $className::denormalize($array);
    }

    /**
     * @param ?ArrayNormalizable $value
     */
    #[\Override]
    public function convertToDatabaseValue($value, AbstractPlatform $platform): ?string
    {
        if ($value === null) {
            return null;
        }

        $array = $value->normalize();

        return json_encode($array, JSON_THROW_ON_ERROR);
    }

    /**
     * Without a class name from the constructor, the class name is looked up once per type instance, as the lookup in the global type
     * registry is expensive and deprecated since doctrine/dbal 4.6 (every call triggers a deprecation).
     *
     * @return class-string<ArrayNormalizable>
     */
    private function getClassName(): string
    {
        return $this->className ??= $this->lookupClassName();
    }

    /**
     * Only finds the type instance that is registered in the global type registry. The types of the type provider of a connection
     * (doctrine/doctrine-bundle 3.4 with doctrine/dbal 4.6) or of a previous container (after a reboot of the kernel) aren't.
     *
     * @return class-string<ArrayNormalizable>
     */
    private function lookupClassName(): string
    {
        /**
         * @var class-string<ArrayNormalizable> $className
         */
        $className = self::lookupName($this);
        if (!class_exists($className)) {
            throw new Exception\InvalidTypeName($className);
        }

        return $className;
    }
}
