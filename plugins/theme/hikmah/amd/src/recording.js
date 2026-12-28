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
 * Plays a class recording in the classroom page and reports which parts were really played.
 *
 * @module     theme_hikmah/recording
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {getString} from 'core/str';
import {init as openInFrame} from 'theme_hikmah/classroom';
import {init as controls} from 'theme_hikmah/recording_controls';
import {init as hideBars} from 'theme_hikmah/recording_picture';

const SAVE_EVERY = 15000;
const MAX_SPEED = 2; // Faster playing is not credited (bbbext_hikmah watch::MAXSPEED).

/**
 * Runs the player.
 */
export const init = () => {
    const root = document.querySelector('[data-hk-classroom]');
    const video = root.querySelector('[data-hk-video]');
    const progress = root.querySelector('[data-hk-progress]');
    const needed = Number(video.dataset.needed);
    const stage = root.querySelector('[data-hk-stage]');
    let resumeAt = Number(video.dataset.position);
    let watched = 'watched' in video.dataset;
    let saving = false;

    // Everything played since the page opened, as [from, to]. The whole list is sent each time, so a lost request
    // is made good by the next one.
    const segments = [];
    let current = null;
    let unsaved = false;

    const track = () => {
        if (video.seeking || video.paused) {
            return;
        }
        if (!current) {
            current = {from: video.currentTime, to: video.currentTime};
            segments.push(current);
        }
        if (video.currentTime > current.to) {
            current.to = video.currentTime;
            unsaved = true;
        }
    };
    const cut = () => {
        current = null;
    };

    const save = async() => {
        if (saving || !unsaved) {
            return;
        }
        saving = true;
        unsaved = false;
        try {
            const result = await fetchMany([{
                methodname: 'bbbext_hikmah_save_watch',
                args: {
                    cmid: Number(video.dataset.cmid),
                    recordingid: Number(video.dataset.recordingid),
                    segments: segments.map(({from, to}) => ({from, to})),
                    // Finished: start from the beginning next time.
                    position: video.ended ? 0 : Math.floor(video.currentTime),
                },
            }])[0];
            watched = result.watched;
            if (progress) {
                progress.textContent = watched ? await getString('recording_counted', 'theme_hikmah')
                    : await getString('recording_progress', 'theme_hikmah', {percent: result.percent, needed});
            }
        } catch (error) {
            unsaved = true;
            if (progress && !watched) {
                progress.textContent = await getString('recording_notcounted', 'theme_hikmah');
            }
        }
        saving = false;
    };

    video.addEventListener('timeupdate', track);
    video.addEventListener('seeking', cut);
    video.addEventListener('pause', () => {
        cut();
        save();
    });
    video.addEventListener('ended', save);
    video.addEventListener('ratechange', () => {
        if (video.playbackRate > MAX_SPEED) {
            video.playbackRate = MAX_SPEED;
        }
    });
    document.addEventListener('visibilitychange', save);
    setInterval(save, SAVE_EVERY);

    const ready = () => {
        if (resumeAt > 10 && resumeAt < video.duration - 30) {
            video.currentTime = resumeAt;
        }
        root.setAttribute('data-state', 'live');
    };
    controls(stage, video);
    // Only a video that came with permission to read its picture can be looked at.
    let showBars = video.crossOrigin === null ? null
        : hideBars(video, (blank) => stage.toggleAttribute('data-blank', blank));

    // The file cannot be played here: open BigBlueButton's own page instead. It does not report what was watched.
    const fallback = () => {
        video.remove();
        stage.querySelectorAll('[data-hk-player]').forEach((part) => part.remove());
        root.querySelector('[data-hk-newtab]').hidden = false;
        if (progress && !watched) {
            getString('recording_notcounted', 'theme_hikmah').then((text) => {
                progress.textContent = text;
                return text;
            }).catch(() => null);
        }
        openInFrame();
    };
    const failed = () => {
        if (!showBars) {
            fallback();
            return;
        }
        // First try the plain address without reading the picture: the bars show, but the watching still counts.
        showBars();
        showBars = null;
        resumeAt = video.currentTime || resumeAt;
        video.removeAttribute('crossorigin');
        video.src = video.dataset.plain;
        video.addEventListener('loadedmetadata', ready, {once: true});
    };
    video.addEventListener('error', failed);
    if (video.error) {
        failed();
    } else if (video.readyState >= 1) {
        ready();
    } else {
        video.addEventListener('loadedmetadata', ready, {once: true});
    }
};
