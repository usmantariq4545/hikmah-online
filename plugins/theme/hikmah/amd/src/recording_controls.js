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
 * The buttons and the timeline of the recording player.
 *
 * @module     theme_hikmah/recording_controls
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const JUMP = 10;
const HIDE_AFTER = 3000;

/**
 * Seconds as 1:02:09 or 2:09.
 *
 * @param {Number} seconds
 * @return {String}
 */
const clock = (seconds) => {
    const s = Math.max(0, Math.floor(seconds || 0));
    const two = (n) => String(n).padStart(2, '0');
    const hours = Math.floor(s / 3600);
    const minutes = Math.floor(s / 60) % 60;
    return (hours ? hours + ':' + two(minutes) : minutes) + ':' + two(s % 60);
};

/**
 * Replaces the browser's own controls with ours.
 *
 * @param {HTMLElement} stage holds the video and the controls, and is what goes full screen
 * @param {HTMLVideoElement} video
 */
export const init = (stage, video) => {
    const bar = stage.querySelector('[data-hk-controls]');
    const find = (name) => stage.querySelector('[data-hk-' + name + ']');
    const plays = stage.querySelectorAll('[data-hk-play]');
    const seek = find('seek');
    const time = find('time');
    const mute = find('mute');
    const volume = find('volume');
    const speed = find('speed');
    const full = find('full');
    let dragging = false;
    let timer = 0;

    const relabel = (button, on) => {
        const label = on ? button.dataset.on : button.dataset.off;
        button.setAttribute('aria-label', label);
        button.title = label;
        button.toggleAttribute('data-active', on);
    };
    const fill = (range) => range.style.setProperty('--hk-fill', (100 * range.value / (range.max || 1)) + '%');
    const showTime = (at) => {
        time.textContent = clock(at) + ' / ' + clock(video.duration);
        seek.setAttribute('aria-valuetext', time.textContent);
        fill(seek);
    };

    const show = () => {
        stage.removeAttribute('data-idle');
        clearTimeout(timer);
        timer = setTimeout(() => {
            if (!video.paused && !dragging && !bar.querySelector(':focus-visible')) {
                stage.setAttribute('data-idle', '');
            }
        }, HIDE_AFTER);
    };
    const toggle = () => {
        if (video.paused) {
            video.play().catch(() => null);
        } else {
            video.pause();
        }
    };
    const jump = (seconds) => {
        video.currentTime = Math.min(Math.max(0, video.currentTime + seconds), video.duration || 0);
    };
    const toggleMute = () => {
        video.muted = !video.muted;
    };
    const toggleFull = () => {
        if (document.fullscreenElement) {
            document.exitFullscreen();
        } else if (stage.requestFullscreen) {
            stage.requestFullscreen().catch(() => null);
        } else {
            video.webkitEnterFullscreen(); // On the iPhone only the video itself can go full screen.
        }
    };

    plays.forEach((button) => button.addEventListener('click', toggle));
    stage.querySelectorAll('[data-hk-jump]').forEach((button) =>
        button.addEventListener('click', () => jump(Number(button.dataset.hkJump))));
    mute.addEventListener('click', toggleMute);
    full.addEventListener('click', toggleFull);
    full.hidden = !(document.fullscreenEnabled && stage.requestFullscreen) && !video.webkitEnterFullscreen;
    volume.addEventListener('input', () => {
        video.volume = Number(volume.value);
        video.muted = video.volume === 0;
    });
    speed.addEventListener('change', () => {
        video.playbackRate = Number(speed.value);
    });
    // Load the new place once the learner lets go, not at every step on the way.
    seek.addEventListener('input', () => {
        dragging = true;
        showTime(Number(seek.value));
    });
    seek.addEventListener('change', () => {
        dragging = false;
        video.currentTime = Number(seek.value);
    });

    // A mouse click on the picture plays or pauses; a tap shows or hides the buttons.
    // The parts of the video that are cut out do not get clicks, the backdrop behind them does. Safari's clicks do not say
    // whether they were a tap.
    let pointer = '';
    stage.addEventListener('pointerdown', (e) => {
        pointer = e.pointerType;
    });
    stage.addEventListener('click', (e) => {
        if (e.target !== video && !e.target.matches('[data-hk-backdrop]')) {
            return;
        }
        if (pointer !== 'touch') {
            toggle();
        } else if (stage.hasAttribute('data-idle') || video.paused) {
            show();
        } else {
            stage.setAttribute('data-idle', '');
        }
    });
    stage.addEventListener('pointermove', (e) => {
        if (e.pointerType !== 'touch') {
            show();
        }
    });
    bar.addEventListener('pointerdown', show);
    bar.addEventListener('focusin', show);

    document.addEventListener('keydown', (e) => {
        show(); // Hidden buttons cannot be reached with Tab.
        if (e.ctrlKey || e.metaKey || e.altKey || !stage.contains(video) || e.target.closest('select')) {
            return;
        }
        const onButton = e.target.closest('button, a');
        const actions = {
            ' ': onButton ? null : toggle,
            k: toggle,
            ArrowLeft: e.target === volume ? null : () => jump(-JUMP),
            ArrowRight: e.target === volume ? null : () => jump(JUMP),
            m: toggleMute,
            f: full.hidden ? null : toggleFull,
        };
        const action = actions[e.key.length === 1 ? e.key.toLowerCase() : e.key];
        if (action) {
            e.preventDefault();
            action();
        }
    });

    const playing = () => {
        plays.forEach((button) => relabel(button, !video.paused));
        stage.toggleAttribute('data-paused', video.paused);
        show();
    };
    const sound = () => {
        relabel(mute, video.muted || video.volume === 0);
        volume.value = video.muted ? 0 : video.volume;
        fill(volume);
    };
    const place = () => {
        if (!dragging) {
            seek.value = video.currentTime;
            showTime(video.currentTime);
        }
    };
    const length = () => {
        seek.max = Math.floor(video.duration) || 0;
        place();
    };
    ['play', 'pause', 'ended'].forEach((name) => video.addEventListener(name, playing));
    ['timeupdate', 'seeking'].forEach((name) => video.addEventListener(name, place));
    ['loadedmetadata', 'durationchange'].forEach((name) => video.addEventListener(name, length));
    video.addEventListener('volumechange', sound);
    video.addEventListener('ratechange', () => {
        speed.value = String(video.playbackRate);
    });
    ['waiting', 'seeking'].forEach((name) => video.addEventListener(name, () => stage.setAttribute('data-busy', '')));
    ['playing', 'seeked', 'canplay'].forEach((name) => video.addEventListener(name, () => stage.removeAttribute('data-busy')));
    document.addEventListener('fullscreenchange', () => relabel(full, !!document.fullscreenElement));

    video.controls = false;
    bar.hidden = false;
    find('bigplay').hidden = false;
    playing();
    sound();
    length();
};
