# Complete end-to-end case - ERM

Plugin version: 2.3.x · GLPI 12

An example of a risk from the moment someone notices it until it reaches the Board. The names belong to a sample
company.

## 1. Someone reports it

A contact center agent notices that the collections voicebot gave a wrong debt amount. From the simplified interface
they use **Report a risk or an incident**: "The voicebot told a customer they owed double".

## 2. The risk manager analyzes it

The manager sees it under **Reports received**. Since it already happened, they turn it into a **loss event** (near
miss: the customer complained and it was corrected) and, since no risk covers it, also into a **risk**.

## 3. The owner completes it with the wizard

The Collections manager, who owns the risk, opens the **Risk library**, chooses "Wrong answers of an AI assistant
(hallucinations)" and adapts it in the wizard:

| Question | Answer |
|---|---|
| What could happen? | Wrong answers from the voicebot about debt amounts |
| How often could it happen? (without controls) | Likely: it will probably happen this year |
| How serious would it be? | Major: sanction from the consumer protection regulator |
| What protects us today? | Amounts taken from the core system; audit of 5% of calls |
| Do those controls work? | I think so, but they were never tested |
| With those controls | Unlikely, equally serious |
| What are we going to do? | Reduce it with actions |
| First action | Limit the answers to data from the core system, responsible the AI lead, 31/03 |

The risk ends up with inherent 16 (High), residual 8 (Medium) and status "In treatment". The form shows no quality
suggestions.

## 4. It is evaluated against the appetite

The category "Artificial intelligence > Reliability, accuracy and hallucinations" has a Low appetite and a Medium tolerance: the risk is **outside
the appetite but within the tolerance**. The dashboard shows it in the appetite card. The owner sets the **target risk**
at Low for June.

## 5. It is followed up

- The person responsible for the action updates it in **My ERM workspace** and attaches the evidence when closing it.
  The owner receives the e-mail notice.
- A **KRI** is defined: "% of audited calls with an incorrect amount", warning 1%, critical 3%, measured monthly.
- When all actions are closed, the owner records a **review** with the new assessment. If the residual does not reach
  the target, the dashboard flags the treatment as **not effective**.

## 6. It is reported

At the end of the quarter the manager takes the **snapshot** and downloads the **Board report**, which shows the new
risk, its evolution and the comparison with the previous quarter. The Committee analyzes it; if it decides to live with
the risk without further actions, it formally **accepts** it with a justification and a validity of 12 months (never the
owner).

## 7. Evidence for the audit

Internal audit finds in the tool the original report, the event, the risk with its change history, the actions with
evidence, the review, the KRI and the quarterly report, plus the methodology PDF in force at that date.
