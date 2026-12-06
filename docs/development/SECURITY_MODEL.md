# Security and audit model

This document defines the approved v1.0 design. The [public security policy](../../SECURITY.md) remains the reporting channel. Sensitive operations remain gated until the native authentication proof in [Milestone 1](ROADMAP.md#technical-milestones) passes.

## Permissions and confirmation

Preserve the GLPI configuration permission for ordinary settings. Add dedicated GLPI profile rights for historical operations, series rotation, and audit viewing. Require instance-wide authority for operations that span entities. Check rights on server entry and after reauthentication. A worker consumes only a confirmed job and pauses if the approving actor’s required grant has been revoked.

Require a reason, explicit confirmation, and verified fresh GLPI-native step-up for historical execution and series rotation. Bind a short-lived, single-use server-side intent to the actor, session, operation, and approved revision. Check permissions and GLPI CSRF protection on the confirming request. Validate the intent and stale-state conditions again before writing.

Test local and external authentication paths on the supported GLPI build. A confirmation-only fallback, a session expiry value alone, and a bypass setting cannot prove strong verification. Defer provider-specific SSO support where proof is unavailable. GLPI handles credential entry and verification. The plugin stores and logs no administrator passwords and accepts operation metadata separately from credentials. [GLPI native reauthentication](https://glpi-developer-documentation.readthedocs.io/en/latest/devapi/reauthentication.html)

## Audit events

Append events for configuration and mode changes, enable and disable, column labels, historical previews and job activity, series rotation, authenticated administrative rejections, and relevant failures. Record a UTC timestamp, actor ID, action, record type, previous and new values, reason, outcome, affected count, and operation ID when applicable.

Use allowlisted data and stable failure codes. Exclude raw request bodies, tokens, passwords, and unauthorised record data. Commit successful writes and their audit events together. Record failed or denied operations after rollback, with a sanitised GLPI log fallback when audit storage is unavailable. Audit readers use a dedicated read-only view.

## Retention and privacy

Retain audit records **indefinitely by default, subject to documented organisational retention and privacy obligations**. Protect records from routine editing and deletion and preserve them through upgrades and uninstall/reinstall. Configurable retention and CSV export are deferred.

Before enabling the feature, the operator records applicable retention and privacy obligations, who can read audit records, and who can approve exceptional handling. Any exception requires separate authorisation and a documented procedure that preserves traceability. Keep verification evidence and backups under the same access controls.
