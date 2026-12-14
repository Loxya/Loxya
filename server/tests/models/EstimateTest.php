<?php
declare(strict_types=1);

namespace Loxya\Tests;

use Carbon\Carbon;
use Loxya\Models\Beneficiary;
use Loxya\Models\Enums\BillingFormat;
use Loxya\Models\Enums\EstimateStatus;
use Loxya\Models\Enums\LegalEntityType;
use Loxya\Models\Estimate;
use Loxya\Models\Event;
use Loxya\Models\Setting;
use Loxya\Models\User;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeEu;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeFr;
use Loxya\Support\Math\Decimal;
use Loxya\Support\Pdf\Pdf;
use Loxya\Support\Period;
use Loxya\Support\Str;

final class EstimateTest extends TestCase
{
    public function testValidation(): void
    {
        $estimate = tap(new Estimate(), static function (Estimate $estimate) {
            $estimate->status = EstimateStatus::PENDING->value;
            $estimate->fill([
                'date' => '',
                'booking_start_date' => null,
                'booking_end_date' => null,
                'global_tax_regime' => TaxRegime::EXEMPTED->value,
                'global_tax_exemption_reason' => 'Exempté.',
                'global_tax_breakdown' => null,
                'total_without_taxes' => '1000000000000.00',
                'total_replacement' => '-20.00',
                'currency' => 'a',
            ]);
            $estimate->booking()->associate(Event::findOrFail(1));
            $estimate->buyer()->associate(Beneficiary::findOrFail(1));
        });
        $expectedErrors = [
            'number' => 'Ce champ est obligatoire.',
            'date' => "Ce champ est obligatoire.",
            'due_date' => "Une date d'échéance ou un délai de paiement est requis.",
            'seller_legal_name' => 'Ce champ est obligatoire.',
            'seller_country' => 'Ce champ est obligatoire.',
            'buyer_type' => 'La valeur est invalide.',
            'buyer_country' => 'Ce champ est obligatoire.',
            'total_replacement' => "Ce champ est invalide.",
            'currency' => 'Ce champ est invalide.',
            'booking_start_date' => "Ce champ est obligatoire.",
            'booking_end_date' => "Ce champ est obligatoire.",
            'booking_is_full_days' => "Ce champ doit être un booléen.",
            'is_vat_due_on_invoice' => 'Ce champ doit être un booléen.',
            'total_without_global_discount' => "Ce champ doit contenir un chiffre à virgule.",
            'global_discount_rate' => "Ce champ doit contenir un chiffre à virgule.",
            'total_global_discount' => "Ce champ doit contenir un chiffre à virgule.",
            'total_without_taxes' => "Ce champ est invalide.",
            'global_tax_breakdown' => "Ce champ est invalide.",
            'total_with_taxes' => "Ce champ doit contenir un chiffre à virgule.",
        ];
        $this->assertFalse($estimate->isValid());
        $this->assertSameCanonicalize($expectedErrors, $estimate->validationErrors());

        // - Test de validation de la date d'échéance
        $estimate = tap(new Estimate(), static function (Estimate $estimate) {
            $estimate->status = EstimateStatus::PENDING->value;
            $estimate->fill([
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
                'is_vat_due_on_invoice' => false,
                'total_without_global_discount' => '1750.00',
                'global_discount_rate' => '100.00',
                'global_discount_breakdown' => [
                    [
                        'base' => '1750.00',
                        'value' => '1750.00',
                        'total' => '0.00',
                        'tax' => [
                            'type' => TaxRegime::EXEMPTED->value,
                            'reason' => [],
                        ],
                    ],
                ],
                'total_global_discount' => '1750.00',
                'total_without_taxes' => '0.00',
                'global_tax_regime' => TaxRegime::EXEMPTED->value,
                'global_tax_exemption_reason' => 'Exempté.',
                'global_tax_breakdown' => [
                    'service' => ['base' => '0.00', 'total' => '0.00'],
                    'goods' => ['base' => '0.00', 'total' => '0.00'],
                ],
                'total_taxes' => null,
                'total_with_taxes' => '0.00',
                'currency' => 'EUR',
                'lang' => 'fr',
                'total_replacement' => '2000.00',
            ]);
            $estimate->booking()->associate(Event::findOrFail(1));
            $estimate->buyer()->associate(Beneficiary::findOrFail(1));
        });
        $expectedErrors = [
            'number' => 'Ce champ est obligatoire.',
            'due_date' => "La date d'échéance doit être postérieure à la date du devis.",
        ];
        $this->assertFalse($estimate->isValid());
        $this->assertSameCanonicalize($expectedErrors, $estimate->validationErrors());

        // - Test de validation du taux de remise.
        $estimate = tap(new Estimate(), static function (Estimate $estimate) {
            $estimate->status = EstimateStatus::PENDING->value;
            $estimate->fill([
                'number' => 'D-2024-00001',
                'date' => '2024-01-19 16:00:00',
                'due_date' => '2024-01-19',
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
                'is_vat_due_on_invoice' => true,
                'total_without_global_discount' => '1750.00',
                'global_discount_rate' => '100.00',
                'global_discount_breakdown' => [
                    [
                        'base' => '1750.00',
                        'value' => '1750.00',
                        'total' => '0.00',
                        'tax' => [
                            'type' => TaxRegime::EXEMPTED->value,
                            'reason' => [],
                        ],
                    ],
                ],
                'total_global_discount' => '1750.00',
                'total_without_taxes' => '0.00',
                'global_tax_regime' => TaxRegime::EXEMPTED->value,
                'global_tax_exemption_reason' => 'Exempté.',
                'global_tax_breakdown' => [
                    'service' => ['base' => '0.00', 'total' => '0.00'],
                    'goods' => ['base' => '0.00', 'total' => '0.00'],
                ],
                'total_taxes' => null,
                'total_with_taxes' => '0.00',
                'currency' => 'EUR',
                'lang' => 'fr',
                'total_replacement' => '2000.00',
            ]);
            $estimate->booking()->associate(Event::findOrFail(1));
            $estimate->buyer()->associate(Beneficiary::findOrFail(1));
        });
        $this->assertTrue($estimate->isValid());
    }

