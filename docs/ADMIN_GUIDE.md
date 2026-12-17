# Administrator guide

Sign in at `https://YOURDOMAIN/admin` (or the path set in `ADMIN_PATH`). The search box at the top (⌘/Ctrl + K) finds cases, articles and people; the **New** button creates content from anywhere.

## Content

### OCT cases (Content › OCT cases)
Each case has tabs that follow the teaching flow:

1. **Presentation** — age, sex, eye, presenting complaint and history.
2. **Imaging** — add images from the media library (drag to reorder), give each a label (“OCT B-scan”, “FAF”) and caption, and optionally a **before/after comparison** slider. Tick the imaging modalities.
3. **Diagnostic challenge** — a question and 2–6 answer options with one marked correct. Visitors commit to a diagnosis before the answer is revealed. Leave the options empty to show a simple “Reveal the answer” button.
4. **Answer & discussion** — diagnosis, explanation, imaging findings, differential diagnosis table, discussion and management.
5. **Teaching points & references** — clinical pearls and references. Write `[1]` in any text to link to reference 1.

The sidebar holds **Publishing** (status, publish date, who can see it, featured), **Case of the Week** (tick and choose the week — schedule several weeks ahead), topics, difficulty, tags and the cover image.

**Videos in a case** — the *Videos* section of a case takes one or more videos: a YouTube/Vimeo link, an uploaded MP4/WebM file, or a video from your Video library (members-only library videos stay locked for visitors without access). They play on the case page after the images.

**Videos inside an article or case text** — in any rich-text editor, click the **Video** button (film icon) in the toolbar, choose the source (link, upload or library), add an optional title, caption and cover image. The video appears exactly where you placed it. In newsletters the same block becomes a linked thumbnail, because email programs cannot play videos.

### Comments (Audience › Comments)
Signed-in members can discuss OCT cases, articles and videos. On a case the discussion is folded behind **Show discussion** with a spoiler warning, so visitors read it after working through the case.

- **Approval** — by default each member’s **first** comment waits for approval; once approved, their later comments appear immediately. Comments with many links or a *blocked word* are always held. Change this in **Comment settings** (button on the Comments page): approve everything, approve first comments only, or publish immediately.
- **Moderation queue** — tabs *Awaiting approval*, *Reported*, *Published*, *Spam*, *Hidden*. Approve, reply as the team, pin to the top, hide or mark as spam — one at a time or in bulk. The menu badge shows how many comments wait.
- **On the page** — editors and administrators also see *Approve / Pin / Hide* links under each comment and can close the discussion on that page.
- **Reports** — members can report a comment (spam, abuse, patient-identifiable information, misleading medical information). After **three reports** from different members the comment is hidden until a moderator reviews it.
- **Members** can reply (one level of replies keeps threads readable), mark comments as *Helpful*, edit their comment for 15 minutes and delete it. They get an email when someone replies, with a one-click link to stop these emails (also in *My profile*).
- **Closing a discussion** — switch off *Allow comments* in the Publishing box of a case, article or video. Existing comments stay visible.
- **Privacy** — comments are included in a member’s data export. When an account is deleted, its comments are deleted; a comment that already has replies is kept as “[This comment was removed.]” so the thread still makes sense.
- Editors have the *Moderate comments* permission by default (System › Roles & permissions).

### Publishing workflow
- **Draft** → only visible in the dashboard and via **Preview**.
- **In review** → for contributors; an editor publishes it.
- **Published** with a **future date** → scheduled; it appears automatically at that time (no cron needed).
- **Archived** → removed from the site but kept.

Every save creates a **revision**. Use **History** to compare versions and restore any of them. Changing the URL of a published item automatically creates a redirect from the old address.

Articles, Videos, Exam topics and the Question bank work the same way. Videos accept YouTube or Vimeo links (title, thumbnail and duration fill in automatically) or a short uploaded MP4; add chapters and a transcript for accessibility and Google “key moments”.

