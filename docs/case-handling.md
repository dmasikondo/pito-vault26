---
title: Handling cases
---

[← Help home](index.md)

# Handling cases

This guide is for **investigators** and **supervisors**. Administrators can do everything described here on every case. See the [Admin guide](admin-guide.md) for their extra tasks.

**On this page:** [Signing in](#signing-in) · [Which cases you see](#which-cases-you-see) · [Finding a case](#finding-a-case) · [The case page](#the-case-page) · [Moving a case through its stages](#moving-a-case-through-its-stages) · [Notes](#adding-notes) · [Evidence](#evidence) · [Assignment](#assigning-and-reassigning) · [Priority](#priority) · [Notifications](#notifications) · [Metrics](#metrics) · [FAQ](#frequently-asked-questions)

## Signing in

Your administrator creates your account, and you receive an email with a link to set your password. The first time you sign in, PitoVault takes you to **Settings → Security** to protect your account, because it can open confidential reports. The rest of the staff area stays closed until you set up one of these:

- **An authenticator app** (select **Enable 2FA**): an app on your phone that shows a new code every 30 seconds. You then sign in with your password and a code. Save the recovery codes somewhere safe: each one lets you sign in once without your phone.
- **A passkey** (select **Add passkey**): sign in with your fingerprint, face, screen lock or a security key. If a passkey is all you have, choose **Sign in with a passkey** every time, because your password alone won't open your account.

Setting up both is safest, so you have a spare. You get an email whenever one is added. If it wasn't you, tell your administrator at once. You can't remove your only one, so add another first.

## Which cases you see

| Role | Sidebar item | Cases shown |
| --- | --- | --- |
| Investigator | **My Cases** | Only cases assigned to you. |
| Supervisor | **Team Cases** | Cases assigned to you or to any investigator in your team. |
| Administrator | **All Reports** | Every case, including unassigned ones. |

If a case is reassigned away from you or your team while you have it open, the page tells you and returns you to the list.

On a computer, select the panel button at the top of the sidebar to shrink it to icons and give the page more room. Point at an icon, or move to it with the Tab key, to see its name. PitoVault remembers your choice on that browser. On a phone or tablet the sidebar is hidden: select the menu button (☰) at the top left to open it. Tap outside it or press Escape to close it.

## Finding a case

- **Case views** (the tabs at the top of the list) give quick counts and one-click filters.
- Cases are **grouped by status**, in workflow order: Submitted, Received, Under Review, Investigating, Resolved, Closed. Each group shows its first 10 cases; select **Show more** for the rest. Select a group's heading to fold it away. Resolved and Closed start folded. If you choose a single status, the list is one plain list with pages instead.
- Each row shows the priority (one to three bars, red for high), the case reference, the subject, category and department, how long the case has been in its status, the assignee's initials and when it was received. Select anywhere on the row to open the case. The list never shows the report's text.
- **Search** by case reference (e.g. `WB-7K3QXM`) or by a tracking token, if a reporter has shared theirs with you.
- **Filter** by status, priority, category and department. Supervisors can also switch between **Whole team** and **Mine**. Each filter you choose appears as a chip next to the button; select the **×** on a chip to remove just that filter.
- **Sort** by priority (the default), newest, oldest, or longest in its status.
- **Reply needed** shows open cases where the reporter wrote the last message. These cases carry a badge until someone replies or the case is finished.
- The **Stale** filter shows open cases with no status change for 14 days or more (your installation may use a different number). These cases are also marked with a clock badge.
- While the list is open it refreshes every 30 seconds. A blue dot marks a case that has a new message or case log entry since you opened the list.
- **Keyboard shortcuts:** `/` jumps to the search box, `j` and `k` move down and up the list, `Enter` opens the selected case, and `?` shows these shortcuts.

![The My cases list: view tabs with counts at the top, the search and filter bar, and cases grouped by status.](assets/screenshots/staff-my-cases.png)

## The case page

![A case page: the header with the progress steps, the tabs on the left and the properties panel on the right.](assets/screenshots/staff-case-page.png)

**At the top:**

- **← Back to reports** returns to the list as you left it, with your filters and sort order.
- The subject and case reference. The copy button next to the reference copies only the reference.
- Badges for priority and the integrity seal (**Sealed · unchanged** or **Seal check failed**, see [Integrity](#what-does-seal-check-failed-mean)), plus **Reply needed** or a stale badge when they apply.
- The **progress steps**: Submitted, Received, Under Review, Investigating, Resolved. Steps the case has reached are ticked; point at one to see when it was reached. The current step is outlined. A closed case shows the steps it reached, then a red **Closed**.

**On the left, four tabs** hold the case information:

| Tab | What's there |
| --- | --- |
| **Overview** | What the reporter wrote, decrypted for you: when it was received, incident date, department, place, person or office involved, contact method, and the full description. If the description is in another language, select **Translate to English** beside it for how to use Chrome's Translate, which sends the page text to Google. In Chrome 138 or later on a computer (161 or later on Android), **Translate here** translates Portuguese, French or Spanish on your device without sending it anywhere. chiShona and isiNdebele need Chrome's Translate. The translation is never saved. |
| **Evidence** | Files sent with the report or later with a message, with **Preview** and **Download** buttons and a fingerprint for each. **Preview** shows a photo or PDF on the page without saving it to your device. |
| **Messages** | Your conversation with the reporter. **They see everything written here.** An amber dot on the tab means the reporter is waiting for a reply. See [Messages with the reporter](#messages-with-the-reporter). |
| **Case log** | Every note, status change, assignment and priority change, with who made it and when, grouped by day. Use the buttons above it to show only notes, status changes, assignments or priority changes. The end of the log says whether everything still matches its seal. **Internal only: never shown to the reporter.** |

The address of the page shows which tab is open (for example `#messages`), so a link can open a case on a given tab. Opening a notification about a reporter's message opens the **Messages** tab.

**On the right, the properties panel:**

- **Next step**: the current status, how long the case has been in it, what the stage means, and the moves you are allowed to make, with the reason box.
- **Assignment**: supervisors and admins can change it here.
- **Priority**, category, department, when the case was received, how long it has been in its status, and the seal.

Anything you can't do is hidden or explained. On a phone the panel comes after the tabs: the **Status, next step and assignment** link under the progress steps jumps to it.

**Keyboard shortcuts:** `1` to `4` switch between the tabs, `m` jumps to the message box, `n` jumps to the note box, `Esc` goes back to the list (when nothing on the page is selected), and `?` shows these shortcuts.

The page refreshes itself. If a colleague changes the case while you have it open, a banner tells you what changed. If you then try to act on out-of-date information, the action stops and the page shows the latest state instead.

## Moving a case through its stages

![Case status flow. Forward steps: Submitted, Received, Under Review, Investigating, Resolved. Any open case can be closed by a supervisor. Resolved can be reopened as Investigating, and Closed can be reopened as Under Review, both by a supervisor.](assets/img/status-flow.svg)

Some changes happen automatically:

- **Submitted → Received** happens the first time someone who may work the case opens it.
- **Received → Under Review** happens when the assigned investigator adds their first note.

Use the buttons under **Next step** for everything else. Who can make each change:

| Change | Assigned investigator | Supervisor of the case, or an admin |
| --- | --- | --- |
| Forward steps (e.g. Under Review → Investigating → Resolved) | ✅ | ✅ |
| Close an open case | ❌ | ✅ |
| Reopen a resolved or closed case | ❌ | ✅ |

- **A reason is required** to resolve or close a case, so every finished case has a recorded outcome. For other changes it is optional. Either way, it goes into the case log.
- **Close case** asks for confirmation, because the reporter will see it as closed.
- The reporter's tracking page shows the stage and your messages to them. Your reason and notes are never shown.

## Adding notes

Write findings, interview summaries and next steps in **Add a note** (up to 5,000 characters; **Ctrl+Enter** adds it). The buttons above the box add bold, italic, underline, bullets and numbered lists. **Ctrl+B**, **Ctrl+I** and **Ctrl+U** work too. Pasted text loses its formatting, and pictures can't be pasted in. Notes cannot be edited or deleted once added. Like everything in the case log, they are sealed into the tamper-evident record. If you need to correct one, add a new note that does so.

## Messages with the reporter

Use **Write to the reporter** to ask for a detail or say what happens next. It has the same formatting buttons as notes, and the reporter sees the formatting. The reporter reads it on their tracking page with their token, and can reply and send files without saying who they are.

- **The reporter sees everything in this box.** Keep findings and names in the case log. Select **Send to reporter**, then **Send** in the box that asks you to confirm, because messages can't be changed or deleted.
- New messages appear on the case page within a few seconds, without reloading. A reporter who has their tracking page open sees your message the same way.
- Each of the reporter's messages has **Translate to English** beside it, which works the same way as on the description (see the **Overview** row above). Your replies are sent exactly as you write them.
- Files the reporter sends with a message show under it, with **Preview** and **Download**.
- The reporter sees **Case handler**, never your name. Colleagues who can open the case see who wrote each message.
- Anyone who can open the case can write: the assigned investigator, their supervisor and administrators.
- **Never ask who they are,** or for details that would show it. Ask about what happened, where and when.
- The reporter can't be alerted, so a reply may take days. They may also write first.
- Once a case is resolved or closed, nobody can write until it is reopened.
- When the reporter writes, the assignee and their supervisor are notified, or administrators if nobody is assigned. If several messages arrive before you open the case, you get one notice.

## Evidence

Files are stored encrypted and decrypted only when you download them. Photo metadata such as GPS location and device model was removed when the file was uploaded. Each file shows the start of its SHA-256 fingerprint, so you can confirm that a copy you saved is the same file.

> Handle downloaded evidence carefully. Once a file is on your computer, it is no longer protected by the platform. Delete local copies when you no longer need them.

## Assigning and reassigning

Supervisors (for their team's cases) and administrators (for any case) see an **Assignment** section in the properties panel on the right of the case page.

- Select the box under **Assigned to** and search by name, email, role or department. Each person is listed with their email address, so you can tell apart colleagues with similar names.
- Choose an active investigator or supervisor and select **Save assignment**. Choosing **Unassigned** returns the case to the pool, which only administrators can see.
- **Same-department rule:** staff from the department a report is about are hidden from the list by default. Tick **Show staff from …** to include them. Assigning one of them requires a reason, which is recorded in the case log.
- The new assignee and their supervisor are notified. Nobody is notified about a change they made themselves.

![Case assignment: a new report is checked. Sexual harassment reports go to administrators to assign by hand. Otherwise, if automatic assignment is on, the report goes to the active investigator outside the report's department with the fewest open cases; if nobody is eligible, administrators are notified.](assets/img/case-assignment.svg)

## Priority

Priority is **Low**, **Medium** or **High**. Sexual harassment and health and safety reports start as High, and everything else starts as Medium. Supervisors and administrators can change it in the **Priority** row of the properties panel, and the change is saved at once and logged.

## Notifications

**Notifications** in the sidebar shows a badge with your unread count. You are notified when:

- a case is assigned to you, or to someone in your team (supervisors)
- a case you are assigned to, or one in your team, changes status
- a reporter sends a message on a case you are assigned to, or one in your team (administrators, if nobody is assigned)
- (administrators) a report needs assigning by hand, or the integrity check fails

Each notice also arrives by email. **Emails never contain report content,** only the case reference, category and priority. Select a notice or its email link to open the case.

### Push notifications on your computer or phone

To get a notification on your device even when PitoVault is closed, open **Settings → Notifications** and choose **Turn on notifications on this device**, then allow notifications when your browser asks. Use **Send a test notification** to check it works. Turn it on separately on each device you use.

- It works in Chrome, Edge and Firefox on computers and Android phones. iPhones and iPads are not supported yet.
- A push notification says only what kind of update it is, such as "A case has been assigned to you." It never shows the case reference or any report details. Select it to open the case; you may need to sign in.
- Signing out turns push notifications off for that browser. On a shared computer, also choose **Turn off** before you leave.
- If your organisation has not set push up, the page says so. You still get notices in PitoVault and by email.

## Metrics

**Metrics** shows figures for the cases you can see: administrators see the whole organisation, team supervisors their team, and investigators their own cases.

- **Reporting period:** choose this week, this month, this quarter, the last 90 days, this year, the previous one of each, or a custom range. Every figure and chart updates, and the line under the heading shows the period and the one it is compared with.
- **Reporting performance** covers the chosen period: new reports, cases resolved or closed, the resolution rate, and the median days to resolve and to pick up a case. Each card says how it changed against the previous period, in words: **Improved** or **Declined** where one direction is better, **More activity** or **Less activity** for new reports, which are neither good nor bad. A rate's change is in percentage points (*+15 pts*). A **—** means there was nothing to measure, never zero.
- **Current position** shows open, high-priority and stale cases as they stand today, whatever period you chose.
- **New reports and resolved over time** compares what came in with what was finished. Hover over or tap the chart for the exact numbers, and choose **Daily**, **Weekly** or **Monthly** where the period allows. The two lines count different cases.
- **Operational insights** puts the figures into plain sentences, for example how many open cases have gone 14 days without a status change. They describe; they don't guess at causes.
- **What came in** shows the period's new reports by their current status and by category, with each share. Select a status or category to open those cases.
- **Show data** under each chart lists the exact numbers, with totals that match the cards.
- **How these numbers are counted** explains every measure. **Export CSV** downloads the figures on screen, with the period they cover, and **Print** produces a report with the period, the figures, the data tables and the definitions.

## Frequently asked questions

### I lost my phone or passkey and can't sign in.
If you saved recovery codes, select **login using a recovery code** on the code page and enter one. Otherwise ask an administrator to **reset your sign-in**. You will get an email to set a new password, and then set up an authenticator app or passkey again.

### My passkey doesn't work on the Tor address.
A passkey works only on the web address where it was added. To use the Tor address, set up an authenticator app.

### I was told a case was assigned to me but I can't find it.
Check that **My Cases** isn't filtered: select **Clear filters**. If it still isn't there, the case may have been reassigned since. The case log shows who it went to.

### Why can't I close this case?
Only a supervisor or an administrator can close or reopen a case. Ask your supervisor, and record your recommendation in a note.

### Why is a colleague missing from the assignment list?
They may work in the department the report is about (tick **Show staff from …**), or their account may be inactive. Team supervisors can only assign within their own team.

### What does "Seal check failed" mean?
The report, its evidence, its messages or its case log no longer matches what was originally sealed. Something may have been changed outside the application. Don't act on the case's content until an administrator has looked into it. See [When the integrity check fails](admin-guide.md#when-the-integrity-check-fails).

### Can I contact the reporter?
Yes. Write under [Messages with the reporter](#messages-with-the-reporter) on the case page. If they left a contact method, it is shown under **Reporter contact (optional)**. Never try to work out who a reporter is.

### I didn't get the email, but the notice is in the app.
Emails are sent by a background worker. Tell your IT team. See [Queue worker and scheduler](operations.md#queue-worker-and-scheduler).
