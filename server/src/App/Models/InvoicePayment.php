<?php
declare(strict_types=1);

namespace Loxya\Models;

use Adbar\Dot as DotArray;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Loxya\Contracts\Journalable;
use Loxya\Contracts\Serializable;
use Loxya\Models\Casts\AsDecimal;
use Loxya\Models\Enums\BillingFormat;
use Loxya\Models\Traits\Serializer;
use Loxya\Services\Cloud;
use Loxya\Support\Arr;
use Loxya\Support\Invoicing\Journal\EntryType;
use Loxya\Support\Invoicing\PaymentMethod;
use Loxya\Support\Invoicing\ReportingMode;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Math\Decimal;
use Loxya\Support\Validation\Rules\SchemaStrict;
use Loxya\Support\Validation\Validator as V;
use Respect\Validation\Rules as Rule;

/**
 * Paiement d'une facture.
 *
 * // - Tax type.
 * @phpstan-type TaxBreakdown array{
 *     service: array{ base: Decimal, total: Decimal },
 *     goods: array{ base: Decimal, total: Decimal }
 * }
 * @phpstan-type TaxDataSpecial array{
 *     type: value-of<TaxRegime>,
 *     reason: list<string>,
 *     amount: Decimal,
 *     breakdown: TaxBreakdown,
 * }
 * @phpstan-type TaxDataStandard array{
 *     type: value-of<TaxRegime>,
 *     rate: Decimal,
 *     amount: Decimal,
 *     breakdown: TaxBreakdown,
 * }
 * @phpstan-type TaxData TaxDataSpecial|TaxDataStandard
 *
 * // - Reportable amount type.
 * @phpstan-type ReportableAmount array{
 *     credit: Decimal,
 *     debit: Decimal,
 * }
 *
 * @property-read ?int $id
 * @property int $invoice_id
 * @property-read Invoice $invoice
 * @property CarbonImmutable $date
 * @property value-of<PaymentMethod>|null $method
 * @property-read array|null $raw_taxes_breakdown
 * @property list<TaxData>|null $taxes_breakdown
 * @property Decimal $amount
 * @property-read ReportableAmount $amount_reportable
 * @property string|null $reference
 * @property bool $has_reporting
 * @property-read bool $is_reported
 * @property-read bool $is_failed
 * @property-read InvoicePaymentReporting|null $reporting
 * @property CarbonImmutable $created_at
 *
 * @property-read Collection<array-key, InvoicePaymentReporting> $reportings
 * @property-read Collection<array-key, InvoiceJournalEntry> $journalEntries
 *
 * @method static Builder<static> unreported()
 */
#[Table('invoice_payments')]
final class InvoicePayment extends BaseModel implements Serializable, Journalable
{
    use Serializer;

    public const string|null UPDATED_AT = null;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->validation = fn () => [
            'invoice_id' => V::custom($this->checkInvoiceId(...)),
            'date' => V::notEmpty()->dateTime(),
            'method' => V::nullable(V::enumValue(PaymentMethod::class)),
            'taxes_breakdown' => V::custom($this->checkTaxesBreakdown(...)),
            'amount' => V::custom($this->checkAmount(...)),
            'reference' => V::nullable(V::length(1, 191)),
            'has_reporting' => V::custom($this->checkHasReporting(...)),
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

        // - L'identifiant de la facture n'est pas encore défini, on skip.
        if (!$this->exists && $value === null) {
            return true;
        }

        /** @var Invoice|null $invoice */
        $invoice = Invoice::withTrashed()->find($value);
        if ($invoice === null) {
            return false;
        }

        // - Si la valeur du champ n'a pas changée, on ne va pas plus loin.
        if ($this->exists && !$this->isDirty('invoice_id')) {
            return true;
        }

        // - On ne peut pas enregistrer de paiement pour une facture annulée.
        return !$invoice->trashed() && !$invoice->is_cancelled;
    }

