# User manual - ERM (Enterprise Risk Management)

Plugin version: 2.10.x · GLPI 12

This manual explains how to use the corporate risk register day to day. Installation and permissions are covered in the
[administration guide](admin-guide.md).

**Where do I start?**

- If you only need to know what is expected of you: [quick guides by role](quick-guides.md) (one page per role).
- If you want to see how everything fits together: [complete end-to-end case](full-case.md).
- If you have a specific question: [frequently asked questions](#19-frequently-asked-questions) at the end of this manual.
- Inside the tool: **Corporate risks (ERM) > Help and glossary** (guide by role, glossary and frequently asked questions).

## Help inside the tool

You do not need to know the methodology to get started:

- Every field of the risk form has a **"?"** with an explanation and an example. The help for the impact shows your
  company's amounts for each level.
- Above the form and above each tab there is a **"What is ... for?"** box: click it to read it.
- The form shows **suggestions to improve the risk** when information is missing or something is inconsistent (for
  example, a residual level higher than the inherent one, or a decision to mitigate without actions). They do not block
  saving.
- The dashboard counts the risks **with quality suggestions**; one click opens the list.

### Register a risk step by step (wizard)

On the dashboard or in "My ERM workspace", **Register a risk step by step** opens a wizard with five questions in plain
language:

1. What could happen? (the event, the area and who manages it)
2. Why could it happen and what would it cause? (causes and consequences)
3. How likely and how serious, if nothing protected us? (with your company's amounts)
4. What protects us today? (controls, whether they work, and what the risk looks like with them)
5. What are we going to do? (decision, first action and review date)

The wizard fills in the risk form; afterwards you can adjust everything in the form.

### Getting started and methodology

Whoever administers ERM sees the **Getting started** card on the dashboard: impact criteria, appetite, assigned
profiles, review policy, first risks, assessments, KRIs, first review, first snapshot and notifications. Each step is
checked off automatically when the data meets it, and the card disappears once everything is done.

**Download the methodology (PDF)** (on the dashboard, on the Board report page and in the help) generates the
methodology document with the current configuration: scales with your company's amounts, matrix, appetite and
tolerance by category, roles, acceptance, monitoring and quality criteria. It serves as audit evidence and as training
material.

**Risk library**: 25 typical risks of a contact center with financial clients and AI services, with their usual causes,
consequences, controls and indicators. **Use this template** opens the wizard with the data preloaded so you can adapt
it.

## 1. Concepts

| Concept | What it means in the plugin |
|---|---|
| **Corporate risk** | An uncertain event that may affect the organization's objectives (not only IT's). |
| **Category** | Hierarchical classification: Strategic, Financial, Operational, Compliance and legal, Fraud, Reputational, ESG and climate. It is created at installation in the language of the person installing and can be adapted. |
| **Inherent risk** | The level of the risk **without** taking existing controls into account. |
| **Residual risk** | The level of the risk **after** the existing controls. This is the one compared with the appetite. |
| **Appetite** | The maximum residual level the organization **wishes** to take on in a category. |
| **Tolerance** | The maximum **admissible** residual level. Exceeding it requires immediate action. |
| **Loss event** | Something that happened: an incident with a loss, a **near miss** (it happened but cost nothing) or an unexpected gain. It is the evidence that the risk materializes. |
| **Own risk** | A risk you own, a risk of your area, or one where you have an action or an indicator assigned. |

## 2. Where to find it

Menu **Corporate risks (ERM)** (the plugin always has its own top-level menu, also when GLPI GRC Manager is installed):

- **Corporate risks (ERM)**: dashboard.
- **My ERM workspace**: my actions, my indicators and my risks.
- **Neglected risks**: risks nobody is treating, most urgent first, with the reason and the escalation level.
- **Standards**: coverage of the risks by the standards each entity follows (ISO 9001, 37001, 37301, 26000 and your own), area by area.
- **Integrated risk map**: corporate, information security and supplier risks together.
- **Board report**: PDF report and quarterly snapshots.
- **Corporate risk register**: list and search.
- **Action plans**: all treatment actions.
- **Loss events**: database of incidents with economic effect, near misses and unexpected gains.
- **Reports received**: risk and incident reports sent by staff (for the risk team).
- **AI systems**: inventory of artificial intelligence systems and their impact assessments.
- **Categories and appetite (ERM)**: taxonomy, appetite and tolerance.

What you see depends on your profile: with "See own" only your risks appear, and a notice on the dashboard says so.

## 3. Assessment scales (5×5 matrix)

**Probability**: 1 Rare (< 5% per year) · 2 Unlikely (5-25%) · 3 Possible (25-50%) · 4 Likely (50-80%) ·
5 Almost certain (> 80%).

**Impact**: 1 Insignificant · 2 Minor · 3 Moderate · 4 Major · 5 Catastrophic. Each organization defines the economic
thresholds of each level in its methodology (for example, in the appetite statement); also consider the legal,
reputational and operational impact, not only the economic one. Amounts are entered in the organization's currency.

**Level** = probability × impact: **1-4 Low**, **5-9 Medium**, **10-16 High**, **20-25 Critical**.

## 4. Registering a risk

1. **Corporate risk register → Add**.
2. **Identification**: name of the risk (write it as an event: "Deterioration of the loan portfolio due to..."),
   category, owner, responsible group, description, **causes** and **consequences**. The code is assigned
   automatically with your company's prefix (for example RC-001 or CDV-001).
3. **Inherent assessment**: probability and impact without controls. The level is calculated on saving. Fill in the
   velocity and the minimum and maximum economic impact (accepts `1.500.000,50` or `1500000.5`, in the organization's
   currency).
4. **Existing controls and residual risk**: describe the controls, their effectiveness and the trend; then the residual
   probability and impact. If GRC Manager is installed, the form shows the result of the latest test of the ISMS
   controls linked to the risk (directly or through the linked ISMS risks): if any failed, review the effectiveness and
   the residual level. The **position against appetite** of the category is shown.
5. **Target risk**: the probability and impact that the treatment plan has to reach, and the date. Normally within the
   appetite of the category.
6. **Treatment**: choose the decision (Mitigate, Transfer, Avoid, Accept), the status, the justification and the
   review dates. If you leave the review date empty on a new risk that is already assessed, the system fills it in
   using the [review policy](#91-review-policy).
7. **Save**.

![Risk form](../screenshots/risk-form.png)

## 5. Treatment plan

**Treatment plan** tab of the risk. At the top, the **treatment effectiveness**: inherent → residual → target, the
progress of the plan (closed actions) and the status:

| Status | Meaning |
|---|---|
| Target reached | The residual is already at or below the target level. |
| Treatment in progress | Open actions remain. |
| Plan completed, target not reached | All actions were closed but the residual did not go down: the plan or the controls need to be reviewed. |
| Above target without plan | The residual exceeds the target and there are no actions. |


- **Add**: description, responsible, due date and estimated cost.
- **Update**: change the status (Planned, In progress, Done, Cancelled). When you mark "Done", the date is filled in
  if you did not provide it.
- Overdue actions are highlighted in red and appear on the dashboard.
- A risk to be **mitigated or transferred cannot be closed** without at least one action.
- Each action has its own form (description, responsible, due date, status, cost, comments and history): click the
  description.

**Action plans** (menu): gathers the actions of all the risks you can see, with GLPI's search engine (filters by
responsible, status, due date, entity or risk level; export to Excel/PDF; saved searches). From the dashboard, "See all
action plans" opens the overdue actions.

![Action plans](../screenshots/action-plans.png)

### 5.1 Associated work and verified execution

An action can say **what work carries it out**. In the action's **Associated work** tab you link GLPI **tickets** and
**project tasks** (tasks, not whole projects). That way the status you declare is checked against what really happened
in those tickets and tasks. On the ticket or project task, the **ERM actions** tab lists the actions that use it (only
those of risks you can see). Each of these screens, and the dashboard card, has a short help text on how to read it.

- **Linking**: there is a ticket picker and a project task picker, with an optional comment. They offer only what you
  can see, including work of another entity. Task templates cannot be linked and the same work cannot be linked twice
  to one action. You need to be able to update the action.
- **Unlinking** does not delete the ticket or the task.
- **Create ticket**: the button opens a window with the title (the action's name) and the description (the action's,
  the risk and a link) to edit. The ticket is created with you as requester, the action's owner as assignee, in the
  action's entity and **without a due date** (the SLA defines it). If the owner cannot be assigned, the ticket is
  created without an assignee and you get a warning. The ticket and the link are created together or not at all.
  GLPI's ticket business rules run afterwards and may, for example, move the ticket to another entity. The button
  appears if you can create tickets and edit the action.

**Status of each link** (always read from GLPI, never stored):

| Status | Ticket | Project task |
|---|---|---|
| Not started | New or pending approval | No progress and no actual start date |
| In progress | Assigned, planned or waiting | Progress above 0 or an actual start date |
| Closed | Solved or closed | Progress 100% or a project state flagged "finished" |
| In the trash | In the trash | In the trash |
| Deleted from GLPI | No longer exists | No longer exists |

The closing date is the ticket's solve date (or, if missing, its close date) and the task's actual end date. A waiting
ticket counts as in progress and pending, with the due date stored in the ticket.

**Execution status.** From the links, ERM computes a status and shows it next to the declared one. The first rule that
applies wins (links in the trash or deleted count neither as pending work nor as evidence):

| Status | When |
|---|---|
| No evidence | There are no valid links |
| Done | All valid work is closed |
| Delayed | There is pending work and the action's due date passed, or a pending item's own due date passed |
| In progress | Some work is started or closed, and none of the above applies |
| Planned | Work is linked, nothing started and nothing overdue |

**The computed status is informational only: it never changes the action's declared status**, leaves no history and does
not enter the treatment effectiveness. It is computed for any declared status, "Cancelled" included (those actions do
not count in the indicators or the discrepancies). If a ticket is reopened, the action stops being "Done" on its own.

**Warnings.** Next to the status, those that apply are shown, in this order:

| Warning | When |
|---|---|
| Declared done, but linked work is still open | Declared "Done" and valid work is not closed |
| All linked work is closed, but the action is not marked done | Computed "Done" and declared "Planned" or "In progress" |
| Overdue and without linked work | The action is not done or cancelled, is overdue and has no work |
| Some linked work was deleted or is in the trash | Any link in the trash or deleted (informational) |
| Some work was closed without a recorded date | Computed "Done" and some closing has no date |

The first three are **discrepancies** between what is declared and what is real.

**On time.** For actions computed "Done", the latest closing date of the work is compared with the action's due date:
"On time" or "Late". There is no result if the action has no due date or a closing has no date. It is independent of
the completion date that was declared.

Worth keeping in mind:

- **Closing proves that the work finished, not its quality.** GLPI has no "cancelled" status: a ticket closed as "not
  applicable" counts as closed.
- **The overdue action reminder does not change**: it keeps going out (daily summary, dashboard) while the declared
  status is not "Done" or "Cancelled", even if all the work is closed. It is what prompts you to update the action.
- **Who sees what**: the computed status and the counters are calculated with all the real data and anyone who can see
  the action sees them. The type, title, status and due date of each link are shown only if you can see that ticket or
  task; for the rest only the number appears ("N associated items you cannot see").
- **History**: the action records "Associated work: Ticket #123 linked", "unlinked", "created from the action" or
  "deleted from GLPI", with the type and number, never the title. If a ticket or task is purged in GLPI, the link is
  removed automatically and that history line remains.
- Execution is also shown in the **Execution** column of the treatment plan and of the action list, in the plan summary
  (number of discrepancies) and in **My ERM workspace**.

### 5.2 Neglected risks (2.9.0)

A risk is **neglected** when the people responsible are not treating it: it has been in the same status for too long,
its review or its treatment actions are overdue, or it has a high impact and no action to treat it. ERM does not change
anything on the risk and does not decide for anyone: it **shows** these risks, most urgent first, and **warns** the
responsible people in levels.

Where: menu **Corporate risks (ERM) > Neglected risks**. You need permission to see risks; with "See own" only your own
appear.

**The four reasons.** A risk can have several at once. Closed and accepted risks never count.

| Reason | When it applies | The days count from |
|---|---|---|
| Stuck in its current status | The risk is open (Identified, Assessed or In treatment) and its status has not changed | The last change of status in its history; if there is none, the creation date |
| Review overdue | The next review date has passed | That date |
| Treatment action overdue or without a responsible | An action that is neither done nor cancelled is past its due date, or has no responsible | The oldest due date among the overdue actions; for an action without a responsible that is not overdue, the creation date of the risk |
| High impact with no treatment action | The risk is High or Critical, in **Assessed** status and has no action at all | The day it entered the Assessed status |

**Deadline and levels.** Each risk has a deadline in days that depends on its **level** (the residual one; if it is
missing, the inherent one; if both are missing, Medium) and on its **type** (the root category). The starter values are
Critical 7, High 15, Medium 45 and Low 90 days, and the administrator can change them for each entity (administration
guide, 4.2). A risk appears in the list when the days of one of its reasons reach the deadline, and the **escalation
level** is the highest one reached by any of its reasons, counting from the day that reason started:

| Level | Reached at | Who is told |
|---|---|---|
| 1 | The deadline | The risk's owner |
| 2 | Twice the deadline | The responsible group or, if there is none, the owner's supervisor (the owner is told too) |
| 3 | Three times the deadline | The Committee (the users who can accept risks) |

If the owner has no supervisor and the risk has no group, the notice goes straight to the Committee.

**The screen.** Filter by entity, level and reason. Each row is a risk, most urgent first (urgency grows with the level
of the risk and with how many times its deadline has been exceeded). The columns are: **Risk** (link to the form),
**Entity**, **Level**, **Why it is neglected** (each reason with its days; hold the cursor over the days to see the date
it started; below, the deadline of the risk), **Escalation** (1/3, 2/3 or 3/3 with its text) and **Owner** ("No owner"
if there is none). Whoever has the "Categories, appetite and tolerance" right also sees the notices the next run would
send. Nothing is sent from this screen.

**Notices.** Once a day ERM sends the notices that are due, but only if the administrator enabled the notifications
(administration guide, 5.1). The same notice is not repeated within 7 days, and if the reason goes away there are no
more. You only receive notices about risks you can see, and each one is recorded in the risk's history.

**What to do.** Treat the cause: change the status when it has really changed, record the review, give each action a
responsible and a due date, add an action to a High or Critical risk that has none. When the reason disappears the risk
leaves the list.

### 5.3 Standards catalogue (2.10.0)

The standards catalogue answers a question that comes up before every audit: **for each standard that applies to my
organization, which areas are covered by treated risks and which are left uncovered?** It does not certify anything and
does not score compliance: it shows how the risks of the register cover the themes of each standard.

**What ships.** ISO 9001 (quality), ISO 37001 (anti-bribery), ISO 37301 (compliance) and ISO 26000 (social
responsibility). Each one has 10 to 11 **areas**, named by theme in plain words ("Reliability of suppliers", "Conflicts
of interest"), each with a short summary in our own wording. ERM stores **no text of any standard**: of each one only its
number and public title are quoted. **The content is a draft to be validated by someone who knows the standard, and a
guide that does not replace the standard**; the screen says so. ISO/IEC 27001 appears as a card **Managed in GRC
Manager**: its controls and evidence live there, ERM defines no areas for it. Your own standards (for example an
occupational safety one) can be added by the administrator (administration guide, 4.3).

**Standards start inactive.** Nothing shows until the administrator activates the standards that apply to the entity.

**Where.**
- Screen: menu **Corporate risks (ERM) > Standards**. You need permission to see risks. One card per active standard,
  with the number of areas in each state and a table with, for each area, its name and summary, its state (text and icon,
  never colour alone), the linked risks (with a link to the form) and how many are treated, untreated or pending. The
  **Entity** filter shows the entity and its children (only those you can access).
- Tab **Standards** of each risk: the areas the risk is linked to.

**Linking a risk to areas (tab Standards of the risk).**
- **Linked areas**: standard and area, with a button to remove the link. Changing links needs the right to update the
  risk; without it the tab is read only.
- **Suggested areas**: ERM proposes the areas of the active standards that usually relate to the category of the risk
  (or to its parent category). **A suggestion is only a proposal: nothing is linked until you confirm it with Confirm.**
  "Dismiss for now" links nothing and stores nothing: the suggestion simply shows again next time. A category without an
  internal key (renamed or your own) gives no suggestions.
- **Link another area**: pick any area of the active standards of the risk's entity.
- If the standard is later deactivated the links are **kept** and shown as "standard not active for this entity"; an area
  that left the catalogue is shown as "area no longer in the catalog". They do not count in the coverage screen.

**How the states are computed.** Only the risks **you can read** are counted or listed. Each linked risk is:

| Risk state | When |
|---|---|
| Treated | Closed; or Accepted with a valid acceptance (valid or about to expire); or In treatment with at least one action (cancelled actions do not count) |
| Untreated | In treatment with no action; or Accepted with an expired acceptance or with no acceptance date; or Identified or Assessed with a High or Critical level |
| Pending | Identified or Assessed with a Low or Medium level (or without a level), and any other status: it is neither one nor the other yet |

The level used is the residual one; if it is missing, the inherent one. Each **area** is then:

| Area state | When |
|---|---|
| Uncovered | No readable risk is linked to it |
| At risk | At least one linked risk is untreated |
| Covered | It has linked risks and none is untreated (pending risks do not make an area at risk) |

An area with no risk is "uncovered", which is not the same as at risk: it means nobody has asked yet whether that theme
applies. Use the list of uncovered areas to prepare an audit.

**The Managed in GRC Manager card.** For ISO/IEC 27001 the card has no areas of its own: it says the standard is
managed in GRC Manager and, when GRC figures are available to you, adds a table by Annex A theme (A.5 to A.8) with the
controls that are Full coverage, Partial coverage and Not covered, and a line with the **Other controls** (those whose
code is outside A.5 to A.8; they count in the total but in no theme). It links to GRC Manager only if GRC Manager is
active and you may view its risks.

**Coverage map by standard (2.11.0).** Besides the detail by area, the main dashboard has a **Coverage by standard**
block (with a link to the Standards screen): one bar per active standard showing how many areas or controls are
**Full coverage**, **Partial coverage** or **Not covered**. The rules:

| Basis | Full | Partial | Not covered |
|---|---|---|---|
| ISO 27001, by effectiveness tests (GRC Manager), per control | The last effectiveness test of the control was effective | It has tests but the last one was partial or ineffective | It has no test |
| Catalogue standards, by areas linked to risks | It has linked risks and none is untreated | Some linked risk is untreated | It has no linked risk |

**GRC Manager is the source of truth for ISO 27001 and ERM does not compete with it.** The 27001 figures are read from
GRC Manager when it is active and the user can read it; they are shown by Annex A theme (A.5 organizational, A.6 people,
A.7 physical, A.8 technological) in the Standards screen and in the dashboard. Without GRC Manager (or without
permission to read it) the 27001 row is absent from the dashboard and from the API, and ERM shows only its own
standards; the Standards screen keeps the "Managed in GRC Manager" card without figures. ERM writes nothing to GRC.

**Evidence indicator (2.12.0).** In the Standards screen, each area that is already **Covered** also shows whether
the coverage can be demonstrated to an auditor:

- **Demonstrable**: every treated risk of the area has support. A closed risk, or an accepted one with a current
  acceptance, counts as supported (the closing or the dated acceptance is already the record). A risk in treatment is
  supported only if it has a **recorded review whose next date has not passed** (a next date filled in automatically
  on a risk that was never reviewed does not count) and **registered work**: at least one non-cancelled action with a
  started or closed linked ticket or project task (a ticket not started yet, or a removed one, does not count).
- **Without support**: at least one treated risk lacks something. Under that risk the screen says what is missing:
  **Missing review** or **Missing registered work**. An area covered only by risks still pending (none treated) is
  also Without support, because there is nothing to demonstrate.

Areas that are partial or uncovered show no indicator. The line above the table adds up the demonstrable areas and
those without support. The indicator **does not change** the coverage states or the figures of 2.11.0, it is **not a
measure of compliance**, and ISO 27001 (managed in GRC Manager) shows nothing new.

**Limits to keep in mind.**
- "By effectiveness tests" **is not a measure of compliance or implementation**: it says which controls have a
  test and how the last one came out, nothing more.
- GRC Manager does not document the applicability or implementation of a control: a not-applicable control without
  tests counts as **Not covered**.
- Tests **do not expire yet**: an effective test from years ago still counts as full coverage.
- The control figures of 27001 (full, partial, none and total) are **global to the GRC Manager installation, not per
  ERM entity** (controls have no entity). The **risk links** of each theme are the GRC risks you can see in the active
  entities of your session and with your GRC Risk right. The Entity filter changes neither: it only affects the
  catalogue standards.
- "Risk links" counts control-risk links, so a risk linked to two controls of a theme counts twice.
- Controls whose code is outside A.5 to A.8 count in the total but in no theme; the screen shows them as **Other
  controls**.

## 6. Key risk indicators (KRI)

**Indicators (KRI)** tab:

1. **New indicator**: name, unit, direction ("higher is worse" or "lower is worse"), warning threshold, critical
   threshold and frequency.
2. **Record value**: date, value and comment. The chart shows the last 12 measurements in green (normal), orange
   (warning) or red (critical).

KRIs in warning or critical state appear on the dashboard.

**Automatic KRIs**: when creating the indicator, choose the source "GLPI saved search (number of results)" and one of
your own saved searches (for example, open incidents of a category); whoever administers the ERM settings can use any
visible search. The value is the number of results: it is measured on its own according to the frequency (automatic
action ermkri) or with **Measure now**.

![Indicators](../screenshots/kri.png)

## 7. Formal acceptance of a risk

Accepting a risk is a decision for Management or the Risk Committee:

1. The owner proposes the **Accept** decision with its justification.
2. A user with the **Accept risks** right opens the risk, leaves the decision as "Accept", changes the status to
   **Accepted** and saves.
3. The system automatically records **who and when** accepted it.

**Validity**: the acceptance is valid until the "Acceptance valid until" date (12 months by default, set by the
Committee). 30 days before, the owner receives a notice and the dashboard shows it under "Acceptances to renew". To
renew it, the Committee extends the date: it is recorded as a new acceptance.

Rules:

- **Segregation of duties**: nobody linked to the risk can accept it: neither the **owner**, nor the members of the
  **responsible group**, nor the **people responsible for its actions or its KRIs**. The check uses the values that
  remain after saving, so handing the risk over to someone else in the same operation does not make the person
  accepting eligible. The list of people who can accept already excludes them.
- Without the right, the "Accepted" option does not appear; revoking an acceptance also requires the right.
- The Committee can only change the decision, the status, the justification and the review dates: the assessment is
  locked.
- **The acceptance is revoked automatically when what was accepted changes.** If, after acceptance, the assessment
  (inherent, residual or target), the economic impact, the treatment decision, the owner or the responsible group
  changes, the risk goes back to "Assessed", the who, when and validity of the acceptance are cleared, and the Committee
  must accept it again. The system tells you on screen when this happens. Changing the review date or the justification
  does not revoke it.

## 8. Linking with other items

**Related items** tab: choose the type (ISMS risk or process, control, obligation, supplier, contract, application,
equipment, project, group, change) and the item. From those objects, the **Corporate risks** tab shows the reverse
path. Example: the corporate cyberattack risk linked to the ransomware and phishing risks of the ISMS.

When the item is a GRC Manager business process you may see, the tab shows under its name the category and the RTO, RPO
and MTPD in hours (those that are 0 are omitted; "Not set" if none is defined). ERM only reads them; they are kept in
GRC Manager.

## 9. Risk reviews

**Reviews** tab: each periodic review (workshop, committee) is recorded as evidence.

1. If the assessment changed, update it first in the main tab.
2. In **Reviews**, fill in the date, the **conclusion** (assessment confirmed, updated, escalated to the Committee or
   proposed for closure), the **participants**, comments and the **next review**. The field comes prefilled from the
   [review policy](#91-review-policy) and below it shows [why that date](#93-why-this-date).
3. **Record review**: a snapshot of the assessment at that moment is saved (inherent, residual, target, status and
   decision). Reviews cannot be modified. The last and next review dates of the risk are updated.

If you leave the next review empty, the system uses the one given by the policy, counted from the date of the review
you recorded. If the risk has no level yet (it is not assessed), there is no policy to apply and a date 12 months away
is proposed.

The **Evolution of the risk** chart shows how the inherent, residual and target levels changed at each review.

### 9.1 Review policy

The **review policy** defines **how often a risk is reviewed** according to its current **level** (the residual; if it
has no residual, the inherent) and its **type** (the root category: Financial, Operational, etc.). It is expressed in
**months between reviews** (from 1 to 36). It is defined by whoever administers ERM in each entity (see the
[administration guide](admin-guide.md#41-review-policy)); until someone configures it, the plugin's **starter values**
apply (months between reviews):

| Risk type | Low | Medium | High | Critical |
|---|---|---|---|---|
| Financial | 12 | 6 | 3 | 3 |
| Operational | 12 | 12 | 6 | 3 |
| Compliance and Fraud | 12 | 6 | 3 | 3 |
| Strategic, Reputational, ESG, AI and any other category | 12 | 12 | 6 | 6 |

A high financial risk is therefore reviewed every 3 months and a low one once a year. An entity can change these
values and its sub-entities inherit them.

**When the next review date is calculated:**

- **New risk without a review date**: the system sets it to today plus the months of the policy, as long as the risk
  already has a level. If it is not assessed yet, it stays without a date and the form keeps showing the quality
  suggestion until it is assessed; once assessed, the date is filled in by itself using the policy.
- **When recording a review**: the next review is proposed using the policy, counted from the date of that review. You
  can change it; if you leave it empty, the policy's date is used.

When the plugin is updated, **no date already entered is modified**.

### 9.2 Triggers that bring the date forward

In addition, the system **brings forward** the next review when something relevant happens, without anyone having to
remember:

| What happens | What the system does |
|---|---|
| **The level of the risk gets worse** (for example, from Medium to High) | The next review becomes the nearer of the current date and today plus the months of the **new** level. |
| **A loss event or a near miss is linked** to the risk | The next review becomes the nearer of the current date and today plus the entity's **days for events** (30 by default). |
| **A risk is created without a date** | It receives the policy's date (see 9.1). |

Rules worth knowing:

- **It only brings forward, never pushes back.** If the date the risk already has is nearer (for example, one you set
  by hand), it is left alone. A deadline is only lengthened when a review is recorded.
- **A level that improves changes nothing.** Neither does an unexpected gain: only **losses** and **near misses**
  count.
- **The event must have occurred on or after the date of the last review** (or the risk must never have been
  reviewed): an earlier event may already have been considered in that review, so loading old history does not move
  dates. An event without an occurrence date counts as recent. It applies at every link, also when the risk is linked
  while the event is being created.
- **Changing the category of the risk triggers nothing.**
- **Every automatic change leaves a line in the risk's history** with the reason, for example "Next review brought
  forward to 2027-03-01: level increased". If the date was already earlier, nothing is done and nothing is recorded.
- It works the same when the change comes from the screen or from the API: it does not depend on anyone having the
  browser open.
- A risk with a valid acceptance follows the same rules: bringing the review date forward does not revoke the
  acceptance (see chapter 7), but a worsening of the level does, because it changes the assessment.

### 9.3 Why this date

Next to the **Next review** field of the risk form and of the **Reviews** tab, a short explanation shows which rule
gives the deadline and where it comes from. For example:

- "High + Financial: every 3 months (policy of entity Example Co)": the deadline comes from what that entity saved.
- "High + Financial: every 3 months (starter value)": nobody configured that cell and the value that comes with the
  plugin is used.

This is what to show an auditor to justify a date: level, type, months and which entity the rule comes from. It does
not appear while the risk has no level. The explanation speaks about the **rule**: the date in the field may be
earlier if a trigger brought it forward (the risk's history says when and why).

### 9.4 The "review date beyond the policy" warning

Among the quality suggestions of the form this one appears: *"The review date is further away than the review policy
for this level allows: bring the date forward or review the risk now."* It flags the risks whose next review is later
than today plus the months of their policy (for example, a date set by hand 12 months away on a risk that must be
reviewed every 3).

- **It only appears after the risk's entity, or a parent entity, has saved a policy.** An entity that never configured
  one has no rule and therefore gets no warning: when the plugin is updated, the dashboard does not fill up with
  warnings overnight.
- It is a quality suggestion like the others: it does not block saving and does not generate an e-mail. Risks without a
  level or without a date do not get this warning (the ones without a date already have their own).
- There is no "accepted exception" field: if you deliberately leave a date further away, record the reason in the
  review comment.

### 9.5 The "Reviews up to date" dashboard card

The **Reviews up to date** card on the dashboard summarizes compliance with two numbers:

- **Active risks with a current review date**, for example `42 / 50`: of the active risks (not closed or deleted), how
  many have the next review **not yet overdue**. A risk without a date counts as not current. Clicking the number (or
  **See risks without a current review date**, which appears when any are missing) opens the list of the risks that are
  missing, with the button to go back to the dashboard.
- **Reviews in the last 12 months done on time**, for example `18 / 20` (both numbers on the card open a detail: this one, when any review is late, lists the risks concerned): a review is **on time** if it was recorded on
  or before the date the risk had set. It is compared with the deadline that was in force **when the review was
  recorded** (including advances due to events or level, and dates set by hand): that deadline is saved in each
  review. For reviews that predate this feature, the next review set by the previous review of the same risk is used,
  and the first review of a risk counts as on time.

The numbers turn orange when there are risks or reviews past their deadline. They serve as evidence that the rule is
being met.

## 10. E-mail notifications

If the administrator enabled GLPI notifications, the plugin notifies you by e-mail:

- **When a risk is assigned to you** as owner, or **a treatment action** as responsible (not if you assign it to
  yourself).
- **When an action of your risk is completed** (if you are the owner). If it was the last open action, the notice says
  whether the risk reached its target or whether the assessment or the plan needs to be reviewed.
- **Daily digest** per risk, sent to its owner and to the people responsible for the actions and indicators involved:
  overdue actions or actions due within 7 days, a review that is overdue or due within the next 14 days, residual above
  the appetite or the tolerance, KRIs in warning or with a pending measurement, a plan completed without reaching the
  target, and an assessment below the loss history. The same alert is repeated at most once a week.
- **Escalation of neglected risks**, if the administrator enabled that notification: the owner, the group or supervisor
  and the Committee are told, by levels, when a risk stays neglected (see 5.2). The same notice is repeated at most once
  every 7 days.

All of this is also always visible in **My ERM workspace** and on the dashboard.

## 11. Integrated map and Board report

**Integrated risk map**: brings together the corporate risks (ERM) with the information security and supplier risks of
GRC Manager (if it is installed and you have access), counted by level, with the list of high and critical risks from
all sources. The **consistency** check flags the corporate risks assessed below their linked ISMS or supplier risks: a
corporate risk aggregates them, so it should not be lower.

**Board report** (PDF): choose which quarter to compare with and download it. It includes an executive summary with the
variation, changes in the period (risks that went up, went down, new ones, ones that left or returned to appetite,
closed ones), residual heat map, risks outside appetite, the top ten, treatment, losses and the integrated view. It is
generated for the entity selected in GLPI.

![Board report](../screenshots/board-report.png)

The **quarterly snapshots** save the assessment of all risks at the start of each quarter (automatic action) and allow
periods to be compared. Whoever has the configuration right can take one by hand.

## 12. Reporting a risk or an incident

Anyone can report something that went wrong, almost went wrong or could go wrong. In the simplified interface it is in
the **Plugins → ERM** menu; in the standard interface, in **My ERM workspace → Report a risk or an incident**. You
choose the type (something happened with a loss, it almost happened, it could happen), describe it and send it. Under
**My reports** you follow the status: received, taken into account or closed without action (with the reason).

The optional **Type of risk** list tells the risk team what kind of risk it is ("I don't know" is fine). If your
organization uses the GLPI GRC Manager plugin, information security is not in the list: under the list you see "Is this
an information security issue? Report it here" (only if your profile may use GRC Manager's self-service report), which
takes you to that report. If GRC Manager is active but your profile may not use that report, information security is
neither offered in the list nor linked: choose "I don't know" and the risk team will classify it.

The risk team reviews them under **Reports received** and records them as a **loss event** (incidents and near misses)
or as a **corporate risk** to be assessed, or closes them explaining why. The dashboard shows how many are waiting for
review.

## 13. AI systems and impact assessments

**Inventory** (**AI systems** menu): for each system, its purpose and use case, type (generative AI, speech,
analytics, prediction, vision, automated decision), deployment and provider, model, owner, personal or sensitive data,
affected people, human oversight and **AI Act class** (minimal, limited, high, prohibited).

**Impact assessment** (system tab, ISO/IEC 42001 6.1.4): for nine dimensions (bias, privacy, transparency, safety,
reliability and hallucinations, human oversight, misuse, social impact, legal compliance) the impact is scored from 1
to 5 with its rationale. The **overall level** follows the worst dimension (and rises to critical with three
significant dimensions). Mitigations, residual impact and the next assessment are entered.

Workflow: **draft → submitted for approval → approved or rejected**. It is approved by someone with the "Approve
assessments" right (AI or Risk Committee) who is **not the author**; an approved assessment is not modified (a new one
is created). From an approved assessment of medium level or above, **Create corporate risk** registers the risk in the
"Artificial intelligence" category, linked to the system.

**Governance gaps** (in the form and on the dashboard): systems in development or production of limited or high risk
without a valid approved assessment, and prohibited practices.

## 14. Loss events and history

ISO 31000 asks that the analysis rely on trustworthy information. Loss events are that evidence.

**Recording an event**: menu **Loss events → Add**, or better, from where it was handled: tab **Loss events → Record a
loss event** of a ticket, problem, change or risk. The form is filled in with the data of the origin (name,
description, date, entity) and the event stays linked.

![Recording from a ticket](../screenshots/event-from-ticket.png)

- **Type**: loss, near miss or unexpected gain. Only losses count for the probability; near misses show that the risk
  is active.
- **Dates** of occurrence (mandatory) and detection.
- **Gross loss and recoveries** (insurance, claims). The **net loss** is calculated automatically.
- **Root cause**, to learn from the event.
- **Linked risks and items** tab: an event can materialize several risks and be associated with several tickets.
- When a loss or near miss is linked to a risk, its next review may be brought forward (see
  [9.2](#92-triggers-that-bring-the-date-forward)).

**What the history says** (**Loss events** tab of the risk):

![Risk history](../screenshots/risk-loss-history.png)

- **Annual frequency**: loss events of the last 3 years, divided by 3.
- **Annual probability**: the probability that at least one event occurs in the year (1 − e^−frequency), converted to
  the scale: 1 event in 3 years ≈ 28% (Possible); 4 events in 3 years ≈ 74% (Likely).
- **Suggested impact**: the largest net loss against the entity's **economic impact criteria**.
- It is compared with the **residual** assessment. If the history suggests a higher level, an alert appears: review the
  assessment, or document why the history is no longer representative (for example, the controls were strengthened
  after the events).

The system **suggests**, it does not change the assessment: the decision belongs to the risk owner.

**Quantitative analysis** (same tab):

- **Expected annual loss according to the assessment**: the center of the probability band × the center of the economic
  impact range.
- **Expected annual loss according to the history**: annual frequency × average net loss of the events.
- **Monte Carlo simulation**: 10,000 simulated years with the observed frequency and the recorded losses; it shows the
  median, the **P90** (in 9 out of 10 years the loss is lower) and the P99. It is useful for sizing insurance,
  provisions or the appetite in money.

If the expected loss according to the history is much higher than the one from the assessment, a warning appears.

![Event register](../screenshots/loss-events.png)

## 15. My ERM workspace

A personal screen with what you have to do:

- **My pending actions**, ordered by due date (overdue ones in red, those due within the next 30 days in orange). You
  can change the status without opening the risk.
- On each action, next to the status, the **execution** computed from the linked work (see 5.1).
- **KRIs I measure**: last value, **next measurement** according to the frequency and a field to record the value on
  the spot.
- **Risks I own** (as owner or through your area), with their level, position against appetite and next review.

## 16. Dashboard

![Dashboard](../screenshots/dashboard.png)

- **Indicators** by residual level and total maximum economic exposure.
- Inherent and residual **heat maps**: each cell shows how many risks it holds and their codes (hover to see them all).
  Comparing both maps shows the effect of the controls.
- **Risks and exposure by category**.
- **Outside appetite**: residual risks above the appetite (orange) or above the tolerance (red).
- **Top 10 residual risks**, **overdue actions** and **KRIs in alert**.
- **Every number can be clicked**: the cards by level, each cell of the heat maps, each category, the per-entity
  counters, "outside appetite" and "KRIs in alert" open the list of the risks behind them, with the filter applied to
  the view and a button to go back to the dashboard.

![Detail from the dashboard](../screenshots/drilldown.png)

- **Assessment vs. loss history**: the risks whose assessment is lower than what their history suggests, and the net
  losses of the last 12 months.
- **Treatment effectiveness**: how many risks reached the target, are in progress, completed the plan without reaching
  it, or are above the target without a plan ("See risks to act on" opens the list).
- **Reviews up to date**: how many active risks have a current next review and how many reviews of the last 12 months
  were done on time (see 9.5).
- **Verified execution**: over the non-cancelled actions of the active risks you can see, how many have **evidence**
  (linked work), how many of the completed ones were closed **on time** ("On time (a of b)") and how many are
  **discrepancies** between what is declared and what is real. Each number is clickable and opens the list of risks with
  actions without evidence, with work finished late or with discrepancies. The same figures appear in one line of the
  Board report.
- **Risks by entity**: if your profile sees several companies, a table compares their indicators; the name of each
  entity leads to the register filtered by it. To work on a single company, choose it in GLPI's entity selector.

## 17. Categories and appetite

**Categories and appetite (ERM)** (requires the configuration right to modify): each category has an appetite, a
tolerance and a default appetite statement. If a subcategory does not define them, it **inherits** those of the parent
category. Each company can adjust them in the "Corporate risks (ERM)" tab of its entity. Changing the appetite
immediately updates the position of all the risks in that category.

## 18. Good practices

- Review each risk as often as your organization's policy sets (the "Next review" date is calculated by the system) and
  always when something relevant changes.
- A risk above the tolerance must have a treatment plan with dates, or a justified formal acceptance.
- Record **all** events, near misses too: without data, the probability is only an opinion.
- Use KRIs to anticipate: an indicator approaching the warning threshold is a signal for the owner.
- Information security risks are managed in detail in the ISMS (GRC Manager); in the ERM, link them to an aggregate
  corporate risk (for example, "Cyberattack that halts the business").

## 19. Frequently asked questions

**I do not know what probability to enter.** Choose your best estimate and explain why in the description. If it has
already happened in recent years, it is at least Possible. Loss events and reviews will adjust it.

**What is the difference between inherent and residual?** The inherent is without controls; the residual, with the
controls that work today. The difference shows how much the controls contribute.

**My risk appears outside the appetite. Is something wrong?** No: it means a decision is needed. Mitigate it with
actions until the target, or ask the Committee to formally accept it with a justification.

**Why can I not accept my own risk?** Because of segregation of duties: whoever manages the risk cannot decide alone
to live with it. That includes the owner, the responsible group and whoever has an action or a KRI of the risk.

**The risk was accepted and went back to "Assessed". What happened?** Something that was accepted changed (assessment,
economic impact, treatment decision, owner or responsible group) and the acceptance was revoked automatically. The
Committee has to accept it again.

**What do I do with the quality suggestions?** Read them on the form and fill in what is missing. They do not block
anything.

**How often does a risk have to be reviewed?** The review policy of your entity says so, according to the level and the
type of the risk (with the starter values, between 3 and 12 months). Sooner if a loss or near miss occurs, if the level
gets worse or if the controls change. See chapter 9.

**Why does the next review have this date?** Look at the explanation below the field: it states level, type, months and
which entity the rule comes from. If the date is earlier than the one the rule gives, an event or a worsening of the
level brought it forward; the risk's history records it.

**I am not receiving the e-mail notices.** They depend on GLPI's e-mail configuration: ask the administrator.

**Where do I see what I have to do?** In **My ERM workspace**.

**Why is my risk in Neglected risks?** Look at the **Why it is neglected** column: it says the reason and the days.
Treat the cause (update the status, record the review, give each action a responsible and a due date, add an action if
a High or Critical risk has none) and the risk leaves the list.

**Why did my supervisor or the Committee receive a notice about my risk?** Because the risk stayed neglected for twice
(group or supervisor) or three times (Committee) its deadline. The deadline depends on the level and the type of the
risk and is set by the administrator for each entity.

The complete glossary is in **Help and glossary** inside the tool.
