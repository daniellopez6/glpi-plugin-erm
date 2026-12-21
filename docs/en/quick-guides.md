# Quick guides by role - ERM

Plugin version: 2.10.x · GLPI 12

One page per role: what to do, where and how often. The same content is inside the tool in
**Corporate risks (ERM) > Help and glossary** (or **Guide for my role** in "My ERM workspace"). The detail of each
screen is in the [user manual](user-manual.md) and a complete example in the [end-to-end case](full-case.md).

## All staff

- **Report** something that happened, almost happened or could happen: simplified-interface menu, **Report a risk or an
  incident**. It is enough to say what happened, where and when.
- Follow the status under **My reports**. The risk team reviews every report.
- Reporting in good faith is never penalized.

## Risk owner

| What | Where | When |
|---|---|---|
| Register the area's risks | Dashboard > **Register a risk step by step** or **Risk library** | At the start and whenever a new risk appears |
| Act on the quality suggestions | Risk form, yellow box | Every time the risk is edited |
| Define the treatment plan | Risk form > **Treatment plan** tab | If the decision is to mitigate or transfer |
| Record loss events | **Loss events** > Add, linked to the risk | When something happens (even if there is no loss) |
| Review the risk | Form > **Reviews** tab > Record review | When the next review date arrives (set by the review policy) |

Everything pending is in **My ERM workspace**. An own risk cannot be accepted: the Committee accepts it (nor can whoever
is in the responsible group or has an action or a KRI of the risk). If you change something that was accepted
(assessment, economic impact, treatment, owner or responsible group), the acceptance is revoked automatically and the
Committee must accept again.

### One-page guide: my reviews

**1. How often will I review my risks?** Each risk has a **next review** that the system calculates from its **level**
and its **type**: for example, a high financial risk is reviewed every 3 months and a low operational one every 12. The
rule is defined by whoever administers ERM in your entity; if they have not configured it yet, the starter values apply
(between 3 and 12 months). You do not have to enter the date by hand: a new risk that is already assessed receives it
automatically.

**2. Why this date?** Below the **Next review** field (on the form and in the **Reviews** tab) there is a sentence that
explains it, for example "High + Financial: every 3 months (policy of entity ...)". If the date is earlier than what
the rule gives, something brought it forward; the risk's history says what and when.

**3. What brings my date forward without my doing anything:**

- The **level of the risk gets worse**.
- A **loss or a near miss is linked** that occurred on or after the date of the last review (by default the review
  becomes due within 30 days).
- It never moves back by itself: improving the level or linking a gain changes nothing.

**4. What happens when I record a review** (form > **Reviews**):

