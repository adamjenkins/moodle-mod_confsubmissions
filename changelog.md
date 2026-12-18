# Changelog

## [0.1.11] - 2026-12-18

### Fixed

- A group override did nothing for members of a group whose **Group membership visibility** is *Membership is hidden*:
  they still saw the activity's own dates (activity header, view page, course page) and could not start a submission
  after the activity closed (reported by the owner from production, 2026-12-18). Moodle hides such a membership from the
  member when they are the one viewing, and `overrides::effective_dates()` asked for the user's groups that way. It
  now asks for all their groups (`groups_get_user_groups(..., true)`).
  Test: `overrides_test::test_group_override_applies_when_membership_is_hidden`.

## [0.1.10] - 2026-12-16

### Added

- User and group overrides of the call's opening and closing dates, as in the quiz (owner, 2026-12-13). The
  activity's **Overrides** page (secondary navigation) lists **User overrides** and **Group overrides**, with
  **Add user override** and **Add group override**; each override can be edited, duplicated or deleted. A user
  override wins over group overrides; a user in several groups with overrides gets the earliest opening and the
  latest closing date of those groups, and a closing date of 0 (none) wins. Each user sees and is held to their own
  dates (activity header, course page dates, the view page, new submissions and edits). New table
  `confsubmissions_override`; new capability `mod/confsubmissions:manageoverrides` (*Manage user and group overrides
  of the call's dates*, editing teacher and manager); six events (user/group override created, updated, deleted).
  Overrides are backed up and restored as the quiz does (user overrides only with user data, group overrides only
  with groups), cleared by the course reset option *Delete all user and group overrides*, and covered by the privacy
  provider (user overrides). In a separate-groups activity, an organiser without *Access all groups* lists, adds,
  edits, duplicates and deletes only the overrides of groups they belong to and of those groups' members; an
  override id sent for any other group or user is refused (the release pre-flight found that delete and duplicate
  did not check this; fixed before release, `overrides_test::test_separate_groups_limit_delete`).
- Calendar events for the opening and closing dates, with one event per user override and per group override
  (`{$a} opens` / `{$a} closes`).
- Upgrade step 2026121301 runs `confsubmissions_refresh_events()`, so activities made before this version get their
  calendar events.
- When "Display description on course page" is on, the course page shows each viewer's own close date (with their
  overrides) above and below the description, with the activity header's *Closes:* / *Closed:* wording
  (`confsubmissions_cm_info_view()`). Nothing is added when the description is hidden or there is no close date; a
  blank description gets the date once (owner, 2026-12-13).
- `.github/workflows/moodle-release.yml`: pushing a `v*` tag publishes the release to the Moodle Plugins directory
  (owner, 2026-12-16, after the plugin was approved there).

### Fixed

- The view page's track and status filter form still used Bootstrap 4's `form-inline`, which Moodle 5 keeps only in
  its deprecated compatibility layer (missed by 0.1.9's Bootstrap 5 change; found by the 0.1.10 pre-flight's Behat
  run with `--scss-deprecations`). It now uses `d-flex flex-wrap align-items-center`.
- Notification emails whose template body is HTML were sent with their tags escaped, so readers saw `<p>` and
  `<div>` as text (owner, 2026-12-13). HTML bodies are now sent as HTML, with the placeholder values escaped once;
  Moodle auto-format and Markdown bodies are rendered through `format_text()`; plain-text bodies stay escaped with
  their line breaks kept.
- Abstracts and long-text answers on the submission page were shown as one block with line breaks, not as
  paragraphs, so the accessibility tools' paragraph line-width limit had no effect (owner, 2026-12-13). A blank line
  now starts a new `<p>` (`local\text::paragraphs()`); the text is still escaped exactly once.
- The override backup test loaded the plugin's backup steps before Moodle's backup step classes, so a run of the
  whole test suite (as CI runs it) stopped with "Class backup_activity_structure_step not found" before any test ran.

## [0.1.9] - 2026-12-06

### Changed

- Every table sorts by its data columns with a click on the header, both ways (owner, 2026-12-05): All submissions
  (title, primary speaker, track, presentation type, status, submitted; the track and status filters are kept), My
  submissions, the two overview tables (the total row stays last), tracks, submission types, optional fields and the
  course's activity index. Action columns do not sort. The sort is kept in the session, the core way
  (`\core_table\flexible_table`, through the new `local\sortable_table` and `local\tables`).
- The plugin and activity names are in sentence case, "Conference submissions" (owner, 2026-12-06):
  `pluginname`, `modulename`, `modulenameplural` and the strings that name the activity, the README files,
  `composer.json`, `.camp/listing.yml` and two code comments.
- Bootstrap 5 class names in place of the Bootstrap 4 ones that Moodle 5 keeps only in its deprecated
  compatibility layer: `visually-hidden` for the action column headers, `me-1`/`me-3` on the view page's filter
  form, `bg-secondary text-dark` on the primary-speaker badge.

### Added

- Test generators for tracks and submissions (PHPUnit and Behat), a PHPUnit sort test per table
  (`tests/local/tables_test.php`) and a Behat scenario sorting All submissions by a click on Track.
