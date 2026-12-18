---
title: Admin guide
---

[← Help home](index.md)

# Admin guide

This guide is for **administrators** and **super administrators**. Administrators can also do everything in [Handling cases](case-handling.md), on every case.

**On this page:** [Roles](#roles-and-what-they-can-do) · [Adding staff](#adding-staff) · [Editing and deactivating accounts](#editing-and-deactivating-accounts) · [Teams](#building-teams) · [Case assignment](#case-assignment) · [Integrity checks](#integrity-checks) · [FAQ](#frequently-asked-questions)

## Roles and what they can do

![The four staff roles. Super administrator: everything, including creating administrators. Administrator: staff accounts, teams, automatic assignment, the Integrity page, and every case. Supervisor: their own and their team's cases, including closing, reopening and reassigning them. Investigator: only cases assigned to them; can move them forward and add notes.](assets/img/roles.svg)

| | Investigator | Supervisor | Administrator | Super administrator |
| --- | --- | --- | --- | --- |
| Sees cases | Own | Own and team's | All | All |
| Moves cases forward, adds notes | ✅ | ✅ | ✅ | ✅ |
| Closes, reopens, assigns, changes priority | ❌ | Team's cases | All cases | All cases |
| Adds staff | ❌ | ❌ | Supervisors and investigators | Any role |
| Manages teams, automatic assignment, Integrity page | ❌ | ❌ | ✅ | ✅ |

Supervisors and investigators belong to a **department**. A report about a department is kept away from staff in that department (see [Case assignment](#case-assignment)).

## Adding staff

1. Go to **Staff → Invite staff member**.
2. Fill in **Personal information** (name and email), **System access** (the role) and **Organisation** (a department, and a supervisor for investigators).
3. Select **Create account and send invitation**. They receive an email with a link to set their own password.

![The Invite staff member form, grouped into personal information, system access and organisation.](assets/screenshots/admin-add-staff.png)

Until they first sign in, the account shows as **Invitation pending**. If the email doesn't arrive or the link has expired, choose **Resend invitation** from the **…** menu next to their name (or the button on their profile), then check the mail settings with IT (see [Mail](operations.md#mail)). The new link replaces the old one. Invitation emails are sent straight away, not through the queue.

**Resend invitation** is only offered for active accounts that have never been signed in to. Once someone has signed in, use **Reset sign-in** instead (see below). Nobody can resend their own invitation.

## Finding staff

The **Staff** page starts with four counts: **Total staff**, **Active**, **Invitation pending** and **Deactivated**. Select one to list only those accounts.

- Search by name or email. Press <kbd>/</kbd> to jump to the search box.
- **Filter** narrows the list by status, role, department or supervisor (**No supervisor** lists investigators not yet in a team). Each filter shows as a chip you can remove, and **Clear filters** removes them all. The filters stay in the page address, so you can bookmark or share a filtered list.
- **Last sign-in** shows *Today*, *Yesterday*, *3 days ago* or a date. Hover over it for the exact time. *Never* means the invitation hasn't been used.
- On a phone each person is a card, with the same **…** menu.

## Editing and deactivating accounts

Every account action is in the **…** menu next to a person's name, and on their profile. You only see the actions you are allowed to take. Deactivating, reactivating, resending an invitation and resetting sign-in all ask you to confirm first.

- **Edit** a person's name, email, role, department or supervisor from their profile. Every change is recorded in the **Account history**.
  - Changing someone's email signs them out and sends a set-password link to the new address. The old address is told about the change.
  - Moving someone into the department of cases they hold shows a **Possible conflict of interest** warning. You can still save, but consider reassigning those cases.
- **Deactivate account** for someone who leaves or should lose access. They are signed out on every device at once and no longer appear for new assignments. Their reports, case notes and history are kept. If they hold open cases, the confirmation lists them. You can still deactivate straight away, but reassign those cases afterwards: they stay assigned until you do.
- **Reactivate account** lets them sign in again with their existing password and second sign-in step.
- **Reset sign-in** is for someone who lost their phone or passkey. It signs them out, removes their authenticator app and passkeys, stops their password working and emails them a link to set a new one. Check that the request really comes from them first, for example by phone or in person. Administrators can reset supervisors and investigators; super administrators can reset everyone but themselves.
- Deactivations, reactivations, resent invitations and sign-in resets are all recorded in the **Account history**, with who did it. The profile's **Administration** panel shows who last changed the account and its recent access changes.
- **No 2FA** in the **Staff** list marks people who have no authenticator app or passkey yet. They can't open any cases until they do. Follow up with them, because until then their password is all that protects the account.
- Limits that protect the system:
  - Administrators can't edit or deactivate other administrators.
  - Nobody can deactivate or delete their own account.
  - The last active super administrator's role can't be changed.
- Staff change their own password, two-factor authentication and passkeys under **Settings**. Only super administrators can change their own email address. Everyone else asks an administrator.

## Building teams

Go to **Teams** to place each investigator in a supervisor's team and keep the work fairly spread. A supervisor sees and manages the cases of the investigators in their team.

- **The overview** at the top shows how many supervisors and investigators there are, the **fair share** (active investigators divided by active supervisors), how many investigators have no supervisor, the team cases still open and the overall resolution rate. Select **Without a supervisor** to jump to the list of people who need a team.
- **Team size** draws one bar per supervisor against a line at the fair share. Each team is labelled **Too few**, **Balanced** or **Too many**, with the difference in brackets.
- **Needs attention** lists only what needs a decision: teams away from the fair share, teams with cases that have gone 14 days without a status change, teams with more open cases per investigator than the average team, and teams resolving fewer cases than average. Select an item to open those cases.
- **Team comparison** shows each team's total, open and high-priority cases, open cases per investigator, cases with no recent update, resolved cases and resolution rate. Select a column heading to sort, and hover over the ⓘ for what a column means. Numbers are links to the matching cases on **All reports**. Markers only appear where they mean something, with a legend under the table:
  - ⚠ cases with no update in 14 days, or more open cases per investigator than the average team;
  - ↑ or ↓ a resolution rate above or below the average team.
  Team size and caseload are different things: a team at its fair share can still be overloaded if its cases are many or urgent.
- **Teams** lists every supervisor. Open one to see its investigators, with their open and stale cases. On a phone this list shows the figures from the comparison table.

### Moving and removing investigators

Use the **…** menu next to an investigator:

- **Move to another team…** shows how each team's size would change, for example *3 → 4 investigators · At fair share*. Their open cases move with them and count towards the new team.
- **Remove from team** asks you to confirm. They keep their account and their cases, and appear under **Investigators without a supervisor** until you assign them again.

**Investigators without a supervisor** lists anyone not yet in a team, including investigators whose supervisor was deactivated. Choose a supervisor (each option says whether that team is below, at or above the fair share) and select **Assign**. Nothing moves until you confirm, and nothing moves automatically.

Every assignment, move and removal is recorded in the investigator's **Account history** with who made it.

![The Teams page: the workload overview, team size against the fair share, needs attention, the team comparison table, the teams list and investigators without a supervisor.](assets/screenshots/admin-teams.png)

## Case assignment

![Case assignment: a new report is checked. Sexual harassment reports go to administrators to assign by hand. Otherwise, if automatic assignment is on, the report goes to the active investigator outside the report's department with the fewest open cases; if nobody is eligible, administrators are notified.](assets/img/case-assignment.svg)

- **Automatic assignment** is set at **Settings → Case assignment** and is shown on the dashboard. When it is on, each new report goes to the active investigator **outside the report's department** with the fewest open cases.
- **Sexual harassment reports are never assigned automatically.** Every administrator is notified, and one of you chooses a suitable handler.
- **No eligible investigator:** if nobody outside the department is available, administrators are notified to assign the case by hand.
- To assign by hand, filter **All Reports** by **Unassigned** (the assignment filter on the right), open the case and use the **Assignment** box. Administrators can also filter **All Reports** by **Team** to see the cases held by one supervisor and their investigators. Assigning someone from the report's own department requires a written reason.

![The All reports list as an administrator sees it, with the Everyone, Mine and Unassigned filter.](assets/screenshots/admin-all-reports.png)

## Integrity checks

Every report, evidence file, message and case log entry is **sealed** when it is saved. Each seal is linked to the one before it, like a chain. Changing, deleting or inserting a record anywhere outside the application, for example directly in the database, breaks the chain.

![Integrity chain: each record gets a seal holding a fingerprint of its content and the hash of the previous seal. A daily check recalculates every seal and emails administrators the latest seal code, which serves as an outside record.](assets/img/integrity-chain.svg)

### Running a check

![The Integrity page with numbered callouts.](assets/screenshots/admin-integrity.png)

1. **Status**: Verified, Verification failed, Attention required (the last check didn't finish, or no check has completed for over a day) or Not checked, with the number of discrepancies, when and how the last check ran, whether evidence files were included and how long it took.
2. **Check now** recalculates every seal and checks the chain. It only reads records, so it is safe to run at any time.
3. **Verify evidence files** does the same and also opens every stored evidence file to confirm it is the file that was uploaded. It takes longer, so it asks you to confirm first. The record check alone doesn't open the files.
4. **Latest seal**: its number, when it was sealed and its full code, with a copy button. It is the code in the daily email.

**How record integrity works**, under the page heading, explains what is sealed and what a check compares. Sealing makes changes detectable; it doesn't prevent them.

Only one check started from the page runs at a time. If a check can't finish, the page says so instead of showing an old result as current, and the failure appears in **Verification history**.

**Verification history** lists the last 100 runs from the page, the command line and the daily schedule: when, which kind of check, who started it, the result, how many records and discrepancies, and how long it took. History starts from this version; earlier runs weren't kept.

**Automatic integrity monitoring** shows the schedule as the server has it (normally **every day at 06:00**), the next run, whether the result is emailed, and the latest automatic or command-line run. Every administrator gets the result by email. PitoVault queues these emails; it can't confirm they were delivered. **Keep these emails.** Each one holds the latest seal code, which is a record outside the database: if someone rewrote the chain to hide a change, the codes would no longer match.

### When the integrity check fails

The status panel also says how many sealed records are affected out of all sealed records checked (for example *3 of 40 sealed records affected*), and how many matched their seals. A record counts once however many findings it has, so this can be lower than the number of discrepancies. Records with no seal and problems with the chain itself (missing seals, a changed end of chain) are listed separately, because they are not part of the sealed total. If the run didn't include evidence files, their contents weren't checked.

**What was found** summarises the discrepancies by record type (report submissions, case activities, evidence files, messages, and the chain and its seals) and by kind: changed since sealed, missing record, unexpected record (added outside PitoVault), evidence file mismatch, seal altered, broken link, seals missing, or end of chain mismatch. Select a type or kind to filter, search by case reference or seal number, and switch between **By report** (findings grouped under each case) and **All findings**. **Technical details** under each finding gives the seal number, when it was sealed and the finding code.

1. **Don't try to correct the affected records yourself**, and don't edit, delete or recreate them or their evidence files.
2. Tell your technical administrator straight away and share the findings. The same details are in the daily email and in-app notification.
3. Keep the verification results, the daily integrity emails and the latest seal codes. Comparing seal codes helps show **when** the change happened.
4. Let authorised technical staff investigate. IT can run `php artisan pitovault:verify-integrity --files` on the server for the full list. See [Operations](operations.md#integrity-check-failed).

A mismatch shows that a record no longer matches its seal. On its own it doesn't show who made the change or whether it was intentional.

The affected cases also show **Seal check failed** on their case page. The affected reporter's tracking page says their report could not be confirmed as unchanged.

## Frequently asked questions

### A new report hasn't been assigned to anyone.
It is a sexual harassment report, automatic assignment is off, or no investigator outside its department was available. Filter **All Reports** by **Unassigned**.

### Can I delete a report?
Not from the app. Reports and case logs are permanent records, and removing one outside the app would break the integrity chain. Close the case with a reason instead.

### Someone left the organisation.
Choose **Deactivate account** from the **…** menu next to their name, then reassign the open cases the confirmation listed. Their past case log entries stay, under their name.

### Why can't I edit another administrator?
Only super administrators can edit or deactivate administrators.
