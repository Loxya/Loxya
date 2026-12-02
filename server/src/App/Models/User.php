<?php
declare(strict_types=1);

namespace Loxya\Models;

use Adbar\Dot as DotArray;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Loxya\Config\Config;
use Loxya\Config\Enums\Feature;
use Loxya\Contracts\Serializable;
use Loxya\Models\Enums\BookingViewMode;
use Loxya\Models\Enums\Group;
use Loxya\Models\Enums\TechniciansViewMode;
use Loxya\Models\Traits\Serializer;
use Loxya\Services\I18n;
use Loxya\Support\Address;
use Loxya\Support\Arr;
use Loxya\Support\Assert;
use Loxya\Support\Country;
use Loxya\Support\Hash;
use Loxya\Support\Str;
use Loxya\Support\Validation\ValidationsException;
use Loxya\Support\Validation\Validator as V;

/**
 * Utilisateur de l'application.
 *
 * @property-read ?int $id
 * @property string $pseudo
 * @property-read string $first_name
 * @property-read string $last_name
 * @property-read string $full_name
 * @property string $email
 * @property-read string|null $phone
 * @property-read string|null $street
 * @property-read string|null $additional_street
 * @property-read string|null $postal_code
 * @property-read string|null $administrative_area
 * @property-read string|null $locality
 * @property-read Address $address
 * @property-read Country $country
 * @property string $group
 * @property string $password
 * @property string $language
 * @property string $default_bookings_view
 * @property string $default_technicians_view
 * @property bool $disable_contextual_popovers
 * @property bool $disable_search_persistence
 * @property-read CarbonImmutable $created_at
 * @property-read CarbonImmutable|null $updated_at
 * @property-read CarbonImmutable|null $deleted_at
 *
 * @property-read Person|null $person
 * @property-read Beneficiary|null $beneficiary
 * @property-read Technician|null $technician
 * @property-read Collection<array-key, Event> $events
 * @property-read array<string, mixed> $settings
 *
 * @method static Builder<static> search(string|string[] $term)
 */
#[Table('users')]
final class User extends BaseModel implements Serializable
{
    use Serializer;
    use SoftDeletes;

    // - Types de sérialisation.
    public const string SERIALIZE_SUMMARY = 'summary';
    public const string SERIALIZE_DEFAULT = 'default';
    public const string SERIALIZE_DETAILS = 'details';
    public const string SERIALIZE_SETTINGS = 'settings';
    public const string SERIALIZE_SESSION = 'session';

    /** Type de session utilisateur lié. */
    public const string SESSION_TYPE = 'user';

    // - Champs spécifiques aux settings utilisateur.
    public const array SETTINGS_ATTRIBUTES = [
        'language',
        'default_bookings_view',
        'default_technicians_view',
        'disable_contextual_popovers',
        'disable_search_persistence',
    ];

