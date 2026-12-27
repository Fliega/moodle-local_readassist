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
 * The launcher is on every page, so it also keeps off the buttons, links and fields that scroll with the page. The capsule
 * does not: it is open because somebody uses it, and it is as wide as the text on a phone.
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

/** @type {string} What people click, tap, type into or drag. */
const CONTROLS = [
    'a[href]', 'button', 'input', 'select', 'textarea', 'summary', 'label', 'iframe', 'object', 'embed', 'canvas', 'audio',
    'video', '[contenteditable]:not([contenteditable="false"])', '[draggable="true"]', '[role="button"]', '[role="link"]',
    '[role="checkbox"]', '[role="radio"]', '[role="switch"]', '[role="tab"]', '[role="menuitem"]', '[role="option"]',
    '[role="slider"]', '[role="textbox"]', '[role="combobox"]', '[tabindex]:not([tabindex^="-"])',
].join(',');

/** @type {number} Distance between the hit tests for controls, in pixels; a checkbox is 14 pixels wide. */
const CELL = 12;

/** @type {string} Controls that may fill the window: covering a part of them is only better avoided. */
const AREAS = 'textarea, iframe, object, embed, canvas, video, [contenteditable]:not([contenteditable="false"])';

/** @type {number} Space between the launcher and the edge of the window, as in the styles. */
const MARGIN = 16;

/** @type {number} How far up the launcher may go for the small shape without text, in pixels. */
const COMPACT_COST = 60;

/** @type {number} How far up the launcher may go before it takes the other side of the window, in pixels. */
const SIDE_COST = 160;

/** @type {number} Time without scrolling after which the launcher looks for a place, in milliseconds. */
const SETTLE = 150;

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
 * Returns the parent of an element, out of a shadow root as well.
 *
 * @param {Element} element Element.
 * @returns {?Element}
 */
const parentOf = (element) => element.parentElement || element.getRootNode().host || null;

/**
 * Returns the fixed element a node belongs to, or else the sticky one: a bar that sticks to the edge covers as much.
 *
 * @param {Element} node Node found by a hit test.
 * @returns {?Element}
 */
