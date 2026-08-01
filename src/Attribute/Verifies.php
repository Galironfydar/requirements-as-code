<?php

namespace RequirementsAsCode\Attribute;

/**
 * Marks a plain PHPUnit test (class or method) as verification evidence for a
 * requirement, so non-Gherkin coverage lands in the compliance matrix
 * (see README). Gherkin scenarios remain the
 * client-readable acceptance criteria — a requirement covered only by
 * #[Verifies] tests is reported with a warning, not an error.
 *
 * Convention: also add PHPUnit's #[Group('rac')] so `composer rac` picks the
 * test up without running the whole suite.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class Verifies
{
    public function __construct(
        public readonly string $requirementId,
    ) {
    }
}
