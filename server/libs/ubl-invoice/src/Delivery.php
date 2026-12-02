<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Carbon\Carbon;
use DateTime;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\keyValue;

class Delivery implements XmlSerializable, XmlDeserializable
{
    private ?\DateTime $actualDeliveryDate = null;

    private ?Address $deliveryLocation = null;

    private ?Party $deliveryParty = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getActualDeliveryDate(): ?DateTime
    {
        return $this->actualDeliveryDate;
    }

    public function setActualDeliveryDate(?DateTime $actualDeliveryDate): static
    {
        $this->actualDeliveryDate = $actualDeliveryDate;
        return $this;
    }

    public function getDeliveryLocation(): ?Address
    {
        return $this->deliveryLocation;
    }

    public function setDeliveryLocation(?Address $deliveryLocation): static
    {
        $this->deliveryLocation = $deliveryLocation;
        return $this;
    }

    public function getDeliveryParty(): ?Party
    {
        return $this->deliveryParty;
    }

    public function setDeliveryParty(?Party $deliveryParty): static
    {
        $this->deliveryParty = $deliveryParty;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        if ($this->actualDeliveryDate !== null) {
            $writer->write([
               Schema::CBC . 'ActualDeliveryDate' => $this->actualDeliveryDate->format('Y-m-d'),
            ]);
        }
        if ($this->deliveryLocation !== null) {
            $writer->write([
               Schema::CAC . 'DeliveryLocation' => [ Schema::CAC . 'Address' => $this->deliveryLocation ],
            ]);
        }
        if ($this->deliveryParty !== null) {
            $writer->write([
               Schema::CAC . 'DeliveryParty' => $this->deliveryParty,
            ]);
        }
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $keyValues = keyValue($reader);

        return (new static())
            ->setActualDeliveryDate((
                ($keyValues[Schema::CBC . 'ActualDeliveryDate'] ?? null) !== null
                    ? Carbon::parse($keyValues[Schema::CBC . 'ActualDeliveryDate'])->toDateTime()
                    : null
            ))
            ->setDeliveryLocation($keyValues[Schema::CAC . 'DeliveryLocation'] ?? null)
            ->setDeliveryParty($keyValues[Schema::CAC . 'DeliveryParty'] ?? null)
        ;
    }
}