### Profile & CV
Education, fellowships, appointments, publications, lectures, awards… These appear automatically wherever the page builder’s *CV section* or *Publications* blocks are used (e.g. the About page).

## Design

### Pages & page builder
Pages are built from **sections**. Click **Add section** to choose from 24 types (hero, text, automatic content feeds, Case of the Week, image & text, features, topics, key figures, call-to-action, newsletter, doctor profile, CV, publications, timeline, testimonials, logos, FAQ, featured video, gallery, exam hub, contact form, “coming soon / register interest”, spacer, reusable block).

- Drag sections to reorder, duplicate them, or hide one without deleting it.
- Each section has **Content** and **Appearance** tabs (background, spacing, width, show on desktop/mobile only, anchor link).
- The **live preview** shows unsaved changes; switch between desktop, tablet and mobile. On large screens it stays in view while you scroll through the sections (the same applies to the previews in Theme & branding and Popups); on tablets and phones it sits below the form and can be hidden with **Hide preview** (remembered on the device).
- Adding, duplicating or moving a section keeps the other sections open or closed as you left them; only the new section opens. *Expand all* / *Collapse all* open or close everything. The same applies to every list of items in the dashboard (FAQ questions, images, answers, menu items…).
- **Set as homepage** is in the page list’s row actions.
- **About page: video and photo gallery** — open *Design › Pages › About*, **Add section** → **Featured video** (a library video, a YouTube/Vimeo link or an uploaded file) or **Gallery** (pick images from the media library with captions, or show an existing photo album; grid, masonry or justified layout). Drag the section to where you want it. A sample of each is included in a fresh installation.
- **Reusable blocks** are sections you edit once and place on many pages (e.g. a newsletter banner).

### Banners & sliders (Design › Banners & sliders)
Image banners — a single banner or a slider with several slides — for the **homepage**, the **OCT cases**, **Videos**, **Articles**, **Courses** and **Webinars** pages, **every course page**, **Photo galleries** and **Membership**.

1. **New banner** → give it a name, choose **Where it appears**, the height (compact / standard / tall), slide or fade transition, autoplay and its speed, arrows and dots.
2. Add **slides**: a wide image (about 2400 × 900 px), optionally a separate **mobile image** (about 1080 × 1350 px), alt text, and optional small heading, title, text and button.
3. **Link**: a page on your site (`/courses/oct-basics`) or any external address (`https://…`), optionally opening in a new tab. Without a button label the whole slide is clickable.
4. **Schedule**: *Show from* / *Show until* dates let you prepare a campaign in advance; switched-off or expired slides are hidden automatically.
5. Drag slides to reorder. The *Clicks* column shows how often each slide was clicked.

One banner per location is shown (the first active one). You can also place a banner anywhere with the **Banner slider** section of the page builder.

### Popups & announcements (Design › Popups & announcements)
Three kinds of message, all managed in one list:
- **Popup** — a window in the middle of the screen (optionally darkening the page), or a *bottom sheet* on phones.
- **Slide-in** — a small box in the bottom-right or bottom-left corner that does not block reading.
- **Announcement bar** — one line at the top of every page (above the header) or fixed to the bottom of the screen. This replaces the former *Header & footer › Announcement bar*; an existing announcement was moved here automatically.

