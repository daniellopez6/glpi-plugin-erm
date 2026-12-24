# Change control - ERM (Enterprise Risk Management)

This document describes how changes to the plugin are controlled: how they are classified, what is checked before
they are published, how they are released and what the person administering the installation should do when
upgrading. It describes what is done today; if the process changes, it is updated here in the same change.

Plugin version: 2.10.x · GLPI 12.0.x · PHP 8.2+ · Status: **beta**

## 1. Scope and responsibilities

- **Maintainer:** `daniellopez6` (owner of the repository and of the published versions). The maintainer is the only
  one who approves and publishes; `CODEOWNERS` assigns the whole repository to them.
- **Whoever administers the installation:** decides when to upgrade, takes the backup and follows the guide in
  section 6.
- **Vulnerabilities:** reported privately, as described in `SECURITY.md`. Only the latest version receives security
  fixes.

## 2. Classification of changes

Versions follow semantic versioning (`X.Y.Z`).

| Type | Version | What it includes | What must happen |
|---|---|---|---|
| Fix | `Z` | Bugs and adjustments with no change in behaviour. | Automated tests and checks. |
| Feature | `Y` | New features, new tables, documented behaviour changes. | The above, plus documentation in the three languages and an independent review. |
| Security | `Z` or `Y` | Changes to rights, risk acceptance, external input or the API. | The above, plus a security review; recorded under `Security` in the changelog. |
| Behaviour change | `Y` | Something that used to work one way and now works differently. | Highlighted in bold in the changelog, under `Changed`. |

If a change adds or modifies database tables, the version goes up (`Y`) and the plugin creates them on install (see
section 6).

## 3. What is checked before publishing

Every change enters through a pull request against `main`. The `main` branch is protected: no direct pushes, no
history rewriting, the branch must be up to date and the `checks` and `integration` jobs must pass (this also applies
to the repository administrator).

**Automated checks (CI on every pull request):**
- PHP syntax, unit tests, coding standard (PSR-12) and static analysis (PHPStan).
- The compiled language catalogues (`.mo`) must match the `.po` files, and the `.po` files must be up to date with
  the code.
- The documentation must exist in every language (`tools/check_docs.py`).
- **Integration** on a real GLPI 12 with MySQL: it installs the plugin, runs the rights and API tests, then
  uninstalls and reinstalls it.
- Code quality and security analysis (SonarCloud).

**Review:** the change is reviewed before merging. Feature and security changes also get an independent code review
and a final review of the whole branch.

**Documentation and texts:** every visible change updates `CHANGELOG.md`, the guides (es, en, pt_BR) and the
translations in the same change.

**Code rules** (`CONTRIBUTING.md`): database access only through the GLPI iterator, a rights check on every entry
point, Twig templates without `|raw` on user data, and working without GRC Manager.

## 4. Release

1. The pull request is merged into `main` with every check green.
2. The version (`setup.php`, `plugin.xml`) and `CHANGELOG.md` are updated with the release date.
3. A git tag with the version number (for example `2.6.0`) is created on the merged commit.
4. The GitHub *release* is published with the `glpi-erm-X.Y.Z.tar.bz2` archive and notes taken from the changelog.
   The archive does not include tests or development tools.
5. The archive is checked to download from the public URL and to be identical to the one that was built.

The version in `plugin.xml` points to the release archive, which is why publishing is done together with the merge.
The plugin status (`beta` or stable) is stated in `plugin.xml` and in `README.md`.

## 5. Rollback

- Every published version stays available in the *releases*; to go back, replace the plugin folder with the earlier
  version.
- **Back up the database before upgrading.** Upgrades add tables and columns but do not delete data; however, an
  earlier version does not know the new tables. If you need to go back after using new features, restore the backup.
- A fix for a serious bug is published as a new `Z` version on top of `main`; versions already published are not
  rewritten.

## 6. Guide for whoever upgrades

1. Back up the database.
2. Replace the `glpi/plugins/erm/` folder with the new version.
3. Run `plugin:install -u glpi --force erm`, `plugin:activate erm` and `cache:clear` (see the
   [administration guide](admin-guide.md), section 2). The installation is idempotent: it creates what is missing and
   does not modify existing rights or data.
