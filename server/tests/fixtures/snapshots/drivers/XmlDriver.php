<?php
declare(strict_types=1);

namespace Loxya\Tests\Fixtures\Snapshots\Drivers;

use PHPUnit\Framework\Assert;
use Spatie\Snapshots\Drivers\XmlDriver as CoreXmlDriver;

class XmlDriver extends CoreXmlDriver
{
    #[\Override]
    public function serialize($data): string
    {
        $serialized = parent::serialize($data);

        // - Le contenu des pièces jointes binaires n'est pas reproductible
        //   d'une machine à l'autre, on le remplace donc par un placeholder.
        return preg_replace(
            '#^([ \t]*)(<(?:\w+:)?\w*BinaryObject\b[^>]*>)[^<]*(</(?:\w+:)?\w*BinaryObject>)#m',
            sprintf("$1$2\n$1  %s\n$1$3", '--- [BINARY CONTENT] ---'),
            $serialized,
        );
    }

    #[\Override]
    public function match($expected, $actual): void
    {
        Assert::assertXmlStringEqualsXmlString($expected, $this->serialize($actual));
    }
}
