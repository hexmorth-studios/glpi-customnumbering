# Changelog

This file records notable changes to Custom Numbering.

## 0.9.0-alpha.2 — internal verification

- Enforce a 9,500-mapping maximum for selected and all-type Reset Numbering through the shared preview and transactional confirmation plan.
- Keep the existing eligibility, namespace protection, atomic writes and schema version 2.
- M6-C corrects MySQL idle-session detection, timestamp default inspection and historical JSON settings comparison. Corrects the GLPI version metadata to admit stable 12.0.3 using the exclusive upper bound 12.0.4. The beta compatibility gate remains open.

## 0.9.0-alpha.1 — internal verification

- Follow GLPI account validity dates when checking access to protected operations and audit history.
- Register newly created Historical Numbering automatic actions in CLI mode at one-minute intervals. Preserve the full task configuration for existing installations.
- Retain Custom Numbering database schema version 2.

## 0.1.1-beta.1

First planned public beta release.

### Added

- Independent reference numbering for incidents,
  requests, changes and problems.
- Configurable prefixes, number widths, initial sequence
  numbers and minimum eligible GLPI record IDs.
- Live configuration previews.
- Immutable custom reference allocation.
- Native GLPI creation-hook integration.
- Configuration locking after reference allocation begins.
- Custom reference search and display integrations.
- Reference Tab integration.
- Development regression tests.

### Fixed

- Use GLPI 12-compatible TIMESTAMP storage for reference
  creation dates on fresh installations.
- Safely migrate supported legacy DATETIME definitions
  while preserving existing numbering data and dates.
- Refuse unsafe historical date conversions rather than
  silently altering existing reference records.
- Avoid introducing deprecated datetime schema warnings
  into a healthy GLPI installation.

### Verified

- Reference formatting and configuration validation.
- Configuration conflict and locking policies.
- Independent sequence allocation.
- Eligibility threshold handling for all four record types.
- Historical reference preservation.
- Installation and schema upgrade behaviour.
- Activation, deactivation and reactivation.
- Uninstallation and reinstallation with numbering
  table and data preservation.

### Compatibility

- Target: GLPI 12.0.x.
- Tested: GLPI 12.0.2 and MariaDB 11.8.

### Known limitations

- No bulk historical reference backfill.
- No sequence reset or new-series operation.
- No manual reference override.
- No entity-specific or annual numbering sequences.
- No asset numbering.
- Full declared GLPI compatibility range not tested.

### Distribution

- Published by Hexmorth Studios.
- Licensed under GPL-3.0-or-later.
- Public beta distribution planned through GitHub Releases.

## Earlier development versions

The 0.1.0-dev and 0.1.1-dev versions were internal
development versions, not public releases.
