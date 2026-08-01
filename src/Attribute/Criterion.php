<?php

namespace RequirementsAsCode\Attribute;

/**
 * Summary line for the compliance matrix — NOT the acceptance criterion itself; the
 * authoritative criteria are the @REQ-tagged Gherkin scenarios (the package README).
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final class Criterion
{
    public function __construct(
        public readonly string $summary,
    ) {
    }
}
