# Custom Numbering for GLPI

<!-- HEXMORTH-PROJECT-BADGES -->

[![Release](https://img.shields.io/github/v/release/hexmorth-studios/glpi-customnumbering?include_prereleases&label=release)](https://github.com/hexmorth-studios/glpi-customnumbering/releases)
[![Status](https://img.shields.io/badge/status-public%20beta-yellow)](https://github.com/hexmorth-studios/glpi-customnumbering/releases)
[![GLPI](https://img.shields.io/badge/GLPI-12.0-blue)](https://github.com/glpi-project/glpi)
[![Licence](https://img.shields.io/badge/licence-GPL--3.0%2B-green)](LICENSE)
[![Price](https://img.shields.io/badge/price-free-brightgreen)](LICENSE)

[![Downloads](https://img.shields.io/github/downloads/hexmorth-studios/glpi-customnumbering/total)](https://github.com/hexmorth-studios/glpi-customnumbering/releases)
[![Issues](https://img.shields.io/github/issues/hexmorth-studios/glpi-customnumbering)](https://github.com/hexmorth-studios/glpi-customnumbering/issues)

**[Download current beta (v0.1.1-beta.1)](https://github.com/hexmorth-studios/glpi-customnumbering/releases/download/v0.1.1-beta.1/glpi-customnumbering-0.1.1-beta.1.tar.gz)**

[Release notes](https://github.com/hexmorth-studios/glpi-customnumbering/releases) · [Report an issue](https://github.com/hexmorth-studios/glpi-customnumbering/issues) · [Security reporting](https://github.com/hexmorth-studios/glpi-customnumbering/security)

<!-- END HEXMORTH-PROJECT-BADGES -->


**Developed by Hexmorth Studios**

Custom Numbering provides configurable reference numbering
for GLPI incidents, requests, changes and problems.

The plugin assigns human-readable references while preserving
GLPI's original internal numeric record IDs.

Current published version: **0.1.1-beta.1**

Internal verification build: **0.9.0-alpha.2** (schema 2). This build limits
Reset Numbering to 9,500 eligible mappings in the selected scope, including
all types combined. Plan a maintenance window and rehearse against
representative resources before resetting. [Operating guidance](docs/development/DEPLOYMENT.md#operating-large-numbering-changes)

Status: Public beta.

License: GPL-3.0-or-later.

## Features

- Independent numbering for incidents, requests, changes
  and problems.
- Configurable prefixes, including optional separators.
- Configurable number width.
- Configurable initial sequence numbers.
- Minimum eligible GLPI record IDs.
- Live reference previews.
- Independent sequence counters for each record type.
- Immutable references once assigned.
- Configuration locking after the first reference.
- Custom references available through supported native
  GLPI search and display integrations.
- Preservation of numbering data during plugin
  deactivation, uninstallation and reinstallation.

### Example references

| Record type | Example reference |
|---|---|
| Incident | INC-000001 |
| Request | REQ-000001 |
| Change | CHG-000001 |
| Problem | PRB-000001 |

These prefixes are examples. Administrators can configure
their own prefixes and number widths before numbering begins.

## Compatibility

The internal qualification build targets stable GLPI **12.0.3**. GLPI reads
the metadata as `>= 12.0.3` and `< 12.0.4` after normalization. The matrix
records exact PHP, MariaDB and MySQL results. Chromium and official Docker
qualification remain open. [Internal compatibility evidence](docs/development/TEST_MATRIX.md#m6-c-compatibility-qualification)

### Published beta coverage

| Component | Compatibility |
|---|---|
| GLPI target version | 12.0.x |
| GLPI version tested | 12.0.2 |
| MariaDB version tested | 11.8 |
| MySQL | Not independently verified |
| GLPI 11 and earlier | Unsupported |
| GLPI 13 and later | Not supported or tested |

The declared GLPI compatibility range is broader than the
versions empirically tested for this beta.

Use a test environment before installing on a live
GLPI instance.

## Installation

1. Back up your GLPI database.
2. Obtain the installable Custom Numbering release archive
   from the GitHub Releases page.
3. Extract the archive into your GLPI plugins directory.
4. Verify that the resulting directory is named
   `customnumbering`.
5. In GLPI, open the plugin administration interface.
6. Install and activate Custom Numbering.
7. Open the plugin configuration page.

The resulting directory should contain:

    plugins/customnumbering/setup.php
    plugins/customnumbering/hook.php
    plugins/customnumbering/front/
    plugins/customnumbering/public/
    plugins/customnumbering/src/

Do not install the plugin under a versioned directory
or rename its `customnumbering` directory.

Alternatively, administrators with access to the GLPI
console can install and activate the plugin using:

    php bin/console plugin:install customnumbering
    php bin/console plugin:activate customnumbering

Run these commands from your GLPI installation directory
using the appropriate application account.

## Configuration

Configure each supported record type independently.

| Setting | Description |
|---|---|
| Enable numbering | Enables automatic reference allocation for the selected record type. |
| Prefix | Text placed before the numeric part of the reference. Include any desired separator. |
| Number width | Width of the numeric part, including leading zeroes. |
| Initial sequence number | First number available in the independent custom sequence. |
| Start from GLPI ID | Minimum internal GLPI record ID eligible for automatic numbering. |

The configuration interface provides a reference preview.

### Initial sequence versus GLPI record ID

The initial sequence number and minimum GLPI record ID
are independent settings.

For example:

- Prefix: INC-
- Number width: 6
- Initial sequence number: 1
- Start from GLPI ID: 5000

The first eligible new incident at or above GLPI record
ID 5000 can receive the reference INC-000001.

The incident retains its original GLPI numeric ID.

### Configuration locking

After the first reference is assigned for a record type,
the following settings become permanently locked:

- Prefix.
- Number width.
- Initial sequence number.
- Start from GLPI ID.

Numbering can still be enabled or disabled.

Disabling numbering does not delete existing references
or reset the sequence.

Review all configuration values carefully before
allowing the first reference to be generated.

## Reference integrity

Custom references are assigned once and are not intended
to replace GLPI's internal database identifiers.

Existing references remain immutable through the
plugin's normal allocation and configuration operations.

Do not manually modify the plugin's database tables
or sequence counters.

The plugin is designed to avoid interrupting native
record creation if a reference allocation fails.
Administrators should investigate unexpected missing
references and relevant application logs.

## Upgrading

1. Back up the GLPI database and existing plugin files.
2. Deactivate Custom Numbering.
3. Replace the plugin files with the new compatible
   release, preserving the `customnumbering` directory.
4. Run the native GLPI plugin installation or update
   operation if required.
5. Reactivate the plugin.
6. Verify configuration values, existing references
   and subsequent numbering behaviour.

Test the upgrade in a non-production environment first.

Do not drop the existing numbering tables.

## Deactivation and uninstallation

Custom Numbering intentionally retains its numbering
tables during native plugin uninstallation.

The retained data includes:

- Numbering configurations.
- Independent sequence counters.
- Historical custom references.

Reinstallation reuses the existing numbering data.

GLPI may display a generic warning that uninstallation
permanently deletes data. Custom Numbering's tested
uninstallation implementation retains its numbering
tables.

Always back up your database before uninstalling.

Uninstallation is not a supported method of resetting
numbering or starting a new sequence.

## Known limitations

This is a beta release.

The following capabilities are outside the current scope:

- Bulk historical reference backfill.
- Sequence resets or new numbering series.
- Manual reference overrides.
- Entity-specific numbering sequences.
- Annual numbering resets.
- Asset numbering.
- Numbering based on arbitrary ITIL subtypes.

Existing records without custom references are not
automatically backfilled.

Not every GLPI 12 maintenance release or database
configuration has been independently tested.

Review the release notes before production use.

## Support

Report reproducible defects through GitHub Issues:

https://github.com/hexmorth-studios/glpi-customnumbering/issues

Include the plugin version, GLPI version, database version,
reproduction steps and sanitised diagnostic information.

Do not include passwords, tokens, production database
exports or confidential customer information.

For security vulnerabilities, follow SECURITY.md.

## Development

The source repository includes the development regression
tests.

See CONTRIBUTING.md for contribution guidance.

## License

Custom Numbering is free and open-source software
distributed under the GNU General Public License,
version 3 or, at your option, any later version.

SPDX-License-Identifier: GPL-3.0-or-later

See LICENSE for the complete licence text.

## Publisher

Hexmorth Studios

https://github.com/hexmorth-studios
