<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Resolver;

use Symfony\Component\Validator\Constraints as Assert;

class TestTypedDto
{
    public function __construct(
        #[Assert\Positive]
        public int $qty,
        public string $label,
    ) {
    }

    /** Reads a property a failed denormalization leaves uninitialized. */
    #[Assert\IsTrue]
    public function isLabelled(): bool
    {
        return '' !== $this->label;
    }
}
