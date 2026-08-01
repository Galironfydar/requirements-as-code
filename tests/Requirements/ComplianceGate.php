<?php

namespace RequirementsAsCode\Tests\Requirements;

use RequirementsAsCode\Attribute\Criterion;
use RequirementsAsCode\Attribute\Requirement;
use RequirementsAsCode\RequirementDefinition;

#[Requirement('RAC-002', title: 'Compliance gate')]
#[Criterion('Dangling tags, duplicates and uncovered requirements fail the gate per policy')]
#[Criterion('planned and manual requirements are exempt and reported distinctly')]
final class ComplianceGate implements RequirementDefinition
{
}
