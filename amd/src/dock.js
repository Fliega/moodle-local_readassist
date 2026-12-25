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
 * Keeps the launcher and the capsule clear of other fixed controls in the same corner of the window.
 *
 * Places are found with hit tests, so nothing on the page has to be known by name and no document-wide observer runs.
 *
 * @module     local_readassist/dock
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {number} Space between the toolbar and the element below it, in pixels. */
const GAP = 8;

/** @type {number} Distance between two hit tests, in pixels; smaller than any usable control. */
const STEP = 20;

/** @type {number} How often to look for controls that were shown without a new element, in milliseconds. */
const INTERVAL = 5000;

/** @type {number} Time an element gets to slide into its place, in milliseconds. */
const TRANSITION = 600;

/** @type {number} Elements stacked in the corner that are looked at. */
const MAX_STACK = 4;

/**
 * Returns the positions to test between two edges, both included.
 *
 * @param {number} from First edge.
 * @param {number} to Last edge.
 * @returns {number[]}
 */
const steps = (from, to) => {
    const count = Math.max(1, Math.ceil((to - from) / STEP));
    return Array.from({length: count + 1}, (unused, index) => from + (to - from) * index / count);
};

/**
 * Returns the fixed element a node belongs to.
 *
 * @param {Element} node Node found by a hit test.
 * @returns {?Element}
 */
const fixedParent = (node) => {
    for (let element = node; element && element !== document.body; element = element.parentElement) {
        if (getComputedStyle(element).position === 'fixed') {
            return element;
        }
    }
    return null;
};

/**
 * Moves the toolbar up while another fixed element is in its place.
 */
export class Dock {
    /**
     * Creates the dock.
     *
     * @param {HTMLElement} host Host element of the toolbar.
     * @param {HTMLElement[]} parts Launcher and capsule, of which one is shown at a time.
     */
    constructor(host, parts) {
        this.host = host;
        this.parts = parts;
        this.lift = 0;
        this.frame = null;
        this.settled = null;
        this.watched = new Set();
        this.spacer = null;
        this.sizes = window.ResizeObserver ? new ResizeObserver(() => this.queue()) : null;
    }

    /**
     * Starts watching the corner.
     *
     * @returns {void}
     */
    start() {
        window.addEventListener('resize', () => this.queue(), {passive: true});
        // Only the body itself is observed: its children, and its classes, which show and hide the sticky footer.
        new MutationObserver(() => {
            this.queue();
            clearTimeout(this.settled);
            this.settled = setTimeout(() => this.queue(), TRANSITION);
        }).observe(document.body, {childList: true, attributes: true, attributeFilter: ['class']});
        setInterval(() => {
            if (!document.hidden) {
                this.queue();
            }
        }, INTERVAL);
        this.queue();
    }

    /**
     * Checks the corner with the next frame.
     *
     * @returns {void}
     */
    queue() {
        if (this.frame === null) {
            this.frame = requestAnimationFrame(() => {
                this.frame = null;
                this.update();
            });
        }
    }

    /**
     * Sets the offset that keeps the visible part clear.
     *
     * @returns {void}
     */
    update() {
        const part = this.parts.find((element) => element.getClientRects().length > 0);
        if (!part) {
            return;
        }
        const rect = part.getBoundingClientRect();
        const top = rect.top + this.lift;
        const bottom = rect.bottom + this.lift;
        const found = new Set();
        let lift = 0;
        for (let i = 0; i < MAX_STACK; i++) {
            const obstacles = this.obstacles(rect.left, rect.right, top - lift, bottom - lift);
            if (!obstacles.length) {
                break;
            }
            obstacles.forEach((element) => found.add(element));
            lift = Math.ceil(bottom + GAP - Math.min(...obstacles.map((element) => element.getBoundingClientRect().top)));
        }
        // Without room above, the usual place is still the best one.
        if (top - lift < 0) {
            lift = 0;
        }
        this.watch(found);
        if (lift !== this.lift) {
            this.lift = lift;
            this.host.style.setProperty('--ra-lift', lift + 'px');
        }
        this.reserve(rect.left, rect.right, Math.ceil(window.innerHeight - top + lift + GAP));
    }

    /**
     * Keeps the controls of the page clear of the toolbar when they are scrolled into view.
     *
     * Keyboard focus and links scroll a control just inside the window, which would be below the toolbar. The page also
     * needs space at its end: most pages have a footer that is high enough, a quiz in a secure window does not.
     *
     * @param {number} left Left edge of the toolbar.
     * @param {number} right Right edge of the toolbar.
     * @param {number} height Height taken by the toolbar, measured from the bottom of the window.
     * @returns {void}
     */
    reserve(left, right, height) {
        const page = document.getElementById('page');
        const content = document.getElementById('region-main');
        if (!page || !content) {
            return;
        }
        const area = content.getBoundingClientRect();
        const beside = area.left >= right || area.right <= left;
        document.documentElement.style.scrollPaddingBottom = beside ? '' : height + 'px';
        // Pages with a sticky footer have their own space for it.
        if (page.classList.contains('hasstickyfooter')) {
            return;
        }
        const footer = document.getElementById('page-footer');
        const missing = height - (footer ? footer.getBoundingClientRect().height : 0);
        const space = beside ? 0 : Math.max(0, Math.ceil(missing));
        if (!this.spacer) {
            if (!space) {
                return;
            }
            this.spacer = document.createElement('div');
            this.spacer.className = 'local-readassist-end d-print-none flex-shrink-0';
            this.spacer.setAttribute('aria-hidden', 'true');
            page.append(this.spacer);
        }
        this.spacer.style.height = space + 'px';
    }

    /**
     * Returns the fixed elements inside an area of the window. Drawers, dialogues and other tall elements do not count.
     *
     * @param {number} left Left edge.
     * @param {number} right Right edge.
     * @param {number} top Upper edge.
     * @param {number} bottom Lower edge.
     * @returns {Element[]}
     */
    obstacles(left, right, top, bottom) {
        const found = new Set();
        const seen = new Set([this.host]);
        steps(top, bottom).forEach((y) => steps(left, right).forEach((x) => {
            document.elementsFromPoint(x, y).forEach((node) => {
                if (seen.has(node)) {
                    return;
                }
                seen.add(node);
                const element = fixedParent(node);
                if (element && element.getBoundingClientRect().height < window.innerHeight / 3) {
                    found.add(element);
                }
            });
        }));
        return [...found];
    }

    /**
     * Follows the size of the elements in the corner, which also tells when one of them is gone.
     *
     * @param {Set<Element>} elements Elements in the corner.
     * @returns {void}
     */
    watch(elements) {
        if (!this.sizes) {
            return;
        }
        this.watched.forEach((element) => {
            if (!elements.has(element)) {
                this.sizes.unobserve(element);
            }
        });
        elements.forEach((element) => {
            if (!this.watched.has(element)) {
                this.sizes.observe(element);
            }
        });
        this.watched = elements;
    }
}