    protected function checkHasReporting(mixed $value): mixed
    {
        V::boolType()->check($value);

        // - Un paiement non soumis au reporting est toujours valide.
        if ($value === false) {
            return true;
        }

        // - Sinon, il ne peut l'être que si sa facture est
        //   elle-même soumise au reporting.
        if (!($this->invoice?->has_reporting ?? true)) {
            return false;
        }

        // - Si la ventilation est invalide, on ne peut pas aller plus loin.
        $breakdownRaw = $this->getAttributeUnsafeValue('taxes_breakdown');
        if (!V::custom($this->checkTaxesBreakdown(...))->validate($breakdownRaw)) {
            return true;
        }

        // - Si la facture parente n'est pas récupérable, on ne va pas plus loin.
        if ($this->invoice === null) {
            return true;
        }
        $sellerCountry = $this->invoice->seller_country;

        // - Si le montant est invalide, on ne peut pas aller plus loin.
        $rawAmount = $this->getAttributeUnsafeValue('amount');
        if (!V::floatVal()->validate($rawAmount)) {
            return true;
        }

        // - On vérifie qu'il reste quelque chose à déclarer : sans ventilation, c'est
        //   le paiement entier ; avec, c'est dès qu'une de ses lignes n'est pas nulle,
        //   le total pouvant s'annuler sans que la taxe par taux ne bouge.
        $reportableTaxes = $sellerCountry->getReportablePaymentTaxes($this);
        return $reportableTaxes === null
            ? !Decimal::of($rawAmount)->isZero()
            : !empty($reportableTaxes);
    }

    protected function checkTaxesBreakdown(mixed $value): mixed
    {
        if (!is_array($value)) {
            if (!V::nullable(V::json())->validate($value)) {
                return false;
            }
            $value = $value !== null ? $this->fromJson($value) : null;
        }

        // - Si c'est un ancien format, pas de détails des taxes.
        $format = $this->invoice?->format ?? BillingFormat::current()->value;
        if ($format < BillingFormat::V3->value) {
            return V::nullType();
        }

        $amountCheck = static function ($subValue): bool {
            V::floatVal()->check($subValue);
            $subValue = Decimal::of($subValue);

            return (
                $subValue->isGreaterThan(-1_000_000_000_000) &&
                $subValue->isLessThan(1_000_000_000_000) &&
                $subValue->getScale() <= 2
            );
        };

        $rateCheck = static function ($subValue): bool {
            V::floatVal()->check($subValue);
            $subValue = Decimal::of($subValue);

            return (
                $subValue->isGreaterThanOrEqualTo(0) &&
                $subValue->isLessThanOrEqualTo(100) &&
                $subValue->getScale() <= 3
            );
        };

        $schema = V::arrayType()->notEmpty()->each(V::custom(static fn ($taxValue) => V::anyOf(
            // - Régime standard.
            new SchemaStrict(
                new Rule\Key('type', V::equals(TaxRegime::STANDARD->value)),
                new Rule\Key('rate', V::custom($rateCheck)),
                new Rule\Key('amount', V::custom($amountCheck)),
                new Rule\Key('breakdown', V::schemaStrict(
                    new Rule\Key('service', V::schemaStrict(
                        new Rule\Key('base', V::custom($amountCheck)),
                        new Rule\Key('total', V::custom($amountCheck)),
                    )),
                    new Rule\Key('goods', V::schemaStrict(
                        new Rule\Key('base', V::custom($amountCheck)),
                        new Rule\Key('total', V::custom($amountCheck)),
                    )),
                )),
            ),
            // - Exemption / régime non-standard.
            new SchemaStrict(
                new Rule\Key('type', V::custom(static fn ($value) => (
                    V::enumValue(TaxRegime::class)->validate($value) &&
                    !TaxRegime::from($value)->isStandard()
                ))),
                new Rule\Key('reason', V::arrayType()->each(V::stringType())),
                new Rule\Key('amount', V::custom($amountCheck)),
                new Rule\Key('breakdown', V::schemaStrict(
                    new Rule\Key('service', V::schemaStrict(
                        new Rule\Key('base', V::custom($amountCheck)),
                        new Rule\Key('total', V::custom($amountCheck)),
                    )),
                    new Rule\Key('goods', V::schemaStrict(
                        new Rule\Key('base', V::custom($amountCheck)),
                        new Rule\Key('total', V::custom($amountCheck)),
                    )),
                )),
            ),
        )));
        if (!$schema->validate($value)) {
            return false;
        }

        // - On vérifie la cohérence de la ventilation par nature.
        return Arr::every($value, static function ($tax) {
            if (!isset($tax['breakdown'])) {
                return true;
            }

            $total = Decimal::zero()
                ->plus($tax['breakdown']['service']['base'])
                ->plus($tax['breakdown']['service']['total'])
                ->plus($tax['breakdown']['goods']['base'])
                ->plus($tax['breakdown']['goods']['total']);

            return Decimal::of($tax['amount'])->isEqualTo($total);
        });
    }

