<?php
declare(strict_types=1);

namespace Loxya\Models;

use Adbar\Dot as DotArray;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Loxya\Config\Config;
use Loxya\Contracts\Serializable;
use Loxya\Models\Enums\InvoiceStatus;
use Loxya\Models\Enums\LegalEntityType;
use Loxya\Models\Traits\Serializer;
use Loxya\Support\Address;
use Loxya\Support\Arr;
use Loxya\Support\Assert;
use Loxya\Support\Country;
use Loxya\Support\Invoicing\BuyerInterface;
use Loxya\Support\Validation\ValidationsException;
use Loxya\Support\Validation\Validator as V;

/**
 * Bénéficiaire / emprunteur.
 *
 * @phpstan-type StatsData array{
 *     borrowings: int,
 * }
 *
 * @property-read ?int $id
 * @property int $person_id
 * @property-read Person $person
 * @property-read int|null $user_id
 * @property-read User|null $user
 * @property string|null $reference
 * @property-read string $first_name
 * @property-read string $last_name
 * @property-read string $full_name
 * @property int|null $company_id
 * @property-read Company|null $company
 * @property-read string|null $email
 * @property-read string|null $phone
 * @property-read string|null $street
 * @property-read string|null $additional_street
 * @property-read string|null $postal_code
 * @property-read string|null $administrative_area
 * @property-read string|null $locality
 * @property-read Address $address
 * @property-read Country $country
 * @property-read bool $is_estimable
 * @property-read bool $is_invoiceable
 * @property-read bool $is_deletable
 * @property string|null $color
 * @property-read string|null $language
 * @property string|null $note
 * @property-read StatsData $stats
 * @property-read bool $is_trashed
 * @property-read CarbonImmutable $created_at
 * @property-read CarbonImmutable|null $updated_at
 * @property-read CarbonImmutable|null $deleted_at
 *
 * @property-read Collection<array-key, Event> $events
 * @property-read Collection<array-key, Estimate> $estimates
 * @property-read Collection<array-key, Invoice> $invoices
 *
 * @method static Builder<static> search(string|string[] $term)
 */
#[Table('beneficiaries')]
final class Beneficiary extends BaseModel implements Serializable, BuyerInterface
{
    use Serializer;
    use SoftDeletes;

