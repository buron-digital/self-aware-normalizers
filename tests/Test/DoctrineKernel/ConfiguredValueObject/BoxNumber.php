<?php

declare(strict_types=1);

namespace BuronDigital\SelfAwareNormalizers\Test\DoctrineKernel\ConfiguredValueObject;

use BuronDigital\SelfAwareNormalizers\Serializer\IntNormalizable;

/**
 * Its type is configured by the app in the doctrine.yaml (dbal.types) of the DoctrineTestKernel. Not in the implementation directories.
 */
final readonly class BoxNumber implements IntNormalizable
{
    public function __construct(
        public int $number,
    ) {
    }

    #[\Override]
    public static function denormalize(int $data): self
    {
        return new self($data);
    }

    #[\Override]
    public function normalize(): int
    {
        return $this->number;
    }
}
