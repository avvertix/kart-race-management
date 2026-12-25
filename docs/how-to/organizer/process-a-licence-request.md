# Process a licence request

> The steps of the current organizer process are still being collected. This guide uses the generic sections of a request.

Each morning you get one notification with the requests that have something new to check. The applicant is notified when nothing is missing, when you comment and when the licence is emitted. See [Notifications](../../reference/notifications.md).

A request is a renewal, with last year's licence number, or a first licence, for a driver who had none last year. First licences are labelled *First licence* in the list, on the request, on the enrollment and in the email. Get in touch with the driver: a first licence may need steps outside the platform, such as a course.

You check a request part by part, as the driver adds them: mark what is fine as viewed and comment on what is wrong, also while other documents are missing. The steps at the top of the request (Check, Payment, Licence) show where it is, and the main button is always the next thing to do.

1. **Open the request** from **Licences and requests** in the menu, under **Requests to process**. **To check** has the requests with something for you, oldest first; **Waiting for the driver** has those where something is missing, to fix or to pay. Pick a status to see the others, e.g. *To complete* for those whose driver has not saved their details yet, or *First licences* to see only those. The request shows the uploaded documents and signed forms, the Licence Type, whether the competitor licence is included, last year's licence number, the holder's details and the parents' details (underage holders only). Choose a document to show it beside the list. A warning appears when last year's number belongs to a licence managed by another user.
2. **Check the details and each document.** Tick **Licence and driver details viewed** once they are right; if the driver changes them later they come back to check, with **Changed** next to the section. The documents are the same for every Licence Type of a provider, and ASI asks for no delegation: check they fit the one requested, e.g. the right medical certificate. Tick **Viewed** on each document that is fine. A form the provider publishes has **Original from <provider>**, which opens the provider's file to compare. If something is wrong, e.g. an unreadable identity card, an expired medical certificate or a wrong birth place, choose **Comment…** on that document or on the Licence, Holder or Parents section. The driver sees each comment straight away, and gets one email with all of them 30 minutes after the last. You can remove a comment. A replaced file is marked **New file**, with your previous comment. The driver can't replace a file you marked as viewed.
3. **Mark as verified.** The button appears once nothing is missing, the details and every document are viewed and no comment is left. Enter the amount to pay for the Licence Type requested; a request covered by an Enrollment needs none. The applicant is asked to pay. You can change the amount until a payment proof is uploaded.
4. **Check the payment proof** and choose **Confirm payment**, or **Reject proof** to ask for a new one. If the applicant pays by cash or credit card at your office, choose **Paid at the office** and pick how they paid. If they already uploaded a proof, confirm or reject it first.
5. **Emit the licence** once the payment is confirmed or covered. Download each document and send them to the Licence Provider. When it replies, choose **Emit licence**, upload the temporary licence PDF, check the licence number (pre-filled with last year's for ACI, which keeps it across years; ASI assigns a new one, and a first licence has none) and the validity year (pre-filled: requests from December onwards default to the next year). The Licence appears in the applicant's account, ready to download and use for enrollment.

   If the provider takes a while, choose **Handed to the provider, waiting for the licence** first: the request shows as **With the provider** and the applicant sees it was sent. This step is optional.

You can **Reject request…** with a reason, shown to the applicant, until the licence is emitted.

## Keeping documents

Uploaded documents, signed forms and the payment proofs of a request are deleted once they are no longer needed:

- for an emitted licence, after 31 December of the year after its validity year, e.g. on 1 January 2029 for a 2027 licence;
- for a rejected request, 12 months after the rejection.

Requests still in progress or verified keep their documents. The temporary licence PDF is kept as long as the Licence, and so are the request's details and history. Once deleted, the request shows **Documents deleted on** with the date in place of the documents, for you and the applicant.

The deletion runs every night (`licence-requests:prune-documents`). Run it with `--dry-run` to list the requests it would delete documents of.
