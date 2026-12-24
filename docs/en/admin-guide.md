# Administration guide - ERM (Enterprise Risk Management)

Plugin version: 2.10.x · GLPI 12.0.x · PHP 8.2+

## 1. Installation

1. Download the release archive (`glpi-erm-x.y.z.tar.bz2`) and extract it into `glpi/plugins/`: the result must be the
   folder `glpi/plugins/erm/` (the folder name cannot be changed).
2. Install and activate:
   ```bash
   cd /var/www/html/glpi
   sudo -u www-data php bin/console plugin:install -u glpi erm
   sudo -u www-data php bin/console plugin:activate erm
   sudo -u www-data php bin/console cache:clear
   ```
   This can also be done from **Setup → Plugins**.
3. The installation creates the `glpi_plugin_erm_*` tables, the initial taxonomy of categories with appetite and
   tolerance (in the language of the user who installs), the default columns of the register and the rights with
   initial values per profile.
4. Logged-in users must **log in again** (or switch profile) to see the menu.

## 2. Upgrading

1. Replace the `glpi/plugins/erm/` folder with the new version.
2. Run:
   ```bash
   sudo -u www-data php bin/console plugin:install -u glpi --force erm
   sudo -u www-data php bin/console plugin:activate erm
   sudo -u www-data php bin/console cache:clear
   ```
   The installation is idempotent: it creates what is missing and **does not modify** existing rights or data.
3. Back up the database before any upgrade.

## 3. Rights by role

**Administration → Profiles → (profile) → "Corporate risks (ERM)" tab**.

![Rights matrix](../screenshots/profile-rights.png)

| Row | Columns | Effect |
|---|---|---|
| **Corporate risk register** (`plugin_erm`) | See all · See own · Update · Update own · Create · Trash · Purge · Read/Update notes | "Own" limits the list, the dashboard, the selectors and direct access to the risks where the user is the owner, belongs to the responsible area or has an action or KRI assigned. |
| **Treatment and monitoring** (`plugin_erm_treatment`) | Create · Update · Purge | Actions, indicators and measurements of the risks the user can see. The "Action plans" register respects the same visibility: with "See own", only the actions of their risks or assigned to the user. |
| **Categories, appetite and tolerance** (`plugin_erm_config`) | See all · Update · Create · Trash · Purge | Taxonomy and appetite. The taxonomy can also be **consulted** with read permission on the register. With **Update**, the per-entity appetite, the impact criteria and the **review policy** are also configured (see 4.1). |
| **Loss events and incidents** (`plugin_erm_event`) | See all · Update · Create · Trash · Purge · Read/Update notes | Record events, link them with risks and tickets. For the help desk to be able to report events, "See all + Create" is enough. |
| **AI systems and impact assessments** (`plugin_erm_ai`) | See · Update · Create · Trash · Purge · Notes · **Approve assessments** | AI inventory and impact assessments. "Approve" allows approving or rejecting submitted assessments, never one's own. |
| **Formal risk acceptance** (`plugin_erm_accept`) | Accept risks | Accept or revoke an acceptance. Never on one's own risk: the owner, the members of the responsible group and the people responsible for actions or KRIs of the risk cannot accept it either. With only this right, the user edits decision, status, justification and review dates. An acceptance is **revoked automatically** if what was accepted changes afterwards (see below). |

**Acceptance and segregation of duties.** Whoever has the "Accept risks" right cannot accept a risk they are linked to:
being the **owner**, belonging to the **responsible group** or being **responsible for an action or a KRI** of the risk
excludes them. The check uses the values that remain after saving, and the list of possible acceptors already excludes
them. In addition, the acceptance **is revoked automatically when what was accepted changes**: assessment (inherent,
residual or target), economic impact, treatment decision, owner or responsible group. The risk goes back to "Assessed"
and the Committee must accept it again; changing review dates or the justification does not revoke it. Service accounts
and agents that write through the API must not be given the right to accept.

Without any right, the user does not see the menu, the dashboard, the register or the "Corporate risks" tab on other
objects.

