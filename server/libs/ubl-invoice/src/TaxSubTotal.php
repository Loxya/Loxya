<?php
declare(strict_types=1);

namespace NumNum\UBL;

use InvalidArgumentException;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\keyValue;

class TaxSubTotal implements XmlSerializable, XmlDeserializable
{
    private ?float $taxableAmount = null;

    private ?float $taxAmount = null;

    private ?TaxCategory $taxCategory = null;

    private ?float $percent = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getTaxableAmount(): ?float
    {
        return $this->taxableAmount;
    }

    public function setTaxableAmount(?float $taxableAmount): static
    {
        $this->taxableAmount = $taxableAmount;
        return $this;
    }

    public function getTaxAmount(): ?float
    {
        return $this->taxAmount;
    }

    public function setTaxAmount(?float $taxAmount): static
    {
        $this->taxAmount = $taxAmount;
        return $this;
    }

    public function getTaxCategory(): ?TaxCategory
    {
        return $this->taxCategory;
    }

    public function setTaxCategory(?TaxCategory $taxCategory): static
    {
        $this->taxCategory = $taxCategory;
        return $this;
    }

    public function getPercent(): ?float
    {
        return $this->percent;
    }

    public function setPercent(?float $percent): static
    {
        $this->percent = $percent;
        return $this;
    }

    /**
     * The validate function that is called during xml writing to valid the data of the object.
     *
     * @throws InvalidArgumentException An error with information about required data that is missing to write the XML
     */
    public function validate(): void
    {
        if ($this->taxableAmount === null) {
            throw new InvalidArgumentException('Missing taxsubtotal taxableAmount');
        }

        if ($this->taxAmount === null) {
            throw new InvalidArgumentException('Missing taxsubtotal taxamount');
        }

        if ($this->taxCategory === null) {
            throw new InvalidArgumentException('Missing taxsubtotal taxcategory');
        }
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $this->validate();

        $writer->write([
            [
                'name' => Schema::CBC . 'TaxableAmount',
                'value' => NumberFormatter::format($this->taxableAmount, 2),
                'attributes' => [
                    'currencyID' => Generator::$currencyID,
                ],
            ],
            [
                'name' => Schema::CBC . 'TaxAmount',
                'value' => NumberFormatter::format($this->taxAmount, 2),
                'attributes' => [
                    'currencyID' => Generator::$currencyID,
                ],
            ],
        ]);

        if ($this->percent !== null) {
            $writer->write([
                Schema::CBC . 'Percent' => $this->percent,
            ]);
        }

        $writer->write([
            Schema::CAC . 'TaxCategory' => $this->taxCategory,
        ]);
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $keyValues = keyValue($reader);

        return (new static())
            ->setTaxableAmount((
                ($keyValues[Schema::CBC . 'TaxableAmount'] ?? null) !== null
                    ? floatval($keyValues[Schema::CBC . 'TaxableAmount'])
                    : null
            ))
            ->setTaxAmount((
                ($keyValues[Schema::CBC . 'TaxAmount'] ?? null) !== null
                    ? floatval($keyValues[Schema::CBC . 'TaxAmount'])
                    : null
            ))
            ->setTaxCategory($keyValues[Schema::CAC . 'TaxCategory'] ?? null)
            ->setPercent((
                ($keyValues[Schema::CBC . 'Percent'] ?? null) !== null
                    ? floatval($keyValues[Schema::CBC . 'Percent'])
                    : null
            ))
        ;
    }
}