    /**
     * Indique si certaines validations strictes peuvent être contournées,
     * notamment pour autoriser des données considérées comme "finales" même
     * si elles ne respectent pas complètement les contraintes habituelles
     * (e.g. Mots de passe déjà hashés).
     */
    private static bool $allowFinalData = false;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->validation = fn () => [
            'pseudo' => V::custom($this->checkPseudo(...)),
            'email' => V::custom($this->checkEmail(...)),
            'group' => V::custom($this->checkGroup(...)),
            'password' => V::custom($this->checkPassword(...)),
            'language' => V::nullable(V::in(array_keys(I18n::AVAILABLE_LANGUAGES))),
            'default_bookings_view' => V::nullable(V::enumValue(BookingViewMode::class)),
            'default_technicians_view' => V::nullable(V::enumValue(TechniciansViewMode::class)),
            'disable_contextual_popovers' => V::nullable(V::boolType()),
            'disable_search_persistence' => V::nullable(V::boolType()),
        ];
    }

    // ------------------------------------------------------
    // -
    // -    Validation
    // -
    // ------------------------------------------------------

    protected function checkPseudo(mixed $value): mixed
    {
        V::notEmpty()
            ->alnum('-', '_', '.')
            ->length(4, 100)
            ->check($value);

        $alreadyExists = static::query()
            ->where('pseudo', $value)
            ->when($this->exists, fn (Builder $subQuery) => (
                $subQuery->where('id', '!=', $this->id)
            ))
            ->withTrashed()
            ->exists();

        return !$alreadyExists ?: 'user-pseudo-already-in-use';
    }

    protected function checkPassword(mixed $value): mixed
    {
        V::notEmpty()->stringType()->check($value);

        if ($this->exists && !$this->isDirty('password')) {
            return V::hashed();
        }

        $rawPasswordRule = V::not(V::hashed())->length(4, 191);
        if (!static::$allowFinalData) {
            return $rawPasswordRule;
        }

        return V::anyOf($rawPasswordRule, V::hashed());
    }

    protected function checkGroup(mixed $value): mixed
    {
        return V::create()
            ->notEmpty()
            ->in([
                Group::ADMINISTRATION,
                Group::SUPERVISION,
                Group::OPERATION,
                Group::SCHEDULING,
                Group::READONLY_PLANNING_GENERAL,
            ])
            ->validate($value);
    }

    protected function checkEmail(mixed $value): mixed
    {
        V::notEmpty()
            ->email()
            ->length(5, 191)
            ->check($value);

        $alreadyExists = static::query()
            ->where('email', $value)
            ->when($this->exists, fn (Builder $subQuery) => (
                $subQuery->where('id', '!=', $this->id)
            ))
            ->withTrashed()
            ->exists();

        return !$alreadyExists ?: 'email-already-in-use';
    }

    // ------------------------------------------------------
    // -
    // -    Relations
    // -
    // ------------------------------------------------------

    /** @return HasOne<Person, $this> */
    public function person(): HasOne
    {
        return $this->hasOne(Person::class);
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class)
            ->orderBy('mobilization_start_date');
    }

    // ------------------------------------------------------
    // -
    // -    Mutators
    // -
    // ------------------------------------------------------

    protected $appends = [
        'first_name',
        'last_name',
        'full_name',
        'phone',
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'pseudo' => 'string',
        'email' => 'string',
        'group' => 'string',
        'password' => 'string',
        'language' => 'string',
        'default_bookings_view' => 'string',
        'default_technicians_view' => 'string',
        'disable_contextual_popovers' => 'boolean',
        'disable_search_persistence' => 'boolean',
        'created_at' => 'immutable_datetime',
        'updated_at' => 'immutable_datetime',
        'deleted_at' => 'immutable_datetime',
    ];

    protected function getFirstNameAttribute(): string
    {
        if (!$this->person) {
            throw new \LogicException(
                'The user\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->first_name;
    }

    protected function getLastNameAttribute(): string
    {
        if (!$this->person) {
            throw new \LogicException(
                'The user\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->last_name;
    }

    protected function getFullNameAttribute(): string
    {
        if (!$this->person) {
            throw new \LogicException(
                'The user\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->full_name;
    }

    protected function getPhoneAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The user\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->phone;
    }

    protected function getStreetAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The user\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->street;
    }

    protected function getAdditionalStreetAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The user\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->additional_street;
    }

    protected function getPostalCodeAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The user\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->postal_code;
    }

    protected function getAdministrativeAreaAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The user\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->administrative_area;
    }

    protected function getLocalityAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The user\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->locality;
    }

    protected function getCountryAttribute(): Country
    {
        if (!$this->person) {
            throw new \LogicException(
                'The user\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->country;
    }

    protected function getAddressAttribute(): Address
    {
        if (!$this->person) {
            throw new \LogicException(
                'The user\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->address;
    }

    protected function getBeneficiaryAttribute(): Beneficiary|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The user\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->beneficiary;
    }

    protected function getTechnicianAttribute(): Technician|null
    {
        if (!isFeatureEnabled(Feature::TECHNICIANS)) {
            return null;
        }

        if (!$this->person) {
            throw new \LogicException(
                'The user\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->technician;
    }

    // ------------------------------------------------------
    // -
    // -    Setters
    // -
    // ------------------------------------------------------

    protected $fillable = [
        'pseudo',
        'email',
        'group',
        'password',
        'language',
        'default_bookings_view',
        'default_technicians_view',
        'disable_contextual_popovers',
        'disable_search_persistence',
    ];

    // ------------------------------------------------------
    // -
    // -    Overwritten methods
    // -
    // ------------------------------------------------------

    #[\Override]
    public function save(array $options = [])
    {
        if ($options['validate'] ?? true) {
            $this->validate();
        }

        if (!Hash::isHashed($this->password)) {
            $this->password = Hash::make($this->password);
        }

        return parent::save(array_replace($options, [
            'validate' => false,
        ]));
    }

    // ------------------------------------------------------
    // -
    // -    Query Scopes
    // -
    // ------------------------------------------------------

    protected array $orderable = [
        'full_name',
        'pseudo',
        'email',
        'group',
    ];

    /**
     * @param Builder<static> $query
     * @param string|array    $term
     *
     * @return Builder<static>
     */
    protected function scopeSearch(Builder $query, string|array $term): Builder
    {
        if (is_array($term)) {
            $query->where(static function (Builder $subQuery) use ($term) {
                foreach ($term as $singleTerm) {
                    $subQuery->orWhere(static fn (Builder $subSubQuery) => (
                        $subSubQuery->search($singleTerm)
                    ));
                }
            });
            return $query;
        }
        Assert::minLength($term, 2, "The term must contain more than two characters.");

        $safeTerm = sprintf('%%%s%%', addcslashes($term, '%_'));
        return $query->where(static fn (Builder $query) => (
            $query
                ->orWhere(static fn (Builder $subQuery) => (
                    $subQuery->whereAny(['pseudo', 'email'], 'LIKE', $safeTerm)
                ))
                ->orWhereHas('person', static fn (Builder $subQuery) => (
                    $subQuery->search($term)
                ))
        ));
    }

    #[\Override]
    protected function scopeOrderBy(
        Builder $query,
        mixed $column,
        \SortDirection|string $direction = \SortDirection::Ascending,
    ): Builder {
        if ($column !== 'full_name') {
            return parent::scopeOrderBy($query, $column, $direction);
        }

        $subQuery = Person::selectRaw('CONCAT(last_name, \' \', first_name) as full_name')
            ->whereColumn('user_id', 'users.id');

        return $query->naturalOrderBy($subQuery, $direction);
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes liées à une "entity"
    // -
    // ------------------------------------------------------

    #[\Override]
    public function edit(array $data): static
    {
        if (empty($data['password'])) {
            unset($data['password']);
        }

        if (!$this->exists && !isset($data['language'])) {
            $data['language'] = Config::get('defaultLang');
        }

        $personData = $data['person'] ?? [];
        unset($data['person']);

        return dbTransaction(function () use ($data, $personData) {
            $hasFailed = false;
            $validationErrors = [];

            try {
                $this->fill($data)->save();
                $personData['email'] = $this->email;
            } catch (ValidationsException $e) {
                $validationErrors = $e->getValidationErrors();
                $hasFailed = true;
            }

            // - Personne
            try {
                $person = Person::firstOrNew(['user_id' => $this->id]);
                if (!$person->exists) {
                    $defaultCountry = Config::get('mainCountry');
                    $personData = array_replace($personData, [
                        'country' => $defaultCountry,
                    ]);
                }
                $person->fill($personData)->save();
            } catch (ValidationsException $e) {
                $hasFailed = true;
                $validationErrors = array_merge($validationErrors, [
                    'person' => $e->getValidationErrors(),
                ]);
            }

            if ($hasFailed) {
                throw new ValidationsException($validationErrors);
            }

            return $this->refresh();
        });
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes de "repository"
    // -
    // ------------------------------------------------------

    public static function fromLogin(string $identifier, string $password): static
    {
        /** @var User $user */
        $user = static::where('email', $identifier)
            ->orWhere('pseudo', $identifier)
            ->firstOrFail();

        if (!Hash::check($password, $user->password)) {
            throw new ModelNotFoundException(static::class);
        }

        return $user;
    }

    public static function fromEmail(string $email): ?static
    {
        return static::where('email', $email)->first();
    }

    public static function newWithFinalData(array $data): static
    {
        static::$allowFinalData = true;
        try {
            return static::new($data);
        } finally {
            static::$allowFinalData = false;
        }
    }

    /**
     * Permet de créer un pseudo unique à partir d'un prénom et d'un
     * nom en prenant la première lettre du prénom et le nom au complet
     * (e.g. `g.dupont`).
     *
     * Si le pseudo est déjà utilisé, un nombre sera ajouté à la fin du
     * pseudo (e.g. `g.dupont1`).
     *
     * @param string $firstName Le prénom à utiliser pour générer le pseudo.
     * @param string $lastName  Le nom à utiliser pour générer le pseudo.
     *
     * @return string Le pseudo, unique.
     */
    public static function createPseudoFromName(string $firstName, string $lastName): string
    {
        Assert::notEmpty($firstName, 'The first name should not be empty');
        Assert::notEmpty($lastName, 'The last name should not be empty');

        // - Crée un pseudo avec la première lettre du prénom,
        //   un point et le nom complete (e.g. `g.dupont`).
        $basePseudo = vsprintf('%s.%s', [
            substr(Str::slugify($firstName, ''), 0, 1),
            substr(Str::slugify($lastName), 0, 90),
        ]);
        $pseudo = $basePseudo;

        // - Si le pseudo existe déjà, ajoute un nombre à la fin (e.g. `g.dupont2`).
        $doExists = static fn (string $pseudo) => (
            static::query()
                ->where('pseudo', $pseudo)
                ->exists()
        );
        $numberSuffix = 1;
        while ($doExists($pseudo)) {
            $pseudo = $basePseudo . ++$numberSuffix;
        }

        return $pseudo;
    }

    // ------------------------------------------------------
    // -
    // -    Serialization
    // -
    // ------------------------------------------------------

    public function serialize(string $format = self::SERIALIZE_DEFAULT): array
    {
        $user = tap(clone $this, static function (User $user) use ($format) {
            if (in_array($format, [self::SERIALIZE_SESSION, self::SERIALIZE_DETAILS], true)) {
                $user->append([
                    'street',
                    'additional_street',
                    'postal_code',
                    'administrative_area',
                    'locality',
                    'country',
                    'address',
                ]);
            }
        });

        $data = new DotArray($user->attributesForSerialization());
        $data->delete([
            'cas_identifier',
            'saml2_identifier',
            'notifications_enabled',
            'maintenances_notifications_enabled',
            'created_at',
            'updated_at',
            'deleted_at',
        ]);

        if ($format === self::SERIALIZE_SESSION) {
            return $data
                ->set('type', self::SESSION_TYPE)
                ->all();
        }

        $data = $data->all();

        if ($format === self::SERIALIZE_SUMMARY) {
            return Arr::only($data, ['id', 'full_name', 'email']);
        }

        return $format === self::SERIALIZE_SETTINGS
            ? Arr::only($data, self::SETTINGS_ATTRIBUTES)
            : Arr::except($data, self::SETTINGS_ATTRIBUTES);
    }

    public static function serializeValidation(array $data): array
    {
        $data = new DotArray($data);

        foreach (['first_name', 'last_name', 'phone'] as $field) {
            $originalPath = sprintf('person.%s', $field);
            if ($data->has($originalPath) && !$data->has($field)) {
                $data->set($field, $data->get($originalPath));
            }
            $data->delete($originalPath);
        }

        if ($data->isEmpty('person')) {
            $data->delete('person');
        }

        return $data->all();
    }

    public static function unserialize(array $data): array
    {
        $data = new DotArray($data);

        // - On supprime l'éventuel sous-object `person` dans le payload, non attendu sous cette forme.
        //   (les données de la personne liée sont fusionnées avec les données de l'user)
        $data->delete('person');

        foreach (['first_name', 'last_name', 'phone'] as $field) {
            $originalPath = sprintf('person.%s', $field);
            if ($data->has($field)) {
                $data->set($originalPath, $data->get($field));
                $data->delete($field);
            }
        }

        return $data->all();
    }
}