    protected function checkAmount(mixed $value): mixed
    {
        V::floatVal()->check($value);
        $value = Decimal::of($value);

        // - Le paiement ne peut pas être à `0`.
        if ($value->isZero()) {
            return false;
        }

        // - Note: Les paiements négatifs sont autorisés pour
        //   les annulations d'une précédent paiement.
        $isValid = (
            $value->isGreaterThan(-1_000_000_000_000) &&
            $value->isLessThan(1_000_000_000_000) &&
            $value->getScale() <= 2
        );
        if (!$isValid) {
            return false;
        }

        // - Vérification de la cohérence avec la ventilation.
        $breakdownRaw = $this->getAttributeUnsafeValue('taxes_breakdown');
        if (V::custom($this->checkTaxesBreakdown(...))->validate($breakdownRaw)) {
            $breakdown = !is_array($breakdownRaw)
                ? ($breakdownRaw !== null ? $this->fromJson($breakdownRaw) : null)
                : $breakdownRaw;

            if ($breakdown !== null) {
                $breakdownTotal = collect($breakdown)->reduce(
                    static fn (Decimal $total, array $tax) => (
                        $total->plus($tax['amount'])
                    ),
                    Decimal::zero(),
                );
                if (!$breakdownTotal->isEqualTo($value)) {
                    return false;
                }
            }
        }

        // - Si on est dans un update et que le champ n'a pas changé, on laisse passer.
        if ($this->exists && !$this->isDirty('amount')) {
            return true;
        }

        // - Si la facture parente n'est pas récupérable, on ne va pas plus loin.
        if ($this->invoice === null) {
            return true;
        }

        $alreadyPaid = $this->invoice->payments
            ->filter(fn (InvoicePayment $payment) => (
                !$this->exists || $payment->id !== $this->id
            ))
            ->reduce(
                static fn (Decimal $carry, InvoicePayment $payment) => (
                    $carry->plus($payment->amount)
                ),
                Decimal::zero(),
            );

        $alreadyPaid = Decimal::max($alreadyPaid, 0);
        $dueAmount = $this->invoice->total_with_taxes->abs();
        $remaining = $dueAmount->minus($alreadyPaid);

        if ($value->isPositive()) {
            // - Une facture soldée n'accepte plus de paiement positif et
            //   un paiement positif ne peut pas dépasser le restant dû.
            if ($remaining->isNegativeOrZero() || $value->isGreaterThan($remaining)) {
                return 'payment-amount-exceeds-remaining-due';
            }
        } else {
            // - Un montant négatif (annulation) ne peut pas dépasser, en
            //   valeur absolue, ce qui a déjà été collecté.
            if ($value->abs()->isGreaterThan($alreadyPaid)) {
                return 'payment-reversal-exceeds-paid-amount';
            }
        }

        return true;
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

    /** @return HasOne<InvoicePaymentReporting, $this> */
    public function reporting(): HasOne
    {
        return $this->hasOne(InvoicePaymentReporting::class, 'invoice_payment_id')
            ->latestOfMany(['created_at', 'id']);
    }

    /** @return HasMany<InvoicePaymentReporting, $this> */
    public function reportings(): HasMany
    {
        return $this->hasMany(InvoicePaymentReporting::class, 'invoice_payment_id')
            ->orderBy('created_at', \SortDirection::Descending)
            ->orderBy('id', \SortDirection::Descending);
    }

    /** @return HasMany<InvoiceJournalEntry, $this> */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(InvoiceJournalEntry::class, 'invoice_payment_id')
            ->orderBy('id');
    }

    // ------------------------------------------------------
    // -
    // -    Mutators
    // -
    // ------------------------------------------------------

    protected $appends = [
        'amount_reportable',
        'is_reported',
        'is_failed',
        'reporting',
    ];

    protected $casts = [
        'invoice_id' => 'integer',
        'date' => 'immutable_datetime',
        'method' => 'string',
        'amount' => AsDecimal::class,
        'taxes_breakdown' => 'array',
        'reference' => 'string',
        'has_reporting' => 'boolean',
        'created_at' => 'immutable_datetime',
    ];