const fixedParent = (node) => {
    let sticky = null;
    for (let element = node; element && element !== document.body; element = parentOf(element)) {
        const position = getComputedStyle(element).position;
        if (position === 'fixed') {
            return element;
        }
        sticky = sticky || (position === 'sticky' ? element : null);
    }
    return sticky;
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
        this.launcher = parts[0];
        this.lift = 0;
        this.scrolling = null;
        this.checking = false;
        this.opened = null;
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
        // Menus, drawers and folded parts of the page open after a click or a key; the focus may move below the launcher.
        ['click', 'focusin'].forEach((name) => document.addEventListener(name, () => {
            this.queue();
            clearTimeout(this.opened);
            this.opened = setTimeout(() => this.queue(), TRANSITION);
        }, {passive: true}));
        document.addEventListener('scroll', () => this.scrolled(), {passive: true, capture: true});
        if (this.sizes) {
            this.sizes.observe(document.body);
        }
        setInterval(() => {
            if (!document.hidden) {
                this.queue();
            }
        }, INTERVAL);
        this.update();
    }

    /**
     * Takes the launcher off a control that was scrolled below it, and looks for a place when the page stands still.
     *
     * Without this the launcher would jump along with every line of a list. Where it covers nothing, it stays.
     *
     * @returns {void}
     */
    scrolled() {
        if (!this.checking) {
            this.checking = true;
            requestAnimationFrame(() => {
                this.checking = false;
                if (this.scrolling !== null && !this.launcher.matches(':focus')
                        && this.weigh(this.launcher.getBoundingClientRect(), new Map(), new Map()) >= 1) {
                    this.launcher.classList.add('ra-away');
                }
            });
        }
        clearTimeout(this.scrolling);
        this.scrolling = setTimeout(() => {
            this.scrolling = null;
            this.update();
        }, SETTLE);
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
        if (part === this.launcher) {
            this.place();
            return;
        }
        const found = new Set();
        const rect = part.getBoundingClientRect();
        const usual = {left: rect.left, right: rect.right, top: rect.top + this.lift, bottom: rect.bottom + this.lift};
        const lift = this.above(usual, found);
        this.watch(found);
        this.raise(lift);
        this.reserve(usual.left, usual.right, Math.ceil(window.innerHeight - usual.top + lift + GAP));
    }

    /**
     * Moves the toolbar up from its usual place.
     *
     * @param {number} lift Distance in pixels.
     * @returns {void}
     */
    raise(lift) {
        if (lift !== this.lift) {
            this.lift = lift;
            this.host.style.setProperty('--ra-lift', lift + 'px');
        }
    }

    /**
     * Returns how far an area has to move up to be clear of the fixed elements in it.
     *
     * @param {{left: number, right: number, top: number, bottom: number}} area Area of the window.
     * @param {Set<Element>} found Collects the fixed elements.
     * @returns {number}
     */
    above(area, found) {
        let lift = 0;
        for (let i = 0; i < MAX_STACK; i++) {
            const obstacles = this.obstacles(area.left, area.right, area.top - lift, area.bottom - lift);
            if (!obstacles.length) {
                break;
            }
            obstacles.forEach((element) => found.add(element));
            lift = Math.ceil(area.bottom + GAP
                - Math.min(...obstacles.map((element) => element.getBoundingClientRect().top)));
        }
        // Without room above, the usual place is still the best one.
        return area.top - lift < 0 ? 0 : lift;
    }

    /**
     * Puts the launcher on the nearest place where it covers no control.
     *
     * That is its usual corner on most pages. Else it goes up a little, gets smaller, stands beside an open drawer or takes
     * the other corner. On a page that is full of controls the place that covers least is used.
     *
     * @returns {void}
     */
    place() {
        // The page below a dialogue cannot be used, and the launcher is below the dialogue as well.
        if (document.body.classList.contains('modal-open')) {
            return;
        }
        const classes = this.launcher.classList;
        const measure = () => {
            const rect = this.launcher.getBoundingClientRect();
            return {left: rect.left, right: rect.right, top: rect.top + this.lift, bottom: rect.bottom + this.lift};
        };
        this.host.style.setProperty('--ra-shift', '0px');
        classes.remove('ra-end', 'ra-compact');
        const usual = measure();
        classes.add('ra-compact');
        const small = measure();

        const found = new Set();
        const lift = this.above(usual, found);
        const places = this.places(usual, small, lift, found);
        const points = new Map();
        const nodes = new Map();
        let best = null;
        for (const place of places) {
            const weight = this.weigh(place, points, nodes);
            if (!best || weight < best.weight) {
                best = {place, weight};
            }
            if (!weight) {
                break;
            }
        }

        classes.toggle('ra-end', best.place.end);
        classes.toggle('ra-compact', best.place.compact);
        classes.remove('ra-away');
        this.host.style.setProperty('--ra-shift', best.place.shift + 'px');
        this.watch(found);
        this.raise(best.place.lift);
        this.reserve(usual.left, usual.right, Math.ceil(window.innerHeight - usual.top + lift + GAP));
    }

    /**
     * Lists the places for the launcher in the lower half of the window, nearest first.
     *
     * @param {{left: number, right: number, top: number, bottom: number}} usual Usual place.
     * @param {{left: number, right: number, top: number, bottom: number}} small Usual place in the small shape.
     * @param {number} lift Distance that clears the fixed elements in the usual place.
     * @param {Set<Element>} found Collects the fixed elements in the other corner.
     * @returns {object[]}
     */
    places(usual, small, lift, found) {
        const width = document.documentElement.clientWidth;
        const rtl = getComputedStyle(this.launcher).direction === 'rtl';
        const list = [];
        const add = (shape, compact, end, shift, from, cost) => {
            const move = rtl ? -shift : shift;
            const left = end ? width - shape.right : shape.left + move;
            const right = end ? width - shape.left : shape.right + move;
            for (let up = from; up === from || shape.top - up > window.innerHeight / 2; up += CELL) {
                list.push({
                    left, right, top: shape.top - up, bottom: shape.bottom - up, lift: up, compact, end, shift,
                    cost: cost + up - from,
                });
            }
        };
        const mirrored = {left: width - usual.right, right: width - usual.left, top: usual.top, bottom: usual.bottom};
        const drawer = this.drawer(usual, lift, rtl, width);
        [[usual, false, 0], [small, true, COMPACT_COST]].forEach(([shape, compact, cost]) => {
            add(shape, compact, false, 0, lift, cost);
            if (drawer) {
                add(shape, compact, false, drawer, lift, cost + SIDE_COST / 2);
            }
        });
        const other = this.above(mirrored, found);
        add(usual, false, true, 0, other, SIDE_COST);
        add(small, true, true, 0, other, SIDE_COST + COMPACT_COST);
        return list.sort((a, b) => a.cost - b.cost);
    }

    /**
     * Returns how far the launcher has to move aside to stand next to an open drawer.
     *
     * @param {{left: number, right: number, top: number, bottom: number}} usual Usual place.
     * @param {number} lift Distance that clears the fixed elements in the usual place.
     * @param {boolean} rtl Whether the page runs from right to left.
     * @param {number} width Width of the window.
     * @returns {number} 0 without a drawer, or when it leaves no room.
     */
    drawer(usual, lift, rtl, width) {
        const node = document.elementsFromPoint(rtl ? usual.right - 1 : usual.left + 1, usual.top - lift)
            .find((element) => element !== this.host);
        const element = node ? fixedParent(node) : null;
        if (!element) {
            return 0;
        }
        const rect = element.getBoundingClientRect();
        const taken = Math.ceil(rtl ? width - rect.left : rect.right);
        return taken + usual.right - usual.left + 2 * MARGIN > width ? 0 : taken;
    }

    /**
     * Returns how much of the controls of the page lies in an area of the window.
     *
     * @param {{left: number, right: number, top: number, bottom: number}} area Area.
     * @param {Map<string, number>} points Weights of the points tested before.
     * @param {Map<Element, number>} nodes Weights of the elements found before.
     * @returns {number} 0 when it is free, 1 and more when a control is covered, between them on a tall area such as an editor.
     */
    weigh(area, points, nodes) {
        let covered = 0;
        let areas = 0;
        let count = 0;
        for (let y = Math.floor(area.top / CELL) * CELL; y < area.bottom + CELL; y += CELL) {
            for (let x = Math.floor(area.left / CELL) * CELL; x < area.right + CELL; x += CELL) {
                const key = x + ',' + y;
                if (!points.has(key)) {
                    points.set(key, this.weighPoint(x, y, nodes));
                }
                const weight = points.get(key);
                count++;
                covered += weight === 1 ? 1 : 0;
                areas += weight;
            }
        }
        return covered || areas / (count + 1);
    }

    /**
     * Returns the weight of one point of the window.
     *
     * @param {number} x Horizontal position.
     * @param {number} y Vertical position.
     * @param {Map<Element, number>} nodes Weights of the elements found before.
     * @returns {number} 1 on a control, 0.5 on a tall area such as an editor, else 0.
     */
    weighPoint(x, y, nodes) {
        let node = document.elementsFromPoint(x, y).find((element) => element !== this.host);
        if (!node) {
            return 0;
        }
        if (node.shadowRoot) {
            const root = node.shadowRoot;
            node = root.elementsFromPoint(x, y).find((element) => root.contains(element)) || node;
        }
        if (!nodes.has(node)) {
            const small = (element) => element.getBoundingClientRect().height < window.innerHeight / 3;
            let control = node;
            while (control && !control.matches(CONTROLS)) {
                control = parentOf(control);
            }
            const fixed = fixedParent(node);
            let weight = 0;
            if ((control && small(control)) || (fixed && small(fixed))) {
                weight = 1;
            } else if (control && control.matches(AREAS)) {
                weight = 0.5;
            }
            nodes.set(node, weight);
        }
        return nodes.get(node);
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
