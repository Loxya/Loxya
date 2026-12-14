<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Doctrine\Common\Collections\ArrayCollection;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\mixedContent;

class PayeeParty implements XmlSerializable, XmlDeserializable
{
    private ?string $partyIdentificationId = null;

    private ?string $partyIdentificationSchemeId = null;

    private ?string $partyName = null;

    private ?string $partyLegalEntityCompanyId = null;

    private ?string $partyLegalEntityCompanySchemeId = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getPartyIdentificationId(): ?string
    {
        return $this->partyIdentificationId;
    }

    public function setPartyIdentificationId(?string $partyIdentificationId): static
    {
        $this->partyIdentificationId = $partyIdentificationId;
        return $this;
    }

    public function getPartyIdentificationSchemeId(): ?string
    {
        return $this->partyIdentificationSchemeId;
    }

    public function setPartyIdentificationSchemeId(?string $partyIdentificationSchemeId): static
    {
        $this->partyIdentificationSchemeId = $partyIdentificationSchemeId;
        return $this;
    }

    public function getPartyName(): ?string
    {
        return $this->partyName;
    }

    public function setPartyName(?string $partyName): static
    {
        $this->partyName = $partyName;
        return $this;
    }

    public function getPartyLegalEntityCompanyId(): ?string
    {
        return $this->partyLegalEntityCompanyId;
    }

    public function setPartyLegalEntityCompanyId(?string $partyLegalEntityCompanyId): static
    {
        $this->partyLegalEntityCompanyId = $partyLegalEntityCompanyId;
        return $this;
    }

    public function getPartyLegalEntityCompanySchemeId(): ?string
    {
        return $this->partyLegalEntityCompanySchemeId;
    }

    public function setPartyLegalEntityCompanySchemeId(?string $partyLegalEntityCompanySchemeId): static
    {
        $this->partyLegalEntityCompanySchemeId = $partyLegalEntityCompanySchemeId;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        if ($this->partyIdentificationId !== null) {
            $partyIdentificationAttributes = [];

            if (!empty($this->getPartyIdentificationSchemeId())) {
                $partyIdentificationAttributes['schemeID'] = $this->getPartyIdentificationSchemeId();
            }

            $writer->write([
                Schema::CAC . 'PartyIdentification' => [
                    [
                        'name' => Schema::CBC . 'ID',
                        'value' => $this->partyIdentificationId,
                        'attributes' => $partyIdentificationAttributes,
                    ],
                ],
            ]);
        }
        if ($this->partyName !== null) {
            $writer->write([
                Schema::CAC . 'PartyName' => [
                    Schema::CBC . 'Name' => $this->partyName,
                ],
            ]);
        }
        if ($this->partyLegalEntityCompanyId !== null) {
            $writer->write([
                Schema::CAC . 'PartyLegalEntity' => [
                    Schema::CBC . 'CompanyID' => $this->partyLegalEntityCompanyId,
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

        $partyIdentification = ReaderHelper::getTag(Schema::CAC . 'PartyIdentification', $collection);
        $partyIdentificationId = ReaderHelper::getTag(
            Schema::CBC . 'ID',
            new ArrayCollection($partyIdentification['value'] ?? []),
        );

        $partyName = ReaderHelper::getTag(Schema::CAC . 'PartyName', $collection);
        $partyNameName = ReaderHelper::getTag(Schema::CBC . 'Name', new ArrayCollection($partyName['value'] ?? []));

        $partyLegalEntity = ReaderHelper::getTag(Schema::CAC . 'PartyLegalEntity', $collection);
        $partyLegalEntityValue = $partyLegalEntity['value'] ?? null;
        $partyLegalEntityCompanyId = null;
        $partyLegalEntityCompanySchemeId = null;
        if ($partyLegalEntityValue instanceof LegalEntity) {
            $partyLegalEntityCompanyId = ['value' => $partyLegalEntityValue->getCompanyId()];
            $partyLegalEntityCompanySchemeId = $partyLegalEntityValue->getCompanyIdSchemeId();
        }

        return (new static())
            ->setPartyIdentificationId($partyIdentificationId['value'] ?? null)
            ->setPartyIdentificationSchemeId($partyIdentificationId['attributes']['schemeID'] ?? null)
            ->setPartyName($partyNameName['value'] ?? null)
            ->setPartyLegalEntityCompanyId($partyLegalEntityCompanyId['value'] ?? null)
            ->setPartyLegalEntityCompanySchemeId($partyLegalEntityCompanySchemeId);
    }
}
