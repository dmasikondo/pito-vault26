---
title: Privacy and security FAQ
---

[← Help home](index.md)

# Privacy and security FAQ

How PitoVault protects reporters, and what you can do to protect yourself.

**On this page:** [For reporters](#for-reporters) · [How data is protected](#how-data-is-protected) · [For staff](#for-staff)

## For reporters

### Do I have to give my name?
No. The form never asks who you are, and you don't sign in. The only optional contact field is for something like a Signal username or an anonymous email address. Never put your real name there.

### Should I use Tor?
For the strongest protection, yes. The Tor Browser hides your internet address from the platform and from your network. If your organisation runs a Tor address (a `.onion` link), it is shown on the home page. At minimum, use your own device on mobile data rather than a work computer or office Wi-Fi.

### What can my words give away?
More than you might expect. Details only you would know, the exact time you saw something, or a description of your own role can point to you, especially in a small department. Share what is needed to investigate, and no more. This is also why the form only asks for a month and year, not an exact date.

### Are my photos safe to attach?
Photos are re-encoded on upload, which removes hidden details such as GPS location, phone model and the time taken. **PDFs are not changed**, and they can contain the author's name or computer account. Check a PDF's document properties before attaching it, or attach a photo of the page instead.

### How do I keep my tracking token safe?
- Store it where only you can see it, such as a password manager.
- Don't email it to yourself on a work account or send it through a work chat.
- The confirmation page's address contains the token. On a shared device, clear the browser history afterwards.
- Anyone with the token can see your report's status and subject, read your messages with the people handling it, and reply as you. Treat it like a password.

### What does the receipt code prove?
When you submit, your report, and any evidence, is sealed into a tamper-evident chain. The receipt code is the start of that seal. Each time you track your report, the page shows the code and whether your report still matches it. If anyone changed your report afterwards, it would no longer match. Keeping your own copy of the code means you don't have to take the platform's word for it.

### Can staff find out who I am?
Your report is stored with no name or account. Staff see only what you wrote and the contact method you chose, if any. The tracking page never shows staff notes or names. You can answer their questions there [without giving a contact method](reporting.md#messages).

PitoVault doesn't save the internet address you connect from, or details of your browser. But as with any website, your address still reaches the server, and the organisation's web server or hosting company may keep its own logs. Your workplace network may also record that you visited. This is the main reason to use Tor, or a network that isn't connected to your workplace.

### Why are there limits on the public forms?
They stop floods of fake submissions and repeated guessing. To count, PitoVault keeps a scrambled code made from your internet address, never the address itself. It expires within an hour, and the secret used to scramble it changes daily. See [if you reach the limit](reporting.md#it-says-too-many-reports-have-been-sent).

### What is the Quick exit button?
It takes you straight to an ordinary website and replaces the report form in your browser history, so pressing Back doesn't return to it.

### Does PitoVault save anything on my device?
To load faster and to work without a connection, your browser keeps the site's design files, a "You're offline" page and a copy of the homepage. They are the same for every visitor. Nothing you type or submit is ever saved.

Like your browsing history, they show that the site was visited. To remove them, clear the site's data in your browser settings. Tor Browser clears everything when you close it.

### Does PitoVault use AI?
Only if your organisation turns on the optional **Ask a question** assistant. It answers questions about how to use PitoVault, using these help guides.
- **What is sent:** your question, and the earlier questions and answers in the same chat, go to the AI service your organisation chose (by default Groq) to produce an answer. The chat page names the company.
- **What is kept:** PitoVault does not store your questions. Questions that seem to contain an email address, phone number, ID number or your name are refused before they are sent.
- **Web search:** if your organisation also turns on web search, the assistant may search the web for questions the guides don't cover. The search terms go to the AI company's search service. Answers from the web start with "From the web:" and may be out of date.
- **What is never sent:** reports, evidence and case notes are never sent to any AI service.
- **What it is not:** the chat is not a way to report. Don't describe what happened there.

The warning on the report form that spots details which could identify you runs only in your browser. It doesn't use AI and sends nothing anywhere.

## How data is protected

| What | How |
| --- | --- |
| Report text, contact method, messages, staff case notes | Encrypted in the database with AES-256 and a signature, using a dedicated key kept separate from the application's other keys. |
| Evidence files | Encrypted on disk under random names; original filenames are not kept. Each file has a SHA-256 fingerprint. |
| Photo metadata | Removed on upload. |
| Records over time | Every report, evidence file, message and case log entry is sealed into a chained-hash log. A daily check emails the latest seal code to administrators as an outside record. See [Integrity checks](admin-guide.md#integrity-checks). |
| Emails to staff | Never include report content, only the case reference, category and priority. |
| Staff sign-in | Needs an authenticator app or a passkey as well as, or instead of, a password. Staff are emailed when one is added. |
| Public forms | Limits per connection on sending reports and entering wrong tracking tokens, counted without storing internet addresses. |
| Staff access | Investigators see only their own cases, and supervisors only their team's. Reports about a department are kept away from its staff by default. |
| Source code | Open source, so anyone can check how it works. |

### Can the platform's owners read reports?
Staff with the right role can read the reports they are allowed to handle. The encryption protects against someone who gets a copy of the database or files without the key, for example from a stolen backup. It does not hide reports from authorised staff.

### What if the encryption key is lost?
Reports and evidence become permanently unreadable. Administrators are told to keep a backup of the key away from the server. See [Operations](operations.md#back-up-the-encryption-key).

## For staff

### How should I secure my account?
PitoVault requires an **authenticator app** or a **passkey** before you can open the staff area, so a stolen password alone is not enough. Set up both under **Settings → Security** if you can, so you have a spare. Use a unique password. After five failed sign-in attempts in a minute, further attempts from the same device and address are briefly blocked.

### Is it safe to download evidence?
Downloads are decrypted for you, so a file on your computer is no longer protected. Open it on a work device, don't forward it, and delete it when you are done.

### What do push notifications reveal?
Nothing about a case. PitoVault sends an empty signal through your browser maker's push service (Google, Mozilla or Microsoft), which only wakes your browser. Your browser then asks PitoVault, using your own signed-in session, what to show: a general line such as "A case has been assigned to you." If you are signed out, it shows only "You have a new notification." Turn push off on any device other people use. See [Push notifications](case-handling.md#push-notifications-on-your-computer-or-phone).

### Why can't I see some colleagues or cases?
Access is limited by role, team and department on purpose. See [Which cases you see](case-handling.md#which-cases-you-see).
