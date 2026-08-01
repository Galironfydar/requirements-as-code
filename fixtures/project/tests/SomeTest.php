<?php

namespace RacFixtures\Tests;

use RequirementsAsCode\Attribute\Verifies;

#[Verifies('REQ-002')]
final class SomeTest
{
    #[Verifies('REQ-997')]
    public function testDangling(): void
    {
    }
}