- A test that stored names reach every new table cell escaped, and that a tampered sort request (an unknown or
  action column, punctuation in the column name, an odd direction, another table's parameter) changes nothing
  (2026-12-06 preflight 5a).

## [0.1.8] - 2026-12-05

### Changed

- Once a decision is recorded (accepted or rejected), the submitter can no longer edit the
  submission: `api::can_edit_submission()` refuses the owner path, edit.php says why, and the
  "My submissions" table and the submission page show a short line explaining it. Holders of
  `mod/confsubmissions:editany` still can.
- The view page's withdraw, unwithdraw and delete rules moved into `api::can_withdraw_submission()`,
  `api::can_unwithdraw_submission()` and `api::can_delete_submission()`, with tests of the denied
  cases.
- The speaker-order module loads its labels with `core/str` instead of receiving translated
  strings through `js_call_amd()`.
- The four `PARAM_RAW*` declarations carry a comment giving the reason.
- Lint: an unused eslint-disable directive removed, the autocomplete transport's callback
  documented, and a track-pill colour shortened (`#36c`); `amd/build` rebuilt with the 5.2
  toolchain.

### Fixed

- Server-side 255-character checks for the submission title, manual speaker names and emails,
  track, field and submission type names, and notification subjects (before: a DML error page).
- Menu-field option texts and user names in the submission form's select and autocomplete lists
  are escaped (core prints option text unescaped).
- Restore cleans track, type and field names, field options, titles, abstracts and notification
  subjects; makes `enabled`, `restricted` and `required` 0/1; skips notification templates of an
  unknown type and corrects an unknown body format; limits speaker roles to `primary` and
  `co-presenter`; drops an invalid speaker email; and skips a submission whose user has no
  mapping (and its speakers, answers and date preferences) instead of storing user id 0.
- "Submission made" notifications skip a speaker who has blocked the submitter.
- Course reset with "Delete all submissions" deletes the user rows of
  `confsubmissions_typeaccess`; the group rows stay.
- The privacy provider links the `core_message` subsystem.

### Added

- `tests/behat/view_page.feature`: the teacher sees all submissions and the management links;
  the student sees their own submissions and not the rest. CI's Behat step had no feature to run.

## [0.1.7] - 2026-12-05

### Added

- The organiser's "All submissions" table has a Presentation type column after Track, unless the
  activity has no presentation types and no listed submission has one.
- Submission types can be switched off and on (an icon in the list, and a setting). A disabled type
  cannot be chosen for a new submission; existing submissions keep it.
- A submission type can be restricted to chosen course users and groups. With no type open to a
  user, the page says so instead of offering a new submission. An organiser editing someone else's
  submission can still choose any type.
- A submission type can require a minimum number of speakers (e.g. 3 for a roundtable): the form
  refuses a submission naming fewer different people, and shows the minimum beside the type.
- Backup and restore carry the new type settings and the `confsubmissions_typeaccess` rows (user
  rows only with user data); the privacy provider declares that table and exports, deletes and
  lists the users a type is restricted to.

## [0.1.6] - 2026-11-23

### Added

- "All submissions" (organisers with `mod/confsubmissions:viewall`) opens with an overview: the
  total number of submissions, then tables by track and by presentation type, each split by
  status with a total row (`\mod_confsubmissions\local\overview`). Every configured track and
  type is listed, even at zero; submissions with none (or a deleted one) are counted under
  "No track" / "No presentation type". The overview counts the whole call, not the filtered list.
- The submission page shows the presentation type, when the activity has presentation types.

### Changed

- A long activity description is folded to its first 10 lines with a "Show all" / "Show less"
  toggle on the activity page, the submission form and the submission page
  (`amd/src/intro_collapse.js`; shown in full without JavaScript). The management pages
  (tracks, presentation types, fields, notifications, disabled dates) no longer show the
  description at all.

## [0.1.5] - 2026-11-23

### Fixed

- The character limit counted every character, so an English title or abstract was held to a
  limit meant for Japanese. It now counts full-width (Zenkaku) characters only: kanji, kana and
  full-width punctuation, letters, digits and spaces (`\mod_confsubmissions\local\limits::ZENKAKU`,
  Unicode East Asian Width W/F). The word limit now counts words of half-width text (English,
  romaji) only: full-width characters act as separators and a token counts only if it has a
  letter or digit. The live counter (`amd/src/limitcounter.js`) counts the same way. The settings
  are now labelled "full-width character limit" with help text saying what each limit counts, and
  the counter's unit reads "full-width characters".

## [0.1.4] - 2026-11-10

### Changed

- `mod/confsubmissions:editany` now carries `RISK_PERSONAL` as well as `RISK_DATALOSS`: editing
  another user's submission shows its speakers' email addresses and field answers.
- The privacy provider declares `statusbeforewithdraw` in the `confsubmissions_submission`
  metadata (new string `privacy:metadata:confsubmissions_submission:statusbeforewithdraw`), and
  the export of each owned submission adds `statusbeforewithdraw`, `track` (the track name) and
  `submissiontype` (the submission type name).
- The backup now includes `statusbeforewithdraw` on each submission; a backup made by an older
  version restores it as null, which Unwithdraw treats as `submitted`.

### Fixed

- Course reset with a start-date shift and restore with a date offset now move the disabled
  preferred days (the `disableddates` JSON) and each submission's preferred days
  (`confsubmissions_datepref.prefdate`) with the conference dates. The new `api::shift_day()`
  rounds the offset to whole days and returns the local midnight of the day it lands on, so a
  shift across a DST change does not land on 23:00 of the previous day; the new
  `api::shift_disabled_dates()` applies it to every entry, keeping its reason. Previously restore
  left the disabled days unshifted and moved preferred days by raw seconds, and reset moved
  neither.
- Withdrawing an already-withdrawn submission is refused in `view.php` (new string
  `error:alreadywithdrawn`), and `api::set_status()` returns without changes for a repeat
  withdraw, so `statusbeforewithdraw` is not overwritten with `withdrawn` and the organisers are
  not notified again.

### Security

- The speaker search (`search_course_users` external function) lists only active enrolments, and
  a caller who cannot view the participant list (`moodle/course:viewparticipants` or
  `moodle/course:enrolreview` in the course, `moodle/site:viewparticipants` for a front-page
  instance) is only offered themselves. Previously a front-page instance, where every account
  counts as enrolled, let a submitter search all site users. The new
  `api::can_list_participants()` and `api::can_attach_speaker()` hold the rule, and
  `submission_form::validation()` applies it to each account-linked speaker, keeping speakers
  already on the submission being edited.
- Organiser-disabled preferred days are rejected by `submission_form::validation()` (new string
  `error:preferreddatedisabled`) and dropped in `edit.php` before saving, unless the form shows
  all days; previously only the disabled checkbox in the browser prevented them.
- Restore validates values from the backup file: a track colour that is not a 6-digit hex colour
  and an icon not in `confsubmissions_track_icon_keys()` become null, a field type not in
  `confsubmissions_field_types()` becomes `text`, a submission status not in
  `api::VALID_STATUSES` becomes `submitted`, `statusbeforewithdraw` is kept only on a withdrawn
  submission with a valid non-withdrawn value, and a submission type duration is at least 1
  minute.
- `tracks.php` re-checks the stored colour with the new `api::is_valid_colour()` before writing
  it into the swatch's inline style.

New and extended PHPUnit tests cover the new API helpers, restore, the speaker search, the
submission form validation, course reset and the privacy provider.

## [0.1.3] - 2026-10-21

### Added

- The submissions open and close dates are shown on the course page and in the activity header,
  as the quiz does (`\mod_confsubmissions\dates`, fed by the new
  `confsubmissions_get_coursemodule_info()`).
- The activity page shows the close date in large type above and below the description.
- The camp listing now has screenshots with captions and links to the user manuals and the issue
  tracker.

### Changed

- `mod/confsubmissions:submit` and `mod/confsubmissions:viewown` are now allowed for the
  authenticated user archetype as well as student, so any logged-in user can submit; guests
  still cannot, as core refuses write capabilities to the guest account. The upgrade step
  (2026102300) grants both to existing authenticated-user roles that have no system-level setting
  for them yet.
- Colours follow the Moodle Design System tokens, falling back to the Bootstrap variables and then
  the previous colours, so its styles follow Moodle 5.3's dark colour mode while Moodle 5.2 looks
  unchanged.

### Fixed

- The Title word counter sits under the field, like the abstract counter, instead of pressed
  against the input.
- Pages no longer repeat the activity name under Moodle's own page header; page headings follow
  the activity header's heading level.

## [0.1.2] - 2026-10-04

### Changed

- Maturity raised from `MATURITY_ALPHA` to `MATURITY_BETA`.
- The Japanese language pack (lang/ja) is no longer included: releases ship the English strings
  only, as the Moodle Plugins directory expects. Japanese is provided through Moodle's language
  packs.
- CI: the non-blocking moodle.git `main` jobs become blocking `MOODLE_503_STABLE` jobs now that
  Moodle 5.3 is released (PHP 8.3-8.4, PostgreSQL 17, MariaDB 11.4).

## v0.1.1

First tagged release: the in-development 0.1.0 was never tagged, so every
entry in this section ships together.

- Composer: `composer.json` now requires `moodle/composer-installer` `^1.0`
  (was `*`). The `moodle/moodle` constraint stays `^5.2`.
- Release infrastructure: releases are published to the camp registry by a new
  tag-triggered workflow (replacing the retired moodle.org Plugins directory
  workflow), and `.gitattributes` keeps `.github`, `.camp` and other dev files
  out of the distribution ZIP.
- Declare Moodle 5.3 support (`$plugin->supported = [502, 503]`).
- Speaker-row border (`styles.css`) now uses the theme's `--bs-border-color`
  (falling back to the previous `#dee2e6`), so it follows Boost's dark colour mode.

- Three user-reported fixes (2026-07-10):
  - **Speaker fullname resolution consolidated.** Added
    `api::get_speaker_display_names()`, a single bulk resolver used by every
    downstream consumer that renders a joined speaker-name string
    (`mod_confprogram\field_formatter`, `mod_confscheduler\grid_data`) instead
    of each independently re-implementing "resolve userid -> fullname(),
    fall back to the manually-entered name, never show the raw id" — that
    logic was duplicated 6+ times across the plugin suite, which is exactly
    the shape of bug that regresses silently.
  - **Unwithdraw now restores the submission's actual previous status**
    (`submitted`/`accepted`/`rejected`) instead of always resetting to
    `submitted`. A new nullable `statusbeforewithdraw` column on
    `confsubmissions_submission` is captured by `api::set_status()` whenever
    a row transitions to `withdrawn`, and read back (falling back to
    `submitted` for pre-upgrade rows) by view.php's Unwithdraw handler.
  - **Fixed: multilang filter markup in a disabled-date reason rendered as
    literal escaped tags instead of being filtered.** `submission_form.php`
    switched from `s()` to `format_string()` for the reason shown next to a
    disabled preferred-date checkbox — preserves the same XSS-safe escaping
    while additionally running filters (including multilang). Track names,
    submission type names, and custom field names were already multilang-safe
    end to end and needed no change.

- Notifications default + independent title/abstract limits (2026-07-09,
  user-requested):
  - **`notificationsenabled` now defaults to off** for newly created
    instances (existing instances are untouched by the upgrade step). This
    plugin's notifications remain immediate/synchronous — no pending queue
    or dedup logic was added here, since its events (submission created,
    submission withdrawn) are one-off, not deferred.
  - **Title/abstract limits are now an independent word count and character
    count per field**, instead of one limit value plus a chars-or-words
    type selector. `titlelimit`/`titlelimittype`/`abstractlimit`/
    `abstractlimittype` are replaced with `titlemaxwords`, `titlemaxchars`,
    `abstractmaxwords`, `abstractmaxchars` — each independently optional (0
    = unlimited), so e.g. a title can have both a 15-word cap and a 200-
    character cap enforced at once (useful for mixed English/Zenkaku
    Japanese content). Upgrade step `2026070902` backfills each instance's
    existing single limit into its matching new column (chars into
    `*maxchars`, words into `*maxwords`), leaving the other side
    unlimited, then drops the old columns. The live JS counter
    (`limitcounter.js`) shows whichever of the two limits are configured
    at once (e.g. "3 / 5 words · 120 / 100 characters") and highlights
    whichever is exceeded; server-side validation
    (`submission_form.php::validation()`) checks both independently and
    reports a combined message when more than one is violated.
- Review fixes (2026-07-09, from the four-plugin FABLE.md review — see the
  coordination repo). All are behaviour fixes; none change any `api.php` method
  signature (only additive bulk methods are new):
  - **`confsubmissions_delete_instance()` and `api::delete_submission()` no longer
    leak `confsubmissions_datepref` rows** — a submitter's preferred-day rows
    previously survived activity deletion and per-submission hard delete as
    unreachable orphans. New `test_delete_instance_removes_all_child_rows()`
    covers every child table.
  - **`db/upgrade.php` step `2026070206` is now portable SQL** — it used a
    MySQL-only `UPDATE ... JOIN`, which would have died mid-upgrade on
    PostgreSQL (a DB family CI claims to support; fresh installs never run
    upgrade steps, so CI could not catch it). Rewritten as a recordset loop.
  - **`edit.php`/`dates.php` process their forms before any output** — both
    echoed the page header before `is_cancelled()`/`get_data()`, so their
    redirects could degrade to the meta-refresh interstitial and drop the
    success notification onto the wrong page. A POST against a closed call is
    still never processed (the guard now runs before the form is built).
  - **`view.php`'s "All submissions" list no longer runs 2 queries per row** —
    primary speakers and their user records are fetched in two bulk queries.
  - **`search_course_users` searches in SQL** — it previously hydrated every
    enrolled user's full record (including password hash) per autocomplete
    keystroke and filtered in PHP; now `get_enrolled_sql()` + `sql_like()` on
    the full name, selecting only id + name fields, capped at 20 rows.
  - **Withdrawal notifications target a capability, not a role shortname** —
    recipients are now holders of `mod/confsubmissions:editany` (same default
    roles as before), replacing a `MUST_EXIST` lookup of the `editingteacher`
    shortname that fatally broke a submitter's own Withdraw click on any site
    that renamed that role. Notification subjects also no longer contain
    HTML entities for names like "D'Arcy" (raw vs HTML-escaped placeholder
    contexts, escaped exactly once per output format).
  - **Optional-field labels no longer double-escape** in the submission detail
    modal ("R&D" rendered as "R&amp;D") — same `escape => false` pattern the
    template's `title` already used.
  - **A field's type can no longer change once answers exist**
    (`api::update_field()` guard + friendly `field_form` validation + new
    `error:fieldtypechangehasvalues` string) — re-typing a field silently
    reinterpreted stored answers (e.g. text rendered through `userdate()`).
  - **`submission.php`'s Edit link now follows `api::can_edit_submission()`** —
    editany holders get the link the list view already offered; an owner whose
    `submit` capability was revoked no longer sees a link `edit.php` rejects.
  - **Pre-2026070800 backups restore their disabled days correctly** — the
    restore step now converts the old comma-separated `disableddates` format to
    the JSON shape (it previously parsed silently as "no disabled dates").
  - **New additive bulk read API** for downstream plugins:
    `api::get_submissions()`, `get_speakers_for_submissions()`,
    `get_optional_field_values_for_submissions()`,
    `get_date_preferences_for_submissions()` — one query each, used by
    `mod_confprogram`/`mod_confscheduler` to fix their per-row query patterns.
  - Accessibility: the per-day checkbox/reason controls on `dates.php` now carry
    aria-labels naming the day; the action columns in both `view.php` tables
    have visually-hidden "Actions" headers; unescaped `fullname()` sinks in
    `view.php`/`edit.php` now escape; capability description strings for
    `managetracks`/`manageform` now describe everything they actually gate.
- User request (2026-07-09): "Manage disabled preferred days" (`dates.php`) can now
  record a short optional reason alongside each disabled day, shown in parentheses
  next to the greyed-out checkbox on the New/edit submission pages (e.g. "18 August
  2026 (Venue unavailable)"). `confsubmissions.disableddates`' stored format changed
  from a plain comma-separated timestamp list to a JSON array of `{date, reason}`
  objects (`db/upgrade.php`'s `2026070800` step migrates any existing data
  one-time); `api::get_disabled_dates()` keeps its existing `int[]` contract
  unchanged, and a new `api::get_disabled_date_reasons()` returns just the days
  that actually have a non-empty reason. The reason is escaped with `s()` before
  going into the form element's label, since (unlike most content in this project)
  a moodleform label is rendered as trusted HTML -- an unescaped reason would be a
  stored XSS reachable by anyone holding `mod/confsubmissions:manageform`.
- Bug fix (2026-07-08): the "All submissions" track filter on `view.php` broke
  after its first real use -- selecting a specific track and then switching
  back to "All tracks" silently returned zero rows instead of clearing the
  filter. Root cause: `$filtertrack` was read via
  `optional_param('trackid', '', PARAM_INT)`, but `optional_param()` only
  returns the given default untouched when the parameter is absent from the
  request entirely; once the GET filter form is submitted, "All tracks"'
  own empty-string option value *is* present in the querystring, so
  `PARAM_INT` cleaning runs on it and `(int) ''` is `0`, not `''` --
  `$filtertrack !== ''` then evaluated `0 !== ''` as true and wrongly added
  `trackid = 0` to the filter (a value no real submission ever has, since
  `trackid` is an auto-increment id or null). Fixed by using `0`, not `''`,
  as the "no filter" sentinel throughout (matching this project's existing
  "0 = unset" convention for `PARAM_INT` select fields, e.g.
  `mod_confcheckin`'s `confprogramcmid`/`paymentaccountid`): the default,
  the "All tracks" option's value, and the filter-applied check all changed
  together. The status filter (`PARAM_ALPHA`) was not affected -- cleaning
  `''` through `PARAM_ALPHA` stays `''`.
- User request (2026-07-07): "Editing teachers should also be able to edit
  any submission (especially the selected track) from the list view."
  Added a new `mod/confsubmissions:editany` capability (granted to
  `editingteacher` and `manager`, deliberately not plain `teacher` --
  distinct from the manager-only `deleteany`). `edit.php` now allows an
  `editany` holder to open and save any submission on the instance,
  regardless of ownership, and bypasses the open-call-window restriction
  for them (a submitter without `editany` is still bound by both). A new
  `returnurl` param (validated `PARAM_LOCALURL`) lets a caller send the
  editor back to a specific page after saving/cancelling instead of this
  plugin's own `view.php`. `view.php`'s "All submissions" table gains an
  Edit link for `editany` holders, alongside the existing `deleteany`-gated
  Delete link. See `mod_confprogram`'s own changelog for the matching
  Decision-report entry point into this same `edit.php`.
- User request (2026-07-06): added `composer.json` so the plugin can be
  published on Packagist per the
  [Moodle Composer guide](https://moodledev.io/docs/5.2/guides/composer) --
  `moodle-mod` type, requires `moodle/moodle:^5.2` (matching this plugin's own
  `version.php` floor) and `moodle/composer-installer`. Also fixed the CI
  matrix: the push-triggered job was testing `MOODLE_500_STABLE`/
  `MOODLE_501_STABLE` alongside `MOODLE_502_STABLE`, but `version.php` has
  always required 5.2, so those older branches could never actually install
  the plugin -- narrowed to `MOODLE_502_STABLE` only, matching the PR matrix.
- User request (2026-07-06): "Also make sure backup/restore/reset all works fine
  with all plugins." `FEATURE_BACKUP_MOODLE2` flipped to true; new
  `backup/moodle2/*.php` step classes cover every table (tracks, submission
  types, optional fields, notification templates as instance configuration --
  included regardless of the "include user info" setting; submissions, speakers,
  optional-field answers, and date preferences as user data). Defines the
  `confsubmissions_submission` id mapping `mod_confprogram`/`mod_confscheduler`
  depend on for their own restore steps. New `confsubmissions_reset_userdata()`/
  `_reset_course_form_definition()`/`_defaults()` in `lib.php`: course reset
  deletes all submissions (and everything attached to one) but leaves tracks/
  types/fields/templates untouched, matching the "config survives a reset, user
  data doesn't" convention every core activity module follows. Verified with a
  real `backup_controller`/`restore_controller` cycle (`tests/backup/
  restore_confsubmissions_test.php`), not just a unit test of the stepslib
  classes -- confirms same-plugin foreign keys (trackid, submissiontypeid,
  fieldid) correctly remap to the restored copy's own new ids. 48/48 PHPUnit
  passing (was 45, +3 new -- 2 backup/restore, 1 reset), phpcs/moodlecheck
  clean, EN/JA lang parity verified (198/198 keys).
- moodle-reviewer finding (2026-07-06): `notifier::notify_submission_created()`/
  `notify_submission_withdrawn()` interpolated a recipient's `fullname()` value
  unescaped into an HTML-format notification body, while the sibling
  `submissiontitle`/`coursename` placeholders on the same lines were correctly
  passed through `format_string()`. Since the default template body format is
  FORMAT_HTML, a display name containing markup would have rendered raw in the
  resulting email. Fixed by wrapping both in `format_string()`, matching the
  existing placeholders' escaping. The identical pattern (copied from this
  plugin into the sibling `mod_confprogram`/`mod_confscheduler` notifiers) was
  fixed the same way in both of those plugins in the same pass. 45/45 PHPUnit
  passing, phpcs clean.
- User request (2026-07-06): "Each of the four plugins should have a
  notifications master switch to disable all notifications generated by
  that plugin." New `confsubmissions.notificationsenabled` (default 1,
  enabled) checkbox on the existing notifications.php template screen
  (saved to the main table, applies regardless of which notification
  type's tab it's saved from). When off, `notifier::notify_submission_created()`
  and `notifier::notify_submission_withdrawn()` send nothing at all,
  overriding any per-type template configuration. 45/45 PHPUnit passing,
  phpcs/moodlecheck clean, EN/JA lang parity verified (197/197 keys).
- **Bug fix**, found live while building the companion decision-notification
  feature in `mod_confprogram`: `notifier::send()`'s call to `message_send()`
  could throw an uncaught exception (e.g. this environment's missing
  `sendmail` binary triggers a `debugging()` call that some error-handler
  configurations convert into a thrown exception) -- fatal from `edit.php`/
  `api::set_status()`, both of which call `redirect()` right after and must
  not throw/emit output first. A submitter's own real action (submitting,
  withdrawing) must never be broken by a best-effort notification failing to
  send, so `message_send()` is now wrapped in a try/catch. 44/44 PHPUnit
  still passing, phpcs/moodlecheck clean.
- User feedback (2026-07-05): "The system should generate notifications to be
  sent to ALL presenters on a presentation upon a submission being made... If a
  submission is withdrawn, a notification should be sent to editingteachers in
  the course." Added a "submission made" notification to every real
  (userid-backed) speaker on a new submission, and a "submission withdrawn"
  notification to every editingteacher in the course (not the speakers) --
  both sent via Moodle's own core notification system (`\core\message\message`
  + `message_send()`), registered as two separate message providers
  (`db/messages.php`: `submissioncreated`, `submissionwithdrawn`) so a user can
  opt in/out of each independently, both defaulting the email output ON
  alongside the popup output (this is what makes "sent by email as well by
  default" free -- no bespoke mailer). Each notification type has its own
  organiser-editable template (`notifications.php`, new
  `confsubmissions_notiftemplate` table, `mod/confsubmissions:managenotifications`
  capability), mirroring `mod_confcheckin`'s ticket-template pattern, with a
  plain fixed `[[name]]` placeholder delimiter (not a sitewide-configurable
  admin setting like `mod_confcheckin`'s -- these are short, one-off emails, not
  reused PDF documents, so that extra maintenance burden wasn't judged
  worthwhile). Left unset, both fall back to a sensible built-in default. A
  manually-entered co-presenter with no `userid` is never notified (no Moodle
  account exists to message); `set_status()` only fires the withdrawal
  notification for the literal `'withdrawn'` status, never for the
  `mod_confprogram` decision-sync calls that also pass through this same
  method (`VALID_STATUSES` has no `'waitlisted'` entry, so there is no
  collision risk). Caught and fixed during testing: `get_role_users()` returns
  a trimmed-down user object, not a full record, which `message_send()`
  otherwise silently re-fetches itself with a noisy `debugging()` notice --
  fixed by refetching the full user record before building each message. Also
  fixed a version/schema-sync bug found incidentally: `version.php` had been
  bumped to `2026070506` for an earlier fix (the disabled-preferred-days
  persistence bug) with no matching `upgrade.php` savepoint or `install.xml`
  version bump -- added the missing no-op savepoint and brought `install.xml`
  back in sync. 44/44 PHPUnit passing (was 39), phpcs/moodlecheck clean, EN/JA
  lang parity verified (195/195 keys).
- User feedback (2026-07-05): "add a setting to disable specific 'preferred days'.
  Still allow users with editingteacher to specify those days as preferred dates."
  Adds a new `disableddates` column on the `confsubmissions` table (a comma-separated
  list of the same local-midnight timestamps `api::get_conference_days()` produces)
  plus `api::get_disabled_dates()`/`set_disabled_dates()`, and a new `dates.php`
  management screen (linked from the activity's own navigation, gated by the existing
  `mod/confsubmissions:manageform` capability) with one checkbox per conference day.
  On the submission form, a disabled day's checkbox still appears (every submitter
  sees the same set of days) but is rendered disabled/greyed out and forced unchecked
  for a regular submitter; `edit.php` passes a new `showalldays` customdata flag for
  any user with `mod/confsubmissions:manageform` (editingteacher and manager), so an
  organiser still sees and can select every day, disabled or not, fully interactively
  -- exactly as requested. A submission's existing preference for a day later
  disabled is silently dropped on its next save (a disabled HTML checkbox is never
  submitted, so `extract_preferred_dates()` never sees it) rather than erroring --
  consistent with every other "preference no longer offered" edge case already
  documented for this feature. An earlier version of this change instead removed a
  disabled day from the checkbox list entirely; the user caught this live ("the day
  should be unchecked and greyed out, but it isn't") and it was reworked to the
  visible-but-disabled treatment described above. Two real bugs were also caught live
  during that same report and fixed: (1) `dates.php`'s own save page never showed a
  previously-disabled day as checked after a reload, even though the value WAS being
  saved correctly -- `dates_form.php` was calling `setDefault('disableddates[123]', 0)`
  directly in `definition()`, and `HTML_QuickForm_element::_findValue()` checks a
  literal bracket-key default before ever consulting a nested-array value supplied
  later via `set_data()`, so that hardcoded `setDefault(0)` always won and made the
  page look like it "didn't save" -- the same quirk already documented on
  `submission_form.php`'s own `speakermanual` repeat option; fixed by removing the
  `setDefault()` call entirely and relying on `dates.php`'s own `set_data()` call,
  exactly like every other manually-restored (non-repeat) form field in this project.
  (2) A related but separate follow-up while re-testing this: confirmed (not a bug)
  that `submission_form.php`'s own `preferreddates[N]` elements are NOT actually
  affected by this quirk in practice, because their `setDefault()` call in
  `definition()` is itself computed directly from the SAME customdata `edit.php`'s
  later `set_data()` call also uses -- so the two have always agreed and the
  `set_data()` call there is effectively redundant, not broken; left as-is rather
  than "fixed" since removing it would change nothing observable. New/updated tests:
  `test_get_and_set_disabled_dates` (api_test.php),
  `test_disabled_dates_rendered_disabled_unless_showalldays` (submission_form_test.php,
  rewritten to assert on rendered HTML `disabled`/`checked` state rather than
  `$this->conferencedays` membership, since that is exactly what the live bug's
  symptom was and a list-membership assertion would not have caught it).
- User feedback (2026-07-05): "add a setting to set conference dates (not required)
  as well as the option to 'offer preferred dates' to submitters. If enabled, a
  submitter should see an additional set of checkboxes for preferred dates with all
  available dates checked by default." Adds (not required, unlike
  mod_confscheduler's own conference dates) `conferencestart`/`conferenceend` plus
  an `offerpreferreddates` toggle to the activity settings; when enabled, the
  submission form shows one checkbox per day in that range (all checked by default
  for a new submission), backed by a new `confsubmissions_datepref` table and
  `api::get_conference_days()`/`get_date_preferences()`/`sync_date_preferences()`.
  A real bug surfaced during this work: `get_date_preferences()`'s underlying
  `get_records_menu()` call returns raw DB values (strings, even for an int
  column), so a strict comparison against the genuinely-int day timestamps
  computed elsewhere silently failed -- every checkbox rendered unchecked on
  reload despite having saved correctly. Fixed by casting explicitly; new test
  (`test_sync_and_get_date_preferences`) asserts the return values are real ints
  going forward. See mod_confscheduler's own changelog for how the autoscheduler
  and edit-mode unscheduled panel consume this data.
- User feedback (2026-07-05): "submitters should have the ability to 'Withdraw' a
  submission. Managers and site Admins should also be able to delete submissions
  (editingteacher should not have this capability)." Added a `withdrawn` status
  (`api::VALID_STATUSES`) with a "Withdraw" link on a submitter's own "my
  submissions" row (reversible-in-spirit: a status change, via the existing
  `set_status()`, not a deletion) and a separate, genuinely destructive
  `api::delete_submission()` (removes the submission, its speakers, and its
  optional-field answers) gated by a new `mod/confsubmissions:deleteany`
  capability, deliberately given only to the `manager` archetype -- site admins
  always bypass capability checks regardless of archetype config, so no
  explicit admin entry was needed, and `editingteacher` was deliberately left
  out. Live-verified via Moodle's "Login as": an editingteacher-only user sees
  no Delete link at all; a manager-only user does, and both the confirm-first
  Withdraw and Delete flows were exercised end-to-end (including confirming the
  DB record and its speakers are actually gone after a Delete). Known
  limitation, documented in `RELATIONS.md`: neither `mod_confprogram` nor
  `mod_confscheduler` currently reacts to a withdrawal in any way.
