<?php
declare(strict_types=1);

namespace Loxya\Models;

use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\Database\Query\Expression as ExpressionContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection as CoreCollection;
use Loxya\Support\Address;
use Loxya\Support\Arr;
use Loxya\Support\Assert;
use Loxya\Support\Country;
use Loxya\Support\Math\Decimal;
use Loxya\Support\Validation\ValidationException;
use Loxya\Support\Validation\ValidationsException;
use Loxya\Support\Validation\Validator;

/**
 * @mixin Builder<static>
 *
 * @method static Builder<static> query()
 * @method static Builder<static> select($columns = ['*'])
 * @method static Builder<static> selectRaw(string $expression, array $bindings = [])
 * @method static Builder<static> orderBy($column, \SortDirection|string $direction = \SortDirection::Ascending)
 * @method static Builder<static> orderByDesc($column)
 * @method static Builder<static> reorder($column = null, \SortDirection|string $direction = \SortDirection::Ascending)
 * @method static Builder<static> naturalOrderBy(string|Builder<covariant Model> $column, \SortDirection|string $direction = \SortDirection::Ascending)
 * @method static Builder<static> where($column, $operator = null, $value = null, string $boolean = 'and')
 * @method static Builder<static> whereNotIn(string $column, $values, string $boolean = 'and')
 * @method static Builder<static> whereBelongsTo(Model|Collection<Model> $related, string|null $relationshipName = null, string $boolean = 'and')
 * @method static Builder<static> orWhereBelongsTo(Model|Collection<Model> $related, string|null $relationshipName = null)
 * @method static Builder<static> whereIn(string $column, $values, string $boolean = 'and', bool $not = false)
 *
 * @method static static make(array $attributes = [])
 * @method static static create(array $attributes = [])
 * @method static static forceCreate(array $attributes)
 * @method static static findOrFail($id, $columns = ['*'])
 * @method static static findOrNew($id, $columns = ['*'])
 * @method static static firstOrNew(array $attributes = [], array $values = [])
 * @method static static firstOrFail($columns = ['*'])
 * @method static static firstOrCreate(array $attributes, array $values = [])
 * @method static static firstOr($columns = ['*'], ?\Closure $callback = null)
 * @method static static firstWhere($column, $operator = null, $value = null, $boolean = 'and')
 * @method static static updateOrCreate(array $attributes, array $values = [])
 * @method static Collection|static[] get($columns = ['*'])
 * @method static CoreCollection|static[] pluck(string|ExpressionContract $column, string|null $key = null)
 * @method static static|null find($id, $columns = ['*'])
 * @method static static|null first($columns = ['*'])
 * @method static int count(string $columns = '*')
 *
 * @method static Builder<static> whereDatetimeRoundedMinutes(string $column, string $operator, string|\DateTimeInterface $value, int $precision = 15, string $rounding = 'round')
 */
abstract class BaseModel extends Model
{
    protected \Closure $validation;

    // ------------------------------------------------------
    // -
    // -    Méthodes liées à une "entity"
    // -
    // ------------------------------------------------------

    public function edit(array $data): static
    {
        $this->fill($data)->save();

        return $this->refresh();
    }

    /**
     * Retire un ou plusieurs attributs de la liste `$appends` du modèle.
     *
     * @param string|string[] $attributes
     */
    public function unappend(string|array $attributes): static
    {
        $this->setAppends(array_values(array_diff(
            $this->appends,
            is_string($attributes) ? [$attributes] : $attributes,
        )));

        return $this;
    }

