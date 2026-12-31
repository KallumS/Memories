# Technical notes

How the Family Memories plugin works, for whoever changes it next. The
owner-facing guide is the [README](../README.md). The history of each change
is in [`docs/sessions/`](sessions/).

## Files

| File | What it does |
|---|---|
| `family-memories/family-memories.php` | Plugin header, version constant, loads the files below. Flushes rewrite rules on activation and deactivation. No uninstall routine, on purpose: memories are never deleted. |
| `includes/content-types.php` | Registers the `family_memory` post type and the `family_member` taxonomy. Adds featured-image support. Holds the meta field list and `fmem_get_meta()`. |
| `includes/submission.php` | The `[memory_form]` shortcode, and the handler that saves a submission (runs on `template_redirect`). Photo checks and upload. |
| `includes/display.php` | The `[memory_wall]` shortcode, extra details added to single memory pages, the memory card, and the sender shown as the "author". |
| `includes/people.php` | Portrait field on the People screens, the person page header, and the `[family_members]` directory. |
| `includes/photo-place.php` | Takes the place (GPS) out of each photo's own bytes before WordPress has it: JPEG, PNG and WebP. Keeps which way up it goes and when it was taken; the picture isn't made again. A file it can't follow is left alone. |
| `includes/admin.php` | Pending counter, "Waiting for review" menu, list columns, one-click and bulk approval, the "Who shared this memory" box, and photo cleanup on permanent delete. |
| `includes/emails.php` | Email to the owner on a new memory, and the thank-you to the sender on approval. |
| `includes/settings.php` | Memories → Settings (stored in the `fmem_settings` option). |
| `assets/css/memories.css` | Front-end styles. The accent colour is `--fmem-accent`. |
| `assets/js/admin-portrait.js` | The media-library picker for portraits. |

## How content is stored

- **A memory** is a `family_memory` post. Its title and story are the post
  title and content (plain text, all HTML stripped). Its public address is
  `/memory/slug/`. There is no archive page (`has_archive` is false), so a
  page called "Memories" holding `[memory_wall]` can use `/memories/`.
- **Post meta** (the leading underscore keeps it out of the REST API and
  custom-fields box):
  - `_fmem_contributor_name`, `_fmem_contributor_email` (private),
    `_fmem_relationship`, `_fmem_when`, `_fmem_where`
  - `_fmem_photo_ids`: array of attachment IDs. The first is also the
    featured image.
  - `_fmem_contributor_told`: set once the thank-you email has gone, so it
    is never sent twice.
- **Attachments** uploaded through the form get `_fmem_submitted_photo` = 1.
  Only these are deleted when their memory is deleted for good
  (`before_delete_post`), so photos the owner picked from the library are safe.
- **A person** is a `family_member` term: name, description (the biography),
  and term meta `fmem_portrait_id`. The address is `/person/slug/`. The
  taxonomy is hierarchical only so that the edit screen shows tick-boxes.
- **Transients**: `fmem_form_page_id` caches which page holds `[memory_form]`
  (cleared whenever a page is saved). `fmem_rate_<md5 of IP>` counts
  submissions for an hour.

## A submission, step by step

1. The form posts to its own page with `?fmem_post=1` added. If the upload
   is larger than `post_max_size`, PHP throws away the whole POST. The
   `?fmem_post=1` lets the handler spot this and explain it.
2. Spam checks: the hidden `fmem_website` field must be empty and at least
   `FMEM_MIN_SECONDS_TO_FILL` (3) seconds must have passed since `fmem_ts`.
   If either fails, the visitor is redirected to the thank-you message and
   nothing is saved. There is deliberately no nonce (see "Decisions" below).
3. Validation: name, title and story are required; the story can be up to
   `FMEM_MAX_STORY_LENGTH` (20,000) characters; the email is optional but must
   be valid if given. Photos: at most `FMEM_MAX_PHOTOS` (5), each under
   `wp_max_upload_size()`, and each must really be a JPG, PNG, GIF or WebP
   (checked with `wp_check_filetype_and_ext`). The limit is
   `FMEM_MAX_SUBMISSIONS_HR` (60, as a whole house shares one address) per IP address per hour. If anything fails,
   the form is shown again with the errors and the typed text kept.
