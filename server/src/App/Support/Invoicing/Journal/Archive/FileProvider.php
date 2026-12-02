<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing\Journal\Archive;

use League\Csv\Writer as CsvWriter;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/** Une archive du journal de facturation, conservée sur le disque. */
final class FileProvider implements ProviderInterface
{
    /** Le dossier contenant les archives du journal. */
    private const string FOLDER = DATA_FOLDER . DS . 'invoice-journal';

    /** Le chemin du fichier d'archive. */
    private readonly string $path;

    private readonly Filesystem $filesystem;

    /**
     * @param string $path Le chemin de l'archive, relatif à la racine des archives.
     */
    public function __construct(string $path)
    {
        $this->path = static::FOLDER . DS . $path;
        $this->filesystem = new Filesystem();
    }

    #[\Override]
    public function write(iterable $rows): void
    {
        $this->filesystem->mkdir(dirname($this->path), 0o750);

        // Note: L'archive est d'abord écrite à côté de sa place définitive, puis mise
        //       en place d'un bloc : une écriture interrompue ne doit pas laisser une
        //       archive tronquée dont l'empreinte serait pourtant inscrite au journal.
        $temporaryPath = sprintf('%s.part', $this->path);
        $handle = @fopen($temporaryPath, 'wb');
        if ($handle === false) {
            throw new \RuntimeException(sprintf("Unable to write the archive `%s`.", $this->path));
        }

        try {
            $expectedSize = CsvWriter::from($handle)
                ->setDelimiter(';')
                ->setEnclosure('"')
                ->setEscape('')
                ->setEndOfLine("\n")
                ->insertAll($rows);

            // - Et l'archive est synchronisée sur le disque avant que son empreinte
            //   ne soit scellée : une coupure laisserait sinon une archive tronquée
            //   dont l'empreinte inscrite, elle, est définitive.
            $isComplete = (
                fflush($handle) &&
                fsync($handle) &&
                ftell($handle) === $expectedSize
            );
            if (!$isComplete) {
                throw new \RuntimeException(sprintf("Unable to write the archive `%s`.", $this->path));
            }
        } catch (\Throwable $exception) {
            fclose($handle);

            try {
                $this->filesystem->remove($temporaryPath);
            } catch (IOException) {
                // - L'échec du nettoyage ne doit pas masquer sa cause.
            }

            throw $exception;
        }
        fclose($handle);

        $this->filesystem->rename($temporaryPath, $this->path, overwrite: true);
        try {
            $this->filesystem->chmod($this->path, 0o440);
        } catch (IOException) {
            // - Une archive que le système refuse de protéger reste une archive
            //   valable : son empreinte, elle, est scellée au journal.
        }
    }

    #[\Override]
    public function exists(): bool
    {
        return is_file($this->path);
    }

    #[\Override]
    public function read(): string
    {
        $content = $this->exists() ? @file_get_contents($this->path) : false;
        if ($content === false) {
            throw new \RuntimeException(sprintf("Unable to read the archive `%s`.", $this->path));
        }
        return $content;
    }

    #[\Override]
    public function getFingerprint(): string
    {
        $fingerprint = $this->exists() ? hash_file('sha256', $this->path) : false;
        if ($fingerprint === false) {
            throw new \RuntimeException(sprintf("Unable to fingerprint the archive `%s`.", $this->path));
        }
        return $fingerprint;
    }

    #[\Override]
    public function delete(): void
    {
        $this->filesystem->remove($this->path);
    }
}
