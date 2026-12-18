# Changes

## v0.1.11

- Fixed: a group override did nothing for members of a group whose "Group membership visibility" is set to
  "Membership is hidden". They still saw the activity's own dates and, once the activity had closed, could not start
  a submission. Group overrides now apply to every member, whatever the group's visibility setting. Reported by the
  owner.

See `changelog.md` for the full development history.