    public function testStatusAttribute(): void
    {
        $estimate = Estimate::findOrFail(2);

        static::setNow(Carbon::create(2022, 06, 19));

        // - Si on est avant la date d'échéance du devis, son statut n'est pas "expiré".
        $this->assertNotSame($estimate->status, EstimateStatus::EXPIRED->value);

        static::setNow(Carbon::create(2022, 06, 21));

        // - Si on est a dépassé la date d'échéance du devis, son statut est "expiré".
        $this->assertSame($estimate->status, EstimateStatus::EXPIRED->value);
    }

    public function testCreateFromEvent(): void
    {
        static::setNow(Carbon::create(2022, 10, 22, 18, 42, 36));

        // - Avec un événement au jour entier.
        $event = tap(Event::findOrFail(2), static function ($event) {
            $event->global_discount_rate = Decimal::of('1.3923');
        });
        Str::createUuidsUsingSequence([
            '00000001-0000-4000-8000-000000000001',
            '00000001-0000-4000-8000-000000000002',
            '00000001-0000-4000-8000-000000000003',
        ]);
        $result = Estimate::createFromBooking($event, User::findOrFail(1));
        Str::createUuidsNormally();
        $expected = [
            'id' => 6,
            'format' => BillingFormat::current()->value,
            'uuid' => '00000001-0000-4000-8000-000000000001',
            'number' => null,
            'date' => null,
            'due_date' => null,
            'due_delay' => 15,
            'status' => EstimateStatus::DRAFT->value,
            'url' => 'http://loxya.test/estimates/6/pdf',

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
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
            'buyer_registration_id' => null,
            'buyer_association_identifier' => null,
            'buyer_vat_number' => null,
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

            'is_vat_due_on_invoice' => true,
            'will_report_invoice' => false,
            'has_final_invoice' => false,
            'degressive_rate' => null,
            'daily_total' => null,

            'materials' => [
                [
                    'id' => 7,
                    'estimate_id' => 6,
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
                    'estimate_id' => 6,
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
                    'id' => 6,
                    'uuid' => '00000001-0000-4000-8000-000000000002',
                    'estimate_id' => 6,
                    'is_service' => true,
                    'description' => "Services additionnels",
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
                    'id' => 7,
                    'uuid' => '00000001-0000-4000-8000-000000000003',
                    'estimate_id' => 6,
                    'is_service' => false,
                    'description' => "Achat pile",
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
                    'breakdown' => [
                        'service' => ['base' => '1854.15', 'total' => '370.83'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'value' => '20.000',
                    'total' => '370.83',
                ],
                [
                    'type' => TaxRegime::STANDARD->value,
                    'base' => '305.68',
                    'breakdown' => [
                        'service' => ['base' => '305.68', 'total' => '16.81'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'value' => '5.500',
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
            'created_at' => '2022-10-22 18:42:36',
            'updated_at' => '2022-10-22 18:42:36',
            'deleted_at' => null,
        ];

        $result = $result->append(['materials', 'extras'])->toArray();
        $this->assertSameCanonicalize($expected, $result);

        // - On active une exemption globale.
        static::setCustomConfig([
            'organization.isVatExempted' => true,
            'organization.vatExemptionCode' => VatExemptionCodeFr::VATEX_FR_FRANCHISE,
        ]);

        // - Avec un événement à l'heure près.
        $secondUuid = Str::freezeUuids();
        $result = Estimate::createFromBooking(Event::findOrFail(1), User::findOrFail(2), [
            'due_date' => '2022-10-30',
            'lang' => 'en',
            'special_mentions' => "Should be paid before 2022/30/10",
        ]);
        Str::createUuidsNormally();
        $expected = [
            'id' => 7,
            'format' => BillingFormat::current()->value,
            'uuid' => $secondUuid,
            'number' => null,
            'status' => EstimateStatus::DRAFT->value,
            'url' => 'http://loxya.test/estimates/7/pdf',
            'date' => null,
            'due_date' => '2022-10-30',
            'due_delay' => null,

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => null,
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
            'buyer_registration_id' => '12345678900001',
            'buyer_association_identifier' => null,
            'buyer_vat_number' => 'FR32123456789',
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

            'is_vat_due_on_invoice' => true,
            'will_report_invoice' => false,
            'has_final_invoice' => false,
            'degressive_rate' => null,
            'daily_total' => null,
            'materials' => [
                [
                    'id' => 9,
                    'estimate_id' => 7,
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
                    'tax_regime' => null,
                    'tax_exemption_code' => null,
                    'tax_id' => null,
                    'taxes' => null,
                    'unit_replacement_price' => '19000.00',
                    'total_replacement_price' => '19000.00',
                    'is_hidden_on_bill' => false,
                ],
                [
                    'id' => 10,
                    'estimate_id' => 7,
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
                    'tax_regime' => null,
                    'tax_exemption_code' => null,
                    'tax_id' => null,
                    'taxes' => null,
                    'unit_replacement_price' => '349.90',
                    'total_replacement_price' => '349.90',
                    'is_hidden_on_bill' => false,
                ],
                [
                    'id' => 11,
                    'estimate_id' => 7,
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
                    'tax_regime' => null,
                    'tax_exemption_code' => null,
                    'tax_id' => null,
                    'taxes' => null,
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
                        'type' => TaxRegime::EXEMPTED->value,
                        'reason' => [VatExemptionCodeFr::VATEX_FR_FRANCHISE->value],
                    ],
                ],
            ],
            'total_global_discount' => '42.25',

            // - Totaux.
            'total_without_taxes' => '380.29',
            'global_tax_regime' => TaxRegime::EXEMPTED->value,
            'global_tax_exemption_code' => VatExemptionCodeFr::VATEX_FR_FRANCHISE->value,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => [
                'service' => ['base' => '380.29', 'total' => '0.00'],
                'goods' => ['base' => '0.00', 'total' => '0.00'],
            ],
            'total_taxes' => null,
            'total_with_taxes' => '380.29',

            'total_replacement' => '19408.90',
            'special_mentions' => "Should be paid before 2022/30/10",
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
            'created_at' => '2022-10-22 18:42:36',
            'updated_at' => '2022-10-22 18:42:36',
            'deleted_at' => null,
        ];
        $result = $result->append(['materials', 'extras'])->toArray();
        $this->assertSameCanonicalize($expected, $result);
    }

    public function testToPdf(): void
    {
        static::setNow(Carbon::create(2022, 10, 22, 18, 42, 36));

        // - Test avec un ancien devis (format legacy).
        $result = Estimate::findOrFail(2)->toPdf();
        $this->assertInstanceOf(Pdf::class, $result);

        // - Test simple.
        $result = Estimate::findOrFail(1)->toPdf();
        $this->assertInstanceOf(Pdf::class, $result);
        $this->assertSame('Estimate-Testing-Corp-D-2021-00001-Testing-Inc.pdf', $result->getName());
        $this->assertMatchesPdfSnapshot($result);

        // - Un événement à l'heure près.
        $estimate = Estimate::createFromBooking(Event::findOrFail(1), User::findOrFail(2))->finalize();
        $result = $estimate->toPdf();
        $this->assertInstanceOf(Pdf::class, $result);
        $this->assertMatchesPdfSnapshot($result);

        // - Avec des paramètres d'affichage différents.
        Setting::bulkEdit([
            'estimates.showTotalReplacementPrice' => true,
            'estimates.showTotalisableProperties' => true,
            'estimates.showDescriptions' => true,
            'estimates.showReplacementPrices' => false,
            'estimates.specialMentions' => 'Un texte personnalisé modifié.',
        ]);

        $estimate = Estimate::createFromBooking(Event::findOrFail(1), User::findOrFail(2))->finalize();
        $result = $estimate->toPdf();
        $this->assertInstanceOf(Pdf::class, $result);
        $this->assertMatchesPdfSnapshot($result);

        // - Un brouillon.
        $estimate = Estimate::createFromBooking(Event::findOrFail(1), User::findOrFail(2));
        $this->assertTrue($estimate->is_draft);
        $result = $estimate->toPdf();
        $this->assertInstanceOf(Pdf::class, $result);
        $this->assertMatchesPdfSnapshot($result);
    }

    public function testCreateFromScratch(): void
    {
        static::setNow(Carbon::create(2026, 9, 15, 12, 0, 0));

        // - Avec un mono-régime exonéré, avec déduction et remise globale.
        Str::createUuidsUsingSequence([
            '00000003-0000-4000-8000-000000000001',
            '00000003-0000-4000-8000-000000000002',
            '00000003-0000-4000-8000-000000000003',
        ]);
        $estimate = (static function () {
            // - Un devis d'un total de 700€ TTC.
            $draft = Estimate::createFromScratch(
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
            'id' => 6,
            'format' => BillingFormat::V4->value,
            'uuid' => '00000003-0000-4000-8000-000000000003',
            'number' => 'D-2026-00004',
            'date' => '2026-09-15 12:00:00',
            'due_date' => null,
            'due_delay' => 15,
            'status' => EstimateStatus::PENDING->value,
            'url' => 'http://loxya.test/estimates/6/pdf',

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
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
            'buyer_registration_id' => '12345678900001',
            'buyer_association_identifier' => null,
            'buyer_vat_number' => 'FR32123456789',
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

            'is_vat_due_on_invoice' => true,
            'will_report_invoice' => true,
            'has_final_invoice' => false,
            'degressive_rate' => null,
            'daily_total' => null,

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
        $this->assertSameCanonicalize($expected, $estimate->toArray());

        // - Avec un groupe de taxe...
        static::setCustomConfig([
            'currency' => 'CAD',
            'organization.country' => 'CA',
            'organization.administrativeArea' => 'QC',
            'organization.postalCode' => 'H2X 1Y4',
            'organization.legalType' => null,
        ]);
        $uuid = Str::freezeUuids();
        $estimate = Estimate::createFromScratch(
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
        Str::createUuidsNormally();
        $expected = [
            'id' => 7,
            'format' => BillingFormat::V4->value,
            'uuid' => $uuid,
            'number' => null,
            'date' => null,
            'due_date' => null,
            'due_delay' => 15,
            'status' => EstimateStatus::DRAFT->value,
            'url' => 'http://loxya.test/estimates/7/pdf',

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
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
            'buyer_registration_id' => '12345678900001',
            'buyer_association_identifier' => null,
            'buyer_vat_number' => 'FR32123456789',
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

            'is_vat_due_on_invoice' => true,
            'will_report_invoice' => false,
            'has_final_invoice' => false,
            'degressive_rate' => null,
            'daily_total' => null,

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
        $this->assertSameCanonicalize($expected, $estimate->toArray());

        // - Avec une remise globale et un groupe de taxe.
        $uuid = Str::freezeUuids();
        $estimate = Estimate::createFromScratch(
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
        Str::createUuidsNormally();
        $expected = [
            'id' => 8,
            'format' => BillingFormat::V4->value,
            'uuid' => $uuid,
            'number' => null,
            'date' => null,
            'due_date' => null,
            'due_delay' => 15,
            'status' => EstimateStatus::DRAFT->value,
            'url' => 'http://loxya.test/estimates/8/pdf',

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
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
            'buyer_registration_id' => '12345678900001',
            'buyer_association_identifier' => null,
            'buyer_vat_number' => 'FR32123456789',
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

            'is_vat_due_on_invoice' => true,
            'has_final_invoice' => false,
            'will_report_invoice' => false,
            'degressive_rate' => null,
            'daily_total' => null,

            // - Remise.
            'total_without_global_discount' => '47.03',
            'global_discount_rate' => '10.0000',
            'global_discount_breakdown' => [
                [
                    'base' => '47.03',
                    'value' => '4.70',
                    'total' => '42.33',
                    'tax' => [
                        [
                            'type' => TaxRegime::STANDARD->value,
                            'name' => 'TPS',
                            'value' => '5.000',
                        ],
                        [
                            'type' => TaxRegime::STANDARD->value,
                            'name' => 'TVQ',
                            'value' => '9.975',
                        ],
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
        $this->assertSameCanonicalize($expected, $estimate->toArray());

        // - Avec un ensemble de taxes mixtes (prestation TPS+TVQ, vente TPS seule).
        Str::createUuidsUsingSequence([
            '00000006-0000-4000-8000-000000000001',
            '00000006-0000-4000-8000-000000000002',
            '00000006-0000-4000-8000-000000000003',
        ]);
        $estimate = Estimate::createFromScratch(
            Beneficiary::findOrFail(1),
            [
                'global_discount_rate' => '0',
                'lines' => [
                    [
                        'uuid' => '00000000-0000-4000-8000-000000000001',
                        'is_service' => true,
                        'description' => 'Prestation',
                        'quantity' => 1,
                        'unit_price' => '100.00',
                        'discount_rate' => '0',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => null,
                        'taxes' => [
                            ['name' => 'TPS', 'value' => '5'],
                            ['name' => 'TVQ', 'value' => '9.975'],
                        ],
                    ],
                    [
                        'uuid' => '00000000-0000-4000-8000-000000000002',
                        'is_service' => false,
                        'description' => 'Vente (TPS uniquement)',
                        'quantity' => 1,
                        'unit_price' => '40.00',
                        'discount_rate' => '0',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => null,
                        'taxes' => [
                            ['name' => 'TPS', 'value' => '5'],
                        ],
                    ],
                ],
            ],
            User::findOrFail(1),
        );
        Str::createUuidsNormally();
        $expected = [
            'id' => 9,
            'format' => BillingFormat::V4->value,
            'uuid' => '00000006-0000-4000-8000-000000000003',
            'number' => null,
            'date' => null,
            'due_date' => null,
            'due_delay' => 15,
            'status' => EstimateStatus::DRAFT->value,
            'url' => 'http://loxya.test/estimates/9/pdf',

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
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
            'buyer_registration_id' => '12345678900001',
            'buyer_association_identifier' => null,
            'buyer_vat_number' => 'FR32123456789',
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

            'is_vat_due_on_invoice' => true,
            'will_report_invoice' => false,
            'has_final_invoice' => false,
            'degressive_rate' => null,
            'daily_total' => null,

            // - Remise.
            'total_without_global_discount' => '140.00',
            'global_discount_rate' => '0.0000',
            'global_discount_breakdown' => [],
            'total_global_discount' => '0.00',

            // - Totaux.
            'total_without_taxes' => '140.00',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'name' => 'TPS',
                    'base' => '140.00',
                    'breakdown' => [
                        'service' => ['base' => '100.00', 'total' => '5.00'],
                        'goods' => ['base' => '40.00', 'total' => '2.00'],
                    ],
                    'value' => '5.000',
                    'total' => '7.00',
                ],
                [
                    'type' => TaxRegime::STANDARD->value,
                    'name' => 'TVQ',
                    'base' => '100.00',
                    'breakdown' => [
                        'service' => ['base' => '100.00', 'total' => '9.98'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'value' => '9.975',
                    'total' => '9.98',
                ],
            ],
            'total_with_taxes' => '156.98',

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
        $this->assertSameCanonicalize($expected, $estimate->toArray());

        // - Sans base remisable (que des lignes négatives), le taux de remise globale est ramené à 0.
        static::setCustomConfig();
        $uuid = Str::freezeUuids();
        $estimate = Estimate::createFromScratch(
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
        Str::createUuidsNormally();
        $expected = [
            'id' => 10,
            'format' => BillingFormat::V4->value,
            'uuid' => $uuid,
            'number' => null,
            'date' => null,
            'due_date' => null,
            'due_delay' => 15,
            'status' => EstimateStatus::DRAFT->value,
            'url' => 'http://loxya.test/estimates/10/pdf',

            'seller_legal_name' => 'Testing corp.',
            'seller_registration_id' => '54321008020145',
            'seller_vat_number' => 'FR85543210080',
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
            'buyer_registration_id' => '12345678900001',
            'buyer_association_identifier' => null,
            'buyer_vat_number' => 'FR32123456789',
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

            'is_vat_due_on_invoice' => true,
            'will_report_invoice' => true,
            'has_final_invoice' => false,
            'degressive_rate' => null,
            'daily_total' => null,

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
        $this->assertSameCanonicalize($expected, $estimate->toArray());
    }
}
