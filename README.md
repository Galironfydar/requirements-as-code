# Requirements as Code

Typed requirement registry, Gherkin tag traceability, a CI compliance gate, and
generated document fragments for Symfony applications.

A requirement is a durable promise in a human document (a Statement of Work, a
contract, a spec); its acceptance criteria are executable Gherkin scenarios; the
link between them is a tag. This bundle keeps the three mechanically consistent:

- `#[Requirement('REQ-001', title: '…', section: '2.1')]` classes as a thin typed
  registry (the WHY stays in your document — deliberately no rationale metadata here)
- `@REQ-*` tags on Gherkin features/scenarios as the acceptance layer
- `#[Verifies]` for plain PHPUnit evidence, `#[Satisfies]` for implementation markers
- `requirements:compliance` — cross-references everything, emits a matrix
  (markdown + JSON) and document-ready fragments, exits non-zero on drift
- `requirements:new` / `requirements:show` — creation and chain inspection
- an optional dashboard route and a pandoc Lua filter to splice generated
  acceptance criteria into client documents

**Status: pre-release (0.x), extracted from a production Symfony 8 application.**

## Lineage

The type-first requirements approach is adapted from Stéphane Erard's writing at
[serard.dev](https://serard.dev) and the [FrenchExDev](https://github.com/FrenchExDev)
`ts-requirements` ecosystem, with deliberate departures: the typed layer is a thin
registry rather than the specification itself, Gherkin remains the client-readable
acceptance-criteria language, and the WHY tier lives in a human document upstream
of the code.

## Documentation

To be written during extraction (see the consuming application's
`specs/RequirementsAsCodePackage.md` tracker).
