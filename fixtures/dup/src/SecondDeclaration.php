<?php

namespace RacDup;

use RequirementsAsCode\Attribute\Requirement;
use RequirementsAsCode\RequirementDefinition;

#[Requirement('REQ-201', title: 'Declared twice')]
final class SecondDeclaration implements RequirementDefinition
{
}
