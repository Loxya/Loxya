<?php
declare(strict_types=1);

namespace Loxya\Listeners;

use Loxya\Events\LoginEvent;
use Loxya\Services\Cache;

final class LoginHandler
{
    public function handle(LoginEvent $event): void
    {
        $loggedUser = $event->user;

        //
        // - On supprime les éventuelles procédures de réinitialisation
        //   de mot de passe liées à l'adresse e-mail de l'utilisateur
        //   qui vient de se connecter.
        //

        $cache = container(Cache::class);
        $cache->deleteItem(sprintf('password-reset.code.%s', md5($loggedUser->email)));
    }
}
