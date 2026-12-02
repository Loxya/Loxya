<?php
declare(strict_types=1);

use DI as DependencyInjection;
use Loxya\Config\Config;
use Loxya\Console\Command;
use Loxya\Services;
use Loxya\Support\Install;
use Odan\Session\FlashInterface;
use Odan\Session\MemorySession;
use Odan\Session\PhpSession;
use Odan\Session\SessionInterface;
use Odan\Session\SessionManagerInterface;
use Psr\Container\ContainerInterface;
use Slim\HttpCache\CacheProvider;

return [
    'logger' => static function () {
        $settings = Config::get('logger', []);
        return new Services\Logger($settings);
    },

    'auth' => static function (ContainerInterface $container) {
        $authenticators = $container->get('auth.authenticators');
        return new Services\Auth($authenticators);
    },

    'events' => static fn (ContainerInterface $container) => (
        new Services\Dispatcher($container)
    ),

    'session' => static function () {
        $shouldSecureCookie = Config::isSslEnabled();
        $sessionClass = Config::getEnv() !== 'test'
            ? PhpSession::class
            : MemorySession::class;

        return new $sessionClass([
            'name' => 'LOXYA_SESSION',
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'secure' => $shouldSecureCookie,
            'cache_limiter' => 'nocache',

            // - Note: Permet la création de cookies lorsque Loxya est
            //         intégré dans des systèmes tiers (e.g. Notion).
            'cookie_samesite' => $shouldSecureCookie ? 'None' : 'Lax',
            ...(
                $shouldSecureCookie && PHP_VERSION_ID >= 80_500
                    ? ['cookie_partitioned' => true]
                    : []
            ),
        ]);
    },

    'auth.authenticators' => static function (ContainerInterface $container) {
        $authenticators = [
            $container->get(Services\Auth\JWT::class),
        ];

        if (Config::getEnv() === 'test') {
            $authenticators[] = $container->get(Services\Auth\Test::class);
        }

        return $authenticators;
    },

    'flash' => static fn (ContainerInterface $container) => (
        $container->get(SessionInterface::class)->getFlash()
    ),

    'console.commands' => static function (ContainerInterface $container) {
        $isTest = Config::getEnv() === 'test';
        $isDev = Config::getEnv() === 'development';
        $isConfigured = $isTest || Install::isConfigured();
        $isInstallComplete = $isTest || Install::isComplete();

        $allCommands = [
            Command\Setup\InstallCommand::class => true,
            Command\Cleanup\CacheCommand::class => $isConfigured,
            Command\Cleanup\DataCommand::class => $isInstallComplete,
            Command\Migrations\MigrateCommand::class => $isConfigured,
            Command\Migrations\StatusCommand::class => $isConfigured,
            Command\Migrations\RollbackCommand::class => $isConfigured,
            Command\Migrations\CreateCommand::class => $isDev && $isConfigured,
            Command\Sync\ReportingCommand::class => $isInstallComplete,
            Command\Invoicing\Journal\ClosureCommand::class => $isInstallComplete,
            Command\Invoicing\Journal\VerifyCommand::class => $isInstallComplete,
            Command\Invoicing\Journal\BreakpointCommand::class => $isInstallComplete,
            Command\Test\EmailCommand::class => $isInstallComplete,
        ];

        $commands = [];
        foreach ($allCommands as $class => $enabled) {
            if ($enabled) {
                $commands[] = $container->get($class);
            }
        }

        return $commands;
    },

    //
    // - Aliases
    //

    'i18n' => DependencyInjection\get(Services\I18n::class),
    'view' => DependencyInjection\get(Services\View::class),
    'mailer' => DependencyInjection\get(Services\Mailer::class),
    'cache' => DependencyInjection\get(Services\Cache::class),
    'cloud' => DependencyInjection\get(Services\Cloud::class),
    'monitoring' => DependencyInjection\get(Services\Monitoring::class),
    'httpCache' => DependencyInjection\get(CacheProvider::class),

    Services\Auth::class => DependencyInjection\get('auth'),
    Services\Logger::class => DependencyInjection\get('logger'),
    Services\Dispatcher::class => DependencyInjection\get('events'),
    SessionManagerInterface::class => DependencyInjection\get('session'),
    SessionInterface::class => DependencyInjection\get('session'),
    FlashInterface::class => DependencyInjection\get('flash'),
];