**Creating one**: *New popup* → optionally **Start from a template** (newsletter signup, course launch, webinar reminder, membership offer, announcement bar, important notice, welcome for new visitors) → adjust the tabs. The **live preview** on the right shows the unsaved popup on a real page of the site (computer / tablet / phone, light / dark, choice of page; *Replay* shows it again). The preview is never counted in the statistics.
- **Content**: title, small label, text (bold, italic, links, lists), optional image, main button (text + link: `/page`, `#anchor` or `https://…`, optionally in a new tab), optional *No thanks* button, and optionally the **newsletter signup form** (subscribers go to Audience › Subscribers with the usual confirmation email).
- **Design**: position, size, colours (page colours, brand, accent, highlight — these follow light/dark mode — or custom colours with automatic text contrast), image above / beside / behind the text, animation (fade, slide, zoom, none; never shown to visitors who ask for reduced motion), darkened background, close by clicking outside, close (×) button, automatic closing for slide-ins and bars.
- **Display rules** — *when*: immediately, after N seconds, after scrolling N % of the page, when the visitor is about to leave (pointer towards the browser tabs; on phones a quick scroll back up), after N seconds of inactivity, from the Nth page of a visit, or **only when a link opens it** (link to `#popup-ID` from any page or menu). *Where*: only on / never on certain pages (`/courses/*` = every course page, `/` = homepage). *Who*: everyone, visitors not signed in, signed-in users, members with an active membership, signed-in users without a membership; computers / tablets / phones; first visit or returning visitors; visitors coming from a site or campaign (matches the referrer or the `utm_source` / `utm_medium` / `utm_campaign` of the visit).
- **Schedule & limits**: Draft / Published / Paused, **priority** (when several popups could appear in the same place, only the highest priority is shown), start and end date, days of the week, daily hours (site time zone; overnight windows such as 22:00–06:00 work), frequency per visitor (every page view, once per visit, once every N days, only once), hide for N days after closing, maximum views per visitor, stop after the visitor clicks or signs up, and a **campaign limit** (stop after N views in total).

**Site-wide settings** (*Popup settings* on the list): switch all popups on/off at once, maximum automatic popups per visit (default 2), minutes between two automatic popups (default 10) and pages where popups never appear. Popups never appear in the dashboard, on sign-in, registration, password or checkout pages, to search engines, or while the cookie notice or the app-install suggestion is open. Only one centre popup is open at a time; a bottom bar pushes slide-ins up instead of covering them.

**Statistics**: the list shows views, clicks and click-through rate, sign-ups and the status (*Live*, *Scheduled*, *Ended*, *Paused*, *Limit reached*, *Outside its days/hours*). Each popup's page shows totals with 14-day trends and a daily chart (7/30/90 days) with a breakdown per device. Row menu: Publish / Pause, *Preview on the website*, *Duplicate as draft*, **Show again to everyone** (visitors who already saw or closed it see it again; statistics are kept) and *Reset statistics*. Staff visits are not counted when *Exclude staff* is on in analytics. The visitor's “already seen / closed” state is stored only in their own browser (no cookies, no personal data).

Permission: **popups.manage** (Administrators and Editors by default).

### Navigation menus
Header, header buttons, three footer columns and legal links. Drag to reorder; header items can have dropdowns. Pick a destination from the list or type any URL.

### Theme & branding / Header & footer
Colours (with an accessibility contrast check and ready-made presets), heading and body fonts, text size, corner rounding, button shape, spacing, header and footer styles, logo, favicon and default social image — all with a live preview before saving.

**Site identity** (Theme & branding › *Site identity*) — everything that identifies the website, in one place:
- **Site name** (page titles, Google, emails, certificates), **short name** (under the icon on phone home screens, ≤ 12 characters), **tagline**, **display title** (shown next to the built-in symbol when no logo image is used) and the **logo text alternative** read by screen readers and search engines.
- **Logo for light backgrounds** (horizontal, PNG or WebP with a transparent background, at least 120 px tall) and **logo for dark backgrounds** (light-coloured version). The right one is used automatically in the header, footer, sign-in page, dashboard and emails, and in dark mode. Without a dark version, the main logo is shown as a white silhouette on dark backgrounds. Choose the **logo size** in the header (small / medium / large); on phones it is capped so it never pushes the menu off screen.
- **Square site icon** (PNG, at least 512 × 512 px, ideally transparent) and its **background colour**: the browser icons (favicon), the iPhone/iPad home-screen icon, Android icons and the “maskable” icon for the future installable app are created from it automatically, optimised and replaced when you change it. Images that are not square or too small are refused with an explanation.
- A **live preview** shows the logos on light and dark headers, the browser tab and the home-screen icons before you save.
- SVG files are not accepted for logos and icons because an SVG can contain scripts; use PNG or WebP.

