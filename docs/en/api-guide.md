# API guide - ERM (Enterprise Risk Management)

Plugin version: 2.10.x · GLPI 12.0.x · PHP 8.2+

Since 2.6.0 the plugin publishes its data and operations in GLPI's **high-level API** (the one with OpenAPI and OAuth 2),
under the prefix `/ERM`. It is meant for integrations and AI agents: it follows the same rights, entities and rules as
the screen, every write can be simulated (`dry_run`) and every refusal comes with a stable error code.

The older API (`apirest.php`, "legacy API") keeps working as before, with two changes that are described in
section 4 and in the CHANGELOG.

## Contents

1. [Enable the API and create the OAuth client](#1-enable-the-api-and-create-the-oauth-client)
2. [Service accounts and AI agents](#2-service-accounts-and-ai-agents)
3. [Permissions](#3-permissions)
4. [Accepting risks through the API](#4-accepting-risks-through-the-api)
5. [Conventions](#5-conventions)
6. [Routes](#6-routes)
7. [Writing: response, dry_run and status codes](#7-writing-response-dry_run-and-status-codes)
8. [Error codes](#8-error-codes)
9. [Fields](#9-fields)
10. [Limits](#10-limits)
11. [Examples](#11-examples)

## 1. Enable the API and create the OAuth client

1. **Setup → General → API**: turn on **Enable API** (the high-level API; the "Legacy API" switch below it is a
   different one and is not needed). The page shows the URL of the API.
2. **Setup → OAuth clients → Add**: give it a name, select the grant **Password** (the one this guide uses) and the
   scope **api**. Save it and copy the **Client ID** and the **Client Secret**.
3. Ask for a token with the user and password of the GLPI user the integration will act as:

```bash
curl -s -X POST https://glpi.example.com/api.php/token \
  -d grant_type=password \
  -d client_id='<client-id>' \
  -d client_secret='<client-secret>' \
  -d username='svc-erm' \
  --data-urlencode password='<password>' \
  -d scope=api
```

```json
{"token_type":"Bearer","expires_in":3600,"access_token":"<access-token>","refresh_token":"<refresh-token>"}
```

4. Send the token in every request: `Authorization: Bearer <access-token>`. When it expires, ask for another one.

GLPI generates the OpenAPI document of all the routes, the plugin's included, at `https://glpi.example.com/api.php/doc.json`.
The API URL accepts the version (`/api.php/v2/ERM/Risk`) or none (`/api.php/ERM/Risk`); the examples use the former.

Keep the client secret and the password in a secrets manager, never in a repository.

## 2. Service accounts and AI agents

A program or an AI agent that uses the API acts **as a GLPI user** and has exactly that user's rights.

- Create a **dedicated user** for each integration, with a profile that has only the rights it needs (for example,
  "Corporate risk register" read, or read and update). Do not reuse a person's account.
- **Do not give service or AI accounts the "Accept risks" right** (`plugin_erm_accept`). Acceptance is a decision of the
  Risk Committee or the Board. The "ERM - Comité de riesgos" profile has that right: do not assign it to a service
  account.
- Do not give them the "Categories, appetite and tolerance" update right either, unless the integration really manages
  the review policy: with it the user can change the review policy (and, in the Risk Committee profile, the option
  described in the next section).
- Restrict the account by entity and, if it only has to see part of the risks, with "See own".

## 3. Permissions

Nobody sees or changes through the API what they could not see or change on screen.

- The rights are the same as on screen: `plugin_erm` (risks), `plugin_erm_treatment` (actions, KRIs and measurements),
  `plugin_erm_config` (categories and review policy), `plugin_erm_event` (events) and `plugin_erm_accept` (acceptance).
- The **entities** are the same: the user's active entities. A record of an entity the user cannot reach does not exist
  as far as the API is concerned (404).
- **"See own"** is respected in lists, in items and in the actions, KRIs, measurements and reviews of a risk. Actions,
  measurements and reviews are only reachable through a risk the user can see. For a risk that cannot be seen, the
  answer is the same as for a risk that does not exist (404): the existence of other people's risks is not disclosed.
  The same applies to GraphQL (read only), which uses the same schemas.
- Choose the **profile and entity** the request works with using headers (they must be among those of the user):

| Header | Value |
|---|---|
| `GLPI-Profile` | Profile id. If omitted, the user's default profile. |
| `GLPI-Entity` | Entity id. If omitted, the user's default entity. |
| `GLPI-Entity-Recursive` | `true` to include the child entities. |

The id of the profile and of the entity are those of GLPI (Administration → Profiles / Entities).

| Operation | Right needed |
|---|---|
| Read risks, their reviews, actions, KRIs and measurements; `ReviewCompliance` | See risks (all or own) |
| Read events | See loss events |
| Read categories | Same as on screen (read on the register or on the categories) |
| Create / change a risk | Create / update (or update own) risks |
| Create / change an action; record a measurement | Create / update on "Treatment and monitoring", plus see the risk |
| Record a review | The right to update that risk (owner, manager or committee) |
| Read the review policy and the starting points | "Categories, appetite and tolerance" read, and access to the entity |
| Save the policy, bring reviews forward (**also as a simulation**) | "Categories, appetite and tolerance" update, and access to the entity |
| Read neglected risks; simulate the escalation | See risks (all or own) |
| Read the neglected risks deadlines | "Categories, appetite and tolerance" read, and access to the entity |
| Save the neglected risks deadlines (**also as a simulation**); run the escalation for real | "Categories, appetite and tolerance" update, and access to the entity (in the real run, to every entity it would notify). Never "Accept risks" |

## 4. Accepting risks through the API

The setting **Allow accepting risks through the API** decides whether the API can accept, revoke or extend the
acceptance of a risk.

- It is **off** by default, on a new installation and on an upgrade.
- It lives in **the ERM tab of the root entity** (Administration → Entities → root entity → ERM), card "Risk acceptance
  through the API". It can only be changed **on screen**, by a user with the update right on "Categories, appetite and
  tolerance" who has access to the root entity. No API can change it, not even GLPI's general configuration. The
  **Risk Committee profile has that right**, so whoever accepts risks can also turn the option on.
- Every change is **logged** in the history of the root entity, with who and when.
- **While it is off**, any request that comes in through an API refuses to put or take away the status `accepted` and to
  change `acceptance_valid_until`, whatever rights the user has (code `acceptance_not_allowed`). It applies to **all**
  the GLPI APIs: the high-level one (`/ERM`) and the **legacy API (`apirest.php`)**; GraphQL is read only and does not write. On screen nothing changes.
- **While it is on**, acceptance, revocation and extension through the API follow the same rules as on screen: the user
  must have the "Accept risks" right, segregation of duties applies (the owner, the responsible group and the
  responsibles of actions and KRIs cannot accept) and the treatment decision must be "Accept". The risk history says
  the change was made through the API.
- The **automatic revocation** (when what was accepted changes) works in both cases: the response carries the warning
  `acceptance_revoked`.

Turn the option on only if you understand the consequence: **any program or AI agent that uses a user with the "Accept
risks" right will be able to accept risks.** The screen says so next to the checkbox.

## 5. Conventions

- Base URL: `https://glpi.example.com/api.php/v2`. Content: JSON (`Content-Type: application/json` for bodies; any other
  body type is refused with `invalid_value`).
- Lists accept GLPI's standard parameters: `filter` (RSQL, for example `filter=status==in_treatment`), `start`, `limit`
  and `sort`. The answer carries `Content-Range` (`0-49/130`) and is `206` when there are more rows than were returned.
  Reviews and measurements of a risk or a KRI are listed oldest first with `start` and `limit` only.
- **Read objects, write integers.** In reads, the related records are objects `{"id":..,"name":..}` (`entity`,
  `category`, `owner`, `group`). In writes they are sent as the **integer id** (`"owner": 7`, `"category": 3`); `0` or
  `null` clears them. Only `id` and `name` can be selected or filtered on in those objects.
- Filtering by a property the schema does not expose is **ignored** (it is not an error): check the result.
- Dates are `YYYY-MM-DD`; timestamps are read as ISO 8601. An empty string or `null` empties a date.
- The text of `message` follows the language of the request (`Accept-Language`) or of the user. Do not program against
  it: use `code` and `field`.

## 6. Routes

All the routes start with `/ERM`. The `{id}` are integers.

### Reading

| Route | What it returns | Parameters |
|---|---|---|
| `GET /Risk` | Risks | `filter`, `start`, `limit`, `sort` |
| `GET /Risk/{id}` | A risk | |
| `GET /Risk/{id}/Review` | Reviews of the risk, oldest first | `start`, `limit` |
| `GET /Action`, `GET /Action/{id}` | Treatment actions | as in `/Risk` |
| `GET /Action/{id}/Item` | Work associated to the action (tickets and project tasks) that the user can see, plus `hiddenCount` | |
| `GET /Indicator`, `GET /Indicator/{id}` | KRIs | as in `/Risk` |
| `GET /Indicator/{id}/Value` | Measurements of a KRI, oldest first | `start`, `limit` |
| `GET /Event`, `GET /Event/{id}` | Loss events | as in `/Risk` |
| `GET /Category`, `GET /Category/{id}` | Categories (`plugin_erm_categories_id` is the id of the parent) | as in `/Risk` |
| `GET /ReviewCompliance` | Review compliance (below) | `entity` (optional) |
| `GET /Entity/{id}/ReviewPolicy` | Review policy of the entity | |
| `GET /ReviewPolicy/Preset/{name}` | Cells of a starting point (`standard`, `demanding` or `annual`). Saves nothing | `entity` (optional) |
| `GET /Risk/Neglected` | Risks nobody is treating, most urgent first (below) | `entities_id`, `level`, `reason` (optional) |
| `GET /Entity/{id}/NeglectPolicy` | Deadlines matrix of neglected risks of the entity (below) | |

**`GET /ReviewCompliance`** works over the risks that are not deleted nor closed and that the user can see, in the
active entities or in the one given in `entity` (access to it is required). It returns:

| Field | Meaning |
|---|---|
| `active` | Risks considered |
| `current` | Risks whose review date is today or later (without a date, it is not current) |
| `reviewed` | Reviews done in the last 12 months |
| `onTime` | Of those, the ones done on or before their due date (the first review of a risk counts as on time) |
| `lateReviewIds` | Ids of the risks with at least one late review in the last 12 months |
| `notCurrentIds` | Ids of the risks whose review date is past or missing |

**`GET /Category/{id}`** is the same schema as the list; its fields are listed in section 9.

**`GET /Entity/{id}/ReviewPolicy`** returns `entity` `{id,name}`, `eventDays` (`own`: value of the entity or `null`;
`effective`: the one that applies) and `rows`: one row per root category plus the general row (`id` 0), each with its
`cells`: `level` (`low`, `medium`, `high`, `critical`), `input` (value saved by this entity, empty if it inherits),
`effective` (months that apply) and `origin` (`own`, `inherited` or `starter`). Only the categories the entity can use
are included. An entity that does not exist and one the user cannot reach receive the same answer (403).

### Writing

| Route | What it does | Body |
|---|---|---|
| `POST /Risk` | Creates a risk | Fields of the risk (section 9) |
| `PATCH /Risk/{id}` | Changes the fields sent | Fields of the risk |
| `POST /Risk/{id}/Review` | Records a review (a snapshot of the risk; reviews cannot be changed) | `comment` (mandatory), `review_date`, `next_review_date`, `conclusion`, `participants` |
| `POST /Action` | Creates an action of a risk (it takes the risk's entity) | `risk` (mandatory, id of the risk) and fields of the action |
| `PATCH /Action/{id}` | Changes the fields sent (risk and entity cannot be changed) | Fields of the action |
| `POST /Action/{id}/Item` | Links a ticket or a project task to the action | `itemtype` (`Ticket` or `ProjectTask`), `items_id` (both required), `comment` (up to 255 characters) |
| `DELETE /Action/{id}/Item/{linkId}` | Removes a link (the ticket or task is not deleted) | none |
| `POST /Indicator/{id}/Value` | Records a measurement of a KRI | `value` (mandatory), `value_date`, `comment` |
| `PUT /Entity/{id}/ReviewPolicy` | Saves cells of the review policy | `cells`, `event_review_days` |
| `POST /Entity/{id}/ReviewPolicy/BringForward` | Brings forward the next review of the risks beyond the policy | none |
| `PUT /Entity/{id}/NeglectPolicy` | Saves cells of the deadlines matrix of neglected risks | `cells` |
| `POST /Risk/Neglected/Escalate` | Notices of the escalation of neglected risks: a simulation unless `dry_run=false` | `entities_id`, `level`, `reason` (optional) |

All of them accept `dry_run` (section 7). It defaults to `false`, except in `BringForward` and `Escalate`, where it defaults to `true`.
Deleting, purging, writing events, defining KRIs and links of a risk to other items (except the work of an action), documents, AI systems and reports are **not** available
through the API.

**`PUT /Entity/{id}/ReviewPolicy`**
- `cells` must be a JSON object (a JSON array is rejected with `invalid_value`) `{"<categoryId>": {"<level>": months|null}}`. Category `0` is the general row. Months are whole
  numbers from 1 to 36; `null` makes the cell inherit. The cells that are not sent are not touched.
- `event_review_days` (days an event counts, 1 to 365; `null` inherits) is only changed if it is sent.
- Everything is validated before saving and saved in one transaction: if any cell is wrong nothing is saved.
- An empty body (or one without changes) is `ok` and leaves no history.

**`POST /Entity/{id}/ReviewPolicy/BringForward`** brings the next review of the risks of the entity (and its child
entities) that are beyond the policy forward to today plus their months. It never moves a date later. **It is a
simulation unless `dry_run=false` is sent.** It returns `moved`, `skipped` (totals), `ids` (moved, or that would be
moved) and `skippedIds` (skipped because the user cannot update them). The ids only include risks the user can see; the
totals can include risks of child entities that the user cannot reach, which are counted but not named.

### Neglected risks

A risk is neglected when a reason (stuck in its status, review overdue, action overdue or without a responsible, high
impact with no treatment) has lasted at least the deadline of its level and type; closed and accepted risks never count
(the rules are explained in the [user manual](user-manual.md#52-neglected-risks)). The deadlines come from a matrix by
entity, root category and level, with starter values of 7, 15, 45 and 90 days (Critical, High, Medium, Low) and a range
of 1 to 365. Levels 1, 2 and 3 are reached at 1, 2 and 3 times the deadline, counted from the day the reason started.

**`GET /Risk/Neglected`** returns a JSON array (empty if there are none) with the risks the user can see, most urgent
first. Filters in the URL: `entities_id` (the entity and its children), `level` (`low`, `medium`, `high`, `critical`:
the risk's residual level, else inherent, else medium) and `reason` (`stalled_state`, `overdue_review`,
`overdue_action`, `no_treatment`). An unknown filter or an invalid value is `unknown_field` or `invalid_value` (422); an
entity that is out of reach or does not exist is `not_allowed` (403), with `{"errors":[{"code","field","message"}]}`.
Fields of each item (section 9): `id`, `name`, `entities_id`, `level`, `owner_id`, `deadline_days`,
`escalation_level`, `urgency` and `reasons`.

**`POST /Risk/Neglected/Escalate`** computes the notices of the escalation: who would be told, at which level and why.
**It is a simulation unless `dry_run=false` is sent**, and a simulation sends and writes nothing. It accepts the same
filters as the list, in the body (`entities_id`, `level`, `reason`), and answers
`{"ok", "dryRun", "sent", "plan": [{"risk_id", "level", "reason", "days", "recipients": [userId...]}]}`: `plan` has one
notice per risk and reason, `recipients` are user ids limited to people who can see the risk, and `sent` is the number
of notices really sent (0 in a simulation). The real run:
- needs the right to change the ERM settings ("Categories, appetite and tolerance" with Update) **on every entity of the
  notices it would send**, and never the right to accept risks; otherwise it answers `not_allowed` (403) and sends
  nothing;
- sends only if the administrator enabled GLPI notifications and the escalation notification (created inactive:
  administration guide, 5.1); otherwise `sent` is 0 and **nothing is recorded as sent**;
- records each notice sent (it does not repeat the same level and reason within 7 days, nor sends a lower level after a
  higher one) and leaves a line in the history of the risk;
- runs with the rights of the user. The daily automatic action `ermescalate` is what notifies every entity; this route
  is for on-demand use.

A refusal comes with `"ok": false`, `"sent": 0` and `"plan": []`. The simulation only needs read access to risks. `dry_run`
accepts the same values and spellings as the other writes (section 7).

**`GET /Entity/{id}/NeglectPolicy`** returns `entity` `{id,name}` and `rows`: one row per root category (with `key`, the
text key of the category, and `name`) plus the general row (`key` `*`), each with its `cells`: `level` (`low`, `medium`,
`high`, `critical`), `input` (value saved by this entity as text, empty if it inherits), `effective` (days that apply) and
`origin` (`own`, `inherited` or `starter`). It needs read access to "Categories, appetite and tolerance" and access to
the entity; an entity that does not exist and one the user cannot reach receive the same answer (403).

**`PUT /Entity/{id}/NeglectPolicy`**
- The body only accepts `cells`: a JSON object `{"<categoryKey>": {"<level>": days|null}}`, where `*` is the general row
  and the keys are those of `GET`. Days are whole numbers from 1 to 365 (an integer or text of digits); `null` (or the
  empty text) makes the cell inherit. The cells that are not sent are not touched.
- Everything is validated before saving and saved in one transaction: if any cell is wrong nothing is saved. The errors
  are `invalid_days`, `unknown_level` and `unknown_category`, with `field` `cells.<categoryKey>.<level>` (`cells.<categoryKey>`
  for the last one); another field of
  the body is `unknown_field`, and a `cells` that is not an object, `invalid_value`.
- It needs "Categories, appetite and tolerance" with Update and access to the entity (**also as a simulation**). An
  empty body is `ok` and leaves no history; each change leaves a line in the history of the entity. The answer is the
  one of every write (section 7); `id` is the id of the entity.

### Standards

The standards catalogue (user manual, 5.3) has six routes. The language of the names follows that of the token user.
The shipped content is a draft to be validated by someone who knows the standard and a guide that does not replace the
standard. **Own standards are created, changed and deleted only in the entity screen, not through the API in this
version.**

**`GET /Standards`** returns an array with the standards available to the active entity of the token, or to the one in
`entities_id`: `key`, `number`, `title`, `managed_in_grc`, `custom`, `active` and `area_count`. An entity out of reach is
`not_allowed` (403) and an unknown parameter `unknown_field` (422), with `{"errors":[{"code","field","message"}]}`.

**`GET /Standards/{key}/Coverage`** returns the coverage of an **active** standard: `standard`, `summary` (areas
`uncovered`, `at_risk` and `covered`) and `areas`, each with `key`, `name`, `summary`, `state`, `counts` (`treated`,
`untreated`, `pending`) and `risks` (`id`, `name`, `state`). Only risks the user can read are counted or listed. A
standard managed in GRC Manager has no areas. An unknown or inactive standard is `not_found` (404). Filter:
`entities_id` (the entity and its children). The rules are those of the screen (user manual, 5.3).

Since 2.12.0 each area also carries `evidence` and each risk `gaps`, and the response adds `evidence_summary`.
`evidence` is `proven` or `unproven` for **covered** areas and `null` for partial or uncovered ones. `gaps` is `null`
for a risk that is not treated, and for a treated one the list of what is missing: `review` (no recorded review whose next
date has not passed) and/or `work` (no non-cancelled action with a started or closed linked ticket or project task); an
empty list means supported (a closed or accepted risk always has an empty list). `evidence_summary` is
`{"proven": n, "unproven": n}` over the covered areas. `summary`, `state` and `counts` do not change, and the same read
rights apply. It is not a compliance measure (user manual, 5.3).

**`GET /Standards/Overview`** (2.11.0) returns `standards`: one row per active standard with `key`, `number`, `title`,
`basis` (`areas`: from areas linked to risks; `grc`: from GRC Manager effectiveness tests), `full`, `partial`, `none`
and `total`. Only the `grc` row (ISO 27001) also carries `themes` (`A.5` to `A.8`, each with `full`, `partial`, `none`,
`total` and `risks`); that row appears only if GRC Manager is active and the user can read it. Filter: `entities_id`
(the entity and its children). The 27001 control figures (`full`, `partial`, `none`, `total`) are global to GRC
Manager and the entity filter does not change them; `themes.*.risks` counts control-risk links (a risk linked to two
controls of a theme counts twice) of the GRC risks the user can see in the session's active entities, and the filter
does not change it either. Controls whose code is outside A.5 to A.8 count in `total` but in no theme, so the themes
may add up to less than `total`. Without GRC figures the 27001 row is absent. An entity out of scope is
`not_allowed` (403) and an unknown parameter or an invalid `entities_id` is `unknown_field` / `invalid_value` (422).
`Overview` is not a standard key. The rules are in the user manual, 5.3.

**`GET /Risk/{id}/StandardAreas`** returns `risk_id`, `links` (`standard`, `area`, `standard_number`, `standard_title`,
`area_name`, `summary`, `orphan` and `standard_active`) and `suggestions` (the same without the last two). It needs read
access to the risk; one that does not exist and one the user cannot read are the same 404. **A suggestion is a
proposal: it is never linked on its own.**

**`PUT /Risk/{id}/StandardAreas`** **replaces the whole set** of areas of the risk with the one sent:

```json
{"links": [{"standard": "iso9001", "area": "supplier_reliability"}], "dry_run": false}
```

- **It is a simulation unless `dry_run=false` is sent** (like `BringForward`): a simulation validates, reports and
  changes nothing. `dry_run` is read as in section 7; odd values (`null`, `""`, a list, `"maybe"`) are `invalid_value` and
  nothing is changed.
- It needs the right to edit the risk's assessment, not only to accept it: a profile with just the acceptance right is
  refused (**also as a simulation**). Every **new** pair must exist in the catalogue of the
  entity of the risk and its standard must be active there: `unknown_area` or `standard_inactive` otherwise, with
  `standard` and `area` in the error. **Pairs already linked are kept** if sent back even if the standard was deactivated
  or the area left the catalogue; leaving a pair out removes it.
- The answer: `ok`, `dryRun`, `saved` (links added), `removed` (taken away), `removedLinks` (the pairs removed, or that
  would be) and `errors` (`code`, `standard`, `area`, `field`, `message`). Each change leaves a line in the history of
  the risk. Other fields in the body are `unknown_field`; a `links` that is not a list, or an item without exactly
  `standard` and `area`, `invalid_value`.

**`GET /Entity/{id}/Standards`** returns `entity` `{id,name}` and `standards`: for each one `key`, `number`, `title`,
`custom`, `managed_in_grc`, `explicit` (this entity's own choice: `true`, `false` or `null` if it inherits), `effective`
(what applies) and `source_entity` (the entity whose choice applies; `null` if nobody chose, because a standard is
**inactive by default**). It needs the ERM configuration right (**Categories, appetite and tolerance**) and access to the
entity; an entity that does not exist and one out of reach receive the same 403.

**`PUT /Entity/{id}/Standards`** body `{"standards": {"iso9001": true, "iso37001": false, "iso37301": null}}`: `true`
activates, `false` deactivates, `null` removes the choice of the entity so that it inherits; the keys not sent are not
touched. Everything is validated first and saved in one transaction. An unknown key is `unknown_key` (422, `field`
`standards.<key>`), a value that is not `true`, `false` or `null`, `invalid_value`. It needs the configuration right with
Update on the entity (**also as a simulation**). **Here the default is to apply** (`dry_run=true` simulates), unlike
`PUT /Risk/{id}/StandardAreas`. The answer is that of every write (section 7); each change leaves a line in the history
of the entity.

Neither route creates rights: service and AI accounts keep not having the right to accept risks and nothing here uses it.

## 7. Writing: response, dry_run and status codes

Every write answers the same JSON (`BringForward` adds its counters):

```json
{"ok": false, "dryRun": true, "id": null,
 "errors":   [{"code": "acceptance_not_allowed", "field": "status", "message": "..."}],
 "warnings": []}
```

| Field | Meaning |
|---|---|
| `ok` | `true` if the change was applied (or, in a simulation, would be applied) |
| `dryRun` | `true` if it was a simulation |
| `id` | Id of the created or changed item; `null` in a simulation or when `ok` is `false` |
| `errors` | What was refused: `code` (stable), `field` (field of the body, or `null`) and `message` |
| `warnings` | What the change did besides what was asked (for example `acceptance_revoked`). Empty if `ok` is `false` |

| Status | When |
|---|---|
| `201` | Created (`POST` that is not a simulation) |
| `200` | Changed, or a successful simulation of any write |
| `403` | Missing right (`not_allowed`) |
| `404` | The item or its risk does not exist or cannot be seen (`not_found`) |
| `422` | A rule or the validation refused it (any other code) |

An error status always comes with `"ok": false` and nothing is saved.

### dry_run

`dry_run=true` runs the real operation, with the same rules, **inside a transaction that is rolled back**: it leaves no
data, no history, no queued notifications. It goes in the body (`"dry_run": true`) or in the URL (`?dry_run=true`).

- Accepted values: `true`, `1`, `"1"`, `"true"` (simulate) and `false`, `0`, `"0"`, `"false"` (apply). Anything else,
  including `"si"`, `"yes"`, an empty value or a list, is refused with `invalid_value` on `dry_run`, and **nothing is
  written**. The same if the body and the URL disagree, or if the name is written differently (`dryRun`, `dry-run`).
- **The default is to apply**, except in `BringForward` and `Escalate`, where the default is `true` (simulation): send `dry_run=false`
  to move the dates.
- A simulation also reports the errors the real write would report.
- What a simulation **does not undo**: calls that other plugins make from their hooks to the outside (messages, calls to
  other systems) because they leave the database; and the **consumed identifiers** (a simulated creation uses up an
  auto-increment id, so the next real id may skip numbers).

## 8. Error codes

`field` is the name used in the body (`entity`, `category`, `owner`, `group` and the rest) or, for the policy,
`cells.<category>.<level>` / `event_review_days`; it is `null` when the error is about the whole request.

| Code | Status | Meaning |
|---|---|---|
| `not_found` | 404 | The item does not exist or the user cannot see it (also the parent risk or KRI) |
| `not_allowed` | 403 | Missing right, an `entity` that is out of reach or does not exist (the same answer for both), or a field the user cannot change (for example, a user who only has the acceptance right changing the assessment, or changing `is_recursive` without the right to share). Also the review of a risk the user cannot update |
| `invalid_value` | 422 | Value out of the list (status, treatment, velocity, trend, conclusion...), of the wrong type, out of range (ratings 0 to 5), too long, a `category`, `owner` or `group` that does not exist or is not valid for the entity, a body that is not JSON, an invalid `dry_run`, or a malformed `cells` |
| `unknown_field` | 422 | The body or the URL has a field or parameter the route does not know (also `entity` in a `PATCH`, or `risk` in the `PATCH` of an action) |
| `read_only_field` | 422 | The field is calculated or internal (`id`, scores, levels, `users_id_acceptance`, dates of creation...) and cannot be written |
| `name_required` | 422 | A mandatory text is empty (`name` of the risk, of the action) |
| `invalid_date` | 422 | A date that is not `YYYY-MM-DD` or does not exist (for example `2027-02-30`) |
| `invalid_amount` | 422 | An amount that is not a number (a rule of the model; on the `/ERM` routes `invalid_value` usually comes first) |
| `code_taken` | 422 | The `code` of the risk is already used in the entity |
| `entity_not_allowed` | 422 | Rule of the model for moving an item to an entity the user cannot access (on `/ERM` the entity is refused earlier, with `not_allowed`) |
| `invalid_risk` | 422 | The risk of the action or the review is not valid or cannot be seen |
| `comment_required` | 422 | A review without a comment |
| `treatment_plan_required` | 422 | A risk with the treatment "Mitigate" or "Transfer" cannot be closed without a treatment plan |
| `acceptance_not_allowed` | 422 | The option "Allow accepting risks through the API" is off (section 4) |
| `acceptance_right_missing` | 422 | Accepting or revoking without the "Accept risks" right, or setting `acceptance_valid_until` without it |
| `acceptance_treatment_required` | 422 | To accept, the treatment decision must be "Accept" |
| `acceptance_date_invalid` | 422 | `acceptance_valid_until` must be a future date, and only exists on an accepted risk |
| `segregation_of_duties` | 422 | The user is linked to the risk (owner, responsible group, responsible of an action or KRI) and cannot accept it |
| `invalid_days` | 422 | `event_review_days` outside 1 to 365 (also when saved from screen or from the legacy API), or a day count of the neglected risks matrix that is not a whole number from 1 to 365 |
| `invalid_months` | 422 | A cell of the policy is not a whole number from 1 to 36 (the empty text is not `null`) |
| `unknown_level` | 422 | The level of a cell (review policy or neglected risks deadlines) is not `low`, `medium`, `high` or `critical` |
| `unknown_category` | 422 | The category of a cell does not exist, or the entity cannot use it (in the neglected risks deadlines it is the category key, or `*`) |
| `unknown_preset` | 404 | The starting point is not `standard`, `demanding` or `annual` (only in `GET /ReviewPolicy/Preset/{name}`) |
| `invalid_itemtype` | 422 | `itemtype` is neither `Ticket` nor `ProjectTask` (only in `POST /Action/{id}/Item`) |
| `invalid_target` | 422 | The ticket or task does not exist, the user cannot see it, it is a template or the id is not an integer: the same answer in every case |
| `already_linked` | 422 | That work is already linked to the action |
| `unknown_area` | 422 | The area does not exist in the catalogue of the entity of the risk (`PUT /Risk/{id}/StandardAreas`) |
| `standard_inactive` | 422 | The standard of a new pair is not active for the entity of the risk |
| `invalid_pair` | 422 | A link without a standard or without an area |
| `unknown_key` | 422 | The standard key does not exist for the entity (`PUT /Entity/{id}/Standards`) |
| `rule_rejected` | 422 | A rule refused the change without giving its reason |

The `ticket_rejected` code exists only for the screen (creating a ticket from the action); no API route creates tickets, so the API never returns it. A `linkId` that does not belong to the action returns `not_found`.

Warning:

| Code | Meaning |
|---|---|
| `acceptance_revoked` | The risk changed after its acceptance (assessment, economic impact, treatment decision, owner or group), so the acceptance was revoked and the risk went back to "Assessed". The Committee must accept it again. The change was saved |

Notes: `acceptance_*` and `segregation_of_duties` are the rules of the screen. The rules also include
`review_immutable` (a recorded review cannot be modified), which no `/ERM` route can trigger because none changes a
review. A refusal before the operation starts (no right, no `id`, invalid body) comes with the same JSON. The **read**
routes answer GLPI's standard error (`{"status":..,"title":..,"detail":..}`, for example 404 for a risk that is not
visible), and the policy reads and the preset answer `{"errors":[{"code","field","message"}]}` with 403 or 404.

## 9. Fields

### Risk (`/Risk`)

Reads return all of these. Writes accept the ones that are not read-only.

| Field | Type | Write | Notes |
|---|---|---|---|
| `id` | integer | no | |
| `code` | text, up to 32 | yes | Empty on creation: assigned automatically |
| `name` | text, up to 255 | yes | Mandatory |
| `description`, `causes`, `consequences`, `existing_controls`, `justification` | text | yes | |
| `entity` | `{id,name}` / integer | on creation only | Default: the active entity. It cannot be changed afterwards |
| `is_recursive` | boolean | yes | Shared with the child entities. **Default `false` on creation** |
| `is_deleted` | boolean | no | |
| `category`, `owner`, `group` | `{id,name}` / integer | yes | |
| `inherent_probability`, `inherent_impact`, `residual_probability`, `residual_impact`, `target_probability`, `target_impact` | integer 0 to 5 | yes | 0 = not assessed |
| `inherent_score`, `inherent_level`, `residual_score`, `residual_level`, `target_score`, `target_level` | | no | Calculated |
| `control_effectiveness` | text | yes | `""`, `none`, `low`, `medium`, `high` |
| `velocity` | text | yes | `""`, `immediate`, `short`, `medium`, `long` |
| `trend` | text | yes | `""`, `up`, `stable`, `down` |
| `treatment` | text | yes | `""` (no decision), `mitigate`, `transfer`, `avoid`, `accept` |
| `status` | text | yes | `identified`, `assessed`, `in_treatment`, `accepted`, `closed` (`accepted` is subject to section 4) |
| `economic_impact_min`, `economic_impact_max` | number | yes | |
| `target_date`, `review_date`, `last_review_date` | date | yes | `review_date` is the next review; the policy sets it when it is not sent |
| `acceptance_valid_until` | date | yes | Subject to section 4 |
| `users_id_acceptance`, `date_acceptance` | | no | Who accepted and when |
| `date_creation`, `date_mod` | timestamp | no | |

### Action (`/Action`)

`id`, `plugin_erm_risks_id` (read; on creation it is sent as `risk`), `entity` (read; the action takes the entity of its
risk), `name` (mandatory), `owner`, `due_date`, `status` (`planned`, `in_progress`, `done`, `cancelled`),
`completion_date`, `cost`, `comment`, `date_creation`, `date_mod`. An action created already `done` does not get a
completion date by itself (as on screen); one changed to `done` does, if it has none.

### Associated work and execution (`/Action/{id}/Item`, `execution`)

**`execution`** comes in `GET /Action` and `GET /Action/{id}` (read only). It is the computed status of the action from
the linked work, calculated with all the real data:

```json
{"status":"delayed","declared":"in_progress","flags":["declared_done_work_pending"],
 "counts":{"total":3,"closed":1,"started":1,"notStarted":1,"removed":0,"overdue":1,"unassigned":0},
 "workClosedOn":null,"onTime":null,"nextDue":"2027-01-15"}
```

`status` is `no_work`, `done`, `delayed`, `in_progress` or `planned`; `flags`, from `declared_done_work_pending`,
`work_done_not_declared`, `overdue_without_work`, `work_removed` and `close_date_unknown` (the first three are
discrepancies); `workClosedOn` and `nextDue` are `YYYY-MM-DD` dates or `null`; `onTime` is `true`, `false` or `null`.
The rules are those of the user manual (5.1). **It is not searchable or filterable and GraphQL does not return it.** It
is informational: it does not change `status`. No ids or titles of the work.

**`GET /Action/{id}/Item`** returns `{"items":[{"id","itemtype","items_id","state","dueDate","closedOn","comment"}],"hiddenCount":n}`.
`id` is the link's, `state` is `missing`, `removed`, `closed`, `started` or `not_started` and the dates are
`YYYY-MM-DD`. Work the user cannot see is not listed (no `itemtype`, no `items_id`, no title): it is only counted in
`hiddenCount`. You need the right to view actions (otherwise 403 `not_allowed`); an action or risk the user cannot see gives 404
`not_found`. Work deleted from GLPI (`state` `missing`) is still listed.

**`POST /Action/{id}/Item`** answers `201` with the link id. You must be able to update the action and see the work. An
`itemtype` outside the list gives `invalid_itemtype`; an `items_id` that does not exist, that the user cannot see, of a
template or that is not an integer gives `invalid_target` (the same answer in every case, so as not to reveal whether it
exists); linking the same work twice gives `already_linked`. **`DELETE`** answers `200`; a `linkId` that is not of that
action gives `not_found`, and removing a link to work the user cannot see gives `not_allowed` (unless the work no longer
exists or is in the trash). Both writes accept `dry_run`.

**There is no route to create tickets.** Create the ticket with GLPI's API and link it afterwards with
`POST /ERM/Action/{id}/Item` (creating it from the action on screen has its own checks). The links as seen by GLPI's
legacy API follow the same rule: the legacy list only returns links to work the user can read (the others are not listed or counted), and a link read directly omits `itemtype`, `items_id` and the comment of work that is not readable.

### KRI (`/Indicator`, read only)

`id`, `plugin_erm_risks_id`, `name`, `unit`, `direction`, `threshold_warning`, `threshold_critical`, `frequency`,
`source`, `savedsearches_id`, `owner`, `comment`, `date_creation`, `date_mod`.

### Measurement (`/Indicator/{id}/Value`)

`id`, `plugin_erm_indicators_id`, `value_date` (default: today), `value` (mandatory, a number), `comment`,
`date_creation`.

### Review (`/Risk/{id}/Review`)

Read: `id`, `plugin_erm_risks_id`, `review_date`, `owner` (who recorded it), `participants`, `conclusion`, `comment`,
the snapshot of the assessment at that moment (`inherent_*`, `residual_*`, `target_score`, `target_level`, `status`,
`treatment`), `next_review_date`, `due_date` (the date in force when it was recorded), `date_creation`.
Write: `review_date` (default: today), `next_review_date` (default: the one the policy gives), `conclusion`
(`unchanged`, `updated`, `escalated`, `close`), `participants`, `comment` (mandatory).

### Event (`/Event`, read only)

`id`, `name`, `description`, `root_cause`, `entity`, `is_recursive`, `is_deleted`, `event_type`, `status`,
`occurrence_date`, `detection_date`, `category`, `owner`, `gross_loss`, `recoveries`, `net_loss`, `date_creation`,
`date_mod`.

### Category (`/Category`, `/Category/{id}`, read only)

`id`, `name`, `completename` (full path), `plugin_erm_categories_id` (parent, 0 for a root), `level`, `entity`,
`is_recursive`, `comment`, `appetite_level`, `tolerance_level`, `appetite_statement`, `date_creation`, `date_mod`.

### Neglected risk (`/Risk/Neglected`, read only)

| Field | Meaning |
|---|---|
| `id`, `name`, `entities_id` | Id, name and entity of the risk |
| `level` | `low`, `medium`, `high` or `critical`: residual level, else inherent, else medium |
| `owner_id` | Owner of the risk (0 if it has none) |
| `deadline_days` | Days a reason may last before the first notice, from the deadlines matrix |
| `escalation_level` | 1 (owner), 2 (group or supervisor) or 3 (Committee): the highest reached by any reason |
| `urgency` | Number to sort by, higher first (grows with the level and with how many times the deadline is exceeded) |
| `reasons` | List of `{reason, since, days}`: the reason (`stalled_state`, `overdue_review`, `overdue_action`, `no_treatment`), the date it started (`YYYY-MM-DD`) and the days since then; only the reasons that reached the deadline |

## 10. Limits

- **Parameters repeated in the URL are not detected**: with `?dry_run=true&dry_run=false` the server only gets one value.
  Send each parameter once, and preferably `dry_run` in the body.
- **A user with "See own" who creates a risk gets its `id` back** even if the risk is then not visible to them (for
  example, they did not make themselves the owner). The screen lets them do the same.
- `is_recursive` is `false` by default on creation.
- Filtering by a non-exposed property is ignored; the lists of reviews and measurements have no maximum `limit`.
- An empty `PATCH` or `PUT` is `ok` and does not save or log anything.
- A **simulation** does not undo what leaves the database (hooks of other plugins) and consumes ids (section 7).
- The validation described here (unknown or read-only fields, values out of list) only applies to the `/ERM` routes.
  Screen and legacy API keep their behaviour, except for the acceptance option and the range of `event_review_days`.

## 11. Examples

The examples use `https://glpi.example.com`, a token in `$TOKEN` and, when they are needed, the headers
`GLPI-Profile` and `GLPI-Entity`. Replace the ids with those of your installation.

```bash
API=https://glpi.example.com/api.php/v2
AUTH="Authorization: Bearer $TOKEN"
JSON="Content-Type: application/json"
```

**List risks (the first 20 in treatment)**

```bash
curl -s -H "$AUTH" "$API/ERM/Risk?filter=status==in_treatment&limit=20"
```

**One risk, working as another profile and entity**

```bash
curl -s -H "$AUTH" -H "GLPI-Profile: 12" -H "GLPI-Entity: 0" -H "GLPI-Entity-Recursive: true" "$API/ERM/Risk/42"
```

**Create a risk** (`201`)

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Risk" \
  -d '{"name":"Supplier outage","category":3,"owner":7,"inherent_probability":3,"inherent_impact":4,"treatment":"mitigate"}'
# {"ok":true,"dryRun":false,"id":42,"errors":[],"warnings":[]}
```

**Change a risk, simulating first** (`200`, nothing saved)

```bash
curl -s -X PATCH -H "$AUTH" -H "$JSON" "$API/ERM/Risk/42" -d '{"status":"in_treatment","dry_run":true}'
# {"ok":true,"dryRun":true,"id":null,"errors":[],"warnings":[]}
```

**A refused acceptance** (`422`, option off)

```bash
curl -s -X PATCH -H "$AUTH" -H "$JSON" "$API/ERM/Risk/42" -d '{"status":"accepted"}'
# {"ok":false,"dryRun":false,"id":null,"errors":[{"code":"acceptance_not_allowed","field":"status","message":"..."}],"warnings":[]}
```

**Link a ticket to an action, simulating first** (`200`, then `201`)

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Action/17/Item" -d '{"itemtype":"Ticket","items_id":1234,"dry_run":true}'
# {"ok":true,"dryRun":true,"id":null,"errors":[],"warnings":[]}
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Action/17/Item" -d '{"itemtype":"Ticket","items_id":1234}'
# {"ok":true,"dryRun":false,"id":9,"errors":[],"warnings":[]}
curl -s -H "$AUTH" "$API/ERM/Action/17/Item"
# {"items":[{"id":9,"itemtype":"Ticket","items_id":1234,"state":"started","dueDate":"2027-01-15","closedOn":null,"comment":""}],"hiddenCount":0}
```

**Record a review**

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Risk/42/Review" \
  -d '{"comment":"Controls tested, no change.","conclusion":"unchanged","participants":"Risk owner"}'
```

**List the reviews of a risk**

```bash
curl -s -H "$AUTH" "$API/ERM/Risk/42/Review?limit=10"
```

**Create an action** (the risk goes in `risk`, as a whole number: `42.0` is refused with `invalid_value`)

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Action" \
  -d '{"risk":42,"name":"Sign a second supplier","owner":7,"due_date":"2027-06-30"}'
```

**Change an action**

```bash
curl -s -X PATCH -H "$AUTH" -H "$JSON" "$API/ERM/Action/17" -d '{"status":"done"}'
```

**List actions, KRIs, events and categories**

```bash
curl -s -H "$AUTH" "$API/ERM/Action?filter=status==planned"
curl -s -H "$AUTH" "$API/ERM/Indicator"
curl -s -H "$AUTH" "$API/ERM/Event"
curl -s -H "$AUTH" "$API/ERM/Category/3"
```

**Measure a KRI**

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Indicator/5/Value" -d '{"value":3.5,"value_date":"2026-12-01"}'
curl -s -H "$AUTH" "$API/ERM/Indicator/5/Value"
```

**Review compliance**

```bash
curl -s -H "$AUTH" "$API/ERM/ReviewCompliance?entity=0"
# {"active":24,"current":20,"reviewed":31,"onTime":27,"lateReviewIds":[3,9],"notCurrentIds":[5,11,12,30]}
```

**Read the review policy and a starting point**

```bash
curl -s -H "$AUTH" "$API/ERM/Entity/0/ReviewPolicy"
curl -s -H "$AUTH" "$API/ERM/ReviewPolicy/Preset/standard?entity=0"
```

**Save part of the policy, simulating** (the cells that are not sent are not touched)

```bash
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Entity/0/ReviewPolicy?dry_run=true" \
  -d '{"cells":{"0":{"low":12,"high":6},"4":{"high":3,"critical":null}},"event_review_days":30}'
```

**Bring reviews forward: first the simulation (the default), then the real one**

```bash
curl -s -X POST -H "$AUTH" "$API/ERM/Entity/0/ReviewPolicy/BringForward"
# {"ok":true,"dryRun":true,"moved":3,"skipped":1,"ids":[4,8,15],"skippedIds":[16],"errors":[]}
curl -s -X POST -H "$AUTH" "$API/ERM/Entity/0/ReviewPolicy/BringForward?dry_run=false"
```

**Neglected risks: list, simulation and real run**

```bash
curl -s -H "$AUTH" "$API/ERM/Risk/Neglected?level=critical&reason=overdue_review"
# [{"id":12,"name":"...","entities_id":0,"level":"critical","owner_id":7,"deadline_days":7,"escalation_level":2,
#   "urgency":8.0,"reasons":[{"reason":"overdue_review","since":"2026-12-01","days":14}]}]
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Risk/Neglected/Escalate" -d '{"entities_id":0}'
# {"ok":true,"dryRun":true,"sent":0,"plan":[{"risk_id":12,"level":2,"reason":"overdue_review","days":14,"recipients":[7,3]}]}
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Risk/Neglected/Escalate?dry_run=false" -d '{"entities_id":0}'
```

**Read and save the deadlines** (`*` is the general row; the cells that are not sent are not touched)

```bash
curl -s -H "$AUTH" "$API/ERM/Entity/0/NeglectPolicy"
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Entity/0/NeglectPolicy?dry_run=true" \
  -d '{"cells":{"*":{"critical":5,"low":null}}}'
```

**Standards: list, coverage, risk areas and activation**

```bash
curl -s -H "$AUTH" "$API/ERM/Standards"
# [{"key":"iso9001","number":"ISO 9001","title":"Quality management systems","managed_in_grc":false,"custom":false,"active":true,"area_count":11}]
curl -s -H "$AUTH" "$API/ERM/Standards/iso9001/Coverage"
# {"standard":{...},"summary":{"uncovered":10,"at_risk":1,"covered":0},"areas":[{"key":"supplier_reliability","name":"...",
#   "state":"at_risk","counts":{"treated":0,"untreated":1,"pending":0},"risks":[{"id":12,"name":"...","state":"untreated"}]}]}
curl -s -H "$AUTH" "$API/ERM/Risk/12/StandardAreas"
# {"risk_id":12,"links":[],"suggestions":[{"standard":"iso9001","area":"supplier_reliability","area_name":"...",...}]}

# Simulation (the default): what would be linked and what removed
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Risk/12/StandardAreas" \
  -d '{"links":[{"standard":"iso9001","area":"supplier_reliability"}]}'
# {"ok":true,"dryRun":true,"saved":1,"removed":0,"removedLinks":[],"errors":[]}
# Real: dry_run=false
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Risk/12/StandardAreas" \
  -d '{"links":[{"standard":"iso9001","area":"supplier_reliability"}],"dry_run":false}'
# A pair of an inactive standard
# {"ok":false,"dryRun":false,"saved":0,"removed":0,"removedLinks":[],"errors":[{"code":"standard_inactive","standard":"iso37001","area":"tone_from_top",...}]}

# Activation: read, then switch on (applies) and let a sub-entity inherit
curl -s -H "$AUTH" "$API/ERM/Entity/0/Standards"
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Entity/0/Standards" -d '{"standards":{"iso9001":true}}'
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Entity/2/Standards?dry_run=true" -d '{"standards":{"iso9001":null}}'
```
