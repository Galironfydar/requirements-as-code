<?php

namespace RacFixtures\Requirements;

use RequirementsAsCode\Attribute\Requirement;
use RequirementsAsCode\RequirementDefinition;

#[Requirement('REQ-004', title: 'Accessibility evidence', section: '4.1', verification: 'manual')]
final class ManualAccessibility implements RequirementDefinition
{
}