**Installable app (PWA)** (Theme & branding › *Site identity* › *Installable app*)
- Visitors can install the website as an app: **Android** (Chrome, Edge, Samsung Internet) and **desktop** Chrome/Edge show an *Install* button; on **iPhone/iPad** there is no install button, so the site shows short *Add to Home Screen* instructions instead. Firefox on desktop does not support installing websites.
- The app uses your site name, short name, square site icon (home-screen and launch screens are generated from it) and page colour. It opens full screen with its own window.
- **Suggestion on phones**: after a visitor’s third page view a small card offers the app (Install or *How to install* on iPhone). “Not now” hides it for 30 days; it never appears inside the installed app or while the cookie banner is open. An *Install the app* button is also in the mobile menu and the footer whenever the browser supports it.
- **Offline**: public pages a visitor has read *without being signed in* (up to 40) stay readable offline, together with images; other pages show a friendly offline page with the list of saved pages. Dashboard, account, sign-in, checkout, lessons, webinar join links and anything seen while signed in are **never stored** on the device.
- **Updates** are automatic: every release or design change creates a new app version; open apps show *“A new version is available — Refresh”*, and old cached files are removed.
- Switching *Let visitors install the website as an app* off removes the app support (and its stored files) from visitors’ browsers on their next visit.
- Requires **HTTPS** (System › Health shows a warning when the site is not on https://).

**Light & dark mode** (Theme & branding › *Light & dark mode*)
- **Default for visitors**: *System* (follows each visitor’s phone or computer — recommended), *Light* or *Dark*.
- **Let visitors choose**: shows a sun/moon button in the header (and *Display* in the mobile menu and in *My account › Settings*). The choice is remembered on the device and, for signed-in members, on their account so it follows them to other devices. Switch it off to force the default for everyone.
- Dark colours are **generated from your brand colours** with readable contrast; you can override the dark background, card and text colours. Use the **Light / Dark** buttons above the preview to check both before saving.
- If you use an image logo, upload a **Logo (dark backgrounds)** under *Logo & icons*; it is shown automatically in dark mode.
- The dashboard has its own light/dark/system setting in your user menu (top right).

### Dashboard language (English / فارسی)
Each team member can use the dashboard in **English** or **Persian (فارسی)**: the **English | فارسی** switch in the top bar (next to your avatar; on phones *EN | فا*), or **Profile › Dashboard language**. The choice is personal and remembered on the account (and on the device for the sign-in page). Menus, page titles, tables, columns, buttons, forms, validation messages, notifications and filters are translated.

- Only the dashboard changes. The **website, member pages and every email stay in English**, and your content — case and article titles, names, comments, settings values — is never translated or altered.
- Layout direction for Persian: **Settings › General › Dashboard** — *left to right* (same layout as English, default) or *right to left*.
- In the right-to-left layout, English content keeps its own reading order: text fields and the text editor follow the language you type (English left-to-right, Persian right-to-left, paragraph by paragraph), and English titles, dates and amounts in tables and cards are shown in the correct order. Live previews always show the (English) website exactly as visitors see it.
- Translations live in `lang/fa.json` (dashboard wording) and `lang/fa/validation.php` (form errors); Filament’s own Persian translations cover its built-in texts. When new dashboard text is added in code, run the site with `TRANSLATION_AUDIT=true` and open the new pages in Persian: missing Persian strings are listed in `storage/logs/missing-fa.log`.

## Library
- **Media library** — upload many files at once (metadata such as GPS/EXIF is removed automatically; responsive WebP versions are created). Add alt text for accessibility and Google Images. **Replace file** swaps an image everywhere it is used. The details page shows where each file is used.
- **Image quality** — every uploaded original is kept unchanged, pixel for pixel; only privacy data (GPS, camera, comments, EXIF/XMP/IPTC) is removed. The website shows optimised WebP copies at 400, 960, 1600 and 2560 px (never enlarged), and the browser picks the right one for each screen, including Retina displays. Zooming in the OCT case viewer or a gallery loads the original, so every diagnostic detail stays visible. Each image has an **Image quality** setting on its details page:
  - *Automatic (recommended)* — images used in OCT cases and questions, de-identified patient images, grayscale scans (OCT, red-free, infrared) and PNG files get the **High** profile; other photographs get **Standard**.
  - *Standard* — photographs and illustrations (WebP quality 84–86).
  - *High* — clinical and diagnostic images (WebP quality 92).
  - *Lossless* — pixel-exact copies; largest files, for images where every pixel matters.

  Changing it rebuilds the copies immediately. To change many images, select them in the library and use **Set image quality**; they are rebuilt in the background within a few minutes. The details page lists each optimised size with its file size.
- **Topics & diseases** — the backbone of filters, topic pages (e.g. `/topics/central-serous-chorioretinopathy`) and related content. Featured topics appear on the homepage and in search.

## Audience
- **Users & members** — invite team members and give them a role. *Roles & permissions* (System) lets you fine-tune what each role may do.
  - *Super administrator* — everything. *Administrator* — everything except roles. *Editor* — all content including courses and webinars, menus, SEO, newsletter, enquiries, and read-only sales. *Author* — own cases/articles/videos/questions, can publish. *Contributor* — drafts for review. *Member* — public account only.
  - **Custom roles** (e.g. a reviewer or a demo account): create them in *System › Roles & permissions*. A role can use the dashboard only with **Sign in to the dashboard**; it then sees exactly what its other permissions allow (for example only the lists of cases and articles with *view*), and two-step verification applies as for every team member. Without it, the role's users only use the public site; if they open the dashboard they see a page explaining that their role has no dashboard access. Saving a role that has dashboard permissions but not *Sign in to the dashboard* shows a warning.
  - **Free access to paid content**: the five built-in team roles always see members-only and paid content (courses, webinars, membership material) without buying. A custom role gets this only with **Free access to paid and members-only content**, which is off by default and can be given or removed only by a super administrator — as can assigning a role that includes it. Course access gained this way lasts only while the role keeps the permission; a purchase or a membership works as usual.
  - Built-in roles have fixed access (the team roles always sign in to the dashboard; *Member* never does). Draft previews are shown only to people who may view that type of content. Comment moderation and team privileges on the public site (team badge, no comment limits, excluded from statistics) also require dashboard access.
- **Profile photos** — members add, crop, change or remove their photo in *My account › Settings*. Photos appear in the header, the account page, next to comments and on author/teacher boxes; without a photo a coloured initials circle is shown. Every upload is checked and re-saved by the server (JPG, PNG or WebP, at least 128 × 128 px, up to 5 MB; location and camera data are removed) and the previous photo’s files are deleted. To remove an unsuitable photo: *Users & members* › row menu › **Remove profile photo**. Team members use the same account page for the photo shown on articles, courses and webinars.
- **Career stages** (Audience › Career stages) — the options members choose from (“I am a…”) at registration and in their profile, also shown next to their comments and in the dashboard. Add, rename, recolour, drag to reorder, or switch a stage off: switched-off stages disappear from the forms but members who chose them keep them. A stage that members have chosen cannot be deleted (switch it off instead). Each stage has a fixed key stored with the member, so renaming never affects members. The starting list (international): medical student, resident / trainee, fellow, ophthalmologist (specialist / consultant), doctor in another specialty / GP, optometrist, orthoptist, ophthalmic nurse / technician / photographer, researcher / scientist, other. Managed by roles with *users.manage*.
- **Newsletter subscribers** — import/export CSV; people who unsubscribed are never re-added.
- **Email campaigns** — write, **Send test**, then **Send now** or **Schedule**. Sending is throttled (Settings › Email) to respect your host’s limits; the report shows opens and clicks.
- **Enquiries** — messages from the contact form. **Reply** sends an email and records it in the notes.

## Photo galleries (Content › Photo galleries)
Albums on one subject — e.g. “Pachychoroid spectrum”, “Fundus autofluorescence” or “ESCRS 2026”. They appear at `/galleries` (linked under **OCT cases › Image galleries** in the main menu) and each album has its own page.
1. **Gallery details** — title, short summary, optional introduction, topics, cover image, who can see it (everyone / registered / paying members), and the **layout**: *justified rows* (keeps every image’s shape — best for mixed scans), *masonry columns* or *even square grid*. Switch on **Dark background** for OCT and angiography.
2. **Images tab** — **Upload images** adds many photos at once (location data is removed and web-optimised versions are created); **Add from media library** reuses existing images. Drag rows to reorder, click the star to choose the cover, and edit a caption per image (otherwise the media-library caption is used). Add alt text in the media library for accessibility and Google Images.
3. Visitors open any photo full screen with arrows/swipe, zoom, captions and a thumbnail strip; each photo has its own shareable link (`…/galleries/album#photo-3`).
4. To show an album inside any page, add the **Image gallery** section in the page builder and choose *Show a photo gallery*. The **Photo galleries** section shows album cards (e.g. on the homepage).

## Learning

### Courses (Learning › Courses)
1. **Course details** — title, subtitle, summary, learning outcomes, description, optional introduction video (YouTube/Vimeo), questions & answers, cover image, level and topics.
2. **Price & access** — enter the price in euros (e.g. `49` or `49.50`); `0` makes the course free (an account is needed so progress can be saved). **Included in membership** gives members access for as long as their membership is active; everyone else can buy the course for lifetime access.
3. **Lessons tab** — **Add lesson** opens a side panel: title, section, duration, *free preview* (anyone can watch), video and lesson notes, plus downloadable files from the media library. Drag rows to reorder.
   - Video for paid lessons: use **Vimeo** with *Hide from Vimeo* and *domain-level privacy* (only plays on your website), or an **unlisted YouTube** video. The link is only sent to people who have access, but no web video can be made completely copy-proof.
   - Downloads are stored in the public media folder: anyone who obtains the exact file link can open it. Do not upload highly confidential material.
   - **Quiz** (inside the lesson editor) — add questions with 2–6 answers each; mark one correct answer (single best answer) or several (“select all that apply”), add an explanation and set the pass mark. Learners must pass the quiz to complete the lesson; they see their score, the correct answers and the explanations, and can retry.
4. **Sections tab** — group lessons into modules (“Foundations”, “Fluid”…).
5. **Students tab** — who is enrolled, how (purchase, membership, free, staff), their progress, completion and certificate. **Give access** enrols anyone for free (e.g. a colleague or a prize winner); the trophy button issues a certificate manually.

### Certificates (Learning › Certificates)
When a learner completes every lesson of a course (and passes every lesson quiz), a **certificate of completion** is issued automatically: they receive it by email as a PDF and can download it from *My learning*. Each certificate has an ID (e.g. `OC-7K3F-9Q2M`) and a public verification page (`/certificates/OC-7K3F-9Q2M`) that employers or training programmes can check.
- Per course: *Award a certificate* and the *hours* shown (default: total lesson time) — in the course’s **Certificate** box.
- **Certificate design** (button on the Certificates list): signatory name and title, signature image (PNG), the wording, and **Preview sample PDF**. Your logo (PNG/JPEG) from Theme & branding is used.
- **Revoke** marks a certificate as revoked on its verification page (reversible).

### Webinars (Learning › Webinars)
- Set the **date and time** (in the site time zone shown under the field), duration and platform, and paste the **Zoom / YouTube Live / Teams link**. The link is stored encrypted and never shown publicly: registrants get a personal join button that opens 30 minutes before the start.
- **Tickets** — price (`0` = free), *free for members*, an optional maximum number of participants, and *registration open*.
- Registrants automatically receive a confirmation with a **calendar invitation**, a reminder **the day before** and **one hour before** (the cron job must be active).
- **Registrations tab** — list, CSV export, add a participant, cancel a place.
- **Registrants › Email all registrants** sends an update (e.g. slides, a changed time). After the event, paste the **recording link** (unlisted YouTube / private Vimeo) and use **Registrants › Email recording link**.

## Sales

### Payment settings (Sales › Payment settings) — first-time setup
1. Create an account at **stripe.com** (business details, bank account for payouts). Stripe handles cards, Apple Pay, Google Pay and local European methods (SEPA, iDEAL, Bancontact…), sends receipts and invoices, and deals with 3-D Secure.
2. In Stripe, open **Developers › API keys** and copy the **secret key**. Start with the **test** key (`sk_test_…`).
3. Paste it here, switch on **Accept payments on the website**, save, then click **Test connection** and **Set up webhook automatically** (your site must be online for this).
4. Try a purchase with the test card **4242 4242 4242 4242** (any future date, any CVC). Check that the order appears under *Sales › Orders* and that the course unlocks.
5. When everything works, repeat steps 2–3 with the **live** key (`sk_live_…`). The website notices the change of mode and creates customers, products and prices again in live mode.
6. In Stripe, also turn on: **Settings › Emails › Successful payments** (receipts) and **Refunds**; **Billing › Customer portal** (allow cancellation and invoice history); **Billing › Revenue recovery** (automatic retries and card-update emails for failed renewals).

**VAT.** Prices include VAT by default. If you sell to consumers in several EU countries you normally need to register for the EU **One-Stop-Shop (OSS)**; then activate **Stripe Tax**, add your registrations there, and switch on *Calculate VAT automatically*. Please confirm your obligations with an accountant — the website cannot decide them for you. Review the **Terms of sale** and **Refund policy** pages (templates are included) before going live.

### Prices in several currencies
Every course, webinar ticket and membership plan has a **main price**; add **Prices in other currencies** (e.g. £85 and $109 next to €99) in the same box. Choose which currencies visitors can pick under *Payment settings › Currencies visitors can choose*. Visitors see prices in their own currency — detected from their country (Cloudflare or the GeoLite database) or chosen with the currency switcher on price boxes and in the footer — and pay in that currency. Items without a price in the visitor’s currency are sold in the main currency. Stripe converts and pays out in your bank currency.

### Membership plans (Sales › Membership plans)
Create e.g. a monthly and a yearly plan: price, billing period, optional free-trial days, the benefits shown on the pricing card, and *Most popular*. Changing the price later applies to new members; existing members keep their price unless you change it in Stripe. To stop selling a plan, switch off *Available for new members* (existing members keep it).

What membership unlocks:
- every item whose **Who can see this** is set to **Paying members** (cases, articles, videos, exam questions),
- every course marked **Included in membership**,
- a free place at every webinar marked **Free for members**, plus their recordings.

### Orders (Sales › Orders)
Every course purchase, webinar ticket and membership payment, with VAT, billing country and the customer’s VAT number. **Refund** returns money through Stripe (full or partial); a full refund of a course or ticket also removes the access it bought. **Export CSV (accounting)** gives your accountant everything in one file.

### Members (Sales › Members)
Active memberships, kept in sync with Stripe. Members manage their own card, invoices and cancellation under **Account › Billing**. You can also **cancel at period end**, **cancel immediately** or **resume** from here.

## Consultation Center

Members can send a de-identified case to verified reviewers and receive a private, structured answer.
Technical details, the measured hosting limits and the **legal checklist** are in [CONSULTATIONS.md](CONSULTATIONS.md).
The service is **not for emergencies**; this notice is shown on every consultation page (edit the wording
under *Consultations › Settings › General*).

### First-time setup (super administrator)
1. **Consultations › Encryption keys › Create keys.** Choose a long passphrase and keep it in a password
   manager, then **Download recovery kit** and store it separately. Without the passphrase, case data cannot be
   recovered after a server move or backup restore — by anyone.
2. **Consultations › Services.** Check the three services (educational review, second opinion, clinical
   consultation — the last one is off). For each: description, guidance, expected response time,
   **retention period** and **what happens when a member asks for deletion** (delete after a grace period, or
   keep as a legal record). Confirm these values with your legal adviser.
3. **Consultations › Reviewers › Add reviewer.** Pick the account, enter credentials (shown with answers),
   licence number and country, the services and topics they handle, and the maximum number of open cases.
   Leave **Can answer cases** on. Use **Verified today** whenever you re-check a licence; set *Verification
   valid until* to be reminded. Switching a reviewer off keeps their past answers.
4. **System › Roles.** The group *Case consultations* holds five separate permissions (manage, assign, read
   every case, answer, audit). They are never included automatically — not even for super administrators,
   who only get *manage, assign, audit*. Give **Assign cases** to case managers; give **Read every case**
   only to people who must see clinical content.
5. **Consultations › Settings.** Who may submit, limits (open cases, cases per 30 days, files, size, types),
   manual assignment or self-claiming, follow-ups and reopening, reminders and automatic closing,
   notifications, grace period, and the consent and rights texts. Editing a consent text creates a new version;
   each case keeps the version its author accepted.
6. Set **Availability** to **Team only** and run a few test cases with your reviewers. After the legal review,
   switch it **On**.

### Everyday work
- **Consultations › Consultation cases** — tabs *Open, Not assigned, Overdue, Finished*; filters by status,
  service, topic, reviewer, date, legal hold and deleted cases. **Assign / Reassign** lists only reviewers
  verified for that kind of case, with their workload. The list shows metadata only.
- Open a case to see its history. **Show clinical content** (needs *Read every case*) reveals the text,
  correspondence and documents; every opening is written to the access log.
- **Close case, Reopen, Place legal hold, Restore, Delete permanently** (the last three need *manage*;
  permanent deletion asks you to type the reference).
- Reviewers work on the website under **Account › Review** (they confirm their password first): their cases,
  available cases (claim mode), cases waiting for the member, answered and closed cases; the structured answer
  (summary, impression, recommendations, limitations), requests for information, internal notes,
  transfer to a colleague, decline or close.
- Members find everything under **Account › Consultations**.
- **Consultations › Reports** — submitted, open, unassigned and overdue cases, median first reply, replies on
  time, breakdown by status, service and topic, cases per month and reviewer workload (no case content).

### Deletion and legal hold
A member can delete a finished case. Depending on the service it is either removed (restorable for the grace
period, then destroyed) or — for legal records — kept until its retention period ends, with the request
recorded. A **legal hold** blocks every deletion until you lift it. Expired cases are destroyed automatically by
the cron job; only anonymous statistics remain. Older backups still contain deleted cases: keep few backups.

### After a server move or backup restore
The page *Consultations › Encryption keys* shows **Locked** and members see "temporarily unavailable".
Choose **Restore keys** and enter the passphrase (or **Import recovery kit**). Nothing else is needed.
Rotate the key once a year or when someone with server access leaves (**Rotate key**, then download the new kit).

## Insights
- **Analytics** — page views, visits, sources, devices, countries, most visited pages, popular cases (with reveal and correct-answer rates), video engagement, on-site searches (including searches with no results — great ideas for new content) and subscriber growth. Export to CSV.
- **Google** — GA4 and Search Console figures once connected.

## SEO
SEO settings (title template, verification codes, robots), **Redirects**, the **404 monitor** (turn broken links into redirects in one click) and the **Search dictionary** (abbreviations such as CSR ⇄ central serous chorioretinopathy used by site search).

## System
Site settings, email, analytics, roles, **Activity log** (who changed what; openings of consultation cases are visible only with the *audit* permission), **Backups** (anyone with *Create, download and delete backups* can create and delete them; downloading is limited to super administrators because an archive contains the application key and password hashes) and **Health & maintenance** (requirements, cron status, caches, search index, maintenance mode, removing sample content).
