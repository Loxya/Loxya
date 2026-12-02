<?php
declare(strict_types=1);

namespace Loxya\PHPStan;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Loxya\PHPStan\Reflection\DummyParameter;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Type\ClosureType;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\MethodParameterClosureTypeExtension;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;

/**
 * Stub de support PHPStan pour :
 * - Le premier paramètre (`$builder`) des closures de requête sur relation (`whereHas`, `has`, ...)
 *   (e.g. `whereHas('materials', fn ($builder) => ...)`)
 *
 * À partir du nom de la relation passé en argument (y compris notation dots (e.g. `'materials.units'`)),
 * résout le modèle visé et type la closure en `Builder<[Model]>`, pour que les scopes appelés dedans
 * soient reconnus.
 */
final class RelationClosureSupport implements MethodParameterClosureTypeExtension
{
    private const array RELATION_METHODS = [
        'has',
        'orHas',
        'doesntHave',
        'orDoesntHave',
        'whereHas',
        'orWhereHas',
        'whereDoesntHave',
        'orWhereDoesntHave',
    ];

    public function isMethodSupported(MethodReflection $methodReflection, ParameterReflection $parameter): bool
    {
        // - Uniquement les méthodes de relation du query-builder Eloquent...
        $isSupportedMethod = (
            $methodReflection->getDeclaringClass()->is(EloquentBuilder::class) &&
            \in_array($methodReflection->getName(), self::RELATION_METHODS, true)
        );
        if (!$isSupportedMethod) {
            return false;
        }

        // - ... et en particulier le paramètre callback de celles-ci.
        return $parameter->getName() === 'callback';
    }

    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        ParameterReflection $parameter,
        Scope $scope,
    ): Type|null {
        $args = $methodCall->getArgs();
        if (empty($args)) {
            return null;
        }

        // - Tente de récupérer le "chemin" de la relation (e.g. `materials`, `material.units`)
        //   via le premier paramètre, sous forme de chaîne "résolue".
        $rawRelationPath = $scope->getType($args[0]->value)->getConstantStrings();
        if (\count($rawRelationPath) !== 1) {
            return null;
        }
        $relationPath = $rawRelationPath[0]->getValue();

        // - Modèle de départ : le `TModel` du builder appelant, ou le `TRelatedModel` lorsque
        //   l'appel se fait directement sur une relation (ex. `$cart->materials()->whereHas(...)`).
        $calledOnType = $scope->getType($methodCall->var);
        $modelType = $calledOnType->getTemplateType(EloquentBuilder::class, 'TModel');
        if (empty($modelType->getObjectClassReflections())) {
            $modelType = $calledOnType->getTemplateType(Relation::class, 'TRelatedModel');
        }

        // - On suit le chemin des relations.
        foreach (\explode('.', $relationPath) as $segment) {
            if (!$modelType->hasMethod($segment)->yes()) {
                return null;
            }

            $relationReturnType = $modelType->getMethod($segment, $scope)->getVariants()[0]->getReturnType();
            $modelType = $relationReturnType->getTemplateType(Relation::class, 'TRelatedModel');
        }

        // - Si on a pas réussi à résoudre le modèle, on n'intervient pas.
        if (empty($modelType->getObjectClassReflections())) {
            return null;
        }

        $builderType = new GenericObjectType(EloquentBuilder::class, [$modelType]);
        return new ClosureType(
            [new DummyParameter('query', $builderType, optional: false, variadic: false)],
            new MixedType(),
            variadic: false,
        );
    }
}
