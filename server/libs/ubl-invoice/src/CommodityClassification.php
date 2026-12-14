<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Doctrine\Common\Collections\ArrayCollection;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\mixedContent;

class CommodityClassification implements XmlSerializable, XmlDeserializable
{
    private ?string $itemClassificationCode = null;

    private ?string $itemClassificationListId = null;

    private ?string $itemClassificationListVersionId = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getItemClassificationCode(): ?string
    {
        return $this->itemClassificationCode;
    }

    public function setItemClassificationCode(?string $itemClassificationCode): static
    {
        $this->itemClassificationCode = $itemClassificationCode;
        return $this;
    }

    public function getItemClassificationListId(): ?string
    {
        return $this->itemClassificationListId;
    }

    public function setItemClassificationListId(?string $itemClassificationListId): static
    {
        $this->itemClassificationListId = $itemClassificationListId;
        return $this;
    }

    public function getItemClassificationListVersionId(): ?string
    {
        return $this->itemClassificationListVersionId;
    }

    public function setItemClassificationListVersionId(?string $itemClassificationListVersionId): static
    {
        $this->itemClassificationListVersionId = $itemClassificationListVersionId;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $attributes = [
            'listID' => $this->itemClassificationListId ?? '',
        ];

        if (!empty($this->itemClassificationListVersionId)) {
            $attributes['listVersionID'] = $this->itemClassificationListVersionId;
        }

        $writer->write([
            'name' => Schema::CBC . 'ItemClassificationCode',
            'value' => $this->itemClassificationCode ?? '',
            'attributes' => $attributes,
        ]);
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $mixedContent = mixedContent($reader);
        $collection = new ArrayCollection($mixedContent);

        // UBL CommodityClassification kan zowel ItemClassificationCode als CommodityCode bevatten
        $classificationCode = ReaderHelper::getTag(Schema::CBC . 'ItemClassificationCode', $collection)
            ?? ReaderHelper::getTag(Schema::CBC . 'CommodityCode', $collection);

        if ($classificationCode === null) {
            return new static();
        }

        return (new static())
            ->setItemClassificationCode($classificationCode['value'] ?? null)
            ->setItemClassificationListId($classificationCode['attributes']['listID'] ?? null)
            ->setItemClassificationListVersionId($classificationCode['attributes']['listVersionID'] ?? null);
    }
}