    /** @return ReportableAmount */
    protected function getAmountReportableAttribute(): array
    {
        $credit = Decimal::zero()->toScale(2);
        $debit = Decimal::zero()->toScale(2);

        $invoice = $this->invoice;
        if (!$this->has_reporting || $invoice === null) {
            return compact('credit', 'debit');
        }
        $sellerCountry = $invoice->seller_country;

        // - Sur une facture de remboursement, la ventilation enregistrée
        //   est l'image de la facture : c'est son inverse qui est déclaré.
        //   (e.g. le paiement d'un avoir de 120€, enregistré à +120€,
        //   est déclaré à -120€)
        $isRefundInvoice = $invoice->is_refund;

        // - Sans ventilation, la répartition est inconnue :
        //   tout le paiement est alors considéré transmissible.
        $taxes = $sellerCountry->getReportablePaymentTaxes($this);
        if ($taxes === null) {
            $amount = !$isRefundInvoice ? $this->amount : $this->amount->negated();
            return $amount->isNegative()
                ? ['credit' => $credit, 'debit' => $amount->abs()]
                : ['credit' => $amount, 'debit' => $debit];
        }

        foreach ($taxes as $tax) {
            $amount = !$isRefundInvoice ? $tax['amount'] : $tax['amount']->negated();
            if ($amount->isNegative()) {
                $debit = $debit->plus($amount->abs());
                continue;
            }
            $credit = $credit->plus($amount);
        }

        return compact('credit', 'debit');
    }

    protected function getIsReportedAttribute(): bool
    {
        // - Un paiement est considéré reporté dès qu'il a une déclaration qui tient:
        //   une déclaration en échec n'enregistre rien chez le destinataire, le
        //   paiement reste donc à transmettre.
        return (
            $this->reporting !== null &&
            !$this->reporting->is_failed
        );
    }

    protected function getIsFailedAttribute(): bool
    {
        return $this->reporting?->is_failed ?? false;
    }

    protected function getReportingAttribute(): InvoicePaymentReporting|null
    {
        return $this->getRelationValue('reporting');
    }

    /** @return Collection<array-key, InvoicePaymentReporting> */
    protected function getReportingsAttribute(): Collection
    {
        return $this->getRelationValue('reportings');
    }

    protected function getRawTaxesBreakdownAttribute(): array|null
    {
        $rawValue = $this->getAttributeFromArray('taxes_breakdown');
        return $this->castAttribute('taxes_breakdown', $rawValue);
    }

    /** @return list<TaxData>|null */
    protected function getTaxesBreakdownAttribute(mixed $value): array|null
    {
        $breakdown = $this->castAttribute('taxes_breakdown', $value);
        if ($breakdown === null) {
            return null;
        }

        return array_map(
            static function ($tax) {
                $type = TaxRegime::from($tax['type']);

                $entry = array_replace($tax, [
                    'amount' => Decimal::of($tax['amount'] ?? 0)->toScale(2),
                    'breakdown' => [
                        'service' => [
                            'base' => Decimal::of($tax['breakdown']['service']['base'] ?? 0)->toScale(2),
                            'total' => Decimal::of($tax['breakdown']['service']['total'] ?? 0)->toScale(2),
                        ],
                        'goods' => [
                            'base' => Decimal::of($tax['breakdown']['goods']['base'] ?? 0)->toScale(2),
                            'total' => Decimal::of($tax['breakdown']['goods']['total'] ?? 0)->toScale(2),
                        ],
                    ],
                ]);
                if ($type === TaxRegime::STANDARD) {
                    $entry['rate'] = Decimal::of($tax['rate'])->toScale(3);
                }
                return $entry;
            },
            $breakdown,
        );
    }

    // ------------------------------------------------------
    // -
    // -    Setters
    // -
    // ------------------------------------------------------

    protected $fillable = [
        'invoice_id',
        'date',
        'method',
        'amount',
        'taxes_breakdown',
        'reference',
        'has_reporting',
    ];

    protected function setMethodAttribute(mixed $value): void
    {
        $value = $value instanceof PaymentMethod ? $value->value : $value;
        $this->attributes['method'] = $value;
    }

    protected function setReferenceAttribute(mixed $value): void
    {
        $value = is_string($value) ? trim($value) : $value;
        $this->attributes['reference'] = empty($value) ? null : $value;
    }

