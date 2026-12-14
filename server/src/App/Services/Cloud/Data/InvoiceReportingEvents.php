<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Data;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Loxya\Support\Assert;
use Loxya\Support\Invoicing\InvoiceReportingStatus;
use Loxya\Support\Invoicing\PaymentFailureStatus;
use Loxya\Support\Validation\Validator as V;
use Respect\Validation\Rules as Rule;

/** Une liste d'événements de transmission de factures et d'encaissements. */
final readonly class InvoiceReportingEvents
{
    /**
     * Les événements de transmission de facture.
     *
     * @var list<InvoiceReportingEvent>
     */
    private array $reportingEvents;

    /**
     * Les événements d'encaissement.
     *
     * @var list<InvoiceReportingPaymentEvent>
     */
    private array $paymentsEvents;

    /**
     * Les identifiants des événements de transmission de facture que cette version de Loxya ne connaît pas.
     *
     * @var list<string>
     */
    private array $unsupportedReportingEventXids;

    /** Indique s'il reste des événements à récupérer. */
    private bool $hasMore;

    /**
     * Permet de créer la représentation des événements non récupérés.
     *
     * @param list<InvoiceReportingEvent>        $reportingEvents               Les événements de transmission de facture.
     * @param list<InvoiceReportingPaymentEvent> $paymentsEvents                Les événements d'encaissement.
     * @param list<string>                       $unsupportedReportingEventXids Les identifiants des événements de transmission
     *                                                                          de facture inconnus de Loxya.
     * @param bool                               $hasMore                       S'il reste des événements à récupérer.
     */
    public function __construct(
        array $reportingEvents,
        array $paymentsEvents,
        array $unsupportedReportingEventXids,
        bool $hasMore,
    ) {
        Assert::allIsInstanceOf($reportingEvents, InvoiceReportingEvent::class);
        Assert::allIsInstanceOf($paymentsEvents, InvoiceReportingPaymentEvent::class);
        Assert::allString($unsupportedReportingEventXids);

        $this->reportingEvents = $reportingEvents;
        $this->paymentsEvents = $paymentsEvents;
        $this->unsupportedReportingEventXids = $unsupportedReportingEventXids;
        $this->hasMore = $hasMore;
    }

    /**
     * Retourne les événements de transmission de facture, regroupés par transmission.
     *
     * @return Collection<string, Collection<int, InvoiceReportingEvent>>
     *         Les événements, par identifiant de transmission.
     */
    public function getReportingEvents(): Collection
    {
        return collect($this->reportingEvents)->groupBy((
            static fn (InvoiceReportingEvent $step) => (
                $step->getReportingXid()
            )
        ));
    }

    /**
     * Retourne les événements d'encaissement, regroupés par transmission.
     *
     * @return Collection<string, Collection<int, InvoiceReportingPaymentEvent>>
     *         Les événements, par identifiant de transmission.
     */
    public function getPaymentsEvents(): Collection
    {
        return collect($this->paymentsEvents)->groupBy((
            static fn (InvoiceReportingPaymentEvent $failure) => (
                $failure->getReportingXid()
            )
        ));
    }

    /**
     * Retourne les identifiants des transmissions concernées par les événements
     * (de transmission de facture comme d'encaissement).
     *
     * @return list<string> Les identifiants des transmissions.
     */
    public function getReportingXids(): array
    {
        return $this->getReportingEvents()->keys()
            ->merge($this->getPaymentsEvents()->keys())
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Retourne les identifiants des événements de transmission
     * de facture que cette version de Loxya ne connaît pas.
     *
     * @return list<string> Les identifiants des événements inconnus.
     */
    public function getUnsupportedReportingEventXids(): array
    {
        return $this->unsupportedReportingEventXids;
    }

    /**
     * Indique s'il reste des événements à récupérer.
     *
     * @return bool `true` s'il en reste, `false` sinon.
     */
    public function hasMore(): bool
    {
        return $this->hasMore;
    }

    /**
     * Retourne les événements de transmission de facture
     * et d'encaissement d'une transmission donnée.
     *
     * @param string $reportingXid L'identifiant de la transmission.
     *
     * @return array{
     *             reporting: list<InvoiceReportingEvent>,
     *             payments: list<InvoiceReportingPaymentEvent>,
     *         }
     *         Les événements de la transmission.
     */
    public function getByReportingXid(string $reportingXid): array
    {
        return [
            'reporting' => (
                $this->getReportingEvents()
                    ->get($reportingXid, collect())
                    ->values()
                    ->all()
            ),
            'payments' => (
                $this->getPaymentsEvents()
                    ->get($reportingXid, collect())
                    ->values()
                    ->all()
            ),
        ];
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes utilitaires
    // -
    // ------------------------------------------------------

    /**
     * Construit une instance à partir d'un tableau.
     *
     * @param array $data Les données, sous forme de tableau.
     *
     * @return static L'instance ainsi créée.
     *
     * @throws \InvalidArgumentException Si les données ne sont pas exploitables.
     */
    public static function fromArray(array $data): static
    {
        $schema = V::schema(
            new Rule\Key('reporting', V::arrayType()->each(V::schema(
                new Rule\Key('id', V::stringType()),
                new Rule\Key('reportingId', V::stringType()),
                new Rule\Key('date', V::dateTime()),
                new Rule\Key('status', V::stringType()),
                new Rule\Key('reason', V::nullable(V::stringType())),
                new Rule\Key('message', V::nullable(V::stringType()), false),
                new Rule\Key('payload', V::nullable(V::arrayType()), false),
            ))),
            new Rule\Key('payments', V::arrayType()->each(V::schema(
                new Rule\Key('id', V::stringType()),
                new Rule\Key('reportingId', V::stringType()),
                new Rule\Key('status', V::enumValue(PaymentFailureStatus::class)),
                new Rule\Key('date', V::dateTime()),
                new Rule\Key('reason', V::nullable(V::stringType())),
                new Rule\Key('payload', V::nullable(V::arrayType()), false),
            ))),
            new Rule\Key('hasMore', V::boolType()),
        );
        Assert::schema($data, $schema, "Invalid invoice reporting events data.");

        $reportingEvents = [];
        $unsupportedReportingEventXids = [];
        foreach ($data['reporting'] as $rawStep) {
            $status = InvoiceReportingStatus::tryFrom($rawStep['status']);
            if ($status === null) {
                $unsupportedReportingEventXids[] = $rawStep['id'];
                continue;
            }

            // - L'étape est horodatée en temps universel, l'application
            //   écrivant en heure locale : on la ramène dans la sienne.
            $date = CarbonImmutable::parse($rawStep['date'])
                ->setTimezone(date_default_timezone_get());

            $reportingEvents[] = new InvoiceReportingEvent(
                xid: $rawStep['id'],
                reportingXid: $rawStep['reportingId'],
                date: $date,
                status: $status,
                reason: $rawStep['reason'],
                message: $rawStep['message'] ?? null,
                payload: $rawStep['payload'] ?? null,
            );
        }

        $paymentsEvents = [];
        foreach ($data['payments'] as $rawFailure) {
            // - Comme pour les étapes, l'horodatage est universel.
            $date = CarbonImmutable::parse($rawFailure['date'])
                ->setTimezone(date_default_timezone_get());

            $paymentsEvents[] = new InvoiceReportingPaymentEvent(
                xid: $rawFailure['id'],
                reportingXid: $rawFailure['reportingId'],
                status: PaymentFailureStatus::from($rawFailure['status']),
                date: $date,
                reason: $rawFailure['reason'],
                payload: $rawFailure['payload'] ?? null,
            );
        }

        return new static(
            $reportingEvents,
            $paymentsEvents,
            $unsupportedReportingEventXids,
            $data['hasMore'],
        );
    }
}
