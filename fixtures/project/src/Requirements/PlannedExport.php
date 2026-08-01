<?php

namespace RacFixtures\Requirements;

use RequirementsAsCode\Attribute\Requirement;
use RequirementsAsCode\RequirementDefinition;

#[Requirement('REQ-003', title: 'Future export', section: '3.1', planned: true)]
final class PlannedExport implements RequirementDefinition
{
}
