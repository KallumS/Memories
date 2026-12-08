# 2026-09-29 — building the Family Memories plugin

A backup of the chat that created this project, saved on 2026-12-08 at the
owner's request before the chat was cleared. The owner's messages are quoted
word for word. Claude's replies and the work done are summarised, with the
final reply kept close to how it was given.

The code from this chat was merged in pull request #1 (commit `95619e3`).
Two later changes came from other sessions: the licence moved to GNU GPL v3
(`5973ebb`), and the wording was updated to follow Apple's writing guidelines
(version 1.0.1, see [2026-10-14-apple-writing.md](2026-10-14-apple-writing.md)).

---

## The request

> My Dad has stage 4 cancer and unfortunately doesn't have long left. Due to
> this, I want to create a website which acts as an archive or repository of
> memories that people share - people will upload a memory or story they have
> featuring the person, perhaps with an image accompanying, then I will review
> it to approve or delete it, if approved it will be added to the site. I
> envision it being similar to Wikipedia but for stories and memories about
> people in my family. I'm planning to use WordPress as the host.

The owner's standing preference: they are not technical when it comes to
code, so explanations should be in plain English.

## What was built

The repository was empty apart from the licence. Claude built a WordPress
plugin, `family-memories/`, plus a plain-English setup guide (`README.md`), a
ready-to-upload `family-memories.zip`, and `build-zip.sh` to rebuild it.

- **"Share a memory" form** (`[memory_form]`): name, how they know the person,
  optional email (private, never shown), who the memory is about (tick-boxes),
  title, story, when, where, and up to 5 photos. A person can be pre-ticked
  with `[memory_form person="dad"]` or a `?about=dad` link.
- **Every submission is saved as "Pending"**, so nothing appears on the site
  until it is approved.
- **Memory wall** (`[memory_wall]`): cards with photo, title, excerpt and
  who shared it. Newest first, with search, a person filter and pagination.
- **Single memory pages**: the story, when and where, extra photos as a
  gallery, "Shared by …", links to the people it's about, and a "share your
  own" button.
- **Person pages** (`/person/name/`), the "Wikipedia" part: portrait, short
  biography, number of memories, a "Share a memory of …" button, and every
  memory about them.
- **Family directory** (`[family_members]`): everyone with their portrait.
- **Review tools in the dashboard**: a red counter on the Memories menu, a
  "Waiting for review" list showing the photo, the start of the story and the
  sender, one-click "Approve & publish", bulk approve, a reminder on the
  Dashboard, and the sender's details on each memory's edit screen.
- **Emails**: to the owner when a memory arrives (story included, Reply-To
  set to the sender). A thank-you with a link goes to the sender when it's
  approved; this can be switched off.
- **Settings** (Memories → Settings): notification address, thank-you email
  on or off, the thank-you message.
- **Spam protection** without a CAPTCHA: a hidden "honeypot" field, a minimum
  of 3 seconds to fill in the form, and at most 10 submissions per hour from
  one address. Bots are quietly shown the thank-you page.
- **Tidying up**: when a memory is deleted for good, the photos sent with it
  are deleted too. Uninstalling the plugin never deletes memories.

## Decisions and why

- **A plugin, not a theme**, so it works with whatever WordPress theme the
  owner picks, including block themes like Twenty Twenty-Four.
- **WordPress's own "Pending" status** is the approval queue, so it works
  with WordPress's own lists, Trash and permissions.
- **No security token (nonce) on the public form.** Visitors aren't logged
  in, and hosting companies often cache pages, which would make tokens expire
  and turn away real family members. A forged submission could only ever
  create a pending memory, so the honeypot, timer and hourly limit are used
  instead.
- **No automatic `/memories/` archive.** This leaves the owner free to make a
  page called "Memories" holding `[memory_wall]`. Memories live at `/memory/…`
  and people at `/person/…`.
- **People are a "hierarchical" taxonomy** only so that the edit screen shows
  tick-boxes rather than a tag box.

## Problems found in testing, and fixed

Claude ran a real WordPress site in the container (an older 6.7 build with
SQLite, as wordpress.org was blocked) and drove it with a browser. The tests
covered sending, spam rejection, error messages, approval, bulk approval,
emails (written to a log file), search, person pages, the directory, saving a
portrait, deleting photos, and phone-width layout. Four problems turned up:

1. **Approved memories had no web address** (their link went to `/memory/`).
   `wp_publish_post()` doesn't create a slug, so approval now uses
   `wp_update_post()`. That also dates the memory to when it was approved.
2. **The person page header didn't appear** in Twenty Twenty-Four, whose
   archive template has no description block. The header is now added after
   the page title in block themes, and replaces the description in classic
   themes.
3. **"Sep 29, 2026 — by" showed no name**, because form submissions have no
   WordPress user as author. The theme's author line now shows the sender.
4. **Smaller fixes**: the search label was showing on screen (it is now for
   screen readers only), the person header was lined up with the title, and
   "Be the first to share one" no longer shows after an empty search.

The admin screens in the test copy had no styling, because that WordPress
build leaves out its own style files. That was not a plugin problem.

## Claude's final reply (summarised)

> I'm very sorry about your Dad. I've built the memory website for you as an
> add-on (a "plugin") that you install on your WordPress site …
>
> **Your next steps:**
> 1. Check your WordPress plan allows plugins. On WordPress.com that means
>    the Business plan or higher. Any regular WordPress hosting company
>    allows them.
> 2. Download `family-memories.zip` from your GitHub project. Don't unzip it.
> 3. Upload and activate it under Plugins → Add New Plugin → Upload Plugin.
> 4. Add your Dad under Memories → People, with a photo and a few lines
>    about him.
> 5. Create three pages (Share a Memory, Memories, Family) and paste in the
>    short code shown in the guide for each one.
> 6. Send in a test memory yourself and approve it, so you can see how it
>    looks before sharing the link.
>
> Two tips: to keep the site private, tick "Discourage search engines" under
> Settings → Reading. If the notification emails don't arrive, check your
> spam folder first, then try the free WP Mail SMTP plugin.

Screenshots of the form, a memory page and Dad's person page were sent in the
chat. They were not saved to the repository.

## 2026-12-08 — backing up this chat

> Please backup the chat to the repo and update all the docs as I'm about to
> clear the chat

The owner then sent "Try again". Claude added this file and
[`docs/technical-notes.md`](../technical-notes.md) (how the plugin works, for
whoever works on it next). The README gained a licence section and links to
these notes. The plugin code and zip did not change, and the zip was checked
and still matches the code.

## Ideas not done yet

None of these were asked for. They are listed in case they're useful later.

- Comments or "I remember this too" replies on memories.
- Letting people send a short video or voice recording.
- A printable or downloadable "book" of all the memories.
- Making the whole site visible only to family (with a login or password).
