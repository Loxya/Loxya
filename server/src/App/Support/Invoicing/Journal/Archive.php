<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing\Journal;

use Loxya\Config\Config;
use Loxya\Models\InvoiceJournalEntry;
use Loxya\Support\Invoicing\Journal\Archive\FakeProvider;
use Loxya\Support\Invoicing\Journal\Archive\FileProvider;
use Loxya\Support\Invoicing\Journal\Archive\ProviderInterface;
use Loxya\Support\Period;

/** L'archive d'une période clôturée. */
final class Archive
{
    /** Les colonnes du fichier d'archive. */
    private const array COLUMNS = [
        'id',
        'previous_signature',
        'type',
        'date',
        'periodicity',
        'invoice_id',
        'invoice_payment_id',
        'author_name',
        'data',
        'author_id',
        'signature',
    ];

    /** Le nom du fichier d'archive. */
    public readonly string $name;

    /** Le stockage dans lequel l'archive est conservée. */
    private readonly ProviderInterface $provider;

    private function __construct(ClosurePeriod $periodicity, string $name)
    {
        $this->name = $name;

        $path = $periodicity->value . DS . $name;
        $this->provider = Config::getEnv() !== 'test'
            ? new FileProvider($path)
            : new FakeProvider($path);
    }

    /**
     * Écrit l'archive.
     *
     * @param iterable<InvoiceJournalEntry> $entries Les écritures de la période.
     */
    public function write(iterable $entries): void
    {
        $rows = static function () use ($entries): \Generator {
            yield static::COLUMNS;

            foreach ($entries as $entry) {
                yield [
                    $entry->id,
                    $entry->previous_signature,
                    $entry->type,
                    $entry->date->format('Y-m-d H:i:s'),
                    $entry->periodicity,
                    $entry->invoice_id,
                    $entry->invoice_payment_id,
                    $entry->author_name,
                    Chain::canonicalize($entry->data),
                    $entry->author_id,
                    $entry->signature,
                ];
            }
        };
        $this->provider->write($rows());
    }

    /**
     * L'archive a-t-elle été écrite ?
     *
     * @return bool `true` si l'archive existe, `false` sinon.
     */
    public function exists(): bool
    {
        return $this->provider->exists();
    }

    /**
     * Retourne le contenu de l'archive.
     *
     * @return string Le contenu de l'archive.
     *
     * @throws \RuntimeException Si l'archive est introuvable ou illisible.
     */
    public function read(): string
    {
        return $this->provider->read();
    }

    /**
     * Retourne l'empreinte de l'archive.
     *
     * @return string L'empreinte de l'archive.
     *
     * @throws \RuntimeException Si l'archive est introuvable ou illisible.
     */
    public function getFingerprint(): string
    {
        return $this->provider->getFingerprint();
    }

    /** Supprime l'archive. */
    public function delete(): void
    {
        $this->provider->delete();
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes utilitaires
    // -
    // ------------------------------------------------------

    /**
     * Retourne l'archive d'une période, dont elle tire son nom.
     *
     * @param ClosurePeriod $periodicity La périodicité de la clôture.
     * @param Period        $period      La période clôturée.
     *
     * @return static L'archive de la période, qu'elle ait déjà été écrite ou non.
     */
    public static function of(ClosurePeriod $periodicity, Period $period): static
    {
        $label = $periodicity->format($period->getStartDate());
        return new static($periodicity, sprintf('%s.csv', $label));
    }

    /**
     * Retourne une archive déjà écrite, depuis le nom qu'elle porte.
     *
     * @param ClosurePeriod $periodicity La périodicité de la clôture.
     * @param string        $name        Le nom du fichier d'archive.
     *
     * @return static L'archive concernée.
     */
    public static function named(ClosurePeriod $periodicity, string $name): static
    {
        return new static($periodicity, basename($name));
    }
}
