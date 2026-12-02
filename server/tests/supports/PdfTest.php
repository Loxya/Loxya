<?php
declare(strict_types=1);

namespace Loxya\Tests;

use Loxya\Services\I18n;
use Loxya\Support\Pdf\Pdf;
use Twig\Error\LoaderError as TwigLoaderError;

final class PdfTest extends TestCase
{
    public function testAsBinaryString(): void
    {
        $html = file_get_contents(TESTS_FILES_FOLDER . DS . 'pdf.html');

        // - Ce test vérifie le rendu réel : on écarte, le temps du
        //   test, le faux binaire utilisé par le reste des tests.
        $fakeBinary = $_SERVER['WEASYPRINT_BINARY'];
        unset($_SERVER['WEASYPRINT_BINARY']);
        try {
            $binary = (new Pdf('test-pdf', $html))->asBinaryString();
        } finally {
            $_SERVER['WEASYPRINT_BINARY'] = $fakeBinary;
        }
        $this->assertNotEmpty($binary);
    }

    public function testCreateFromTemplateNotFoundError(): void
    {
        $this->assertThrow(TwigLoaderError::class, static fn () => (
            Pdf::createFromTemplate('_inexistant-template_', new I18n('fr'), 'inexistant-template', [])
        ));
    }
}
