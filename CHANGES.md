# Changes

## v0.1.9

- Every table sorts by its data columns with a click on the header, both ways: All submissions (title, primary
  speaker, track, presentation type, status, date submitted; the track and status filters are kept), My
  submissions, the two overview tables (the total row stays last), the tracks, submission types and optional
  fields lists, and the course's list of these activities. Action columns do not sort, and the sort is kept for
  the session, the way Moodle's own tables keep it.
- The activity is now called "Conference submissions" (sentence case, as Moodle's own names are), in the
  plugin and activity names, the help text and the README.
- Bootstrap 5 class names replace the Bootstrap 4 ones Moodle 5 keeps only in its deprecated compatibility layer.
- New tests: a sort test per table, a Behat scenario that sorts All submissions by clicking Track, and a test that
  names reach the tables escaped and that a tampered sort request changes nothing.

See `changelog.md` for the full development history.
