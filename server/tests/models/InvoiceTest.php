<?php
declare(strict_types=1);

namespace Loxya\Tests;

use Carbon\Carbon;
use Loxya\Config\Enums\InvoiceTransmissionMode;
use Loxya\Models\Beneficiary;
use Loxya\Models\Company;
use Loxya\Models\Enums\BillingFormat;
use Loxya\Models\Enums\InvoiceStatus;
use Loxya\Models\Enums\LegalEntityType;
use Loxya\Models\Estimate;
use Loxya\Models\Event;
use Loxya\Models\Invoice;
use Loxya\Models\InvoiceJournalEntry;
use Loxya\Models\InvoicePayment;
use Loxya\Models\Setting;
use Loxya\Models\Tax;
use Loxya\Models\User;
use Loxya\Services\Cloud;
use Loxya\Support\Invoicing\InvoiceReportingStatus;
use Loxya\Support\Invoicing\PaymentMethod;
use Loxya\Support\Invoicing\ReportingMode;
use Loxya\Support\Invoicing\ReportingProcessType;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Invoicing\UblSpecification;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeBe;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeEu;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeFr;
use Loxya\Support\Math\Decimal;
use Loxya\Support\Pdf\HybridPdf;
use Loxya\Support\Pdf\Pdf;
use Loxya\Support\Period;
use Loxya\Support\Str;

