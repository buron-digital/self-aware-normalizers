<?php

declare(strict_types=1);

namespace BuronDigital\SelfAwareNormalizers\Test\DoctrineKernel\OtherPackage;

use BuronDigital\SelfAwareNormalizers\Serializer\StringNormalizable;

/**
 * Value object of another package that registers its Doctrine type itself (only through the type configuration of the DoctrineBundle),
 * like buron-digital/date-time-precision does. Not in the implementation directories of the DoctrineTestKernel.
 */
final readonly class RiderName implements StringNormalizable
{
    public function __construct(
        public string $name,
    ) {
    }

    #[\Override]
    public static function denormalize(string $data): self
    {
        return new self($data);
    }

    #[\Override]
    public function normalize(): string
    {
        return $this->name;
    }
}
