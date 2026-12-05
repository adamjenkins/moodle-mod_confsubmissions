<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_confsubmissions\form;

use mod_confsubmissions\api;
use mod_confsubmissions\local\limits;
use mod_confsubmissions\local\typeaccess;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * The presenter-facing submission form: title, abstract, track, any enabled
 * optional fields, and a repeating group of speakers (primary presenter plus
 * co-presenters).
 *
 * Required custom data:
 * - cmid: int, the course-module id
 * - confsubmissions: stdClass, the confsubmissions instance record
 * - speakers: stdClass[], existing speaker rows when editing (empty array for new)
 *
 * Optional custom data:
 * - showalldays: bool, true to keep every day's preferred-date checkbox fully
 *   interactive regardless of org-wide disabled days (see api::get_disabled_dates());
 *   pass this only for a user with mod/confsubmissions:manageform (user feedback,
 *   2026-07-05). Without it, a disabled day's checkbox still renders (every submitter
 *   sees the same set of days) but is shown disabled/greyed out and forced unchecked.
 *
 * - existing: bool, true when editing a saved submission
 * - currenttypeid: int, the type that submission has (always offered)
 * - alltypes: bool, true for an organiser editing someone else's submission: every type
 *   is offered, and the types' minimum numbers of speakers are not enforced
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submission_form extends \moodleform {
    /** @var int Maximum number of speaker rows (primary + co-presenters) a submission may have. */
    const MAX_SPEAKERS = 10;

    /** @var int The length of the char columns a submission's title and speakers are stored in. */
    const MAX_TEXT_LENGTH = 255;

    /** @var int[] Valid trackid option keys for this instance, including 0 ("no track"); set by definition(). */
    protected $trackoptionids = [];

    /**
     * @var int[] Valid submissiontypeid option keys for this instance (excludes the
     *      sentinel 0, unlike $trackoptionids -- see definition()'s docblock for why
     *      this field's presence/requiredness differs from trackid's). Set by definition().
     */
    protected $submissiontypeoptionids = [];

    /** @var \stdClass[] The submission types offered, keyed by id; set by definition(). */
    protected $submissiontypes = [];

    /** @var bool Whether a submission type must be chosen; set by definition(). */
    protected $requirestype = false;

    /** @var \stdClass[] This instance's optional-field configuration rows, set by definition(). */
    protected $fields = [];

    /** @var int[] Midnight timestamps for each day in the instance's conference date
     *  range, set by definition(); empty if either conference date is unset. */
    protected $conferencedays = [];

    /**
     * Defines the form fields.
     */
    public function definition() {
        global $USER;

        $mform = $this->_form;
        $cmid = $this->_customdata['cmid'];
        $cs = $this->_customdata['confsubmissions'];
        $speakers = $this->_customdata['speakers'] ?? [];

        $mform->addElement('header', 'submissiondetails', get_string('submissiondetails', 'mod_confsubmissions'));

        $mform->addElement('text', 'title', get_string('title', 'mod_confsubmissions'), ['size' => 64]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', get_string('required'), 'required', null, 'client');

        $mform->addElement(
            'textarea',
            'abstract',
            get_string('abstract', 'mod_confsubmissions'),
            ['rows' => 10, 'cols' => 60]
        );
        $mform->setType('abstract', PARAM_TEXT);
        $mform->addRule('abstract', get_string('required'), 'required', null, 'client');

        $trackoptions = [0 => get_string('notrack', 'mod_confsubmissions')];
        foreach (api::get_tracks($cmid) as $track) {
            $trackoptions[$track->id] = format_string($track->name);
        }
        $this->trackoptionids = array_keys($trackoptions);
        $mform->addElement('select', 'trackid', get_string('track', 'mod_confsubmissions'), $trackoptions);
        $mform->setType('trackid', PARAM_INT);

        // Unlike trackid (optional, with an explicit "no track" sentinel), a submission
        // type is required -- but only once the organiser has actually configured at
        // least one; an instance with none configured yet must not block submissions on
        // a choice that does not exist (matches how an instance with zero tracks simply
        // never shows the trackid field as mandatory either).
        //
        // Only the types this submitter may choose now are offered, plus the one the
        // submission already has; an organiser editing someone else's submission gets
        // them all ('alltypes').
        $alltypes = api::get_submission_types($cmid);
        $currenttypeid = (int) ($this->_customdata['currenttypeid'] ?? 0);
        $submissiontypes = !empty($this->_customdata['alltypes'])
            ? $alltypes
            : typeaccess::available($cmid, (int) $USER->id, $currenttypeid);
        $this->submissiontypes = $submissiontypes;
        $this->requirestype = $submissiontypes || ($alltypes && empty($this->_customdata['existing']));
        if ($submissiontypes) {
            $submissiontypeoptions = ['' => get_string('choosedots')];
            foreach ($submissiontypes as $submissiontype) {
                $submissiontypeoptions[$submissiontype->id] = typeaccess::label($submissiontype);
            }
            $this->submissiontypeoptionids = array_map('intval', array_keys($submissiontypes));
            $mform->addElement(
                'select',
                'submissiontypeid',
                get_string('submissiontype', 'mod_confsubmissions'),
                $submissiontypeoptions
            );
            $mform->setType('submissiontypeid', PARAM_INT);
            $mform->addRule('submissiontypeid', get_string('required'), 'required', null, 'client');
        }

        // Organiser-defined optional fields (Revision round 1 follow-up, 2026-07-04):
        // each is rendered with the moodleform element matching its own chosen type.
        // Named 'field_<id>', not 'field_<name>': a field's name is freely organiser-
        // chosen (and editable later on fields.php), so unlike the old fixed vocabulary
        // it cannot double as a stable form-element identifier.
        $this->fields = api::get_fields($cs->id);
        foreach ($this->fields as $field) {
            $elname = 'field_' . $field->id;
            $label = format_string($field->name);

            switch ($field->type) {
                case 'textarea':
                    $mform->addElement('textarea', $elname, $label, ['rows' => 4, 'cols' => 60]);
                    $mform->setType($elname, PARAM_TEXT);
                    break;
                case 'menu':
                    // Option texts are printed unescaped by core's select template, so
                    // they are escaped here (2026-12-05 preflight 2a); the values stay raw
                    // for validation() to compare against.
                    $fieldoptions = confsubmissions_parse_field_options($field->options);
                    $choices = array_combine($fieldoptions, array_map('s', $fieldoptions));
                    $mform->addElement('select', $elname, $label, ['' => get_string('choosedots')] + $choices);
                    $mform->setType($elname, PARAM_TEXT);
                    break;
                case 'checkbox':
                    $mform->addElement('advcheckbox', $elname, $label);
                    $mform->setType($elname, PARAM_INT);
                    break;
                case 'number':
                    $mform->addElement('text', $elname, $label, ['size' => 10]);
                    // Not PARAM_FLOAT, which turns a blank answer into 0; validation()
                    // checks is_numeric().
                    $mform->setType($elname, PARAM_RAW_TRIMMED);
                    break;
                case 'date':
                    $mform->addElement('date_selector', $elname, $label, ['optional' => true]);
                    break;
                case 'url':
                    $mform->addElement('text', $elname, $label, ['size' => 60]);
                    $mform->setType($elname, PARAM_URL);
                    break;
                case 'text':
                default:
                    $mform->addElement('text', $elname, $label, ['size' => 60]);
                    $mform->setType($elname, PARAM_TEXT);
                    break;
            }

            if (!empty($field->required)) {
                $mform->addRule($elname, get_string('required'), 'required', null, 'client');
            }
        }

        // Preferred dates (user feedback, 2026-07-05): only shown when the organiser has
        // both enabled offerpreferreddates and set a conference date range to generate
        // the day list from -- an instance with the setting on but no dates configured
        // yet (mod_form.php's validation() should prevent this combination, but existing
        // data from before that validation existed, or a race with another editor, could
        // still produce it) silently shows nothing rather than erroring.
        $this->conferencedays = api::get_conference_days($cs);

        // Org-wide disabled days (user feedback, 2026-07-05) still appear in the list
        // -- every submitter sees the SAME set of days -- but a regular submitter's
        // checkbox for one is rendered disabled (greyed out, forced unchecked) rather
        // than removed from the list entirely: an earlier version of this feature
        // hid disabled days outright, which the user rejected live ("the day should
        // be unchecked and greyed out, but it isn't") in favour of this visible-but-
        // uninteractive treatment. A caller with mod/confsubmissions:manageform
        // (editingteacher+) passes 'showalldays' so every day stays fully interactive
        // for them, disabled or not.
        $disableddates = empty($this->_customdata['showalldays']) ? api::get_disabled_dates($cs) : [];
        // The organiser-entered reason a day was disabled (user request, 2026-07-09),
        // shown in parentheses next to it below -- see api::get_disabled_date_reasons()'s
        // docblock: a day disabled with no reason given simply has no entry here.
        $disabledreasons = empty($this->_customdata['showalldays']) ? api::get_disabled_date_reasons($cs) : [];

        if (!empty($cs->offerpreferreddates) && $this->conferencedays) {
            $mform->addElement('header', 'preferreddatesheader', get_string('preferreddates', 'mod_confsubmissions'));
            $mform->setExpanded('preferreddatesheader');
            $mform->addHelpButton('preferreddatesheader', 'preferreddates', 'mod_confsubmissions');

            // Null (not just an empty array) means "no saved preference to restore" --
            // a brand new submission, where every (non-disabled) day should default to
            // checked; an existing submission with every day actually unchecked passes
            // an empty array here instead, which must NOT re-check everything.
            $existingprefs = $this->_customdata['preferreddates'] ?? null;

            foreach ($this->conferencedays as $day) {
                $elname = 'preferreddates[' . $day . ']';
                $isdisableddate = in_array($day, $disableddates, true);

                $label = userdate($day, get_string('strftimedate', 'langconfig'));
                if ($isdisableddate && !empty($disabledreasons[$day])) {
                    // Uses format_string(), not s(): a moodleform element label is output
                    // as trusted HTML, so the organiser-entered reason still needs
                    // escaping before it goes in -- format_string()'s default behaviour
                    // does that (same XSS-safety s() was chosen for) while additionally
                    // running filters, so a <span lang="xx" class="multilang"> reason is
                    // correctly filtered instead of rendering as literal escaped markup.
                    $label .= ' (' . format_string($disabledreasons[$day], true) . ')';
                }

                $mform->addElement(
                    'advcheckbox',
                    $elname,
                    $label,
                    null,
                    $isdisableddate ? ['disabled' => 'disabled', 'class' => 'text-muted'] : []
                );
                $mform->setType($elname, PARAM_BOOL);

                // A disabled day is always forced unchecked, regardless of any saved
                // preference from before it was disabled -- a disabled HTML checkbox is
                // never submitted anyway (extract_preferred_dates() already treats a
                // missing day as unchecked), so this only controls what is SHOWN.
                if ($isdisableddate) {
                    $mform->setDefault($elname, 0);
                } else {
                    $default = $existingprefs === null || in_array($day, $existingprefs, true);
                    $mform->setDefault($elname, $default ? 1 : 0);
                }
            }
        }

        // Speakers: a repeating group, presented as one "Speakers" section (not one
        // collapsible sub-section per speaker -- user feedback, 2026-07-05: the old
        // per-row 'header' element made every "Speaker N" its own formslib fieldset,
        // leaving the outer "Speakers" section looking empty). Row 0 is the primary
        // presenter (defaults to the current user) and is not removable or reorderable;
        // subsequent rows are co-presenters, addable/removable freely and reorderable
        // by drag-and-drop (amd/src/speaker_order.js re-parents each row's fields into
        // one card and drives core/sortable_list; see that module's docblock).
        $mform->addElement('header', 'speakersheader', get_string('speakers', 'mod_confsubmissions'));
        $mform->setExpanded('speakersheader');

        $repeatcount = max(count($speakers), 1);

        $autocompleteoptions = [
            'ajax'        => 'mod_confsubmissions/speaker_selector',
            'multiple'    => false,
            'placeholder' => get_string('selectuser', 'mod_confsubmissions'),
            'data-cmid'   => $cmid,
        ];

        // The autocomplete element only shows a real name for a pre-selected value if
        // that value has a matching choice in its options array; with an empty array it
        // falls back to rendering the raw stored value (e.g. a bare userid like "5")
        // instead of a name. Seed it with every userid this row-set could pre-select:
        // the current user (the row 0 default on a new submission) and every existing
        // speaker's userid (when editing).
        //
        // The blank 0 => '' entry is deliberate and must stay first, and its key must
        // be the int 0 (not ''): 'speakeruserid' is PARAM_INT, so an unselected row
        // (submitted as '') round-trips through every subsequent reload as a genuine
        // 0, not a blank string. With no options entry for that value, the
        // autocomplete element falls back to rendering the raw stored value instead
        // of a name -- exactly the failure mode this array's own choices are meant to
        // avoid (see above) -- showing a phantom "0" pill (caught live: a co-presenter
        // row survives one page reload showing nothing selected, as expected, but
        // shows a literal "0" pill after a second reload, once its own blank value has
        // round-tripped through PARAM_INT once). Giving 0 a real (empty-label) entry
        // means every reload correctly resolves it back to "nothing selected" instead.
        //
        // Without this blank option at all, a fresh co-presenter row added via "Add
        // another speaker" has no explicit selected value, so the underlying <select>
        // falls back to native HTML behaviour (no option marked 'selected' means the
        // FIRST option is the element's current value); with the current user first
        // in this array, core/form/autocomplete read that as "already selected" and
        // rendered a phantom pre-filled pill on every new row, showing the same user
        // for every co-presenter (caught live: adding two co-presenter rows showed
        // "Admin User" selected on both, when neither had actually been chosen).
        $useroptions = [0 => ''];
        // Escaped: core's autocomplete template prints an option's text unescaped.
        $useroptions[(int) $USER->id] = s(fullname($USER));
        foreach ($speakers as $speaker) {
            if (!empty($speaker->userid) && !isset($useroptions[(int) $speaker->userid])) {
                $speakeruser = \core_user::get_user($speaker->userid);
                if ($speakeruser) {
                    $useroptions[(int) $speaker->userid] = s(fullname($speakeruser));
                }
            }
        }

        $repeatarray = [
            $mform->createElement(
                'autocomplete',
                'speakeruserid',
                get_string('selectuser', 'mod_confsubmissions'),
                $useroptions,
                $autocompleteoptions
            ),
            $mform->createElement(
                'advcheckbox',
                'speakermanual',
                '',
                get_string('entermanually', 'mod_confsubmissions')
            ),
            $mform->createElement('text', 'speakername', get_string('speakername', 'mod_confsubmissions')),
            $mform->createElement('text', 'speakeremail', get_string('speakeremail', 'mod_confsubmissions')),
            // Hidden, not a visible "Display order" dropdown: order is set by dragging
            // (amd/src/speaker_order.js writes the new value here after every drop).
            $mform->createElement('hidden', 'speakerposition'),
            $mform->createElement(
                'submit',
                'speakerdelete',
                get_string('removespeaker', 'mod_confsubmissions', '{no}'),
                [],
                false
            ),
        ];

        $repeatoptions = [
            'speakeruserid'   => ['type' => PARAM_INT],
            // No 'default' key here: repeat_elements() applies a 'default' via
            // setDefault('speakermanual[N]', ...), which HTML_QuickForm_element::_findValue()
            // looks up *before* the nested array set_data() later supplies (it checks the
            // literal 'speakermanual[N]' key first, only falling back to the nested
            // 'speakermanual' => [N => ...] array if that literal key was never set). With a
            // 'default' set here, that stale repeat-time default always wins over whatever
            // set_data() tries to restore, so every row's checkbox forgets a saved manual
            // entry and resets to search mode on every reload. Omitting it lets set_data()'s
            // value (edit.php) or PHP/HTML's natural "unchecked" (new submission) apply.
            'speakermanual'   => ['type' => PARAM_BOOL],
            'speakername'     => ['type' => PARAM_TEXT],
            // Not PARAM_EMAIL, which blanks an invalid address before validation() can
            // report it; validation() checks validate_email().
            'speakeremail'    => ['type' => PARAM_RAW_TRIMMED],
            'speakerposition' => ['type' => PARAM_INT],
        ];

        $nextel = $this->repeat_elements(
            $repeatarray,
            $repeatcount,
            $repeatoptions,
            'speakerrepeats',
            'speakeraddfields',
            1,
            get_string('addspeaker', 'mod_confsubmissions'),
            true,
            'speakerdelete'
        );

        // Row 0 is the primary presenter: it cannot be removed or reordered.
        $mform->removeElement('speakerdelete[0]');
        $mform->removeElement('speakerposition[0]');

        for ($i = 0; $i < $nextel; $i++) {
            $mform->hideIf('speakername[' . $i . ']', 'speakermanual[' . $i . ']', 'notchecked');
            $mform->hideIf('speakeremail[' . $i . ']', 'speakermanual[' . $i . ']', 'notchecked');
            $mform->hideIf('speakeruserid[' . $i . ']', 'speakermanual[' . $i . ']', 'checked');
        }

        if (empty($speakers)) {
            // New submission: default row 0 to the current user.
            $this->set_data((object) [
                'speakeruserid' => [0 => $USER->id],
            ]);
        }

        $this->add_action_buttons();
    }

    /**
     * Server-side validation: title/abstract limits (mirrors the JS live counter),
     * and speaker-row sanity checks.
     *
     * @param array $data Submitted form data
     * @param array $files Uploaded files
     * @return array Errors keyed by field name
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $cs = $this->_customdata['confsubmissions'];
        $context = \context_module::instance($this->_customdata['cmid']);

        if (isset($data['trackid']) && !in_array((int) $data['trackid'], $this->trackoptionids, true)) {
            $errors['trackid'] = get_string('error:invalidtrack', 'mod_confsubmissions');
        }

        if ($this->requirestype) {
            // Required when the instance has at least one submission type configured (see
            // definition()), so a new submission with none open to this user is refused;
            // an existing one that has no type and no choice of one may stay that way.
            $submissiontypeid = (int) ($data['submissiontypeid'] ?? 0);
            if (!in_array($submissiontypeid, $this->submissiontypeoptionids, true)) {
                $errors['submissiontypeid'] = get_string('error:invalidsubmissiontype', 'mod_confsubmissions');
            }
        }

        // Organiser-defined optional fields: a required check plus type-specific
        // validation. The "required" rule attached in definition() is deliberately
        // client-only (matching every other 'required' rule in this form, e.g. title/
        // abstract) so it is re-checked here explicitly rather than relying on it --
        // formslib's own server-side validation cycle skips a rule registered with the
        // 'client' validation context, so it would otherwise never be enforced against a
        // JS-disabled or crafted request. A blank, non-required answer is always fine
        // regardless of type.
        foreach ($this->fields as $field) {
            $elname = 'field_' . $field->id;
            $submitted = $data[$elname] ?? '';

            // A date field submits an int timestamp (0 meaning its own "enable"
            // checkbox was left unchecked); a checkbox submits 0/1. Neither is
            // meaningfully "blank" as a trimmed string the way every other type is.
            if ($field->type === 'date' || $field->type === 'checkbox') {
                $isblank = empty($submitted);
                $raw = (string) $submitted;
            } else {
                $raw = trim((string) $submitted);
                $isblank = $raw === '';
            }

            if ($isblank) {
                if (!empty($field->required)) {
                    $errors[$elname] = get_string('required');
                }
                continue;
            }

            if ($field->type === 'number' && !is_numeric($raw)) {
                $errors[$elname] = get_string('error:invalidfieldnumber', 'mod_confsubmissions');
            } else if ($field->type === 'url' && clean_param($raw, PARAM_URL) === '') {
                $errors[$elname] = get_string('error:invalidfieldurl', 'mod_confsubmissions');
            } else if ($field->type === 'menu' && !in_array($raw, confsubmissions_parse_field_options($field->options), true)) {
                $errors[$elname] = get_string('error:invalidfieldoption', 'mod_confsubmissions');
            }
        }

        // The title column is char(255): longer is a form error, not a database error
        // (2026-12-05 preflight 1d), whatever limits the activity sets of its own.
        if (\core_text::strlen((string) ($data['title'] ?? '')) > self::MAX_TEXT_LENGTH) {
            $errors['title'] = get_string('maximumchars', '', self::MAX_TEXT_LENGTH);
        }

        $titleviolation = self::describe_limit_violations(
            $data['title'] ?? '',
            (int) ($cs->titlemaxwords ?? 0),
            (int) ($cs->titlemaxchars ?? 0)
        );
        if ($titleviolation !== '' && !isset($errors['title'])) {
            $errors['title'] = get_string('error:titletoolong', 'mod_confsubmissions', $titleviolation);
        }

        $abstractviolation = self::describe_limit_violations(
            $data['abstract'] ?? '',
            (int) ($cs->abstractmaxwords ?? 0),
            (int) ($cs->abstractmaxchars ?? 0)
        );
        if ($abstractviolation !== '') {
            $errors['abstract'] = get_string('error:abstracttoolong', 'mod_confsubmissions', $abstractviolation);
        }

        // Organiser-disabled preferred days are rendered as disabled checkboxes for a
        // regular submitter, which only the browser enforces (2026-10-28 audit F3): a
        // crafted POST checking one is rejected here too. edit.php also drops such days
        // before saving.
        if (!empty($cs->offerpreferreddates) && empty($this->_customdata['showalldays'])) {
            foreach (array_intersect($this->conferencedays, api::get_disabled_dates($cs)) as $day) {
                if (!empty($data['preferreddates'][$day])) {
                    $errors['preferreddates[' . $day . ']'] = get_string('error:preferreddatedisabled', 'mod_confsubmissions');
                }
            }
        }

        // Account-linked speakers already on the submission being edited.
        $existingspeakerids = [];
        foreach ($this->_customdata['speakers'] ?? [] as $existingspeaker) {
            if (!empty($existingspeaker->userid)) {
                $existingspeakerids[] = (int) $existingspeaker->userid;
            }
        }

        $speakercount = 0;
        $repeatcount = (int) ($data['speakerrepeats'] ?? 0);

        if ($repeatcount > self::MAX_SPEAKERS) {
            $errors['speakersheader'] = get_string('error:toomanyspeakers', 'mod_confsubmissions', self::MAX_SPEAKERS);
            $repeatcount = self::MAX_SPEAKERS;
        }

        for ($i = 0; $i < $repeatcount; $i++) {
            if (!array_key_exists("speakermanual", $data) || !array_key_exists($i, $data['speakermanual'] ?? [])) {
                // This row was deleted (no-submit "remove" button); nothing to validate.
                continue;
            }

            $speakercount++;
            $ismanual = !empty($data['speakermanual'][$i]);

            if ($ismanual) {
                $name = trim((string) ($data['speakername'][$i] ?? ''));
                if ($name === '') {
                    $errors['speakername[' . $i . ']'] = get_string('required');
                } else if (\core_text::strlen($name) > self::MAX_TEXT_LENGTH) {
                    $errors['speakername[' . $i . ']'] = get_string('maximumchars', '', self::MAX_TEXT_LENGTH);
                }
                $email = trim((string) ($data['speakeremail'][$i] ?? ''));
                if (\core_text::strlen($email) > self::MAX_TEXT_LENGTH) {
                    $errors['speakeremail[' . $i . ']'] = get_string('maximumchars', '', self::MAX_TEXT_LENGTH);
                } else if ($email !== '' && !validate_email($email)) {
                    $errors['speakeremail[' . $i . ']'] = get_string('invalidemail');
                }
            } else if (empty($data['speakeruserid'][$i])) {
                $errors['speakeruserid[' . $i . ']'] = get_string('required');
            } else if (
                !in_array((int) $data['speakeruserid'][$i], $existingspeakerids, true)
                && !api::can_attach_speaker($context, (int) $data['speakeruserid'][$i])
            ) {
                // Guards against a crafted POST naming an arbitrary site user (not actively
                // enrolled in this course, or not visible to this caller) as a speaker, which
                // would attach their real identity to this submission and notify them. The
                // autocomplete applies the same api::can_attach_speaker() rule, so a
                // legitimate client never triggers this. A speaker already on the submission
                // being edited is kept even if the editor could not have picked them.
                $errors['speakeruserid[' . $i . ']'] = get_string('error:usernotenrolled', 'mod_confsubmissions');
            }
        }

        if ($speakercount < 1) {
            $errors['speakersheader'] = get_string('error:needsspeaker', 'mod_confsubmissions');
        }

        // The chosen type's minimum number of speakers, counting different people. Not
        // applied to an organiser correcting someone else's submission. Shown on the type,
        // since formslib does not print an error set on a header.
        $type = $this->submissiontypes[(int) ($data['submissiontypeid'] ?? 0)] ?? null;
        if ($type && empty($this->_customdata['alltypes']) && !isset($errors['submissiontypeid'])) {
            $named = typeaccess::count_speakers(self::extract_speakers((object) $data));
            if ($named < (int) $type->minspeakers) {
                $errors['submissiontypeid'] = get_string('error:toofewspeakers', 'mod_confsubmissions', (object) [
                    'type'    => format_string($type->name),
                    'minimum' => (int) $type->minspeakers,
                    'count'   => $named,
                ]);
            }
        }

        return $errors;
    }

    /**
     * Builds a human-readable description of every limit a value violates -- a
     * field can independently exceed a word limit, a character limit, or both at
     * once (user request, 2026-07-09: a word count for English and a character
     * count for Zenkaku Japanese applicable to the same field). Returns '' if the
     * value violates neither configured limit.
     *
     * @param string $value The submitted text to check
     * @param int $maxwords The configured word limit; 0 means unlimited
     * @param int $maxchars The configured character limit; 0 means unlimited
     * @return string One sentence per violated limit, joined with a space; '' if none
     */
    private static function describe_limit_violations(string $value, int $maxwords, int $maxchars): string {
        $violations = [];

        if (limits::exceeds($value, $maxwords, limits::TYPE_WORDS)) {
            $violations[] = get_string('limitviolation', 'mod_confsubmissions', (object) [
                'limit' => $maxwords,
                'type'  => get_string('limittype_words', 'mod_confsubmissions'),
                'count' => limits::count($value, limits::TYPE_WORDS),
            ]);
        }

        if (limits::exceeds($value, $maxchars, limits::TYPE_CHARS)) {
            $violations[] = get_string('limitviolation', 'mod_confsubmissions', (object) [
                'limit' => $maxchars,
                'type'  => get_string('limittype_chars', 'mod_confsubmissions'),
                'count' => limits::count($value, limits::TYPE_CHARS),
            ]);
        }

        return implode(' ', $violations);
    }

    /**
     * Extracts the submitted speaker rows into the ordered, plain-array format
     * expected by \mod_confsubmissions\api::sync_speakers().
     *
     * The first surviving row is always kept first (it becomes the 'primary' speaker
     * in sync_speakers()); every subsequent surviving row is a co-presenter, and those
     * are ordered by their submitted 'speakerposition' value (ties, or a missing value,
     * fall back to the order they were submitted in, so this is a stable sort) - this is
     * what lets a submitter explicitly control co-presenter display order via the
     * "Display order" selector, rather than it always following row/insertion order.
     *
     * @param \stdClass $data The validated form data (as returned by get_data())
     * @return array Ordered list of speaker rows
     */
    public static function extract_speakers(\stdClass $data): array {
        $primary = null;
        $cospeakers = [];
        $repeatcount = (int) ($data->speakerrepeats ?? 0);

        for ($i = 0; $i < $repeatcount; $i++) {
            if (!isset($data->speakermanual) || !array_key_exists($i, (array) $data->speakermanual)) {
                continue;
            }

            $ismanual = !empty($data->speakermanual[$i]);

            if ($ismanual) {
                $speaker = [
                    'name'  => trim((string) ($data->speakername[$i] ?? '')),
                    'email' => trim((string) ($data->speakeremail[$i] ?? '')) ?: null,
                ];
            } else if (!empty($data->speakeruserid[$i])) {
                $speaker = ['userid' => (int) $data->speakeruserid[$i]];
            } else {
                continue;
            }

            if ($primary === null) {
                $primary = $speaker;
                continue;
            }

            $order = count($cospeakers);
            $position = isset($data->speakerposition[$i]) ? (int) $data->speakerposition[$i] : ($order + 2);
            $cospeakers[] = ['position' => $position, 'order' => $order, 'speaker' => $speaker];
        }

        usort($cospeakers, function ($a, $b) {
            return $a['position'] <=> $b['position'] ?: $a['order'] <=> $b['order'];
        });

        $speakers = [];
        if ($primary !== null) {
            $speakers[] = $primary;
        }
        foreach ($cospeakers as $row) {
            $speakers[] = $row['speaker'];
        }

        return $speakers;
    }

    /**
     * Extracts the submitted preferred-date checkboxes into a plain list of the
     * checked days' midnight timestamps, for \mod_confsubmissions\api::sync_date_preferences().
     *
     * Returns an empty array both when every checkbox was unchecked and when the
     * checkboxes were never rendered at all (offerpreferreddates off, or no conference
     * days configured) -- the caller (edit.php) is responsible for only calling
     * sync_date_preferences() when $conferencedays is non-empty, so as to not
     * overwrite existing preference data with an empty set purely because the
     * checkboxes weren't shown on this particular save.
     *
     * @param \stdClass $data The validated form data (as returned by get_data())
     * @param int[] $conferencedays Midnight timestamps for each day in range (the
     *        same list definition() rendered checkboxes from)
     * @return int[] Checked days' midnight timestamps
     */
    public static function extract_preferred_dates(\stdClass $data, array $conferencedays): array {
        $checked = [];
        foreach ($conferencedays as $day) {
            if (!empty($data->preferreddates[$day] ?? null)) {
                $checked[] = $day;
            }
        }
        return $checked;
    }

    /**
     * Extracts the submitted optional-field values into fieldid => value pairs for
     * \mod_confsubmissions\api::sync_optional_fields(), formatting each per its own
     * field type: a date_selector's timestamp (0 when its "enable" checkbox is
     * unchecked) becomes a string timestamp or '' ; a checkbox's 0/1 becomes an
     * explicit '0'/'1' (unlike every other type, an unanswered checkbox is
     * indistinguishable from "answered no" unless it is stored explicitly -- see
     * sync_optional_fields()'s docblock for why an empty string means "no answer").
     *
     * @param \stdClass $data The validated form data (as returned by get_data())
     * @param \stdClass[] $fields This instance's optional-field configuration rows
     * @return array Values keyed by fieldid
     */
    public static function extract_optional_fields(\stdClass $data, array $fields): array {
        $values = [];
        foreach ($fields as $field) {
            $raw = $data->{'field_' . $field->id} ?? '';

            if ($field->type === 'checkbox') {
                $values[$field->id] = !empty($raw) ? '1' : '0';
            } else if ($field->type === 'date') {
                $values[$field->id] = !empty($raw) ? (string) (int) $raw : '';
            } else {
                $values[$field->id] = trim((string) $raw);
            }
        }
        return $values;
    }
}
