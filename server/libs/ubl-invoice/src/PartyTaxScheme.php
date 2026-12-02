<?php
declare(strict_types=1);

namespace NumNum\UBL;

use InvalidArgumentException;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\keyValue;

class PartyTaxScheme implements XmlSerializable, XmlDeserializable
{
    private ?string $registrationName = null;

    private ?string $companyId = null;

    private ?TaxScheme $taxScheme = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getRegistrationName(): ?string
    {
        return $this->registrationName;
    }

    public function setRegistrationName(?string $registrationName): static
    {
        $this->registrationName = $registrationName;
        return $this;
    }

    public function getCompanyId(): ?string
    {
        return $this->companyId;
    }

    public function setCompanyId(?string $companyId): static
    {
        $this->companyId = $companyId;
        return $this;
    }

    public function getTaxScheme(): ?TaxScheme
    {
        return $this->taxScheme;
    }

    public function setTaxScheme(?TaxScheme $taxScheme): static
    {
        $this->taxScheme = $taxScheme;
        return $this;
    }

    /**
     * The validate function that is called during xml writing to valid the data of the object.
     *
     * @throws InvalidArgumentException An error with information about required data that is missing to write the XML
     */
    public function validate(): void
    {
        if ($this->taxScheme === null) {
            throw new InvalidArgumentException('Missing TaxScheme');
        }
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        if ($this->registrationName !== null) {
            $writer->write([
                Schema::CBC . 'RegistrationName' => $this->registrationName,
            ]);
        }
        if ($this->companyId !== null) {
            $writer->write([
                Schema::CBC . 'CompanyID' => $this->companyId,
            ]);
        }
        if ($this->taxScheme !== null) {
            $writer->write([
                Schema::CAC . 'TaxScheme' => $this->taxScheme,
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
            ->setRegistrationName($keyValues[Schema::CBC . 'RegistrationName'] ?? null)
            ->setCompanyId($keyValues[Schema::CBC . 'CompanyID'] ?? null)
            ->setTaxScheme($keyValues[Schema::CAC . 'TaxScheme'] ?? null)
        ;
    }
}