- User feedback (2026-07-05): "the Speakers/Speaker1 sections are still a mess ...
  Speakers should be one section containing all the speaker settings ... Speaker 1,
  Speaker 2 and so on should NOT be separate sections. Speaker order should be
  settable by drag and drop." The submission form's repeating speaker rows no longer
  each get their own collapsible formslib 'header' (which is what made every
  "Speaker N" its own section, leaving the outer "Speakers" section looking empty);
  a new `amd/src/speaker_order.js` re-parents each row's already-rendered fields into
  one card per speaker, all inside the single "Speakers" section, and drives
  `core/sortable_list` for drag-and-drop reordering of co-presenters (the primary
  presenter, row 0, stays pinned first and non-draggable, unchanged from before). The
  previously-visible "Display order" dropdown is now a hidden field the drag handler
  writes to directly.

  Investigating this also surfaced a real, separate bug: adding two or more
  co-presenter rows showed the *same* phantom "Admin User" (or, after a second
  page reload, a literal "0") pre-selected on every new row, even though none had
  actually been chosen. Root cause: the autocomplete's seed-options array had no
  entry representing "nothing selected" for a fresh row, so the underlying
  `<select>`'s native default-to-first-option behaviour (and, once `PARAM_INT`
  round-tripped a blank submission to a literal `0`, the widget's raw-value
  fallback display) both surfaced a value nobody chose. Fixed by seeding the
  options array with an explicit `0 => ''` entry.
