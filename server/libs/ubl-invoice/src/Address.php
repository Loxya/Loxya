<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Doctrine\Common\Collections\ArrayCollection;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\mixedContent;

class Address implements XmlSerializable, XmlDeserializable
{
    private ?string $streetName = null;

    private ?string $additionalStreetName = null;

    private ?string $buildingNumber = null;

    private ?string $cityName = null;

    private ?string $postalZone = null;

    private ?string $countrySubentity = null;

    /** @var AddressLine[] */
    private array $addressLines = [];

    private ?Country $country = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getStreetName(): ?string
    {
        return $this->streetName;
    }

    public function setStreetName(?string $streetName): static
    {
        $this->streetName = $streetName;
        return $this;
    }

    public function getAdditionalStreetName(): ?string
    {
        return $this->additionalStreetName;
    }

    public function setAdditionalStreetName(?string $additionalStreetName): static
    {
        $this->additionalStreetName = $additionalStreetName;
        return $this;
    }

    public function getBuildingNumber(): ?string
    {
        return $this->buildingNumber;
    }

    public function setBuildingNumber(?string $buildingNumber): static
    {
        $this->buildingNumber = $buildingNumber;
        return $this;
    }

    public function getCityName(): ?string
    {
        return $this->cityName;
    }

    public function setCityName(?string $cityName): static
    {
        $this->cityName = $cityName;
        return $this;
    }

    public function getPostalZone(): ?string
    {
        return $this->postalZone;
    }

    public function setPostalZone(?string $postalZone): static
    {
        $this->postalZone = $postalZone;
        return $this;
    }

    public function getCountrySubentity(): ?string
    {
        return $this->countrySubentity;
    }

    public function setCountrySubentity(?string $countrySubentity): static
    {
        $this->countrySubentity = $countrySubentity;
        return $this;
    }

    public function getCountry(): ?Country
    {
        return $this->country;
    }

    public function setCountry(?Country $country): static
    {
        $this->country = $country;
        return $this;
    }

    /** @return AddressLine[] */
    public function getAddressLines(): array
    {
        return $this->addressLines;
    }

    /**
     * @param AddressLine[] $addressLines
     *
     * @return static
     */
    public function setAddressLines(array $addressLines): static
    {
        $this->addressLines = $addressLines;
        return $this;
    }

    public function addAddressLine(AddressLine $addressLine): static
    {
        $this->addressLines[] = $addressLine;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        if ($this->streetName !== null) {
            $writer->write([
                Schema::CBC . 'StreetName' => $this->streetName,
            ]);
        }
        if ($this->additionalStreetName !== null) {
            $writer->write([
                Schema::CBC . 'AdditionalStreetName' => $this->additionalStreetName,
            ]);
        }
        if ($this->buildingNumber !== null) {
            $writer->write([
                Schema::CBC . 'BuildingNumber' => $this->buildingNumber,
            ]);
        }
        if ($this->cityName !== null) {
            $writer->write([
                Schema::CBC . 'CityName' => $this->cityName,
            ]);
        }
        if ($this->postalZone !== null) {
            $writer->write([
                Schema::CBC . 'PostalZone' => $this->postalZone,
            ]);
        }
        if ($this->countrySubentity !== null) {
            $writer->write([
                Schema::CBC . 'CountrySubentity' => $this->countrySubentity,
            ]);
        }
        foreach ($this->addressLines as $addressLine) {
            $writer->write([
                Schema::CAC . 'AddressLine' => $addressLine,
            ]);
        }
        if ($this->country !== null) {
            $writer->write([
                Schema::CAC . 'Country' => $this->country,
            ]);
        }
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $mixedContent = mixedContent($reader);
        $collection = new ArrayCollection($mixedContent);

        return (new static())
            ->setStreetName(ReaderHelper::getTagValue(Schema::CBC . 'StreetName', $collection))
            ->setAdditionalStreetName(ReaderHelper::getTagValue(Schema::CBC . 'AdditionalStreetName', $collection))
            ->setBuildingNumber(ReaderHelper::getTagValue(Schema::CBC . 'BuildingNumber', $collection))
            ->setCityName(ReaderHelper::getTagValue(Schema::CBC . 'CityName', $collection))
            ->setPostalZone(ReaderHelper::getTagValue(Schema::CBC . 'PostalZone', $collection))
            ->setCountrySubentity(ReaderHelper::getTagValue(Schema::CBC . 'CountrySubentity', $collection))
            ->setAddressLines(array_values(ReaderHelper::getArrayValue(Schema::CAC . 'AddressLine', $collection)))
            ->setCountry(ReaderHelper::getTagValue(Schema::CAC . 'Country', $collection));
    }
}
