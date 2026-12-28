<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Session\Middleware\StartSession;

/**
 * A request saves the whole session as it was when the request started, so one
 * that runs during a shop switch would write the previous shop back. Unless
 * the request changed the shop itself, it keeps the one that is stored now.
 */
class StartSessionKeepingShop extends StartSession
{
    private const STARTED_IN = 'session_company_id';

    protected function startSession($request, $session)
    {
        $session = parent::startSession($request, $session);
        $request->attributes->set(self::STARTED_IN, $session->get('company_id'));

        return $session;
    }

    protected function saveSession($request)
    {
        $session = $this->manager->driver();
        $startedIn = $request->attributes->get(self::STARTED_IN);

        if ($startedIn !== null && $session->get('company_id') === $startedIn) {
            $stored = clone $session;
            $stored->start();
            $session->put('company_id', $stored->get('company_id'));
        }

        parent::saveSession($request);
    }
}