4. Read the new version in the [changelog](../../CHANGELOG.md), especially `Changed` (behaviour changes) and
   `Security`.
5. Check with two profiles (full access and "own risks only") that the affected screens work.

**Versions with an impact for administrators** (summary; the detail is in the changelog):

| Version | What to check |
|---|---|
| 2.11.0 | No schema change, no data migration and no new rights: **Coverage by standard** dashboard block, ISO 27001 coverage by Annex A theme (read from GRC Manager, only if active and readable by the user) in the **Standards** screen, and the new route `GET /Standards/Overview`. ERM writes nothing to GRC. |
| 2.10.1 | No schema change and no data migration: only the **Standards** screen changes when no standard is active (highlighted notice with an *Activate standards* button to the entity tab). No new right. |
| 2.10.0 | Four new tables: `glpi_plugin_erm_standards` and `glpi_plugin_erm_standardareas` (own standards and their areas), `glpi_plugin_erm_standardsactive` (activation by entity) and `glpi_plugin_erm_risks_standardareas` (links between risks and areas); the plugin update creates them (`plugin:install --force erm` after replacing the folder), nothing existing is modified or deleted, and they are dropped on uninstall. **Every standard starts inactive**: nothing new is visible until an administrator activates standards in the entity tab. No new profile right and no data migration. New screen **Standards**, tab **Standards** in the risk, section in the entity tab and five high-level API routes. The shipped content (ISO 9001, 37001, 37301, 26000) is a draft to be validated by someone who knows the standard. |
| 2.9.1 | New nullable column `glpi_plugin_erm_concerns.category_key` (type of risk chosen in the self-service report); it is added automatically by the plugin update (`plugin:install --force erm` after replacing the folder), safe to repeat, and removed with the table on uninstall. Existing reports keep it empty. No new right and no other data migration. |
| 2.9.0 | New tables `glpi_plugin_erm_neglectpolicies` (deadlines by entity, category and level) and `glpi_plugin_erm_escalations` (notices sent); both are created by the plugin update (`plugin:install --force erm` after replacing the folder) and dropped on uninstall. New automatic action `ermescalate` (daily) and new notification event `erm_escalation`, **created inactive**: an administrator must enable it (and GLPI notifications) for e-mails to leave; nothing is recorded as sent while it is inactive, and the first run after enabling can notify the whole backlog. No new profile right and no data migration. New screen **Neglected risks**, deadlines section in the entity tab and four high-level API routes. |
| 2.8.0 | No schema change. ERM reads GRC Manager only through its documented surface and requires GRC Manager 2.113.0 or later for the controls of each risk (earlier versions: those controls are hidden; the integrated map and GRC risks keep working). The owner of supplier risks is no longer shown; the failed-controls e-mail alert uses the risk owner's session. |
| 2.7.0 | New table `glpi_plugin_erm_actions_items` (links between actions and tickets or project tasks); run `plugin:install --force erm` after replacing the folder to create it; no data migration; dropped on uninstall. Computed execution status (informational), "Verified execution" card, `execution` and three new routes in the high-level API. |
| 2.6.1 | GRC Manager data in the integrated map, the Board report and the control feed follows the rights GRC Manager itself requires for each section (risks, supplier risks, controls). No schema change. |
| 2.6.0 | New table `glpi_plugin_erm_settings`. Accepting, revoking or extending a risk acceptance through any GLPI API is blocked unless the "Allow accepting risks through the API" option is enabled (off by default). The range of `event_review_days` is validated. |
| 2.5.0 | Review policy: review dates are calculated even without a saved policy. |

## 7. Compatibility

| Component | Support |
|---|---|
| GLPI | `~12.0.0` (tested in CI with 12.0.2). |
| PHP | 8.2 or later. |
| GLPI GRC Manager | Optional. ERM works without it; if installed, ERM reads its data read-only. |

Compatibility with GLPI is declared in `plugin.xml` and tested in CI. There is no automated test against GRC Manager
yet: it is checked by hand when upgrading either plugin.
