# Contributing to Custom Numbering

Thank you for your interest in contributing.

Custom Numbering is an open-source GLPI plugin
maintained by Hexmorth Studios.

## Reporting defects

Before reporting a defect, check the existing GitHub
issues.

Provide:

- Plugin version.
- GLPI version.
- Database version.
- Steps to reproduce.
- Expected behaviour.
- Actual behaviour.
- Relevant sanitised diagnostics.

Follow SECURITY.md for security vulnerabilities.

## Development workflow

- Use the develop branch as the development baseline.
- Create a focused branch for your proposed change.
- Keep unrelated changes out of the same contribution.
- Include or update regression tests where appropriate.
- Explain the reason for the proposed change.
- Submit changes for maintainer review.

## Reference integrity requirements

Contributions must preserve the following design
principles:

- GLPI internal numeric IDs remain unchanged.
- Issued custom references remain immutable.
- Record types maintain independent sequences.
- Configuration locking must not be bypassed.
- Uninstallation must preserve numbering data.
- Database changes must preserve historical references.
- Unsupported reset or backfill behaviour must not
  be introduced without an approved design change.

## Testing

Use an isolated, disposable GLPI development environment.

Never execute integration tests against a production
GLPI database.

Some development tests require specific database
fixtures or synthetic records. Review each test's
prerequisites before execution.

Run relevant tests before submitting changes and
describe the results in your contribution.

## Code and documentation

Follow existing project conventions.

Keep installation instructions and compatibility
claims accurate.

Do not commit credentials, database exports, local
backups or environment-specific secrets.

## Licensing

By contributing, you agree that your contribution
may be distributed under the project's
GPL-3.0-or-later licence.

Only submit material that you have the right
to contribute under these terms.