### Work associated to actions (2.7.0)

Actions can be linked to GLPI tickets and project tasks (not whole projects). The links have their own table
(`glpi_plugin_erm_actions_items`); GLPI's ticket table is not used and the core is not touched.

- **To link or unlink**: the update right of "Treatment and follow-up", being able to update the action (which requires
  seeing the risk) and being able to **see** the ticket or task. Work of **another entity** is accepted if the person
  sees it. Unlinking a link whose work no longer exists or is in the trash does not require seeing it. With limited
  rights ("own only") the task picker offers only the tasks the user can see through project rights.
- **Who sees what**: the computed status and the counters are visible to anyone who sees the action, even without
  rights on tickets or projects; the type, title, status and due date of each link only with permission on that work.
  The dashboard, the report and the high-level API count with all the real data (the action looks the same to
  everybody); they do not show titles or ids of work the user cannot see.
- **Creating a ticket from the action** needs the right to create tickets and access to the entity (GLPI's own check).
  The assignee (the action's owner) is dropped, with a warning, if the creator lacks the assign right or the user cannot
  be assigned in that entity. Worth knowing: GLPI does **not enforce the mandatory fields of ticket templates** when the
  ticket is created by code from the action (observed with a mandatory category); review the created ticket. And the
  **ticket business rules** (RuleTicket) can move the ticket to another entity after ERM's checks.
- **Purge**: purging a ticket or a project task deletes the link, and the action keeps the history line "Ticket #id"
  (no title). Purging an action or a risk deletes its links. Uninstalling the plugin drops the table with the rest.
- **GLPI's legacy API**: like ERM's high-level API, it does not return `itemtype`, `items_id` or the comment of the links
  to work the user cannot see (and therefore no title either); the legacy list only returns links to work the user can read; the others are not listed or counted. The list mirrors GLPI's core visibility rules only; restrictions added by other plugins through the item-can hook are not mirrored there (a link read directly is still not disclosed).
- **The computed status is informational**: it does not change the declared status or the overdue action reminders.
  There are no new e-mail notifications.

### Ready-to-assign profiles

The installation creates six **standard-interface profiles without access to the inventory** (computers, software,
networks, etc.): only risk management and the minimum of GLPI for each role. They are assigned in **Administration →
Users → (user) → Authorizations**, by entity.

| Profile | For whom | Register | Treatment | Categories | Acceptance | Events | GLPI |
|---|---|---|---|---|---|---|---|
| ERM - Risk manager | Process owner (CRO) | All + notes | All | All | — | All + notes | Documents, tickets/problems/changes (read), entities, users and groups (read) |
| ERM - Risk owner | Managers who own risks | See and update own | Create + Update | — | — | See + Create | Documents, tickets/problems/changes (read) |
| ERM - Treatment responsible | Whoever executes actions or measures KRIs | See own | Create + Update | — | — | See + Create | Documents |
| ERM - Risk Committee | Board / Committee | See all + notes | — | See + Update | Accept | See | Documents (read) |
| ERM - AI officer | Whoever maintains the AI inventory | See and update own | Create + Update | — | — | See + Create | Documents; AI: create, update and notes (does not approve) |
| ERM - Internal audit | Auditors | See all + notes | — | See | — | See + notes | Documents and tickets/problems/changes (read) |

For AI: the Manager has everything except approving, the Committee sees and **approves assessments**, Audit reads. All
of them include the knowledge base, personal preferences and password change. Each profile is created **only once**
(it is recognized by an `[erm:...]` mark in the comment, even if it is renamed) and the installation **never modifies
it**: it can be freely adapted (the only exception is reinstalling, see section 10). If it is deleted, it is created
again at the next upgrade; to avoid that, keep the mark on another profile. Uninstalling does not delete the profiles
(they may have users assigned) but does delete their plugin rights; on reinstalling, profiles left without any recover
the default rights of their role.

### Suggested configuration

| Role | Register | Treatment | Categories | Acceptance | Events |
|---|---|---|---|---|---|
| Employee (self-service) | — | — | — | — | — |
| Help desk / technicians | See own | Create + Update | — | — | See + Create |
| Risk owner | See own + Update own | Create + Update | — | — | See + Create |
| Risk manager / CRO | All | All | All | — | All |
| Risk Committee / Board | See all + Read notes | — | See + Update | Accept | See |
| Internal audit | See all + Read notes | — | See | — | See + Read notes |

Values the installation assigns to the standard profiles: Super-Admin (everything, including acceptance), Admin
(everything except accepting), Supervisor (see, update and create), Technician (see/update own and treatment),
Observer and Read-Only (see all).

## 4. Entities and multiple companies

Each risk belongs to an entity (with an option to be visible in sub-entities). Rights are assigned per entity in
**Users → (user) → Authorizations**: a consultant can manage several companies and each client's staff only their own.

In **Administration → Entities → (entity) → "Corporate risks (ERM)" tab** ("Categories, appetite and tolerance" right)
the following is configured per company:

- **Code prefix**: new risks are numbered `PREFIX-001`, `PREFIX-002`... independently in each entity. Empty = inherits
  the parent entity's (`RC` by default). The code is unique within the entity.
- **Appetite and tolerance by category**: adjust the taxonomy's default values for that company, with its own appetite
  statement. What is left as "Inherited" takes the value of the parent entity or of the category. The "Effective"
  column shows the result.
![ERM configuration of the entity](../screenshots/entity-config.png)

- **Economic impact criteria**: the minimum net loss of each impact level (Minor, Moderate, Major, Catastrophic) in the
  organization's currency. They give the assessment a common yardstick and allow the impact to be suggested from the
  loss history. Empty = inherited from the parent entity. Amounts must increase with the level.

![Impact criteria](../screenshots/impact-criteria.png)

- **Review policy**: how often each type of risk is reviewed according to its level (see 4.1).
- **Neglected risks deadlines**: how many days a risk may go without attention before it counts as neglected and the
  notices start, by level and type (see 4.2).
- **Own categories**: a company can have its own subcategories by creating them in its entity (for example, "Health
  licensing" for a clinic).

When a user sees several entities at once, the dashboard adds the **Risks by entity** table (risks by level, outside
appetite, overdue actions, KRIs in alert and exposure), with access to the filtered register.

![Risks by entity](../screenshots/dashboard-entities.png)

### 4.1 Review policy

The **Review policy** section of the entity's "Corporate risks (ERM)" tab defines how often a risk must be reviewed
according to its level and its type. From it come the next review date of new risks, the proposal when recording a
review and the deadlines that the triggers bring forward (the detail from the point of view of the person using the
tool is in [chapter 9 of the manual](user-manual.md#9-risk-reviews)).

**The matrix.** One row for each **root category** of the taxonomy (Strategic, Financial, Operational, Compliance and
legal, Fraud, Reputational, ESG and climate, Artificial intelligence and any roots the organization has created) plus
a **General (categories without their own value)** row, and one column per level (Low, Medium, High, Critical). Each
cell is the **months between reviews**: a whole number from 1 to 36. Below each cell you see the **effective value**
and its **origin**:

| Origin | Means |
|---|---|
| **This entity** | The entity saved that value. |
| **Inherited** | A parent entity saved it. |
| **Starter value** | Nobody configured it: the value that comes with the plugin applies. |

An empty cell inherits; the effective value appears as a grey suggestion inside the cell. The starter values are
(months for Low / Medium / High / Critical): Financial 12/6/3/3; Operational 12/12/6/3; Compliance and Fraud 12/6/3/3;
Strategic, Reputational, ESG, AI and any other root 12/12/6/6. A value outside 1 to 36, with decimals or that is not a
number is rejected with a message and nothing is saved. On saving, each change is recorded in the entity's history.

**Inheritance.** For each risk the value is looked up in this order: first the **nearest category** of the risk (its
own and then its parent categories up to the root) and, within each one, the **nearest entity** (the risk's and then
its parent entities); if no value is saved at all, the **starter value** of the root category and, for roots without
their own values, that of the General row. The policy applied to a risk is always that of the chain of entities **of
the risk itself**. The screen edits only the root categories.

**Days for events.** The **Days for events to bring a review forward** field (1 to 365; 30 if empty and nobody above
defined it) sets the deadline the next review is moved to when a loss or near miss is linked to the risk (today plus
those days, if that is nearer than the current date). Empty inherits.

**The three-step wizard.** Designed to configure the policy in a few minutes:

1. **Step 1: choose a starting point.** Three buttons that only fill in the table below (nothing is saved until
   **Save** is pressed):
   - **Standard (starter values)**: the starter values from the table above.
   - **Demanding (half the time)**: half of each starter value, with a minimum of 1 month (for example, High financial
     goes from 3 to 1 month).
   - **Annual (everything once a year)**: 12 months in every cell.
2. **Step 2: adjust the months between reviews.** Edit the cells that need it and **Save**. When saving with a starting
   point loaded, **all cells** are written (the Standard ones too), so the entity's policy is recorded and does not
   change if a future plugin version changes the starter values. Cells left empty inherit.
3. **Step 3: review dates beyond the policy.** With a saved policy, the preview shows how many active risks (not closed
   or deleted, of the entity and its sub-entities) currently have the next review further away than the policy that
   applies to them allows. Without a saved policy, the section says it must be saved first. The **Bring those dates
   forward** button does not change anything yet: it opens a **confirmation** that reports, before applying (a dry run),
   how many dates would be brought forward and how many risks would be left as they are because the person cannot
   update them. **Confirm and bring forward** applies them and **Cancel** discards the operation.

What "Bring those dates forward" does:

- It moves each risk's date to **today plus the months of its policy**; it never lengthens a date.
- It applies to each risk the policy that corresponds to it (that of its own chain of entities) and leaves a line in
  the history of every risk moved.
- It moves only the risks the person **can update**; the others are skipped and the final message reports how many
  ("Review dates brought forward: N. Risks left as they were (you cannot update them or they were already up to date):
  M").
- The preview counts the risks that would move without looking at the rights of whoever requests it: if among them
  there are risks that person cannot update, the confirmation reports them as skipped. Risks without a level or
  without a date are not touched.

**Required rights.** Saving the policy and running the advance require the **Categories, appetite and tolerance**
right (`plugin_erm_config`) with **Update** and access to the entity. To move a risk's date, the person must also be
able to **update that risk**. Whoever only has read access sees the matrix, but the fields and buttons are disabled or
hidden (the **Bring those dates forward** button is not shown).

**Quality warning and startup list.** Once the entity (or a parent) has saved a policy, risks whose review is further
away than allowed receive the "review date beyond the policy" suggestion; before that there is no rule and therefore no
warning. In addition, the dashboard adds to the **Getting started** card the step **Set the review policy: how often
each type of risk is reviewed**, which leads to this tab and is checked off when at least one cell is saved in the
entity or a parent. The result is measured in the dashboard's **Reviews up to date** card.

**When the plugin is updated**, no existing review date is modified: automatic changes only bring dates forward and
leave a line in the risk's history.

### 4.2 Neglected risks deadlines (2.9.0)

The **Neglected risks deadlines** section of the same tab sets how many days a risk may go without attention before it
counts as neglected and the first notice goes out. What "neglected" means for the people who use the tool is in
[section 5.2 of the manual](user-manual.md#52-neglected-risks); how the notices go out is in
[section 5.1 of this guide](#51-escalation-of-neglected-risks-290).

**The matrix.** Same layout as the review policy: one row for each root category plus the **General (categories without
their own value)** row, and one column per level (Low, Medium, High, Critical). Each cell is a number of **days**, a
whole number from **1 to 365**. Below each cell you see the effective value and its origin (This entity, Inherited,
Starter value); an empty cell inherits. The starter values are the same for every category: **Critical 7, High 15,
Medium 45 and Low 90** days.

**Which deadline applies to a risk.** The level used is the residual one; if it is missing, the inherent one; if both
are missing, Medium. The deadline is the first value found, in this order: the cell of the risk's root category in the
risk's entity and then in its parent entities; the General row in the entity and then in its parents; the starter value.
There is a single matrix for all the reasons (stuck in its status, review overdue, action overdue, no treatment): each
reason is measured against the same deadline. The notice of level 2 is due at **twice** the deadline and that of level 3
at **three times** it (fixed multiples), always counted from the day the reason started, not from the previous notice.

**Rights.** The same as the review policy: **Categories, appetite and tolerance** (`plugin_erm_config`) with **Update**
and access to the entity; with read access only, the fields are disabled. A value that is not a whole number from 1 to
365 is rejected with a message and nothing is saved; each change is recorded in the entity's history. Nothing is stored
per risk, so a change applies at once: lowering a deadline can make risks neglected, or raise their level, the next time
the list is shown or the automatic action runs.

**Preview.** Whoever holds Update on that same right also sees, below the list on the **Neglected risks** screen, the
notices the next run would send (up to 50; nothing is sent from the screen). It is the way to check the effect of a
change before the notifications are enabled.

### 4.3 Standards catalogue (2.10.0)

The catalogue and what it means for the people who use it are in [section 5.3 of the manual](user-manual.md#53-standards-catalogue-2100).
The administrator decides which standards apply to each entity and may add the organization's own.

**Rights.** No new right. The administrator needs **Categories, appetite and tolerance** (`plugin_erm_config`) with
**Update** and access to the entity (the same right as the review policy and the neglected risks deadlines); with read
access only the fields are disabled and Save is hidden. Whoever can read risks sees the Standards screen; linking a risk
to areas needs the right to update that risk. No profile has to be changed after upgrading.

**Activating standards.** In **Administration > Entities > (your entity) > tab "Corporate risks (ERM)" > Standards of
the catalogue**, each standard has three options: **Inherit**, **On** and **Off**, and the screen shows what applies and
where it comes from (inactive by default, set in this entity, inherited from the parent entity).
- The explicit choice of the closest entity wins, so a **sub-entity can switch off** a standard its parent switched on
  (and the other way round). Without any choice a standard is **inactive**.
- ISO/IEC 27001 can be switched on to show the "Managed in GRC Manager" card: it has no areas of its own, and when the user has GRC figures it adds a
  table by Annex A theme.
- Each change is recorded in the history of the entity.
- Deactivating a standard does not delete anything: the links of the risks are kept (and shown as inactive), and the
  standard stops appearing in the coverage screen and in the pickers.

**Own standards.** In the same tab, section **Own standards**:
- **Key**: 2 to 53 characters, lowercase letters, digits, `_` or `-`; ERM adds the `custom:` prefix. It cannot be changed
  afterwards and it is **unique along the entity tree** (not used by an ancestor nor by a sub-entity). **Name**
  (required, up to 255 characters) and comment.
- **Areas**: up to 40, each with a key (same rule, unique inside the standard), a name, a **summary of at most 280
  characters** and optional **suggested categories** (the categories of the risk library whose risks usually belong to
  that area). The form offers three blank rows; leave blank what you do not use. **The key of an existing area is shown
  as text and cannot be changed. An area that has linked risks cannot be removed or renamed: the save is refused with a
  message that names the area and the number of linked risks; unlink those risks first.**
- **Also for sub-entities**: a standard defined in an entity is seen by that entity and, if you tick it, by its
  sub-entities, which can activate it or not. In a sub-entity it is shown as "defined in the entity ...; it can only be
  changed there".
- Everything is validated before saving and nothing is saved if anything is wrong: each error says which key or field.
- **Delete** asks for a confirmation and **removes** the standard, its areas, its activations and the links of the
  risks to its areas (in the entity and sub-entities it covered). It cannot be undone.
- Write your own words: the shipped content is also in our own wording and nobody should paste the text of a standard
  here. What you write is stored in your database.

**Upgrading.** The plugin update creates four tables (`glpi_plugin_erm_standards`, `glpi_plugin_erm_standardareas`,
`glpi_plugin_erm_standardsactive`, `glpi_plugin_erm_risks_standardareas`; the shipped content is in the files of the
plugin, not in the database) and removes them on uninstall. Nothing existing is changed or deleted and **every standard
starts inactive**, so nothing new appears until you activate some. Purging a risk removes its links.

**Languages.** The shipped content exists in Spanish, English and Brazilian Portuguese and follows the language of each
user; your own standards are shown as you wrote them.

## 5. E-mail notifications

The installation creates five notifications of type **Corporate risk** (Setup → Notifications → Notifications), with
their template, and the automatic actions **ermalerts** and **ermescalate** (Setup → Automatic actions, daily between 6 and 8):

| Notification | When | Default recipients |
|---|---|---|
| Corporate risk alerts | Daily digest per risk (ermalerts) | Risk owner, people responsible for the alerted actions and KRIs |
| A corporate risk has been assigned to you | When the risk is created or the owner changes | Risk owner |
| A treatment action has been assigned to you | When the action is created or the responsible changes | Action responsible |
| A treatment action of your risk has been completed | When an action is marked as Done (if it is the last one, it says whether the risk reached the target) | Risk owner |
| A corporate risk is not being treated (escalation) | Daily (ermescalate), for each reason that stays past its deadline; see 5.1 | People of the escalation level: owner, group or supervisor, Committee. **Created inactive** |

The "Responsible group of the risk" recipient is also available. The texts are created in the language of the person
installing; they can be edited in the templates. The same alert is repeated at most once a week (table
`glpi_plugin_erm_alerts`).

For them to be sent:

1. **Setup → Notifications**: enable follow-ups by notifications and by e-mail, and configure the SMTP server (E-mail
   notifications configuration tab).
2. **Setup → General → URL of the application**: the real address of GLPI (used in the links in the e-mail).
3. GLPI's cron must be active (`php bin/console glpi:cron` every minute), because ermalerts and ermescalate run in external mode.

### 5.1 Escalation of neglected risks (2.9.0)

The automatic action **ermescalate** (Setup → Automatic actions, daily between 6 and 8, external mode) looks every day,
in all the entities, for neglected risks (see [section 5.2 of the manual](user-manual.md#52-neglected-risks)) and sends
the notices that are due. ERM only detects and warns: it never changes the status of a risk and never accepts anything.

**Administrator step: the notification is created INACTIVE and you have to enable it.** While it is inactive, no e-mail
about neglected risks leaves the system. The reason is that the age of a risk is counted from the day its reason
started, so on a site with a backlog the first run after enabling it can notify the **whole backlog at once**, each
risk at the level it has already reached (including the Committee at level 3). Enable it deliberately:

1. Review the **Neglected risks** screen (it is the same list the run uses) and the **Notices the next run would send**
   preview, or simulate with the API (`POST /ERM/Risk/Neglected/Escalate`, a simulation unless you send `dry_run=false`).
   Adjust the deadlines if they are too short (section 4.2).
2. Check that GLPI notifications and e-mail are enabled and configured (section 5, steps 1 to 3).
3. **Setup → Notifications → Notifications**: open **A corporate risk is not being treated (escalation)** and set it
   to **Active**. A plugin update never touches an existing notification, active or not.

While the notification is inactive, or GLPI notifications are disabled, **nothing is sent and nothing is recorded as
sent**: the notices go out once you enable them, at the level each risk has reached by then.

| Level | Due at | Who receives it |
|---|---|---|
| 1 | The deadline | The risk's owner |
| 2 | Twice the deadline | The owner plus the members of the risk's responsible group; with no group, the owner's supervisor (the *Supervisor* field of the GLPI user); with neither, the Committee |
| 3 | Three times the deadline | The Committee |

- The **Committee** is the active users who hold the **Accept risks** right (`plugin_erm_accept`) in the risk's entity
  or, recursively, in a parent entity, through a profile that is **not** a Super-Admin profile; Super-Admin profiles are
  never used as a fallback. ERM does not mark service or AI accounts: the guarantee is that they are never given the
  accept right (API guide, section 2), so they never belong to the Committee.
- **Nobody receives a notice about a risk they cannot see.** Each candidate is checked with their own rights and
  entities (a disabled or deleted user does not receive it). If nobody is left, a level 1 or 2 notice goes to the
  Committee and a level 3 one to whoever level 2 would notify; if still nobody, nothing is sent or recorded.
- There is one notice per risk **and reason** (a risk with two reasons can receive two). The same level of the same
  reason is **not repeated before 7 days**, and a lower level is never sent after a higher one in the same episode (an
  episode starts when the reason starts; if the reason goes away and comes back, it starts again). When the reason
  disappears, there are no more notices.
- Each notice is raised with the session of the risk's owner when that user can have one, and a failure with one risk
  does not stop the others (it is logged in the ERM log).
- Every notice sent is recorded in the table `glpi_plugin_erm_escalations` (risk, level, reason, date and recipients) and
  leaves a line in the risk's history ("Escalation notice level N sent: ...").

## 6. Staff reports

The simplified interface (self-service) shows the **Plugins → ERM** entry for reporting risks and incidents. Any
authenticated user can report (in their active entity) and see their own reports. They are reviewed by those with the
right to create loss events or risks.

## 7. Integration with GLPI GRC Manager (optional)

ERM is **independent**: it installs and works without GRC Manager, with its own **Corporate risks (ERM)** menu. If GRC
Manager is active:

- ERM keeps its own top-level menu, separate from GRC Manager's;
- corporate risks can be linked with ISMS risks, business processes, controls, objectives, obligations and supplier
  risks;
- the **integrated map** and the **Board report** add the ISMS and supplier risks, read-only and only for users who
  have the right GRC Manager itself requires for each section (ISMS risks, supplier risks, controls); ERM asks GRC
  Manager, so when GRC Manager splits its rights by section, ERM follows. A user who may see only some sections sees
  only those.

ERM reads GRC Manager **only through its documented integration surface**: its classes, their rights (`canView()` and
`can(READ)` on each object) and its documented read methods; never through its tables. It is read-only and never writes
to GRC Manager. The controls of each risk require **GRC Manager 2.113.0 or later**; with an earlier version those
controls are hidden, while the integrated map and the GRC Manager risks keep working.

- The **owner of supplier risks** is no longer shown in the integrated map, because GRC Manager does not list it as a
  stable field.
- The **e-mail alert about failed controls** runs with the session of the corporate risk's owner: if the risk has no
  owner, or its owner has no access to the controls in GRC Manager, no alert is sent. The e-mail still carries only the
  count. The alert depends on the owner's default profile (the one active in that session) giving access to the
  controls, in any of the entities of its rights.
- Links to GRC business processes show, under the name, the process category and the RTO, RPO and MTPD in hours (a
  value of 0 is not shown; "Not set" if none is defined).

The automatic action **ermkri** (daily, between 1 and 5) measures the automatic KRIs whose next measurement is due,
running their saved search with the permissions of the search's owner (just like GLPI's saved-search alerts).

The automatic action **ermsnapshot** (daily, between 2 and 5) takes the quarterly snapshot of the risk profile the
first time it runs in each quarter.

## 8. REST API

Since 2.6.0 the plugin also publishes its data and operations in GLPI's **high-level API** (prefix `/ERM`, OAuth 2,
OpenAPI), with dry run and error codes: see the [API guide](api-guide.md). **Risk acceptance through any GLPI API,
the legacy one included, is blocked by default**: it is only allowed if someone turns on "Allow accepting risks through
the API" on screen, in the ERM tab of the root entity (requires the configuration right; every change is logged in the
entity history). Also, the legacy API now validates the range of `event_review_days` (1 to 365).

About the legacy API:

The objects are available in GLPI's API v1 with their full class names (URL-encoded): `GlpiPlugin\Erm\Risk`,
`Category`, `Action`, `Indicator`, `IndicatorValue`, `Risk_Item`. The API respects the same rights and validations as
the interface, and the review rules (initial date, advance due to level or event) apply equally when the change comes
through the API. Service accounts must not be given the right to accept risks: acceptance is a human decision of the
Committee. Example:

```
GET /api.php/v1/GlpiPlugin%5CErm%5CRisk?range=0-49
```

## 9. Risk library and help

The wizard templates are in `data/risk-library/es.json` (Spanish), `pt.json` (Brazilian Portuguese) and `en.json` (all other languages). Each template
has a key, the key of its category (for example `operational.technology` or `ai.reliability`), the suggested treatment
decision, the name, the description, the causes, the consequences, the controls and the KRIs. They can be edited or
extended to fit the organization's reality (it is advisable to version the changes, because a plugin upgrade replaces
these files).

The help (guides by role, glossary and frequently asked questions) is in `data/help/es.json`, `pt.json` and `en.json`, with the
same approach: it can be adapted to the organization. The links for each task use fixed keys (`dashboard`, `myspace`,
`wizard`, `library`, `risks`, `actions`, `events`, `concern`, `ai`, `consolidated`, `report`, `categories`,
`methodology`).

The standard categories are recognized by an internal key, even if they are renamed. If a category was created or
renamed before version 2.2, its templates use the main category.

## 10. Uninstallation

**Setup → Plugins → ERM → Uninstall** (or `php bin/console plugin:uninstall erm`). It **deletes all the plugin's tables
and data** (risks, events, actions, indicators, AI assessments), its notifications and automatic action, its rights,
display preferences, document links, **notes** and history. Back up first: reinstalling **does not recover the data**.

**What is deliberately kept:** the "ERM - ..." role profiles (they may have users assigned). They are left without
plugin rights and, on reinstalling, they receive the default rights of their role again, as long as they have no plugin
rights row left (a profile whose rights were set to zero by hand is not modified). If you do not want to keep them,
delete those profiles from **Administration → Profiles**.

## 11. Languages

The plugin is available in English, Argentine Spanish (`es_AR`), Spanish from Spain (`es_ES`) and Brazilian Portuguese (`pt_BR`); it is displayed in
each user's language. To add a language, create a `.po` from `locales/erm.pot` and compile it to `.mo`.

## 12. Troubleshooting

| Symptom | Cause and solution |
|---|---|
| The menu does not appear after installing | The menu is stored in the session: log out and back in. |
| Screen changes are not visible after upgrading | Run `php bin/console cache:clear` (compiled templates). |
| "You do not have permission to perform this action" | Check the profile's matrix and the user's entity; with "See own" only your own risks are accessible. |
| E-mails are not arriving | Check that notifications and e-mail are enabled, the SMTP, the queue (Administration → Notification queue), that the user has an e-mail address and a profile in the risk's entity, and that GLPI's cron is running. |
| A Committee user cannot accept | They need the "Accept risks" right, the decision must be "Accept", and they cannot be the risk's owner, belong to its responsible group or be responsible for one of its actions or KRIs. |
| An accepted risk went back to "Assessed" | Something that was accepted changed (assessment, economic impact, treatment, owner or responsible group): the acceptance is revoked automatically and it has to be accepted again. |
| I cannot save the review policy or bring the dates forward | The "Categories, appetite and tolerance" right with Update and access to the entity is required. Each value must be a whole number from 1 to 36 (days for events: 1 to 365). Risks you cannot update are skipped when bringing dates forward. |
| No e-mail about neglected risks is sent | The escalation notification is created **inactive**: enable it (section 5.1), together with GLPI notifications and e-mail. While it is off nothing is sent or recorded. Also check that the automatic action **ermescalate** is active and that the recipients can see the risk. |
| A risk I expected is not in Neglected risks | It appears only when a reason reaches its deadline; closed and accepted risks never count; with "See own" you only see yours. Check the deadline for its level and type in its entity (a risk with no residual or inherent level uses the Medium one). |
| I cannot save the neglected risks deadlines | The same right as the review policy is required: "Categories, appetite and tolerance" with Update and access to the entity. Each value must be a whole number from 1 to 365. |
