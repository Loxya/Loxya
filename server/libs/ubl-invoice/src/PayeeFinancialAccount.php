<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\keyValue;

class PayeeFinancialAccount implements XmlSerializable, XmlDeserializable
{
    private ?string $id = null;

    private ?string $name = null;

    private ?FinancialInstitutionBranch $financialInstitutionBranch = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getId(): ?string
    {
        return $this->id;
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

    public function getFinancialInstitutionBranch(): ?FinancialInstitutionBranch
    {
        return $this->financialInstitutionBranch;
    }

    public function setFinancialInstitutionBranch(?FinancialInstitutionBranch $financialInstitutionBranch): static
    {
        $this->financialInstitutionBranch = $financialInstitutionBranch;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        if ($this->getId() !== null) {
            $writer->write([
                'name' => Schema::CBC . 'ID',
                'value' => $this->id,
                'attributes' => [
                    //'schemeID' => 'IBAN'
                ],
            ]);
        }
        if ($this->getName() !== null) {
            $writer->write([
                Schema::CBC . 'Name' => $this->getName(),
            ]);
        }
        if ($this->getFinancialInstitutionBranch() !== null) {
            $writer->write([
                Schema::CAC . 'FinancialInstitutionBranch' => $this->getFinancialInstitutionBranch(),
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
            ->setId($keyValues[Schema::CBC . 'ID'] ?? null)
            ->setName($keyValues[Schema::CBC . 'Name'] ?? null)
            ->setFinancialInstitutionBranch($keyValues[Schema::CAC . 'FinancialInstitutionBranch'] ?? null);
    }
}
