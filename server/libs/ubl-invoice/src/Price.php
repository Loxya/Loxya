<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Doctrine\Common\Collections\ArrayCollection;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\mixedContent;

class Price implements XmlSerializable, XmlDeserializable
{
    private ?float $priceAmount = null;

    private ?float $baseQuantity = null;

    private ?string $unitCode = UnitCode::UNIT;

    private ?string $unitCodeListId = null;

    private ?AllowanceCharge $allowanceCharge = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getPriceAmount(): ?float
    {
        return $this->priceAmount;
    }

    public function setPriceAmount(?float $priceAmount): static
    {
        $this->priceAmount = $priceAmount;
        return $this;
    }

    public function getBaseQuantity(): ?float
    {
        return $this->baseQuantity;
    }

    public function setBaseQuantity(?float $baseQuantity): static
    {
        $this->baseQuantity = $baseQuantity;
        return $this;
    }

    public function getUnitCode(): ?string
    {
        return $this->unitCode;
    }

    public function setUnitCode(?string $unitCode): static
    {
        $this->unitCode = $unitCode;
        return $this;
    }

    public function getUnitCodeListId(): ?string
    {
        return $this->unitCodeListId;
    }

    public function setUnitCodeListId(?string $unitCodeListId): static
    {
        $this->unitCodeListId = $unitCodeListId;
        return $this;
    }

    public function getAllowanceCharge(): ?AllowanceCharge
    {
        return $this->allowanceCharge;
    }

    public function setAllowanceCharge(?AllowanceCharge $allowanceCharge): static
    {
        $this->allowanceCharge = $allowanceCharge;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $writer->write([
            [
                'name' => Schema::CBC . 'PriceAmount',
                'value' => NumberFormatter::format($this->priceAmount),
                'attributes' => [
                    'currencyID' => Generator::$currencyID,
                ],
            ],
        ]);

        if ($this->baseQuantity !== null) {
            $baseQuantityAttributes = [
                'unitCode' => $this->unitCode,
            ];

            if (!empty($this->getUnitCodeListId())) {
                $baseQuantityAttributes['unitCodeListID'] = $this->getUnitCodeListId();
            }

            $writer->write([
                [
                    'name' => Schema::CBC . 'BaseQuantity',
                    'value' => NumberFormatter::format($this->baseQuantity),
                    'attributes' => $baseQuantityAttributes,
                ],
            ]);
        }

        if ($this->allowanceCharge !== null) {
            $writer->write([
                Schema::CAC . 'AllowanceCharge' => $this->allowanceCharge,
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

        $priceAmountTag = ReaderHelper::getTag(Schema::CBC . 'PriceAmount', $collection);
        $baseQuantityTag = ReaderHelper::getTag(Schema::CBC . 'BaseQuantity', $collection);
        $allowanceChargeTag = ReaderHelper::getTag(Schema::CAC . 'AllowanceCharge', $collection);

        return (new static())
            ->setPriceAmount(isset($priceAmountTag) ? floatval($priceAmountTag['value']) : null)
            ->setBaseQuantity(isset($baseQuantityTag) ? floatval($baseQuantityTag['value']) : null)
            ->setUnitCode($baseQuantityTag['attributes']['unitCode'] ?? null)
            ->setUnitCodeListId($baseQuantityTag['attributes']['unitCodeListID'] ?? null)
            ->setAllowanceCharge($allowanceChargeTag['value'] ?? null)
        ;
    }
}
