<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Doctrine\Common\Collections\ArrayCollection;
use InvalidArgumentException;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\mixedContent;

class ClassifiedTaxCategory implements XmlSerializable, XmlDeserializable
{
    private ?string $id = null;

    private ?string $name = null;

    private ?float $percent = null;

    private ?TaxScheme $taxScheme = null;

    private ?string $taxExemptionReason = null;

    private ?string $taxExemptionReasonCode = null;

    private ?string $schemeID = null;

    private ?string $schemeName = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getId(): ?string
    {
        if (!empty($this->id)) {
            return $this->id;
        }

        if ($this->getPercent() !== null) {
            return ($this->getPercent() > 0)
                ? UNCL5305::STANDARD_RATE
                : UNCL5305::ZERO_RATED_GOODS;
        }

        return null;
    }

    public function setId(?string $id): static
    {
        $this->id = $id;
        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;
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

    public function getTaxScheme(): ?TaxScheme
    {
        return $this->taxScheme;
    }

    public function setTaxScheme(?TaxScheme $taxScheme): static
    {
        $this->taxScheme = $taxScheme;
        return $this;
    }

    public function getSchemeId(): ?string
    {
        return $this->schemeID;
    }

    public function setSchemeId(?string $id): static
    {
        $this->schemeID = $id;
        return $this;
    }

    public function getSchemeName(): ?string
    {
        return $this->schemeName;
    }

    public function setSchemeName(?string $name): static
    {
        $this->schemeName = $name;
        return $this;
    }

    public function getTaxExemptionReason(): ?string
    {
        return $this->taxExemptionReason;
    }

    public function setTaxExemptionReason(?string $taxExemptionReason): static
    {
        $this->taxExemptionReason = $taxExemptionReason;
        return $this;
    }

    public function getTaxExemptionReasonCode(): ?string
    {
        return $this->taxExemptionReasonCode;
    }

    public function setTaxExemptionReasonCode(?string $taxExemptionReasonCode): static
    {
        $this->taxExemptionReasonCode = $taxExemptionReasonCode;
        return $this;
    }

    /**
     * The validate function that is called during xml writing to valid the data of the object.
     *
     * @throws InvalidArgumentException An error with information about required data that is missing to write the XML
     */
    public function validate(): void
    {
        if ($this->getId() === null) {
            throw new InvalidArgumentException('Missing taxcategory id');
        }
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $this->validate();

        $schemeAttributes = [];

        if ($this->schemeID !== null) {
            $schemeAttributes['schemeID'] = $this->schemeID;
        }
        if ($this->schemeName !== null) {
            $schemeAttributes['schemeName'] = $this->schemeName;
        }

        $writer->write([
            'name' => Schema::CBC . 'ID',
            'value' => $this->getId(),
            'attributes' => $schemeAttributes,
        ]);

        if ($this->name !== null) {
            $writer->write([
                Schema::CBC . 'Name' => $this->name,
            ]);
        }

        if ($this->percent !== null) {
            $writer->write([
                Schema::CBC . 'Percent' => NumberFormatter::format($this->percent, 2),
            ]);
        }

        if ($this->taxExemptionReasonCode !== null) {
            $writer->write([
                Schema::CBC . 'TaxExemptionReasonCode' => $this->taxExemptionReasonCode,
                Schema::CBC . 'TaxExemptionReason' => $this->taxExemptionReason,
            ]);
        }

        if ($this->taxScheme !== null) {
            $writer->write([
                Schema::CAC . 'TaxScheme' => $this->taxScheme,
                ]);
        } else {
            $writer->write([
                Schema::CAC . 'TaxScheme' => null,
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

        $idTag = ReaderHelper::getTag(Schema::CBC . 'ID', $collection);
        $percentTag = ReaderHelper::getTag(Schema::CBC . 'Percent', $collection);
        $nameTag = ReaderHelper::getTag(Schema::CBC . 'Name', $collection);
        $taxSchemeTag = ReaderHelper::getTag(Schema::CAC . 'TaxScheme', $collection);
        $taxExemptionReasonCodeTag = ReaderHelper::getTag(Schema::CBC . 'TaxExemptionReasonCode', $collection);
        $taxExemptionReasonTag = ReaderHelper::getTag(Schema::CBC . 'TaxExemptionReason', $collection);

        return (new static())
            ->setId($idTag['value'] ?? null)
            ->setPercent(isset($percentTag) ? floatval($percentTag['value']) : null)
            ->setName(isset($nameTag) ? $nameTag['value'] : null)
            ->setTaxScheme($taxSchemeTag['value'] ?? null)
            ->setTaxExemptionReason($taxExemptionReasonTag['value'] ?? null)
            ->setTaxExemptionReasonCode($taxExemptionReasonCodeTag['value'] ?? null)
            ->setSchemeId($idTag['attributes']['schemeID'] ?? null)
            ->setSchemeName($idTag['attributes']['schemeName'] ?? null)
        ;
    }
}
