# Custom Numbering for GLPI

<!-- HEXMORTH-PROJECT-BADGES -->

[![Release](https://img.shields.io/github/v/release/hexmorth-studios/glpi-customnumbering?label=release)](https://github.com/hexmorth-studios/glpi-customnumbering/releases)
[![Status](https://img.shields.io/badge/status-stable-brightgreen)](https://github.com/hexmorth-studios/glpi-customnumbering/releases)
[![GLPI](https://img.shields.io/badge/GLPI-12.x-blue)](https://github.com/glpi-project/glpi)
[![Licence](https://img.shields.io/badge/licence-GPL--3.0%2B-green)](LICENSE)
[![Price](https://img.shields.io/badge/price-free-brightgreen)](LICENSE)

[![Downloads](https://img.shields.io/github/downloads/hexmorth-studios/glpi-customnumbering/total)](https://github.com/hexmorth-studios/glpi-customnumbering/releases)
[![Issues](https://img.shields.io/github/issues/hexmorth-studios/glpi-customnumbering)](https://github.com/hexmorth-studios/glpi-customnumbering/issues)

**[Download stable v1.0.0](https://github.com/hexmorth-studios/glpi-customnumbering/releases/download/v1.0.0/glpi-customnumbering-1.0.0.tar.gz)**

[SHA256SUMS](https://github.com/hexmorth-studios/glpi-customnumbering/releases/download/v1.0.0/SHA256SUMS) · [Release notes](https://github.com/hexmorth-studios/glpi-customnumbering/releases) · [Report an issue](https://github.com/hexmorth-studios/glpi-customnumbering/issues) · [Security reporting](https://github.com/hexmorth-studios/glpi-customnumbering/security)

<!-- END HEXMORTH-PROJECT-BADGES -->


**Developed by Hexmorth Studios**

Custom Numbering provides configurable reference numbering
for GLPI incidents, requests, changes and problems.

The plugin assigns human-readable references while preserving
GLPI's original internal numeric record IDs.

Stable version **1.0.0** uses schema version **2**.

## Compatibility

Custom Numbering declares compatibility with the **GLPI 12 major series** using `>= 12.0.0` and `< 13.0.0`. Use the latest security-patched GLPI 12 release for production.

GLPI 12.0.0, 12.0.1, 12.0.2 and 12.0.3 were verified with the qualifications below. Future GLPI 12 versions are permitted but unverified. Verification covers the exact releases, runtime combinations, and operations listed in the matrix. GLPI 12.0.3 has the broadest coverage, including official Docker and selected Apache/PHP-FPM configurations. The native-only Firefox comparison failed and remains deferred. [Verified runtime configurations](https://github.com/hexmorth-studios/glpi-customnumbering/blob/v1.0.0/docs/development/TEST_MATRIX.md#glpi-12-compatibility-policy-revision)

## Installation and plugin upgrades

1. Back up the GLPI database and application files, and verify the restore. For an upgrade, quiesce writers and deactivate Custom Numbering. Complete any required GLPI core upgrade first.
2. Verify the archive checksum with `sha256sum -c SHA256SUMS`. Extract the archive under GLPI's `plugins/` directory to create `plugins/customnumbering/`. On upgrade, replace the complete inactive plugin directory.
3. In **Setup → Plugins**, install or update Custom Numbering and activate it. The equivalent native CLI commands run from the GLPI installation directory as the application user.

       php bin/console plugin:install customnumbering --username="your-glpi-admin" --no-interaction
       php bin/console plugin:activate customnumbering --no-interaction

4. Confirm schema 2 is ready and verify existing references, settings and counters before resuming normal operation. Keep the verified backup until the upgrade is accepted. [Deployment and recovery](https://github.com/hexmorth-studios/glpi-customnumbering/blob/v1.0.0/docs/development/DEPLOYMENT.md)

## Upgrading GLPI independently

Stop writers and scheduling, verify a paired restore of the database and application (including configuration, keys, files and plugins), then follow the [GLPI core upgrade procedure](https://glpi-install.readthedocs.io/en/latest/update.html). Keep the existing Custom Numbering directory intact. During the verified 12.0.2 to 12.0.3 upgrade, GLPI automatically resumed plugin execution. Check both activation and execution, compare existing references and counters, and confirm the next allocation before reopening intake. If preservation fails, keep writers stopped and restore the matching application and database together.

## Numbering configuration

Open **Tools → Custom Numbering → Configuration**. Incidents, requests, changes and problems have independent sequences. Choose the mode, prefix (including any separator), width and initial sequence number for each type. In Advanced mode, the minimum eligible GLPI ID is separate from the initial sequence number. The preview helps you verify the format before enabling numbering.

A series remains editable until its first reference is issued or reserved. You can enable or disable allocation independently. Custom references preserve GLPI's internal numeric IDs.

## Historical Numbering and Reset Numbering

Historical Numbering previews and reserves a reviewed set of eligible records. Use **Setup → Automatic actions** to check the `HistoricalNumbering` action. New installs register it for CLI execution every 60 seconds. Run GLPI's `front/cron.php` as the application user every minute, or use the scheduler supplied by your GLPI deployment. Existing installations keep their configured action settings. [GLPI automatic actions](https://help.glpi-project.org/documentation/modules/configuration/crontasks)

Start New Series keeps previous references and starts a distinct sequence. Review the proposed changes and confirm with your native GLPI password for Start New Series and Reset Numbering.

Reset Numbering can reassign at most **9,500 eligible mappings per operation**, including the combined scope. Preview the affected records, use a maintenance window, and rehearse with representative data. The limit does not guarantee acceptable lock duration for your workload. [Reset operating guidance](https://github.com/hexmorth-studios/glpi-customnumbering/blob/v1.0.0/docs/development/DEPLOYMENT.md#operating-large-numbering-changes)

## Uninstallation and limitations

Deactivation and native uninstall retain numbering configurations, counters, references and audit history. Reinstallation uses the retained data. Back up before uninstalling and use the supported Reset Numbering flow if reassignment is required.

Existing unnumbered records require an explicit Historical Numbering operation. Manual overrides, per-entity or annual sequences, asset numbering and arbitrary ITIL subtypes are outside the current scope.

## Support and licence

Report reproducible bugs with the plugin version, GLPI version, database version and sanitised steps. Keep credentials and private records out of reports. [GitHub Issues](https://github.com/hexmorth-studios/glpi-customnumbering/issues)

Report security vulnerabilities privately. [Security policy](SECURITY.md)

Custom Numbering is developed by [Hexmorth Studios](https://github.com/hexmorth-studios) and licensed GPL-3.0-or-later. See [LICENSE](LICENSE). Contributors can consult [CONTRIBUTING.md](CONTRIBUTING.md).