- Added a Japanese (`lang/ja/confsubmissions.php`) language pack, translating every
  string in `lang/en/confsubmissions.php` (verified live: every key present in both,
  no extras or omissions on either side).
- **Bug fix** (user feedback, 2026-07-05): a submission's `status` column never
  changed after creation — no code anywhere wrote `accepted`/`rejected` into it, so a
  submitter's own "my submissions" view always showed "Submitted" even long after
  `mod_confprogram` recorded a decision. New `classes/api.php::set_status()` (validates
  against a new `VALID_STATUSES` allow-list) is what `mod_confprogram` now calls — but
  only once a decision is no longer Display-phase-embargoed, never at the moment it's
  first recorded during Review phase, since this status is shown directly to the
  submitter and the whole point of that embargo is to keep decisions invisible until
  an organiser explicitly switches phase. See `mod_confprogram`'s own changelog for the
  full fix.
- Initial scaffold: activity settings stub, schema (submissions, speakers,
  tracks, optional fields), capabilities, full privacy provider, and a
  `classes/api.php` integration surface for downstream conference-tools
  plugins.
- Activity settings: optional-field toggles (presentation language, teaching
  context, sub-topic area).
- Track management screen (`tracks.php`), linked from the activity
  navigation for `mod/confsubmissions:managetracks` holders.
