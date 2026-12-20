---
title: Reporting a case
---

[← Help home](index.md)

# Reporting a case

**Language:** English · [chiShona](sn/reporting.md) · [isiNdebele](nd/reporting.md) · [Français](fr/reporting.md) · [Português](pt/reporting.md) · [Español](es/reporting.md)

This guide is for anyone who wants to report wrongdoing. You do not need an account, and you are never asked for your name.

**On this page:** [Before you start](#before-you-start) · [Step 1: category](#step-1-choose-a-category) · [Step 2: details](#step-2-describe-what-happened) · [Step 3: review](#step-3-review-and-submit) · [After you submit](#after-you-submit) · [Tracking your report](#tracking-your-report) · [FAQ](#frequently-asked-questions)

![The reporter submits a report in three steps, saves the tracking token and receipt code, then checks progress on the tracking page while staff handle the case.](assets/img/report-journey.svg)

## Before you start

- **Use a device and network you trust.** A personal phone on mobile data is safer than a shared or work computer on the office network. For the strongest protection, use the Tor Browser. See [Privacy and security](privacy-security.md#should-i-use-tor).
- **Have a safe place ready for your tracking token,** such as a password manager or a note only you can open. You will need it to check on your report.
- **Your language:** the reporting pages are available in English, chiShona, isiNdebele, Português, Français and Español. They open in your browser's language when PitoVault has it. To change it, use the language menu at the top of the page. Your choice lasts for the rest of your visit. The chiShona and isiNdebele versions are drafts, and say so on screen.
- **Quick exit:** the report form has a **Quick exit** button. It sends you to an ordinary website and replaces the form in your browser history, so the back button doesn't return to it.

## Step 1: Choose a category

Select **Submit a report** on the home page, or open `/report/submit`. Pick the category that fits best, then select **Continue**. If you're not sure, choose **Other**. Staff can still handle it. The [glossary](glossary.md#report-categories) lists every category with examples.

![Step 1 of the report form: a grid of category cards with a Continue button.](assets/screenshots/report-step1.png)

> **Sexual harassment reports** are never assigned automatically. An administrator chooses who handles each one, so these reports go to someone suitable.

## Step 2: Describe what happened

![Step 2 of the report form, with numbered callouts on each field.](assets/screenshots/report-step2.png)

1. **Subject**: required, with a character counter underneath.
2. **Full description**: required, with a counter that shows the 50-character minimum.
3. **Department** and specific place.
4. **Approximate date**: month and year, plus the "still happening" box.
5. **Evidence**: drag files in or choose them, then preview them.
6. **Preferred contact method**: optional; never your name.
7. **Quick exit**: leave the page at once. You can also press Esc twice.
8. If your organisation has set up an outside body to contact, it is shown here. See [Your organisation](organisation.md).

| Field | Required? | Tips |
| --- | --- | --- |
| **Subject** | Yes, 10–200 characters | A short summary, e.g. "Money asked for exam marks". |
| **Full description** | Yes, 50–10,000 characters | What happened, who was involved, when and where, and how you know. Counters under the box show how much you've written. Use the buttons above the box for **bold**, *italic*, underline, bullets and numbered lists. |
| **Department** | No | The department the report is about. It keeps the case away from investigators in that department. |
| **Specific place** | No | Up to 200 characters, e.g. "Workshop B". |
| **Approximate date** | No | Choose a month and year, just a year, or **Earlier** for anything older than the years listed. Tick **It is still happening or happened more than once** if that applies. You can't choose an exact day. Leaving it out protects you. |
| **Person or office involved** | No | Up to 200 characters. |
| **Evidence** | No | Up to **2 files, 2 MB each**: photos (JPG, PNG, WEBP) or PDF documents. You can preview a file before you send it. |
| **Preferred contact method** | No | Up to 200 characters. A way for investigators to reach you, e.g. a Signal username or an anonymous email address. **Never your real name.** |

Formatting uses a few hidden characters, so it counts a little towards the character limits. Text you paste in keeps its words but loses its formatting, and pictures can't be pasted or dragged into the text: attach them under **Evidence**. If your browser has JavaScript turned off, you get a plain text box instead.

> **Share only what is needed.** In a small department, a few extra details can identify you. Photos have hidden location and device details removed automatically, but PDFs can contain the author's name. Check a PDF's document properties before attaching it.

While you type, the form warns you if your subject or description seems to include an email address, a phone number, a national ID number, or a phrase such as "my name is" or "my student number". The check happens only in your browser: nothing you type is sent anywhere until you submit. The warning never stops you submitting. Remove the detail unless you are happy to be identified, and put any way to reach you in **Preferred contact method** instead.

Select **Review report**. The form checks the subject and description first and shows a message under any field that needs fixing.

## Step 3: Review and submit

The review lists everything you entered. Use **Edit** beside any row to go back and change it, then submit. If anything you wrote, including the place and the person or office involved, seems to identify you, the same warning appears above the review.

If the form comes back with a problem, any attached files are removed for your safety. Attach them again before you resubmit.

![Step 3 of the report form: a review of every answer with an Edit link on each row.](assets/screenshots/report-step3.png)

## After you submit

The confirmation page shows two codes. **Save both.**

| Code | Looks like | What it does |
| --- | --- | --- |
| **Tracking token** | `AB12CD34-EF56GH78` | The only way to check your report and read messages about it. Anyone holding it can read those messages and reply as you, so keep it private. |
| **Receipt code** | `1A2B-3C4D-5E6F-7A8B` | Proof of exactly what you submitted. If anyone changed your report later, the tracking page would no longer show this code as matching. See [the receipt code](privacy-security.md#what-does-the-receipt-code-prove). |

The confirmation page's address contains your token. On a shared device, clear the browser history afterwards.

![The confirmation page showing the tracking token and receipt code, each with a copy button.](assets/screenshots/report-submitted.png)

## Tracking your report

Open **Track a report** (`/report/track`) and enter your tracking token. The page shows, from the top:

- **where your case is now:** the current stage, how long it has been there, what it means, and how far along the stages it is
- a notice when **the case handler has written to you** and is waiting for your reply
- links to jump to each part of the page
- **Messages** between you and the people handling your case
- **Progress:** each stage your report has passed through, with when it was reached and a plain explanation
- **Your report:** its category, subject, the person or office involved, when you submitted it and when the stage last changed
- **Token and receipt:** your tracking token, your receipt code, and whether your report still matches its seal

For your safety, the page never shows case notes or staff names. **Quick exit**, or **Esc** twice, takes you straight to an ordinary website.

### Messages

Under **Messages** you can read questions from the people handling your case and reply, or write first to add something you left out. They appear only as **Case handler**, and they don't learn who you are unless you tell them.

- The message box has the same formatting buttons as the description: bold, italic, underline, bullets and numbered lists.
- A message can be up to 5,000 characters, with up to 2 files under the same rules as the report form. You can preview each file and remove it before you send. Once sent, the page shows only how many files went with the message, not the files.
- Messages are encrypted. They can't be changed or deleted once sent.
- While the tracking page is open, new replies appear on their own within a few seconds. **Check for new messages** reloads the page, if your browser has JavaScript turned off.
- **PitoVault can't alert you to a reply once you leave the page.** Check back every few days.
- Staff can see when a message was sent. Avoid writing from work, or straight after a conversation about the case.
- When a case is resolved or closed you can still read the messages, but not send more.

![The tracking page with numbered callouts.](assets/screenshots/report-tracking.png)

1. Where your case is now, and how far along it is.
2. Links to each part of the page.
3. Messages with the people handling your case, and the box to reply.
4. The progress timeline.
5. Your report's details, including when the status last changed.
6. Your tracking token and receipt code, and whether your report still matches its seal.
7. An outside body you can contact instead, if your organisation has set one up.

![Case status flow: Submitted, Received, Under Review, Investigating, Resolved; any open case can be closed; resolved and closed cases can be reopened.](assets/img/status-flow.svg)

| Stage | What it means for you |
| --- | --- |
| **Submitted** | Your report has been sent and is waiting to be picked up by staff. |
| **Received** | A member of staff has opened your report. |
| **Under Review** | Staff are assessing the information to decide on the next steps. |
| **Investigating** | A formal investigation is under way. |
| **Resolved** | The investigation is complete and the case has been concluded. |
| **Closed** | The case has been closed. This can happen when a report is a duplicate, outside the organisation's remit, or cannot be taken further. |

## Frequently asked questions

### Will anyone know it was me?
The platform never asks who you are, and the tracking token isn't linked to you. What you write can still identify you, though: details only you would know, or your contact method. See [Privacy and security](privacy-security.md).

### What if I lose my token?
It can't be recovered. Nobody, not even administrators, can look up a report without it. If you need to add to your report, submit a new one and mention the earlier report's subject and date in the description.

### Can I add more information or evidence later?
Yes, while the case is open. Track your report and write under [Messages](#messages). If the case is finished, submit a new report that refers to the first one.

### Why can't I enter an exact date?
An exact day can point to the one person who was there. A month and year is usually enough to investigate.

### What if I lose my connection when I submit?
If your connection drops while you're filling in the form, a "You're offline" notice appears at the top and you can keep writing. If you submit while offline, the form waits and sends your report, files included, as soon as your connection returns. Keep the page open until then: your report is held only in that page, not saved on your device, so closing or reloading it loses the report. Choose **Cancel and keep editing** to stop waiting.

### It says too many reports have been sent.
There is a limit on how many reports can come from one internet connection in an hour. If you share a connection, for example at an office, on a mobile network or through the Tor address, other people's reports may have used it up. Your report has not been sent, but nothing you wrote is lost. Keep the page open and select **Submit report** again after the time shown, or use another connection that you trust. The tracking page has a similar limit on wrong tokens.

### My file was rejected.
Check that it is a JPG, PNG, WEBP or PDF and no larger than 2 MB. You can attach at most 2 files. Large photos can usually be made smaller by taking a screenshot of them, or by sending a lower resolution from your phone's share menu.

### The tracking page says it could not confirm my report is unchanged.
This means the integrity check found a problem with your report's seal. Administrators run this check every day and are alerted. Keep your receipt code: it is your proof of what you submitted.

### Can I ask a question before I report?
If your organisation has turned it on, **Ask a question** at the foot of every page opens a chat that answers questions about using PitoVault. It uses an AI service, so don't type any details about what happened, names or contact details. See [Does PitoVault use AI?](privacy-security.md#does-pitovault-use-ai)

### How long does an investigation take?
It depends on the case. Check your tracking page from time to time. "Status last changed" shows when staff last moved the case on.
