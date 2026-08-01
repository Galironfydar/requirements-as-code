<?php

namespace RacUncovered;

use RequirementsAsCode\Attribute\Requirement;
use RequirementsAsCode\RequirementDefinition;

#[Requirement('REQ-101', title: 'Nothing covers this', section: '9.9')]
final class UncoveredThing implements RequirementDefinition
{
}