- Submission form (`classes/form/submission_form.php`, `edit.php`): title,
  abstract, track, enabled optional fields, and a repeating speaker group
  (existing enrolled user via AJAX autocomplete, or manual name/email entry).
  Title/abstract limits are enforced server-side and shown live via an AMD
  character/word counter.
- Read-only submission detail view (`submission.php`).
- Real "My submissions" / "All submissions" listings on `view.php`, with
  track/status filtering.
- `mod_confsubmissions_search_course_users` AJAX external function backing
  the speaker-picker autocomplete.
- Security fixes from review: reject speaker `userid`s that aren't enrolled
  in the course (previously trusted unchecked, allowing identity
  impersonation via a crafted request), reject `trackid`s that don't belong
  to the current instance, cap submissions at 10 speakers, re-check
  `mod/confsubmissions:submit` when editing an existing submission (not just
  ownership), and scope/align the read-only detail view's track lookup and
  open-window check with the edit form's.
- Revision round 1 (user feedback, 2026-07-03):
  - **Track colour + icon**: new nullable `confsubmissions_track.colour`
    (hex, matching `mod_confscheduler`'s room-colour convention) and `.icon`
    (a curated Font Awesome key from a fixed allow-list — never free text or
    an uploaded asset, an XSS/file-safety risk) columns. `tracks.php` gained
    full edit support (previously add/delete only) and a colour swatch +
    icon column in the track list. `classes/api.php::get_tracks()`'s return
    shape now includes both fields, a cross-plugin contract `mod_confprogram`
    and `mod_confscheduler` both already consume.
  - **Speaker-form bug fixes**, each with a genuine root-cause fix, not a
    surface patch:
    - The Speakers section rendered empty on a new submission because
      formslib collapses every repeated header past the first two by
      default — fixed with an explicit `setExpanded()` per row.
    - The primary speaker's autocomplete showed a raw userid instead of a
      resolved name because that element only renders a name for a
      pre-selected value when a matching choice exists in its options array
      — fixed by seeding it with the current user's (and, when editing,
      every existing speaker's) resolved name.
    - A co-presenter's "manual entry" mode was forgotten on reload because
      `repeat_elements()`'s own default for the mode checkbox was applied
      *before*, and so always won over, `set_data()`'s attempt to restore
      the actually-saved value — fixed by removing that erroneous default.
    - Speaker display order is now explicitly specifiable via a "Display
      order" selector per co-presenter row (the primary speaker is always
      first and not reorderable); `extract_speakers()` stably sorts
      co-presenters by the submitted position before handing them to the
      existing, unmodified `sync_speakers()`, which already persisted
      `sortorder` from array order.
  - 26/26 PHPUnit passing (was 22), phpcs/moodlecheck clean. Verified live
    as a genuine non-admin enrolled user: the Speakers section now renders
    correctly on a new submission, a manually-entered co-presenter's mode
    and details survive a save-then-reload round trip, and the primary
    speaker's resolved name displays correctly throughout.
