<?php
declare(strict_types=1);

namespace Loxya\PHPStan\Reflection;

use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\PassedByReference;
use PHPStan\Type\Type;

final class DummyParameter implements ParameterReflection
{
    public function __construct(
        private string $name,
        private Type $type,
        private bool $optional,
        private bool $variadic,
        private ?Type $defaultValue = null,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isOptional(): bool
    {
        return $this->optional;
    }

    public function getType(): Type
    {
        return $this->type;
    }

    public function passedByReference(): PassedByReference
    {
        return PassedByReference::createNo();
    }

    public function isVariadic(): bool
    {
        return $this->variadic;
    }

    public function getDefaultValue(): ?Type
    {
        return $this->defaultValue;
    }
}
