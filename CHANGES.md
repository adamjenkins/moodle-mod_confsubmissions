# Changes

## v0.1.7

- The organiser's *All submissions* table has a Presentation type column after Track, unless
  the activity has no presentation types and no listed submission has one.
- Submission types can be switched off and on (an icon in the list, and a setting). A disabled
  type cannot be chosen for a new submission; existing submissions keep it.
- A submission type can be restricted to chosen course users and groups. With no type open to a
  user, the page says so instead of offering a new submission. An organiser editing someone
  else's submission can still choose any type.
- A submission type can require a minimum number of speakers (e.g. 3 for a roundtable): the form
  refuses a submission naming fewer different people, and shows the minimum beside the type.
- The new settings are kept by backup and restore, and the type restrictions are included in the
  privacy export.

See `changelog.md` for the full development history.
