<?php
declare(strict_types=1);

namespace Loxya\Console\Command\Invoicing\Journal;

use Loxya\Models\InvoiceJournalEntry;
use Loxya\Support\Invoicing\Journal\Breakpoint;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use function Laravel\Prompts\confirm;
use function Laravel\Prompts\text;

#[AsCommand(name: 'invoicing:journal:breakpoint')]
final class BreakpointCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setDescription("Déclare un point de rupture du chaînage du journal de facturation.")
            ->addOption(
                name: 'reason',
                mode: InputOption::VALUE_REQUIRED,
                description: "La raison pour laquelle la chaîne a été rompue.",
            )
            ->setHelp(implode(PHP_EOL, [
                "Permet d'acter une rupture irréversible de la chaîne de",
                "signatures du journal de facturation.",
                "",
                "Cette action n'est mise à disposition que pour gérer une impossibilité",
                "définitive de continuer le chaînage d'origine et ne devrait être",
                "utilisée qu'en dernier recours.",
                "",
                "<info>bin/console invoicing:journal:breakpoint</info>",
                "<info>bin/console invoicing:journal:breakpoint --reason=\"...\"</info>",
            ]));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var InvoiceJournalEntry|null $latest */
        $latest = InvoiceJournalEntry::query()
            ->orderBy('id', \SortDirection::Descending)
            ->first();

        if ($latest === null) {
            $output->writeln("<error>Le journal de facturation est vide.</error>");
            return Command::INVALID;
        }

        $reason = trim((string) $input->getOption('reason'));
        if ($reason === '') {
            $reason = trim(text(
                label: "Pour quelle raison la chaîne a-t-elle été rompue ?",
                hint: "Ce motif sera conservé avec le point de rupture.",
            ));
        }
        if ($reason === '') {
            $output->writeln(sprintf('<error>%s</error>', implode([
                "Veuillez indiquer un motif de rupture de la chaîne, ",
                "celui-ci sera conservé avec le point de rupture.",
            ])));
            return Command::INVALID;
        }

        $output->writeln([
            "<comment>Vous vous apprêtez à déclarer un point de rupture du chaînage.</comment>",
            "",
            sprintf("  Motif : %s", $reason),
            "",
            "Cette déclaration est définitive et restera inscrite au journal.",
            "La continuité avec les précédentes écritures ne pourra plus être certifiée.",
        ]);

        $isConfirmed = confirm(
            label: "Confirmez-vous la déclaration de ce point de rupture ?",
            default: false,
            yes: "Oui",
            no: "Non",
        );
        if (!$isConfirmed) {
            $output->writeln("<comment>Annulé, rien n'a été inscrit.</comment>");
            return Command::SUCCESS;
        }

        $breakpoint = new Breakpoint($reason, $latest);
        $entry = InvoiceJournalEntry::addEntry($breakpoint);

        $output->writeln(sprintf('<info>%s</info>', implode([
            sprintf("Point de rupture déclaré, inscrit au journal sous le n° %d.", $entry->id),
        ])));
        return Command::SUCCESS;
    }
}
