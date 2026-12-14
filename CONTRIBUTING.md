# Contributing

Thanks for taking a look at `kalle/pdf`.

This project is intentionally small and strict at the alpha stage. Contributions are welcome, but changes should preserve a narrow public API, deterministic behavior where practical and a clean separation between public classes and PDF serialization internals.

## Local Setup

```bash
composer install
composer test
php examples/hello_world.php
```

The example writes `examples/hello_world.pdf`.

## Docker

`compose.yml` provides `php83` and `php84` with the required extensions and Composer, for example `docker compose run --rm php83 composer test`.

Run `composer update` through `php83`, never on a newer PHP: the lock file has to install on PHP 8.3, which is what the CI matrix checks.

## Contribution Expectations

- Use PHP 8.3+ features deliberately and keep `declare(strict_types=1);` everywhere.
- Keep the public API small and explicit. Avoid magic arrays in public entry points.
- Prefer small value objects and domain-specific exceptions over generic runtime errors.
- Keep raw PDF syntax generation inside the internal writer and content layers.
- Do not add external PDF generation or manipulation libraries.
- Do not broaden feature scope casually. Unsupported behavior should stay explicit.
- Add or update PHPUnit coverage for every change. User-visible behavior needs tests.
- Update `README.md`, `docs/` and examples when public behavior changes.
- Preserve deterministic output where reasonable. If serialized bytes change intentionally, update fixtures and explain why in the change.

## Scope Boundaries

Good alpha-stage contributions:

- validation and exception improvements
- small API clarifications
- internal refactors that keep behavior stable
- tests, fixtures and documentation fixes
- incremental PDF features that match the documented scope

Changes that need stronger justification:

- public API expansion
- automatic layout behavior
- new runtime dependencies
- support claims for partially implemented formats or standards

## Pull Request Notes

- Keep patches focused. Small, reviewable steps are preferred.
- Describe behavioral changes concretely.
- Call out unsupported or intentionally deferred cases rather than implying silent support.
- If a change affects generated output, mention whether the change is deterministic and which fixtures changed.
