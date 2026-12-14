<?php
declare(strict_types=1);

namespace Loxya\PHPStan;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Loxya\PHPStan\Reflection\BuilderMethodReflection;
use Loxya\PHPStan\Reflection\DummyParameter;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\MethodsClassReflectionExtension;
use PHPStan\Reflection\ParametersAcceptor;
use PHPStan\ShouldNotHappenException;
use PHPStan\Type\BooleanType;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\Generic\TemplateObjectType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;

/**
 * Stub de support PHPStan pour :
 * - Les méthodes de scope Eloquent (`scopeSearch($builder, $term)` => `search($term)`).
 * - Les macros de suppression soft (`withTrashed()`, `onlyTrashed()`, `withoutTrashed()`, `restore()`).
 * - Le tri des relations pivot (`orderByPivot()`).
 *
 * Eloquent ajoute ces méthodes au query-builder via `__call` à l'exécution :
 * Elles sont donc invisibles pour PHPStan. On les re-expose sur `Builder<[Model]>`.
 */
final class ScopeAndMacroSupport implements MethodsClassReflectionExtension
{
    private const array SUPPORTED_MACROS = [
        'withTrashed',
        'onlyTrashed',
        'withoutTrashed',
        'restore',
        'orderByPivot',
    ];

    public function hasMethod(ClassReflection $classReflection, string $methodName): bool
    {
        // - Uniquement certaines méthodes du query-builder Eloquent...
        if (!$classReflection->is(EloquentBuilder::class)) {
            return false;
        }

        // - ... et plus précisément, les scopes et certains macros.
        return (
            \in_array($methodName, self::SUPPORTED_MACROS, true) ||
            $this->findScopeMethod($classReflection, $methodName) !== null
        );
    }

    public function getMethod(ClassReflection $classReflection, string $methodName): MethodReflection
    {
        $isMacro = \in_array($methodName, self::SUPPORTED_MACROS, true);

        // - `restore()` renvoie le nombre de lignes affectées.
        if ($isMacro && $methodName === 'restore') {
            return new BuilderMethodReflection($methodName, $classReflection, [], new IntegerType(), isVariadic: false);
        }

        // - Récupère le `Builder<[Model]>` (ou, à défaut, le `Build<Model>`).
        $modelType = $this->resolveModelType($classReflection);
        $builderType = match (true) {
            $classReflection->getName() !== EloquentBuilder::class => (
                new ObjectType($classReflection->getName())
            ),
            $modelType !== null => (
                new GenericObjectType(EloquentBuilder::class, [$modelType])
            ),
            default => (
                new ObjectType(EloquentBuilder::class)
            ),
        };

        if ($isMacro) {
            $parameters = match ($methodName) {
                'withTrashed' => [
                    new DummyParameter(
                        name: 'withTrashed',
                        type: new BooleanType(),
                        optional: true,
                        variadic: false,
                        defaultValue: new ConstantBooleanType(true),
                    ),
                ],
                'orderByPivot' => [
                    new DummyParameter(
                        name: 'column',
                        type: new StringType(),
                        optional: false,
                        variadic: false,
                    ),
                    new DummyParameter(
                        name: 'direction',
                        type: new StringType(),
                        optional: true,
                        variadic: false,
                        defaultValue: new ConstantStringType('asc'),
                    ),
                ],
                default => [],
            };
            return new BuilderMethodReflection($methodName, $classReflection, $parameters, $builderType, isVariadic: false);
        }

        $scopeMethod = $this->findScopeMethod($classReflection, $methodName);
        if ($scopeMethod === null) {
            throw new ShouldNotHappenException();
        }

        $parameters = $scopeMethod->getParameters();

        // - On retire le premier paramètre du scope (le `$query` injecté par Eloquent).
        \array_shift($parameters);

        return new BuilderMethodReflection(
            $methodName,
            $classReflection,
            \array_values($parameters),
            $builderType,
            $scopeMethod->isVariadic(),
        );
    }

    private function findScopeMethod(ClassReflection $classReflection, string $methodName): ParametersAcceptor|null
    {
        $modelType = $this->resolveModelType($classReflection);
        if ($modelType === null) {
            return null;
        }

        $scopeName = \sprintf('scope%s', \ucfirst($methodName));
        foreach ($modelType->getObjectClassReflections() as $modelReflection) {
            if ($modelReflection->hasNativeMethod($scopeName)) {
                return $modelReflection->getNativeMethod($scopeName)->getVariants()[0];
            }
        }

        return null;
    }

    private function resolveModelType(ClassReflection $classReflection): Type|null
    {
        $reflection = $classReflection;

        do {
            $modelType = $reflection->getActiveTemplateTypeMap()->getType('TModel');
            if ($modelType !== null) {
                return $modelType instanceof TemplateObjectType
                    ? $modelType->getBound()
                    : $modelType;
            }
            $reflection = $reflection->getParentClass();
        } while ($reflection !== null);

        return null;
    }
}
