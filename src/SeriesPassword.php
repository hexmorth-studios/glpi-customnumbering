<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use Glpi\Security\ReAuth\InPlaceReAuthStrategy;
use Glpi\Security\ReAuth\PasswordReAuthStrategy;
use Glpi\Security\ReAuth\ReAuthManager;
use Symfony\Component\HttpFoundation\Request;

final class SeriesPassword extends InPlaceReAuthStrategy
{
    private readonly PasswordReAuthStrategy $native;

    public function __construct()
    {
        $this->native = new PasswordReAuthStrategy();
    }

    public function isAvailable(int $users_id, int $entities_id = 0): bool
    {
        return $this->pending($users_id) !== null && $this->native->isAvailable($users_id, $entities_id);
    }

    public function verify(int $users_id, Request $request): bool
    {
        $intent = $this->pending($users_id);
        $challenge = $request->request->all()['cn_series_challenge'] ?? null;
        if ($intent === null || !is_string($challenge) || !hash_equals($intent['id'], $challenge)
            || !$this->native->isAvailable($users_id) || !$this->native->verify($users_id, $request)) {
            return false;
        }
        $_SESSION[SeriesIntent::KEY]['state'] = 'verified';
        return true;
    }

    public function getLabel(): string
    {
        return $this->native->getLabel();
    }

    public function getPromptTemplate(): string
    {
        return '@customnumbering/series-password.html.twig';
    }

    public function getPriority(): int
    {
        return $this->native->getPriority() + 1;
    }

    private function pending(int $actor): ?array
    {
        global $DB, $kernel;
        $manager = ReAuthManager::getInstance();
        $intent = $_SESSION[SeriesIntent::KEY] ?? null;
        if ($intent === null || $intent['binding']['actor'] !== $actor || $manager->getRequestedMethod() !== 'POST') {
            return null;
        }

        $expectedUrl = AdminAccess::seriesUrl();
        $requestedUrl = $manager->getRequestedURL();
        if ($requestedUrl !== $expectedUrl) {
            // GLPI 12.0.0 stores an absolute replay URL. Require the current request's exact origin.
            $request = $kernel->getMainRequest();
            if (version_compare(GLPI_VERSION, '12.0.1', '>=') || !$request instanceof Request
                || $requestedUrl !== $request->getSchemeAndHttpHost() . $expectedUrl) {
                return null;
            }
        }

        $replay = $manager->getReplayData();
        return ($replay['action'] ?? null) === 'confirm'
            && SeriesIntent::matches($intent, $replay['intent'] ?? null, 'pending')
            && ($intent['binding']['action'] === HistoricalNumbering::KIND
                ? AdminAccess::canRunHistorical($DB)
                : AdminAccess::canManageSeries($DB)) ? $intent : null;
    }
}