- Revision round 1, follow-up (user feedback, 2026-07-04): **configurable
  submission types with durations**. New `confsubmissions_submissiontype`
  table (name + `durationminutes`, organiser-managed) and a nullable
  `confsubmissions_submission.submissiontypeid` FK.
  - `submissiontypes.php` (new, gated on the existing
    `mod/confsubmissions:managetracks` capability -- no new capability was
    needed for what is the same kind of instance-configuration screen as
    `tracks.php`) gives organisers full CRUD, following that same screen's
    IDOR-scoping pattern.
  - The submission form now shows a required "Presentation type" select --
    but only once the instance has at least one type configured, mirroring
    how `trackid` degrades gracefully when an instance has no tracks. An
    instance with none configured yet is never blocked from accepting
    submissions on a choice that does not exist.
  - `mod_confscheduler` consumes each submission's type duration as the
    initial block length when it is first scheduled (both by dragging it
    out of the unscheduled panel and via the autoscheduler), falling back
    to a fixed default for a submission with no type. See that plugin's own
    changelog for the corresponding removal of its now-meaningless
    "default duration" autoscheduler setting.
  - 30/30 PHPUnit passing (was 26), phpcs/moodlecheck clean. Verified live:
    the type selector is required once types exist and rejects a type
    belonging to a different instance; a real submission's chosen type
    correctly persisted end to end into `mod_confscheduler`'s unscheduled
    panel and the resulting scheduled block's duration.
