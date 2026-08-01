<?php

namespace RequirementsAsCode\Behat;

use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\PantherTestCase;

/**
 * Exposes Panther's web-server + Chrome client lifecycle (protected in the
 * PHPUnit-oriented PantherTestCase) to Behat contexts. Foundry boot/reset lives
 * in PantherFoundryContext, not here.
 */
final class PantherBridge extends PantherTestCase
{
    public static function client(): Client
    {
        return self::createPantherClient(['browser' => 'chrome']);
    }
}