final class InvoiceTest extends TestCase
{
    public function testValidation(): void
    {
        $invoice = tap(new Invoice(), static function (Invoice $invoice) {
            $invoice->status = InvoiceStatus::PENDING->value;
            $invoice->fill([
                'number' => '',
                'date' => '',
                'booking_start_date' => null,
                'booking_end_date' => null,
                'degressive_rate' => '100000.00',
                'total_taxes' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'name' => 'VAT', // - Le nom ne devrait pas être spécifié.
                        'value' => '5.500',
                        'total' => '5500.00',
                    ],
                ],
                'total_without_taxes' => '1000000000000.00',
                'total_replacement' => '-20.00',
                'currency' => 'a',
            ]);
            $invoice->booking()->associate(Event::findOrFail(1));
            $invoice->buyer()->associate(Beneficiary::findOrFail(1));
        });
        $expectedErrors = [
            'number' => "Ce champ est obligatoire.",
            'date' => "Ce champ est obligatoire.",
            'due_date' => "Une date d'échéance ou un délai de paiement est requis.",
            'seller_legal_name' => 'Ce champ est obligatoire.',
            'seller_country' => 'Ce champ est obligatoire.',
            'buyer_type' => 'La valeur est invalide.',
            'buyer_country' => 'Ce champ est obligatoire.',
            'global_discount_rate' => "Ce champ doit contenir un chiffre à virgule.",
            'total_replacement' => "Ce champ est invalide.",
            'currency' => "Ce champ est invalide.",
            'booking_start_date' => "Ce champ est obligatoire.",
            'booking_end_date' => "Ce champ est obligatoire.",
            'booking_is_full_days' => "Ce champ doit être un booléen.",
            'is_electronic' => 'Ce champ doit être un booléen.',
            'is_vat_due_on_invoice' => 'Ce champ doit être un booléen.',
            'total_without_global_discount' => "Ce champ doit contenir un chiffre à virgule.",
            'total_global_discount' => "Ce champ doit contenir un chiffre à virgule.",
            'total_without_taxes' => "Ce champ est invalide.",
            'total_taxes' => "Ce champ est invalide.",
            'total_with_taxes' => "Ce champ doit contenir un chiffre à virgule.",
        ];
        $this->assertFalse($invoice->isValid());
        $this->assertSameCanonicalize($expectedErrors, $invoice->validationErrors());

        // - Avec une facture legacy.
        $invoice = tap(new Invoice(), static function (Invoice $invoice) {
            $invoice->status = InvoiceStatus::PENDING->value;
            $invoice->format = BillingFormat::V1->value;
            $invoice->fill([
                'number' => '',
                'date' => '',
                'booking_start_date' => null,
                'booking_end_date' => null,
                'degressive_rate' => '100000.00',
                'total_without_taxes' => '1000000000000.00',
                'global_tax_regime' => TaxRegime::EXEMPTED->value,
                'global_tax_exemption_reason' => 'Exempté.',
                'total_replacement' => '-20.00',
                'currency' => 'a',
            ]);
            $invoice->booking()->associate(Event::findOrFail(1));
            $invoice->buyer()->associate(Beneficiary::findOrFail(1));
        });
        $expectedErrors = [
            'number' => "Ce champ est obligatoire.",
            'date' => "Ce champ est obligatoire.",
            'seller_legal_name' => 'Ce champ est obligatoire.',
            'seller_country' => 'Ce champ est obligatoire.',
            'buyer_type' => 'La valeur est invalide.',
            'buyer_country' => 'Ce champ est obligatoire.',
            'degressive_rate' => "Ce champ est invalide.",
            'global_discount_rate' => "Ce champ doit contenir un chiffre à virgule.",
            'total_replacement' => "Ce champ est invalide.",
            'currency' => "Ce champ est invalide.",
            'booking_start_date' => "Ce champ est obligatoire.",
            'booking_end_date' => "Ce champ est obligatoire.",
            'booking_is_full_days' => "Ce champ doit être un booléen.",
            'is_electronic' => 'Ce champ doit être un booléen.',
            'is_vat_due_on_invoice' => 'Ce champ doit être un booléen.',
            'daily_total' => "Ce champ est invalide.",
            'total_without_global_discount' => "Ce champ doit contenir un chiffre à virgule.",
            'total_global_discount' => "Ce champ doit contenir un chiffre à virgule.",
            'total_without_taxes' => "Ce champ est invalide.",
            'total_with_taxes' => "Ce champ doit contenir un chiffre à virgule.",
        ];
        $this->assertFalse($invoice->isValid());
        $this->assertSameCanonicalize($expectedErrors, $invoice->validationErrors());

        // - Test de validation du numéro de facture, du taux de remise et de la date d'échéance.
        $invoice = tap(new Invoice(), static function (Invoice $invoice) {
            $invoice->status = InvoiceStatus::PENDING->value;
            $invoice->fill([
                'number' => '2020-00001',
                'date' => '2024-01-19 16:00:00',
                'due_date' => '2024-01-18',
                'seller_legal_name' => "Testing corp.",
                'seller_registration_id' => '54321008020145',
                'seller_street' => '5 rue des tests',
                'seller_additional_street' => null,
                'seller_postal_code' => '05555',
                'seller_administrative_area' => null,
                'seller_locality' => 'Testville',
                'seller_country' => 'FR',
                'buyer_type' => LegalEntityType::INDIVIDUAL->value,
                'buyer_first_name' => 'Marc',
                'buyer_last_name' => 'Test',
                'buyer_country' => 'FR',
                'booking_period' => new Period('2018-12-17', '2018-12-18', true),
                'is_electronic' => true,
                'is_vat_due_on_invoice' => false,
                'total_without_global_discount' => '1750.00',
                'global_discount_rate' => '101.00',
                'global_discount_breakdown' => [
                    [
                        'base' => '1750.00',
                        'value' => '1767.50',
                        'total' => '-17.50',
                        'tax' => [
                            'type' => TaxRegime::STANDARD->value,
                            'value' => '5.500',
                        ],
                    ],
                ],
                'total_global_discount' => '1767.50',
                'total_without_taxes' => '-17.50',
                'total_taxes' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '5.500',
                        'base' => '-17.50',
                        'breakdown' => [
                            'service' => ['base' => '-17.50', 'total' => '-0.96'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '-0.96',
                    ],
                ],
                'total_with_taxes' => '-18.46',
                'total_replacement' => '2000.00',
                'currency' => 'EUR',
            ]);
            $invoice->booking()->associate(Event::findOrFail(1));
            $invoice->buyer()->associate(Beneficiary::findOrFail(1));
        });
        $expectedErrors = [
            'number' => "Une facture existe déjà avec ce numéro.",
            'due_date' => "La date d'échéance doit être postérieure à la date de la facture.",
            'seller_routing_identifier' => "Ce champ est obligatoire.",
            'global_discount_rate' => "Ce champ est invalide.",
        ];
        $this->assertFalse($invoice->isValid());
        $this->assertSameCanonicalize($expectedErrors, $invoice->validationErrors());

        // - Le statut d'une facture transmise en e-invoicing n'est plus
        //   modifiable, sauf pour la marquer "envoyée" (progression naturelle).
        $einvoicingInvoice = Invoice::findOrFail(2);
        $einvoicingInvoice->status = InvoiceStatus::PENDING->value;
        $this->assertFalse($einvoicingInvoice->isValid());
        $this->assertArrayHasKey('status', $einvoicingInvoice->validationErrors());

        // - Passer une facture e-invoicing "en attente" à "envoyée" reste permis.
        $einvoicingPending = Invoice::findOrFail(5);
        $einvoicingPending->status = InvoiceStatus::SENT->value;
        $this->assertTrue($einvoicingPending->isValid());

        // - En e-reporting, le statut n'est pas dérivé (l'envoi du document au client
        //   incombant à l'utilisateur) : il peut donc le rétrograder "en attente".
        $reportedInvoice = Invoice::findOrFail(3);
        $reportedInvoice->update(['status' => InvoiceStatus::SENT->value]);
        $reportedInvoice->status = InvoiceStatus::PENDING->value;
        $this->assertTrue($reportedInvoice->isValid());

        // - Une transmission déclarée hors Loxya dérive le statut, tout comme
        //   l'e-invoicing : le modifier n'aurait aucun effet.
        $reportedInvoice->reporting()->update([
            'xid' => null,
            'mode' => ReportingMode::MANUAL->value,
        ]);
        $reportedInvoice->refresh();
        $reportedInvoice->status = InvoiceStatus::PENDING->value;
        $this->assertFalse($reportedInvoice->isValid());
        $this->assertArrayHasKey('status', $reportedInvoice->validationErrors());
    }

    public function testStatusAttribute(): void
    {
        // - S'il y a au moins un paiement, la facture est "partiellement payée".
        $this->assertSame(
            InvoiceStatus::PARTIALLY_PAID->value,
            Invoice::findOrFail(1)->status,
        );

        $invoice3 = Invoice::findOrFail(3);
        $invoice3->update(['status' => InvoiceStatus::SENT->value]);

        // - Si on est avant la date d'échéance de la facture, son statut n'est pas "en retard".
        static::setNow(Carbon::create(2020, 10, 14));
        $this->assertSame(InvoiceStatus::SENT->value, $invoice3->status);

        // - Si on est a dépassé la date d'échéance de la facture, son statut est "en retard".
        static::setNow(Carbon::create(2020, 10, 16));
        $this->assertSame(InvoiceStatus::OVERDUE->value, $invoice3->status);

        // - La facture #5 est transmise (e-invoicing) et son statut
        //   est piloté par la transmission ("Acceptée").
        $invoice5 = Invoice::findOrFail(5);
        $this->assertSame(InvoiceStatus::ACCEPTED->value, $invoice5->status);

        // - Un paiement qui devait être reporté ne l'a pas été : Toute la
        //   facture bascule alors en "Erreur de transmission".
        /** @var InvoicePayment $payment */
        $payment = $invoice5->payments()->create([
            'date' => '2021-01-01 10:00:00',
            'amount' => '10.00',
            'taxes_breakdown' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'rate' => '20.000',
                    'amount' => '10.00',
                    'breakdown' => [
                        'service' => ['base' => '8.33', 'total' => '1.67'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                ],
            ],
            'has_reporting' => true,
        ]);
        $invoice5->refresh();
        $this->assertSame(
            InvoiceStatus::REPORTING_ERROR->value,
            $invoice5->status,
        );

        // - Une fois le paiement reporté, l'anomalie disparaît :
        //   Le paiement local (partiel) reprend alors la main sur le statut.
        $payment->reporting()->create([
            'xid' => '8b320ceb-2f06-4ccb-b6a7-3ae81b0412d3',
            'mode' => ReportingMode::EINVOICING->value,
        ]);
        $invoice5->refresh();
        $this->assertSame(
            InvoiceStatus::PARTIALLY_PAID->value,
            $invoice5->status,
        );

        //
        // - En transmission manuelle, une facture soumise en reporting mais non
        //   encore transmise reste "en attente" tant qu'on ne l'a pas passée "envoyée".
        //

        static::setCustomConfig([
            'invoices.transmissionMode' => InvoiceTransmissionMode::MANUAL,
        ]);

        // - Un signalement de données refusé par l'administration vaut erreur de
        //   transmission. Il se cherche sur l'ensemble des étapes et non sur la
        //   dernière, l'e-reporting n'en connaissant pas d'autre : les scopes
        //   doivent donc le retrouver comme l'accesseur le calcule.
        $invoice3 = Invoice::findOrFail(3);
        $invoice3->reporting->statuses()->create([
            'date' => '2020-09-16 10:00:00',
            'status' => InvoiceReportingStatus::REJECTED->value,
        ]);
        $invoice3->refresh();

        $this->assertSame(InvoiceStatus::REPORTING_ERROR->value, $invoice3->status);
        $this->assertTrue(
            Invoice::query()
                ->withStatus(InvoiceStatus::REPORTING_ERROR)
                ->whereKey(3)->exists(),
        );
        $this->assertTrue(Invoice::query()->withIssues()->whereKey(3)->exists());

        // - Et le tri par statut la place parmi les erreurs, donc
        //   avant une facture simplement envoyée.
        $this->assertSame([3, 1], Invoice::query()
            ->orderBy('status')
            ->whereIn('id', [1, 3])
            ->pluck('id')
            ->all());

        // - On supprime le reporting de la facture #3 : N'ayant plus été transmise,
        //   elle peut de nouveau repasser "en attente" (invitation à la transmettre).
        $invoice3 = Invoice::findOrFail(3);
        $invoice3->reporting()->delete();
        $invoice3->refresh();

        $invoice3->update(['status' => InvoiceStatus::PENDING->value]);
        $invoice3->refresh();

        $this->assertSame(InvoiceStatus::PENDING->value, $invoice3->status);
        $this->assertTrue(
            Invoice::query()
                ->withStatus(InvoiceStatus::PENDING)
                ->whereKey(3)->exists(),
        );

        $invoice3->update(['status' => InvoiceStatus::SENT->value]);
        $invoice3->refresh();
        $this->assertSame(InvoiceStatus::REPORTING_ERROR->value, $invoice3->status);
        $this->assertTrue(
            Invoice::query()
                ->withStatus(InvoiceStatus::REPORTING_ERROR)
                ->whereKey(3)->exists(),
        );
        $this->assertFalse(
            Invoice::query()
                ->withStatus(InvoiceStatus::SENT)
                ->whereKey(3)->exists(),
        );
    }

    public function testIsUnreportableAttribute(): void
    {
        $invoice = Invoice::findOrFail(6);
        $invoice->global_tax_regime = TaxRegime::OUT_OF_SCOPE->value;

        // - Tant que la réforme n'est pas en vigueur, la question ne se pose pas.
        static::setNow(Carbon::create(2026, 8, 31, 12, 0, 0));
        $this->assertFalse($invoice->is_unreportable);

        // - Une facture émise avant l'entrée en vigueur n'y est pas soumise,
        //   même consultée une fois la réforme en place.
        static::setNow(Carbon::create(2026, 9, 15, 12, 0, 0));
        $this->assertFalse($invoice->is_unreportable);

        // - Émise sous la réforme, mais l'organisation n'étant pas assujettie
        //   à la T.V.A., il n'y a rien à transmettre pour elle.
        $invoice->date = Carbon::create(2026, 9, 10, 10, 0, 0);
        $this->assertTrue($invoice->is_unreportable);
        $this->assertFalse($invoice->is_reportable);

        // - Avec des opérations taxées, elle redevient reportable.
        $invoice->global_tax_regime = null;
        $this->assertFalse($invoice->is_unreportable);
        $this->assertTrue($invoice->is_reportable);

        // - Adressée à une entité publique, elle reste à déposer sur Chorus Pro
        //   même sans T.V.A. : l'obligation est celle de la commande publique.
        $invoice->global_tax_regime = TaxRegime::OUT_OF_SCOPE->value;
        $invoice->buyer_is_public_entity = true;
        $this->assertFalse($invoice->is_unreportable);
        $this->assertTrue($invoice->is_reportable);
    }

    public function testReportingProcessTypeAttribute(): void
    {
        // - Sans reporting, il n'y a pas de traitement à qualifier.
        $invoice = Invoice::findOrFail(5);
        $invoice->has_reporting = false;
        $this->assertNull($invoice->reporting_process_type);

        // - Un particulier est traité via le canal B2C.
        $invoice = Invoice::findOrFail(4);
        $this->assertSame(ReportingProcessType::B2C, $invoice->reporting_process_type);

        // - Une entreprise du pays du vendeur est acheminée, en B2G si elle est publique.
        $invoice = Invoice::findOrFail(5);
        $this->assertSame(ReportingProcessType::B2B, $invoice->reporting_process_type);
        $invoice->buyer_is_public_entity = true;
        $this->assertSame(ReportingProcessType::B2G, $invoice->reporting_process_type);

        // - Sans immatriculation, plus rien ne l'identifie dans son pays.
        $invoice->buyer_is_public_entity = false;
        $invoice->buyer_is_unregistered = true;
        $this->assertSame(ReportingProcessType::B2C, $invoice->reporting_process_type);

        // - Une société européenne est identifiée par son numéro de T.V.A., sans
        //   lequel l'opération ne peut être signalée que comme non identifiée.
        $invoice = Invoice::findOrFail(3);
        $this->assertSame(ReportingProcessType::B2B_INTERNATIONAL, $invoice->reporting_process_type);
        $invoice->buyer_vat_number = null;
        $this->assertSame(ReportingProcessType::B2C, $invoice->reporting_process_type);

        // - Hors de l'U.E., c'est sa dénomination qui l'identifie : son
        //   immatriculation n'entre donc pas en jeu.
        $invoice = tap(Invoice::findOrFail(3), static function (Invoice $invoice) {
            $invoice->buyer_country = 'US';
            $invoice->buyer_is_unregistered = true;
        });
        $this->assertSame(ReportingProcessType::B2B_INTERNATIONAL, $invoice->reporting_process_type);
    }

    public function testIsCancellableAttribute(): void
    {
        static::setNow(Carbon::create(2026, 10, 22, 18, 42, 36));
        static::setCustomConfig([
            'invoices.transmissionMode' => InvoiceTransmissionMode::MANUAL->value,
        ]);
        $author = User::findOrFail(1);

        // - Simule le refus, par le client, d'un avoir transmis en e-invoicing.
        $refuse = static function (Invoice $creditNote, string $xid): Invoice {
            $creditNote->reporting()->create([
                'xid' => $xid,
                'mode' => ReportingMode::EINVOICING->value,
            ]);
            $creditNote->refresh()->reporting->statuses()->create([
                'date' => '2026-10-22 18:42:50',
                'status' => InvoiceReportingStatus::REFUSED->value,
                'reason' => 'UNKNOWN_ISSUER',
                'message' => null,
            ]);
            return $creditNote->refresh();
        };

        // - Une facture "legacy" ne peut pas être annulée, pas plus qu'un brouillon.
        $this->assertFalse(Invoice::findOrFail(1)->is_cancellable);
        $this->assertFalse(Invoice::createFromBooking(Event::findOrFail(1), $author)->is_cancellable);

        // - Une facture émise peut l'être, même rejetée lors de sa transmission (#4).
        $invoice6 = Invoice::findOrFail(6);
        $this->assertTrue($invoice6->is_cancellable);
        $this->assertTrue(Invoice::findOrFail(4)->is_cancellable);

        // - Mais pas une facture négative.
        $negativeInvoice = Invoice::createFromEstimate(Estimate::findOrFail(3), null, $author);
        $this->assertFalse($negativeInvoice->is_cancellable);

        // - Une fois annulée, elle ne peut plus l'être.
        static::setNow(Carbon::create(2026, 10, 22, 18, 43, 0));
        $creditNote = Invoice::createCancellation($invoice6, $author);
        $this->assertFalse($invoice6->refresh()->is_cancellable);

        // - Un avoir ne peut être annulé que s'il a été refusé ou rejeté.
        $this->assertFalse($creditNote->is_cancellable);
        $creditNote = $refuse($creditNote, '2f6a9c1e-4b7d-4e3a-a85c-71d0e9b4c2f6');
        $this->assertTrue($creditNote->is_cancellable);

        // - Une fois annulé, il ne peut plus l'être, pas plus que sa facture
        //   interne, et sa facture d'origine redevient annulable.
        static::setNow(Carbon::create(2026, 10, 22, 18, 44, 0));
        $internalInvoice = Invoice::createCancellation($creditNote, $author);
        $this->assertFalse($creditNote->refresh()->is_cancellable);
        $this->assertFalse($internalInvoice->is_cancellable);
        $this->assertTrue($invoice6->refresh()->is_cancellable);

        // - Un avoir déjà remboursé ne peut pas être annulé, même refusé.
        static::setNow(Carbon::create(2026, 10, 22, 18, 45, 0));
        $refundedCreditNote = Invoice::createCancellation(Invoice::findOrFail(4), $author);
        $refundedCreditNote->addPayment(['amount' => 10]);
        $refundedCreditNote = $refuse($refundedCreditNote, '9e3b5f70-2c8a-4d16-b4e9-6a1f0d7c3b25');
        $this->assertFalse($refundedCreditNote->is_cancellable);

        // - Une facture d'acompte ne peut plus être annulée une fois le devis soldé.
        $invoice5 = Invoice::findOrFail(5);
        $this->assertTrue($invoice5->is_cancellable);

        static::setNow(Carbon::create(2026, 10, 22, 18, 46, 0));
        $finalInvoice = Invoice::createFromEstimate(Estimate::findOrFail(1), null, $author);
        $this->assertFalse(Invoice::findOrFail(5)->is_cancellable);

        // - L'avoir refusé d'une facture qui déduit un acompte annulé depuis ne
        //   peut pas être annulé : la facture d'origine ne pourrait être rétablie.
        $finalInvoice->markReported();
        static::setNow(Carbon::create(2026, 10, 22, 18, 47, 0));
        $finalCreditNote = Invoice::createCancellation($finalInvoice, $author);

        static::setNow(Carbon::create(2026, 10, 22, 18, 48, 0));
        Invoice::createCancellation($invoice5, $author);

        $finalCreditNote = $refuse($finalCreditNote, '6c1d8e2a-5f9b-4a73-9d04-3e7b2a6f1c89');
        $this->assertFalse($finalCreditNote->is_cancellable);
    }

    public function testCreateFromEvent(): void
    {
        static::setNow(Carbon::create(2027, 10, 22, 18, 42, 36));

        // - Loxya Cloud actif (facture assujettie enrôlée au reporting).
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(true);
        $cloud->method('hasVerifiedIdentity')->willReturn(true);
        container()->set(Cloud::class, $cloud);

        // - Avec un événement au jour entier.
        $event = tap(Event::findOrFail(2), static function ($event) {
            $event->global_discount_rate = Decimal::of('1.3923');
        });
        Str::createUuidsUsingSequence([
            '00000001-0000-4000-8000-000000000001',
            '00000001-0000-4000-8000-000000000002',
            '00000001-0000-4000-8000-000000000003',
        ]);
        $result = Invoice::createFromBooking($event, User::findOrFail(1));
        Str::createUuidsNormally();
        $expected = [
            'id' => 7,
            'format' => BillingFormat::current()->value,
            'uuid' => '00000001-0000-4000-8000-000000000001',
            'number' => null,
            'order_number' => null,
            'date' => null,
            'due_date' => null,
            'due_delay' => 15,
            'status' => InvoiceStatus::DRAFT->value,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/7/pdf',
                'ubl' => null,
            ],

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
            'seller_routing_identifier' => '0225:543210080_54321008020145',
            'seller_legal_type' => 'FR.SARL',
            'seller_share_capital' => '1000.00',
            'seller_activity_code' => '7729Z',
            'seller_trade_registry_city' => 'TestGrandeVille',
            'seller_street' => '5 rue des tests',
            'seller_additional_street' => null,
            'seller_postal_code' => '05555',
            'seller_administrative_area' => null,
            'seller_locality' => 'Testville',
            'seller_country' => 'FR',
            'seller_email' => 'contact@testing-corp.dev',
            'seller_phone' => '+33123456789',

            'buyer_id' => 3,
            'buyer_type' => LegalEntityType::INDIVIDUAL->value,
            'buyer_reference' => '0003',
            'buyer_legal_name' => null,
            'buyer_is_public_entity' => false,
            'buyer_is_association' => false,
            'buyer_is_unregistered' => false,
            'buyer_association_identifier' => null,
            'buyer_registration_id' => null,
            'buyer_vat_number' => null,
            'buyer_routing_identifier' => null,
            'buyer_service_code' => null,
            'buyer_first_name' => 'Élise',
            'buyer_last_name' => 'Faure',
            'buyer_street' => '156 bis, avenue des tests poussés',
            'buyer_additional_street' => 'Étage 3, Porte 2',
            'buyer_postal_code' => '88080',
            'buyer_administrative_area' => null,
            'buyer_locality' => 'Wazzaville',
            'buyer_country' => 'FR',
            'buyer_email' => 'elise@loxya.fr',
            'buyer_phone' => '+3211223344',

            'booking_type' => Event::TYPE,
            'booking_id' => 2,
            'booking_title' => 'Second événement',
            'booking_reference' => null,
            'booking_start_date' => '2018-12-18 00:00:00',
            'booking_end_date' => '2018-12-20 00:00:00',
            'booking_is_full_days' => true,

            'degressive_rate' => null,
            'daily_total' => null,

            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => false,
            'has_reporting' => true,
            'is_manually_delivered' => false,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_reported' => false,
            'is_prepayment' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'is_overdue' => false,
            'is_vat_due_on_invoice' => true,

            'parent_estimate_id' => null,
            'parent_invoice_id' => null,

            'materials' => [
                [
                    'id' => 7,
                    'invoice_id' => 7,
                    'material_id' => 2,
                    'name' => 'Processeur DBX PA2',
                    'reference' => 'DBXPA2',
                    'description' => "Système de diffusion numérique",
                    'quantity' => 2,
                    'unit_price' => '25.50',
                    'degressive_rate' => '1.75',
                    'unit_price_period' => '44.63',
                    'total_without_discount' => '89.26',
                    'discount_rate' => '10.0000',
                    'total_discount' => '8.93',
                    'total_without_taxes' => '80.33',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
                    'unit_replacement_price' => '349.90',
                    'total_replacement_price' => '699.80',
                    'is_hidden_on_bill' => false,
                ],
                [
                    'id' => 8,
                    'invoice_id' => 7,
                    'material_id' => 1,
                    'name' => 'Yamaha CL3',
                    'reference' => 'CL-3',
                    'description' => "Console numérique 64 entrées / 8 sorties + Master + Sub",
                    'quantity' => 3,
                    'unit_price' => '300.00',
                    'degressive_rate' => '2.00',
                    'unit_price_period' => '600.00',
                    'total_without_discount' => '1800.00',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '1800.00',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
                    'unit_replacement_price' => '19400.00',
                    'total_replacement_price' => '58200.00',
                    'is_hidden_on_bill' => false,
                ],
            ],
            'extras' => [
                [
                    'id' => 10,
                    'uuid' => '00000001-0000-4000-8000-000000000002',
                    'invoice_id' => 7,
                    'is_service' => true,
                    'description' => 'Services additionnels',
                    'quantity' => 2,
                    'unit_price' => '155.00',
                    'total_without_discount' => '310.00',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '310.00',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 2,
                    'taxes' => [
                        ['value' => '5.500'],
                    ],
                ],
                [
                    'id' => 11,
                    'uuid' => '00000001-0000-4000-8000-000000000003',
                    'invoice_id' => 7,
                    'is_service' => false,
                    'description' => 'Achat pile',
                    'quantity' => 1,
                    'unit_price' => '2.00',
                    'total_without_discount' => '2.00',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '2.00',
                    'tax_regime' => TaxRegime::EXEMPTED->value,
                    'tax_exemption_code' => VatExemptionCodeEu::VATEX_EU_79_C->value,
                    'tax_id' => null,
                    'taxes' => null,
                ],
            ],

            // - Remise.
            'total_without_global_discount' => '2192.33',
            'global_discount_rate' => '1.3923',
            'global_discount_breakdown' => [
                [
                    'base' => '1880.33',
                    'value' => '26.18',
                    'total' => '1854.15',
                    'tax' => [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                    ],
                ],
                [
                    'base' => '310.00',
                    'value' => '4.32',
                    'total' => '305.68',
                    'tax' => [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '5.500',
                    ],
                ],
                [
                    'base' => '2.00',
                    'value' => '0.03',
                    'total' => '1.97',
                    'tax' => [
                        'type' => TaxRegime::EXEMPTED->value,
                        'reason' => [VatExemptionCodeEu::VATEX_EU_79_C->value],
                    ],
                ],
            ],
            'total_global_discount' => '30.53',

            // - Totaux.
            'total_without_taxes' => '2161.80',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'base' => '1854.15',
                    'value' => '20.000',
                    'breakdown' => [
                        'service' => ['base' => '1854.15', 'total' => '370.83'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '370.83',
                ],
                [
                    'type' => TaxRegime::STANDARD->value,
                    'base' => '305.68',
                    'value' => '5.500',
                    'breakdown' => [
                        'service' => ['base' => '305.68', 'total' => '16.81'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '16.81',
                ],
                [
                    'type' => TaxRegime::EXEMPTED->value,
                    'reason' => [VatExemptionCodeEu::VATEX_EU_79_C->value],
                    'base' => '1.97',
                    'breakdown' => [
                        'service' => ['base' => '0.00', 'total' => '0.00'],
                        'goods' => ['base' => '1.97', 'total' => '0.00'],
                    ],
                ],
            ],
            'total_with_taxes' => '2549.44',

            'total_replacement' => '58899.80',
            'special_mentions' => null,
            'currency' => 'EUR',
            'lang' => 'fr',
            'author_id' => 1,
            'metadata' => [
                'properties' => [
                    [
                        'name' => 'Poids',
                        'type' => 'float',
                        'unit' => 'kg',
                        'value' => 86.3,
                    ],
                    [
                        'id' => 1,
                        'name' => 'Poids emballé',
                        'type' => 'float',
                        'unit' => 'kg',
                        'value' => 113.9,
                    ],
                    [
                        'id' => 3,
                        'name' => 'Puissance',
                        'type' => 'integer',
                        'unit' => 'W',
                        'value' => 2620,
                    ],
                ],
            ],
            'created_at' => '2027-10-22 18:42:36',
            'updated_at' => '2027-10-22 18:42:36',
            'deleted_at' => null,
        ];
        $result = $result->append(['materials', 'extras'])->toArray();
        $this->assertEquals($expected, $result);

        // - Avec un événement à l'heure près.
        $event = Event::findOrFail(1);
        $uuid = Str::freezeUuids();
        $result = Invoice::createFromBooking($event, User::findOrFail(2), [
            'due_date' => '2027-11-30',
        ]);
        Str::createUuidsNormally();
        $expected = [
            'id' => 8,
            'format' => BillingFormat::current()->value,
            'uuid' => $uuid,
            'number' => null,
            'order_number' => null,
            'status' => InvoiceStatus::DRAFT->value,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/8/pdf',
                'ubl' => null,
            ],
            'date' => null,
            'due_date' => '2027-11-30',
            'due_delay' => null,

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
            'seller_routing_identifier' => '0225:543210080_54321008020145',
            'seller_legal_type' => 'FR.SARL',
            'seller_share_capital' => '1000.00',
            'seller_activity_code' => '7729Z',
            'seller_trade_registry_city' => 'TestGrandeVille',
            'seller_street' => '5 rue des tests',
            'seller_additional_street' => null,
            'seller_postal_code' => '05555',
            'seller_administrative_area' => null,
            'seller_locality' => 'Testville',
            'seller_country' => 'FR',
            'seller_email' => 'contact@testing-corp.dev',
            'seller_phone' => '+33123456789',

            'buyer_id' => 1,
            'buyer_type' => LegalEntityType::COMPANY->value,
            'buyer_reference' => '0001',
            'buyer_legal_name' => 'Testing, Inc',
            'buyer_is_public_entity' => false,
            'buyer_is_association' => false,
            'buyer_is_unregistered' => false,
            'buyer_association_identifier' => null,
            'buyer_registration_id' => '12345678900001',
            'buyer_vat_number' => 'FR32123456789',
            'buyer_routing_identifier' => '0225:123456789_LOCATION',
            'buyer_service_code' => null,
            'buyer_first_name' => 'Jean',
            'buyer_last_name' => 'Fountain',
            'buyer_street' => '10 avenue de la gare',
            'buyer_additional_street' => 'Bâtiment D',
            'buyer_postal_code' => '74000',
            'buyer_administrative_area' => null,
            'buyer_locality' => 'Annecy',
            'buyer_country' => 'FR',
            'buyer_email' => 'tester@loxya.com',
            'buyer_phone' => '+33123456789',

            'booking_type' => Event::TYPE,
            'booking_id' => 1,
            'booking_title' => 'Premier événement',
            'booking_reference' => null,
            'booking_start_date' => '2018-12-17 10:00:00',
            'booking_end_date' => '2018-12-18 18:00:00',
            'booking_is_full_days' => false,

            'degressive_rate' => null,
            'daily_total' => null,

            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => false,
            'has_reporting' => true,
            'is_manually_delivered' => false,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_reported' => false,
            'is_prepayment' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'is_overdue' => false,
            'is_vat_due_on_invoice' => true,

            'parent_estimate_id' => null,
            'parent_invoice_id' => null,

            'materials' => [
                [
                    'id' => 9,
                    'invoice_id' => 8,
                    'material_id' => 1,
                    'name' => 'Console Yamaha CL3',
                    'reference' => 'CL3',
                    'description' => "Console numérique 64 entrées / 8 sorties + Master + Sub",
                    'quantity' => 1,
                    'unit_price' => '200.00',
                    'degressive_rate' => '1.75',
                    'unit_price_period' => '350.00',
                    'total_without_discount' => '350.00',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '350.00',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
                    'unit_replacement_price' => '19000.00',
                    'total_replacement_price' => '19000.00',
                    'is_hidden_on_bill' => false,
                ],
                [
                    'id' => 10,
                    'invoice_id' => 8,
                    'material_id' => 2,
                    'name' => 'DBX PA2',
                    'reference' => 'DBXPA2',
                    'description' => "Système de diffusion numérique",
                    'quantity' => 1,
                    'unit_price' => '25.50',
                    'degressive_rate' => '1.75',
                    'unit_price_period' => '44.63',
                    'total_without_discount' => '44.63',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '44.63',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
                    'unit_replacement_price' => '349.90',
                    'total_replacement_price' => '349.90',
                    'is_hidden_on_bill' => false,
                ],
                [
                    'id' => 11,
                    'invoice_id' => 8,
                    'material_id' => 4,
                    'name' => 'Showtec SDS-6',
                    'reference' => 'SDS-6-01',
                    'description' => "Console DMX (jeu d'orgue) Showtec 6 canaux",
                    'quantity' => 1,
                    'unit_price' => '15.95',
                    'degressive_rate' => '1.75',
                    'unit_price_period' => '27.91',
                    'total_without_discount' => '27.91',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '27.91',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
                    'unit_replacement_price' => '59.00',
                    'total_replacement_price' => '59.00',
                    'is_hidden_on_bill' => false,
                ],
            ],
            'extras' => [],

            // - Remise.
            'total_without_global_discount' => '422.54',
            'global_discount_rate' => '10.0000',
            'global_discount_breakdown' => [
                [
                    'base' => '422.54',
                    'value' => '42.25',
                    'total' => '380.29',
                    'tax' => [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                    ],
                ],
            ],
            'total_global_discount' => '42.25',

            // - Totaux.
            'total_without_taxes' => '380.29',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '20.000',
                    'base' => '380.29',
                    'breakdown' => [
                        'service' => ['base' => '380.29', 'total' => '76.06'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '76.06',
                ],
            ],
            'total_with_taxes' => '456.35',

            'total_replacement' => '19408.90',
            'special_mentions' => null,
            'currency' => 'EUR',
            'lang' => 'en',
            'author_id' => 2,
            'metadata' => [
                'properties' => [
                    [
                        'name' => 'Weight',
                        'type' => 'float',
                        'unit' => 'kg',
                        'value' => 33.9,
                    ],
                    [
                        'id' => 1,
                        'name' => 'Poids emballé',
                        'type' => 'float',
                        'unit' => 'kg',
                        'value' => 41.85,
                    ],
                    [
                        'id' => 3,
                        'name' => 'Puissance',
                        'type' => 'integer',
                        'unit' => 'W',
                        'value' => 945,
                    ],
                ],
            ],
            'created_at' => '2027-10-22 18:42:36',
            'updated_at' => '2027-10-22 18:42:36',
            'deleted_at' => null,
        ];
        $result = $result->append(['materials', 'extras'])->toArray();
        $this->assertEquals($expected, $result);
    }

    public function testToPdf(): void
    {
        static::setNow(Carbon::create(2026, 10, 22, 18, 42, 36));

        // - Test avec une ancienne facture (format legacy).
        $result = Invoice::findOrFail(1)->toPdf();
        $this->assertInstanceOf(Pdf::class, $result);

        // - Test simple (Facture non-legacy).
        $invoice = Invoice::findOrFail(2);
        $this->assertValidFacturx($invoice->toPdf());

        // - Un événement à l'heure près.
        $invoice = Invoice::createFromBooking(Event::findOrFail(1), User::findOrFail(2))->finalize();
        $this->assertValidFacturx($invoice->toPdf());

        // - Un événement avec lignes additionnelles.
        $invoice = Invoice::createFromBooking(Event::findOrFail(2), User::findOrFail(2))->finalize();
        $this->assertValidFacturx($invoice->toPdf());

        // - Avec des paramètres d'affichage différents.
        Setting::bulkEdit([
            'invoices.showTotalReplacementPrice' => true,
            'invoices.showTotalisableProperties' => true,
            'invoices.showDescriptions' => true,
            'invoices.showReplacementPrices' => false,
            'invoices.specialMentions' => 'Test - Un texte personnalisé modifié.',
        ]);

        $invoice = Invoice::createFromBooking(Event::findOrFail(2), User::findOrFail(2))->finalize();
        $this->assertValidFacturx($invoice->toPdf());

        // - Avec un avoir...
        $invoice = Invoice::createCancellation(Invoice::findOrFail(2), User::findOrFail(1));
        $this->assertValidFacturx($invoice->toPdf());

        // - On active une exemption globale.
        static::setCustomConfig([
            'organization.isVatExempted' => true,
            'organization.vatExemptionCode' => VatExemptionCodeFr::VATEX_FR_FRANCHISE,
        ]);

        // - Un événement avec une exemption globale ...
        $invoice = Invoice::createFromBooking(Event::findOrFail(2), User::findOrFail(2))->finalize();
        $this->assertValidFacturx($invoice->toPdf());

        // - Une facture avec uniquement des lignes extras
        $invoice = Invoice::findOrFail(3);
        $this->assertValidFacturx($invoice->toPdf());

        // - On reset l'exemption globale.
        static::setCustomConfig([
            'organization.isVatExempted' => false,
            'organization.vatExemptionCode' => null,
        ]);

        // - Avec une facture d'acompte.
        $author = User::findOrFail(1);
        $prepaymentInvoice = Invoice::createFromEstimate(Estimate::findOrFail(1), Decimal::of('500'), $author);
        $this->assertValidFacturx($prepaymentInvoice->toPdf());

        // - On annule la facture d'acompte et on en crée une autre.
        static::setNow(Carbon::create(2026, 10, 22, 18, 50, 0));
        $creditNote = Invoice::createCancellation($prepaymentInvoice, $author);
        $this->assertValidFacturx($creditNote->toPdf());

        static::setNow(Carbon::create(2026, 10, 22, 18, 51, 0));
        $prepaymentInvoice = Invoice::createFromEstimate(Estimate::findOrFail(1), 481.65, $author);
        $this->assertValidFacturx($prepaymentInvoice->toPdf());

        // - Un acompte qui dépasse le montant restant doit déclencher une erreur.
        static::setNow(Carbon::create(2026, 10, 22, 18, 52, 0));
        $this->assertThrow(\InvalidArgumentException::class, static fn () => (
            Invoice::createFromEstimate(Estimate::findOrFail(1), Decimal::of('600.00'), $author)
        ));

        // - Puis facture de solde.
        static::setNow(Carbon::create(2026, 10, 22, 18, 53, 0));
        $invoice = Invoice::createFromEstimate(Estimate::findOrFail(1), null, $author);
        $this->assertValidFacturx($invoice->toPdf());

        // - On ne peut pas créer une nouvelle facture ou un acompte si le devis est soldé.
        static::setNow(Carbon::create(2026, 10, 22, 18, 53, 30));
        $this->assertThrow(\InvalidArgumentException::class, static fn () => (
            Invoice::createFromEstimate(Estimate::findOrFail(1), null, $author)
        ));
        $this->assertThrow(\InvalidArgumentException::class, static fn () => (
            Invoice::createFromEstimate(Estimate::findOrFail(1), 100.0, $author)
        ));

        // - On ne peut pas créer un avoir d'une facture d'acompte pour lequel le devis a eu une facture finale.
        $this->assertThrow(\InvalidArgumentException::class, static fn () => (
            Invoice::createCancellation($prepaymentInvoice->refresh(), $author)
        ));

        // - On annule la facture de solde...
        static::setNow(Carbon::create(2026, 10, 22, 18, 55, 30));
        $finalCreditNote = Invoice::createCancellation($invoice, $author);
        $this->assertValidFacturx($finalCreditNote->toPdf());

        // - Après annulation, on peut à nouveau créer un acompte.
        $prepaymentInvoice = Invoice::createFromEstimate(Estimate::findOrFail(1), Decimal::of('101.99'), $author);
        $this->assertValidFacturx($prepaymentInvoice->toPdf());

        // - Puis re-facture de solde.
        static::setNow(Carbon::create(2026, 10, 22, 18, 56, 0));
        $invoice = Invoice::createFromEstimate(Estimate::findOrFail(1), null, $author);
        $this->assertValidFacturx($invoice->toPdf());

        // - Une facture avec deux raisons d'exemptions différentes.
        $invoice = Invoice::findOrFail(4);
        $this->assertValidFacturx($invoice->toPdf());

        // - Avec un client B2G (entité publique avec code de service).
        tap(Company::findOrFail(1), static function (Company $company) {
            $company->is_public_entity = true;
            $company->service_code = 'SERVICE-B2G';
            $company->saveOrFail();
        });
        $invoice = Invoice::createFromBooking(Event::findOrFail(1), User::findOrFail(2))->finalize();
        $pdf = $invoice->toPdf();
        $this->assertInstanceOf(Pdf::class, $pdf);
        $this->assertMatchesPdfSnapshot($pdf);

        // - On remet la société en "entité privée".
        tap(Company::findOrFail(1), static function (Company $company) {
            $company->is_public_entity = false;
            $company->service_code = null;
            $company->saveOrFail();
        });

        // - Facture d'acompte à montant fixe sur un devis comportant une ligne
        //   négative avec un taux de TVA différent (1000€ HT @ 20% + -998.56€ HT @ 10%).
        static::setNow(Carbon::create(2026, 10, 22, 18, 42, 36));
        $prepaymentInvoice = Invoice::createFromEstimate(
            Estimate::findOrFail(5),
            Decimal::of('1.99'),
            User::findOrFail(1),
        );
        $this->assertValidFacturx($prepaymentInvoice->toPdf());

        // - Avoir sur une facture comportant une ligne négative
        //   (1000€ HT @ 20% + -100€ HT @ 20%).
        static::setNow(Carbon::create(2026, 10, 22, 18, 43, 0));
        $creditNote = Invoice::createCancellation(Invoice::findOrFail(6), User::findOrFail(1));
        $this->assertValidFacturx($creditNote->toPdf());

        // - Un brouillon (filigrane + tag [BROUILLON], pas de Factur-X).
        static::setNow(Carbon::create(2026, 10, 22, 18, 44, 0));
        $invoice = Invoice::createFromBooking(Event::findOrFail(1), User::findOrFail(2), ['lang' => 'fr']);
        $this->assertTrue($invoice->is_draft);
        $result = $invoice->toPdf();
        $this->assertInstanceOf(Pdf::class, $result);
        $this->assertMatchesPdfSnapshot($result);

        // - Avec une association non immatriculée.
        static::setNow(Carbon::create(2026, 10, 22, 18, 42, 36));
        Event::findOrFail(1)->beneficiaries()->sync([5]);
        $invoice = Invoice::createFromBooking(Event::findOrFail(1), User::findOrFail(2))->finalize();
        $this->assertValidFacturx($invoice->toPdf());

        // - Avec un événement cumulant une remise globale et une ligne de déduction .
        static::setNow(Carbon::create(2026, 9, 15, 10, 0, 0));
        $invoice = Invoice::createFromBooking(Event::findOrFail(9), User::findOrFail(1))->finalize();
        $this->assertValidFacturx($invoice->toPdf());
    }

    public function testToUbl(): void
    {
        static::setNow(Carbon::create(2026, 10, 22, 18, 42, 36));

        // - Une ancienne facture (format legacy) ne produit pas d'UBL.
        $this->assertNull(Invoice::findOrFail(1)->toUbl());

        // - Une facture pour un particulier ne produit pas d'UBL.
        $invoice = Invoice::findOrFail(2);
        $this->assertNull($invoice->toUbl());

        // - Test simple.
        $invoice = Invoice::createFromBooking(Event::findOrFail(1), User::findOrFail(2))->finalize();
        $this->assertValidUbl(UblSpecification::EXTENDED_CTC_FR, $invoice->toUbl());

        // - On active une exemption globale.
        static::setCustomConfig([
            'organization.isVatExempted' => true,
            'organization.vatExemptionCode' => VatExemptionCodeFr::VATEX_FR_FRANCHISE,
        ]);

        $invoice = Invoice::createFromBooking(Event::findOrFail(1), User::findOrFail(2))->finalize();
        $this->assertValidUbl(UblSpecification::EXTENDED_CTC_FR, $invoice->toUbl());

        // - On reset l'exemption globale.
        static::setCustomConfig([
            'organization.isVatExempted' => false,
            'organization.vatExemptionCode' => null,
        ]);

        // - Avec une facture d'acompte.
        $author = User::findOrFail(1);
        $prepaymentInvoice = Invoice::createFromEstimate(Estimate::findOrFail(1), Decimal::of('500'), $author);
        $this->assertValidUbl(UblSpecification::EXTENDED_CTC_FR, $prepaymentInvoice->toUbl());

        // - On annule la facture d'acompte et on en crée une autre.
        static::setNow(Carbon::create(2026, 10, 22, 18, 50, 0));
        $creditNote = Invoice::createCancellation($prepaymentInvoice, $author);
        $this->assertValidUbl(UblSpecification::EXTENDED_CTC_FR, $creditNote->toUbl());

        static::setNow(Carbon::create(2026, 10, 22, 18, 51, 0));
        $prepaymentInvoice = Invoice::createFromEstimate(Estimate::findOrFail(1), 481.65, $author);
        $this->assertValidUbl(UblSpecification::EXTENDED_CTC_FR, $prepaymentInvoice->toUbl());

        // - Puis facture de solde.
        static::setNow(Carbon::create(2026, 10, 22, 18, 53, 0));
        $invoice = Invoice::createFromEstimate(Estimate::findOrFail(1), null, $author);
        $this->assertValidUbl(UblSpecification::EXTENDED_CTC_FR, $invoice->toUbl());

        // - On annule la facture de solde....
        static::setNow(Carbon::create(2026, 10, 22, 18, 55, 30));
        $finalCreditNote = Invoice::createCancellation($invoice, $author);
        $this->assertValidUbl(UblSpecification::EXTENDED_CTC_FR, $finalCreditNote->toUbl());

        // - Après annulation, on peut à nouveau créer un acompte.
        $prepaymentInvoice = Invoice::createFromEstimate(Estimate::findOrFail(1), Decimal::of('101.99'), $author);
        $this->assertValidUbl(UblSpecification::EXTENDED_CTC_FR, $prepaymentInvoice->toUbl());

        // - Puis re-facture de solde.
        static::setNow(Carbon::create(2026, 10, 22, 18, 56, 0));
        $invoice = Invoice::createFromEstimate(Estimate::findOrFail(1), null, $author);
        $this->assertValidUbl(UblSpecification::EXTENDED_CTC_FR, $invoice->toUbl());

        // - Avec un client B2G.
        tap(Company::findOrFail(1), static function (Company $company) {
            $company->is_public_entity = true;
            $company->service_code = 'SERVICE-B2G';
            $company->saveOrFail();
        });
        $invoice = Invoice::createFromBooking(Event::findOrFail(1), User::findOrFail(2))->finalize();
        $this->assertNull($invoice->toUbl());

        // - Avoir sur une facture comportant une ligne négative.
        static::setNow(Carbon::create(2026, 10, 22, 18, 43, 0));
        $creditNote = Invoice::createCancellation(Invoice::findOrFail(6), User::findOrFail(1));
        $this->assertNull($creditNote->toUbl());

        // - Une association non immatriculée n'étant pas joignable (pas
        //   d'identifiant de routage), elle ne produit pas d'UBL.
        static::setNow(Carbon::create(2026, 10, 22, 18, 42, 36));
        Event::findOrFail(1)->beneficiaries()->sync([5]);
        $invoice = Invoice::createFromBooking(Event::findOrFail(1), User::findOrFail(2))->finalize();
        $this->assertNull($invoice->toUbl());

        //
        // - Belgique.
        //

        static::setNow(Carbon::create(2026, 10, 22, 18, 42, 36));

        // - L'organisation est établie en Belgique.
        $belgianOrganization = [
            'organization.country' => 'BE',
            'organization.registrationId' => '0123456749',
            'organization.vatNumber' => 'BE 0123.456.749',
            'organization.legalType' => null,
            'organization.shareCapital' => null,
            'organization.activityCode' => null,
            'organization.tradeRegistryCity' => null,
            'organization.postalCode' => '1000',
            'organization.locality' => 'Bruxelles',
            'invoices.routingIdentifier' => '0208:0123456749',
        ];
        static::setCustomConfig($belgianOrganization);

        // - Et son client est une société belge assujettie.
        // - Les cas précédents ont fait de lui une entité publique, et ont
        //   réaffecté l'événement à une association : on rétablit les deux.
        Event::findOrFail(1)->beneficiaries()->sync([1]);
        Company::findOrFail(1)->update([
            'legal_name' => 'Belgian buyer',
            'is_public_entity' => false,
            'service_code' => null,
            'country' => 'BE',
            'registration_id' => '0987654394',
            'vat_number' => 'BE 0987.654.394',
            'postal_code' => '2000',
            'locality' => 'Anvers',
            'invoice_identifier' => '0208:0987654394',
        ]);

        // - Les taux de T.V.A. du parc sont ceux en vigueur en Belgique,
        //   y compris ceux déjà figés dans la réservation de test.
        Tax::findOrFail(1)->update(['value' => '21.000']);
        Tax::findOrFail(2)->update(['value' => '6.000']);
        Tax::findOrFail(3)->update(['value' => '12.000']);
        foreach (Event::findOrFail(1)->materials as $material) {
            $material->update(['taxes' => [['value' => '21.000']]]);
        }

        $author = User::findOrFail(1);

        // - Facture multi-taux (21 % et 6 %) avec remise globale.
        $invoice = Invoice::createFromScratch(Beneficiary::findOrFail(1), [
            'global_discount_rate' => '5',
            'lines' => [
                [
                    'uuid' => '00000000-0000-4000-8000-000000000001',
                    'is_service' => true,
                    'description' => 'Prestation technique',
                    'quantity' => 2,
                    'unit_price' => '150.00',
                    'discount_rate' => '0',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => null,
                    'taxes' => [['value' => '21.000']],
                ],
                [
                    'uuid' => '00000000-0000-4000-8000-000000000002',
                    'is_service' => false,
                    'description' => 'Catalogue imprimé',
                    'quantity' => 10,
                    'unit_price' => '12.50',
                    'discount_rate' => '10',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => null,
                    'taxes' => [['value' => '6.000']],
                ],
            ],
        ], $author)->finalize();
        $this->assertValidUbl(UblSpecification::PEPPOL_BIS_BILLING_3, $invoice->toUbl());

        // - Facture en autoliquidation interne belge (co-contractant).
        static::setNow(Carbon::create(2026, 10, 22, 18, 44, 0));
        $invoice = Invoice::createFromScratch(Beneficiary::findOrFail(1), [
            'global_discount_rate' => '0',
            'lines' => [
                [
                    'uuid' => '00000000-0000-4000-8000-000000000001',
                    'is_service' => true,
                    'description' => 'Travaux immobiliers',
                    'quantity' => 1,
                    'unit_price' => '2000.00',
                    'discount_rate' => '0',
                    'tax_regime' => TaxRegime::REVERSE_CHARGE->value,
                    'tax_exemption_code' => VatExemptionCodeBe::CUSTOM_BE_AE->value,
                    'tax_id' => null,
                    'taxes' => null,
                ],
            ],
        ], $author)->finalize();
        $this->assertValidUbl(UblSpecification::PEPPOL_BIS_BILLING_3, $invoice->toUbl());

        // - Facture comportant une ligne exonérée et une ligne taxée.
        static::setNow(Carbon::create(2026, 10, 22, 18, 46, 0));
        $invoice = Invoice::createFromScratch(Beneficiary::findOrFail(1), [
            'global_discount_rate' => '0',
            'lines' => [
                [
                    'uuid' => '00000000-0000-4000-8000-000000000001',
                    'is_service' => true,
                    'description' => 'Prestation exonérée',
                    'quantity' => 1,
                    'unit_price' => '800.00',
                    'discount_rate' => '0',
                    'tax_regime' => TaxRegime::EXEMPTED->value,
                    'tax_exemption_code' => VatExemptionCodeEu::VATEX_EU_79_C->value,
                    'tax_id' => null,
                    'taxes' => null,
                ],
                [
                    'uuid' => '00000000-0000-4000-8000-000000000002',
                    'is_service' => true,
                    'description' => 'Support logistique',
                    'quantity' => 1,
                    'unit_price' => '200.00',
                    'discount_rate' => '0',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => null,
                    'taxes' => [['value' => '21.000']],
                ],
            ],
        ], $author)->finalize();
        $this->assertValidUbl(UblSpecification::PEPPOL_BIS_BILLING_3, $invoice->toUbl());

        // - Facture d'acompte, son avoir, puis la facture de solde.
        static::setNow(Carbon::create(2026, 10, 22, 18, 48, 0));
        $estimate = Estimate::createFromBooking(Event::findOrFail(1), $author)->finalize();

        static::setNow(Carbon::create(2026, 10, 22, 18, 49, 0));
        $prepaymentInvoice = Invoice::createFromEstimate($estimate, Decimal::of('100'), $author);
        $this->assertValidUbl(UblSpecification::PEPPOL_BIS_BILLING_3, $prepaymentInvoice->toUbl());

        static::setNow(Carbon::create(2026, 10, 22, 18, 50, 0));
        $creditNote = Invoice::createCancellation($prepaymentInvoice, $author);
        $this->assertValidUbl(UblSpecification::PEPPOL_BIS_BILLING_3, $creditNote->toUbl());

        static::setNow(Carbon::create(2026, 10, 22, 18, 52, 0));
        $invoice = Invoice::createFromEstimate($estimate, null, $author);
        $this->assertValidUbl(UblSpecification::PEPPOL_BIS_BILLING_3, $invoice->toUbl());

        // - Facture issue d'un événement, sous le régime de la franchise.
        static::setNow(Carbon::create(2026, 10, 22, 18, 54, 0));
        static::setCustomConfig([
            ...$belgianOrganization,
            'organization.isVatExempted' => true,
            'organization.vatExemptionCode' => VatExemptionCodeBe::CUSTOM_BE_FRANCHISE,
        ]);
        $invoice = Invoice::createFromBooking(Event::findOrFail(1), $author)->finalize();
        $this->assertValidUbl(UblSpecification::PEPPOL_BIS_BILLING_3, $invoice->toUbl());
    }

    public function testCreateCancellation(): void
    {
        static::setNow(Carbon::create(2026, 10, 22, 18, 42, 36));
        static::setCustomConfig([
            'invoices.transmissionMode' => InvoiceTransmissionMode::MANUAL->value,
        ]);
        $author = User::findOrFail(1);

        // - Un document qui ne peut pas être annulé (e.g. une facture "legacy").
        $this->assertThrow(new \InvalidArgumentException("This document cannot be cancelled."), static fn () => (
            Invoice::createCancellation(Invoice::findOrFail(1), $author)
        ));

        // - Une facture est annulée par un avoir.
        $invoice6 = Invoice::findOrFail(6);
        $creditNote = Invoice::createCancellation($invoice6, $author);
        $this->assertTrue($creditNote->is_credit_note);
        $this->assertFalse($creditNote->is_internal);
        $this->assertSame(6, $creditNote->parent_invoice_id);
        $this->assertTrue($invoice6->refresh()->is_cancelled);

        // - Un avoir refusé par le client est, lui, annulé par une facture interne.
        Invoice::query()->whereKey($creditNote->id)->update(['has_reporting' => true]);
        $creditNote->reporting()->create([
            'xid' => '5d0b7a3e-91c4-4f2a-8e6d-2b9f4c1a7e30',
            'mode' => ReportingMode::EINVOICING->value,
        ]);
        $creditNote->refresh()->reporting->statuses()->create([
            'date' => '2026-10-22 18:42:50',
            'status' => InvoiceReportingStatus::REFUSED->value,
            'reason' => 'UNKNOWN_ISSUER',
            'message' => null,
        ]);
        $creditNote->refresh();

        static::setNow(Carbon::create(2026, 10, 22, 18, 43, 0));
        Str::createUuidsUsingSequence([
            '00000003-0000-4000-8000-000000000001',
        ]);
        $internalInvoice = Invoice::createCancellation($creditNote, $author);
        Str::createUuidsNormally();
        $expected = [
            'id' => 8,
            'format' => BillingFormat::V4->value,
            'uuid' => '00000003-0000-4000-8000-000000000001',
            'number' => '2026-00002',
            'order_number' => null,
            'date' => '2026-10-22 18:43:00',
            'due_date' => null,
            'due_delay' => null,
            'status' => InvoiceStatus::INTERNAL->value,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/8/pdf',
                'ubl' => null,
            ],

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
            'seller_routing_identifier' => '0225:543210080_54321008020145',
            'seller_legal_type' => 'FR.SARL',
            'seller_share_capital' => '1000.00',
            'seller_activity_code' => '7729Z',
            'seller_trade_registry_city' => 'TestGrandeVille',
            'seller_street' => '5 rue des tests',
            'seller_additional_street' => null,
            'seller_postal_code' => '05555',
            'seller_administrative_area' => null,
            'seller_locality' => 'Testville',
            'seller_country' => 'FR',
            'seller_email' => 'contact@testing-corp.dev',
            'seller_phone' => '+33123456789',

            'buyer_id' => 2,
            'buyer_type' => 'individual',
            'buyer_reference' => '0002',
            'buyer_legal_name' => null,
            'buyer_is_public_entity' => false,
            'buyer_is_association' => false,
            'buyer_is_unregistered' => false,
            'buyer_association_identifier' => null,
            'buyer_registration_id' => null,
            'buyer_vat_number' => null,
            'buyer_routing_identifier' => null,
            'buyer_service_code' => null,
            'buyer_first_name' => 'Roger',
            'buyer_last_name' => 'Rabbit',
            'buyer_street' => null,
            'buyer_additional_street' => null,
            'buyer_postal_code' => null,
            'buyer_administrative_area' => null,
            'buyer_locality' => null,
            'buyer_country' => 'FR',
            'buyer_email' => 'tester2@loxya.com',
            'buyer_phone' => null,

            'booking_type' => null,
            'booking_id' => null,
            'booking_title' => null,
            'booking_reference' => null,
            'booking_start_date' => null,
            'booking_end_date' => null,
            'booking_is_full_days' => null,

            'degressive_rate' => null,
            'daily_total' => null,

            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => false,
            'has_reporting' => false,
            'is_manually_delivered' => false,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_reported' => false,
            'is_prepayment' => false,
            'is_credit_note' => false,
            'is_cancellation' => true,
            'is_internal' => true,
            'is_cancelled' => false,
            'is_overdue' => false,
            'is_vat_due_on_invoice' => true,

            'parent_estimate_id' => null,
            'parent_invoice_id' => 7,

            // - Remise.
            'total_without_global_discount' => '900.00',
            'global_discount_rate' => '0.0000',
            'global_discount_breakdown' => [],
            'total_global_discount' => '0.00',

            // - Totaux.
            'total_without_taxes' => '900.00',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'base' => '900.00',
                    'breakdown' => [
                        'service' => ['base' => '900.00', 'total' => '180.00'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'value' => '20.000',
                    'total' => '180.00',
                ],
            ],
            'total_with_taxes' => '1080.00',

            'total_replacement' => '0.00',
            'special_mentions' => null,
            'currency' => 'EUR',
            'lang' => 'fr',
            'author_id' => 1,
            'metadata' => [],
            'created_at' => '2026-10-22 18:43:00',
            'updated_at' => '2026-10-22 18:43:00',
            'deleted_at' => null,
        ];
        $this->assertSameCanonicalize($expected, $internalInvoice->toArray());

        // - Son Factur-X référence l'avoir qu'elle annule.
        $internalInvoicePdf = $internalInvoice->toPdf();
        $this->assertValidFacturx($internalInvoicePdf);
        /** @var HybridPdf $internalInvoicePdf */
        $this->assertStringContainsString($creditNote->number, $internalInvoicePdf->getXml());

        // - L'avoir est alors annulé, et sa facture d'origine ne l'est plus.
        $this->assertSame(InvoiceStatus::CANCELLED->value, $creditNote->refresh()->status);
        $this->assertFalse($invoice6->refresh()->is_cancelled);
        $this->assertSame(
            [$creditNote->id],
            Invoice::query()
                ->withStatus(InvoiceStatus::CANCELLED)
                ->whereKey([6, $creditNote->id])
                ->pluck('id')
                ->all(),
        );

        // - Elle peut donc recevoir un nouvel avoir.
        static::setNow(Carbon::create(2026, 10, 22, 18, 44, 0));
        Invoice::createCancellation($invoice6, $author);
        $this->assertTrue($invoice6->refresh()->is_cancelled);
        $this->assertCount(2, $invoice6->childInvoices);

        // - L'avoir refusé d'une facture de solde alors que le devis a été refacturé
        //   depuis : sa facture interne rétablit la facture d'origine sans tenir compte
        //   du solde du devis, et son UBL référence l'avoir qu'elle annule.
        $finalInvoice = Invoice::createFromEstimate(Estimate::findOrFail(1), null, $author);
        $finalInvoice->markReported();

        static::setNow(Carbon::create(2026, 10, 22, 18, 45, 0));
        $finalCreditNote = Invoice::createCancellation($finalInvoice, $author);

        static::setNow(Carbon::create(2026, 10, 22, 18, 46, 0));
        $newFinalInvoice = Invoice::createFromEstimate(Estimate::findOrFail(1), null, $author);

        $finalCreditNote->reporting()->create([
            'xid' => '8f2c6d41-7a3b-4e9c-b15d-0e4a9c2f7b68',
            'mode' => ReportingMode::EINVOICING->value,
        ]);
        $finalCreditNote->refresh()->reporting->statuses()->create([
            'date' => '2026-10-22 18:46:10',
            'status' => InvoiceReportingStatus::REFUSED->value,
            'reason' => 'UNKNOWN_ISSUER',
            'message' => null,
        ]);

        static::setNow(Carbon::create(2026, 10, 22, 18, 47, 0));
        $finalInternalInvoice = Invoice::createCancellation($finalCreditNote->refresh(), $author);
        $finalInternalInvoiceUbl = $finalInternalInvoice->toUbl();
        $this->assertNotNull($finalInternalInvoiceUbl);
        $this->assertValidUbl(UblSpecification::EXTENDED_CTC_FR, $finalInternalInvoiceUbl);
        $this->assertStringContainsString($finalCreditNote->number, $finalInternalInvoiceUbl->getContent());
        $this->assertFalse($finalInvoice->refresh()->is_cancelled);
        $this->assertFalse($newFinalInvoice->refresh()->is_cancelled);
    }

    public function testGetLastNumber(): void
    {
        $result = Invoice::getLastNumber(2099);
        $this->assertEquals(null, $result);

        $result = Invoice::getLastNumber(2020);
        $this->assertEquals('2020-00003', $result);
    }

    public function testAddPayment(): void
    {
        static::setNow(Carbon::create(2026, 9, 15, 12, 0, 0));

        $getPaymentShares = static fn (InvoicePayment $payment) => array_map(
            static fn (array $tax) => [
                'rate' => (string) $tax['rate'],
                'base' => (string) $tax['breakdown']['service']['base'],
                'total' => (string) $tax['breakdown']['service']['total'],
            ],
            $payment->taxes_breakdown ?? [],
        );

        // - Facture 5 rendue mixte et non-acompte :
        //   Ajout d'une ligne "bien" à 20 % en plus de ses lignes de service.
        //   => Au taux 20 %, la base devient 82.93 (service) + 100 (bien) = 182.93
        //      Le taux 5.5 % reste tout-service (base 0.46). Total T.T.C. 220.01.
        $invoice = tap(Invoice::findOrFail(5), static function (Invoice $invoice) {
            $invoice->extras()->create([
                'is_service' => false,
                'description' => 'Écran',
                'unit_price' => '100.00',
                'quantity' => 1,
                'total_without_discount' => '100.00',
                'discount_rate' => '0.0000',
                'total_discount' => '0.00',
                'total_without_taxes' => '100.00',
                'tax_regime' => TaxRegime::STANDARD->value,
                'tax_exemption_code' => null,
                'taxes' => [['value' => '20.000']],
            ]);
            Invoice::query()->whereKey($invoice->id)->update([
                'status' => InvoiceStatus::SENT->value,
                'is_prepayment' => false,
                'is_vat_due_on_invoice' => false,
                'total_without_taxes' => '183.39',
                'total_taxes' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                        'base' => '182.93',
                        'breakdown' => [
                            'service' => ['base' => '82.93', 'total' => '16.59'],
                            'goods' => ['base' => '100.00', 'total' => '20.00'],
                        ],
                        'total' => '36.59',
                    ],
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '5.500',
                        'base' => '0.46',
                        'breakdown' => [
                            'service' => ['base' => '0.46', 'total' => '0.03'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '0.03',
                    ],
                ],
                'total_with_taxes' => '220.01',
            ]);
            $invoice->refresh();
        });

        // - Avec un paiement intégral.
        //   Chaque poste tombe pile sur son plafond figé, et la
        //   part service rend le paiement reportable.
        $this->assertSameCanonicalize(
            [
                'id' => 6,
                'date' => '2026-09-15 12:00:00',
                'amount' => '220.01',
                'amount_reportable' => [
                    'credit' => '100.01',
                    'debit' => '0.00',
                ],
                'method' => PaymentMethod::TRANSFER->value,
                'reference' => null,
                'is_failed' => false,
                'is_reported' => false,
                'has_reporting' => true,
                'reporting' => null,
                'taxes_breakdown' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '20.000',
                        'amount' => '219.52',
                        'breakdown' => [
                            'service' => ['base' => '82.93', 'total' => '16.59'],
                            'goods' => ['base' => '100.00', 'total' => '20.00'],
                        ],
                    ],
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '5.500',
                        'amount' => '0.49',
                        'breakdown' => [
                            'service' => ['base' => '0.46', 'total' => '0.03'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                    ],
                ],
            ],
            $invoice->addPayment([
                'amount' => '220.01',
                'method' => PaymentMethod::TRANSFER->value,
            ]),
        );

        // - On repart d'une facture vierge de paiement pour la suite.
        $invoice = tap($invoice, static function (Invoice $invoice) {
            InvoiceJournalEntry::query()
                ->whereIn('invoice_payment_id', $invoice->payments->modelKeys())
                ->delete();
            $invoice->payments()->delete();
            Invoice::query()->whereKey($invoice->id)->update([
                'status' => InvoiceStatus::SENT->value,
                'is_vat_due_on_invoice' => true,
            ]);
            $invoice->refresh();
        });

        // - Premier versement partiel.
        $this->assertSameCanonicalize(
            [
                'id' => 7,
                'date' => '2026-09-15 12:00:00',
                'amount' => '100.00',
                'amount_reportable' => [
                    'credit' => '0.00',
                    'debit' => '0.00',
                ],
                'method' => null,
                'reference' => null,
                'is_failed' => false,
                'is_reported' => false,
                'has_reporting' => false,
                'reporting' => null,
                'taxes_breakdown' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '20.000',
                        'amount' => '99.78',
                        'breakdown' => [
                            'service' => ['base' => '37.70', 'total' => '7.54'],
                            'goods' => ['base' => '45.45', 'total' => '9.09'],
                        ],
                    ],
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '5.500',
                        'amount' => '0.22',
                        'breakdown' => [
                            'service' => ['base' => '0.21', 'total' => '0.01'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                    ],
                ],
            ],
            $invoice->addPayment(['amount' => '100.00']),
        );

        // - Second versement : Solde la facture.
        $this->assertSameCanonicalize(
            [
                'id' => 8,
                'date' => '2026-09-15 12:00:00',
                'amount' => '120.01',
                'amount_reportable' => [
                    'credit' => '0.00',
                    'debit' => '0.00',
                ],
                'method' => null,
                'reference' => null,
                'is_failed' => false,
                'is_reported' => false,
                'has_reporting' => false,
                'reporting' => null,
                'taxes_breakdown' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '20.000',
                        'amount' => '119.74',
                        'breakdown' => [
                            'service' => ['base' => '45.23', 'total' => '9.05'],
                            'goods' => ['base' => '54.55', 'total' => '10.91'],
                        ],
                    ],
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '5.500',
                        'amount' => '0.27',
                        'breakdown' => [
                            'service' => ['base' => '0.25', 'total' => '0.02'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                    ],
                ],
            ],
            $invoice->addPayment(['amount' => '120.01']),
        );

        // - Remboursement complet.
        $this->assertSameCanonicalize(
            [
                'id' => 9,
                'date' => '2026-09-15 12:00:00',
                'amount' => '-220.01',
                'amount_reportable' => [
                    'credit' => '0.00',
                    'debit' => '0.00',
                ],
                'method' => null,
                'reference' => null,
                'is_failed' => false,
                'is_reported' => false,
                'has_reporting' => false,
                'reporting' => null,
                'taxes_breakdown' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '20.000',
                        'amount' => '-219.52',
                        'breakdown' => [
                            'service' => ['base' => '-82.93', 'total' => '-16.59'],
                            'goods' => ['base' => '-100.00', 'total' => '-20.00'],
                        ],
                    ],
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '5.500',
                        'amount' => '-0.49',
                        'breakdown' => [
                            'service' => ['base' => '-0.46', 'total' => '-0.03'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                    ],
                ],
            ],
            $invoice->addPayment(['amount' => '-220.01']),
        );

        // - Avec une facture à total négatif (= remboursement).
        static::setCustomConfig([
            'invoices.transmissionMode' => InvoiceTransmissionMode::MANUAL->value,
        ]);
        $invoice = (static function () {
            // - Une facture d'un total de -240€ TTC.
            $draft = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '0',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000001',
                            'is_service' => false,
                            'description' => 'Écran',
                            'quantity' => 1,
                            'unit_price' => '100.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                            'taxes' => [['value' => '20.000']],
                        ],
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000002',
                            'is_service' => true,
                            'description' => "Reprise d'acompte",
                            'quantity' => 1,
                            'unit_price' => '-300.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                            'taxes' => [['value' => '20.000']],
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            return $draft->finalize();
        })();
        $this->assertSameCanonicalize(
            [
                'id' => 10,
                'date' => '2026-09-15 12:00:00',
                'amount' => '240.00',
                'amount_reportable' => [
                    'credit' => '0.00',
                    'debit' => '0.00',
                ],
                'method' => null,
                'reference' => null,
                'is_failed' => false,
                'is_reported' => false,
                'has_reporting' => false,
                'reporting' => null,
                'taxes_breakdown' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '20.000',
                        'amount' => '240.00',
                        'breakdown' => [
                            'service' => ['base' => '0.00', 'total' => '0.00'],
                            'goods' => ['base' => '200.00', 'total' => '40.00'],
                        ],
                    ],
                ],
            ],
            $invoice->addPayment(['amount' => '240.00']),
        );

        // - Avec une facture négative réglée en deux fois.
        $invoice = (static function () {
            // - Une facture d'un total de -240€ TTC.
            $draft = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '0',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000003',
                            'is_service' => false,
                            'description' => 'Écran',
                            'quantity' => 1,
                            'unit_price' => '100.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                            'taxes' => [['value' => '20.000']],
                        ],
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000004',
                            'is_service' => true,
                            'description' => "Reprise d'acompte",
                            'quantity' => 1,
                            'unit_price' => '-300.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                            'taxes' => [['value' => '20.000']],
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            return $draft->finalize();
        })();

        // - 1er versement partiel.
        $firstPayment = $invoice->addPayment(['amount' => '100.00']);
        $this->assertSameCanonicalize(
            [
                'id' => 11,
                'date' => '2026-09-15 12:00:00',
                'amount' => '100.00',
                'amount_reportable' => [
                    'credit' => '0.00',
                    'debit' => '0.00',
                ],
                'method' => null,
                'reference' => null,
                'is_failed' => false,
                'is_reported' => false,
                'has_reporting' => false,
                'reporting' => null,
                'taxes_breakdown' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '20.000',
                        'amount' => '100.00',
                        'breakdown' => [
                            'service' => ['base' => '0.00', 'total' => '0.00'],
                            'goods' => ['base' => '83.33', 'total' => '16.67'],
                        ],
                    ],
                ],
            ],
            $firstPayment,
        );

        // - 2nd versement (solde) : le cumul retombe pile sur les plafonds.
        $secondPayment = $invoice->addPayment(['amount' => '140.00']);
        $this->assertSameCanonicalize(
            [
                'id' => 12,
                'date' => '2026-09-15 12:00:00',
                'amount' => '140.00',
                'amount_reportable' => [
                    'credit' => '0.00',
                    'debit' => '0.00',
                ],
                'method' => null,
                'reference' => null,
                'is_failed' => false,
                'is_reported' => false,
                'has_reporting' => false,
                'reporting' => null,
                'taxes_breakdown' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '20.000',
                        'amount' => '140.00',
                        'breakdown' => [
                            'service' => ['base' => '0.00', 'total' => '0.00'],
                            'goods' => ['base' => '116.67', 'total' => '23.33'],
                        ],
                    ],
                ],
            ],
            $secondPayment,
        );

        // - Avec un groupe net-négatif (20 % positif et 5,5 % négatif).
        $invoice = (static function () {
            // - Une facture d'un total de 1094,50€ TTC.
            $draft = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '0',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000005',
                            'is_service' => true,
                            'description' => 'Prestation',
                            'quantity' => 1,
                            'unit_price' => '1000.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                            'taxes' => [['value' => '20.000']],
                        ],
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000006',
                            'is_service' => true,
                            'description' => 'Remise commerciale',
                            'quantity' => 1,
                            'unit_price' => '-100.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                            'taxes' => [['value' => '5.500']],
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            $draft->update([
                'is_vat_due_on_invoice' => true,
            ]);
            return $draft->finalize();
        })();
        $this->assertSameCanonicalize(
            [
                'id' => 13,
                'date' => '2026-09-15 12:00:00',
                'amount' => '1094.50',
                'amount_reportable' => [
                    'credit' => '0.00',
                    'debit' => '0.00',
                ],
                'method' => null,
                'reference' => null,
                'is_failed' => false,
                'is_reported' => false,
                'has_reporting' => false,
                'reporting' => null,
                'taxes_breakdown' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '20.000',
                        'amount' => '1200.00',
                        'breakdown' => [
                            'service' => ['base' => '1000.00', 'total' => '200.00'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                    ],
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '5.500',
                        'amount' => '-105.50',
                        'breakdown' => [
                            'service' => ['base' => '-100.00', 'total' => '-5.50'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                    ],
                ],
            ],
            $invoice->addPayment(['amount' => '1094.50']),
        );

        // - Avec le remboursement d'un avoir.
        static::setNow(Carbon::create(2026, 9, 15, 11, 0, 0));
        $creditNote = (static function () {
            // - La facture d'origine, d'un total de 120€ TTC.
            $invoice = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '0',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000007',
                            'is_service' => true,
                            'description' => 'Prestation',
                            'quantity' => 1,
                            'unit_price' => '100.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                            'taxes' => [['value' => '20.000']],
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            $invoice->update([
                'is_vat_due_on_invoice' => false,
            ]);
            $invoice->finalize();

            // - Transmise, sans quoi son avoir n'aurait rien à
            //   contre-passer sur le réseau et serait un avoir interne.
            $invoice->reporting()->create([
                'xid' => 'b1d3f5a7-0000-4000-8000-000000000001',
                'mode' => ReportingMode::EINVOICING->value,
            ]);
            $invoice->refresh();

            // - L'avoir de cette facture.
            static::setNow(Carbon::create(2026, 9, 15, 12, 0, 0));
            return Invoice::createCancellation($invoice, User::findOrFail(1));
        })();
        $this->assertSameCanonicalize(
            [
                'id' => 14,
                'date' => '2026-09-15 12:00:00',
                'amount' => '120.00',
                'amount_reportable' => [
                    'credit' => '0.00',
                    'debit' => '120.00',
                ],
                'method' => null,
                'reference' => null,
                'is_failed' => false,
                'is_reported' => false,
                'has_reporting' => true,
                'reporting' => null,
                'taxes_breakdown' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '20.000',
                        'amount' => '120.00',
                        'breakdown' => [
                            'service' => ['base' => '100.00', 'total' => '20.00'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                    ],
                ],
            ],
            $creditNote->addPayment(['amount' => '120.00']),
        );

        // - Facture mixte dont une partie est auto-liquidée : Le preneur étant
        //   redevable sur cette part, elle sort de la part transmissible.
        $mixedInvoice = tap(Invoice::findOrFail(5), static function (Invoice $invoice) {
            InvoiceJournalEntry::query()
                ->whereIn('invoice_payment_id', $invoice->payments->modelKeys())
                ->delete();
            $invoice->payments()->delete();
            $invoice->extras()->create([
                'is_service' => true,
                'description' => 'Prestation auto-liquidée',
                'unit_price' => '50.00',
                'quantity' => 1,
                'total_without_discount' => '50.00',
                'discount_rate' => '0.0000',
                'total_discount' => '0.00',
                'total_without_taxes' => '50.00',
                'tax_regime' => TaxRegime::REVERSE_CHARGE->value,
                'tax_exemption_code' => VatExemptionCodeFr::VATEX_FR_AE->value,
                'taxes' => [],
            ]);
            Invoice::query()->whereKey($invoice->id)->update([
                'status' => InvoiceStatus::SENT->value,
                'is_prepayment' => false,
                'is_vat_due_on_invoice' => false,
                'total_without_taxes' => '150.00',
                'total_taxes' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                        'base' => '100.00',
                        'breakdown' => [
                            'service' => ['base' => '100.00', 'total' => '20.00'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '20.00',
                    ],
                    [
                        'type' => TaxRegime::REVERSE_CHARGE->value,
                        'reason' => [VatExemptionCodeFr::VATEX_FR_AE->value],
                        'base' => '50.00',
                        'breakdown' => [
                            'service' => ['base' => '50.00', 'total' => '0.00'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                    ],
                ],
                'total_with_taxes' => '170.00',
            ]);
            $invoice->refresh();
        });
        $this->assertSameCanonicalize(
            [
                'id' => 15,
                'date' => '2026-09-15 12:00:00',
                'amount' => '170.00',
                'amount_reportable' => [
                    'credit' => '120.00',
                    'debit' => '0.00',
                ],
                'method' => null,
                'reference' => null,
                'is_failed' => false,
                'is_reported' => false,
                'has_reporting' => true,
                'reporting' => null,
                'taxes_breakdown' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'rate' => '20.000',
                        'amount' => '120.00',
                        'breakdown' => [
                            'service' => ['base' => '100.00', 'total' => '20.00'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                    ],
                    [
                        'type' => TaxRegime::REVERSE_CHARGE->value,
                        'reason' => [VatExemptionCodeFr::VATEX_FR_AE->value],
                        'amount' => '50.00',
                        'breakdown' => [
                            'service' => ['base' => '50.00', 'total' => '0.00'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                    ],
                ],
            ],
            $mixedInvoice->addPayment(['amount' => '170.00']),
        );

        // - Une facture au groupe net-négatif (20 % positif et 5,5 % négatif) dont la
        //   T.V.A. est exigible à l'encaissement : la ventilation du paiement est
        //   alors transmissible telle quelle, ses deux lignes partant avec leur
        //   signe, celui-ci portant le sens de chacune.
        static::setNow(Carbon::create(2026, 9, 15, 10, 30, 0));
        $mixedInvoice2 = (static function () {
            $draft = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '0',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000105',
                            'is_service' => true,
                            'description' => 'Prestation',
                            'quantity' => 1,
                            'unit_price' => '1000.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                            'taxes' => [['value' => '20.000']],
                        ],
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000106',
                            'is_service' => true,
                            'description' => 'Remise commerciale',
                            'quantity' => 1,
                            'unit_price' => '-100.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                            'taxes' => [['value' => '5.500']],
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            $draft->update(['is_vat_due_on_invoice' => false]);
            return $draft->finalize();
        })();
        $mixedSignsPayment = $mixedInvoice2->addPayment(['amount' => '1094.50']);
        $this->assertTrue($mixedSignsPayment->has_reporting);
        $this->assertSame(
            [
                ['rate' => '20.000', 'amount' => '1200.00'],
                ['rate' => '5.500', 'amount' => '-105.50'],
            ],
            array_map(
                static fn (array $tax) => [
                    'rate' => (string) $tax['rate'],
                    'amount' => (string) $tax['amount'],
                ],
                $mixedInvoice2
                    ->seller_country
                    ->getReportablePaymentTaxes($mixedSignsPayment) ?? [],
            ),
        );

        // - Un groupe net-négatif remboursé en deux fois : chaque versement est
        //   ventilé au prorata de ce qui reste sur chaque case, de sorte que les
        //   deux cumulés retombent sur l'opposé de la facture (au centime près).
        static::setNow(Carbon::create(2026, 9, 15, 10, 45, 0));
        $mixedInvoice3 = (static function () {
            // - Une facture d'un total de -38,25€ TTC.
            $draft = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '0',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000107',
                            'is_service' => true,
                            'description' => 'Prestation',
                            'quantity' => 1,
                            'unit_price' => '100.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                            'taxes' => [['value' => '20.000']],
                        ],
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000108',
                            'is_service' => true,
                            'description' => "Reprise d'acompte",
                            'quantity' => 1,
                            'unit_price' => '-150.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                            'taxes' => [['value' => '5.500']],
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            return $draft->finalize();
        })();
        $this->assertSame(
            [
                ['rate' => '20.000', 'base' => '-52.29', 'total' => '-10.46'],
                ['rate' => '5.500', 'base' => '78.43', 'total' => '4.32'],
            ],
            $getPaymentShares($mixedInvoice3->addPayment(['amount' => '20.00'])),
        );
        $this->assertSame(
            [
                ['rate' => '20.000', 'base' => '-47.71', 'total' => '-9.55'],
                ['rate' => '5.500', 'base' => '71.57', 'total' => '3.94'],
            ],
            $getPaymentShares($mixedInvoice3->addPayment(['amount' => '18.25'])),
        );
    }

    public function testAddPaymentRefund(): void
    {
        static::setNow(Carbon::create(2026, 9, 15, 12, 0, 0));

        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(true);
        $cloud->method('hasVerifiedIdentity')->willReturn(true);
        $cloud->method('reportInvoicePayment')->willReturnCallback(
            static fn (InvoicePayment $payment) => [
                'id' => sprintf('3c7d1e0a-9b24-4f68-8a51-%012d', $payment->id),
                'mode' => ReportingMode::EREPORTING->value,
            ],
        );
        container()->set(Cloud::class, $cloud);

        // - Facture 5 déjà transmise, dont l'acheteur n'est pas immatriculé et n'est
        //   donc pas joignable sur le réseau : seules ses données sont signalées.
        $invoice = tap(Invoice::findOrFail(5), static function (Invoice $invoice) {
            $invoice->reporting->update(['mode' => ReportingMode::EREPORTING]);
            Invoice::query()->whereKey($invoice->id)->update([
                'status' => InvoiceStatus::SENT->value,
                'is_prepayment' => false,
                'is_vat_due_on_invoice' => false,
                'has_reporting' => true,
                'buyer_is_unregistered' => true,
                'buyer_vat_number' => null,
                'buyer_routing_identifier' => null,
            ]);
            $invoice->refresh();
        });
        $this->assertTrue($invoice->has_payment_reporting);
        $this->assertTrue($invoice->has_data_reporting_only);

        // - Un remboursement reste une obligation déclarative...
        $payment = $invoice->addPayment(['amount' => '100.00']);
        $this->assertTrue($payment->has_reporting);
        $this->assertTrue($payment->is_reported);

        $reversal = $invoice->addPayment(['amount' => '-100.00']);
        $this->assertTrue($reversal->has_reporting);
        $this->assertTrue($reversal->is_reported);
        $this->assertFalse($invoice->has_unreported_payments);
    }

    public function testCreateFromScratch(): void
    {
        static::setNow(Carbon::create(2026, 9, 15, 12, 0, 0));

        // - Avec un mono-régime standard, avec déduction et remise globale.
        static::setCustomConfig([
            'invoices.transmissionMode' => InvoiceTransmissionMode::MANUAL->value,
        ]);
        Str::createUuidsUsingSequence([
            '00000004-0000-4000-8000-000000000001',
            '00000004-0000-4000-8000-000000000002',
            '00000004-0000-4000-8000-000000000003',
        ]);
        $invoice = (static function () {
            // - Une facture d'un total de 840€ TTC.
            $draft = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '10',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000001',
                            'is_service' => true,
                            'description' => 'Prestation',
                            'quantity' => 1,
                            'unit_price' => '1000.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => 1,
                        ],
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000002',
                            'is_service' => true,
                            'description' => "Reprise d'acompte",
                            'quantity' => 1,
                            'unit_price' => '-200.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => 1,
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            return $draft->finalize();
        })();
        Str::createUuidsNormally();
        $expected = [
            'id' => 7,
            'format' => BillingFormat::V4->value,
            'uuid' => '00000004-0000-4000-8000-000000000003',
            'number' => '2026-00001',
            'order_number' => null,
            'date' => '2026-09-15 12:00:00',
            'due_date' => null,
            'due_delay' => 15,
            'status' => InvoiceStatus::PENDING->value,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/7/pdf',
                'ubl' => 'http://loxya.test/invoices/7/ubl',
            ],

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
            'seller_routing_identifier' => '0225:543210080_54321008020145',
            'seller_legal_type' => 'FR.SARL',
            'seller_share_capital' => '1000.00',
            'seller_activity_code' => '7729Z',
            'seller_trade_registry_city' => 'TestGrandeVille',
            'seller_street' => '5 rue des tests',
            'seller_additional_street' => null,
            'seller_postal_code' => '05555',
            'seller_administrative_area' => null,
            'seller_locality' => 'Testville',
            'seller_country' => 'FR',
            'seller_email' => 'contact@testing-corp.dev',
            'seller_phone' => '+33123456789',

            'buyer_id' => 1,
            'buyer_type' => 'company',
            'buyer_reference' => '0001',
            'buyer_legal_name' => 'Testing, Inc',
            'buyer_is_public_entity' => false,
            'buyer_is_association' => false,
            'buyer_is_unregistered' => false,
            'buyer_association_identifier' => null,
            'buyer_registration_id' => '12345678900001',
            'buyer_vat_number' => 'FR32123456789',
            'buyer_routing_identifier' => '0225:123456789_LOCATION',
            'buyer_service_code' => null,
            'buyer_first_name' => 'Jean',
            'buyer_last_name' => 'Fountain',
            'buyer_street' => '10 avenue de la gare',
            'buyer_additional_street' => 'Bâtiment D',
            'buyer_postal_code' => '74000',
            'buyer_administrative_area' => null,
            'buyer_locality' => 'Annecy',
            'buyer_country' => 'FR',
            'buyer_email' => 'tester@loxya.com',
            'buyer_phone' => '+33123456789',

            'booking_type' => null,
            'booking_id' => null,
            'booking_title' => null,
            'booking_reference' => null,
            'booking_start_date' => null,
            'booking_end_date' => null,
            'booking_is_full_days' => null,

            'degressive_rate' => null,
            'daily_total' => null,

            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => true,
            'has_reporting' => true,
            'is_manually_delivered' => false,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_reported' => false,
            'is_prepayment' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'is_overdue' => false,
            'is_vat_due_on_invoice' => true,

            'parent_estimate_id' => null,
            'parent_invoice_id' => null,

            // - Remise.
            'total_without_global_discount' => '800.00',
            'global_discount_rate' => '10.0000',
            'global_discount_breakdown' => [
                [
                    'base' => '1000.00',
                    'value' => '100.00',
                    'total' => '900.00',
                    'tax' => [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                    ],
                ],
            ],
            'total_global_discount' => '100.00',

            // - Totaux.
            'total_without_taxes' => '700.00',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'base' => '700.00',
                    'breakdown' => [
                        'service' => ['base' => '700.00', 'total' => '140.00'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'value' => '20.000',
                    'total' => '140.00',
                ],
            ],
            'total_with_taxes' => '840.00',

            'total_replacement' => null,
            'special_mentions' => null,
            'currency' => 'EUR',
            'lang' => 'en',
            'author_id' => 1,
            'metadata' => [],
            'created_at' => '2026-09-15 12:00:00',
            'updated_at' => '2026-09-15 12:00:00',
            'deleted_at' => null,
        ];
        $this->assertSameCanonicalize($expected, $invoice->toArray());

        // - Avec un groupe de taxe...
        static::setCustomConfig([
            'currency' => 'CAD',
            'organization.country' => 'CA',
            'organization.administrativeArea' => 'QC',
            'organization.postalCode' => 'H2X 1Y4',
            'organization.legalType' => null,
            'invoices.transmissionMode' => InvoiceTransmissionMode::MANUAL->value,
        ]);
        $uuid = Str::freezeUuids();
        $invoice = (static function () {
            // - Une facture d'un total de 54,07€ TTC.
            $draft = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '0',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000001',
                            'is_service' => true,
                            'description' => 'Prestation',
                            'quantity' => 1,
                            'unit_price' => '47.03',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                            'taxes' => [
                                ['name' => 'TPS', 'value' => '5'],
                                ['name' => 'TVQ', 'value' => '9.975'],
                            ],
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            return $draft->finalize();
        })();
        Str::createUuidsNormally();
        $expected = [
            'id' => 8,
            'format' => BillingFormat::V4->value,
            'uuid' => $uuid,
            'number' => '2026-00002',
            'order_number' => null,
            'date' => '2026-09-15 12:00:00',
            'due_date' => null,
            'due_delay' => 15,
            'status' => InvoiceStatus::PENDING->value,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/8/pdf',
                'ubl' => null,
            ],

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
            'seller_routing_identifier' => null,
            'seller_legal_type' => null,
            'seller_share_capital' => '1000.00',
            'seller_activity_code' => '7729Z',
            'seller_trade_registry_city' => 'TestGrandeVille',
            'seller_street' => '5 rue des tests',
            'seller_additional_street' => null,
            'seller_postal_code' => 'H2X 1Y4',
            'seller_administrative_area' => 'QC',
            'seller_locality' => 'Testville',
            'seller_country' => 'CA',
            'seller_email' => 'contact@testing-corp.dev',
            'seller_phone' => '+33123456789',

            'buyer_id' => 1,
            'buyer_type' => 'company',
            'buyer_reference' => '0001',
            'buyer_legal_name' => 'Testing, Inc',
            'buyer_is_public_entity' => false,
            'buyer_is_association' => false,
            'buyer_is_unregistered' => false,
            'buyer_association_identifier' => null,
            'buyer_registration_id' => '12345678900001',
            'buyer_vat_number' => 'FR32123456789',
            'buyer_routing_identifier' => null,
            'buyer_service_code' => null,
            'buyer_first_name' => 'Jean',
            'buyer_last_name' => 'Fountain',
            'buyer_street' => '10 avenue de la gare',
            'buyer_additional_street' => 'Bâtiment D',
            'buyer_postal_code' => '74000',
            'buyer_administrative_area' => null,
            'buyer_locality' => 'Annecy',
            'buyer_country' => 'FR',
            'buyer_email' => 'tester@loxya.com',
            'buyer_phone' => '+33123456789',

            'booking_type' => null,
            'booking_id' => null,
            'booking_title' => null,
            'booking_reference' => null,
            'booking_start_date' => null,
            'booking_end_date' => null,
            'booking_is_full_days' => null,

            'degressive_rate' => null,
            'daily_total' => null,

            'is_electronic' => false,
            'has_failures' => false,
            'has_issues' => false,
            'has_reporting' => false,
            'is_manually_delivered' => false,
            'is_manually_handled' => false,
            'is_reportable' => false,
            'is_reported' => false,
            'is_prepayment' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'is_overdue' => false,
            'is_vat_due_on_invoice' => true,

            'parent_estimate_id' => null,
            'parent_invoice_id' => null,

            // - Remise.
            'total_without_global_discount' => '47.03',
            'global_discount_rate' => '0.0000',
            'global_discount_breakdown' => [],
            'total_global_discount' => '0.00',

            // - Totaux.
            'total_without_taxes' => '47.03',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'name' => 'TPS',
                    'base' => '47.03',
                    'breakdown' => [
                        'service' => ['base' => '47.03', 'total' => '2.35'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'value' => '5.000',
                    'total' => '2.35',
                ],
                [
                    'type' => TaxRegime::STANDARD->value,
                    'name' => 'TVQ',
                    'base' => '47.03',
                    'breakdown' => [
                        'service' => ['base' => '47.03', 'total' => '4.69'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'value' => '9.975',
                    'total' => '4.69',
                ],
            ],
            'total_with_taxes' => '54.07',

            'total_replacement' => null,
            'special_mentions' => null,
            'currency' => 'CAD',
            'lang' => 'en',
            'author_id' => 1,
            'metadata' => [],
            'created_at' => '2026-09-15 12:00:00',
            'updated_at' => '2026-09-15 12:00:00',
            'deleted_at' => null,
        ];
        $this->assertSameCanonicalize($expected, $invoice->toArray());

        // - Avec une remise globale et un groupe de taxe.
        static::setCustomConfig([
            'currency' => 'CAD',
            'organization.country' => 'CA',
            'organization.administrativeArea' => 'QC',
            'organization.postalCode' => 'H2X 1Y4',
            'organization.legalType' => null,
            'invoices.transmissionMode' => InvoiceTransmissionMode::MANUAL->value,
        ]);
        $uuid = Str::freezeUuids();
        $invoice = (static function () {
            // - Une facture d'un total de 48,67€ TTC.
            $draft = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '10',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000001',
                            'is_service' => true,
                            'description' => 'Prestation',
                            'quantity' => 1,
                            'unit_price' => '47.03',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                            'taxes' => [
                                ['name' => 'TPS', 'value' => '5'],
                                ['name' => 'TVQ', 'value' => '9.975'],
                            ],
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            return $draft->finalize();
        })();
        Str::createUuidsNormally();
        $expected = [
            'id' => 9,
            'format' => BillingFormat::V4->value,
            'uuid' => $uuid,
            'number' => '2026-00003',
            'order_number' => null,
            'date' => '2026-09-15 12:00:00',
            'due_date' => null,
            'due_delay' => 15,
            'status' => InvoiceStatus::PENDING->value,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/9/pdf',
                'ubl' => null,
            ],

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
            'seller_routing_identifier' => null,
            'seller_legal_type' => null,
            'seller_share_capital' => '1000.00',
            'seller_activity_code' => '7729Z',
            'seller_trade_registry_city' => 'TestGrandeVille',
            'seller_street' => '5 rue des tests',
            'seller_additional_street' => null,
            'seller_postal_code' => 'H2X 1Y4',
            'seller_administrative_area' => 'QC',
            'seller_locality' => 'Testville',
            'seller_country' => 'CA',
            'seller_email' => 'contact@testing-corp.dev',
            'seller_phone' => '+33123456789',

            'buyer_id' => 1,
            'buyer_type' => 'company',
            'buyer_reference' => '0001',
            'buyer_legal_name' => 'Testing, Inc',
            'buyer_is_public_entity' => false,
            'buyer_is_association' => false,
            'buyer_is_unregistered' => false,
            'buyer_association_identifier' => null,
            'buyer_registration_id' => '12345678900001',
            'buyer_vat_number' => 'FR32123456789',
            'buyer_routing_identifier' => null,
            'buyer_service_code' => null,
            'buyer_first_name' => 'Jean',
            'buyer_last_name' => 'Fountain',
            'buyer_street' => '10 avenue de la gare',
            'buyer_additional_street' => 'Bâtiment D',
            'buyer_postal_code' => '74000',
            'buyer_administrative_area' => null,
            'buyer_locality' => 'Annecy',
            'buyer_country' => 'FR',
            'buyer_email' => 'tester@loxya.com',
            'buyer_phone' => '+33123456789',

            'booking_type' => null,
            'booking_id' => null,
            'booking_title' => null,
            'booking_reference' => null,
            'booking_start_date' => null,
            'booking_end_date' => null,
            'booking_is_full_days' => null,

            'degressive_rate' => null,
            'daily_total' => null,

            'is_electronic' => false,
            'has_failures' => false,
            'has_issues' => false,
            'has_reporting' => false,
            'is_manually_delivered' => false,
            'is_manually_handled' => false,
            'is_reportable' => false,
            'is_reported' => false,
            'is_prepayment' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'is_overdue' => false,
            'is_vat_due_on_invoice' => true,

            'parent_estimate_id' => null,
            'parent_invoice_id' => null,

            // - Remise.
            'total_without_global_discount' => '47.03',
            'global_discount_rate' => '10.0000',
            'global_discount_breakdown' => [
                [
                    'base' => '47.03',
                    'value' => '4.70',
                    'total' => '42.33',
                    'tax' => [
                        ['type' => TaxRegime::STANDARD->value, 'name' => 'TPS', 'value' => '5.000'],
                        ['type' => TaxRegime::STANDARD->value, 'name' => 'TVQ', 'value' => '9.975'],
                    ],
                ],
            ],
            'total_global_discount' => '4.70',

            // - Totaux.
            'total_without_taxes' => '42.33',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'name' => 'TPS',
                    'base' => '42.33',
                    'breakdown' => [
                        'service' => ['base' => '42.33', 'total' => '2.12'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'value' => '5.000',
                    'total' => '2.12',
                ],
                [
                    'type' => TaxRegime::STANDARD->value,
                    'name' => 'TVQ',
                    'base' => '42.33',
                    'breakdown' => [
                        'service' => ['base' => '42.33', 'total' => '4.22'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'value' => '9.975',
                    'total' => '4.22',
                ],
            ],
            'total_with_taxes' => '48.67',

            'total_replacement' => null,
            'special_mentions' => null,
            'currency' => 'CAD',
            'lang' => 'en',
            'author_id' => 1,
            'metadata' => [],
            'created_at' => '2026-09-15 12:00:00',
            'updated_at' => '2026-09-15 12:00:00',
            'deleted_at' => null,
        ];
        $this->assertSameCanonicalize($expected, $invoice->toArray());

        // - Avec un mono-régime exonéré, avec déduction et remise globale.
        static::setCustomConfig([
            'invoices.transmissionMode' => InvoiceTransmissionMode::MANUAL->value,
        ]);
        Str::createUuidsUsingSequence([
            '00000007-0000-4000-8000-000000000001',
            '00000007-0000-4000-8000-000000000002',
            '00000007-0000-4000-8000-000000000003',
        ]);
        $invoice = (static function () {
            // - Une facture d'un total de 700€ TTC.
            $draft = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '10',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000001',
                            'is_service' => true,
                            'description' => 'Prestation exonérée',
                            'quantity' => 1,
                            'unit_price' => '1000.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::EXEMPTED->value,
                            'tax_exemption_code' => VatExemptionCodeEu::VATEX_EU_79_C->value,
                            'tax_id' => null,
                        ],
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000002',
                            'is_service' => true,
                            'description' => "Reprise d'acompte",
                            'quantity' => 1,
                            'unit_price' => '-200.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::EXEMPTED->value,
                            'tax_exemption_code' => VatExemptionCodeEu::VATEX_EU_79_C->value,
                            'tax_id' => null,
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            return $draft->finalize();
        })();
        Str::createUuidsNormally();
        $expected = [
            'id' => 10,
            'format' => BillingFormat::V4->value,
            'uuid' => '00000007-0000-4000-8000-000000000003',
            'number' => '2026-00004',
            'order_number' => null,
            'date' => '2026-09-15 12:00:00',
            'due_date' => null,
            'due_delay' => 15,
            'status' => InvoiceStatus::PENDING->value,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/10/pdf',
                'ubl' => 'http://loxya.test/invoices/10/ubl',
            ],

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
            'seller_routing_identifier' => '0225:543210080_54321008020145',
            'seller_legal_type' => 'FR.SARL',
            'seller_share_capital' => '1000.00',
            'seller_activity_code' => '7729Z',
            'seller_trade_registry_city' => 'TestGrandeVille',
            'seller_street' => '5 rue des tests',
            'seller_additional_street' => null,
            'seller_postal_code' => '05555',
            'seller_administrative_area' => null,
            'seller_locality' => 'Testville',
            'seller_country' => 'FR',
            'seller_email' => 'contact@testing-corp.dev',
            'seller_phone' => '+33123456789',

            'buyer_id' => 1,
            'buyer_type' => 'company',
            'buyer_reference' => '0001',
            'buyer_legal_name' => 'Testing, Inc',
            'buyer_is_public_entity' => false,
            'buyer_is_association' => false,
            'buyer_is_unregistered' => false,
            'buyer_association_identifier' => null,
            'buyer_registration_id' => '12345678900001',
            'buyer_vat_number' => 'FR32123456789',
            'buyer_routing_identifier' => '0225:123456789_LOCATION',
            'buyer_service_code' => null,
            'buyer_first_name' => 'Jean',
            'buyer_last_name' => 'Fountain',
            'buyer_street' => '10 avenue de la gare',
            'buyer_additional_street' => 'Bâtiment D',
            'buyer_postal_code' => '74000',
            'buyer_administrative_area' => null,
            'buyer_locality' => 'Annecy',
            'buyer_country' => 'FR',
            'buyer_email' => 'tester@loxya.com',
            'buyer_phone' => '+33123456789',

            'booking_type' => null,
            'booking_id' => null,
            'booking_title' => null,
            'booking_reference' => null,
            'booking_start_date' => null,
            'booking_end_date' => null,
            'booking_is_full_days' => null,

            'degressive_rate' => null,
            'daily_total' => null,

            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => true,
            'has_reporting' => true,
            'is_manually_delivered' => false,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_reported' => false,
            'is_prepayment' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'is_overdue' => false,
            'is_vat_due_on_invoice' => true,

            'parent_estimate_id' => null,
            'parent_invoice_id' => null,

            // - Remise.
            'total_without_global_discount' => '800.00',
            'global_discount_rate' => '10.0000',
            'global_discount_breakdown' => [
                [
                    'base' => '1000.00',
                    'value' => '100.00',
                    'total' => '900.00',
                    'tax' => [
                        'type' => TaxRegime::EXEMPTED->value,
                        'reason' => [VatExemptionCodeEu::VATEX_EU_79_C->value],
                    ],
                ],
            ],
            'total_global_discount' => '100.00',

            // - Totaux.
            'total_without_taxes' => '700.00',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::EXEMPTED->value,
                    'reason' => [VatExemptionCodeEu::VATEX_EU_79_C->value],
                    'base' => '700.00',
                    'breakdown' => [
                        'service' => ['base' => '700.00', 'total' => '0.00'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                ],
            ],
            'total_with_taxes' => '700.00',

            'total_replacement' => null,
            'special_mentions' => null,
            'currency' => 'EUR',
            'lang' => 'en',
            'author_id' => 1,
            'metadata' => [],
            'created_at' => '2026-09-15 12:00:00',
            'updated_at' => '2026-09-15 12:00:00',
            'deleted_at' => null,
        ];
        $this->assertSameCanonicalize($expected, $invoice->toArray());

        // - Avec une organisation globalement exonérée de T.V.A.
        static::setCustomConfig([
            'invoices.transmissionMode' => InvoiceTransmissionMode::MANUAL->value,
            'organization.isVatExempted' => true,
            'organization.vatExemptionCode' => VatExemptionCodeFr::VATEX_FR_FRANCHISE,
        ]);
        Str::createUuidsUsingSequence([
            '00000008-0000-4000-8000-000000000001',
            '00000008-0000-4000-8000-000000000002',
            '00000008-0000-4000-8000-000000000003',
        ]);
        $invoice = (static function () {
            // - Une facture d'un total de 700€ TTC.
            $draft = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '10',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000001',
                            'is_service' => true,
                            'description' => 'Prestation',
                            'quantity' => 1,
                            'unit_price' => '1000.00',
                            'discount_rate' => '0',
                            'tax_regime' => null,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                        ],
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000002',
                            'is_service' => true,
                            'description' => "Reprise d'acompte",
                            'quantity' => 1,
                            'unit_price' => '-200.00',
                            'discount_rate' => '0',
                            'tax_regime' => null,
                            'tax_exemption_code' => null,
                            'tax_id' => null,
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            return $draft->finalize();
        })();
        Str::createUuidsNormally();
        $expected = [
            'id' => 11,
            'format' => BillingFormat::V4->value,
            'uuid' => '00000008-0000-4000-8000-000000000003',
            'number' => '2026-00005',
            'order_number' => null,
            'date' => '2026-09-15 12:00:00',
            'due_date' => null,
            'due_delay' => 15,
            'status' => InvoiceStatus::PENDING->value,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/11/pdf',
                'ubl' => 'http://loxya.test/invoices/11/ubl',
            ],

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => null,
            'seller_routing_identifier' => '0225:543210080_54321008020145',
            'seller_legal_type' => 'FR.SARL',
            'seller_share_capital' => '1000.00',
            'seller_activity_code' => '7729Z',
            'seller_trade_registry_city' => 'TestGrandeVille',
            'seller_street' => '5 rue des tests',
            'seller_additional_street' => null,
            'seller_postal_code' => '05555',
            'seller_administrative_area' => null,
            'seller_locality' => 'Testville',
            'seller_country' => 'FR',
            'seller_email' => 'contact@testing-corp.dev',
            'seller_phone' => '+33123456789',

            'buyer_id' => 1,
            'buyer_type' => 'company',
            'buyer_reference' => '0001',
            'buyer_legal_name' => 'Testing, Inc',
            'buyer_is_public_entity' => false,
            'buyer_is_association' => false,
            'buyer_is_unregistered' => false,
            'buyer_association_identifier' => null,
            'buyer_registration_id' => '12345678900001',
            'buyer_vat_number' => 'FR32123456789',
            'buyer_routing_identifier' => '0225:123456789_LOCATION',
            'buyer_service_code' => null,
            'buyer_first_name' => 'Jean',
            'buyer_last_name' => 'Fountain',
            'buyer_street' => '10 avenue de la gare',
            'buyer_additional_street' => 'Bâtiment D',
            'buyer_postal_code' => '74000',
            'buyer_administrative_area' => null,
            'buyer_locality' => 'Annecy',
            'buyer_country' => 'FR',
            'buyer_email' => 'tester@loxya.com',
            'buyer_phone' => '+33123456789',

            'booking_type' => null,
            'booking_id' => null,
            'booking_title' => null,
            'booking_reference' => null,
            'booking_start_date' => null,
            'booking_end_date' => null,
            'booking_is_full_days' => null,

            'degressive_rate' => null,
            'daily_total' => null,

            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => true,
            'has_reporting' => true,
            'is_manually_delivered' => false,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_reported' => false,
            'is_prepayment' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'is_overdue' => false,
            'is_vat_due_on_invoice' => true,

            'parent_estimate_id' => null,
            'parent_invoice_id' => null,

            // - Remise.
            'total_without_global_discount' => '800.00',
            'global_discount_rate' => '10.0000',
            'global_discount_breakdown' => [
                [
                    'base' => '1000.00',
                    'value' => '100.00',
                    'total' => '900.00',
                    'tax' => [
                        'type' => TaxRegime::EXEMPTED->value,
                        'reason' => [VatExemptionCodeFr::VATEX_FR_FRANCHISE->value],
                    ],
                ],
            ],
            'total_global_discount' => '100.00',

            // - Totaux.
            'total_without_taxes' => '700.00',
            'global_tax_regime' => TaxRegime::EXEMPTED->value,
            'global_tax_exemption_code' => VatExemptionCodeFr::VATEX_FR_FRANCHISE->value,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => [
                'service' => ['base' => '700.00', 'total' => '0.00'],
                'goods' => ['base' => '0.00', 'total' => '0.00'],
            ],
            'total_taxes' => null,
            'total_with_taxes' => '700.00',

            'total_replacement' => null,
            'special_mentions' => null,
            'currency' => 'EUR',
            'lang' => 'en',
            'author_id' => 1,
            'metadata' => [],
            'created_at' => '2026-09-15 12:00:00',
            'updated_at' => '2026-09-15 12:00:00',
            'deleted_at' => null,
        ];
        $this->assertSameCanonicalize($expected, $invoice->toArray());

        // - Avec une facture facturée en standard...
        static::setCustomConfig([
            'invoices.transmissionMode' => InvoiceTransmissionMode::MANUAL->value,
        ]);
        Str::createUuidsUsingSequence([
            '00000009-0000-4000-8000-000000000001',
            '00000009-0000-4000-8000-000000000002',
            '00000009-0000-4000-8000-000000000003',
        ]);
        $invoice = (static function () {
            // - Une facture standard d'un total de 840€ TTC.
            $draft = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '10',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000001',
                            'is_service' => true,
                            'description' => 'Prestation',
                            'quantity' => 1,
                            'unit_price' => '1000.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => 1,
                        ],
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000002',
                            'is_service' => true,
                            'description' => "Reprise d'acompte",
                            'quantity' => 1,
                            'unit_price' => '-200.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => 1,
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            return $draft->finalize();
        })();
        Str::createUuidsNormally();
        $expected = [
            'id' => 12,
            'format' => BillingFormat::V4->value,
            'uuid' => '00000009-0000-4000-8000-000000000003',
            'number' => '2026-00006',
            'order_number' => null,
            'date' => '2026-09-15 12:00:00',
            'due_date' => null,
            'due_delay' => 15,
            'status' => InvoiceStatus::PENDING->value,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/12/pdf',
                'ubl' => 'http://loxya.test/invoices/12/ubl',
            ],

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
            'seller_routing_identifier' => '0225:543210080_54321008020145',
            'seller_legal_type' => 'FR.SARL',
            'seller_share_capital' => '1000.00',
            'seller_activity_code' => '7729Z',
            'seller_trade_registry_city' => 'TestGrandeVille',
            'seller_street' => '5 rue des tests',
            'seller_additional_street' => null,
            'seller_postal_code' => '05555',
            'seller_administrative_area' => null,
            'seller_locality' => 'Testville',
            'seller_country' => 'FR',
            'seller_email' => 'contact@testing-corp.dev',
            'seller_phone' => '+33123456789',

            'buyer_id' => 1,
            'buyer_type' => 'company',
            'buyer_reference' => '0001',
            'buyer_legal_name' => 'Testing, Inc',
            'buyer_is_public_entity' => false,
            'buyer_is_association' => false,
            'buyer_is_unregistered' => false,
            'buyer_association_identifier' => null,
            'buyer_registration_id' => '12345678900001',
            'buyer_vat_number' => 'FR32123456789',
            'buyer_routing_identifier' => '0225:123456789_LOCATION',
            'buyer_service_code' => null,
            'buyer_first_name' => 'Jean',
            'buyer_last_name' => 'Fountain',
            'buyer_street' => '10 avenue de la gare',
            'buyer_additional_street' => 'Bâtiment D',
            'buyer_postal_code' => '74000',
            'buyer_administrative_area' => null,
            'buyer_locality' => 'Annecy',
            'buyer_country' => 'FR',
            'buyer_email' => 'tester@loxya.com',
            'buyer_phone' => '+33123456789',

            'booking_type' => null,
            'booking_id' => null,
            'booking_title' => null,
            'booking_reference' => null,
            'booking_start_date' => null,
            'booking_end_date' => null,
            'booking_is_full_days' => null,

            'degressive_rate' => null,
            'daily_total' => null,

            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => true,
            'has_reporting' => true,
            'is_manually_delivered' => false,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_reported' => false,
            'is_prepayment' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'is_overdue' => false,
            'is_vat_due_on_invoice' => true,

            'parent_estimate_id' => null,
            'parent_invoice_id' => null,

            // - Remise.
            'total_without_global_discount' => '800.00',
            'global_discount_rate' => '10.0000',
            'global_discount_breakdown' => [
                [
                    'base' => '1000.00',
                    'value' => '100.00',
                    'total' => '900.00',
                    'tax' => [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                    ],
                ],
            ],
            'total_global_discount' => '100.00',

            // - Totaux.
            'total_without_taxes' => '700.00',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'base' => '700.00',
                    'breakdown' => [
                        'service' => ['base' => '700.00', 'total' => '140.00'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'value' => '20.000',
                    'total' => '140.00',
                ],
            ],
            'total_with_taxes' => '840.00',

            'total_replacement' => null,
            'special_mentions' => null,
            'currency' => 'EUR',
            'lang' => 'en',
            'author_id' => 1,
            'metadata' => [],
            'created_at' => '2026-09-15 12:00:00',
            'updated_at' => '2026-09-15 12:00:00',
            'deleted_at' => null,
        ];
        $this->assertSameCanonicalize($expected, $invoice->toArray());

        // - ... puis en exonérée.
        Str::createUuidsUsingSequence([
            '00000010-0000-4000-8000-000000000001',
            '00000010-0000-4000-8000-000000000002',
            '00000010-0000-4000-8000-000000000003',
        ]);
        $invoice = (static function () {
            // - Une facture exonérée d'un total de 700€ TTC.
            $draft = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '10',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000001',
                            'is_service' => true,
                            'description' => 'Prestation',
                            'quantity' => 1,
                            'unit_price' => '1000.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::EXEMPTED->value,
                            'tax_exemption_code' => VatExemptionCodeEu::VATEX_EU_79_C->value,
                            'tax_id' => null,
                        ],
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000002',
                            'is_service' => true,
                            'description' => "Reprise d'acompte",
                            'quantity' => 1,
                            'unit_price' => '-200.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::EXEMPTED->value,
                            'tax_exemption_code' => VatExemptionCodeEu::VATEX_EU_79_C->value,
                            'tax_id' => null,
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            return $draft->finalize();
        })();
        Str::createUuidsNormally();
        $expected = [
            'id' => 13,
            'format' => BillingFormat::V4->value,
            'uuid' => '00000010-0000-4000-8000-000000000003',
            'number' => '2026-00007',
            'order_number' => null,
            'date' => '2026-09-15 12:00:00',
            'due_date' => null,
            'due_delay' => 15,
            'status' => InvoiceStatus::PENDING->value,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/13/pdf',
                'ubl' => 'http://loxya.test/invoices/13/ubl',
            ],

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
            'seller_routing_identifier' => '0225:543210080_54321008020145',
            'seller_legal_type' => 'FR.SARL',
            'seller_share_capital' => '1000.00',
            'seller_activity_code' => '7729Z',
            'seller_trade_registry_city' => 'TestGrandeVille',
            'seller_street' => '5 rue des tests',
            'seller_additional_street' => null,
            'seller_postal_code' => '05555',
            'seller_administrative_area' => null,
            'seller_locality' => 'Testville',
            'seller_country' => 'FR',
            'seller_email' => 'contact@testing-corp.dev',
            'seller_phone' => '+33123456789',

            'buyer_id' => 1,
            'buyer_type' => 'company',
            'buyer_reference' => '0001',
            'buyer_legal_name' => 'Testing, Inc',
            'buyer_is_public_entity' => false,
            'buyer_is_association' => false,
            'buyer_is_unregistered' => false,
            'buyer_association_identifier' => null,
            'buyer_registration_id' => '12345678900001',
            'buyer_vat_number' => 'FR32123456789',
            'buyer_routing_identifier' => '0225:123456789_LOCATION',
            'buyer_service_code' => null,
            'buyer_first_name' => 'Jean',
            'buyer_last_name' => 'Fountain',
            'buyer_street' => '10 avenue de la gare',
            'buyer_additional_street' => 'Bâtiment D',
            'buyer_postal_code' => '74000',
            'buyer_administrative_area' => null,
            'buyer_locality' => 'Annecy',
            'buyer_country' => 'FR',
            'buyer_email' => 'tester@loxya.com',
            'buyer_phone' => '+33123456789',

            'booking_type' => null,
            'booking_id' => null,
            'booking_title' => null,
            'booking_reference' => null,
            'booking_start_date' => null,
            'booking_end_date' => null,
            'booking_is_full_days' => null,

            'degressive_rate' => null,
            'daily_total' => null,

            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => true,
            'has_reporting' => true,
            'is_manually_delivered' => false,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_reported' => false,
            'is_prepayment' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'is_overdue' => false,
            'is_vat_due_on_invoice' => true,

            'parent_estimate_id' => null,
            'parent_invoice_id' => null,

            // - Remise.
            'total_without_global_discount' => '800.00',
            'global_discount_rate' => '10.0000',
            'global_discount_breakdown' => [
                [
                    'base' => '1000.00',
                    'value' => '100.00',
                    'total' => '900.00',
                    'tax' => [
                        'type' => TaxRegime::EXEMPTED->value,
                        'reason' => [VatExemptionCodeEu::VATEX_EU_79_C->value],
                    ],
                ],
            ],
            'total_global_discount' => '100.00',

            // - Totaux.
            'total_without_taxes' => '700.00',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::EXEMPTED->value,
                    'reason' => [VatExemptionCodeEu::VATEX_EU_79_C->value],
                    'base' => '700.00',
                    'breakdown' => [
                        'service' => ['base' => '700.00', 'total' => '0.00'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                ],
            ],
            'total_with_taxes' => '700.00',

            'total_replacement' => null,
            'special_mentions' => null,
            'currency' => 'EUR',
            'lang' => 'en',
            'author_id' => 1,
            'metadata' => [],
            'created_at' => '2026-09-15 12:00:00',
            'updated_at' => '2026-09-15 12:00:00',
            'deleted_at' => null,
        ];
        $this->assertSameCanonicalize($expected, $invoice->toArray());

        // - Sans base remisable (que des lignes négatives), le taux de remise globale est ramené à 0.
        static::setCustomConfig([
            'invoices.transmissionMode' => InvoiceTransmissionMode::MANUAL->value,
        ]);
        $uuid = Str::freezeUuids();
        $invoice = (static function () {
            // - Une facture d'un total de -200€ TTC.
            $draft = Invoice::createFromScratch(
                Beneficiary::findOrFail(1),
                [
                    'global_discount_rate' => '10',
                    'lines' => [
                        [
                            'uuid' => '00000000-0000-4000-8000-000000000001',
                            'is_service' => true,
                            'description' => "Reprise d'acompte",
                            'quantity' => 1,
                            'unit_price' => '-200.00',
                            'discount_rate' => '0',
                            'tax_regime' => TaxRegime::STANDARD->value,
                            'tax_exemption_code' => null,
                            'tax_id' => 1,
                        ],
                    ],
                ],
                User::findOrFail(1),
            );
            return $draft->finalize();
        })();
        Str::createUuidsNormally();
        $expected = [
            'id' => 14,
            'format' => BillingFormat::V4->value,
            'uuid' => $uuid,
            'number' => '2026-00008',
            'order_number' => null,
            'date' => '2026-09-15 12:00:00',
            'due_date' => null,
            'due_delay' => 15,
            'status' => InvoiceStatus::PENDING->value,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/14/pdf',
                'ubl' => 'http://loxya.test/invoices/14/ubl',
            ],

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
            'seller_routing_identifier' => '0225:543210080_54321008020145',
            'seller_legal_type' => 'FR.SARL',
            'seller_share_capital' => '1000.00',
            'seller_activity_code' => '7729Z',
            'seller_trade_registry_city' => 'TestGrandeVille',
            'seller_street' => '5 rue des tests',
            'seller_additional_street' => null,
            'seller_postal_code' => '05555',
            'seller_administrative_area' => null,
            'seller_locality' => 'Testville',
            'seller_country' => 'FR',
            'seller_email' => 'contact@testing-corp.dev',
            'seller_phone' => '+33123456789',

            'buyer_id' => 1,
            'buyer_type' => 'company',
            'buyer_reference' => '0001',
            'buyer_legal_name' => 'Testing, Inc',
            'buyer_is_public_entity' => false,
            'buyer_is_association' => false,
            'buyer_is_unregistered' => false,
            'buyer_association_identifier' => null,
            'buyer_registration_id' => '12345678900001',
            'buyer_vat_number' => 'FR32123456789',
            'buyer_routing_identifier' => '0225:123456789_LOCATION',
            'buyer_service_code' => null,
            'buyer_first_name' => 'Jean',
            'buyer_last_name' => 'Fountain',
            'buyer_street' => '10 avenue de la gare',
            'buyer_additional_street' => 'Bâtiment D',
            'buyer_postal_code' => '74000',
            'buyer_administrative_area' => null,
            'buyer_locality' => 'Annecy',
            'buyer_country' => 'FR',
            'buyer_email' => 'tester@loxya.com',
            'buyer_phone' => '+33123456789',

            'booking_type' => null,
            'booking_id' => null,
            'booking_title' => null,
            'booking_reference' => null,
            'booking_start_date' => null,
            'booking_end_date' => null,
            'booking_is_full_days' => null,

            'degressive_rate' => null,
            'daily_total' => null,

            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => true,
            'has_reporting' => true,
            'is_manually_delivered' => false,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_reported' => false,
            'is_prepayment' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'is_overdue' => false,
            'is_vat_due_on_invoice' => true,

            'parent_estimate_id' => null,
            'parent_invoice_id' => null,

            // - Remise.
            'total_without_global_discount' => '-200.00',
            'global_discount_rate' => '0.0000',
            'global_discount_breakdown' => [],
            'total_global_discount' => '0.00',

            // - Totaux.
            'total_without_taxes' => '-200.00',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'base' => '-200.00',
                    'breakdown' => [
                        'service' => ['base' => '-200.00', 'total' => '-40.00'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'value' => '20.000',
                    'total' => '-40.00',
                ],
            ],
            'total_with_taxes' => '-240.00',

            'total_replacement' => null,
            'special_mentions' => null,
            'currency' => 'EUR',
            'lang' => 'en',
            'author_id' => 1,
            'metadata' => [],
            'created_at' => '2026-09-15 12:00:00',
            'updated_at' => '2026-09-15 12:00:00',
            'deleted_at' => null,
        ];
        $this->assertSameCanonicalize($expected, $invoice->toArray());
    }

    public function testGetNextNumber(): void
    {
        $result = Invoice::getNextNumber(2099);
        $this->assertEquals('2099-00001', $result);

        $result = Invoice::getNextNumber(2020);
        $this->assertEquals('2020-00004', $result);
    }
}
