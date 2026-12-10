# Security and audit model

This document defines the approved v1.0 design. The [public security policy](../../SECURITY.md) remains the reporting channel. Sensitive product operations remain gated until their authorised implementation integrates the verified [M1 proof](#m1-proof-on-glpi-1202).

## Permissions and confirmation

Preserve the GLPI configuration permission for ordinary settings. Use dedicated GLPI profile rights for series changes and audit viewing. Historical Numbering requires its dedicated native UPDATE grant, Operations READ, and a current recursive root assignment. The worker verifies the approving user, profile, assignment, and persisted rights on each batch. Require instance-wide authority for operations that span entities. Check rights on server entry and after reauthentication. A worker consumes only a confirmed job and pauses if the approving actor’s required grant has been revoked.

Require a reason, explicit confirmation, and verified fresh GLPI-native step-up for historical execution, Reset Numbering, and Start New Series. M4 binds a three-minute, single-use PHP session intent to the actor, active profile, session, action, record type, and reviewed configuration and counter. The intent holds the approved proposal and reason. M4-R1 seals the complete selected cohort and mapping plan, including each affected type's configuration and counter. Recheck that digest and live rights after obtaining the database locks. Preview pagination does not send the confirmation token in URLs. Check permissions and GLPI CSRF protection on the confirming request. Validate the intent and stale-state conditions again before writing.

Use verified GLPI-native password confirmation for v1.0. Gate unsupported methods and defer further authentication development to future versions. A confirmation-only fallback, a session expiry value alone, and a bypass setting cannot prove strong verification. GLPI handles credential entry and verification. The plugin stores and logs no administrator passwords and accepts operation metadata separately from credentials. [GLPI native reauthentication](https://glpi-developer-documentation.readthedocs.io/en/latest/devapi/reauthentication.html)

## Audit events

Append events for configuration and mode changes, enable and disable, column labels, historical reservations and job activity, Reset Numbering, Start New Series, authenticated administrative rejections, and relevant failures. Record a UTC timestamp, actor ID, action, record type, previous and new values, reason, outcome, affected count, and operation ID when applicable.

Use allowlisted data and stable failure codes. Exclude raw request bodies, tokens, passwords, and unauthorised record data. Commit successful writes and their audit events together. Record failed or denied operations after rollback, with a sanitised GLPI log fallback when audit storage is unavailable. Audit readers use a dedicated read-only view. Reset Numbering links the prior and replacement references and native identities to one successful event. Mappings follow the same access and retention controls as the audit event.

## Retention and privacy

Retain audit records **indefinitely by default, subject to documented organisational retention and privacy obligations**. Protect records from routine editing and deletion and preserve them through upgrades and uninstall/reinstall. Configurable retention and CSV export are deferred.

Before enabling the feature, the operator records applicable retention and privacy obligations, who can read audit records, and who can approve exceptional handling. Any exception requires separate authorisation and a documented procedure that preserves traceability. Keep verification evidence and backups under the same access controls.

## M1 proof on GLPI 12.0.2

The isolated proof ran on GLPI 12.0.2, PHP 8.5.12 and MariaDB 11.8.9. GLPI's ordinary reauthentication window lasts 15 minutes. Its fallback grants the same window after a confirmation without an identity check. The native replay marker restores the original referer. The proof takes its evidence from the successful native password verification for the matching challenge. [GLPI reauthentication API](https://glpi-developer-documentation.readthedocs.io/en/latest/devapi/reauthentication.html)

| Method | M1 result |
|---|---|
| GLPI local database password | Verified over HTTP and in the owner browser through GLPI's native prompt and verifier. A fixture-only strategy attaches the intent to the native form and delegates the credential request directly to GLPI's password verifier. |
| Web server external sign-in using Apache Basic and GLPI `REMOTE_USER` | External login succeeded. GLPI selected its confirmation-only fallback. The fixture displayed the unavailable state, and both sensitive proof POSTs were denied even after native fallback confirmation. |
| TOTP, LDAP, mail and CAS | Present in the tested build. Provider-backed verification and an operation-bound receipt were outside the tested paths. The proof rejects these methods. |
| SAML, OAuth/OIDC, other provider strategies and API or CLI sessions | No supported strong proof established. Sensitive operations stay gated. |
| Disabled reauthentication, existing native windows and native fallback | A standalone policy test denies the GLPI bypass flag. HTTP tests require fresh proof despite an open native window and deny confirmation-only and unbound requests. |

The intent is stored in the PHP session for three minutes and binds the actor, active profile, session, operation, record type and saved configuration revision. Both operation routes and the synthetic audit view check the dedicated native profile grant and live recursive root assignment. Confirmation checks the live grant again after verification and consumes the receipt before returning success. Browser POSTs pass GLPI's origin and Fetch Metadata CSRF checks. The HTTP tests observed 403s for cross-site preparation, credential verification and replay. The plugin's proof pages accept operation metadata. GLPI supplies and verifies the password field.

The companion fixture is under [tests/fixtures/m1](../../tests/fixtures/m1). Its proof reaches a synthetic success screen. M1 used fixture-only grants and left the product schema unchanged. M2 adds the storage foundation. M3 adds a read-only Operations view and a read-only Audit Logs view. Each uses a dedicated native profile read grant and recursive root assignment. M4 integrates the native password strategy for Reset Numbering and Start New Series only. It requires native Config UPDATE, the dedicated series UPDATE grant and a current recursive root assignment. The installer adds the new right to existing profiles and grants it initially to native super-administrator profiles. The confirmation receipt is consumed before the database write. The writer locks and rechecks current grants and assignment, intent expiry and identity, the reviewed revision and counter, historical restrictions and namespace availability. Each success and its dedicated audit event commit together. M5 reuses the same password binding for confirmation of the sealed historical range. Pause, resume and acknowledged cancellation require live historical rights and GLPI CSRF protection. Resume retains the original approving identity and reservation. See the [owner browser results](UI_ACCEPTANCE.md#m1-owner-browser-results).

### M3 administration

Manage the two read grants from the Custom Numbering tab of a native GLPI profile. On first registration, existing native administrator profiles receive the grants and other profiles begin ungranted. Access additionally requires the actor's current recursive root assignment. Installation preserves existing grant values. The ordinary configuration route keeps native Config UPDATE, CSRF protection and its existing GLPI password confirmation handoff. Configuration changes, mode changes, enablement and labels record successful changes transactionally. Application-level rejections record allowlisted outcomes without request payloads. GLPI's server-side CSRF rejection happens before the plugin action.
