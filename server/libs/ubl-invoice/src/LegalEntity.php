<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Doctrine\Common\Collections\ArrayCollection;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\mixedContent;

class LegalEntity implements XmlSerializable, XmlDeserializable
{
    private ?string $registrationName = null;

    private ?string $companyId = null;

    private ?string $companyIdSchemeId = null;

    private ?string $companyLegalForm = null;

    private array $companyLegalFormAttributes = [];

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

    public function setCompanyId(?string $companyId, ?string $schemeId = null): static
    {
        $this->companyId = $companyId;
        $this->companyIdSchemeId = $schemeId;
        return $this;
    }

    public function getCompanyIdSchemeId(): ?string
    {
        return $this->companyIdSchemeId;
    }

    public function setCompanyLegalForm(?string $legalForm, ?array $attributes = null): static
    {
        $this->companyLegalForm = $legalForm;

        if (isset($attributes)) {
            $this->companyLegalFormAttributes = $attributes;
        }
        return $this;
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
                [
                    'name' => Schema::CBC . 'CompanyID',
                    'value' => $this->companyId,
                    'attributes' => $this->companyIdSchemeId !== null
                        ? ['schemeID' => $this->companyIdSchemeId]
                        : [],
                ],
            ]);
        }
        if ($this->companyLegalForm !== null) {
            $writer->write([
                [
                    'name' => Schema::CBC . 'CompanyLegalForm',
                    'value' => $this->companyLegalForm,
                    'attributes' => $this->companyLegalFormAttributes,
                ],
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

        $registrationName = ReaderHelper::getTag(Schema::CBC . 'RegistrationName', $collection);
        $companyId = ReaderHelper::getTag(Schema::CBC . 'CompanyID', $collection);
        $companyLegalForm = ReaderHelper::getTag(Schema::CBC . 'CompanyLegalForm', $collection);

        return (new static())
            ->setRegistrationName($registrationName['value'] ?? null)
            ->setCompanyId(
                $companyId['value'] ?? null,
                $companyId['attributes']['schemeID'] ?? null,
            )
            ->setCompanyLegalForm(
                $companyLegalForm['value'] ?? null,
                $companyLegalForm['attributes'] ?? null,
            )
        ;
    }
}
