<?php

namespace RacDup;

use RequirementsAsCode\Attribute\Requirement;
use RequirementsAsCode\RequirementDefinition;

#[Requirement('REQ-201', title: 'Declared once')]
final class FirstDeclaration implements RequirementDefinition
{
}
