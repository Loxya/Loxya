<?php
declare(strict_types=1);

namespace Loxya\Console;

use DI\Container;
use Loxya\Config\Config;
use Loxya\Console\Command\Core\HelpCommand;
use Loxya\Console\Command\Core\ListCommand;
use Loxya\Kernel;
use Loxya\Services\I18n;
use Loxya\Services\Monitoring;
use Loxya\Support\Install;
use Symfony\Component\Console\Application as BaseApplication;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\CommandNotFoundException;
use Symfony\Component\Console\Exception\ExceptionInterface as ConsoleExceptionInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

final class App extends BaseApplication
{
    use Concerns\ConfiguresPrompts;

    /**
     * Code de sortie signalant qu'une commande est introuvable alors que
     * l'installation (ou la mise à jour) de l'application n'est pas terminée.
     */
    public const int EXIT_INSTALL_INCOMPLETE = 75;

    private Container $container;

    private bool $commandsRegistered = false;

    /** @var \Throwable[] */
    private array $registrationErrors = [];

    public function __construct()
    {
        $this->container = Kernel::boot()->getContainer();

        parent::__construct('Loxya', Config::getVersion());
    }

    #[\Override]
    public function doRun(InputInterface $input, OutputInterface $output): int
    {
        $this->registerCommands();

        if ($this->registrationErrors) {
            $this->renderRegistrationErrors($input, $output);
        }

        $this->configurePrompts($input, $output);

        // - Une partie des commandes n'est disponible qu'une fois l'installation terminée :
        //   on le signale via un code de sortie dédié, que les tâches planifiées peuvent ignorer.
        if (Config::getEnv() !== 'test' && !Install::isComplete()) {
            try {
                $input->bind($this->getDefinition());
            } catch (ConsoleExceptionInterface) {
                // - La validation complète est faite plus tard, une fois la commande connue.
            }

            $name = $this->getCommandName($input);
            if ($name !== null) {
                try {
                    $this->find($name);
                } catch (CommandNotFoundException $e) {
                    $message = implode(PHP_EOL, [
                        $e->getMessage(),
                        "",
                        "L'installation (ou la mise à jour) de l'application n'est pas terminée :",
                        "certaines commandes ne sont pas disponibles tant que ce n'est pas le cas.",
                    ]);
                    throw new CommandNotFoundException($message, [], self::EXIT_INSTALL_INCOMPLETE);
                }
            }
        }

        return parent::doRun($input, $output);
    }

    #[\Override]
    public function renderThrowable(\Throwable $e, OutputInterface $output): void
    {
        // - Si ce n'est pas une erreur propre à la console (e.g. commande inconnue),
        //   on capture l'exception pour le monitoring (remontée uniquement si le
        //   monitoring est activé).
        if (!$e instanceof ConsoleExceptionInterface) {
            $monitoring = $this->container->get(Monitoring::class);
            if ($monitoring->isEnabled()) {
                $monitoring->captureException($e);
            }
        }
        parent::renderThrowable($e, $output);
    }

    #[\Override]
    public function find(string $name): Command
    {
        $this->registerCommands();

        return parent::find($name);
    }

    #[\Override]
    public function get(string $name): Command
    {
        $this->registerCommands();

        return parent::get($name);
    }

    /**
     * @return Command[]
     */
    #[\Override]
    public function all(?string $namespace = null): array
    {
        $this->registerCommands();

        return parent::all($namespace);
    }

    #[\Override]
    public function addCommand(callable|Command $command): ?Command
    {
        $this->registerCommands();

        return parent::addCommand($command);
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes internes.
    // -
    // ------------------------------------------------------

    #[\Override]
    protected function doRunCommand(Command $command, InputInterface $input, OutputInterface $output): int
    {
        if (!$command instanceof ListCommand) {
            if ($this->registrationErrors) {
                $this->renderRegistrationErrors($input, $output);
                $this->registrationErrors = [];
            }

            return parent::doRunCommand($command, $input, $output);
        }

        $returnCode = parent::doRunCommand($command, $input, $output);

        if ($this->registrationErrors) {
            $this->renderRegistrationErrors($input, $output);
            $this->registrationErrors = [];
        }

        return $returnCode;
    }

    #[\Override]
    protected function getDefaultInputDefinition(): InputDefinition
    {
        $translate = function (string $key): string {
            /** @var I18n $i18n */
            $i18n = $this->container->get('i18n');
            return $i18n->translate(sprintf('console.global-args.%s', $key));
        };

        return new InputDefinition([
            new InputArgument('command', InputArgument::REQUIRED, $translate('command')),
            new InputOption('--env', '-e', InputOption::VALUE_REQUIRED, $translate('env'), Config::getEnv()),
            new InputOption('--help', '-h', InputOption::VALUE_NONE, $translate('help')),
            new InputOption('--quiet', '-q', InputOption::VALUE_NONE, $translate('quiet')),
            new InputOption('--version', '-V', InputOption::VALUE_NONE, $translate('version')),
        ]);
    }

    #[\Override]
    protected function getDefaultCommands(): array
    {
        return [
            new HelpCommand(),
            new ListCommand(),
        ];
    }

    protected function registerCommands(): void
    {
        if ($this->commandsRegistered) {
            return;
        }
        $this->commandsRegistered = true;

        if ($this->container->has('console.commands')) {
            foreach ($this->container->get('console.commands') as $command) {
                try {
                    $this->addCommand($command);
                } catch (\Throwable $e) {
                    $this->registrationErrors[] = $e;
                }
            }
        }
    }

    protected function renderRegistrationErrors(InputInterface $input, OutputInterface $output): void
    {
        if ($output instanceof ConsoleOutputInterface) {
            $output = $output->getErrorOutput();
        }

        (new SymfonyStyle($input, $output))->warning('Some commands could not be registered:');

        foreach ($this->registrationErrors as $error) {
            $this->doRenderThrowable($error, $output);
        }
    }
}
