<?php

namespace RacFixtures\Requirements;

use RequirementsAsCode\Attribute\Criterion;
use RequirementsAsCode\Attribute\Requirement;
use RequirementsAsCode\RequirementDefinition;

#[Requirement('REQ-001', title: 'Covered login', section: '1.1')]
#[Criterion('Valid login works')]
final class CoveredLogin implements RequirementDefinition
{
}
