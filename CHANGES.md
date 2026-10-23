# Changes

## v0.1.3

- The submissions open and close dates are shown on the course page and in the activity header,
  as the quiz does.
- The activity page shows the close date in large type above and below the description.
- Any logged-in user can submit an abstract and see their own submissions by default, not only
  students; guests still cannot. Existing sites get the new default on upgrade, unless an admin
  has already set either permission for the authenticated user role.
- The camp listing now has screenshots with captions and links to the user manuals and the issue
  tracker.
- Colours follow the Moodle Design System tokens, falling back to the Bootstrap variables and then
  the previous colours, so its styles follow Moodle 5.3's dark colour mode while Moodle 5.2 looks
  unchanged.
- The Title word counter sits under the field, like the abstract counter, instead of pressed
  against the input.
- Pages no longer repeat the activity name under Moodle's own page header; page headings follow
  the activity header's heading level.

See `changelog.md` for the full development history.
