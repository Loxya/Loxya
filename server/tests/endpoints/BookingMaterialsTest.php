<?php
declare(strict_types=1);

namespace Loxya\Tests;

use Carbon\Carbon;
use Fig\Http\Message\StatusCodeInterface as StatusCode;
use Loxya\Models\Enums\Group;
use Loxya\Models\EventMaterial;
use Loxya\Models\Material;
use Loxya\Models\User;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeFr;

final class BookingMaterialsTest extends ApiTestCase
{
    public function testResynchronize(): void
    {
        //
        // - Événements
        //

        static::setNow(Carbon::create(2023, 5, 25, 12, 0, 0));

        // - Test avec un événement inexistant.
        $this->client->put('/api/bookings/event/999/materials/1/resynchronize', ['name']);
        $this->assertStatusCode(StatusCode::STATUS_NOT_FOUND);

        // - Test avec un matériel inexistant.
        $this->client->put('/api/bookings/event/7/materials/999/resynchronize', ['name']);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("Cannot resynchronize an inexistant or deleted material.");

        // - Test avec un matériel ne faisant pas partie de la liste de l'événement.
        $this->client->put('/api/bookings/event/7/materials/3/resynchronize', ['name']);
        $this->assertStatusCode(StatusCode::STATUS_NOT_FOUND);
        $this->assertApiErrorMessage("Booking does not contain the specified material.");

        // - Test avec un événement qui n'est pas modifiable.
        $this->client->put('/api/bookings/event/1/materials/1/resynchronize', ['name']);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("This booking is no longer editable.");

        // - Test avec une sélection de champs à resynchroniser vide.
        $this->client->put('/api/bookings/event/7/materials/6/resynchronize', []);
        $this->assertStatusCode(StatusCode::STATUS_BAD_REQUEST);
        $this->assertApiErrorMessage("The list of fields to be resynchronized is invalid.");

        $savedEventMaterial = [
            'id' => 6,
            'name' => "Behringer X Air XR18",
            'reference' => 'XR18',
            'category_id' => 1,
            'quantity' => 2,
            'unit_price' => '49.99',
            'degressive_rate' => '3.25',
            'unit_price_period' => '162.47',
            'total_without_discount' => '324.94',
            'discount_rate' => '0.0000',
            'total_discount' => '0.00',
            'total_without_taxes' => '324.94',
            'tax_regime' => 'S',
            'tax_exemption_code' => null,
            'tax_id' => 1,
            'taxes' => [
                ['value' => '20.000'],
            ],
            'unit_replacement_price' => '49.99',
            'total_replacement_price' => '99.98',
            'quantity_departed' => null,
            'quantity_returned' => 2,
            'quantity_returned_broken' => 1,
            'departure_comment' => null,
            'material' => array_replace_recursive(
                MaterialsTest::data(6, Material::SERIALIZE_WITH_CONTEXT),
                [
                    'degressive_rate' => '3.25',
                    'rental_price_period' => '162.47',
                    'available_quantity' => 0,
                    'uncertain_quantity' => 0,
                    'parks_quantity' => [
                        ['id' => 1, 'available' => 0, 'uncertain' => 0],
                    ],
                ],
            ),
        ];

        $changeEventMaterial = static function (bool $withTaxesExemption = false) {
            $eventMaterial = EventMaterial::find(14);
            $eventMaterial->name = "Changed name";
            $eventMaterial->reference = 'XR-188';
            $eventMaterial->unit_price = '52.00';
            $eventMaterial->degressive_rate = '2.5';

            if ($withTaxesExemption) {
                $eventMaterial->tax_regime = TaxRegime::EXEMPTED->value;
                $eventMaterial->tax_exemption_code = VatExemptionCodeFr::CUSTOM_FR_DROM->value;
                $eventMaterial->tax_id = null;
                $eventMaterial->taxes = null;
            } else {
                $eventMaterial->tax_regime = TaxRegime::STANDARD->value;
                $eventMaterial->tax_exemption_code = null;
                $eventMaterial->tax_id = 2;
                $eventMaterial->taxes = [
                    ['value' => '5.5'],
                ];
            }

            $eventMaterial->save();
        };

        // - Resynchronisation de tous les champs, sauf le nom.
        $changeEventMaterial();
        $this->client->put(
            '/api/bookings/event/7/materials/6/resynchronize',
            ['reference', 'unit_price', 'degressive_rate', 'taxes'],
        );
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponseData(array_replace($savedEventMaterial, [
            'name' => "Changed name",
        ]));

        // - Resynchronisation du nom uniquement.
        $changeEventMaterial();
        $this->client->put('/api/bookings/event/7/materials/6/resynchronize', ['name']);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponseData(array_replace($savedEventMaterial, [
            'reference' => 'XR-188',
            'unit_price' => '52.00',
            'degressive_rate' => '2.50',
            'unit_price_period' => '130.00',
            'total_without_discount' => '260.00',
            'total_without_taxes' => '260.00',
            'tax_regime' => TaxRegime::STANDARD->value,
            'tax_id' => 2,
            'taxes' => [
                ['value' => '5.500'],
            ],
        ]));

        // - Resynchronisation du nom uniquement (lors de la modification des taxes).
        $changeEventMaterial(withTaxesExemption: true);
        $this->client->put('/api/bookings/event/7/materials/6/resynchronize', ['name']);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponseData(array_replace($savedEventMaterial, [
            'reference' => 'XR-188',
            'unit_price' => '52.00',
            'degressive_rate' => '2.50',
            'unit_price_period' => '130.00',
            'total_without_discount' => '260.00',
            'total_without_taxes' => '260.00',
            'tax_regime' => TaxRegime::EXEMPTED->value,
            'tax_exemption_code' => VatExemptionCodeFr::CUSTOM_FR_DROM->value,
            'tax_id' => null,
            'taxes' => null,
        ]));

        // - Resynchronisation de tous les champs.
        $changeEventMaterial(withTaxesExemption: true);
        $this->client->put(
            '/api/bookings/event/7/materials/6/resynchronize',
            ['name', 'reference', 'unit_price', 'degressive_rate', 'taxes'],
        );
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponseData($savedEventMaterial);
    }

    public function testResynchronizeAsSchedulingGroup(): void
    {
        User::findOrFail(1)->update(['group' => Group::SCHEDULING]);

        // - Le groupe "scheduling" ne peut pas resynchroniser les données de facturation.
        $this->client->put('/api/bookings/event/7/materials/6/resynchronize', [
            'name',
            'reference',
            'unit_replacement_price',
            'degressive_rate',
            'unit_price',
            'taxes',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_BAD_REQUEST);

        // - Mais il peut resynchroniser les autres données.
        $this->client->put('/api/bookings/event/7/materials/6/resynchronize', [
            'name',
            'reference',
            'unit_replacement_price',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
    }
}
