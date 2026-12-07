<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Cnm1proof;

use Glpi\Security\ReAuth\InPlaceReAuthStrategy;
use Glpi\Security\ReAuth\PasswordReAuthStrategy;
use Glpi\Security\ReAuth\ReAuthManager;
use Symfony\Component\HttpFoundation\Request;

final class BoundPassword extends InPlaceReAuthStrategy
{
    private readonly PasswordReAuthStrategy $native;

    public function __construct()
    {
        $this->native = new PasswordReAuthStrategy();
    }

    public function isAvailable(int $users_id, int $entities_id = 0): bool
    {
        return $this->pendingIntent($users_id) !== null
            && $this->native->isAvailable($users_id, $entities_id);
    }

    public function verify(int $users_id, Request $request): bool
    {
        $intent = $this->pendingIntent($users_id);
        if ($intent === null || !$this->native->isAvailable($users_id)) {
            return false;
        }

        $id = $request->request->get('cnm1proof_challenge');
        if (!is_string($id) || !hash_equals($intent['id'], $id)) {
            return false;
        }

        // GLPI's credential verifier receives the original request. Only the intent ID is read here.
        if (!$this->native->verify($users_id, $request)) {
            return false;
        }

        $_SESSION[OperationIntent::KEY]['state'] = 'verified';
        return true;
    }

    public function getLabel(): string
    {
        return $this->native->getLabel();
    }

    public function getPromptTemplate(): string
    {
        return '@cnm1proof/prompt.html.twig';
    }

    public function getPriority(): int
    {
        // Prefer this binding to the native password strategy for our target. TOTP stays above it.
        return $this->native->getPriority() + 1;
    }

    private function pendingIntent(int $users_id): ?array
    {
        $manager = ReAuthManager::getInstance();
        if ($manager->getRequestedMethod() !== 'POST' || $manager->getRequestedURL() !== ProofAccess::url('confirm')) {
            return null;
        }

        $intent = $_SESSION[OperationIntent::KEY] ?? null;
        if ($intent === null || $intent['binding']['actor'] !== $users_id) {
            return null;
        }

        $replay = $manager->getReplayData();
        $binding = ProofAccess::binding($intent['binding']['operation'], $intent['binding']['type']);
        return ($replay['action'] ?? null) === 'continue'
            && OperationIntent::matches($intent, $replay['intent'] ?? null, $binding, 'pending', time())
            ? $intent
            : null;
    }
}
