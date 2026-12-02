<?php
declare(strict_types=1);

namespace Loxya\Support\Database;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as CoreBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;
use Loxya\Support\Paginator\LengthAwarePaginator;

final class QueryAggregator
{
    /** @var Collection<array-key, Relation|Builder|CoreBuilder> */
    protected Collection $queries;

    /** @var list<array{0: string|array<string, string>, 1: string}> */
    protected array $orders = [];

    /**
     * Constructeur.
     *
     * @param array<Relation|Builder|CoreBuilder> $queries Les requêtes à ajouter à l'agrégat.
     */
    public function __construct(array $queries = [])
    {
        $this->queries = new Collection();

        foreach ($queries as $modelClass => $query) {
            $this->add($modelClass, $query);
        }
    }

    /**
     * Permet d'ajouter une requête à l'agrégat.
     *
     * @param Relation|Builder|CoreBuilder $query La requête  à ajouter à l'agrégat.
     */
    public function add(string $modelClass, Relation|Builder|CoreBuilder $query): static
    {
        if (!class_exists($modelClass) || !is_subclass_of($modelClass, Model::class)) {
            throw new \InvalidArgumentException(sprintf('Unknown model class `%s`.', $modelClass));
        }

        $this->queries->put($modelClass, $query);

        return $this;
    }

    /**
     * Les éléments de l'agrégat, sous forme de collection.
     */
    public function get(): Collection
    {
        $collection = new Collection();

        foreach ($this->queries as $query) {
            $collection = $collection->concat($query->get());
        }

        if (!empty($this->orders)) {
            $collection = $collection
                ->sortBy($this->orders)
                ->values();
        }

        return $collection;
    }

    /**
     * Retourne le premier élément de l'agrégat.
     */
    public function first()
    {
        return $this->get()->first();
    }

    /**
     * Ajoute un `order by` à l'agrégat.
     *
     * Attention, la colonne doit être présente dans chaque élément de l'agrégat. Si les modèles
     * de l'agrégat ne partagent pas le même nom de colonne pour ce tri, `$column` peut être un
     * mapping `nom de la classe du modèle => colonne réelle à utiliser pour ce modèle`.
     *
     * @param string|array<string, string> $column
     * @param \SortDirection|'asc'|'desc'  $direction
     *
     * @throws \InvalidArgumentException
     */
    public function orderBy(string|array $column, \SortDirection|string $direction = \SortDirection::Ascending): static {
        $direction = match (true) {
            $direction instanceof \SortDirection => match ($direction) {
                \SortDirection::Ascending => 'asc',
                \SortDirection::Descending => 'desc',
            },
            strtolower($direction) === 'asc' => 'asc',
            strtolower($direction) === 'desc' => 'desc',
            default => throw new \InvalidArgumentException("Invalid order direction."),
        };
        $this->orders[] = [$column, $direction];

        return $this;
    }

    /**
     * Ajout d'un `order by` descendant à l'agrégat.
     *
     * @param string|array<string, string> $column
     */
    public function orderByDesc(string|array $column): static
    {
        return $this->orderBy($column, \SortDirection::Descending);
    }

    /**
     * Les éléments résultant de l'agrégat, paginés.
     */
    public function paginate($perPage = null, string $pageName = 'page', $page = null): LengthAwarePaginator
    {
        $unionQueries = $this->queries
            ->map(function (Relation|Builder|CoreBuilder $query, string $modelClass) {
                $alias = (new $modelClass())->getTable();

                /** @var CoreBuilder $unionQuery */
                $unionQuery = $query
                    ->clone()
                    ->when(
                        !($query instanceof CoreBuilder),
                        static fn ($builder) => $builder->toBase(),
                    )
                    ->select([
                        new Expression(sprintf("'%s' as `entity`", md5($modelClass))),
                        sprintf('%s.id', $alias),
                    ]);

                foreach ($this->orders as [$rawColumn]) {
                    $column = is_array($rawColumn) ? $rawColumn[$modelClass] : $rawColumn;
                    $unionQuery->addSelect(sprintf('%s.%s', $alias, $column));
                }

                return $unionQuery;
            })
            ->values()
            ->reduce(static fn (CoreBuilder|null $unionQueries, CoreBuilder $query) => (
                $unionQueries?->unionAll($query) ?? $query
            ));

        // - Dans le cas ou il y a moins de deux queries, les `orderBy`
        //   ci-dessous s'appliqueront directement sur la requête (ça
        //   ne sera donc par un order d'union, mais un order normal).
        //   On doit donc réinitialiser les `orderBy` déjà définis
        //   sans quoi l'ordre de sera pas l'ordre voulu.
        if ($this->queries->count() <= 1) {
            $unionQueries->reorder();
        }

        foreach ($this->orders as [$rawColumn, $direction]) {
            $column = is_array($rawColumn) ? $rawColumn[$this->queries->keys()->first()] : $rawColumn;
            $unionQueries = $unionQueries->orderBy($column, $direction);
        }

        $unionQueries = $unionQueries
            ->orderBy('id', \SortDirection::Ascending)
            ->orderBy('entity', \SortDirection::Ascending);

        /** @var LengthAwarePaginator $pagination */
        $pagination = $unionQueries->paginate($perPage, ['id', 'entity'], $pageName, $page);

        $entities = $pagination->getCollection()->reduce(
            static function ($entities, $result, $index) {
                $result = (array) $result;

                $entities[$result['entity']] ??= [];
                $entities[$result['entity']][$result['id']] = $index;
                return $entities;
            },
            [],
        );

        $data = $this->queries
            ->reduce(
                static function (
                    Collection $collection,
                    Relation|Builder|CoreBuilder $query,
                    string $modelClass,
                ) use ($entities) {
                    $identifier = md5($modelClass);
                    if (empty($entities[$identifier])) {
                        return $collection;
                    }

                    $ids = array_keys($entities[$identifier]);
                    $alias = (new $modelClass())->getTable();

                    $results = $query
                        ->cloneWithout(['orders', 'limit', 'offset'])
                        ->cloneWithoutBindings(['order'])
                        ->whereIn(sprintf('%s.id', $alias), $ids)
                        ->get();

                    return $collection->concat(
                        $results->map(static fn ($item) => [
                            'position' => $entities[$identifier][$item->id],
                            'data' => $item,
                        ]),
                    );
                },
                new Collection(),
            )
            ->sortBy(static fn ($result) => $result['position'])
            ->map(static fn ($result) => $result['data'])
            ->values();

        return new LengthAwarePaginator(
            $data,
            $pagination->total(),
            $pagination->perPage(),
            $pagination->currentPage(),
            $pagination->getOptions(),
        );
    }
}
