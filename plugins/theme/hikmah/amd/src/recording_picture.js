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
 * Hides the empty bars that BigBlueButton films around the slides and the teacher.
 *
 * BigBlueButton puts the slides on the left on blue-grey (a shared screen on white) and the camera on the right on white.
 * The arrangement changes during a class, so the picture is looked at while it plays. When in doubt nothing is hidden.
 *
 * @module     theme_hikmah/recording_picture
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const WIDTH = 320;
const HEIGHT = 180;
const RADIUS = 10;
// Where the camera starts, as a share of the width: beside slides, and beside a shared screen.
const SLIDES = 0.75;
const SCREEN = 0.8125;

const isSlate = (r, g, b) => Math.abs(r - 0xe0) <= 8 && Math.abs(g - 0xe6) <= 8 && Math.abs(b - 0xec) <= 8;
const isWhite = (r, g, b) => Math.min(r, g, b) >= 250;

/**
 * Finds the parts of a picture that hold something.
 *
 * @param {{data: Uint8ClampedArray, width: Number, height: Number}} image
 * @return {{blank: Boolean, parts: Array}} parts are [x, y, width, height] from 0 to 1; empty means show everything
 */
export const detect = ({data, width, height}) => {
    const all = (x0, y0, x1, y1, test) => {
        for (let y = y0; y < y1; y++) {
            for (let x = x0; x < x1; x++) {
                const i = (y * width + x) * 4;
                if (!test(data[i], data[i + 1], data[i + 2])) {
                    return false;
                }
            }
        }
        return true;
    };
    const run = (max, test) => {
        let n = 0;
        while (n < max && test(n)) {
            n++;
        }
        return n;
    };
    const bars = (x0, x1, test) => {
        const top = run(height, (n) => all(x0, n, x1, n + 1, test));
        const bottom = run(height - top, (n) => all(x0, height - 1 - n, x1, height - n, test));
        return {top, bottom, even: top > 2 && Math.abs(top - bottom) <= 2};
    };
    // One cell further in, so no thin line of the bar is left.
    const part = (x0, y0, x1, y1) => [(x0 + 1) / width, (y0 + 1) / height, (x1 - x0 - 2) / width, (y1 - y0 - 2) / height];

    if (all(0, 0, width, height, isWhite)) {
        return {blank: true, parts: []};
    }

    // What is shown between x0 and x1 without its bars, or null when it has none.
    const slides = (x0, x1, test) => {
        const rows = bars(x0, x1, test);
        if (rows.even) {
            return part(x0, rows.top, x1, height - rows.bottom);
        }
        const left = run(x1 - x0, (n) => all(x0 + n, 0, x0 + n + 1, height, test));
        const right = run(x1 - x0 - left, (n) => all(x1 - 1 - n, 0, x1 - n, height, test));
        return left > 2 && Math.abs(left - right) <= 2 ? part(x0 + left, 0, x1 - right, height) : null;
    };

    for (const split of [SLIDES, SCREEN].map((share) => Math.round(width * share))) {
        // The cell on the border mixes both sides.
        const camera = bars(split + 1, width, isWhite);
        const left = slides(0, split - 1, isSlate);
        if (left && camera.top === height) {
            return {blank: false, parts: [left]};
        }
        if (camera.even) {
            // White around the left side, or nothing, is only trusted next to the exact shape of a camera (16:9 or 4:3).
            const shape = (width - split) / (height - camera.top - camera.bottom);
            if (left || Math.abs(shape - 16 / 9) < 0.1 || Math.abs(shape - 4 / 3) < 0.07) {
                return {blank: false, parts: [
                    left || slides(0, split - 1, isWhite) || part(0, 0, split - 1, height),
                    part(split + 1, camera.top, width, height - camera.bottom),
                ]};
            }
        }
    }
    const whole = slides(0, width, isSlate);
    return {blank: false, parts: whole ? [whole] : []};
};

/**
 * Keeps the bars of a playing video hidden.
 *
 * @param {HTMLVideoElement} video
 * @param {Function} onBlank called with true while the picture is empty (white), false otherwise
 * @return {Function} stops it and shows the whole picture
 */
export const init = (video, onBlank) => {
    const canvas = document.createElement('canvas');
    canvas.width = WIDTH;
    canvas.height = HEIGHT;
    const context = canvas.getContext('2d', {willReadFrequently: true});
    let parts = [];
    let path = '';

    const draw = () => {
        const scale = Math.min(video.clientWidth / video.videoWidth, video.clientHeight / video.videoHeight);
        const w = video.videoWidth * scale;
        const h = video.videoHeight * scale;
        const left = (video.clientWidth - w) / 2;
        const top = (video.clientHeight - h) / 2;
        const r = RADIUS;
        const corners = parts.map(([x, y, pw, ph]) => {
            const across = (pw * w - 2 * r).toFixed(1);
            const down = (ph * h - 2 * r).toFixed(1);
            return `M${(left + x * w + r).toFixed(1)} ${(top + y * h).toFixed(1)}h${across}a${r} ${r} 0 0 1 ${r} ${r}v${down}` +
                `a${r} ${r} 0 0 1 -${r} ${r}h-${across}a${r} ${r} 0 0 1 -${r} -${r}v-${down}a${r} ${r} 0 0 1 ${r} -${r}z`;
        });
        const next = corners.length ? `path("${corners.join('')}")` : '';
        if (next !== path) {
            path = next;
            video.style.clipPath = path;
        }
    };

    const look = () => {
        if (video.readyState < 2 || !video.videoWidth) {
            return;
        }
        try {
            context.drawImage(video, 0, 0, WIDTH, HEIGHT);
            const result = detect(context.getImageData(0, 0, WIDTH, HEIGHT));
            parts = result.parts;
            onBlank(result.blank);
            draw();
        } catch (error) {
            // The browser does not let us read the picture: show all of it.
            stop();
        }
    };

    const events = ['loadeddata', 'timeupdate', 'seeked'];
    const resize = new ResizeObserver(draw);
    const stop = () => {
        events.forEach((name) => video.removeEventListener(name, look));
        resize.disconnect();
        video.style.clipPath = '';
        onBlank(false);
    };
    events.forEach((name) => video.addEventListener(name, look));
    resize.observe(video);
    look();
    if (video.requestVideoFrameCallback) {
        video.requestVideoFrameCallback(look); // The first picture can be drawn a little after "loadeddata".
    }
    return stop;
};
