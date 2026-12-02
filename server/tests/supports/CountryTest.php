<?php
declare(strict_types=1);

namespace Loxya\Tests;

use Loxya\Models\Invoice;
use Loxya\Models\InvoicePayment;
use Loxya\Support\Arr;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeEu;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeFr;
use Loxya\Support\Math\Decimal;
use Loxya\Support\Math\RoundingMode;

final class CountryTest extends TestCase
{
    public function testGetReportablePaymentTaxes(): void
    {
        $invoice = tap(Invoice::findOrFail(5), static function (Invoice $invoice) {
            $invoice->is_prepayment = false;
        });
        $sellerCountry = $invoice->seller_country;

        $makePayment = static function (Invoice $invoice, ?array $taxes): InvoicePayment {
            $taxesBreakdown = $taxes === null ? null : array_map(
                static function (array $tax): array {
                    $rate = $tax['rate'] ?? '0';
                    $regime = $tax['regime'];

                    $line = [
                        'type' => $regime->value,
                        'breakdown' => Arr::mapWithKeys(
                            ['goods', 'service'],
                            static fn (string $part): array => [$part => [
                                'base' => Decimal::of($tax[$part] ?? '0.00'),
                                'total' => Decimal::of($tax[$part] ?? '0.00')
                                    ->multipliedBy($rate)
                                    ->dividedBy(100, 2, RoundingMode::HALF_UP),
                            ]],
                        ),
                    ];

                    // - Hors régime standard, l'opération n'est pas taxée :
                    //   elle porte un motif d'exonération, et non un taux.
                    if ($regime === TaxRegime::STANDARD) {
                        $line['rate'] = Decimal::of($rate);
                    } else {
                        $line['reason'] = $tax['reason'] ?? [];
                    }

                    $line['amount'] = collect($line['breakdown'])
                        ->reduce(
                            static fn (Decimal $total, array $part): Decimal => (
                                $total->plus($part['base'])->plus($part['total'])
                            ),
                            Decimal::zero(),
                        )
                        ->toScale(2);

                    return $line;
                },
                $taxes,
            );

            $amount = $taxesBreakdown === null
                ? Decimal::of('288.00')
                : array_reduce(
                    $taxesBreakdown,
                    static fn (Decimal $total, array $tax): Decimal => (
                        $total->plus($tax['amount'])
                    ),
                    Decimal::zero(),
                );

            $payment = $invoice->payments()->make([
                'date' => $invoice->date,
                'amount' => $amount,
                'taxes_breakdown' => $taxesBreakdown,
            ]);
            $payment->setRelation('invoice', $invoice);
            return $payment;
        };

        $getReportableTaxes = static function (InvoicePayment $payment) use ($sellerCountry): ?array {
            $taxes = $sellerCountry->getReportablePaymentTaxes($payment);
            return $taxes === null ? null : array_map(
                static fn (array $tax) => [
                    'rate' => (string) $tax['rate'],
                    'amount' => (string) $tax['amount'],
                ],
                $taxes,
            );
        };

        // - Deux postes de même taux ne font qu'une ligne de déclaration, et
        //   la part des biens n'est pas exigible à l'encaissement hors acompte.
        $payment = $makePayment($invoice, [
            ['regime' => TaxRegime::STANDARD, 'rate' => '20', 'service' => '60.00', 'goods' => '40.00'],
            ['regime' => TaxRegime::STANDARD, 'rate' => '20', 'service' => '20.00'],
        ]);
        $this->assertSame(
            [['rate' => '20.000', 'amount' => '96.00']],
            $getReportableTaxes($payment),
        );

        // - Sur un acompte, la T.V.A. des biens est exigible à l'encaissement aussi.
        $invoice->is_prepayment = true;
        $this->assertSame(
            [['rate' => '20.000', 'amount' => '144.00']],
            $getReportableTaxes($payment),
        );
        $invoice->is_prepayment = false;

        // - Hors régime standard, l'opération n'est pas taxée : elle se
        //   déclare au taux zéro, et les postes qui le partagent se cumulent.
        $payment = $makePayment($invoice, [
            ['regime' => TaxRegime::EXPORT, 'service' => '30.00'],
            [
                'regime' => TaxRegime::EXEMPTED,
                'service' => '50.00',
                'reason' => [VatExemptionCodeEu::VATEX_EU_79_C->value],
            ],
        ]);
        $this->assertSame(
            [['rate' => '0.000', 'amount' => '80.00']],
            $getReportableTaxes($payment),
        );

        // - L'auto-liquidation (le preneur est redevable), le hors champ de la T.V.A.
        //   et une exonération hors du champ de la réforme n'ont rien à déclarer.
        $payment = $makePayment($invoice, [
            ['regime' => TaxRegime::REVERSE_CHARGE, 'service' => '100.00'],
            ['regime' => TaxRegime::OUT_OF_SCOPE, 'service' => '100.00'],
            [
                'regime' => TaxRegime::EXEMPTED,
                'service' => '100.00',
                'reason' => [VatExemptionCodeFr::VATEX_FR_CGI261_4->value],
            ],
        ]);
        $this->assertSame([], $getReportableTaxes($payment));

        // - Deux postes de même taux qui s'annulent ne laissent rien à déclarer,
        //   et c'est après cumul qu'on le sait.
        $payment = $makePayment($invoice, [
            ['regime' => TaxRegime::STANDARD, 'rate' => '20', 'service' => '60.00'],
            ['regime' => TaxRegime::STANDARD, 'rate' => '20', 'service' => '-60.00'],
        ]);
        $this->assertSame([], $getReportableTaxes($payment));

        // - Un encaissement et un remboursement à deux taux différents se déclarent
        //   tels quels : le total s'annule, la taxe exigible à chaque taux non.
        $payment = $makePayment($invoice, [
            ['regime' => TaxRegime::STANDARD, 'rate' => '20', 'service' => '100.00'],
            ['regime' => TaxRegime::STANDARD, 'rate' => '5.5', 'service' => '-113.74'],
        ]);
        $this->assertSame(
            [
                ['rate' => '20.000', 'amount' => '120.00'],
                ['rate' => '5.500', 'amount' => '-120.00'],
            ],
            $getReportableTaxes($payment),
        );

        // - Sans ventilation, la répartition est inconnue :
        //   c'est donc le paiement entier qui conditionne l'enrôlement.
        $payment = $makePayment($invoice, null);
        $this->assertNull($getReportableTaxes($payment));

        // - Le total ne retient que la part exigible à l'encaissement : les services
        //   de chaque taux, et rien de l'auto-liquidation.
        $payment = $makePayment($invoice, [
            ['regime' => TaxRegime::STANDARD, 'rate' => '20', 'service' => '60.00', 'goods' => '40.00'],
            ['regime' => TaxRegime::STANDARD, 'rate' => '5.5', 'service' => '10.00'],
            ['regime' => TaxRegime::REVERSE_CHARGE, 'service' => '100.00'],
        ]);
        $this->assertSame(
            [
                ['rate' => '20.000', 'amount' => '72.00'],
                ['rate' => '5.500', 'amount' => '10.55'],
            ],
            $getReportableTaxes($payment),
        );
    }
}
