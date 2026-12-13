# mod_confsubmissions

**Conference submissions** — a Moodle activity for running a call for abstracts.

*Documentation: English (this file) · [日本語](README.ja.md)*

Part of the [Conference Tools](https://github.com/adamjenkins/moodle-conference-tools) suite:

- **mod_confsubmissions** (this plugin) — call for abstracts
- [mod_confprogram](https://github.com/adamjenkins/moodle-mod_confprogram) — reviewer vetting + public program
- [mod_confscheduler](https://github.com/adamjenkins/moodle-mod_confscheduler) — drag-and-drop block schedule
- [mod_confcheckin](https://github.com/adamjenkins/moodle-mod_confcheckin) — tickets, badges, QR check-in

## What it does

Add a **Conference submissions** activity to open a call for abstracts. Presenters submit a title, abstract and speakers; organisers configure what is collected and how it is categorised.

- **Open & close dates** — shown on the course page and in the activity header, as the quiz does; the activity page also shows the close date in large type above and below the description. When "Display description on course page" is on, the course page also shows each viewer's own close date (with their overrides) above and below the description.
- **User and group overrides** — as in the quiz, a teacher (capability *Manage user and group overrides of the call's dates*) can give one user or one group their own opening and closing dates on the activity's **Overrides** page. A user override wins over group overrides; a user in several groups gets the earliest opening and the latest closing of those groups. Each user sees and is held to their own dates, and the overrides appear in the calendar.
- **Title & abstract limits** — a word limit for half-width text (English, romaji) and a full-width (Zenkaku) character limit for Japanese, each counting only its own script, enforced live as you type and again server-side.
- **Speakers** — the primary speaker defaults to the submitter; co-presenters are added by picking an enrolled user or typing a name/email, and reordered by drag.
- **Custom fields** — add any number of optional fields (short or long text, dropdown, checkbox, date, number, or URL), each freely labelled and optionally required. A field's type locks once any submission has answered it (stored answers only make sense under the type they were captured with — delete the field and add a new one to change type).
- **Tracks & submission types** — tracks (with an optional colour and icon) categorise submissions for review and scheduling; submission types (e.g. Lightning Talk) each carry a default duration the scheduler reuses. A type can be switched off, restricted to chosen users and groups, and given a minimum number of speakers.
- **Preferred dates** — optionally offer one checkbox per conference day; the scheduler's autoscheduler honours these. Specific days can be disabled for regular submitters, with an optional short reason shown in parentheses next to the greyed-out day.
- **Withdraw & delete** — submitters can withdraw their own submission (reversible). An editing teacher with *Edit any submission* can Unwithdraw it, restoring whatever status (submitted/accepted/rejected) it held before being withdrawn — not simply resetting it to submitted. Managers can permanently delete any submission. An editing teacher with *Edit any submission* can also edit any submission, including its track, even after the call closes.
- **Organiser overview** — *All submissions* opens with the total number of submissions and tables by track and by presentation type, each split by status. Each submission's page shows its presentation type.
- **Long descriptions** — the activity description is folded to its first 10 lines with a *Show all* link on the submitter's pages, and is not repeated on the management pages.
- **Notifications** — speakers are emailed when a submission is made and organisers when one is withdrawn; templates are editable and can be switched off per activity. A template written in the HTML editor is sent as HTML.
- **Paragraphs** — on the submission page, a blank line in an abstract or a long-text answer starts a new paragraph.
- **Backup/restore & course reset** — fully supported. Configuration (tracks, types, fields, templates) survives a reset; submissions do not.

Other Conference Tools plugins integrate through this plugin's `classes/api.php`.

## Requirements

- Moodle 5.2 – 5.3 (`$plugin->supported = [502, 503]`); requires Moodle 5.2 (`2026042000`).

## Installation

```
git clone https://github.com/adamjenkins/moodle-mod_confsubmissions.git mod/confsubmissions
php admin/cli/upgrade.php
```

## License

GNU GPL v3 or later. See [LICENSE](LICENSE).

## Author

Adam Jenkins <adam@wisecat.net>
