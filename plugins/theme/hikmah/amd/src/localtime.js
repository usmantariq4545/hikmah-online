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
 * Shows class dates and times in the visitor's own time zone. The server writes Pakistan time as the
 * fallback text of each [data-hk-localtime] element (data-start / data-end are Unix seconds); this
 * replaces it with the browser's time zone, and leaves it alone if Intl is not available.
 *
 * @module     theme_hikmah/localtime
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const lang = () => document.documentElement.lang || undefined;

/**
 * The text of one element, e.g. "8:00-9:00 PM GMT+4" or "Mon 14 Dec".
 *
 * @param {HTMLElement} el
 * @return {string}
 */
const render = (el) => {
    const start = new Date(Number(el.dataset.start) * 1000);
    const part = (formatter, date, type) => formatter.formatToParts(date).find((p) => p.type === type);
    if (el.dataset.hkLocaltime === 'date') {
        const f = new Intl.DateTimeFormat(lang(), {weekday: 'short', day: 'numeric', month: 'short',
            year: el.dataset.year ? 'numeric' : undefined});
        // Drop commas ("Mon, Dec 14" -> "Mon Dec 14") but keep the spaces around them.
        return f.formatToParts(start).map((p) => (p.type === 'literal' ? p.value.replace(/,/g, ' ') : p.value))
            .join('').replace(/\s+/g, ' ').trim();
    }
    const end = new Date(Number(el.dataset.end) * 1000);
    const f = new Intl.DateTimeFormat(lang(), {hour: 'numeric', minute: '2-digit'});
    let from = f.format(start);
    const to = f.format(end);
    const period = part(f, start, 'dayPeriod');
    if (period && period.value === (part(f, end, 'dayPeriod') || {}).value) {
        from = from.replace(period.value, '').trim();
    }
    const zone = part(new Intl.DateTimeFormat(lang(), {timeZoneName: 'short'}), start, 'timeZoneName');
    return from + '–' + to + (zone ? ' ' + zone.value : '');
};

/**
 * Rewrite every [data-hk-localtime] element in the visitor's time zone.
 */
export const init = () => {
    document.querySelectorAll('[data-hk-localtime]').forEach((el) => {
        try {
            const text = render(el);
            if (text) {
                el.textContent = text;
            }
        } catch (e) {
            // Keep the server's Pakistan-time text.
        }
    });
};
