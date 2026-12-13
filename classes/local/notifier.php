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

namespace mod_confsubmissions\local;

use mod_confsubmissions\api;

/**
 * Sends this plugin's two notification events (user request, 2026-07-05: "The
 * system should generate notifications to be sent to ALL presenters on a
 * presentation upon a submission being made... If a submission is withdrawn, a
 * notification should be sent to editingteachers in the course") via Moodle's own
 * core notification system (\core\message\message + message_send()), with an
 * organiser-editable template per notification type (notifications.php,
 * confsubmissions_notiftemplate) -- the same "always usable, never blank, even
 * before an organiser configures anything" convention as
 * mod_confcheckin\local\pdf_generator::default_template().
 *
 * Placeholder syntax is a plain, fixed `[[name]]` delimiter (not a sitewide
 * configurable admin setting like mod_confcheckin's -- that plugin's own
 * templates are PDF documents authored once and reused for the life of the
 * instance, where a delimiter clash is a real, recurring risk; a notification
 * template is a short, one-off piece of text an organiser is unlikely to
 * already have "[[ ]]"-shaped content in, so the extra admin setting was not
 * judged worth its own maintenance burden here).
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifier {
    /** @var string[] Notification types this plugin sends. */
    public const NOTIF_TYPES = ['created', 'withdrawn'];

    /**
     * The built-in fallback subject/body for a notification type, used until an
     * organiser configures their own via notifications.php.
     *
     * @param string $notiftype One of self::NOTIF_TYPES
     * @return array{subject: string, body: string}
     */
    public static function default_template(string $notiftype): array {
        $templates = [
            'created' => [
                'subject' => get_string('notifdefaultsubject:created', 'mod_confsubmissions'),
                'body'    => get_string('notifdefaultbody:created', 'mod_confsubmissions'),
            ],
            'withdrawn' => [
                'subject' => get_string('notifdefaultsubject:withdrawn', 'mod_confsubmissions'),
                'body'    => get_string('notifdefaultbody:withdrawn', 'mod_confsubmissions'),
            ],
        ];

        return $templates[$notiftype] ?? ['subject' => '', 'body' => ''];
    }

    /**
     * The configured subject/body for a (confsubmissions, notiftype) pair, or
     * default_template()'s fallback if unset/blank.
     *
     * @param int $confsubmissionsid The confsubmissions instance id
     * @param string $notiftype One of self::NOTIF_TYPES
     * @return array{subject: string, body: string, bodyformat: int}
     */
    public static function get_template(int $confsubmissionsid, string $notiftype): array {
        global $DB;

        $template = $DB->get_record('confsubmissions_notiftemplate', [
            'confsubmissions' => $confsubmissionsid,
            'notiftype'       => $notiftype,
        ]);

        $default = self::default_template($notiftype);

        $subject = ($template && trim((string) $template->subject) !== '') ? $template->subject : $default['subject'];
        $body = ($template && trim((string) $template->body) !== '') ? $template->body : $default['body'];
        $bodyformat = $template->bodyformat ?? FORMAT_HTML;

        return ['subject' => $subject, 'body' => $body, 'bodyformat' => (int) $bodyformat];
    }

    /**
     * Whether a stored body format is plain text, the only format whose body is escaped as a
     * whole; every other format (HTML, Moodle auto-format, Markdown) is rendered to HTML. The
     * FORMAT_* constants are strings ('1' for HTML, lib/weblib.php) while the database and
     * get_template() give an int, so a strict comparison with a constant is always false: it
     * escaped every HTML template and the email showed literal <p> and <div> tags (owner,
     * 2026-12-13).
     *
     * @param int|string $format The body format
     * @return bool
     */
    public static function is_plain($format): bool {
        return (int) $format === (int) FORMAT_PLAIN;
    }

    /**
     * Substitutes every `[[name]]` placeholder in $text with its value in $context,
     * or '' if $context has no entry for that name -- same "drop what's not
     * recognised" convention as mod_confcheckin\local\placeholder::render().
     *
     * @param string $text The subject or body text
     * @param array $context Placeholder name => replacement value
     * @return string
     */
    public static function render(string $text, array $context): string {
        return preg_replace_callback(
            '/\[\[(\w+)\]\]/',
            static fn (array $matches): string => $context[$matches[1]] ?? '',
            $text
        );
    }

    /**
     * Notifies every real (userid-backed) speaker on a submission that it has been
     * made -- a manually-entered co-presenter with no userid is never notified,
     * since there is no Moodle account to message, and nor is a speaker who has
     * blocked the submitter.
     *
     * @param int $submissionid The confsubmissions_submission id
     * @return void
     */
    public static function notify_submission_created(int $submissionid): void {
        $submission = api::get_submission($submissionid);
        if (!$submission) {
            return;
        }

        global $DB;
        $confsubmissions = $DB->get_record('confsubmissions', ['id' => $submission->confsubmissions]);
        if (!$confsubmissions || !$confsubmissions->notificationsenabled) {
            return;
        }

        $template = self::get_template((int) $confsubmissions->id, 'created');
        $course = get_course((int) $confsubmissions->course);
        $cm = get_coursemodule_from_instance('confsubmissions', (int) $confsubmissions->id, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return;
        }
        $modulecontext = \context_module::instance($cm->id);

        foreach (api::get_speakers($submissionid) as $speaker) {
            if (empty($speaker->userid)) {
                continue;
            }
            $touser = \core_user::get_user((int) $speaker->userid);
            if (!$touser || $touser->deleted) {
                continue;
            }
            // The submitter chose these speakers: one who has blocked the submitter is not
            // messaged on their behalf (2026-12-05 preflight 7h).
            if (
                (int) $touser->id !== (int) $submission->userid
                && \core_message\api::is_blocked((int) $touser->id, (int) $submission->userid)
            ) {
                continue;
            }

            // Two placeholder contexts: raw (filtered but unescaped) for the plain-text
            // subject and any FORMAT_PLAIN body -- both get escaped exactly once at
            // their own output boundary -- and an HTML-escaped one for a FORMAT_HTML
            // body, which is sent verbatim as fullmessagehtml. Substituting escaped
            // values everywhere put literal entities ("D&#39;Arcy") in subjects.
            $rawcontext = [
                'fullname'        => format_string(fullname($touser), true, ['escape' => false]),
                'submissiontitle' => format_string($submission->title, true, ['escape' => false]),
                'coursename'      => format_string($course->fullname, true, ['escape' => false]),
            ];
            $bodycontext = self::is_plain($template['bodyformat']) ? $rawcontext : array_map('s', $rawcontext);

            self::send(
                $touser,
                'submissioncreated',
                self::render($template['subject'], $rawcontext),
                self::render($template['body'], $bodycontext),
                $template['bodyformat'],
                (int) $confsubmissions->course,
                $modulecontext
            );
        }
    }

    /**
     * Notifies every organiser (holders of mod/confsubmissions:editany --
     * editingteachers and managers by default) in the submission's own activity
     * that it has been withdrawn -- NOT the speakers themselves, per the
     * explicit request.
     *
     * @param int $submissionid The confsubmissions_submission id
     * @return void
     */
    public static function notify_submission_withdrawn(int $submissionid): void {
        $submission = api::get_submission($submissionid);
        if (!$submission) {
            return;
        }

        global $DB;
        $confsubmissions = $DB->get_record('confsubmissions', ['id' => $submission->confsubmissions]);
        if (!$confsubmissions || !$confsubmissions->notificationsenabled) {
            return;
        }

        $template = self::get_template((int) $confsubmissions->id, 'withdrawn');
        $course = get_course((int) $confsubmissions->course);
        $submitter = \core_user::get_user((int) $submission->userid);

        // Raw vs HTML-escaped contexts: see notify_submission_created()'s comment.
        $rawcontext = [
            'submissiontitle'   => format_string($submission->title, true, ['escape' => false]),
            'submitterfullname' => $submitter ? format_string(fullname($submitter), true, ['escape' => false]) : '',
            'coursename'        => format_string($course->fullname, true, ['escape' => false]),
        ];
        $bodycontext = self::is_plain($template['bodyformat']) ? $rawcontext : array_map('s', $rawcontext);

        // Recipients are resolved by capability, not by the 'editingteacher' role
        // shortname: a site that renamed or removed that role would previously hit
        // the get_field() MUST_EXIST exception here -- fatal to the submitter's own
        // Withdraw action, since it propagated out of api::set_status() AFTER the
        // status write. mod/confsubmissions:editany is held by the editingteacher
        // and manager archetypes (db/access.php), so the default-role behaviour is
        // unchanged, and custom organiser roles granted that capability are now
        // included too. Checked against the module's own context so module-level
        // role overrides are respected.
        $cm = get_coursemodule_from_instance('confsubmissions', (int) $confsubmissions->id, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return;
        }
        $modulecontext = \context_module::instance($cm->id);
        $organisers = get_users_by_capability($modulecontext, 'mod/confsubmissions:editany', 'u.id');

        foreach ($organisers as $organiser) {
            // Capability users come back as trimmed-down objects (only the fields
            // the query selects), not a full user record -- message_send() needs
            // the latter (it otherwise re-fetches the full record itself, but not
            // before triggering a "Necessary properties missing" debugging()
            // notice).
            $touser = \core_user::get_user((int) $organiser->id);
            if (!$touser || $touser->deleted) {
                continue;
            }

            self::send(
                $touser,
                'submissionwithdrawn',
                self::render($template['subject'], $rawcontext),
                self::render($template['body'], $bodycontext),
                $template['bodyformat'],
                (int) $confsubmissions->course,
                $modulecontext
            );
        }
    }

    /**
     * Builds and sends one \core\message\message via message_send() -- the popup
     * output is enabled by default for both message providers registered in
     * db/messages.php, and the email output additionally defaults ON (see that
     * file), which is what makes "sent by email as well by default" free: no
     * bespoke mailer, just message_send() plus that default-output config.
     *
     * @param \stdClass $touser The recipient user record
     * @param string $messagename One of the providers registered in db/messages.php
     * @param string $subject Already placeholder-rendered
     * @param string $body Already placeholder-rendered
     * @param int $bodyformat The body's FORMAT_* value
     * @param int $courseid The course id, used to build the contexturl
     * @param \context $context The activity's context, for format_text()
     * @return void
     */
    private static function send(
        \stdClass $touser,
        string $messagename,
        string $subject,
        string $body,
        int $bodyformat,
        int $courseid,
        \context $context
    ): void {
        // Plain text is escaped as a whole; every other format is rendered (and cleaned) to
        // HTML. Placeholder values in a non-plain body were already escaped once.
        $bodyhtml = self::is_plain($bodyformat)
            ? nl2br(s($body))
            : format_text($body, $bodyformat, ['context' => $context, 'noclean' => false]);

        $message = new \core\message\message();
        $message->component = 'mod_confsubmissions';
        $message->name = $messagename;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $touser;
        $message->subject = $subject;
        $message->fullmessageformat = FORMAT_HTML;
        $message->fullmessage = html_to_text($bodyhtml);
        $message->fullmessagehtml = $bodyhtml;
        $message->smallmessage = $subject;
        $message->notification = 1;
        $message->contexturl = (new \moodle_url('/course/view.php', ['id' => $courseid]))->out(false);
        $message->contexturlname = get_string('pluginname', 'mod_confsubmissions');

        // Message_send() can fail (e.g. the site's mail transport isn't configured, a
        // real and common misconfiguration this plugin has no control over) via a
        // debugging() call that some error-handler configurations convert into a
        // thrown exception -- fatal if uncaught, as it is here, from edit.php/
        // set_status() right before their own redirect() call. A submitter's own
        // real action (submitting, withdrawing) must never be broken by a
        // best-effort notification failing to send, so any failure here is caught
        // and swallowed rather than allowed to propagate. Caught live (a real 500,
        // not just a theoretical risk) via the sibling issue in
        // \mod_confprogram\local\notifier::send() -- see that method's docblock.
        // Deliberately does not call debugging() to record the failure: debugging()
        // is the very function whose exception-conversion this catch block exists to
        // survive, so calling it again here risks the same fatal exception all over
        // again.
        try {
            message_send($message);
        } catch (\Throwable $e) {
            // phpcs:ignore moodle.PHP.ForbiddenFunctions.FoundWithAlternative
            error_log('mod_confsubmissions notification send failed: ' . $e->getMessage());
        }
    }
}
