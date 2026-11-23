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

import {getString} from 'core/str';

/**
 * Live character/word counter for the submission form's title and abstract
 * fields.
 *
 * Counting logic is UX-only here and must stay in sync with the authoritative
 * server-side check in \mod_confsubmissions\local\limits (same ZENKAKU ranges):
 * the character limit counts full-width (Zenkaku) characters only, and the word
 * limit counts words of half-width text (English, romaji) only -- full-width
 * characters act as separators and a token counts only if it has a letter or digit.
 *
 * 2026-07-09: a field may now have a word limit, a character limit, both, or
 * neither, independently (0 means unlimited for that one) -- the counter
 * shows both counts at once and highlights whichever one is exceeded, rather
 * than assuming exactly one "mode" per field.
 *
 * @module     mod_confsubmissions/limitcounter
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Full-width (Zenkaku) characters, as \mod_confsubmissions\local\limits::ZENKAKU.
 *
 * @type {String}
 */
const ZENKAKU = '\\u{1100}-\\u{115F}\\u{2E80}-\\u{303E}\\u{3041}-\\u{33FF}\\u{3400}-\\u{4DBF}\\u{4E00}-\\u{9FFF}'
    + '\\u{A000}-\\u{A4CF}\\u{AC00}-\\u{D7A3}\\u{F900}-\\u{FAFF}\\u{FE30}-\\u{FE4F}\\u{FF01}-\\u{FF60}'
    + '\\u{FFE0}-\\u{FFE6}\\u{20000}-\\u{3FFFD}';

/**
 * Counts the length of a value: full-width characters, or half-width words.
 *
 * @param {String} value The text to measure
 * @param {String} limitType Either "chars" or "words"
 * @return {Number} The character or word count
 */
const count = (value, limitType) => {
    if (limitType === 'words') {
        return value.replace(new RegExp(`[${ZENKAKU}]`, 'gu'), ' ')
            .trim()
            .split(/\s+/u)
            .filter((part) => /[\p{L}\p{N}]/u.test(part))
            .length;
    }

    return (value.match(new RegExp(`[${ZENKAKU}]`, 'gu')) || []).length;
};

/**
 * Creates (or returns the existing) counter <span> immediately after a field.
 *
 * @param {HTMLElement} field The input/textarea element being counted
 * @param {String} fieldId The field's id, used to derive the counter's id
 * @return {HTMLElement} The counter span
 */
const getOrCreateCounterElement = (field, fieldId) => {
    const counterId = `${fieldId}_limitcounter`;
    let counter = document.getElementById(counterId);

    if (!counter) {
        counter = document.createElement('span');
        counter.id = counterId;
        counter.classList.add('form-text', 'small', 'mod_confsubmissions-limitcounter');
        field.insertAdjacentElement('afterend', counter);
    }

    return counter;
};

/**
 * Builds one metric's "N / limit unit" segment, with its own independent
 * exceeded/ok styling.
 *
 * @param {String} value The field's current text
 * @param {Number} maxvalue The configured limit for this metric; 0 means unlimited
 * @param {String} limitType Either "chars" or "words"
 * @param {String} unitLabel The already-loaded unit label (e.g. "words")
 * @return {{text: String, exceeded: Boolean}}
 */
const renderMetric = (value, maxvalue, limitType, unitLabel) => {
    const current = count(value, limitType);
    return {
        text: `${current} / ${maxvalue} ${unitLabel}`,
        exceeded: current > maxvalue,
    };
};

/**
 * Sets up a live character/word counter on a form field, showing whichever of
 * the two independent limits (maxwords, maxchars) are actually configured for
 * it (0 means unlimited, i.e. not shown).
 *
 * Skipped entirely (not called) by the form when BOTH configured limits for
 * that field are 0 (unlimited).
 *
 * @param {String} fieldId The id of the input/textarea element to watch
 * @param {Number} maxwords The configured word limit; 0 means unlimited/not shown
 * @param {Number} maxchars The configured character limit; 0 means unlimited/not shown
 */
export const init = (fieldId, maxwords, maxchars) => {
    const field = document.getElementById(fieldId);
    if (!field) {
        return;
    }

    const counter = getOrCreateCounterElement(field, fieldId);

    Promise.all([
        getString('limittype_words', 'mod_confsubmissions'),
        getString('limittype_chars', 'mod_confsubmissions'),
    ]).then(([wordsLabel, charsLabel]) => {
        const render = () => {
            const segments = [];
            let exceeded = false;

            if (maxwords > 0) {
                const metric = renderMetric(field.value, maxwords, 'words', wordsLabel);
                segments.push(metric.text);
                exceeded = exceeded || metric.exceeded;
            }
            if (maxchars > 0) {
                const metric = renderMetric(field.value, maxchars, 'chars', charsLabel);
                segments.push(metric.text);
                exceeded = exceeded || metric.exceeded;
            }

            counter.textContent = segments.join(' · ');
            counter.classList.toggle('text-danger', exceeded);
            counter.classList.toggle('text-muted', !exceeded);
        };

        field.addEventListener('input', render);
        render();

        return null;
    }).catch(() => {
        // If the strings fail to load, silently skip the live counter; server-side
        // validation still enforces the limit(s) regardless.
    });
};