4. A `pending` post is created (data is passed through `wp_slash()`, because
   `wp_insert_post` unslashes). Then meta and terms are saved, and photos are
   uploaded with `media_handle_upload` restricted to those image types.
5. `do_action( 'fmem_memory_submitted', $post_id )` sends the owner's email.
6. Redirect to `?memory_shared=1#memory-form`, which shows the thank-you.

## Approval

`fmem_approve_memory()` uses `wp_update_post()` with status `publish`, not
`wp_publish_post()`. `wp_publish_post()` doesn't create a slug, so the
memory's link would be broken. `wp_update_post()` also dates the memory to
when it was approved. Approving through the normal editor works too. The
thank-you email hangs off `transition_post_status`, so it fires whichever
way a memory is published.

## Fitting in with themes

- **Single memories** get their extra details from a `the_content` filter
  (main query, in the loop only).
- **Person page header**: block themes don't reliably include a
  term-description block (Twenty Twenty-Four's archive template doesn't).
  So in block themes the header is appended after the first
  `core/query-title` block (taking its `align`), and any `core/term-description`
  output is removed to avoid repeating it. Classic themes get it through
  `get_the_archive_description`. The "Person:" title prefix is removed.
- **Author line**: memories from the form have no WordPress user as their
  author, so `the_author` and `render_block_core/post-author-name` show the
  sender's name instead.
- Styles load only on memory and person pages, or when a shortcode runs.

## Decisions

- **No nonce on the public form.** Visitors aren't logged in, and page
  caching on hosting would serve expired nonces and turn real people away.
  A forged request can only create a pending memory that the owner must
  approve, so it gains nothing.
- **Bots get a fake success**, so they learn nothing.
- **Trash, not instant delete.** The owner can change their mind for 30 days.
- **Internal names never change** (`family_memory`, `family_member`, `fmem_*`
  keys, shortcode names), because they are stored in the database or typed
  into pages.

## Wording

The plugin's visible text follows Apple's writing guidelines (see
[`sessions/2026-10-14-apple-writing.md`](sessions/2026-10-14-apple-writing.md)):

- Buttons, menus, headings, column headings and email subjects use
  title-style capitals.
- Messages, labels and help text use sentence case.
- Errors say what happened and what to do, without "sorry" or "please".
- Quotes and apostrophes are curly.
- Every string uses the `family-memories` text domain.

## Releasing a change

1. Edit the files in `family-memories/`.
2. Bump the version in both places in `family-memories.php` (the header and
   `FMEM_VERSION`). This makes WordPress offer the new zip as an update and
   refreshes the cached CSS and JS.
3. Run `php -l` on any PHP you changed.
4. Run `./build-zip.sh` and commit the rebuilt `family-memories.zip`. The
   README tells the owner to download this file.
5. If labels the README quotes have changed, update the README.
6. Add a short note in `docs/sessions/`.

## Testing

`php tests/run.php` tests sending a memory in, with the few WordPress
functions it uses stood in for: what's in a kept photo, photos that can't be
kept, and the limit an hour. GitHub runs it for every pull request
(`.github/workflows/check.yml`), with a check that `family-memories.zip` is the
plugin as it is in the folder.

The rest was tested by hand. wordpress.org is blocked from the cloud
container, so on 2026-09-29 the plugin was tested like this:

- WordPress came from the npm package `@wp-playground/wordpress-builds` (its
  `wp-nightly.zip`, a 6.7 build with WordPress's own CSS and JS removed).
- The database was the SQLite plugin bundled in `@wp-playground/cli`.
- The site ran on PHP's built-in server, and a small mu-plugin wrote emails
  to a log file instead of sending them.
- Playwright drove the browser, using the pre-installed Chromium at
  `/opt/pw-browsers/chromium`.

Because that build has no core JS, the block editor and the media picker
can't be clicked through. Test those on a real WordPress site.

## Licence

GNU GPL v3 or later (see `LICENSE`), the same family of licence as WordPress.
