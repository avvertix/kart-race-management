---
status: accepted
---

# Licence Requests have no send step: whose turn it is comes from their parts

A Licence Request was a draft until every section and document was there and the driver sent it. The organizer saw nothing before that, reviewed everything at once, and returned the whole request with "Changes requested". An Enrollment already submitted sat next to a draft request, so drivers couldn't tell whether they were done. We decided:

- Saving the holder's details hands the request to the organizer. The driver accepts there, next to the button, the declaration that details and documents are true: it covers what they add later too. `submitted_at` records when.
- From then on every document reaches the organizer as it is uploaded. The organizer marks it as viewed or comments on it while others are missing. The driver sees a comment at once.
- The stored status only says how far the request is: `draft` (holder not saved yet), `submitted`, `verified`, `forwarded`, `emitted`, `rejected`. `in_review` and `changes_requested` are gone; existing requests in those statuses become `submitted`.
- While `submitted`, whose turn it is comes from the parts of the request. The organizer has something to check when a document waits for review, when the details (licence, holder, parents) changed since they were last viewed, or when everything is there and viewed and the request can be verified. Otherwise it waits for the driver. Both can have something to do at the same time.
- A request is verified only when nothing is missing, no comment is open, and the details and every document are viewed.
- Until then the driver can change everything except the files marked as viewed, unless the organizer comments on them. Changed details go back to be checked, and the organizer sees which section changed.
- One email covers several changes: the driver gets the organizer's comments once 30 minutes pass without a new one; the organizers get one email each morning with what is new to check.

## Considered Options

- Keep the send step and let the organizer see the draft. Rejected: drivers would still have a request that looks unfinished after enrolling, and could forget to send it.
- Declare at the end, once everything is there. Rejected: it is the send step under another name, one more thing to forget.
- Store whose turn it is in a column. Rejected: it depends on the documents asked for, which follow the holder's age, the parents and the provider, so it would have to be kept in step with all of them.

## Consequences

What is missing depends on the holder, which is encrypted, so the organizer's list finds whose turn it is in PHP among the requests in progress, as the enrollments list already does for its steps.

Two people can now act on the same request at once. Every change locks the request and checks it again, and marking something as viewed is refused when the driver replaced it meanwhile.

Comments the organizer had written without sending them, before this change, reach the driver. The organizer also has to mark the details as viewed in the requests already being checked.
