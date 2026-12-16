---
title: Glossary and status guide
---

[← Help home](index.md)

# Glossary and status guide

**On this page:** [Case statuses](#case-statuses) · [Report categories](#report-categories) · [Priorities](#priorities) · [Roles](#roles) · [Terms](#terms)

## Case statuses

![Case status flow: Submitted, Received, Under Review, Investigating, Resolved. Any open case can be closed. Resolved can be reopened as Investigating; Closed can be reopened as Under Review.](assets/img/status-flow.svg)

| Status | What the reporter sees | What it means for staff | Can move to |
| --- | --- | --- | --- |
| **Submitted** | Your report has been sent and is waiting to be picked up by staff. | Waiting to be opened by a case handler. | Received, Closed |
| **Received** | A member of staff has opened your report. | Opened by staff, waiting for the review to begin. | Under Review, Closed |
| **Under Review** | Staff are assessing the information to decide on the next steps. | Assess the report and decide whether to investigate or close it. | Investigating, Closed |
| **Investigating** | A formal investigation is under way. | Record findings in the case log. | Resolved, Closed |
| **Resolved** | The investigation is complete and the case has been concluded. | Concluded with a recorded outcome. Can be reopened if new information arrives. | Investigating (reopen) |
| **Closed** | The case has been closed (duplicate, outside remit, or cannot be taken further). | Closed without resolution. Can be reopened for review. | Under Review (reopen) |

Closing and reopening are supervisor decisions. Resolving or closing always requires a reason. **Open** cases are those not yet Resolved or Closed.

## Report categories

| Category | Examples | Starting priority |
| --- | --- | --- |
| Bribery & Corruption | Bribes, kickbacks or payments demanded for a service. | Medium |
| Fraud | Forged documents, fake claims or falsified records. | Medium |
| Procurement Fraud | Rigged tenders, inflated prices or ghost suppliers. | Medium |
| Misuse of College Funds | College money spent for private or unapproved purposes. | Medium |
| Theft of College Property | Equipment, tools, fuel or supplies taken or misused. | Medium |
| Exam & Academic Misconduct | Leaked papers, paid-for marks, impersonation or fake certificates. | Medium |
| Nepotism & Favouritism | Jobs, places or rooms given to relatives or friends. | Medium |
| Abuse of Power | Officials using their position for personal gain. | Medium |
| Sexual Harassment | Unwanted sexual conduct, including demands for sexual favours in exchange for marks. **Always assigned by hand.** | High |
| Bullying, Discrimination & Victimisation | Targeting, unfair treatment or punishment for speaking up. | Medium |
| Health & Safety | Unsafe workshops, labs, hostels or canteen hygiene. | High |
| Other | Any other wrongdoing not listed here. | Medium |

## Priorities

**Low**, **Medium** and **High**. A report starts with the priority of its category, and supervisors and administrators can change it.

## Roles

| Role | In short |
| --- | --- |
| **Investigator** | Receives, reviews and manages the cases assigned to them. |
| **Supervisor** | Oversees a team of investigators; can close, reopen and reassign their team's cases. |
| **Administrator** | Manages staff accounts, teams and settings; sees and manages every case. |
| **Super administrator** | Full access, including creating administrators. |

See [Roles and what they can do](admin-guide.md#roles-and-what-they-can-do) for the full comparison.

## Terms

**Case reference**
: A short code such as `WB-7K3QXM` that staff use to refer to a case. It gives no access to the tracking page. Letters and digits that look alike (0/O, 1/I) are never used.

**Tracking token**
: The private code a reporter receives, such as `AB12CD34-EF56GH78`. It is the only way to check a report's status, and it cannot be recovered if lost.

**Receipt code**
: The start of a report's seal, such as `1A2B-3C4D-5E6F-7A8B`, shown to the reporter. It proves the report hasn't been changed since it was submitted.

**Seal**
: A tamper-evident record made when a report, evidence file, message or case log entry is saved. It holds a fingerprint of the record's content and the hash of the seal before it.

**Integrity chain**
: All seals linked in order. Changing, deleting or inserting any record outside the app breaks the chain, and the integrity check reports it.

**Seal code (latest seal)**
: The hash of the newest seal. It is emailed to administrators daily as an outside record of the chain.

**Case log**
: The internal history of a case: notes, status changes, assignments and priority changes. Never shown to the reporter.

**Messages**
: The conversation between a reporter and the staff handling their case. Both sides can read it, but the reporter sees only "Case handler", never a name.

**Stale case**
: An open case whose status hasn't changed for 14 days or more (configurable).

**Automatic assignment**
: When it is switched on, each new report goes to the active investigator outside the report's department with the fewest open cases.

**Department**
: The part of the organisation a report is about, or that a staff member works in. Reports are kept away from staff in the same department unless a reason is given.

**Fingerprint (SHA-256)**
: A value calculated from a file's exact contents. If even one byte changes, the fingerprint changes.
