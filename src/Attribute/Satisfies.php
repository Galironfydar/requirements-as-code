<?php

namespace RequirementsAsCode\Attribute;

/**
 * Records which implementation code realises a requirement. Informational in v1 —
 * shown in the compliance matrix, not enforced (the package README, §10 Q1).
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class Satisfies
{
    public function __construct(
        public readonly string $requirementId,
    ) {
    }
}
