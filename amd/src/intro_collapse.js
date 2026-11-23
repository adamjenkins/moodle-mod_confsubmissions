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

/**
 * Folds a long activity description to its first lines, with a "Show all" toggle.
 *
 * The description is shown in full until this runs, and stays in full when it is
 * not much longer than the folded height, so nothing is hidden for a single line.
 *
 * @module     mod_confsubmissions/intro_collapse
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';

/** @type {number} Lines shown while folded. */
const LINES = 10;

/** @type {string} Class that folds a region. */
const FOLDED = 'mod_confsubmissions-intro-folded';

/**
 * The region's line height in pixels.
 *
 * @param {HTMLElement} region
 * @return {number}
 */
const lineHeight = (region) => {
    const style = window.getComputedStyle(region);
    return parseFloat(style.lineHeight) || 1.5 * parseFloat(style.fontSize) || 24;
};

/**
 * Adds the toggle to one region when its content is longer than the folded height.
 *
 * @param {HTMLElement} region
 * @param {string} showall
 * @param {string} showless
 */
const setup = (region, showall, showless) => {
    if (region.dataset.foldReady) {
        return;
    }
    const line = lineHeight(region);
    const max = Math.round(LINES * line);
    if (region.scrollHeight <= max + 2 * line) {
        return;
    }
    region.dataset.foldReady = '1';

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-link p-0 mb-2 mod_confsubmissions-intro-toggle';
    button.setAttribute('aria-controls', region.id);

    const fold = (folded) => {
        region.classList.toggle(FOLDED, folded);
        region.style.maxHeight = folded ? max + 'px' : '';
        button.textContent = folded ? showall : showless;
        button.setAttribute('aria-expanded', folded ? 'false' : 'true');
    };
    button.addEventListener('click', () => fold(!region.classList.contains(FOLDED)));
    fold(true);
    region.after(button);
};

/**
 * Starts the module for every description region on the page.
 */
export const init = async() => {
    const regions = document.querySelectorAll('[data-region="mod_confsubmissions-intro"]');
    if (!regions.length) {
        return;
    }
    const [showall, showless] = await getStrings([
        {key: 'introshowall', component: 'mod_confsubmissions'},
        {key: 'introshowless', component: 'mod_confsubmissions'},
    ]);
    const run = () => regions.forEach((region) => setup(region, showall, showless));
    run();
    // Images can make a description long only once they have loaded.
    if (document.readyState !== 'complete') {
        window.addEventListener('load', run, {once: true});
    }
};
