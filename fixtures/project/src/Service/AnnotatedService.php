<?php

namespace RacFixtures\Service;

use RequirementsAsCode\Attribute\Satisfies;

#[Satisfies('REQ-001')]
final class AnnotatedService
{
    #[Satisfies('REQ-998')]
    public function danglingMarker(): void
    {
    }
}
