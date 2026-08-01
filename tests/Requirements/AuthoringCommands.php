<?php

namespace RequirementsAsCode\Tests\Requirements;

use RequirementsAsCode\Attribute\Criterion;
use RequirementsAsCode\Attribute\Requirement;
use RequirementsAsCode\RequirementDefinition;

#[Requirement('RAC-003', title: 'Authoring commands')]
#[Criterion('requirements:new allocates ids and stamps definition + feature stub')]
#[Criterion('requirements:show renders the full chain for one requirement')]
final class AuthoringCommands implements RequirementDefinition
{
}
