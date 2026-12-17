# Case Consultation Center — technical notes

Members send a de-identified ophthalmology case (text, OCT/fundus images, PDFs) to verified reviewers
and receive a structured, private answer. This page describes how it is built and protected.
Day-to-day use is in the [Administrator guide](ADMIN_GUIDE.md#consultation-center).

## Building blocks

| Part | Where |
| --- | --- |
| Tables | `consultation_types`, `consultation_reviewers` (+ `consultation_reviewer_topic`), `consultations`, `consultation_messages`, `consultation_files`, `consultation_events`, `consultation_reads` — migration `2026_12_17_100000_create_consultation_tables` |
| Models | `App\Models\Consultation*` |
| Encryption | `App\Services\Consultations\ConsultationVault` |
| Files | `App\Services\Consultations\ConsultationFiles` (chunked upload, checks, encrypted storage, streaming delivery) |
| Workflow | `App\Services\Consultations\ConsultationWorkflow` (status changes, assignment, SLA housekeeping) |
| Retention | `App\Services\Consultations\ConsultationRetention` (schedules, deletion requests, legal hold, purge) |
| Emails | `App\Services\Consultations\ConsultationNotifier`, `App\Mail\ConsultationUpdate` (no case content) |
| Authorisation | `App\Policies\ConsultationPolicy`, middleware `consultations` (`ConsultationAccess`) |
| Member pages | `/account/consultations…` — `ConsultationController`, `ConsultationFileController` |
| Reviewer workspace | `/account/review…` — `ConsultationReviewController` (password re-confirmation required) |
| Dashboard | *Consultations* group: Consultation cases, Reviewers, Services, Reports, Settings, Encryption keys |
| Scheduler | `routes/console.php`, job "consultations" every 15 minutes |

## Workflow

`draft → submitted → assigned → under review ⇄ information requested → answered → closed`, plus
`withdrawn` (by the member) and `declined` (by the reviewer/manager). Every change is written to
`consultation_events` (the case history). Correspondence is structured (question, information request,
information response, expert opinion with fixed sections, addendum, follow-up, internal note) — not chat.
Follow-ups, reopening, reminders and automatic closing follow *Consultations › Settings*; the expected
response time comes from the service.

## Permissions

Five permissions, independent from every other role and never granted implicitly — `Gate::before`
skips them even for super administrators:

| Permission | Allows |
| --- | --- |
| `consultations.manage` | settings, services, reviewers, legal hold, restore, permanent deletion (super administrators) |
| `consultations.assign` | list cases, assign/reassign, close/reopen — metadata only |
| `consultations.view_all` | open the clinical content of any case (each opening is logged) |
| `consultations.respond` | answer assigned cases — **only together with a current, verified reviewer profile** |
| `consultations.audit` | access log entries (`consultation.*` events) and reports |

A super administrator gets manage, assign and audit by default; view_all and respond are given explicitly.
Members see only their own cases; a reviewer sees a case only while assigned (or, in "claim" mode,
unassigned cases matching their services and topics). Every file request is checked by the policy.

## Encryption and keys

* Each case has a random 256-bit data key. Clinical text, messages, file names and files are encrypted with
  it (libsodium XChaCha20-Poly1305; files as a secret stream in 1 MB chunks — memory use stays ~6 MB
  whatever the size).
* The data key is stored wrapped by a master key (`k1`, `k2`… after rotation).
* Master keys live in a key file, `storage/app/keys/consultations.key` (mode 0600; change with
  `CONSULTATION_KEY_PATH`). It is **not** the APP_KEY and is **not** in backups — backups contain
  `app-key.txt`, so case data must not depend on it.
* A recovery copy of the keyring, sealed with a passphrase (Argon2id), is stored in the setting
  `consultations.sealed_keyring`, so it travels inside every database backup and can be downloaded as a
  recovery kit. Without the passphrase it is useless; the passphrase form is rate-limited.
* After a server move or backup restore the page *Consultations › Encryption keys* shows **Locked**:
  *Restore keys* with the passphrase rewrites the key file. Until then case pages answer 503.
* **Rotation** adds a new master key; the scheduler re-wraps data keys (200 per run). Files are not
  rewritten. *Remove old keys* deletes master keys no case uses any more.
* Losing both the key file and the passphrase makes the case data unrecoverable — by design.

## Files

* Uploaded in pieces (default 1 MB, smaller if `upload_max_filesize` is lower), so 25 MB files work on
  hosts with a 2 MB upload limit. Parts must arrive in order and must not exceed the announced size.
* Checked before storing: extension ⇄ content type (finfo), image decoding and size (40 MP max), JPEG
  orientation fixed and **all metadata removed** (EXIF/GPS, comments), PDFs refused when they contain
  JavaScript, actions, embedded files, forms, XFA or encryption (also hex-escaped names), optional ClamAV.
* Stored encrypted under `storage/app/consultations` (private disk, `.htaccess` deny). A small encrypted
  WebP preview is made for images.
* Delivered only through the controller: `Cache-Control: no-store, private`, `nosniff`,
  `Content-Security-Policy: default-src 'none'; sandbox`, `Referrer-Policy: no-referrer`, `noindex`; PDFs
  as downloads. Opening another person's document is logged.
* Unfinished uploads (`tmp/`) are removed after 2 hours.

## Privacy rules in code

* No clinical content in emails (generic "your case has an update" with a link), logs, activity entries,
  URLs (references like `CN-7K2M-QX4P` only) or the browser cache (`no-store` on every page; analytics,
  pop-ups and the cookie banner are disabled; the PWA treats `/account` as private).
* The reviewer answer form deliberately keeps no local drafts.
* Data export (Account › Settings › Export) includes the member's cases and correspondence.

## Retention and deletion

* Each **service** has a retention period (months after closing; 0 = until deleted) and a deletion
  policy: `grace` (members may delete; restorable for *grace days*, then destroyed) or `retain`
  (legal record — the request is recorded and the case is kept until its retention ends).
* **Legal hold** on a case blocks every deletion until lifted.
* Permanent deletion = crypto-shredding: files, messages and clinical text are deleted and the case's
  wrapped data key is erased, so nothing left on the server can be decrypted. Backups made *before* the
  deletion still contain the case (and the sealed keys), so keep backup retention short (System › Backups)
  and remember this when promising deletion.
* A reference, dates, service and status remain as an anonymous statistics row.
* Account deletion: drafts are removed; open cases are withdrawn; `retain` cases are kept with an
  APP_KEY-encrypted record of the submitter; others are destroyed.
* Unsent drafts are removed after *draft days*.

## Shared hosting (DirectAdmin) — measured

Measured with PHP 8.3, `memory_limit=128M`, `upload_max_filesize=2M`, `post_max_size=8M`:

| Operation | Result |
| --- | --- |
| Encrypt / decrypt 25 MB (stream) | 0.03 s / 0.11 s, peak memory ≈ 6 MB (even at `memory_limit=32M`) |
| Upload 25 MB PDF in 1 MB parts | ≈ 1 s on localhost, each part ≈ 30 ms; final check + encryption 0.2 s |
| Upload 17 MB 12-megapixel JPEG | metadata removal + encryption 0.5 s |
| Metadata removal, 27.5 MB JPEG | peak 89 MB — fits 128 MB; the code raises the limit to 512 MB where allowed |
| Metadata removal, 66 MB image | needs 256 MB (hence the 25 MB default limit) |
| 6 parallel downloads (4 × 25 MB, 2 × 17 MB) | 0.7 s, all checksums correct, no memory errors |

Requirements: PHP `sodium` (bundled with PHP 8.3), `fileinfo`, `gd` or `imagick`, the cron job.
ClamAV is used only when a `clamscan`/`clamdscan` binary exists and `proc_open` is allowed.

## Known limits

* PDF checks read the raw file; content inside compressed object streams is not inspected. PDFs are
  therefore always served as downloads with a sandboxing CSP.
* During an upload the plain file exists briefly in `storage/app/consultations/tmp` (private, removed
  after processing or within 2 hours).
* Two-factor sign-in is not enforced for reviewers; the workspace asks for the password again instead.
* The service is not an emergency service and is not a medical device; see the pre-launch checklist below.

## Before launch (legal checklist)

Have a lawyer familiar with medical and data-protection law confirm, for every country you accept cases from:

- [ ] Which services may be offered (educational review, second opinion, clinical consultation) and by whom
      (licence/registration of reviewers, cross-border practice).
- [ ] Wording of the consent declaration, the rights statement and the service descriptions
      (*Consultations › Settings › Consent & rights*, *Consultations › Services*).
- [ ] Legal basis for processing health data, privacy notice, data-processing agreements (hosting, email).
- [ ] A data-protection impact assessment (DPIA) where required.
- [ ] Retention periods and deletion rules per service; when to use legal hold.
- [ ] Professional liability insurance for reviewers and the operator.
- [ ] How emergencies, complaints and data-subject requests are handled.

Only then switch *Availability* from **Team only** to **On**.
