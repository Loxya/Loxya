<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Doctrine\Common\Collections\ArrayCollection;
use Sabre\Xml\Reader;
use function Sabre\Xml\Deserializer\mixedContent;

class CreditNoteLine extends InvoiceLine
{
    public string $xmlTagName = 'CreditNoteLine';

    public function getCreditedQuantity(): ?float
    {
        return $this->invoicedQuantity;
    }

    public function setCreditedQuantity(?float $creditedQuantity): static
    {
        $this->invoicedQuantity = $creditedQuantity;
        return $this;
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    #[\Override]
    public static function xmlDeserialize(Reader $reader): static
    {
        $mixedContent = mixedContent($reader);
        $collection = new ArrayCollection($mixedContent);

        $creditedQuantityTag = ReaderHelper::getTag(Schema::CBC . 'CreditedQuantity', $collection);

        return (static::deserializedTag($mixedContent))
            ->setCreditedQuantity(isset($creditedQuantityTag) ? floatval($creditedQuantityTag['value']) : null)
        ;
    }
}
