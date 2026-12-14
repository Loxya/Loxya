<?php
declare(strict_types=1);

namespace Loxya\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Loxya\Contracts\Journalable;
use Loxya\Contracts\PeriodInterface;
use Loxya\Services\Auth;
use Loxya\Support\Invoicing\Journal\Chain;
use Loxya\Support\Invoicing\Journal\Closure;
use Loxya\Support\Invoicing\Journal\ClosurePeriod;
use Loxya\Support\Invoicing\Journal\EntryType;
use Loxya\Support\Validation\Validator as V;
use Respect\Validation\Rules as Rule;

/**
 * Une écriture du journal de facturation.
 *
 * @property-read ?int $id
 * @property CarbonImmutable $date
 * @property value-of<EntryType> $type
 * @property value-of<ClosurePeriod>|null $periodicity
 * @property int|null $invoice_id
 * @property-read Invoice|null $invoice
 * @property int|null $invoice_payment_id
 * @property-read InvoicePayment|null $payment
 * @property array $data
 * @property string $previous_signature
 * @property string $signature
 * @property int|null $author_id
 * @property string|null $author_name
 * @property-read User|null $author
 *
 * @method static Builder<static> inPeriod(PeriodInterface $period)
 */
#[Table('invoice_journal', timestamps: false)]
final class InvoiceJournalEntry extends BaseModel
{
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->validation = fn () => [
            'date' => V::notEmpty()->dateTime(),
            'type' => V::enumValue(EntryType::class),
            'periodicity' => V::custom($this->checkPeriodicity(...)),
            'invoice_id' => V::custom($this->checkInvoiceId(...)),
            'invoice_payment_id' => V::custom($this->checkInvoicePaymentId(...)),
            'data' => V::custom($this->checkData(...)),
            'previous_signature' => V::custom($this->checkPreviousSignature(...)),
            'signature' => V::custom($this->checkSignature(...)),
            'author_id' => V::custom($this->checkAuthorId(...)),
            'author_name' => V::custom($this->checkAuthorName(...)),
        ];
    }

    // ------------------------------------------------------
    // -
    // -    Validation
    // -
    // ------------------------------------------------------

    protected function checkInvoiceId(mixed $value): mixed
    {
        V::nullable(V::intVal())->check($value);

        // - Si le type n'est pas valide, on ne va pas plus loin.
        $typeRaw = $this->getAttributeUnsafeValue('type');
        if (!V::enumValue(EntryType::class)->validate($typeRaw)) {
            return true;
        }
        $type = EntryType::from($typeRaw);

        if (!$type->hasInvoice()) {
            return V::nullType();
        }

        return (
            $value !== null &&
            Invoice::includes($value, withTrashed: true)
        );
    }

    protected function checkInvoicePaymentId(mixed $value): mixed
    {
        V::nullable(V::intVal())->check($value);

        // - Si le type n'est pas valide, on ne va pas plus loin.
        $typeRaw = $this->getAttributeUnsafeValue('type');
        if (!V::enumValue(EntryType::class)->validate($typeRaw)) {
            return true;
        }
        $type = EntryType::from($typeRaw);

        if (!$type->hasPayment()) {
            return V::nullType();
        }

        /** @var InvoicePayment|null $payment */
        $payment = $value !== null ? InvoicePayment::find($value) : null;
        if ($payment === null) {
            return false;
        }

        // - Si l'identifiant de la facture n'est pas valide, on ne va pas plus loin.
        $invoiceIdRaw = $this->getAttributeUnsafeValue('invoice_id');
        if (!V::intVal()->validate($invoiceIdRaw)) {
            return true;
        }

        // - Le règlement doit être celui de la facture que l'écriture désigne.
        return $payment->invoice_id === (int) $invoiceIdRaw;
    }

    protected function checkPeriodicity(mixed $value): mixed
    {
        V::nullable(V::enumValue(ClosurePeriod::class))->check($value);

        // - Si le type n'est pas valide, on ne va pas plus loin.
        $typeRaw = $this->getAttributeUnsafeValue('type');
        if (!V::enumValue(EntryType::class)->validate($typeRaw)) {
            return true;
        }
        $type = EntryType::from($typeRaw);

        // - Seule une clôture a une périodicité.
        return $type === EntryType::CLOSURE
            ? $value !== null
            : $value === null;
    }

    protected function checkData(mixed $value): mixed
    {
        if (!is_array($value)) {
            if (!V::nullable(V::json())->validate($value)) {
                return false;
            }
            $value = $value !== null ? $this->fromJson($value) : null;
        }

        // - Si le type n'est pas valide, on ne va pas plus loin.
        $typeRaw = $this->getAttributeUnsafeValue('type');
        if (!V::enumValue(EntryType::class)->validate($typeRaw)) {
            return true;
        }
        $type = EntryType::from($typeRaw);

        // - On vérifie le format des données.
        $cumulatedSchema = V::schemaStrict(
            new Rule\Key('invoices', V::schemaStrict(
                new Rule\Key('count', V::intVal()),
                new Rule\Key('total', (
                    V::arrayType()->each(V::stringType()->decimal(null, 2))
                )),
            )),
            new Rule\Key('payments', V::schemaStrict(
                new Rule\Key('count', V::intVal()),
                new Rule\Key('total', (
                    V::arrayType()->each(V::stringType()->decimal(null, 2))
                )),
            )),
        );
        $schema = match ($type) {
            EntryType::INVOICE => V::schemaStrict(
                new Rule\Key('number', V::notEmpty()->stringType()),
                new Rule\Key('date', V::nullable(V::dateTime('Y-m-d H:i:s'))),
                new Rule\Key('is_credit_note', V::boolType()),
                new Rule\Key('parent_number', V::nullable(V::stringType())),
                new Rule\Key('buyer', V::nullable(V::stringType())),
                new Rule\Key('buyer_registration_id', V::nullable(V::stringType())),
                new Rule\Key('currency', V::notEmpty()->stringType()),
                new Rule\Key('total_without_taxes', V::stringType()->decimal(null, 2)),
                new Rule\Key('total_tax_amount', V::stringType()->decimal(null, 2)),
                new Rule\Key('total_with_taxes', V::stringType()->decimal(null, 2)),
                new Rule\Key('taxes', V::nullable(V::arrayType())),
            ),
            EntryType::PAYMENT => V::schemaStrict(
                new Rule\Key('invoice', V::schemaStrict(
                    new Rule\Key('number', V::notEmpty()->stringType()),
                    new Rule\Key('is_refund', V::boolType()),
                )),
                new Rule\Key('date', V::dateTime('Y-m-d H:i:s')),
                new Rule\Key('amount', V::stringType()->decimal(null, 2)),
                new Rule\Key('method', V::nullable(V::stringType())),
                new Rule\Key('reference', V::nullable(V::stringType())),
                new Rule\Key('currency', V::notEmpty()->stringType()),
                new Rule\Key('taxes', V::nullable(V::arrayType())),
            ),
            EntryType::CLOSURE => V::schemaStrict(
                new Rule\Key('period', V::schemaStrict(
                    new Rule\Key('kind', V::enumValue(ClosurePeriod::class)),
                    new Rule\Key('label', V::notEmpty()->stringType()),
                    new Rule\Key('start', V::date()),
                    new Rule\Key('end', V::date()),
                    new Rule\Key('last_entry_id', V::nullable(V::intVal())),
                )),
                new Rule\Key('totals', $cumulatedSchema),
                new Rule\Key('perpetual', $cumulatedSchema),
                new Rule\Key('archive', V::schemaStrict(
                    new Rule\Key('name', V::notEmpty()->stringType()),
                    new Rule\Key('fingerprint', V::regex('/^[a-f0-9]{64}$/')),
                )),
            ),
            EntryType::BREAKPOINT => V::schemaStrict(
                new Rule\Key('reason', V::notEmpty()->stringType()),
                new Rule\Key('last_entry_id', V::intVal()),
                new Rule\Key('last_signature', V::custom(Chain::isValidSignature(...))),
            ),
        };
        return $schema->validate($value);
    }

    protected function checkSignature(mixed $value): mixed
    {
        V::stringType()->check($value);

        // - On commence par vérifier la signature elle-même.
        if (!Chain::isValidSignature($value)) {
            return false;
        }

        // - Deux écritures ne peuvent pas porter la même signature.
        $alreadyExists = static::query()
            ->where('signature', $value)
            ->when($this->exists, fn (Builder $subQuery) => (
                $subQuery->where('id', '!=', $this->id)
            ))
            ->exists();

        return !$alreadyExists;
    }

    protected function checkPreviousSignature(mixed $value): mixed
    {
        V::stringType()->check($value);

        // - On commence par vérifier la signature elle-même.
        if (!Chain::isValidSignature($value, includeGenesis: true)) {
            return false;
        }

        // - Deux écritures ne peuvent pas être liées à la
        //   même signature d'écriture précédente.
        $alreadyExists = static::query()
            ->where('previous_signature', $value)
            ->when($this->exists, fn (Builder $subQuery) => (
                $subQuery->where('id', '!=', $this->id)
            ))
            ->exists();

        return !$alreadyExists;
    }

    protected function checkAuthorId(mixed $value): mixed
    {
        V::nullable(V::intVal())->check($value);

        // - Si la valeur est à `null`, on ne va pas plus loin.
        if ($value === null) {
            return true;
        }

        return User::includes($value, withTrashed: true);
    }

    protected function checkAuthorName(mixed $value): mixed
    {
        V::nullable(V::length(null, 191))->check($value);

        // - Si l'identifiant de l'auteur n'est pas valide, on ne va pas plus loin
        $authorIdRaw = $this->getAttributeUnsafeValue('author_id');
        if (!V::nullable(V::intVal())->validate($authorIdRaw)) {
            return true;
        }

        // - Si on a un auteur, on doit avoir son nom.
        return $authorIdRaw === null || $value !== null;
    }

    // ------------------------------------------------------
    // -
    // -    Relations
    // -
    // ------------------------------------------------------

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)
            ->withTrashed();
    }

    /** @return BelongsTo<InvoicePayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(InvoicePayment::class, 'invoice_payment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')
            ->withTrashed();
    }

    // ------------------------------------------------------
    // -
    // -    Mutators
    // -
    // ------------------------------------------------------

    protected $casts = [
        'date' => 'immutable_datetime',
        'type' => 'string',
        'periodicity' => 'string',
        'invoice_id' => 'integer',
        'invoice_payment_id' => 'integer',
        'data' => 'array',
        'previous_signature' => 'string',
        'signature' => 'string',
        'author_id' => 'integer',
        'author_name' => 'string',
    ];

    // ------------------------------------------------------
    // -
    // -    Setters
    // -
    // ------------------------------------------------------

    protected $fillable = [
        'date',
        'type',
        'periodicity',
        'invoice_id',
        'invoice_payment_id',
        'data',
        'author_id',
        'author_name',
    ];

    // ------------------------------------------------------
    // -
    // -    Query Scopes
    // -
    // ------------------------------------------------------

    /**
     * @param Builder<static> $query
     * @param PeriodInterface $period
     *
     * @return Builder<static>
     */
    protected function scopeInPeriod(Builder $query, PeriodInterface $period): Builder
    {
        $start = $period->getStartDate();
        $end = $period->getEndDate();

        return $query->where(static fn (Builder $subQuery) => (
            $subQuery
                ->where('date', '>=', $start)
                ->when($end !== null, static fn (Builder $subSubQuery) => (
                    $subSubQuery->where('date', '<', $end)
                ))
        ));
    }

    // ------------------------------------------------------
    // -
    // -    Overwritten methods
    // -
    // ------------------------------------------------------

    #[\Override]
    public function save(array $options = [])
    {
        if ($this->exists) {
            throw new \LogicException("A recorded journal entry cannot be modified.");
        }
        return parent::save($options);
    }

    #[\Override]
    public function delete()
    {
        throw new \LogicException("A recorded journal entry cannot be deleted.");
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes de "repository"
    // -
    // ------------------------------------------------------

    /**
     * Inscrit une écriture au journal.
     *
     * @param Journalable $subject Ce dont on inscrit l'opération : une facture, un
     *                             règlement, une clôture de période ou une rupture
     *                             de chaînage.
     *
     * @return static L'écriture inscrite.
     */
    public static function addEntry(Journalable $subject): static
    {
        $author = Auth::user();
        $payment = $subject instanceof InvoicePayment ? $subject : null;
        $invoice = $payment?->invoice ?? ($subject instanceof Invoice ? $subject : null);
        $periodicity = $subject instanceof Closure ? $subject->periodicity : null;

        $entry = new static([
            'date' => CarbonImmutable::now(),
            'type' => $subject->getJournalEntryType()->value,
            'periodicity' => $periodicity?->value,
            'invoice_id' => $invoice?->id,
            'invoice_payment_id' => $payment?->id,
            'data' => $subject->getJournalData(),
            'author_id' => $author?->id,
            'author_name' => $author?->full_name,
        ]);

        // - Signatures.
        $entry->previous_signature = (
            static::latestSignature(withLock: true)
                ?? Chain::GENESIS
        );
        $entry->signature = Chain::sign($entry);

        if (!$entry->save()) {
            throw new \RuntimeException("Unable to record the invoice journal entry.");
        }

        return $entry;
    }

    /**
     * Retourne la signature de la dernière écriture du journal.
     *
     * @param bool $withLock Faut-il verrouiller l'écriture lue
     *                       jusqu'à la fin de la transaction ?
     *
     * @return string|null La signature, ou `null` si le journal est vide.
     */
    public static function latestSignature(bool $withLock = false): ?string
    {
        /** @var static|null $latest */
        $latest = static::query()
            ->orderBy('id', \SortDirection::Descending)
            ->when($withLock, static fn (Builder $query) => (
                $query->lockForUpdate()
            ))
            ->first();

        return $latest?->signature;
    }
}
