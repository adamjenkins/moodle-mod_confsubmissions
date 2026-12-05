# Changes

## v0.1.8

- Once a submission is accepted or rejected, its submitter can no longer edit it; the page says
  why the Edit button is gone. Organisers who can edit any submission still can.
- Titles, speaker names and emails, and the names of tracks, fields, submission types and
  notification subjects longer than 255 characters are refused with a form error instead of a
  database error.
- Menu-field options and user names in the submission form's lists are escaped.
- Restoring a backup cleans names, titles, abstracts and field options, refuses unknown
  notification types and speaker roles, drops invalid speaker emails, and skips a submission
  whose user did not come across.
- A speaker who has blocked the submitter is not sent the "submission made" notification.
- Course reset with "Delete all submissions" also removes the users a restricted submission
  type was opened to (its groups stay).
- The privacy provider declares that notifications go through the messaging system.
- A Behat test covers what teachers and students see on the activity page.

See `changelog.md` for the full development history.