1. If the assessment changed, update it first in the main tab.
2. Fill in date, conclusion, participants and comments.
3. Keep the **next review** that the system proposes or change it (if you leave it empty, the policy's date is used).
4. **Record review**: the snapshot of the assessment is saved, and the risk's next review date is updated. Expect the
   notice in the daily digest 14 days before it falls due.

**5. Where do I see how I am doing:** **My ERM workspace** (next review of each risk) and, on the dashboard, the
**Reviews up to date** card.

## Responsible for actions or indicators

- **My ERM workspace** shows the assigned actions and the indicators to measure.
- Update the status and progress of each action; upload the evidence as a document.
- Record the value of each indicator on its date.
- Tell the risk owner if an action will not be completed on time (and change the date with their agreement).
- Link to each action the **tickets or project tasks** that carry it out (**Associated work** tab) or create the ticket
  from the action. The execution status is computed on its own; if it says "Delayed" or shows a discrepancy, update the
  action or the work.

## Risk manager (CRO)

- **Weekly**: dashboard (outside appetite, not assessed, with quality suggestions, overdue actions) and staff reports
  (turn them into an event or a risk, or discard them with a reason).
- **Quarterly**: take the snapshot (**Board report > Take snapshot of ... now**) and download the Board report.
- **Annually**: review with the Committee the appetite and tolerance of each category, the economic impact criteria and
  the methodology (**Board report > Download the methodology (PDF)**).
- The **Getting started** card on the dashboard shows what is missing for the process to work completely.
- Monitor the **Reviews up to date** card monthly (risks with a current review and reviews done on time) and the
  "review date beyond the policy" suggestion.
- Review the **Verified execution** card (actions with evidence, done on time, and discrepancies between what is declared
  and the real work) and open the detail of each number.
- Check the **Neglected risks** screen weekly (risks nobody is treating, with the reason and the escalation level) and
  set its deadlines in the entity.
- Check the **Standards** screen before each audit: the **uncovered** and **at risk** areas of each active standard, and make
  sure the risks are linked to the right areas.

### One-page guide: configuring the review policy in five minutes

Where: **Administration > Entities > (your entity) > "Corporate risks (ERM)" tab > Review policy** (requires the
"Categories, appetite and tolerance" right with Update). The **Set the review policy** step of **Getting started** also
leads there.

1. **Choose a starting point (step 1).** **Standard (starter values)** if you do not know which to use; **Demanding
   (half the time)** if the organization needs to review more often; **Annual (everything once a year)** for the
   minimum. It only fills in the table: nothing changes yet.
2. **Adjust the table (step 2).** Each cell is months between reviews (1 to 36) by risk type and level; below each one
   you see the effective value and its origin (This entity, Inherited, Starter value). Leave empty what should be
   inherited from the parent entity. Check the **days for an event to bring a review forward** (30 by default) and
   press **Save**.
3. **Look at the preview (step 3).** It counts how many active risks currently have the review further away than the
   policy allows. **Bring those dates forward** opens a confirmation that says how many dates move and how many risks
   are skipped because you cannot update them; **Confirm and bring forward** applies them (it only brings forward,
   never lengthens, and leaves one history line per risk).
4. **Check the result.** The Getting started step is checked off and the dashboard's **Reviews up to date** card shows
   the progress.

### One-page guide: neglected risks and their escalation in five steps

Where: **Corporate risks (ERM) > Neglected risks**; the deadlines in **Administration > Entities > (your entity) >
"Corporate risks (ERM)" tab > Neglected risks deadlines** (requires the "Categories, appetite and tolerance" right with
Update).

1. **Look at the list.** Each row says why the risk is neglected and for how many days; level 1, 2 or 3 says who is told.
2. **Adjust the deadlines.** Days by risk level and type (1 to 365; starter values Critical 7, High 15, Medium 45, Low
   90). Leave empty what should be inherited. They apply at once.
3. **Check the preview.** "Notices the next run would send" lists who would be notified and at which level. Nothing is
   sent from the screen.
4. **Enable the notification (administrator).** **Setup > Notifications > Notifications > A corporate risk is not being
   treated (escalation)** is created inactive: set it to Active when the preview looks right, because the first run can
   notify the whole backlog. GLPI notifications and e-mail must be enabled.
5. **Follow up.** The owners treat their risks; each notice sent is in the history of the risk. The same notice is not
   repeated within 7 days.

### One-page guide: standards and their coverage in five steps

Where: **Corporate risks (ERM) > Standards**; the activation, in **Administration > Entities > (your entity) > tab
"Corporate risks (ERM)" > Standards of the catalogue** (requires the "Categories, appetite and tolerance" right with
Update).

1. **Activate the standards that apply** (administrator): **On** for each one; sub-entities inherit or switch it off.
   They start inactive. The content is a draft to be validated by someone who knows the standard.
2. **Add your own** if you need one that is not in the catalogue (for example occupational safety): key, name and up to
   40 areas with a summary in your own words.
3. **Link the risks.** In the **Standards** tab of each risk, confirm the suggestions that fit or pick the areas by
   hand. Nothing is linked without a person confirming it.
4. **Read the coverage.** Uncovered areas have no risks; at risk ones have some risk untreated (identified or assessed as
   High or Critical, in treatment without actions, or with an expired acceptance).
5. **Act.** Treat the untreated risks and decide whether the uncovered areas apply to the organization. ISO/IEC 27001 is
   managed in GRC Manager.

## Risk Committee or Board

- Approve the appetite and tolerance by category.
- Formally **accept** the risks that will not be treated: risk form, treatment "Accept", justification and validity.
  The acceptance expires after 12 months and must be renewed.
- Approve the impact assessments of AI systems (never your own).
- Analyze the quarterly report and the integrated map at each meeting.
- Look at the **Neglected risks** screen at each meeting: level 3 notices reach the Committee when a risk is still
  untreated after three times its deadline. The Committee decides; ERM does not accept or change anything.

## Internal audit

- Read access to the whole register, the reviews, the change history and the events.
- Verify: current acceptances not made by the owner, overdue actions, risks not reviewed in the year, evidence of
  closed actions, AI approvals by third parties.
- Downloadable evidence: methodology PDF (with the generation date) and quarterly reports.
- Contrast the declared status of actions with the associated work (verified execution and discrepancies); closing a
  ticket proves that the work finished, not its quality.

## AI officer

- Register each AI system (purpose, data, provider, AI Act class) under **AI systems**.
- Complete the impact assessment and submit it for approval; whoever approves cannot have written or edited it.
- If the impact is significant, **Create corporate risk** from the assessment.
- Repeat the assessment once a year or when the system changes.
