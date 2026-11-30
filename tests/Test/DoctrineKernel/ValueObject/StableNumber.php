<?php

declare(strict_types=1);

namespace BuronDigital\SelfAwareNormalizers\Test\DoctrineKernel\ValueObject;

use BuronDigital\SelfAwareNormalizers\Serializer\IntNormalizable;

/**
 * Only registered by the DoctrineTestKernel, so the global type registry of the other tests doesn't know its type.
 */
final readonly class StableNumber implements IntNormalizable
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
