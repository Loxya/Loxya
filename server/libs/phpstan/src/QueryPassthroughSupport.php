<?php
declare(strict_types=1);

namespace Loxya\PHPStan;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * Stub de support PHPStan pour :
 * - La conservation du type `Builder<[Model]>` lors du chaînage des méthodes de requête
 *   déléguées au query-builder bas niveau (`whereNull()`, `orderBy()`, `whereIn()`, ...)
 */
final class QueryPassthroughSupport implements DynamicMethodReturnTypeExtension
{
    public function getClass(): string
    {
        return EloquentBuilder::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        // - Uniquement les méthodes effectivement héritées du query-builder bas niveau...
        if (!$methodReflection->getDeclaringClass()->is(QueryBuilder::class)) {
            return false;
        }

        // - ... et seulement celles qui renvoient ce même query-builder.
        $returnType = $methodReflection->getVariants()[0]->getReturnType();
        return (new ObjectType(QueryBuilder::class))->isSuperTypeOf($returnType)->yes();
    }

    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope,
    ): Type {
        // - Le builder appelant est déjà un `Builder<[Model]>` : On le conserve.
        return $scope->getType($methodCall->var);
    }
}
