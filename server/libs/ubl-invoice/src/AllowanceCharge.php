<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Doctrine\Common\Collections\ArrayCollection;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\mixedContent;

class AllowanceCharge implements XmlSerializable, XmlDeserializable
{
    private bool $chargeIndicator = false;

    private int|string|null $allowanceChargeReasonCode = null;

    private ?string $allowanceChargeReason = null;

    private ?float $multiplierFactorNumeric = null;

    private ?float $baseAmount = null;

    private ?float $amount = null;

    private ?TaxCategory $taxCategory = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function isChargeIndicator(): bool
    {
        return $this->chargeIndicator;
    }

    public function setChargeIndicator(bool $chargeIndicator): static
    {
        $this->chargeIndicator = $chargeIndicator;
        return $this;
    }

    public function getAllowanceChargeReasonCode(): int|string|null
    {
        return $this->allowanceChargeReasonCode;
    }

    public function setAllowanceChargeReasonCode(int|string|null $allowanceChargeReasonCode): static
    {
        $this->allowanceChargeReasonCode = $allowanceChargeReasonCode;
        return $this;
    }

    public function getAllowanceChargeReason(): ?string
    {
        return $this->allowanceChargeReason;
    }

    public function setAllowanceChargeReason(?string $allowanceChargeReason): static
    {
        $this->allowanceChargeReason = $allowanceChargeReason;
        return $this;
    }

    public function getMultiplierFactorNumeric(): ?float
    {
        return $this->multiplierFactorNumeric;
    }

    public function setMultiplierFactorNumeric(?float $multiplierFactorNumeric): static
    {
        $this->multiplierFactorNumeric = $multiplierFactorNumeric;
        return $this;
    }

    public function getBaseAmount(): ?float
    {
        return $this->baseAmount;
    }

    public function setBaseAmount(?float $baseAmount): static
    {
        $this->baseAmount = $baseAmount;
        return $this;
    }

    public function getAmount(): ?float
    {
        return $this->amount;
    }

    public function setAmount(?float $amount): static
    {
        $this->amount = $amount;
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

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $writer->write([
            Schema::CBC . 'ChargeIndicator' => $this->chargeIndicator ? 'true' : 'false',
        ]);

        if ($this->allowanceChargeReasonCode !== null) {
            $writer->write([
                Schema::CBC . 'AllowanceChargeReasonCode' => $this->allowanceChargeReasonCode,
            ]);
        }

        if ($this->allowanceChargeReason !== null) {
            $writer->write([
                Schema::CBC . 'AllowanceChargeReason' => $this->allowanceChargeReason,
            ]);
        }

        if ($this->multiplierFactorNumeric !== null) {
            $writer->write([
                Schema::CBC . 'MultiplierFactorNumeric' => NumberFormatter::format($this->multiplierFactorNumeric),
            ]);
        }

        $writer->write([
            [
                'name' => Schema::CBC . 'Amount',
                'value' => NumberFormatter::format($this->amount, 2),
                'attributes' => [
                    'currencyID' => Generator::$currencyID,
                ],
            ],
        ]);

        if ($this->baseAmount !== null) {
            $writer->write([
                [
                    'name' => Schema::CBC . 'BaseAmount',
                    'value' => NumberFormatter::format($this->baseAmount, 2),
                    'attributes' => [
                        'currencyID' => Generator::$currencyID,
                    ],
                ],
            ]);
        }

        if ($this->taxCategory !== null) {
            $writer->write([
                Schema::CAC . 'TaxCategory' => $this->taxCategory,
            ]);
        }
    }

    /**
     * Parse allowance charge reason code, converting numeric
     * strings to int, preserving non-numeric strings.
     */
    private static function parseAllowanceChargeReasonCode(?string $value): int|string|null
    {
        if ($value === null) {
            return null;
        }

        if (is_numeric($value)) {
            return intval($value);
        }

        return $value;
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $mixedContent = mixedContent($reader);
        $collection = new ArrayCollection($mixedContent);

        return (new static())
            ->setChargeIndicator(
                ReaderHelper::getTagValue(Schema::CBC . 'ChargeIndicator', $collection) === 'true',
            )
            ->setAllowanceChargeReasonCode(self::parseAllowanceChargeReasonCode(
                ReaderHelper::getTagValue(Schema::CBC . 'AllowanceChargeReasonCode', $collection),
            ))
            ->setAllowanceChargeReason(
                ReaderHelper::getTagValue(Schema::CBC . 'AllowanceChargeReason', $collection),
            )
            ->setMultiplierFactorNumeric((
                ReaderHelper::getTagValue(Schema::CBC . 'MultiplierFactorNumeric', $collection) !== null
                    ? floatval(ReaderHelper::getTagValue(Schema::CBC . 'MultiplierFactorNumeric', $collection))
                    : null
            ))
            ->setBaseAmount((
                ReaderHelper::getTagValue(Schema::CBC . 'BaseAmount', $collection) !== null
                    ? floatval(ReaderHelper::getTagValue(Schema::CBC . 'BaseAmount', $collection))
                    : null
            ))
            ->setAmount((
                ReaderHelper::getTagValue(Schema::CBC . 'Amount', $collection) !== null
                    ? floatval(ReaderHelper::getTagValue(Schema::CBC . 'Amount', $collection))
                    : null
            ))
            ->setTaxCategory(ReaderHelper::getTagValue(Schema::CAC . 'TaxCategory', $collection));
    }
}
