<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Doctrine\Common\Collections\ArrayCollection;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\mixedContent;

class Party implements XmlSerializable, XmlDeserializable
{
    private ?string $name = null;

    /** @var PartyIdentification[] */
    private array $partyIdentifications = [];

    private ?Address $postalAddress = null;

    private ?Address $physicalLocation = null;

    private ?Contact $contact = null;

    private ?PartyTaxScheme $partyTaxScheme = null;

    private ?LegalEntity $legalEntity = null;

    private ?string $endpointID = null;

    private int|string|null $endpointID_schemeID = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;
        return $this;
    }

    /** @return PartyIdentification[] */
    public function getPartyIdentifications(): array
    {
        return $this->partyIdentifications;
    }

    /**
     * Replace any existing party identifications with the given list.
     *
     * @param PartyIdentification[] $partyIdentifications
     *
     * @return static
     */
    public function setPartyIdentifications(array $partyIdentifications): static
    {
        $this->partyIdentifications = array_values($partyIdentifications);
        return $this;
    }

    /**
     * Add a party identification.
     */
    public function addPartyIdentification(PartyIdentification $partyIdentification): static
    {
        $this->partyIdentifications[] = $partyIdentification;
        return $this;
    }

    public function getPostalAddress(): ?Address
    {
        return $this->postalAddress;
    }

    public function setPostalAddress(?Address $postalAddress): static
    {
        $this->postalAddress = $postalAddress;
        return $this;
    }

    public function getLegalEntity(): ?LegalEntity
    {
        return $this->legalEntity;
    }

    public function setLegalEntity(?LegalEntity $legalEntity): static
    {
        $this->legalEntity = $legalEntity;
        return $this;
    }

    public function getPhysicalLocation(): ?Address
    {
        return $this->physicalLocation;
    }

    public function setPhysicalLocation(?Address $physicalLocation): static
    {
        $this->physicalLocation = $physicalLocation;
        return $this;
    }

    public function getPartyTaxScheme(): ?PartyTaxScheme
    {
        return $this->partyTaxScheme;
    }

    public function setPartyTaxScheme(?PartyTaxScheme $partyTaxScheme): static
    {
        $this->partyTaxScheme = $partyTaxScheme;
        return $this;
    }

    public function getContact(): ?Contact
    {
        return $this->contact;
    }

    public function setContact(?Contact $contact): static
    {
        $this->contact = $contact;
        return $this;
    }

    public function setEndpointId(string|null $endpointID, string|int|null $schemeID): static
    {
        $this->endpointID = $endpointID;
        $this->endpointID_schemeID = $schemeID;
        return $this;
    }

    public function getEndpointId(): ?string
    {
        return $this->endpointID;
    }

    public function getEndpointIDSchemeId(): string|int|null
    {
        return $this->endpointID_schemeID;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        if ($this->endpointID !== null && $this->endpointID_schemeID !== null) {
            $writer->write([
                [
                    'name' => Schema::CBC . 'EndpointID',
                    'value' => $this->endpointID,
                    'attributes' => [
                        'schemeID' => is_numeric($this->endpointID_schemeID)
                            ? sprintf('%04d', +$this->endpointID_schemeID)
                            : $this->endpointID_schemeID,
                    ],
                ],
            ]);
        }
        foreach ($this->partyIdentifications as $partyIdentification) {
            $writer->write([
                Schema::CAC . 'PartyIdentification' => $partyIdentification,
            ]);
        }
        if ($this->name !== null) {
            $writer->write([
                Schema::CAC . 'PartyName' => [
                    Schema::CBC . 'Name' => $this->name,
                ],
            ]);
        }
        if ($this->postalAddress !== null) {
            $writer->write([
                Schema::CAC . 'PostalAddress' => $this->postalAddress,
            ]);
        }
        if ($this->physicalLocation !== null) {
            $writer->write([
               Schema::CAC . 'PhysicalLocation' => [Schema::CAC . 'Address' => $this->physicalLocation],
            ]);
        }
        if ($this->partyTaxScheme !== null) {
            $writer->write([
                Schema::CAC . 'PartyTaxScheme' => $this->partyTaxScheme,
            ]);
        }
        if ($this->legalEntity !== null) {
            $writer->write([
                Schema::CAC . 'PartyLegalEntity' => $this->legalEntity,
            ]);
        }
        if ($this->contact !== null) {
            $writer->write([
                Schema::CAC . 'Contact' => $this->contact,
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

        $partyName = ReaderHelper::getTag(Schema::CAC . 'PartyName', $collection);
        $partyNameName = ReaderHelper::getTag(Schema::CBC . 'Name', new ArrayCollection($partyName['value'] ?? []));

        $endpointId = ReaderHelper::getTag(Schema::CBC . 'EndpointID', $collection);
        $postalAddress = ReaderHelper::getTag(Schema::CAC . 'PostalAddress', $collection);
        $physicalLocation = ReaderHelper::getTag(Schema::CAC . 'PhysicalLocation', $collection);
        $physicalLocationAddress = ReaderHelper::getTag(
            Schema::CAC . 'Address',
            new ArrayCollection($physicalLocation['value'] ?? []),
        );

        $partyTaxScheme = ReaderHelper::getTag(Schema::CAC . 'PartyTaxScheme', $collection);
        $partyLegalEntity = ReaderHelper::getTag(Schema::CAC . 'PartyLegalEntity', $collection);
        $partyContact = ReaderHelper::getTag(Schema::CAC . 'Contact', $collection);

        $partyIdentifications = ReaderHelper::getArrayValue(Schema::CAC . 'PartyIdentification', $collection);

        return (new static())
            ->setName($partyNameName['value'] ?? null)
            ->setPostalAddress($postalAddress['value'] ?? null)
            ->setPhysicalLocation($physicalLocationAddress['value'] ?? null)
            ->setPartyTaxScheme($partyTaxScheme['value'] ?? null)
            ->setLegalEntity($partyLegalEntity['value'] ?? null)
            ->setContact($partyContact['value'] ?? null)
            ->setEndpointId($endpointId['value'] ?? null, $endpointId['attributes']['schemeID'] ?? null)
            ->setPartyIdentifications($partyIdentifications)
        ;
    }
}
