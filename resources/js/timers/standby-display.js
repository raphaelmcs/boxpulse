import {applyTextStyle} from '../workout-text.js';
import {largestFittingFont} from './adaptive-content.js';
import {setText} from './presentation-board.js';

export class StandbyDisplay {
    constructor(root, screen) {
        this.root = root;
        this.screen = screen;
        this.technique = screen.querySelector('[data-standby-technique]');
        this.title = screen.querySelector('[data-standby-technique-title]');
        this.clock = screen.querySelector('[data-standby-clock]');
        this.logo = screen.querySelector('[data-standby-logo]');
        this.name = screen.querySelector('[data-standby-name]');
        this.logo.addEventListener('load', () => this.showLogo(this.logo.naturalWidth > 0));
        this.logo.addEventListener('error', () => this.showLogo(false));

        this.observer = new ResizeObserver(() => this.fitName());
        this.observer.observe(root);
        document.fonts?.ready.then(() => this.fitName());
    }

    show(snapshot, boxStandby = false) {
        const active = boxStandby || snapshot?.tv_standby === true;
        const skill = boxStandby
            ? snapshot?.box?.standby_technique
            : snapshot?.timers.find(timer => timer.block_type === 'skill');
        if (this.screen.hidden === !active && (!active || this.techniqueId === skill?.id)) return;

        this.screen.hidden = !active;
        this.root.dataset.tvStandby = String(active);
        if (!active) return;

        this.techniqueId = skill?.id;
        const title = skill?.title?.trim() ?? '';
        this.technique.hidden = !title;
        setText(this.title, title);
        applyTextStyle(this.title, skill?.text_style?.title);
        this.fitName();
    }

    get scale() {
        return Math.max(.65, Math.min(this.root.clientWidth / 1920, this.root.clientHeight / 1080));
    }

    updateName(name) {
        if (this.name.textContent !== name) {
            setText(this.name, name);
            this.fitName();
        }
    }

    fitName() {
        if (this.screen.hidden || this.name.hidden) return;
        const scale = this.scale;
        const setSize = size => this.name.style.setProperty('--standby-name-font', `${size}px`);
        const size = largestFittingFont(Math.ceil(22 * scale), Math.floor(86 * scale), candidate => {
            setSize(candidate);
            return this.name.scrollHeight <= this.name.clientHeight + 1;
        });
        setSize(size ?? Math.ceil(22 * scale));
    }

    updateClock(value) {
        setText(this.clock, value);
        this.clock.dateTime = value;
    }

    updateLogo(url) {
        if (this.logo.getAttribute('src') === url) return;
        this.showLogo(false);
        if (url) this.logo.src = url;
        else this.logo.removeAttribute('src');
    }

    showLogo(visible) {
        this.logo.hidden = !visible;
        this.name.hidden = visible;
        if (!visible) this.fitName();
    }
}
