# Security policy

## Supported versions

Security reports are accepted for the latest published
version of Custom Numbering.

Beta releases are intended for evaluation and do not
carry a guaranteed security maintenance period.

## Reporting a vulnerability

Do not publicly disclose an unpatched vulnerability
through a GitHub issue.

Use GitHub's private vulnerability reporting feature
if it is enabled for this repository.

If private vulnerability reporting is unavailable,
open a general issue requesting a private reporting
channel. Do not include vulnerability details in
that public issue.

A useful private vulnerability report includes:

- Custom Numbering version.
- GLPI and database versions.
- Description of the security issue.
- Reproduction steps.
- Potential security impact.
- Suggested mitigation, if available.

Do not include production credentials, confidential
customer data or unnecessary personal information.

## Responsible disclosure

Please allow the maintainers a reasonable opportunity
to investigate and address reported vulnerabilities
before public disclosure.

No guaranteed response or remediation timeframe is
provided for this community-maintained project.

## Deployment guidance

- Keep GLPI and its dependencies updated.
- Restrict plugin configuration to authorised
  administrators.
- Back up the GLPI database before lifecycle operations.
- Test new releases in a non-production environment.
- Obtain distribution archives from the project's
  official GitHub Releases page.
