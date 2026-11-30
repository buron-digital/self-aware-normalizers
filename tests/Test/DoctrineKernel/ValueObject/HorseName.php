<?php

declare(strict_types=1);

namespace BuronDigital\SelfAwareNormalizers\Test\DoctrineKernel\ValueObject;

use BuronDigital\SelfAwareNormalizers\Serializer\StringNormalizable;

/**
 * Only registered by the DoctrineTestKernel, so the global type registry of the other tests doesn't know its type.
 */
final readonly class HorseName implements StringNormalizable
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
