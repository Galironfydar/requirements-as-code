<?php

namespace RequirementsAsCode\Tests\Requirements;

use RequirementsAsCode\Attribute\Criterion;
use RequirementsAsCode\Attribute\Requirement;
use RequirementsAsCode\RequirementDefinition;

#[Requirement('RAC-001', title: 'Attribute and Gherkin scanning')]
#[Criterion('Requirement, Satisfies and Verifies attributes are collected from configured trees')]
#[Criterion('Feature tags map scenarios to requirements; JUnit results resolve to both formats')]
final class AttributeScanning implements RequirementDefinition
{
}
