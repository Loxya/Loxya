<?php
declare(strict_types=1);

namespace Loxya\Models;

use Adbar\Dot as DotArray;
use Illuminate\Database\Eloquent\Attributes\Table;
use Loxya\Models\Enums\PublicCalendarPeriodDisplay;
use Loxya\Support\Str;
use Loxya\Support\Validation\ValidationsException;
use Loxya\Support\Validation\Validator as V;

/**
 * Configuration de l'application.
 *
 * @property string $key
 * @property mixed $value
 */
#[Table('settings', key: 'key', incrementing: false, timestamps: false)]
final class Setting extends BaseModel
{
    /**
     * Cache des réglages résolus (indexé par visibilité).
     *
     * @var array<string, DotArray>
     */
    protected static array $cache = [];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->validation = fn () => [
            'key' => V::custom($this->checkKey(...)),
            'value' => V::custom($this->checkValue(...)),
        ];
    }

    protected static function manifest(): array
    {
        // NOTE: Penser à mettre à jour le store côté client lorsque les settings sont modifiées.
        return [
            //
            // - Fiche de sortie événement
            //

            'eventSummary.materialDisplayMode' => [
                'type' => 'string',
                'validation' => V::in([
                    'categories',
                    'sub-categories',
                    'parks',
                    'flat',
                ]),
                'sensitive' => false,
                'default' => 'sub-categories',
            ],
            'eventSummary.customText.title' => [
                'type' => 'string',
                'validation' => V::optional(V::length(null, 191)),
                'sensitive' => true,
                'default' => null,
            ],
            'eventSummary.customText.content' => [
                'type' => 'string',
                'validation' => null,
                'sensitive' => true,
                'default' => null,
            ],
            'eventSummary.showLegalNumbers' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => true,
            ],
            'eventSummary.showReplacementPrices' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => true,
            ],
            'eventSummary.showDescriptions' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => false,
            ],
            'eventSummary.showTags' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => false,
            ],
            'eventSummary.showPictures' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => false,
            ],

            //
            // - Calendrier
            //

            'calendar.event.showLocation' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => true,
            ],
            'calendar.event.showBorrower' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => false,
            ],
            'calendar.public.enabled' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => false,
            ],
            'calendar.public.uuid' => [
                'type' => 'string',
                'validation' => V::uuid(4),
                'sensitive' => true,
                'default' => Str::rawUuid(...),
            ],
            'calendar.public.displayedPeriod' => [
                'type' => 'string',
                'validation' => V::enumValue(PublicCalendarPeriodDisplay::class),
                'sensitive' => false,
                'default' => PublicCalendarPeriodDisplay::OPERATION->value,
            ],
            'calendar.keepColorWhenPast' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => false,
            ],

            //
            // - Inventaires de retour
            //

            'returnInventory.mode' => [
                'type' => 'string',
                'validation' => V::in(['start-empty', 'start-full']),
                'sensitive' => false,
                'default' => 'start-empty',
            ],

            //
            // - Facturation
            //

            'billing.defaultTax' => [
                'type' => 'reference',
                'model' => Tax::class,
                'validation' => V::custom(static function ($value) {
                    V::nullable(V::intVal())->check($value);
                    return $value === null || Tax::includes($value);
                }),
                'sensitive' => false,
                'default' => null,
            ],
            'billing.defaultDegressiveRate' => [
                'type' => 'reference',
                'model' => DegressiveRate::class,
                'validation' => V::custom(static function ($value) {
                    V::nullable(V::intVal())->check($value);
                    return $value === null || DegressiveRate::includes($value);
                }),
                'sensitive' => false,
                'default' => null,
            ],

            //
            // - Devis
            //

            'estimates.showTotalReplacementPrice' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => false,
            ],
            'estimates.showTotalisableProperties' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => false,
            ],
            'estimates.showDescriptions' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => false,
            ],
            'estimates.showReplacementPrices' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => true,
            ],
            'estimates.specialMentions' => [
                'type' => 'string',
                'validation' => V::nullable(V::stringType()),
                'sensitive' => true,
                'default' => null,
            ],

            //
            // - Factures
            //

            'invoices.showTotalReplacementPrice' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => false,
            ],
            'invoices.showTotalisableProperties' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => false,
            ],
            'invoices.showDescriptions' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => false,
            ],
            'invoices.showReplacementPrices' => [
                'type' => 'boolean',
                'validation' => V::boolVal(),
                'sensitive' => false,
                'default' => true,
            ],
            'invoices.specialMentions' => [
                'type' => 'string',
                'validation' => V::nullable(V::stringType()),
                'sensitive' => true,
                'default' => null,
            ],
        ];
    }

    // ------------------------------------------------------
    // -
    // -    Validation
    // -
    // ------------------------------------------------------

    protected function checkKey(string $keyName): mixed
    {
        if (empty($keyName)) {
            return false;
        }
        return in_array($keyName, array_keys(static::manifest()), true);
    }

    protected function checkValue(): mixed
    {
        $manifest = static::manifest();
        if (!array_key_exists($this->key, $manifest)) {
            return false;
        }
        return $manifest[$this->key]['validation'] ?? true;
    }

    // ------------------------------------------------------
    // -
    // -    Getters
    // -
    // ------------------------------------------------------

    protected $casts = [
        'key' => 'string',
        'value' => 'string',
    ];

    protected function getValueAttribute(mixed $value)
    {
        $allManifests = static::manifest();
        if (!array_key_exists($this->key, $allManifests)) {
            return $value;
        }
        $manifest = $allManifests[$this->key];

        $type = $manifest['type'] ?? 'string';
        if ($type === 'list' && $value === null) {
            return [];
        }

        if ($value === null) {
            return $value;
        }

        switch ($type) {
            case 'boolean':
                return filter_var($value, \FILTER_VALIDATE_BOOLEAN);

            case 'reference':
                if (!array_key_exists('model', $manifest)) {
                    throw new \LogicException(sprintf("Missing model for reference field \"%s\".", $this->key));
                }

                /** @var BaseModel $model */
                $model = $manifest['model'];
                return $model::find((int) $value)?->getKey();

            case 'integer':
                return (int) $value;

            case 'string':
                return $value;

            case 'list':
                $decoded = is_string($value) ? json_decode($value, true) : null;
                return is_array($decoded) ? $decoded : [];

            default:
                throw new \LogicException(sprintf("Unsupported data type: %s", $type));
        }
    }

    public static function getList($withSensitive = true): array
    {
        return static::allTraversable($withSensitive)->all();
    }

    public static function getWithKey(string $path)
    {
        return static::allTraversable()->get($path);
    }

    // ------------------------------------------------------
    // -
    // -    Setters
    // -
    // ------------------------------------------------------

    protected $fillable = ['value'];

    protected function setValueAttribute(mixed $value): void
    {
        $type = static::manifest()[$this->key]['type'] ?? null;
        if ($type === 'list' && is_array($value)) {
            $value = json_encode(array_values($value));
        }
        $this->attributes['value'] = $value;
    }

    public function reset(): void
    {
        $manifest = static::manifest();
        if (!array_key_exists($this->key, $manifest)) {
            throw new \LogicException(
                sprintf("The configuration of the key `%s` is missing in the manifest.", $this->key),
            );
        }

        $default = $manifest[$this->key]['default'];
        $this->value = is_callable($default) ? $default() : $default;
        $this->save();
        $this->refresh();
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes de "repository"
    // -
    // ------------------------------------------------------

    public static function bulkEdit(array $data): static
    {
        $errors = [];

        if (!empty($data)) {
            $manifest = static::manifest();
            $flatten = static function (array $data, string $prefix = '') use (&$flatten, $manifest): array {
                $result = [];
                foreach ($data as $key => $value) {
                    $fullKey = $prefix === '' ? (string) $key : $prefix . '.' . $key;
                    if (is_array($value) && ($manifest[$fullKey]['type'] ?? null) !== 'list') {
                        $result += $flatten($value, $fullKey);
                        continue;
                    }
                    $result[$fullKey] = is_array($value)
                        ? json_encode(array_values($value))
                        : $value;
                }
                return $result;
            };
            foreach ($flatten($data) as $key => $value) {
                try {
                    $model = static::find($key);
                    if (empty($model)) {
                        $errors[$key] = "This setting does not exists.";
                        continue;
                    }

                    $value = is_string($value) ? trim($value) : $value;
                    $model->value = $value === '' ? null : $value;
                    $model->save();
                } catch (ValidationsException $e) {
                    $errors[$key] = $e->getValidationErrors()['value'];
                }
            }
        }

        if (count($errors) > 0) {
            throw new ValidationsException($errors);
        }

        return new static();
    }

    /**
     * Vide le cache des réglages.
     *
     * @template T
     *
     * @param (callable(): T)|null $callback Un éventuel callback à envelopper.
     *
     * @return T|null La valeur retournée par le callback, ou `null` si aucun n'est fourni.
     */
    public static function flushCache(?callable $callback = null): mixed
    {
        static::$cache = [];

        if ($callback === null) {
            return null;
        }

        try {
            return $callback();
        } finally {
            static::$cache = [];
        }
    }

    // ------------------------------------------------------
    // -
    // -    Overwritten methods
    // -
    // ------------------------------------------------------

    #[\Override]
    public function save(array $options = [])
    {
        // - On invalide le cache autour de l'écriture :
        //   - Avant, pour que les observers déclenchés pendant la
        //     sauvegarde relisent la valeur fraîchement écrite.
        //   - Après, pour repartir d'un cache propre.
        return static::flushCache(fn () => parent::save($options));
    }

    #[\Override]
    public function delete(): never
    {
        throw new \LogicException('Settings cannot be deleted.');
    }

    // ------------------------------------------------------
    // -
    // -    Internal
    // -
    // ------------------------------------------------------

    protected static function allTraversable($withSensitive = true): DotArray
    {
        $cacheKey = $withSensitive ? 'with-sensitive' : 'without-sensitive';
        if (array_key_exists($cacheKey, static::$cache)) {
            return static::$cache[$cacheKey];
        }

        $settings = new DotArray();

        $manifest = static::manifest();
        foreach (static::all() as $setting) {
            $meta = $manifest[$setting->key] ?? null;
            if ($meta && $meta['sensitive'] && !$withSensitive) {
                continue;
            }
            $settings->set($setting->key, $setting->value);
        }

        foreach ($manifest as $key => $meta) {
            if ($meta['sensitive'] && !$withSensitive) {
                continue;
            }

            if (!$settings->has($key)) {
                $default = is_callable($meta['default'])
                    ? $meta['default']()
                    : $meta['default'];

                // - Les settings de type "list" sans valeur par défaut
                //   doivent être représentés par un tableau vide.
                if (($meta['type'] ?? null) === 'list' && $default === null) {
                    $default = [];
                }

                $settings->set($key, $default);
            }
        }

        return static::$cache[$cacheKey] = $settings;
    }
}