    protected function setTaxesBreakdownAttribute(mixed $value): void
    {
        $value = is_array($value) && empty($value) ? null : $value;
        $value = $value !== null ? $this->castAttributeAsJson('taxes_breakdown', $value) : null;
        $this->attributes['taxes_breakdown'] = $value;
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes publiques
    // -
    // ------------------------------------------------------

    /**
     * Transmet électroniquement ce paiement.
     *
     * @return bool `true` si la transmission a réussi, `false` sinon.
     */
    public function report(): bool
    {
        if (!$this->has_reporting || $this->is_reported) {
            throw new \LogicException("This payment has nothing pending to transmit.");
        }

        // - Un paiement ne peut être transmis (ou déclaré transmis)
        //   qu'une fois sa facture elle-même transmise.
        $invoice = $this->invoice;
        if (!$invoice->is_reported || $invoice->is_reporting_rejected) {
            throw new \LogicException("The invoice of this payment has not been reported.");
        }

        // - Sans abonnement actif à Loxya / Loxya Cloud, Loxya ne peut pas transmettre.
        $cloud = container(Cloud::class);
        if (!$cloud->hasSubscription()) {
            throw new \DomainException("An active Loxya Cloud subscription is required to transmit.");
        }

        // - Idem pour une organisation dont l'identité n'est pas vérifiée...
        if (!$cloud->hasVerifiedIdentity()) {
            throw new \DomainException("The identity of this organization has not been verified yet.");
        }

        try {
            $report = $cloud->reportInvoicePayment($this);

            $this->reportings()->create([
                'xid' => $report['id'],
                'mode' => $report['mode'],
            ]);
        } catch (\Throwable) {
            return false;
        }

        $this->refresh();
        return true;
    }

    /**
     * Déclare ce paiement comme transmis manuellement,
     * en dehors de Loxya.
     */
    public function markReported(): void
    {
        if (!$this->has_reporting || $this->is_reported) {
            throw new \LogicException("This payment has nothing pending to mark as reported.");
        }

        // - Un paiement ne peut être transmis (ou déclaré transmis)
        //   qu'une fois sa facture elle-même transmise.
        $invoice = $this->invoice;
        if (!$invoice->is_reported || $invoice->is_reporting_rejected) {
            throw new \LogicException("The invoice of this payment has not been reported.");
        }

        $this->reportings()->create([
            'mode' => ReportingMode::MANUAL,
        ]);

        $this->refresh();
    }

    // ------------------------------------------------------
    // -
    // -    Query Scopes
    // -
    // ------------------------------------------------------

    /**
     * @param Builder<static> $query
     *
     * @return Builder<static>
     */
    protected function scopeUnreported(Builder $query): Builder
    {
        return $query->where(static fn (Builder $subQuery) => (
            $subQuery
                ->where('has_reporting', true)
                ->where(static fn (Builder $subSubQuery) => (
                    $subSubQuery
                        ->whereDoesntHave('reporting')
                        ->orWhereHas('reporting', static fn (Builder $reportingQuery) => (
                            $reportingQuery->where('is_failed', true)
                        ))
                ))
        ));
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes liées à la journalisation
    // -
    // ------------------------------------------------------

    #[\Override]
    public function getJournalEntryType(): EntryType
    {
        return EntryType::PAYMENT;
    }

    #[\Override]
    public function getJournalData(): array
    {
        $invoice = $this->invoice;

        return [
            'invoice' => [
                'number' => $invoice->number,
                'is_refund' => $invoice->is_refund,
            ],
            'date' => $this->date->format('Y-m-d H:i:s'),
            'amount' => (string) $this->amount,
            'method' => $this->method,
            'reference' => $this->reference,
            'currency' => (string) $invoice->currency,
            'taxes' => $this->raw_taxes_breakdown,
        ];
    }

    // ------------------------------------------------------
    // -
    // -    Overwritten methods
    // -
    // ------------------------------------------------------

    #[\Override]
    public function save(array $options = [])
    {
        // - Les données du cœur d'un règlement ne se modifient pas.
        $immutableFields = [
            'invoice_id',
            'date',
            'amount',
            'method',
            'reference',
            'taxes_breakdown',
        ];
        if ($this->exists && $this->isDirty($immutableFields)) {
            throw new \LogicException((
                "The core data of a recorded payment cannot be modified."
            ));
        }

        return parent::save($options);
    }

    #[\Override]
    public function delete()
    {
        throw new \LogicException("A recorded payment cannot be deleted.");
    }

    // ------------------------------------------------------
    // -
    // -    Serialization
    // -
    // ------------------------------------------------------

    public function serialize(): array
    {
        return (new DotArray($this->attributesForSerialization()))
            ->delete(['invoice_id', 'created_at'])
            ->all();
    }
}
