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

class PartyIdentification implements XmlSerializable, XmlDeserializable
{
    private ?string $id = null;

    private ?string $schemeId = null;

    private ?string $schemeName = null;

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

    public function getSchemeId(): ?string
    {
        return $this->schemeId;
    }

    public function setSchemeId(?string $schemeId): static
    {
        $this->schemeId = $schemeId;
        return $this;
    }

    public function getSchemeName(): ?string
    {
        return $this->schemeName;
    }

    public function setSchemeName(?string $schemeName): static
    {
        $this->schemeName = $schemeName;
        return $this;
    }

    /**
     * The validate function that is called during xml writing to valid the data of the object.
     *
     * @throws InvalidArgumentException An error with information about required data that is missing to write the XML
     */
    public function validate(): void
    {
        if ($this->id === null) {
            throw new InvalidArgumentException('Missing PartyIdentification ID');
        }
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $this->validate();

        $attributes = [];
        if ($this->schemeId !== null) {
            $attributes['schemeID'] = $this->schemeId;
        }
        if ($this->schemeName !== null) {
            $attributes['schemeName'] = $this->schemeName;
        }

        $writer->write([
            [
                'name' => Schema::CBC . 'ID',
                'value' => $this->id,
                'attributes' => $attributes,
            ],
        ]);
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $collection = new ArrayCollection(mixedContent($reader));
        $idTag = ReaderHelper::getTag(Schema::CBC . 'ID', $collection);

        return (new static())
            ->setId($idTag['value'] ?? null)
            ->setSchemeId($idTag['attributes']['schemeID'] ?? null)
            ->setSchemeName($idTag['attributes']['schemeName'] ?? null)
        ;
    }
}