    // - Types de sérialisation.
    public const string SERIALIZE_DEFAULT = 'default';
    public const string SERIALIZE_SUMMARY = 'summary';
    public const string SERIALIZE_DETAILS = 'details';

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->validation = fn () => [
            'person_id' => V::custom($this->checkPersonId(...)),
            'reference' => V::custom($this->checkReference(...)),
            'company_id' => V::custom($this->checkCompanyId(...)),
        ];
    }

    // ------------------------------------------------------
    // -
    // -    Validation
    // -
    // ------------------------------------------------------

    protected function checkPersonId(mixed $value): mixed
    {
        V::nullable(V::intVal())->check($value);

        // - L'identifiant de la personne n'est pas encore défini, on skip.
        if (!$this->exists && $value === null) {
            return true;
        }

        if (!Person::includes($value)) {
            return false;
        }

        $alreadyExists = static::query()
            ->where('person_id', $value)
            ->when($this->exists, fn (Builder $subQuery) => (
                $subQuery->where('id', '!=', $this->id)
            ))
            ->withTrashed()
            ->exists();

        return !$alreadyExists ?: 'person-already-a-beneficiary';
    }

    protected function checkReference(mixed $value): mixed
    {
        V::nullable(V::length(null, 191))->check($value);

        if (!$value) {
            return true;
        }

        $alreadyExists = static::query()
            ->where('reference', $value)
            ->when($this->exists, fn (Builder $subQuery) => (
                $subQuery->where('id', '!=', $this->id)
            ))
            ->withTrashed()
            ->exists();

        return !$alreadyExists ?: 'reference-already-in-use';
    }

    protected function checkCompanyId(mixed $value): mixed
    {
        V::nullable(V::intVal())->check($value);

        if ($value === null) {
            return true;
        }

        $company = Company::withTrashed()->find($value);
        if (!$company) {
            return false;
        }

        return !$this->exists || $this->isDirty('company_id')
            ? !$company->trashed()
            : true;
    }

    // ------------------------------------------------------
    // -
    // -    Relations
    // -
    // ------------------------------------------------------

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsToMany<Event, $this> */
    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_beneficiaries')
            ->using(EventBeneficiary::class)
            ->orderBy('mobilization_start_date', \SortDirection::Descending);
    }

    /** @return HasMany<Estimate, $this> */
    public function estimates(): HasMany
    {
        return $this->hasMany(Estimate::class, 'buyer_id')
            ->orderBy('date', \SortDirection::Descending);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'buyer_id')
            ->orderBy('date', \SortDirection::Descending);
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
        'email',
        'phone',
        'street',
        'additional_street',
        'postal_code',
        'administrative_area',
        'locality',
        'address',
        'country',
        'language',
        'user_id',
        'is_estimable',
        'is_invoiceable',
        'is_trashed',
    ];

    protected $casts = [
        'reference' => 'string',
        'person_id' => 'integer',
        'company_id' => 'integer',
        'note' => 'string',
        'created_at' => 'immutable_datetime',
        'updated_at' => 'immutable_datetime',
        'deleted_at' => 'immutable_datetime',
    ];

    protected function getFirstNameAttribute(): string
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->first_name;
    }

    protected function getLastNameAttribute(): string
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->last_name;
    }

    protected function getFullNameAttribute(): string
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->full_name;
    }

    protected function getCompanyAttribute(): Company|null
    {
        return $this->getRelationValue('company');
    }

    protected function getEmailAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->user?->email ?? $this->person->email;
    }

    protected function getPhoneAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->phone;
    }

    protected function getStreetAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->street;
    }

    protected function getAdditionalStreetAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->additional_street;
    }

    protected function getPostalCodeAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->postal_code;
    }

    protected function getAdministrativeAreaAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->administrative_area;
    }

    protected function getLocalityAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->locality;
    }

    protected function getCountryAttribute(): Country
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->country;
    }

    protected function getAddressAttribute(): Address
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->address;
    }

    protected function getUserIdAttribute(): int|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->user?->id;
    }

    protected function getLanguageAttribute(): string|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->language;
    }

    protected function getUserAttribute(): User|null
    {
        if (!$this->person) {
            throw new \LogicException(
                'The beneficiary\'s related person is missing, ' .
                'this relation should always be defined.',
            );
        }
        return $this->person->user;
    }

    /** @return StatsData */
    protected function getStatsAttribute(): array
    {
        $events = $this->events;

        return [
            'borrowings' => $events->count(),
        ];
    }

    /** @return Collection<array-key, Estimate> */
    protected function getEstimatesAttribute(): Collection
    {
        return $this->getRelationValue('estimates');
    }

    /** @return Collection<array-key, Invoice> */
    protected function getInvoicesAttribute(): Collection
    {
        return $this->getRelationValue('invoices');
    }

    protected function getIsEstimableAttribute(): bool
    {
        if (!$this->exists) {
            return false;
        }

        $sellerCountry = Config::getOrganizationCountry();
        return $sellerCountry->isEstimable($this);
    }

    protected function getIsInvoiceableAttribute(): bool
    {
        if (!$this->exists) {
            return false;
        }

        $sellerCountry = Config::getOrganizationCountry();
        return $sellerCountry->isInvoiceable($this);
    }

    protected function getIsTrashedAttribute(): bool
    {
        return $this->trashed();
    }

    protected function getIsDeletableAttribute(): bool
    {
        if (!$this->exists) {
            return false;
        }

        // - Les factures liés au bénéficiaire
        //   empêchent sa suppression définitive.
        $hasInvoices = (
            $this->invoices()
                ->withTrashed()
                ->where('status', '!=', InvoiceStatus::DRAFT->value)
                ->exists()
        );

        return !$hasInvoices;
    }

    // ------------------------------------------------------
    // -
    // -    Profil "acheteur" du bénéficiaire
    // -
    // ------------------------------------------------------

    public function getBuyerType(): LegalEntityType
    {
        return $this->company !== null
            ? LegalEntityType::COMPANY
            : LegalEntityType::INDIVIDUAL;
    }

    public function getBuyerFirstName(): string|null
    {
        return $this->first_name;
    }

    public function getBuyerLastName(): string|null
    {
        return $this->last_name;
    }

    public function getBuyerLegalName(): string|null
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->company?->legal_name
            : null;
    }

    public function isBuyerPublicEntity(): bool
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? ($this->company?->is_public_entity ?? false)
            : false;
    }

    public function isBuyerAssociation(): bool
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? ($this->company?->is_association ?? false)
            : false;
    }

    public function isBuyerUnregistered(): bool
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? ($this->company?->is_unregistered ?? false)
            : false;
    }

    public function isBuyerVatExempted(): bool
    {
        return $this->company?->is_vat_exempted ?? true;
    }

    public function getBuyerRegistrationId(): string|null
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->company?->registration_id
            : null;
    }

    public function getBuyerAssociationIdentifier(): string|null
    {
        if ($this->getBuyerType() !== LegalEntityType::COMPANY) {
            return null;
        }

        return $this->isBuyerAssociation()
            ? $this->company?->association_identifier
            : null;
    }

    public function getBuyerVatNumber(): string|null
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->company?->vat_number
            : null;
    }

    public function getBuyerServiceCode(): string|null
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->company?->service_code
            : null;
    }

    public function getBuyerInvoiceIdentifier(): string|null
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->company?->invoice_identifier
            : null;
    }

    public function getBuyerAddress(): Address
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->company?->address
            : $this->address;
    }

    public function getBuyerPhone(): string|null
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->company?->phone
            : $this->phone;
    }

    public function getBuyerEmail(): string|null
    {
        return $this->email;
    }

    // ------------------------------------------------------
    // -
    // -    Setters
    // -
    // ------------------------------------------------------

    protected $fillable = [
        'reference',
        'person_id',
        'company_id',
        'note',
    ];

    protected function setReferenceAttribute(mixed $value): void
    {
        $this->attributes['reference'] = $value === '' ? null : $value;
    }

    // ------------------------------------------------------
    // -
    // -    Query Scopes
    // -
    // ------------------------------------------------------

    protected array $orderable = [
        'full_name',
        'reference',
        'company',
        'email',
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
                    $subQuery->whereLike('reference', $safeTerm)
                ))
                ->orWhereHas('person', static fn (Builder $subQuery) => (
                    $subQuery->search($term)
                ))
                ->orWhereHas('company', static fn (Builder $subQuery) => (
                    $subQuery->search($term)
                ))
        ));
    }

    /**
     * @param Builder<static> $query
     * @param string          $column
     * @param string          $direction
     *
     * @return Builder<static>
     */
    #[\Override]
    protected function scopeOrderBy(
        Builder $query,
        mixed $column,
        \SortDirection|string $direction = \SortDirection::Ascending,
    ): Builder {
        if (!in_array($column, ['full_name', 'company', 'email'], true)) {
            return parent::scopeOrderBy($query, $column, $direction);
        }

        $subQuery = match ($column) {
            'company' => (
                Company::select('legal_name')
                    ->whereColumn('id', 'beneficiaries.company_id')
            ),
            'full_name' => (
                Person::selectRaw('CONCAT(last_name, \' \', first_name) as full_name')
                    ->whereColumn('id', 'beneficiaries.person_id')
            ),
            'email' => (
                Person::select('email')
                    ->whereColumn('id', 'beneficiaries.person_id')
            ),
        };

        return $query->naturalOrderBy($subQuery, $direction);
    }

    // ------------------------------------------------------
    // -
    // -    Overwritten methods
    // -
    // ------------------------------------------------------

    #[\Override]
    public function delete()
    {
        if ($this->forceDeleting) {
            if (!$this->is_deletable) {
                throw new \LogicException(
                    sprintf("The beneficiary #%d cannot be permanently deleted.", $this->id),
                );
            }

            // - Les brouillons de facture ne sont pas des pièces comptables :
            //   ils peuvent disparaître avec le bénéficiaire.
            $drafts = $this->invoices()
                ->withTrashed()
                ->where('status', InvoiceStatus::DRAFT->value)
                ->get();
            foreach ($drafts as $draft) {
                $draft->forceDelete();
            }
        }

        return parent::delete();
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes liées à une "entity"
    // -
    // ------------------------------------------------------

    /**
     * Permet de savoir si le bénéficiaire est assigné à un événement donné.
     *
     * @param Event $event L'événement à vérifier.
     *
     * @return bool `true` si le bénéficiaire est assigné à l'événement, `false` sinon.
     */
    public function isAssignedToEvent(Event $event): bool
    {
        return $this->events->contains($event->id);
    }

    #[\Override]
    public function edit(array $data): static
    {
        $this->fill(Arr::except($data, ['person', 'user', 'user_id', 'company']));

        // - Entreprise.
        $companyData = $data['company'] ?? null;
        $company = is_array($companyData) ? new Company($companyData) : null;
        $isIndividual = $this->company_id === null && $company === null;

        $person = $this->person ?? new Person();
        $person->fill($data['person'] ?? []);

        if (
            !$this->isValid() ||
            !$person->isValid(enforceBuyerValidation: $isIndividual) ||
            ($company && !$company->isValid())
        ) {
            throw new ValidationsException(array_merge(
                $this->validationErrors(),
                ['person' => $person->validationErrors(enforceBuyerValidation: $isIndividual)],
                ['company' => $company?->validationErrors() ?? null],
            ));
        }

        return dbTransaction(function () use ($person, $company, $isIndividual) {
            if ($company && !$company->exists) {
                if (!$company->save()) {
                    throw new \RuntimeException("Unable to create the beneficiary's related company.");
                }
                $this->company()->associate($company);
            }

            if (!$person->save(['enforceBuyerValidation' => $isIndividual])) {
                throw new \RuntimeException("Unable to save the beneficiary's related person.");
            }
            $this->person()->associate($person);

            if (!$this->save()) {
                throw new \RuntimeException("Unable to save the beneficiary.");
            }

            return $this->refresh();
        });
    }

    // ------------------------------------------------------
    // -
    // -    Serialization
    // -
    // ------------------------------------------------------

    public function serialize(string $format = self::SERIALIZE_DEFAULT): array
    {
        /** @var Beneficiary $beneficiary */
        $beneficiary = tap(clone $this, function (Beneficiary $beneficiary) use ($format) {
            $beneficiary->append(['company']);

            if ($format === self::SERIALIZE_DETAILS) {
                $beneficiary->append(['user', 'stats']);
            }

            // - La suppression définitive n'étant proposée que sur un bénéficiaire déjà
            //   mis à la corbeille, on ne le calcule que pour ce cas là (ou le format détaillé).
            if ($format === self::SERIALIZE_DETAILS || $this->trashed()) {
                $beneficiary->append(['is_deletable']);
            }
        });

        $data = new DotArray($beneficiary->attributesForSerialization());

        if ($format === self::SERIALIZE_SUMMARY) {
            $data->set('company', $beneficiary->company?->serialize(Company::SERIALIZE_SUMMARY));
            $data->delete([
                'user_id',
                'phone',
                'street',
                'additional_street',
                'postal_code',
                'administrative_area',
                'locality',
                'company_id',
                'language',
                'note',
                'is_estimable',
                'is_invoiceable',
                'is_deletable',
                'is_trashed',
            ]);
        }

        return $data
            ->delete([
                'color',
                'can_make_reservation',
                'maintenances_notifications_enabled',
                'person_id',
                'created_at',
                'updated_at',
                'deleted_at',
            ])
            ->all();
    }

    public static function serializeValidation(array $data): array
    {
        $data = new DotArray($data);

        $personFields = [
            'first_name',
            'last_name',
            'email',
            'phone',
            'street',
            'additional_street',
            'postal_code',
            'administrative_area',
            'locality',
            'country',
        ];
        foreach ($personFields as $field) {
            $originalPath = sprintf('person.%s', $field);
            if ($data->has($originalPath) && !$data->has($field)) {
                $data->set($field, $data->get($originalPath));
            }
            $data->delete($originalPath);
        }

        $userFields = ['pseudo', 'email', 'password', 'group'];
        foreach ($userFields as $field) {
            $originalPath = sprintf('user.%s', $field);
            if ($data->has($originalPath) && !$data->has($field)) {
                $data->set($field, $data->get($originalPath));
            }
            $data->delete($originalPath);
        }

        // - Supprime les sous-modèles "vides" (e.g. `'user' => null`).
        foreach (['person', 'user', 'company'] as $subModel) {
            if ($data->isEmpty($subModel)) {
                $data->delete($subModel);
            }
        }

        return $data->all();
    }

    public static function unserialize(array $data): array
    {
        $data = new DotArray($data);

        // - On supprime les éventuels sous-object `person` et `user` dans le payload,
        //   non attendus sous cette forme (les données de la personne liée et de
        //   l'utilisateur lié doivent être fusionnées avec les données du bénéficiaire).
        $data->delete(['person', 'person_id', 'user']);

        if ($data->has('email')) {
            $data->set('person.email', $data->get('email'));
            $data->set('user.email', $data->get('email'));
            $data->delete('email');
        }

        $personFields = [
            'first_name',
            'last_name',
            'phone',
            'street',
            'additional_street',
            'postal_code',
            'administrative_area',
            'locality',
            'country',
        ];
        foreach ($personFields as $field) {
            $originalPath = sprintf('person.%s', $field);
            if ($data->has($field)) {
                $data->set($originalPath, $data->get($field));
                $data->delete($field);
            }
        }

        $userFields = ['pseudo', 'password'];
        foreach ($userFields as $field) {
            $originalPath = sprintf('user.%s', $field);
            if ($data->has($field)) {
                $data->set($originalPath, $data->get($field));
                $data->delete($field);
            }
        }

        return $data->all();
    }
}
