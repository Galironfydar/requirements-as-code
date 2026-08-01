<?php

namespace RacFixtures\Requirements;

use RequirementsAsCode\Attribute\Requirement;
use RequirementsAsCode\RequirementDefinition;

// Deliberately uses the deprecated sowSection alias to lock BC behaviour.
#[Requirement('REQ-002', title: 'Background job', sowSection: '2.2')]
final class PhpunitOnly implements RequirementDefinition
{
}
