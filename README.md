# Requirements as Code

[![CI](https://github.com/gavinerickson/requirements-as-code/actions/workflows/ci.yml/badge.svg)](https://github.com/gavinerickson/requirements-as-code/actions/workflows/ci.yml)

Typed requirement registry, Gherkin tag traceability, a CI compliance gate, and
generated document fragments for Symfony applications.

**The idea:** a requirement is a durable *promise* in a human document — a Statement of
Work, a contract, a spec. Its acceptance criteria are executable Gherkin scenarios. The
link between them is a tag. This bundle keeps document, criteria and test results
mechanically consistent: drift fails the build, and the client-facing document's
acceptance appendix is generated from the same artifacts the test suite executes.

```
document §2.3  →  #[Requirement('REQ-012')]  →  @REQ-012 tagged scenario  →  test result
                        (the registry)              (the criteria)          (the proof)
                                    ↓ requirements:compliance ↓
                 compliance matrix · document fragments · dashboard · CI gate
```

**Status: pre-release (0.x).** Extracted from a production Symfony 8 application;
supports Symfony 6.4+, 7.x and 8.x. APIs may still move.

## Install

```bash
composer require gavinerickson/requirements-as-code
```

Until the package is on Packagist, consume it as a VCS repository:

```json
{
    "repositories": [{ "type": "vcs", "url": "https://github.com/gavinerickson/requirements-as-code" }],
    "require": { "gavinerickson/requirements-as-code": "dev-master" }
}
```

Symfony Flex registers `RequirementsAsCode\RequirementsAsCodeBundle` automatically.

## Quick start

1. **Configure** (`config/packages/requirements_as_code.yaml`) — all keys optional,
   defaults shown:

```yaml
requirements_as_code:
  tag_prefix: 'REQ-'
  id_format: 'REQ-%03d'
  requirements: { dir: src/Requirements, namespace: App\Requirements }
  scan:
    source: { dir: src, namespace: 'App\' }        # #[Requirement] + #[Satisfies]
    tests:  { dir: tests, namespace: 'App\Tests\' } # #[Verifies]
  features_dir: features
  output_dir: var/requirements
  gate:
    phpunit_only: warning    # requirement covered only by PHPUnit, no Gherkin
    uncovered: error         # automated requirement with no coverage at all
  dashboard:
    enabled: true
    route: /requirements
    title: 'Requirements Compliance'
    public: false            # informational; enforce via your security.yaml
```

2. **Declare a requirement** — interactively or with flags:

```bash
bin/console requirements:new --title='Nightly export' --section='3.2' \
  --criterion='Exports run every night' --feature
```

This allocates the next free id, writes the definition class and a **header-only**
tagged feature stub — no scenario yet, so the gate stays red: the gate is the TODO list.

```php
#[Requirement('REQ-013', title: 'Nightly export', section: '3.2')]
#[Criterion('Exports run every night')]
final class NightlyExport implements RequirementDefinition {}
```

3. **Write acceptance scenarios** under the tag, in the client's language:

```gherkin
@REQ-013
Feature: Nightly export
    Scenario: The export runs on schedule
        Given ...
```

4. **Run the gate:**

```bash
vendor/bin/behat --format junit --out var/behat-junit
bin/phpunit --group rac --log-junit var/phpunit-junit.xml
bin/console requirements:compliance --junit=var/behat-junit --junit=var/phpunit-junit.xml
```

Wrap those three in a composer script (`composer rac`) with `|| true` on the two test
runners, so failures land *in the matrix* and the script's exit code is the gate's.

## The four markers

| Attribute | On | Meaning |
| :--- | :--- | :--- |
| `#[Requirement(id, title, section?, verification?, planned?)]` | requirement class | The registry entry. `verification: 'manual'` for evidence outside automation (e.g. accessibility audits); `planned: true` for declared-but-not-built (greenfield) |
| `#[Criterion('…')]` | requirement class | Summary lines for the matrix — the authoritative criteria are the tagged scenarios |
| `#[Verifies('REQ-…')]` | test class/method | Plain PHPUnit test as verification evidence. Convention: also add PHPUnit's `#[Group('rac')]` so the pipeline runs it without the whole suite |
| `#[Satisfies('REQ-…')]` | class/method | Implementation marker, informational in the matrix |

## The gate

`requirements:compliance` exits non-zero on: a dangling `@REQ-*` tag, a duplicate id, or
(policy `gate.uncovered: error`) an automated requirement with neither a tagged scenario
nor a `#[Verifies]` test. PHPUnit-only coverage warns by default (`gate.phpunit_only`) —
Gherkin remains the client-readable layer. `planned: true` requirements are always exempt
and reported distinctly, so a greenfield project's gate stays meaningful: **red means
drift, not "not built yet"**. Retrofit projects keep `uncovered: error`; greenfield
projects mark future scope `planned` (or soften the policy) and un-plan requirements as
work starts.

Outputs land in `output_dir`: `matrix.md`, machine-readable `matrix.json`, and
`features-appendix.md` — the feature files verbatim, grouped by document section.

## Inspecting

```bash
bin/console requirements:show REQ-012        # full chain; bare numbers accepted
bin/console requirements:show 12 --junit=var/behat-junit --junit=var/phpunit-junit.xml
```

## Behat / Panther support (optional)

With `behat/behat`, `symfony/panther` and `zenstruck/foundry` installed, extend the
bundled context base — it boots Foundry via its public API, resets the database per
scenario, isolates browser cookies, and provides shared browsing steps:

```php
use RequirementsAsCode\Behat\PantherFoundryContext;

final class CheckoutContext extends PantherFoundryContext { /* your steps */ }
```

Wiring (consumer side): register your contexts as services, alias Foundry's private
configuration service, and use **one context per suite** (a second base-derived context
in a suite duplicates its hooks and inherited steps):

```yaml
# config/services_test.yaml
services:
  _defaults: { autowire: true, autoconfigure: true }
  App\Tests\Behat\: { resource: '../tests/Behat/', public: true }
  Zenstruck\Foundry\Configuration: '@.zenstruck_foundry.configuration'
```

## Dashboard (optional)

With Twig available, import the route and the compliance dashboard renders
`matrix.json` at `dashboard.route`:

```yaml
# config/routes/requirements_as_code.yaml
requirements_as_code:
  resource: '@RequirementsAsCodeBundle/src/Controller/'
  type: attribute
```

The route imposes **no access control** — gate it in your `security.yaml` before any
non-development exposure.

## Document integration (pandoc)

`resources/pandoc/rac-include.lua` splices generated fragments into a Markdown document
at build time:

```markdown
<!-- rac:include ../var/requirements/features-appendix.md shift=3 -->
<!-- rac:include ../var/requirements/matrix.md shift=3 -->
```

```bash
pandoc Contract.md --reference-doc=template.docx \
  --lua-filter=vendor/gavinerickson/requirements-as-code/resources/pandoc/rac-include.lua \
  -o Contract.docx
```

The build **fails** if fragments are missing — a stale document cannot be produced.
`shift=N` demotes included headings to nest under your appendix heading.

## Package development

```bash
composer install && vendor/bin/phpunit
```

The suite is fixture-driven (no browser, no database) and self-auditing: the package's
own requirements (`RAC-*`, under `tests/Requirements/`) must carry `#[Verifies]`
coverage or `SelfAuditTest` fails. One structural rule for contributors: fixtures live
in `fixtures/`, never inside `tests/` — the scanner walking a tree re-includes
foreign-namespace files via PSR-4 filename resolution and fatals.

## Lineage

The type-first requirements approach is adapted from Stéphane Erard's writing at
[serard.dev](https://serard.dev) and the [FrenchExDev](https://github.com/FrenchExDev)
`ts-requirements` ecosystem, with deliberate departures: the typed layer is a thin
registry rather than the specification itself (no EARS statements, rationale or style
metadata in attributes — the WHY stays in a human document upstream of the code),
Gherkin is the client-readable acceptance-criteria language, and there is no code
generation: Behat's snippet generation and the red gate drive the workflow instead.

## License

MIT — see [LICENSE](LICENSE).
