<?php

namespace RequirementsAsCode\Attribute;

/**
 * Declares a requirement. IDs are opaque and stable (never reused); the mapping
 * to the governing document (SOW, contract, spec) lives only in `section`.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class Requirement
{
    public readonly ?string $section;

    /**
     * @param ?string $section      Section of the governing document, e.g. '2.3.1'
     * @param string  $verification 'automated' requirements need >= 1 tagged scenario or
     *                              #[Verifies] test; 'manual' ones (e.g. WCAG evidence)
     *                              appear in the matrix without that gate
     * @param bool    $planned      Declared but not yet built (greenfield): exempt from
     *                              the uncovered gate, reported distinctly
     * @param ?string $sowSection   Deprecated alias of $section
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        ?string $section = null,
        public readonly string $verification = 'automated',
        public readonly bool $planned = false,
        ?string $sowSection = null,
    ) {
        $this->section = $section ?? $sowSection;
    }
}