    public function forceUpdate(array $attributes = []): bool
    {
        if (!$this->exists) {
            return false;
        }

        return $this
            ->forceFill($attributes)
            ->save(['validate' => false]);
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes de "repository"
    // -
    // ------------------------------------------------------

    public static function new(array $data): static
    {
        // @phpstan-ignore-next-line
        return (new static())->edit($data);
    }

    public static function includes(mixed $id, bool $withTrashed = false): bool
    {
        $isSoftDeletable = in_array(SoftDeletes::class, class_uses_recursive(static::class), true);

        return static::query()
            ->when(
                $withTrashed && $isSoftDeletable,
                static fn (Builder $query) => (
                    $query->withTrashed()
                ),
            )
            ->whereKey($id)
            ->exists();
    }

    // ------------------------------------------------------
    // -
    // -    Overwritten methods
    // -
    // ------------------------------------------------------

    #[\Override]
    public function fill(array $attributes)
    {
        $data = array_map(
            static function ($value) {
                $value = is_string($value) ? trim($value) : $value;
                return $value === '' ? null : $value;
            },
            $attributes,
        );

        return parent::fill($data);
    }

    #[\Override]
    public function fromDateTime($value)
    {
        if (empty($value)) {
            return $value;
        }

        try {
            return $this->asDateTime($value)->format($this->getDateFormat());
        } catch (InvalidFormatException $e) {
            // - On renvoi la valeur invalide pour pouvoir la valider.
            if (is_string($value)) {
                return $value;
            }
            throw $e;
        }
    }

    #[\Override]
    public function save(array $options = [])
    {
        if ($options['validate'] ?? true) {
            $this->validate();
        }

        unset($options['validate']);
        return parent::save($options);
    }

    #[\Override]
    public function originalIsEquivalent($key)
    {
        $attribute = $this->attributes[$key] ?? null;
        $original = $this->original[$key] ?? null;

        // - L'ordre des clés d'une donnée JSON n'étant
        //   pas conservé en base, il est ignoré.
        $isRawJsonComparison = (
            $this->hasCast($key, ['array', 'json']) &&
            is_string($attribute) &&
            is_string($original)
        );
        if ($isRawJsonComparison) {
            $attribute = $this->fromJson($attribute);
            $original = $this->fromJson($original);
            if (is_array($attribute) && is_array($original)) {
                return Arr::sortKeysRecursive($attribute) === Arr::sortKeysRecursive($original);
            }
        }

        return parent::originalIsEquivalent($key);
    }

    #[\Override]
    public function syncChanges()
    {
        $this->changes = [];
        foreach (array_keys($this->getAttributes()) as $key) {
            if (!$this->originalIsEquivalent($key)) {
                $this->changes[$key] = $this->getRawOriginal($key);
            }
        }
        $this->previous = array_intersect_key($this->getRawOriginal(), $this->changes);

        return $this;
    }

    /**
     * Récupère la valeur d'un attribut telle qu'elle était avant les dernières
     * modifications du modèle, ou l'ensemble des attributs précédents si aucune
     * clé n'est fournie.
     *
     * @param string|null $key     Si spécifiée, la clé de l'attribut à récupérer.
     * @param mixed       $default Valeur retournée si la clé n'existe pas.
     *
     * @return ($key is null ? array<string, mixed> : mixed)
     */
    #[\Override]
    public function getPrevious($key = null, $default = null)
    {
        $previousAttributes = array_replace($this->original, $this->changes);

        // @phpstan-ignore new.static (même implémentation que `static::getOriginal()`)
        return (new static())
            ->setRawAttributes($previousAttributes, true)
            ->getOriginalWithoutRewindingModel($key, $default);
    }

    #[\Override]
    public function __isset($key)
    {
        // NOTE: En temps normal, `isset($model)` retourne `true` uniquement si
        //       l'attribut existe et qu'il est non `null`. De notre côté on on
        //       considère que même s'il est `null`, l'attribut existe bien au
        //       niveau du modèle (ceci pour améliorer la prise en charge dans
        //       Twig, sans quoi il tente de passer par une méthode avec le même
        //       nom que l'attribut et se retrouve à retourner des relations).
        try {
            $this->getAttribute($key);
            return true;
        } catch (MissingAttributeException) {
            return false;
        }
    }

    public function __clone()
    {
        // - On rebind les règles de validation sur la nouvelle instance.
        $this->validation = $this->validation->bindTo($this, $this);
    }

    #[\Override]
    public function toArray()
    {
        return $this->attributesToArray();
    }

    #[\Override]
    protected function asJson($value, $flags = 0)
    {
        return json_encode($value, \JSON_PRESERVE_ZERO_FRACTION | $flags);
    }

    #[\Override]
    protected function mutateAttributeForArray($key, $value)
    {
        $value = parent::mutateAttributeForArray($key, $value);

        $serialize = static function ($value) use (&$serialize) {
            if ($value instanceof Decimal || $value instanceof Country) {
                return (string) $value;
            }

            if ($value instanceof Address) {
                return $value->format();
            }

            if (is_array($value)) {
                return array_map(
                    static fn ($subValue) => $serialize($subValue),
                    $value,
                );
            }

            return $value;
        };

        return $serialize($value);
    }

    // ------------------------------------------------------
    // -
    // -    Other useful methods
    // -
    // ------------------------------------------------------

    /**
     * @return array<string, \SortDirection>
     */
    private function getRawOrderableColumns(): array
    {
        if (property_exists($this, 'orderable')) {
            $orderable = $this->orderable;
        } else {
            $orderable = [$this->getKeyName()];
            if (array_key_exists('name', $this->getTableColumns())) {
                array_unshift($orderable, 'name');
            }
        }

        return Arr::mapWithKeys($orderable, function ($direction, $column) {
            if (is_int($column)) {
                return [$direction => \SortDirection::Ascending];
            }

            if (!($direction instanceof \SortDirection) || !is_string($column)) {
                throw new \LogicException(sprintf(
                    'Invalid column / direction in %s model `$orderable` property.',
                    class_basename($this),
                ));
            }
            return [$column => $direction];
        });
    }

    public function getOrderableColumns(): array
    {
        return array_keys($this->getRawOrderableColumns());
    }

    public function getDefaultOrderColumn(): string|null
    {
        return Arr::first($this->getOrderableColumns());
    }

    /**
     * @param string $column La colonne pour laquelle on veut la direction par défaut.
     *
     * @return \SortDirection La direction.
     */
    public function getDefaultOrderDirection(string $column): \SortDirection
    {
        $orderableColumns = $this->getRawOrderableColumns();
        return $orderableColumns[$column] ?? \SortDirection::Ascending;
    }

    /**
     * @return array<string, string> Chaque colonnes de la table avec son type en valeur.
     */
    public function getTableColumns(): array
    {
        static $columnTypesCaches = [];

        $connection = $this->getConnection();
        $cacheKey = sprintf('%s.%s', $connection->getDatabaseName(), $this->getTable());

        return $columnTypesCaches[$cacheKey] ??= array_column(
            $connection->getSchemaBuilder()->getColumns($this->getTable()),
            'type_name',
            'name',
        );
    }

    public function getAttributeUnsafeValue($key)
    {
        return $this->isDirty($key)
            ? $this->getAttributeFromArray($key)
            : $this->getAttributeValue($key);
    }

    // ------------------------------------------------------
    // -
    // -    Validation related
    // -
    // ------------------------------------------------------

    public function validationErrors(): array
    {
        /** @var array<string, Validator> $rules */
        $rules = ($this->validation)();
        if (empty($rules)) {
            throw new \RuntimeException("Validation rules cannot be empty.");
        }

        // - Récupère les attributs du modèle, castés (sauf les données tout juste ajoutées).
        $data = $this->addCastAttributesToArray(
            $this->getAttributes(),
            array_keys($this->getDirty()),
        );

        foreach ($data as $field => $value) {
            $castType = $this->getCasts()[$field] ?? null;
            if (is_array($value) && $castType === null && Arr::isAssoc($value)) {
                unset($data[$field]);
            }
        }

        // - Validation
        $errors = [];
        foreach ($rules as $field => $rule) {
            try {
                $rule->setName($field)->assert($data[$field] ?? null, normalized: true);
            } catch (ValidationsException $e) {
                $errors[$field] = $e->getValidationErrors();
            } catch (ValidationException $e) {
                $errors[$field] = $e->getMessage();
            }
        }

        return $errors;
    }

    public function isValid(): bool
    {
        return count($this->validationErrors()) === 0;
    }

    public function validate(): static
    {
        $errors = $this->validationErrors();
        if (count($errors) > 0) {
            throw new ValidationsException($errors);
        }
        return $this;
    }

    // ------------------------------------------------------
    // -
    // -    Query Scopes
    // -
    // ------------------------------------------------------

    /**
     * @param Builder<static>                                             $query
     * @param \Closure|ExpressionContract|Builder<covariant Model>|string $column
     * @param \SortDirection|'asc'|'desc'                                 $direction
     *
     * @return Builder<static>
     */
    protected function scopeOrderBy(
        Builder $query,
        mixed $column,
        \SortDirection|string $direction = \SortDirection::Ascending,
    ): Builder {
        // - Si le champ est textuel, on utilise un tri naturel.
        $columnType = is_string($column) ? ($this->getTableColumns()[$column] ?? null) : null;
        if (Arr::in($columnType, ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext'])) {
            return $this->scopeNaturalOrderBy($query, $column, $direction);
        }

        // - Note: On passe par le constructeur de base :
        //   `$query->orderBy` rappellerait cette méthode.
        $query->getQuery()->orderBy($column, $direction);

        return $query;
    }

    /**
     * @param Builder<static>                 $query
     * @param string|Builder<covariant Model> $column
     * @param \SortDirection|'asc'|'desc'     $direction
     *
     * @return Builder<static>
     */
    protected function scopeNaturalOrderBy(
        Builder $query,
        string|Builder $column,
        \SortDirection|string $direction = \SortDirection::Ascending,
    ): Builder {
        $baseQuery = $query->getQuery();

        $bindings = [];
        if ($column instanceof Builder) {
            $bindings = $column->getBindings();
            $expression = sprintf('(%s)', $column->toSql());
        } else {
            $expression = $baseQuery->getGrammar()
                ->wrap($this->qualifyColumn($column));
        }

        $connection = $this->getConnection();
        if ($connection instanceof MySqlConnection) {
            $isMaria = $connection->isMaria();
            $version = $connection->getServerVersion();

            // - `NATURAL_SORT_KEY` n'est disponible qu'avec MariaDB, à partir de la version 10.7.
            if ($isMaria && version_compare($version, '10.7', '>=')) {
                $expression = sprintf('NATURAL_SORT_KEY(%s)', $expression);

            // ... Ailleurs, on donne la même longueur à tous les nombres : chacun est précédé
            //     de 20 zéros, puis réduit à ses 20 derniers chiffres (sauf MySQL < 8.0 qui
            //     n'a pas `REGEXP_REPLACE`).
            } elseif ($isMaria || version_compare($version, '8.0', '>=')) {
                $expression = vsprintf(
                    <<<'SQL'
                    REGEXP_REPLACE(
                        REGEXP_REPLACE(%1$s, '([0-9]+)', '%2$s%3$s'),
                        '[0-9]*([0-9]{20})',
                        '%3$s'
                    )
                    SQL,
                    [$expression, str_repeat('0', 20), $isMaria ? '\\\\1' : '$1'],
                );
            }
        }

        $baseQuery->orderBy(new Expression($expression), $direction);
        $baseQuery->addBinding($bindings, 'order');

        return $query;
    }

    /**
     * @param Builder<static>                                             $query
     * @param \Closure|ExpressionContract|Builder<covariant Model>|string $column
     *
     * @return Builder<static>
     */
    protected function scopeOrderByDesc(Builder $query, mixed $column): Builder
    {
        return $this->scopeOrderBy($query, $column, \SortDirection::Descending);
    }

    /**
     * @param Builder<static>                                                  $query
     * @param \Closure|ExpressionContract|Builder<covariant Model>|string|null $column
     * @param \SortDirection|'asc'|'desc'                                      $direction
     *
     * @return Builder<static>
     */
    protected function scopeReorder(
        Builder $query,
        mixed $column = null,
        \SortDirection|string $direction = \SortDirection::Ascending,
    ): Builder {
        $query->getQuery()->reorder();

        return $column !== null
            ? $this->scopeOrderBy($query, $column, $direction)
            : $query;
    }

    protected function scopeWhereDatetimeRoundedMinutes(
        Builder $query,
        string $column,
        string $operator,
        string|\DateTimeInterface $value,
        int $precision = 15,
        string $rounding = 'round',
    ): Builder {
        Assert::greaterThan($precision, 0, 'Invalid precision, must be superior to 0.');
        Assert::lessThanEq($precision, 60, 'Invalid precision, must be inferior or equal to 60.');
        Assert::true(60 % $precision === 0, 'Invalid precision, must be a divisor of 60.');
        Assert::oneOf(strtolower($rounding), ['floor', 'round', 'ceil']);

        // - On récupère l'heure "de base", et on y ajoute le temps nécessaire
        //   pour atteindre la précision choisie :
        //   - 1. On récupère l'heure de base (e.g. 14:35:40 => 14:00:00)
        //   - 2. On récupère le temps (minutes, secondes) en minutes (e.g. `35:40` => `35.666...`)
        //   - 3. On divise ceci par la précision et on arrondi suivant le rounding choisi.
        //        (e.g. `35.666` pour 15 de précision => ROUND('2.3777...') => `2`)
        //   - 4. On multiplie par la précision en minutes (e.g. `2` * 15 => `30`)
        //   - 5. On convertie ça en secondes et on récupère un TIME correspond.
        //        (e.g. `30` minutes => `1800` secondes => `00:30:00`)
        //   - 6. On ajoute ce temps à l'heure de base.
        //        (e.g. `14:00:00` + `00:30:00` => `14:30:00`)
        $rawColumn = new Expression(vsprintf(
            <<<'SQL'
            ADDTIME(
                DATE_FORMAT(%1$s, '%%Y-%%m-%%d %%H:00:00'),
                SEC_TO_TIME(
                    %3$s((MINUTE(%1$s) + (SECOND(%1$s) / 60)) / %2$s) * %2$s * 60
                )
            )
            SQL,
            [$column, $precision, strtoupper($rounding)],
        ));

        return $query->where($rawColumn, $operator, $value);
    }

    // ------------------------------------------------------
    // -
    // -    Internal Methods
    // -
    // ------------------------------------------------------

    #[\Override]
    public function jsonSerialize(): mixed
    {
        if (method_exists($this, 'serialize')) {
            return $this->serialize();
        }
        return parent::jsonSerialize();
    }

    // @see https://laravel.com/docs/8.x/eloquent-serialization#customizing-the-default-date-format
    #[\Override]
    protected function serializeDate(\DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }
}
