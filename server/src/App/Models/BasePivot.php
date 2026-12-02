<?php
declare(strict_types=1);

namespace Loxya\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @mixin Builder<static>
 *
 * @method static Builder<static> query()
 * @method static Builder<static> select($columns = ['*'])
 * @method static Builder<static> selectRaw(string $expression, array $bindings = [])
 * @method static Builder<static> orderBy($column, \SortDirection|string $direction = \SortDirection::Ascending)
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
 * @method static static firstOr($columns = ['*'], \Closure $callback = null)
 * @method static static firstWhere($column, $operator = null, $value = null, $boolean = 'and')
 * @method static static updateOrCreate(array $attributes, array $values = [])
 * @method static Collection|static[] get($columns = ['*'])
 * @method static static|null find($id, $columns = ['*'])
 * @method static static|null first($columns = ['*'])
 * @method static int count(string $columns = '*')
 */
abstract class BasePivot extends Pivot
{
}
