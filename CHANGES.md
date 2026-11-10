# Changes

## v0.1.4

- The speaker search in the submission form offers only people with an active enrolment in the
  course; suspended and ended enrolments are no longer listed. A submitter who cannot see the
  course participant list can only add themselves as an account-linked speaker (on a front-page
  activity, this applies to everyone without the site-wide permission to view participants). The
  same rule is checked again when the form is saved. Speakers already on a submission are kept
  when it is edited.
- Preferred days that the organisers have made unavailable are now also refused when the form is
  saved, not only greyed out in the browser.
- Withdrawing a submission that is already withdrawn now shows an error instead of withdrawing it
  again, so the earlier decision that Unwithdraw restores is kept and organisers are not notified
  twice.
- After a backup is restored with a date shift, or a course is reset with a new start date, the
  disabled preferred days and the speakers' preferred days move with the conference dates, by
  whole days, so they still fall on the right conference days across daylight-saving changes.
- Restoring a backup checks track colours and icons, field types, submission statuses and
  submission type durations, and replaces invalid values with safe defaults. The status a
  submission had before it was withdrawn is now included in backups, so Unwithdraw works after a
  restore. Track colours are also re-checked before they are displayed.
- The "edit any submission" capability is now flagged as giving access to personal data, since it
  shows speakers' email addresses and field answers.
- A user's privacy data export now includes the track, the submission type and the status before
  withdrawal of each of their submissions.

See `changelog.md` for the full development history.
