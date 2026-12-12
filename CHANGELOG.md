# Changelog

This file records notable changes to Custom Numbering.

## 1.0.0 — 2026-12-12

- First stable release for GLPI 12.x. Verified GLPI 12.0.0 through 12.0.3 with the documented runtime qualifications. Use the latest security-patched GLPI 12 release.
- Manage independent sequences, review audit history, schedule Historical Numbering and start new series. Reset Numbering supports up to 9,500 eligible mappings per operation across the selected scope.
- Preserve schema 2 and the accepted RC.3 runtime. Fix saving after exhaustion, retaining rejected form values and refreshing profile rights after upgrades.
- Verify an independent GLPI 12.0.2 to 12.0.3 upgrade with RC.3, including automatic plugin execution recovery and subsequent allocation.

## 0.9.0-rc.3 — unpublished release candidate

- Refresh GLPI's cached profile rights after registering new Custom Numbering permissions. Administrators signed in during a beta upgrade can use Operations, Audit Logs and series actions on the next request.
- Preserve existing grants, native password confirmation, schema version 2, and the declared GLPI 12 range.

## 0.9.0-rc.2 — unpublished release candidate

- Declare GLPI major-series compatibility from 12.0.0 inclusive to 13.0.0 exclusive. List verified versions separately and recommend the latest security-patched GLPI 12 release.
- Keep the password challenge bound to the reviewed operation on GLPI 12.0.0, whose native replay URL is absolute.
- Retain schema version 2, the existing numbering behaviour, and the 9,500-mapping Reset Numbering limit.

## 0.9.0-rc.1 — unpublished release candidate

- Package the GLPI 12.0.3 candidate with schema version 2 and the existing 9,500-mapping Reset Numbering ceiling.
- Record owner acceptance of all 18 visual and functional checks on the dedicated GLPI 12.0.2 test deployment of 0.9.0-beta.1. Production compatibility remains GLPI 12.0.3.
- Carry forward the accepted compatibility, scalability and lifecycle qualifications. The native-only Firefox comparison failed and remains deferred.

## 0.9.0-beta.1 — internal verification

- Record owner acceptance of the GLPI 12.0.3 compatibility matrix. Official Docker, sandboxed Chromium and plugin-enabled Firefox passed. The native-only Firefox comparison remains deferred.
- Advance the internal version to 0.9.0-beta.1 with schema version 2. Verify fresh installation, upgrade from the published beta and numbering retention across uninstall and reinstall on GLPI 12.0.3.

## 0.9.0-alpha.2 — internal verification

- Enforce a 9,500-mapping maximum for selected and all-type Reset Numbering through the shared preview and transactional confirmation plan.
- Keep the existing eligibility, namespace protection, atomic writes and schema version 2.
- M6-C corrects MySQL idle-session detection, timestamp default inspection and historical JSON settings comparison. Corrects the GLPI version metadata to admit stable 12.0.3 using the exclusive upper bound 12.0.4.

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