- Revision round 1, follow-up (user feedback, 2026-07-04): **dynamic,
  organiser-defined optional fields**, replacing the fixed, closed set of
  three checkboxes (language/teaching context/sub-topic) that previously
  lived directly in `mod_form.php`. Schema migrated (`2026070206`):
  `confsubmissions_field` gained `name`/`type`/`options`/`required` and
  dropped `fieldname`/`enabled`; `confsubmissions_fieldval` switched from a
  `fieldname` string key to a `fieldid` FK, since a field's machine identity
  is now its row id, not a fixed vocabulary string. A real `db/upgrade.php`
  migration backfills `name`/`type` from the old fixed fieldname for any
  pre-existing row (deleting one that was never enabled outright, since it
  was never shown to a presenter and carries no data) and re-keys existing
  answers from fieldname to fieldid.
  - `fields.php` (new, gated on the existing `mod/confsubmissions:managetracks`
    capability, matching `tracks.php`/`submissiontypes.php`) gives organisers
    full CRUD: each field gets a freely-chosen display label and one of seven
    types -- short text, long text, dropdown, checkbox, date, number, web
    address -- inspired by (a deliberately smaller subset of) `mod_data`'s
    field type system, scoped to what a submission form realistically needs.
    A dropdown field also takes a newline-separated choice list.
  - The submission form (`classes/form/submission_form.php`) renders each
    field with the moodleform element matching its own type, named
    `field_<id>` (not `field_<name>`, since a field's name is now freely
    organiser-chosen and editable later). Each field's `required` flag is
    enforced server-side explicitly in `validation()`, not merely via the
    client-only `addRule()` also attached -- formslib's own server-side
    validation cycle skips a rule registered with the `'client'` context, so
    relying on it alone would let a required field be silently bypassed by a
    JS-disabled or crafted request. A caught-in-review PHPUnit failure during
    this work confirmed the gap before it shipped.
  - 35/35 PHPUnit passing (was 30), phpcs/moodlecheck clean. Verified live
    end to end for all three non-trivial types: a required text field
    blocks submission until answered; a dropdown offers exactly its
    configured choices and rejects a tampered one server-side; a checkbox
    persists as an explicit `'0'`/`'1'` (never the empty string used
    elsewhere for "no answer", since an unanswered checkbox would otherwise
    be indistinguishable from one explicitly answered "no"); and the
    read-only submission detail view renders each type correctly (a
    checkbox as Yes/No, a date formatted via `userdate()`, everything else
    as plain text).
