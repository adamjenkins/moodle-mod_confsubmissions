# Changes

## v0.1.10

- User and group overrides of the call's opening and closing dates, as in the quiz. The activity's **Overrides**
  page lists user and group overrides, and each can be added, edited, duplicated or deleted. A user override wins
  over group overrides; for a user in several groups, the earliest opening and the latest closing date apply, and
  "no closing date" wins. Everyone sees and is held to their own dates: the activity header, the course page, the
  view page, new submissions and edits. New capability `mod/confsubmissions:manageoverrides` (editing teacher and
  manager). In a separate-groups activity, an organiser without *Access all groups* manages only the overrides of
  their own groups and those groups' members. Overrides are logged, backed up and restored (user overrides only with
  user data), cleared by a course reset option, and covered by the privacy provider.
- Calendar events for the opening and closing dates, including one per user and group override. The upgrade
  creates them for existing activities.
- With "Display description on course page" on, the course page shows each viewer's own closing date above and
  below the description ("Closes:" / "Closed:").
- Notification emails with an HTML template are now sent as HTML; before, readers saw the tags as text. Moodle
  auto-format and Markdown templates are rendered too, and plain-text templates keep their line breaks.
- Abstracts and long-text answers show as paragraphs: a blank line starts a new paragraph.
- The view page's filter form uses Bootstrap 5 classes in place of Bootstrap 4's `form-inline`, which Moodle 5 keeps
  only in its deprecated compatibility layer.
- Releases are now published to the Moodle Plugins directory from GitHub.

See `changelog.md` for the full development history.
