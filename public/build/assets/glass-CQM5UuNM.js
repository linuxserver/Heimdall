import { t as _objectSpread2 } from "./objectSpread2-CCCaJXfr.js";
// node_modules/gridstack/dist/utils.js
/**
* utils.ts 14.1.1
* Copyright (c) 2021-2026 Alain Dumesny - see GridStack root license
*/
/**
* Collection of utility methods used throughout GridStack.
* These are general-purpose helper functions for DOM manipulation,
* positioning calculations, object operations, and more.
*/
var Utils = class Utils {
	/**
	* Convert a potential selector into an actual list of HTML elements.
	* Supports CSS selectors, element references, and special ID handling.
	*
	* @param els selector string, HTMLElement, or array of elements
	* @param root optional root element to search within (defaults to document, useful for shadow DOM)
	* @returns array of HTML elements matching the selector
	*
	* @example
	* const elements = Utils.getElements('.grid-item');
	* const byId = Utils.getElements('#myWidget');
	* const fromShadow = Utils.getElements('.item', shadowRoot);
	*/
	static getElements(els, root = document) {
		if (typeof els === "string") {
			const doc = "getElementById" in root ? root : void 0;
			if (doc && !isNaN(+els[0])) {
				const el = doc.getElementById(els);
				return el ? [el] : [];
			}
			let list = root.querySelectorAll(els);
			if (!list.length && els[0] !== "." && els[0] !== "#") {
				list = root.querySelectorAll("." + els);
				if (!list.length) list = root.querySelectorAll("#" + els);
				if (!list.length) {
					const el = root.querySelector(`[gs-id="${els}"]`);
					return el ? [el] : [];
				}
			}
			return Array.from(list);
		}
		return [els];
	}
	/**
	* Convert a potential selector into a single HTML element.
	* Similar to getElements() but returns only the first match.
	*
	* @param els selector string or HTMLElement
	* @param root optional root element to search within (defaults to document)
	* @returns the first HTML element matching the selector, or null if not found
	*
	* @example
	* const element = Utils.getElement('#myWidget');
	* const first = Utils.getElement('.grid-item');
	*/
	static getElement(els, root = document) {
		if (typeof els === "string") {
			const doc = "getElementById" in root ? root : void 0;
			if (!els.length) return null;
			if (doc && els[0] === "#") return doc.getElementById(els.substring(1));
			if (els[0] === "#" || els[0] === "." || els[0] === "[") return root.querySelector(els);
			if (doc && !isNaN(+els[0])) return doc.getElementById(els);
			let el = root.querySelector(els);
			if (doc && !el) el = doc.getElementById(els);
			if (!el) el = root.querySelector("." + els);
			return el;
		}
		return els;
	}
	/**
	* Check if a widget should be lazy loaded based on node or grid settings.
	*
	* @param n the grid node to check
	* @returns true if the item should be lazy loaded
	*
	* @example
	* if (Utils.lazyLoad(node)) {
	*   // Set up intersection observer for lazy loading
	* }
	*/
	static lazyLoad(n) {
		var _n$grid;
		return !!(n.lazyLoad || ((_n$grid = n.grid) === null || _n$grid === void 0 || (_n$grid = _n$grid.opts) === null || _n$grid === void 0 ? void 0 : _n$grid.lazyLoad) && n.lazyLoad !== false);
	}
	/**
	* Create a div element with the specified CSS classes.
	*
	* @param classes array of CSS class names to add
	* @param parent optional parent element to append the div to
	* @returns the created div element
	*
	* @example
	* const div = Utils.createDiv(['grid-item', 'draggable']);
	* const nested = Utils.createDiv(['content'], parentDiv);
	*/
	static createDiv(classes, parent) {
		const el = document.createElement("div");
		classes.forEach((c) => {
			if (c) el.classList.add(c);
		});
		parent === null || parent === void 0 || parent.appendChild(el);
		return el;
	}
	/**
	* Check if a widget should resize to fit its content.
	*
	* @param n the grid node to check (can be undefined)
	* @param strict if true, only returns true for explicit sizeToContent:true (not numbers)
	* @returns true if the widget should resize to content
	*
	* @example
	* if (Utils.shouldSizeToContent(node)) {
	*   // Trigger content-based resizing
	* }
	*/
	static shouldSizeToContent(n, strict = false) {
		return !!((n === null || n === void 0 ? void 0 : n.grid) && (strict ? n.sizeToContent === true || n.grid.opts.sizeToContent === true && n.sizeToContent === void 0 : !!n.sizeToContent || n.grid.opts.sizeToContent && n.sizeToContent !== false));
	}
	/**
	* Check if two grid positions overlap/intersect.
	*
	* @param a first position with x, y, w, h properties
	* @param b second position with x, y, w, h properties
	* @returns true if the positions overlap
	*
	* @example
	* const overlaps = Utils.isIntercepted(
	*   {x: 0, y: 0, w: 2, h: 1},
	*   {x: 1, y: 0, w: 2, h: 1}
	* ); // true - they overlap
	*/
	static isIntercepted(a, b) {
		return !(a.y >= b.y + b.h || a.y + a.h <= b.y || a.x + a.w <= b.x || a.x >= b.x + b.w);
	}
	/**
	* Check if two grid positions are touching (edges or corners).
	*
	* @param a first position
	* @param b second position
	* @returns true if the positions are touching
	*
	* @example
	* const touching = Utils.isTouching(
	*   {x: 0, y: 0, w: 2, h: 1},
	*   {x: 2, y: 0, w: 1, h: 1}
	* ); // true - they share an edge
	*/
	static isTouching(a, b) {
		return Utils.isIntercepted(a, {
			x: b.x - .5,
			y: b.y - .5,
			w: b.w + 1,
			h: b.h + 1
		});
	}
	/**
	* Calculate the overlapping area between two grid positions.
	*
	* @param a first position
	* @param b second position
	* @returns the area of overlap (0 if no overlap)
	*
	* @example
	* const overlap = Utils.areaIntercept(
	*   {x: 0, y: 0, w: 3, h: 2},
	*   {x: 1, y: 0, w: 3, h: 2}
	* ); // returns 4 (2x2 overlap)
	*/
	static areaIntercept(a, b) {
		const x0 = a.x > b.x ? a.x : b.x;
		const x1 = a.x + a.w < b.x + b.w ? a.x + a.w : b.x + b.w;
		if (x1 <= x0) return 0;
		const y0 = a.y > b.y ? a.y : b.y;
		const y1 = a.y + a.h < b.y + b.h ? a.y + a.h : b.y + b.h;
		if (y1 <= y0) return 0;
		return (x1 - x0) * (y1 - y0);
	}
	/**
	* Calculate the total area of a grid position.
	*
	* @param a position with width and height
	* @returns the total area (width * height)
	*
	* @example
	* const area = Utils.area({x: 0, y: 0, w: 3, h: 2}); // returns 6
	*/
	static area(a) {
		return a.w * a.h;
	}
	/**
	* Sort an array of grid nodes by position (y first, then x).
	*
	* @param nodes array of nodes to sort
	* @param dir sort direction: 1 for ascending (top-left first), -1 for descending
	* @returns the sorted array (modifies original)
	*
	* @example
	* const sorted = Utils.sort(nodes); // Sort top-left to bottom-right
	* const reverse = Utils.sort(nodes, -1); // Sort bottom-right to top-left
	*/
	static sort(nodes, dir = 1) {
		const und = Number.MAX_SAFE_INTEGER;
		return nodes.sort((a, b) => {
			var _a$y, _b$y, _a$x, _b$x;
			const diffY = dir * (((_a$y = a.y) !== null && _a$y !== void 0 ? _a$y : und) - ((_b$y = b.y) !== null && _b$y !== void 0 ? _b$y : und));
			if (diffY === 0) return dir * (((_a$x = a.x) !== null && _a$x !== void 0 ? _a$x : und) - ((_b$x = b.x) !== null && _b$x !== void 0 ? _b$x : und));
			return diffY;
		});
	}
	/**
	* Find a grid node by its ID.
	*
	* @param nodes array of nodes to search
	* @param id the ID to search for
	* @returns the node with matching ID, or undefined if not found
	*
	* @example
	* const node = Utils.find(nodes, 'widget-1');
	* if (node) console.log('Found node at:', node.x, node.y);
	*/
	static find(nodes, id) {
		return id ? nodes.find((n) => n.id === id) : void 0;
	}
	/**
	* Find a node by ID in a grid, optionally searching nested sub-grids.
	*
	* @param g the grid to search
	* @param id the ID to search for
	* @param recursive if true (default), also search nested sub-grids
	* @returns the node with matching ID, or undefined if not found
	*
	* @example
	* const node = Utils.findInGrid(grid, 'widget-1');          // recursive by default
	* const top  = Utils.findInGrid(grid, 'widget-1', false);   // top-level only
	*/
	static findInGrid(g, id, recursive) {
		const hit = g.engine.nodes.find((n) => String(n.id) === id);
		if (hit || !recursive) return hit;
		for (const n of g.engine.nodes) if (n.subGrid) {
			const nested = Utils.findInGrid(n.subGrid, id);
			if (nested) return nested;
		}
	}
	/**
	* Convert various value types to boolean.
	* Handles strings like 'false', 'no', '0' as false.
	*
	* @param v value to convert
	* @returns boolean representation
	*
	* @example
	* Utils.toBool('true');  // true
	* Utils.toBool('false'); // false
	* Utils.toBool('no');    // false
	* Utils.toBool('1');     // true
	*/
	static toBool(v) {
		if (typeof v === "boolean") return v;
		if (typeof v === "string") {
			v = v.toLowerCase();
			return !(v === "" || v === "no" || v === "false" || v === "0");
		}
		return Boolean(v);
	}
	/**
	* Convert a string value to a number, handling null and empty strings.
	*
	* @param value string or null value to convert
	* @returns number value, or undefined for null/empty strings
	*
	* @example
	* Utils.toNumber('42');  // 42
	* Utils.toNumber('');    // undefined
	* Utils.toNumber(null);  // undefined
	*/
	static toNumber(value) {
		return value === null || value.length === 0 ? void 0 : Number(value);
	}
	/**
	* Parse a height value with units into numeric value and unit string.
	* Supports px, em, rem, vh, vw, %, cm, mm units.
	*
	* @param val height value as number or string with units
	* @returns object with h (height) and unit properties
	*
	* @example
	* Utils.parseHeight('100px');  // {h: 100, unit: 'px'}
	* Utils.parseHeight('2rem');   // {h: 2, unit: 'rem'}
	* Utils.parseHeight(50);       // {h: 50, unit: 'px'}
	*/
	static parseHeight(val) {
		let h;
		let unit = "px";
		if (typeof val === "string") {
			if (val === "auto" || val === "") h = 0;
			else {
				const match = val.match(/^(-[0-9]+\.[0-9]+|[0-9]*\.[0-9]+|-[0-9]+|[0-9]+)(px|em|rem|vh|vw|%|cm|mm)?$/);
				if (!match) throw new Error(`Invalid height val = ${val}`);
				unit = match[2] || "px";
				h = parseFloat(match[1]);
			}
		} else h = val;
		return {
			h,
			unit
		};
	}
	/**
	* Copy unset fields from source objects to target object (shallow merge with defaults).
	* Similar to Object.assign but only sets undefined/null fields.
	*
	* @param target the object to copy defaults into
	* @param sources one or more source objects to copy defaults from
	* @returns the modified target object
	*
	* @example
	* const config = { width: 100 };
	* Utils.defaults(config, { width: 200, height: 50 });
	* // config is now { width: 100, height: 50 }
	*/
	static defaults(target, ...sources) {
		sources.forEach((source) => {
			for (const key in source) {
				if (!Object.prototype.hasOwnProperty.call(source, key)) return;
				if (target[key] === null || target[key] === void 0) target[key] = source[key];
				else if (typeof source[key] === "object" && typeof target[key] === "object") Utils.defaults(target[key], source[key]);
			}
		});
		return target;
	}
	/**
	* Compare two objects for equality (shallow comparison).
	* Checks if objects have the same fields and values at one level deep.
	*
	* @param a first object to compare
	* @param b second object to compare
	* @returns true if objects have the same values
	*
	* @example
	* Utils.same({x: 1, y: 2}, {x: 1, y: 2}); // true
	* Utils.same({x: 1}, {x: 1, y: 2}); // false
	*/
	static same(a, b) {
		if (typeof a !== "object") return a == b;
		if (typeof a !== typeof b) return false;
		const ao = a;
		const bo = b;
		if (Object.keys(ao).length !== Object.keys(bo).length) return false;
		for (const key in ao) if (ao[key] !== bo[key]) return false;
		return true;
	}
	/**
	* Copy position and size properties from one widget to another.
	* Copies x, y, w, h and optionally min/max constraints.
	*
	* @param a target widget to copy to
	* @param b source widget to copy from
	* @param doMinMax if true, also copy min/max width/height constraints
	* @returns the target widget (a)
	*
	* @example
	* Utils.copyPos(widget1, widget2); // Copy position/size
	* Utils.copyPos(widget1, widget2, true); // Also copy constraints
	*/
	static copyPos(a, b, doMinMax = false) {
		if (b.x !== void 0) a.x = b.x;
		if (b.y !== void 0) a.y = b.y;
		if (b.w !== void 0) a.w = b.w;
		if (b.h !== void 0) a.h = b.h;
		if (doMinMax) {
			if (b.minW) a.minW = b.minW;
			if (b.minH) a.minH = b.minH;
			if (b.maxW) a.maxW = b.maxW;
			if (b.maxH) a.maxH = b.maxH;
		}
		return a;
	}
	/** true if a and b has same size & position */
	static samePos(a, b) {
		return a && b && a.x === b.x && a.y === b.y && (a.w || 1) === (b.w || 1) && (a.h || 1) === (b.h || 1);
	}
	/** given a node, makes sure it's min/max are valid */
	static sanitizeMinMax(node) {
		if (!node.minW) delete node.minW;
		if (!node.minH) delete node.minH;
		if (!node.maxW) delete node.maxW;
		if (!node.maxH) delete node.maxH;
	}
	/** removes field from the first object if same as the second objects (like diffing) and internal '_' for saving */
	static removeInternalAndSame(a, b) {
		if (typeof a !== "object" || typeof b !== "object") return;
		if (!a || !b) return;
		if (Array.isArray(a) || Array.isArray(b)) return;
		const ao = a;
		const bo = b;
		for (const key in ao) {
			const aVal = ao[key];
			const bVal = bo[key];
			if (key[0] === "_" || aVal === bVal) delete ao[key];
			else if (aVal && typeof aVal === "object" && bVal !== void 0) {
				Utils.removeInternalAndSame(aVal, bVal);
				if (!Object.keys(aVal).length) delete ao[key];
			}
		}
	}
	/** removes internal fields '_' and default values for saving */
	static removeInternalForSave(n, removeEl = true) {
		const nd = n;
		for (const key in nd) if (key[0] === "_" || nd[key] === null || nd[key] === void 0) delete nd[key];
		delete n.grid;
		if (removeEl) delete n.el;
		if (!n.autoPosition) delete n.autoPosition;
		if (!n.noResize) delete n.noResize;
		if (!n.noMove) delete n.noMove;
		if (!n.locked) delete n.locked;
		if (n.w === 1 || n.w === n.minW) delete n.w;
		if (n.h === 1 || n.h === n.minH) delete n.h;
	}
	/** delay calling the given function for given delay, preventing new calls from happening while waiting */
	static throttle(func, delay) {
		let isWaiting = false;
		return (...args) => {
			if (!isWaiting) {
				isWaiting = true;
				setTimeout(() => {
					func(...args);
					isWaiting = false;
				}, delay);
			}
		};
	}
	static removePositioningStyles(el) {
		const style = el.style;
		if (style.position) style.removeProperty("position");
		if (style.left) style.removeProperty("left");
		if (style.top) style.removeProperty("top");
		if (style.width) style.removeProperty("width");
		if (style.height) style.removeProperty("height");
	}
	/** @internal V bounds (viewport coordinates) of what the user can actually see.
	* Use this instead of `window.innerHeight` for clipping math: on iOS Safari `innerHeight` is the
	* *layout* viewport, which extends underneath the overlaying URL/tool bars (and ignores pinch-zoom),
	* so an item hidden behind the bottom bar still measured as fully visible and auto-scroll never
	* kicked in - see #2666. `visualViewport` reports what is truly on screen on every browser. */
	static getVisibleViewport() {
		const vv = typeof window !== "undefined" ? window.visualViewport : void 0;
		if (vv) return {
			top: vv.offsetTop,
			bottom: vv.offsetTop + vv.height
		};
		return {
			top: 0,
			bottom: window.innerHeight || document.documentElement.clientHeight
		};
	}
	/** @internal returns the passed element if vertically scrollable, else the closest parent that will, up to the entire document scrolling element */
	static getScrollElement(el) {
		if (!el) return document.scrollingElement || document.documentElement;
		const overflowY = getComputedStyle(el).overflowY;
		if ((overflowY === "auto" || overflowY === "scroll") && el.scrollHeight > el.clientHeight) return el;
		else {
			var _el$parentElement;
			return Utils.getScrollElement((_el$parentElement = el.parentElement) !== null && _el$parentElement !== void 0 ? _el$parentElement : void 0);
		}
	}
	/**
	* @internal Function used to scroll the page.
	*
	* @param event `MouseEvent` that triggers the resize
	* @param el `HTMLElement` that's being resized
	* @param distance Distance from the V edges to start scrolling
	*/
	static updateScrollResize(event, el, distance) {
		const scrollEl = Utils.getScrollElement(el);
		const height = scrollEl.clientHeight;
		const offsetTop = scrollEl === Utils.getScrollElement() ? 0 : scrollEl.getBoundingClientRect().top;
		const pointerPosY = event.clientY - offsetTop;
		const top = pointerPosY < distance;
		const bottom = pointerPosY > height - distance;
		if (top) scrollEl.scrollBy({
			behavior: "smooth",
			top: pointerPosY - distance
		});
		else if (bottom) scrollEl.scrollBy({
			behavior: "smooth",
			top: distance - (height - pointerPosY)
		});
	}
	/**
	* disable/re-enable pointer events on all iframes on the page while dragging/resizing, otherwise
	* fast mouse moves over an iframe get swallowed by its own document instead of reaching ours,
	* which stalls the drag/resize. See https://github.com/gridstack/gridstack.js/issues/934
	*/
	static pauseIframePointerEvents(pause) {
		document.querySelectorAll("iframe").forEach((iframe) => {
			iframe.style.pointerEvents = pause ? "none" : "";
		});
	}
	/** single level clone, returning a new object with same top fields. This will share sub objects and arrays */
	static clone(obj) {
		if (obj === null || obj === void 0 || typeof obj !== "object") return obj;
		if (obj instanceof Array) return [...obj];
		return _objectSpread2({}, obj);
	}
	/**
	* Recursive clone version that returns a full copy, checking for nested objects and arrays ONLY.
	* Note: this will use as-is any key starting with double __ (and not copy inside) some lib have circular dependencies.
	*/
	static cloneDeep(obj) {
		const skipFields = [
			"parentGrid",
			"el",
			"grid",
			"subGrid",
			"engine"
		];
		const ret = Utils.clone(obj);
		for (const key in ret) if (Object.prototype.hasOwnProperty.call(ret, key) && typeof ret[key] === "object" && key.substring(0, 2) !== "__" && !skipFields.find((k) => k === key)) ret[key] = Utils.cloneDeep(obj[key]);
		return ret;
	}
	/** deep clone the given HTML node, removing the unique id field */
	static cloneNode(el) {
		const node = el.cloneNode(true);
		node.removeAttribute("id");
		return node;
	}
	static appendTo(el, parent) {
		let parentNode;
		if (typeof parent === "string") parentNode = Utils.getElement(parent);
		else parentNode = parent;
		if (parentNode) parentNode.appendChild(el);
	}
	static addElStyles(el, styles) {
		if (styles instanceof Object) {
			const elStyle = el.style;
			for (const s in styles) if (Object.prototype.hasOwnProperty.call(styles, s)) {
				if (Array.isArray(styles[s])) styles[s].forEach((val) => {
					elStyle[s] = val;
				});
				else elStyle[s] = styles[s];
			}
		}
	}
	static initEvent(e, info) {
		const evt = { type: info.type };
		const obj = {
			button: 0,
			which: 0,
			buttons: 1,
			bubbles: true,
			cancelable: true,
			target: info.target ? info.target : e.target
		};
		const src = e;
		[
			"altKey",
			"ctrlKey",
			"metaKey",
			"shiftKey"
		].forEach((p) => evt[p] = src[p]);
		[
			"pageX",
			"pageY",
			"clientX",
			"clientY",
			"screenX",
			"screenY"
		].forEach((p) => evt[p] = src[p]);
		return _objectSpread2(_objectSpread2({}, evt), obj);
	}
	/** copies the MouseEvent (or convert Touch) properties and sends it as another event to the given target */
	static simulateMouseEvent(e, simulatedType, target) {
		var _me$ctrlKey, _me$altKey, _me$shiftKey, _me$metaKey;
		const me = e;
		const simulatedEvent = new MouseEvent(simulatedType, {
			bubbles: true,
			composed: true,
			cancelable: true,
			view: window,
			detail: 1,
			screenX: e.screenX,
			screenY: e.screenY,
			clientX: e.clientX,
			clientY: e.clientY,
			ctrlKey: (_me$ctrlKey = me.ctrlKey) !== null && _me$ctrlKey !== void 0 ? _me$ctrlKey : false,
			altKey: (_me$altKey = me.altKey) !== null && _me$altKey !== void 0 ? _me$altKey : false,
			shiftKey: (_me$shiftKey = me.shiftKey) !== null && _me$shiftKey !== void 0 ? _me$shiftKey : false,
			metaKey: (_me$metaKey = me.metaKey) !== null && _me$metaKey !== void 0 ? _me$metaKey : false,
			button: 0,
			relatedTarget: e.target
		});
		(target || e.target).dispatchEvent(simulatedEvent);
	}
	/**
	* defines an element that is used to get the offset and scale from grid transforms
	* returns the scale and offsets from said element
	*/
	static getValuesFromTransformedElement(parent) {
		const probeSize = 1e3;
		const transformReference = document.createElement("div");
		Utils.addElStyles(transformReference, {
			opacity: "0",
			position: "fixed",
			top: "0px",
			left: "0px",
			width: "1000px",
			height: "1000px",
			zIndex: "-999999"
		});
		parent.appendChild(transformReference);
		const transformValues = transformReference.getBoundingClientRect();
		parent.removeChild(transformReference);
		transformReference.remove();
		return {
			xScale: probeSize / transformValues.width,
			yScale: probeSize / transformValues.height,
			xOffset: transformValues.left,
			yOffset: transformValues.top
		};
	}
	/** swap the given object 2 field values */
	static swap(o, a, b) {
		if (!o) return;
		const obj = o;
		const tmp = obj[a];
		obj[a] = obj[b];
		obj[b] = tmp;
	}
	/** true if the item can be rotated (checking for prop, not space available) */
	static canBeRotated(n) {
		var _n$grid2;
		return !(!n || n.w === n.h || n.locked || n.noResize || ((_n$grid2 = n.grid) === null || _n$grid2 === void 0 ? void 0 : _n$grid2.opts.disableResize) || n.minW && n.minW === n.maxW || n.minH && n.minH === n.maxH);
	}
};
// node_modules/gridstack/dist/gridstack-engine.js
/**
* gridstack-engine.ts 14.1.1
* Copyright (c) 2021-2026 Alain Dumesny - see GridStack root license
*/
/**
* Defines the GridStack engine that handles all grid layout calculations and node positioning.
* This is the core engine that performs grid manipulation without any DOM operations.
*
* The engine manages:
* - Node positioning and collision detection
* - Layout algorithms (compact, float, etc.)
* - Grid resizing and column changes
* - Widget movement and resizing logic
*
* NOTE: Values should not be modified directly - use the main GridStack API instead
* to ensure proper DOM updates and event triggers.
*/
var GridStackEngine = class GridStackEngine {
	constructor(opts = {}) {
		var _opts$maxRow, _opts$onChange;
		this.addedNodes = [];
		this.removedNodes = [];
		this.defaultColumn = 12;
		this.column = opts.column || this.defaultColumn;
		if (this.column > this.defaultColumn) this.defaultColumn = this.column;
		this.maxRow = (_opts$maxRow = opts.maxRow) !== null && _opts$maxRow !== void 0 ? _opts$maxRow : 0;
		this._mode = opts.mode || "top";
		this.nodes = opts.nodes || [];
		this.onChange = (_opts$onChange = opts.onChange) !== null && _opts$onChange !== void 0 ? _opts$onChange : (() => {});
	}
	/**
	* Enable/disable batch mode for multiple operations to optimize performance.
	* When enabled, layout updates are deferred until batch mode is disabled.
	*
	* @param flag true to enable batch mode, false to disable and apply changes
	* @param doPack if true (default), pack/compact nodes when disabling batch mode
	* @returns the engine instance for chaining
	*
	* @example
	* // Start batch mode for multiple operations
	* engine.batchUpdate(true);
	* engine.addNode(node1);
	* engine.addNode(node2);
	* engine.batchUpdate(false); // Apply all changes at once
	*/
	batchUpdate(flag = true, doPack = true) {
		if (!!this.batchMode === flag) return this;
		this.batchMode = flag;
		if (flag) {
			this._prevMode = this._mode;
			this._mode = "float";
			this.cleanNodes();
			if (!this.nodes.some((n) => n._updating)) this.saveInitial();
		} else {
			this._mode = this._prevMode || "top";
			delete this._prevMode;
			if (doPack) this._packNodes();
			this._notify();
		}
		return this;
	}
	/** @internal the mode we will actually end up in: batchUpdate() temporarily forces 'float' so things can go anywhere */
	get _realMode() {
		return this.batchMode ? this._prevMode || "top" : this.mode;
	}
	_useEntireRowArea(node, nn) {
		return (this.mode !== "float" || this.batchMode && this._prevMode !== "float") && !this._hasLocked && (!node._moving || node._skipDown || nn.y <= node.y);
	}
	/** @internal fix collision on given 'node', going to given new location 'nn', with optional 'collide' node already found.
	* return true if we moved. */
	_fixCollisions(node, nn = node, collide, opt = {}) {
		this.sortNodes(-1);
		collide = collide || this.collide(node, nn);
		if (!collide) return false;
		if (node._moving && !node._isExternal && !opt.nested && this.mode !== "float") {
			if (this.swap(node, collide)) return true;
		}
		let area = nn;
		if (!this._loading && this._useEntireRowArea(node, nn)) {
			area = {
				x: 0,
				w: this.column,
				y: nn.y,
				h: nn.h
			};
			collide = this.collide(node, area, opt.skip);
		}
		let didMove = false;
		const newOpt = {
			nested: true,
			pack: false
		};
		let counter = 0;
		while (collide = collide || this.collide(node, area, opt.skip)) {
			if (counter++ > this.nodes.length * 2) throw new Error("Infinite collide check");
			let moved;
			if (collide.locked || this._loading || node._moving && !node._skipDown && nn.y > node.y && this.mode !== "float" && (!this.collide(collide, _objectSpread2(_objectSpread2({}, collide), {}, { y: node.y }), node) || !this.collide(collide, _objectSpread2(_objectSpread2({}, collide), {}, { y: nn.y - collide.h }), node))) {
				node._skipDown = node._skipDown || nn.y > node.y;
				const newNN = _objectSpread2(_objectSpread2({}, nn), {}, { y: collide.y + collide.h }, newOpt);
				moved = this._loading && Utils.samePos(node, newNN) ? true : this.moveNode(node, newNN);
				if ((collide.locked || this._loading) && moved) Utils.copyPos(nn, node);
				else if (!collide.locked && moved && opt.pack) {
					this._packNodes();
					nn.y = collide.y + collide.h;
					Utils.copyPos(node, nn);
				}
				didMove = didMove || moved;
			} else moved = this.moveNode(collide, _objectSpread2(_objectSpread2({}, collide), {}, {
				y: nn.y + nn.h,
				skip: node
			}, newOpt));
			if (!moved) return didMove;
			collide = void 0;
		}
		return didMove;
	}
	/**
	* Return the first node that intercepts/collides with the given node or area.
	* Used for collision detection during drag and drop operations.
	*
	* @param skip the node to skip in collision detection (usually the node being moved)
	* @param area the area to check for collisions (defaults to skip node's area)
	* @param skip2 optional second node to skip in collision detection
	* @returns the first colliding node, or undefined if no collision
	*
	* @example
	* const colliding = engine.collide(draggedNode, {x: 2, y: 1, w: 2, h: 1});
	* if (colliding) {
	*   console.log('Would collide with:', colliding.id);
	* }
	*/
	collide(skip, area = skip, skip2) {
		const skipId = skip._id;
		const skip2Id = skip2 === null || skip2 === void 0 ? void 0 : skip2._id;
		return this.nodes.find((n) => n._id !== skipId && n._id !== skip2Id && Utils.isIntercepted(n, area));
	}
	/**
	* Return all nodes that intercept/collide with the given node or area.
	* Similar to collide() but returns all colliding nodes instead of just the first.
	*
	* @param skip the node to skip in collision detection
	* @param area the area to check for collisions (defaults to skip node's area)
	* @param skip2 optional second node to skip in collision detection
	* @returns array of all colliding nodes
	*
	* @example
	* const allCollisions = engine.collideAll(draggedNode);
	* console.log('Colliding with', allCollisions.length, 'nodes');
	*/
	collideAll(skip, area = skip, skip2) {
		const skipId = skip._id;
		const skip2Id = skip2 === null || skip2 === void 0 ? void 0 : skip2._id;
		return this.nodes.filter((n) => n._id !== skipId && n._id !== skip2Id && Utils.isIntercepted(n, area));
	}
	/** does a pixel coverage collision based on where we started, returning the node that has the most coverage that is >50% mid line */
	directionCollideCoverage(node, o, collides) {
		if (!o.rect || !node._rect) return;
		const r0 = node._rect;
		const r = _objectSpread2({}, o.rect);
		if (r.y > r0.y) {
			r.h = r.h + r.y - r0.y;
			r.y = r0.y;
		} else r.h = r.h + r0.y - r.y;
		if (r.x > r0.x) {
			r.w = r.w + r.x - r0.x;
			r.x = r0.x;
		} else r.w = r.w + r0.x - r.x;
		let collide;
		let overMax = .5;
		for (const n of collides) {
			if (n.locked || !n._rect) continue;
			const r2 = n._rect;
			let yOver = Number.MAX_VALUE, xOver = Number.MAX_VALUE;
			if (r0.y + r0.h <= r2.y) yOver = (r.y + r.h - r2.y) / r2.h;
			else if (r0.y >= r2.y + r2.h) yOver = (r2.y + r2.h - r.y) / r2.h;
			if (r0.x + r0.w <= r2.x) xOver = (r.x + r.w - r2.x) / r2.w;
			else if (r0.x >= r2.x + r2.w) xOver = (r2.x + r2.w - r.x) / r2.w;
			const over = Math.min(xOver, yOver);
			if (over > overMax) {
				overMax = over;
				collide = n;
			}
		}
		o.collide = collide;
		return collide;
	}
	/**
	* Cache the pixel rectangles for all nodes used for collision detection during drag operations.
	* This optimization converts grid coordinates to pixel coordinates for faster collision detection.
	*
	* @param w width of a single grid cell in pixels
	* @param h height of a single grid cell in pixels
	* @param top top margin/padding in pixels
	* @param right right margin/padding in pixels
	* @param bottom bottom margin/padding in pixels
	* @param left left margin/padding in pixels
	* @returns the engine instance for chaining
	*
	* @internal This is typically called by GridStack during resize events
	*/
	cacheRects(w, h, top, right, bottom, left) {
		this.nodes.forEach((n) => n._rect = {
			y: n.y * h + top,
			x: n.x * w + left,
			w: n.w * w - left - right,
			h: n.h * h - top - bottom
		});
		return this;
	}
	/**
	* Attempt to swap the positions of two nodes if they meet swapping criteria.
	* Nodes can swap if they are the same size or in the same column/row, not locked, and touching.
	*
	* @param a first node to swap
	* @param b second node to swap
	* @returns true if swap was successful, false if not possible, undefined if not applicable
	*
	* @example
	* const swapped = engine.swap(nodeA, nodeB);
	* if (swapped) {
	*   console.log('Nodes swapped successfully');
	* }
	*/
	swap(a, b) {
		if (!b || b.locked || !a || a.locked) return false;
		function _doSwap() {
			const x = b.x, y = b.y;
			b.x = a.x;
			b.y = a.y;
			if (a.h != b.h) {
				a.x = x;
				a.y = b.y + b.h;
			} else if (a.w != b.w) {
				a.x = b.x + b.w;
				a.y = y;
			} else {
				a.x = x;
				a.y = y;
			}
			a._dirty = b._dirty = true;
			return true;
		}
		let touching;
		if (a.w === b.w && a.h === b.h && (a.x === b.x || a.y === b.y) && (touching = Utils.isTouching(a, b))) return _doSwap();
		if (touching === false) return;
		if (a.w === b.w && a.x === b.x && (touching || (touching = Utils.isTouching(a, b)))) {
			if (b.y < a.y) {
				const t = a;
				a = b;
				b = t;
			}
			return _doSwap();
		}
		if (touching === false) return;
		if (a.h === b.h && a.y === b.y && (touching || (touching = Utils.isTouching(a, b)))) {
			if (b.x < a.x) {
				const t = a;
				a = b;
				b = t;
			}
			return _doSwap();
		}
		return false;
	}
	/**
	* Check if the specified rectangular area is empty (no nodes occupy any part of it).
	*
	* @param x the x coordinate (column) of the area to check
	* @param y the y coordinate (row) of the area to check
	* @param w the width in columns of the area to check
	* @param h the height in rows of the area to check
	* @returns true if the area is completely empty, false if any node overlaps
	*
	* @example
	* if (engine.isAreaEmpty(2, 1, 3, 2)) {
	*   console.log('Area is available for placement');
	* }
	*/
	isAreaEmpty(x, y, w, h) {
		const nn = {
			x: x || 0,
			y: y || 0,
			w: w || 1,
			h: h || 1
		};
		return !this.collide(nn);
	}
	/**
	* Re-layout grid items to reclaim any empty space.
	* This optimizes the grid layout by moving items to fill gaps.
	*
	* @param layout layout algorithm to use:
	*   - 'compact' (default): find truly empty spaces, may reorder items
	*   - 'list': keep the sort order exactly the same, move items up sequentially
	* @param doSort if true (default), sort nodes by position before compacting
	* @returns the engine instance for chaining
	*
	* @example
	* // Compact to fill empty spaces
	* engine.compact();
	*
	* // Compact preserving item order
	* engine.compact('list');
	*/
	compact(layout = "compact", doSort = true) {
		if (this.nodes.length === 0) return this;
		const wasBatch = this.batchMode;
		if (!wasBatch) this.batchUpdate();
		this._relayout(layout, doSort);
		if (!wasBatch) this.batchUpdate(false);
		return this;
	}
	/** @internal clears and re-adds every node in a fresh row-major layout - shared by compact() and the continuous 'list'/'compact' mode pack */
	_relayout(layout, doSort = true) {
		if (this.nodes.length === 0) return this;
		if (doSort) this.sortNodes();
		const wasColumnResize = this._inColumnResize;
		if (!wasColumnResize) this._inColumnResize = true;
		const copyNodes = this.nodes;
		this.nodes = copyNodes.filter((n) => n.locked);
		const taken = /* @__PURE__ */ new Set();
		let firstFree = 0;
		const fill = (n) => {
			for (let y = n.y; y < n.y + n.h; y++) for (let x = n.x; x < n.x + n.w; x++) taken.add(y * this.column + x);
			while (taken.has(firstFree)) ++firstFree;
		};
		this.nodes.forEach(fill);
		copyNodes.forEach((n, index, list) => {
			if (n.locked) return;
			n.autoPosition = true;
			const after = layout === "list" ? index ? list[index - 1] : 0 : firstFree;
			this.addNode(n, false, after);
			fill(n);
		});
		if (!wasColumnResize) delete this._inColumnResize;
		return this;
	}
	/**
	* Set the layout mode controlling how widgets pack/reflow (default: `'top'`). See {@link GridStackMode}.
	* See [float example](http://gridstackjs.com/demo/float.html) and [list example](http://gridstackjs.com/demo/list.html)
	*
	* @param val the new mode
	*
	* @example
	* engine.mode = 'float'; // no gravity, widgets stay where placed
	* engine.mode = 'top';   // top gravity packing (default)
	* engine.mode = 'list';  // continuous sequential reflow
	*/
	set mode(val) {
		if (this._mode === val) return;
		this._mode = val || "top";
		if (this._mode !== "float") this._packNodes()._notify();
	}
	/**
	* Get the current layout mode setting.
	*
	* @returns the current mode
	*
	* @example
	* const mode = engine.mode;
	* console.log('Current mode:', mode);
	*/
	get mode() {
		return this._mode || "top";
	}
	/**
	* Sort the nodes array from first to last, or reverse.
	* This is called during collision/placement operations to enforce a specific order.
	*
	* @param dir sort direction: 1 for ascending (first to last), -1 for descending (last to first)
	* @returns the engine instance for chaining
	*
	* @example
	* engine.sortNodes();    // Sort ascending (default)
	* engine.sortNodes(-1);  // Sort descending
	*/
	sortNodes(dir = 1) {
		this.nodes = Utils.sort(this.nodes, dir);
		return this;
	}
	/** @internal called to top gravity pack the items back, continuously reflow (list/compact), OR revert back to original Y positions when floating */
	_packNodes() {
		if (this.batchMode) return this;
		this.sortNodes();
		if (this.mode === "float") this.nodes.forEach((n) => {
			if (n._updating || n._orig === void 0 || n.y === n._orig.y) return;
			let newY = n.y;
			while (newY > n._orig.y) {
				--newY;
				if (!this.collide(n, {
					x: n.x,
					y: newY,
					w: n.w,
					h: n.h
				})) {
					n._dirty = true;
					n.y = newY;
				}
			}
		});
		else if (this.mode === "list" || this.mode === "compact") {
			const layout = this.mode === "compact" && this.nodes.some((n) => n._updating) ? "list" : this.mode;
			const wasBatch = this.batchMode;
			this.batchMode = true;
			this._relayout(layout, false);
			this.batchMode = wasBatch;
		} else this.nodes.forEach((n, i) => {
			if (n.locked) return;
			while (n.y > 0) {
				const newY = i === 0 ? 0 : n.y - 1;
				if (!(i === 0 || !this.collide(n, {
					x: n.x,
					y: newY,
					w: n.w,
					h: n.h
				}))) break;
				n._dirty = n.y !== newY;
				n.y = newY;
			}
		});
		return this;
	}
	/**
	* Prepare and validate a node's coordinates and values for the current grid.
	* This ensures the node has valid position, size, and properties before being added to the grid.
	*
	* @param node the node to prepare and validate
	* @param resizing if true, resize the node down if it's out of bounds; if false, move it to fit
	* @returns the prepared node with valid coordinates
	*
	* @example
	* const node = { w: 3, h: 2, content: 'Hello' };
	* const prepared = engine.prepareNode(node);
	* console.log('Node prepared at:', prepared.x, prepared.y);
	*/
	prepareNode(node, resizing) {
		var _node$_id;
		node._id = (_node$_id = node._id) !== null && _node$_id !== void 0 ? _node$_id : GridStackEngine._idSeq++;
		const id = node.id;
		if (id) {
			let count = 1;
			while (this.nodes.find((n) => n.id === node.id && n !== node)) node.id = id + "_" + count++;
		}
		if (node.x === void 0 || node.y === void 0 || node.x === null || node.y === null) node.autoPosition = true;
		const defaults = {
			x: 0,
			y: 0,
			w: 1,
			h: 1
		};
		Utils.defaults(node, defaults);
		if (!node.autoPosition) delete node.autoPosition;
		if (!node.noResize) delete node.noResize;
		if (!node.noMove) delete node.noMove;
		Utils.sanitizeMinMax(node);
		if (typeof node.x == "string") node.x = Number(node.x);
		if (typeof node.y == "string") node.y = Number(node.y);
		if (typeof node.w == "string") node.w = Number(node.w);
		if (typeof node.h == "string") node.h = Number(node.h);
		if (isNaN(node.x)) {
			node.x = defaults.x;
			node.autoPosition = true;
		}
		if (isNaN(node.y)) {
			node.y = defaults.y;
			node.autoPosition = true;
		}
		if (isNaN(node.w)) node.w = defaults.w;
		if (isNaN(node.h)) node.h = defaults.h;
		this.nodeBoundFix(node, resizing);
		return node;
	}
	/**
	* Part 2 of preparing a node to fit inside the grid - validates and fixes coordinates and dimensions.
	* This ensures the node fits within grid boundaries and respects min/max constraints.
	*
	* @param node the node to validate and fix
	* @param resizing if true, resize the node to fit; if false, move the node to fit
	* @returns the engine instance for chaining
	*
	* @example
	* // Fix a node that might be out of bounds
	* engine.nodeBoundFix(node, true); // Resize to fit
	* engine.nodeBoundFix(node, false); // Move to fit
	*/
	nodeBoundFix(node, resizing) {
		const before = node._orig || Utils.copyPos({}, node);
		if (node.x !== void 0 && !Number.isFinite(node.x)) node.x = 0;
		if (node.y !== void 0 && !Number.isFinite(node.y)) node.y = 0;
		if (node.w !== void 0 && !Number.isFinite(node.w)) node.w = 1;
		if (node.h !== void 0 && !Number.isFinite(node.h)) node.h = 1;
		if (node.maxW) node.w = Math.min(node.w || 1, node.maxW);
		if (node.maxH) node.h = Math.min(node.h || 1, node.maxH);
		if (node.minW) node.w = Math.max(node.w || 1, node.minW);
		if (node.minH) node.h = Math.max(node.h || 1, node.minH);
		if ((node.x || 0) + (node.w || 1) > this.column && this.column < this.defaultColumn && !this._inColumnResize && !this.skipCacheUpdate && node._id != null && this.findCacheLayout(node, this.defaultColumn) === -1) {
			const copy = _objectSpread2({}, node);
			if (copy.autoPosition || copy.x === void 0) {
				delete copy.x;
				delete copy.y;
			} else copy.x = Math.min(this.defaultColumn - 1, copy.x);
			copy.w = Math.min(this.defaultColumn, copy.w || 1);
			this.cacheOneLayout(copy, this.defaultColumn);
		}
		if (node.w > this.column) node.w = this.column;
		else if (node.w < 1) node.w = 1;
		if (this.maxRow && node.h > this.maxRow) node.h = this.maxRow;
		else if (node.h < 1) node.h = 1;
		if (node.x < 0) node.x = 0;
		if (node.y < 0) node.y = 0;
		if (node.x + node.w > this.column) {
			if (resizing) node.w = this.column - node.x;
			else node.x = this.column - node.w;
		}
		if (this.maxRow && node.y + node.h > this.maxRow) {
			if (resizing) node.h = this.maxRow - node.y;
			else node.y = this.maxRow - node.h;
		}
		if (!Utils.samePos(node, before)) node._dirty = true;
		return this;
	}
	/**
	* Returns a list of nodes that have been modified from their original values.
	* This is used to track which nodes need DOM updates.
	*
	* @param verify if true, performs additional verification by comparing current vs original positions
	* @returns array of nodes that have been modified
	*
	* @example
	* const changed = engine.getDirtyNodes();
	* console.log('Modified nodes:', changed.length);
	*
	* // Get verified dirty nodes
	* const verified = engine.getDirtyNodes(true);
	*/
	getDirtyNodes(verify) {
		if (verify) return this.nodes.filter((n) => n._dirty && n._orig && !Utils.samePos(n, n._orig));
		return this.nodes.filter((n) => n._dirty);
	}
	/** @internal call this to call onChange callback with dirty nodes so DOM can be updated */
	_notify(removedNodes) {
		if (this.batchMode || !this.onChange) return this;
		const dirtyNodes = (removedNodes || []).concat(this.getDirtyNodes());
		this.onChange(dirtyNodes);
		return this;
	}
	/**
	* Clean all dirty and last tried information from nodes.
	* This resets the dirty state tracking for all nodes.
	*
	* @returns the engine instance for chaining
	*
	* @internal
	*/
	cleanNodes() {
		if (this.batchMode) return this;
		this.nodes.forEach((n) => {
			delete n._dirty;
			delete n._lastTried;
		});
		return this;
	}
	/**
	* Save the initial position/size of all nodes to track real dirty state.
	* This creates a snapshot of current positions that can be restored later.
	*
	* Note: Should be called right after change events and before move/resize operations.
	*
	* @returns the engine instance for chaining
	*
	* @internal
	*/
	saveInitial() {
		this.nodes.forEach((n) => {
			n._orig = Utils.copyPos({}, n);
			delete n._dirty;
		});
		this._hasLocked = this.nodes.some((n) => n.locked);
		return this;
	}
	/**
	* Restore all nodes back to their initial values.
	* This is typically called when canceling an operation (e.g., Esc key during drag).
	*
	* @returns the engine instance for chaining
	*
	* @internal
	*/
	restoreInitial() {
		this.nodes.forEach((n) => {
			if (!n._orig || Utils.samePos(n, n._orig)) return;
			Utils.copyPos(n, n._orig);
			n._dirty = true;
		});
		this._notify();
		return this;
	}
	/**
	* Find the first available empty spot for the given node dimensions.
	* Updates the node's x,y attributes with the found position.
	*
	* @param node the node to find a position for (w,h must be set)
	* @param nodeList optional list of nodes to check against (defaults to engine nodes)
	* @param column optional column count (defaults to engine column count)
	* @param after optional node to start search after (maintains order)
	* @returns true if an empty position was found and node was updated
	*
	* @example
	* const node = { w: 2, h: 1 };
	* if (engine.findEmptyPosition(node)) {
	*   console.log('Found position at:', node.x, node.y);
	* }
	*/
	findEmptyPosition(node, nodeList = this.nodes, column = this.column, after) {
		const start = typeof after === "number" ? after : after ? after.y * column + (after.x + after.w) : 0;
		let found = false;
		for (let i = start; !found; ++i) {
			const x = i % column;
			const y = Math.floor(i / column);
			if (x + node.w > column) continue;
			const box = {
				x,
				y,
				w: node.w,
				h: node.h
			};
			if (!nodeList.find((n) => Utils.isIntercepted(box, n))) {
				if (node.x !== x || node.y !== y) node._dirty = true;
				node.x = x;
				node.y = y;
				delete node.autoPosition;
				found = true;
			}
		}
		return found;
	}
	/**
	* Add the given node to the grid, handling collision detection and re-packing.
	* This is the main method for adding new widgets to the engine.
	*
	* @param node the node to add to the grid
	* @param triggerAddEvent if true, adds node to addedNodes list for event triggering
	* @param after optional node to place this node after (for ordering), or a raw row-major cell index to start scanning at
	* @returns the added node (or existing node if duplicate)
	*
	* @example
	* const node = { x: 0, y: 0, w: 2, h: 1, content: 'Hello' };
	* const added = engine.addNode(node, true);
	*/
	addNode(node, triggerAddEvent = false, after) {
		const dup = this.nodes.find((n) => n._id === node._id);
		if (dup) return dup;
		this._inColumnResize ? this.nodeBoundFix(node) : this.prepareNode(node);
		delete node._temporaryRemoved;
		delete node._removeDOM;
		let skipCollision = false;
		if (node.autoPosition) {
			if (after === void 0 && this._realMode === "list") after = this.nodes[this.nodes.length - 1];
			if (this.findEmptyPosition(node, this.nodes, this.column, after)) {
				delete node.autoPosition;
				skipCollision = true;
			}
		}
		if (!skipCollision && (this.mode === "list" || this.mode === "compact")) {
			this.nodes.unshift(node);
			skipCollision = true;
		} else this.nodes.push(node);
		if (triggerAddEvent) this.addedNodes.push(node);
		if (!skipCollision) this._fixCollisions(node);
		if (!this.batchMode) this._packNodes()._notify();
		return node;
	}
	/**
	* Remove the given node from the grid.
	*
	* @param node the node to remove
	* @param removeDOM if true (default), marks node for DOM removal
	* @param triggerEvent if true, adds node to removedNodes list for event triggering
	* @returns the engine instance for chaining
	*
	* @example
	* engine.removeNode(node, true, true);
	*/
	removeNode(node, removeDOM = true, triggerEvent = false) {
		if (!this.nodes.find((n) => n._id === node._id)) return this;
		if (triggerEvent) this.removedNodes.push(node);
		if (removeDOM) node._removeDOM = true;
		this.nodes = this.nodes.filter((n) => n._id !== node._id);
		if (!node._isAboutToRemove) this._packNodes();
		this._notify([node]);
		return this;
	}
	/**
	* Remove all nodes from the grid.
	*
	* @param removeDOM if true (default), marks all nodes for DOM removal
	* @param triggerEvent if true (default), triggers removal events
	* @returns the engine instance for chaining
	*
	* @example
	* engine.removeAll(); // Remove all nodes
	*/
	removeAll(removeDOM = true, triggerEvent = true) {
		delete this._layouts;
		if (!this.nodes.length) return this;
		removeDOM && this.nodes.forEach((n) => n._removeDOM = true);
		const removedNodes = this.nodes;
		this.removedNodes = triggerEvent ? removedNodes : [];
		this.nodes = [];
		return this._notify(removedNodes);
	}
	/**
	* Check if a node can be moved to a new position, considering layout constraints.
	* This is a safer version of moveNode() that validates the move first.
	*
	* For complex cases (like maxRow constraints), it simulates the move in a clone first,
	* then applies the changes only if they meet all specifications.
	*
	* @param node the node to move
	* @param o move options including target position
	* @returns true if the node was successfully moved
	*
	* @example
	* const canMove = engine.moveNodeCheck(node, { x: 2, y: 1 });
	* if (canMove) {
	*   console.log('Node moved successfully');
	* }
	*/
	moveNodeCheck(node, o) {
		if (!this.changedPosConstrain(node, o) && !o.forceCollide) return false;
		if (o.pack === void 0 && !this.batchMode) o.pack = true;
		if (!this.maxRow) return this.moveNode(node, o);
		let clonedNode;
		const clone = new GridStackEngine({
			column: this.column,
			mode: this.mode,
			nodes: this.nodes.map((n) => {
				if (n._id === node._id) {
					clonedNode = _objectSpread2({}, n);
					return clonedNode;
				}
				return _objectSpread2({}, n);
			})
		});
		if (!clonedNode) return false;
		const canMove = clone.moveNode(clonedNode, o) && clone.getRow() <= Math.max(this.getRow(), this.maxRow);
		if (!canMove && !o.resizing && o.collide && !node._isExternal) {
			var _o$collide$el;
			const collide = (_o$collide$el = o.collide.el) === null || _o$collide$el === void 0 ? void 0 : _o$collide$el.gridstackNode;
			if (collide && this.swap(node, collide)) {
				this._notify();
				return true;
			}
		}
		if (!canMove) return false;
		clone.nodes.filter((n) => n._dirty).forEach((c) => {
			const n = this.nodes.find((a) => a._id === c._id);
			if (!n) return;
			Utils.copyPos(n, c);
			n._dirty = true;
		});
		this._notify();
		return true;
	}
	/** return true if can fit in grid height constrain only (always true if no maxRow) */
	willItFit(node) {
		delete node._willFitPos;
		if (!this.maxRow) return true;
		const clone = new GridStackEngine({
			column: this.column,
			mode: this.mode,
			nodes: this.nodes.map((n) => {
				return _objectSpread2({}, n);
			})
		});
		const n = _objectSpread2({}, node);
		this.cleanupNode(n);
		delete n.el;
		delete n._id;
		delete n.content;
		delete n.grid;
		clone.addNode(n);
		if (clone.getRow() <= this.maxRow) {
			node._willFitPos = Utils.copyPos({}, n);
			return true;
		}
		return false;
	}
	/** @internal if sub-grids can be created on the fly, see if we're covering 80% of the item we're dragging over
	* (which means the user wants to nest into it rather than push it away). return true if we created one. */
	_makeDynamicSubGrid(node, o, collide) {
		var _node$grid;
		if (!collide || !((_node$grid = node.grid) === null || _node$grid === void 0 || (_node$grid = _node$grid.opts) === null || _node$grid === void 0 ? void 0 : _node$grid.subGridDynamic) || node.grid._isTemp || !o.rect || !collide._rect) return false;
		const over = Utils.areaIntercept(o.rect, collide._rect);
		const a1 = Utils.area(o.rect);
		const a2 = Utils.area(collide._rect);
		if (over / (a1 < a2 ? a1 : a2) <= .8) return false;
		collide.grid.makeSubGrid(collide.el, void 0, node);
		return true;
	}
	/** true if x,y or w,h are different after clamping to min/max */
	changedPosConstrain(node, p) {
		p.w = p.w || node.w;
		p.h = p.h || node.h;
		if (node.x !== p.x || node.y !== p.y) return true;
		if (node.maxW) p.w = Math.min(p.w, node.maxW);
		if (node.maxH) p.h = Math.min(p.h, node.maxH);
		if (node.minW) p.w = Math.max(p.w, node.minW);
		if (node.minH) p.h = Math.max(p.h, node.minH);
		return node.w !== p.w || node.h !== p.h;
	}
	/** return true if the passed in node was actually moved (checks for no-op and locked) */
	moveNode(node, o) {
		if (!node || !o) return false;
		let wasUndefinedPack = false;
		if (o.pack === void 0 && !this.batchMode) wasUndefinedPack = o.pack = true;
		if (typeof o.x !== "number") o.x = node.x;
		if (typeof o.y !== "number") o.y = node.y;
		if (typeof o.w !== "number") o.w = node.w;
		if (typeof o.h !== "number") o.h = node.h;
		const resizing = node.w !== o.w || node.h !== o.h;
		const nn = Utils.copyPos({}, node, true);
		Utils.copyPos(nn, o);
		this.nodeBoundFix(nn, resizing);
		Utils.copyPos(o, nn);
		if (!o.forceCollide && Utils.samePos(node, o)) return false;
		const prevPos = Utils.copyPos({}, node);
		if (this.mode === "list" || this.mode === "compact") {
			var _node$grid2;
			let nested = false;
			if (node._moving && !o.nested && ((_node$grid2 = node.grid) === null || _node$grid2 === void 0 || (_node$grid2 = _node$grid2.opts) === null || _node$grid2 === void 0 ? void 0 : _node$grid2.subGridDynamic)) {
				const collide = this.directionCollideCoverage(node, o, this.collideAll(node, nn, o.skip));
				if (this._makeDynamicSubGrid(node, o, collide)) {
					nested = true;
					if (wasUndefinedPack) delete o.pack;
				}
			}
			let skip = false;
			if (!nested && node._moving && !o.nested && o.rect && node._rect) {
				const collides = this.collideAll(node, nn, o.skip);
				if (collides.length) {
					const target = this.directionCollideCoverage(node, o, collides);
					if (target) {
						nn.x = target.x;
						nn.y = target.y;
					} else skip = true;
				}
			}
			if (skip) {
				if (wasUndefinedPack) delete o.pack;
			} else if (!nested) {
				node._dirty = true;
				const prevIndex = prevPos.y * this.column + prevPos.x;
				Utils.copyPos(node, nn);
				const i = this.nodes.indexOf(node);
				if (i !== -1) {
					this.nodes.splice(i, 1);
					if (node.y * this.column + node.x < prevIndex) this.nodes.unshift(node);
					else this.nodes.push(node);
				}
			}
		} else {
			const collides = this.collideAll(node, nn, o.skip);
			let needToMove = true;
			if (collides.length) {
				const activeDrag = node._moving && !o.nested;
				let collide = activeDrag ? this.directionCollideCoverage(node, o, collides) : collides[0];
				const madeSubGrid = activeDrag && this._makeDynamicSubGrid(node, o, collide);
				if (madeSubGrid) collide = void 0;
				if (collide) needToMove = !this._fixCollisions(node, nn, collide, o);
				else {
					needToMove = false;
					if (wasUndefinedPack) delete o.pack;
					if (!madeSubGrid && activeDrag && nn.x !== node.x && nn.y !== node.y) {
						const nnAxis = Math.abs(nn.x - node.x) >= Math.abs(nn.y - node.y) ? _objectSpread2(_objectSpread2({}, nn), {}, { y: node.y }) : _objectSpread2(_objectSpread2({}, nn), {}, { x: node.x });
						const collidesAxis = this.collideAll(node, nnAxis, o.skip);
						const collideAxis = collidesAxis.length ? this.directionCollideCoverage(node, o, collidesAxis) : void 0;
						if (!collidesAxis.length || collideAxis) {
							needToMove = collidesAxis.length ? !this._fixCollisions(node, nnAxis, collideAxis, o) : true;
							if (needToMove) Utils.copyPos(nn, nnAxis);
						}
					}
				}
			}
			if (needToMove && this.collideAll(node, nn, o.skip).some((n) => n.locked)) {
				needToMove = false;
				if (wasUndefinedPack) delete o.pack;
			}
			if (needToMove && !Utils.samePos(node, nn)) {
				node._dirty = true;
				Utils.copyPos(node, nn);
			}
		}
		if (o.pack) this._packNodes()._notify();
		return !Utils.samePos(node, prevPos);
	}
	getRow() {
		return this.nodes.reduce((row, n) => Math.max(row, n.y + n.h), 0);
	}
	beginUpdate(node) {
		if (!node._updating) {
			node._updating = true;
			delete node._skipDown;
			if (!this.batchMode) this.saveInitial();
		}
		return this;
	}
	endUpdate() {
		const n = this.nodes.find((n) => n._updating);
		if (n) {
			delete n._updating;
			delete n._skipDown;
			if (this.mode === "compact") this._packNodes()._notify();
		}
		return this;
	}
	/** saves a copy of the largest column layout (eg 12 even when rendering 1 column) so we don't loose orig layout, unless explicity column
	* count to use is given. returning a list of widgets for serialization
	* @param saveElement if true (default), the element will be saved to GridStackWidget.el field, else it will be removed.
	* @param saveCB callback for each node -> widget, so application can insert additional data to be saved into the widget data structure.
	* @param column if provided, the grid will be saved for the given column count (IFF we have matching internal saved layout, or current layout).
	* Note: nested grids will ALWAYS save the container w to match overall layouts (parent + child) to be consistent.
	*/
	save(saveElement = true, saveCB, column) {
		var _this$_layouts;
		const len = ((_this$_layouts = this._layouts) === null || _this$_layouts === void 0 ? void 0 : _this$_layouts.length) || 0;
		let layout;
		if (len) {
			if (column) {
				if (column !== this.column) layout = this._layouts[column];
			} else if (this.column !== len - 1) layout = this._layouts[len - 1];
		}
		const list = [];
		this.sortNodes();
		this.nodes.forEach((n) => {
			const wl = layout === null || layout === void 0 ? void 0 : layout.find((l) => l._id === n._id);
			const w = _objectSpread2(_objectSpread2({}, n), wl || {});
			Utils.removeInternalForSave(w, !saveElement);
			if (saveCB) saveCB(n, w);
			list.push(w);
		});
		return list;
	}
	/** @internal called whenever a node is added or moved - updates the cached layouts */
	layoutsNodesChange(nodes) {
		if (!this._layouts || this._inColumnResize) return this;
		this._layouts.forEach((layout, column) => {
			if (!layout || column === this.column) return;
			if (column < this.column) this._layouts[column] = void 0;
			else {
				const ratio = column / this.column;
				nodes.forEach((node) => {
					if (!node._orig) return;
					const n = layout.find((l) => l._id === node._id);
					if (!n) return;
					if (n.y >= 0 && node.y !== node._orig.y) {
						n.y = n.y + (node.y - node._orig.y);
						if (n.y < 0) n.y = 0;
					}
					if (node.x !== node._orig.x) {
						n.x = Math.round(node.x * ratio);
						if (n.x < 0) n.x = 0;
					}
					if (node.w !== node._orig.w) {
						n.w = Math.round(node.w * ratio);
						if (n.w < 1) n.w = 1;
					}
				});
			}
		});
		return this;
	}
	/**
	* @internal Called to scale the widget width & position up/down based on the column change.
	* Note we store previous layouts (especially original ones) to make it possible to go
	* from say 12 -> 1 -> 12 and get back to where we were.
	*
	* @param prevColumn previous number of columns
	* @param column  new column number
	* @param layout specify the type of re-layout that will happen (position, size, etc...).
	* Note: items will never be outside of the current column boundaries. default (moveScale). Ignored for 1 column
	*/
	columnChanged(prevColumn, column, layout) {
		var _layout;
		if (!this.nodes.length || !column || prevColumn === column) return this;
		layout = (_layout = layout) !== null && _layout !== void 0 ? _layout : this.mode === "list" || this.mode === "compact" ? this.mode : "moveScale";
		const doCompact = layout === "compact" || layout === "list" ? layout : void 0;
		if (doCompact) this.sortNodes(1);
		if (column < prevColumn) this.cacheLayout(this.nodes, prevColumn);
		this.batchUpdate();
		let newNodes = [];
		let nodes = doCompact ? this.nodes : Utils.sort(this.nodes, -1);
		if (column > prevColumn && this._layouts) {
			var _this$_layouts$lastIn;
			const cacheNodes = this._layouts[column] || [];
			const lastIndex = this._layouts.length - 1;
			if (!cacheNodes.length && prevColumn !== lastIndex && ((_this$_layouts$lastIn = this._layouts[lastIndex]) === null || _this$_layouts$lastIn === void 0 ? void 0 : _this$_layouts$lastIn.length)) {
				prevColumn = lastIndex;
				this._layouts[lastIndex].forEach((cacheNode) => {
					const n = nodes.find((n) => n._id === cacheNode._id);
					if (n) {
						var _cacheNode$w;
						if (!doCompact && !cacheNode.autoPosition) {
							var _cacheNode$x, _cacheNode$y;
							n.x = (_cacheNode$x = cacheNode.x) !== null && _cacheNode$x !== void 0 ? _cacheNode$x : n.x;
							n.y = (_cacheNode$y = cacheNode.y) !== null && _cacheNode$y !== void 0 ? _cacheNode$y : n.y;
						}
						n.w = (_cacheNode$w = cacheNode.w) !== null && _cacheNode$w !== void 0 ? _cacheNode$w : n.w;
						if (cacheNode.x == void 0 || cacheNode.y === void 0) n.autoPosition = true;
					}
				});
			}
			cacheNodes.forEach((cacheNode) => {
				const j = nodes.findIndex((n) => n._id === cacheNode._id);
				if (j !== -1) {
					const n = nodes[j];
					if (doCompact) {
						n.w = cacheNode.w;
						return;
					}
					if (cacheNode.autoPosition || isNaN(cacheNode.x) || isNaN(cacheNode.y)) this.findEmptyPosition(cacheNode, newNodes);
					if (!cacheNode.autoPosition) {
						var _cacheNode$x2, _cacheNode$y2, _cacheNode$w2;
						n.x = (_cacheNode$x2 = cacheNode.x) !== null && _cacheNode$x2 !== void 0 ? _cacheNode$x2 : n.x;
						n.y = (_cacheNode$y2 = cacheNode.y) !== null && _cacheNode$y2 !== void 0 ? _cacheNode$y2 : n.y;
						n.w = (_cacheNode$w2 = cacheNode.w) !== null && _cacheNode$w2 !== void 0 ? _cacheNode$w2 : n.w;
						newNodes.push(n);
					}
					nodes.splice(j, 1);
				}
			});
		}
		if (doCompact) this.compact(doCompact, false);
		else {
			if (nodes.length) {
				if (typeof layout === "function") layout(column, prevColumn, newNodes, nodes);
				else {
					const ratio = doCompact || layout === "none" ? 1 : column / prevColumn;
					const move = layout === "move" || layout === "moveScale";
					const scale = layout === "scale" || layout === "moveScale";
					nodes.forEach((node) => {
						node.x = column === 1 ? 0 : move ? Math.round(node.x * ratio) : Math.min(node.x, column - 1);
						node.w = column === 1 || prevColumn === 1 ? 1 : scale ? Math.round(node.w * ratio) || 1 : Math.min(node.w, column);
						newNodes.push(node);
					});
					nodes = [];
				}
			}
			newNodes = Utils.sort(newNodes, -1);
			this._inColumnResize = true;
			this.nodes = [];
			newNodes.forEach((node) => {
				this.addNode(node, false);
				delete node._orig;
			});
		}
		this.nodes.forEach((n) => delete n._orig);
		this.batchUpdate(false, !doCompact);
		delete this._inColumnResize;
		return this;
	}
	/**
	* call to cache the given layout internally to the given location so we can restore back when column changes size
	* @param nodes list of nodes
	* @param column corresponding column index to save it under
	* @param clear if true, will force other caches to be removed (default false)
	*/
	cacheLayout(nodes, column, clear = false) {
		const copy = [];
		nodes.forEach((n, i) => {
			if (n._id === void 0) {
				var _existing$_id;
				const existing = n.id ? this.nodes.find((n2) => n2.id === n.id) : void 0;
				n._id = (_existing$_id = existing === null || existing === void 0 ? void 0 : existing._id) !== null && _existing$_id !== void 0 ? _existing$_id : GridStackEngine._idSeq++;
			}
			copy[i] = {
				x: n.x,
				y: n.y,
				w: n.w,
				_id: n._id
			};
		});
		this._layouts = clear ? [] : this._layouts || [];
		this._layouts[column] = copy;
		return this;
	}
	/**
	* call to cache the given node layout internally to the given location so we can restore back when column changes size
	* @param node single node to cache
	* @param column corresponding column index to save it under
	*/
	cacheOneLayout(n, column) {
		var _n$_id;
		n._id = (_n$_id = n._id) !== null && _n$_id !== void 0 ? _n$_id : GridStackEngine._idSeq++;
		const l = {
			x: n.x,
			y: n.y,
			w: n.w,
			_id: n._id
		};
		if (n.autoPosition || n.x === void 0) {
			delete l.x;
			delete l.y;
			if (n.autoPosition) l.autoPosition = true;
		}
		this._layouts = this._layouts || [];
		this._layouts[column] = this._layouts[column] || [];
		const index = this.findCacheLayout(n, column);
		if (index === -1) this._layouts[column].push(l);
		else this._layouts[column][index] = l;
		return this;
	}
	findCacheLayout(n, column) {
		var _this$_layouts$column, _this$_layouts2;
		return (_this$_layouts$column = (_this$_layouts2 = this._layouts) === null || _this$_layouts2 === void 0 || (_this$_layouts2 = _this$_layouts2[column]) === null || _this$_layouts2 === void 0 ? void 0 : _this$_layouts2.findIndex((l) => l._id === n._id)) !== null && _this$_layouts$column !== void 0 ? _this$_layouts$column : -1;
	}
	removeNodeFromLayoutCache(n) {
		if (!this._layouts) return;
		for (let i = 0; i < this._layouts.length; i++) {
			const index = this.findCacheLayout(n, i);
			if (index !== -1) this._layouts[i].splice(index, 1);
		}
	}
	/** called to remove all internal values but the _id */
	cleanupNode(node) {
		const nd = node;
		for (const prop in nd) if (prop[0] === "_" && prop !== "_id") delete nd[prop];
		return this;
	}
};
/** @internal unique global internal _id counter */
GridStackEngine._idSeq = 0;
// node_modules/gridstack/dist/types.js
/**
* types.ts 14.1.1
* Copyright (c) 2021-2026 Alain Dumesny - see GridStack root license
*/
/**
* Default values for grid options - used during initialization and when saving out grid configuration.
* These values are applied when options are not explicitly provided.
*/
var gridDefaults = {
	alwaysShowResizeHandle: "mobile",
	animate: true,
	auto: true,
	cellHeight: "auto",
	cellHeightThrottle: 100,
	cellHeightUnit: "px",
	column: 12,
	draggable: {
		handle: ".grid-stack-item-content",
		appendTo: "body",
		scroll: true
	},
	handle: ".grid-stack-item-content",
	itemClass: "grid-stack-item",
	margin: 10,
	marginUnit: "px",
	maxRow: 0,
	minRow: 0,
	placeholderClass: "grid-stack-placeholder",
	placeholderText: "",
	removableOptions: {
		accept: "grid-stack-item",
		decline: "grid-stack-non-removable"
	},
	resizable: { handles: "se" },
	rtl: "auto"
};
// node_modules/gridstack/dist/dd-manager.js
/**
* dd-manager.ts 14.1.1
* Copyright (c) 2021-2026 Alain Dumesny - see GridStack root license
*/
/**
* Global state manager for all Drag & Drop instances.
*
* This class maintains shared state across all drag & drop operations,
* ensuring proper coordination between multiple grids and drag/drop elements.
* All properties are static to provide global access throughout the DD system.
*/
var DDManager = class {};
// node_modules/gridstack/dist/dd-touch.js
/**
* touch.ts 14.1.1
* Copyright (c) 2021-2026 Alain Dumesny - see GridStack root license
*/
/**
* Detect touch support - Windows Surface devices and other touch devices
* should we use this instead ? (what we had for always showing resize handles)
* /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)
*/
var isTouch = typeof window !== "undefined" && typeof document !== "undefined" && ("ontouchstart" in document || "ontouchstart" in window || window.DocumentTouch && document instanceof window.DocumentTouch || navigator.maxTouchPoints > 0 && window.matchMedia("(any-pointer: coarse)").matches || navigator.msMaxTouchPoints > 0);
/** ms to wait, while touching an item, before starting a drag - lets a quick swipe scroll the
* page normally instead of always moving the widget (touch only, no mouse ambiguity - see #2781).
* Keep this well under the browser's own long-press threshold (~500ms) so we arm - and start
* swallowing `contextmenu` - before it tries to pop its context menu / selection callout. */
var touchDragDelay = 300;
/** max distance (px, added over x+y) a finger can move while we wait out `touchDragDelay` before we consider it a scroll instead */
var touchDelayMoveThreshold = 10;
var DDTouch = class {};
/** @internal used to swallow the browser long-press context menu once we've armed a touch drag */
function preventDefaultEvent(e) {
	e.preventDefault();
}
/**
* @internal from the moment we arm (start wiggling) until the touch ends, swallow `contextmenu` so a
* user holding longer than `touchDragDelay` doesn't lose the drag to the browser's long-press menu.
* Note we can't just preventDefault() the touchstart: that is only allowed synchronously during its
* dispatch, and doing it there would also kill the page scrolling we're trying to preserve.
*/
function suppressContextMenu() {
	document.addEventListener("contextmenu", preventDefaultEvent, true);
	document.addEventListener("selectstart", preventDefaultEvent, true);
}
function restoreContextMenu() {
	document.removeEventListener("contextmenu", preventDefaultEvent, true);
	document.removeEventListener("selectstart", preventDefaultEvent, true);
}
/** cancels a pending delayed touch-drag (called on move/end/cancel while waiting) */
function cancelDelayedTouchStart(target, onMove, onEnd) {
	target.removeEventListener("touchmove", onMove);
	target.removeEventListener("touchend", onEnd);
	target.removeEventListener("touchcancel", onEnd);
	cancelPendingTouchDrag();
}
/** defensively clears any pending delayed touch-drag timer, e.g. when a draggable is disabled/destroyed mid-wait */
function cancelPendingTouchDrag() {
	if (DDTouch.touchDelayTimer) {
		window.clearTimeout(DDTouch.touchDelayTimer);
		delete DDTouch.touchDelayTimer;
	}
	restoreContextMenu();
}
/**
* Simulate a mouse event based on a corresponding touch event
* @param {Object} e A touch event
* @param {String} simulatedType The corresponding mouse event
*/
function simulateMouseEvent(e, simulatedType) {
	if (e.touches.length > 1) return;
	if (e.cancelable) e.preventDefault();
	Utils.simulateMouseEvent(e.changedTouches[0], simulatedType);
}
/**
* Handle the touchstart events - waits for `touchDragDelay` (a pause/long-press) before starting
* the drag, so a quick swipe scrolls the page instead - see issue #2781
* @param {Object} e The widget element's touchstart event
*/
function touchstart(e) {
	if (DDTouch.touchHandled) return;
	const target = e.currentTarget;
	const startX = e.touches[0].clientX;
	const startY = e.touches[0].clientY;
	const onEnd = () => cancelDelayedTouchStart(target, onMove, onEnd);
	const onMove = (ev) => {
		const t = ev.touches[0];
		if (Math.abs(t.clientX - startX) + Math.abs(t.clientY - startY) > touchDelayMoveThreshold) onEnd();
	};
	target.addEventListener("touchmove", onMove, { passive: true });
	target.addEventListener("touchend", onEnd, { passive: true });
	target.addEventListener("touchcancel", onEnd, { passive: true });
	DDTouch.touchDelayTimer = window.setTimeout(() => {
		cancelDelayedTouchStart(target, onMove, onEnd);
		DDTouch.touchHandled = true;
		DDTouch.wasDelayed = true;
		suppressContextMenu();
		simulateMouseEvent(e, "mousedown");
		delete DDTouch.wasDelayed;
	}, touchDragDelay);
}
/**
* Handle the touchmove events
* @param {Object} e The document's touchmove event
*/
function touchmove(e) {
	if (!DDTouch.touchHandled) return;
	simulateMouseEvent(e, "mousemove");
}
/**
* Handle the touchend events - also used for `touchcancel` (browser aborting the gesture, which is
* what we get if something still manages to pop a long-press menu over us) so we always clean up.
* @param {Object} e The document's touchend event
*/
function touchend(e) {
	if (!DDTouch.touchHandled) return;
	restoreContextMenu();
	const wasDragging = !!DDManager.dragElement;
	simulateMouseEvent(e, "mouseup");
	if (!wasDragging && e.type !== "touchcancel") simulateMouseEvent(e, "click");
	DDTouch.touchHandled = false;
}
// node_modules/gridstack/dist/dd-resizable-handle.js
/**
* dd-resizable-handle.ts 14.1.1
* Copyright (c) 2021-2026 Alain Dumesny - see GridStack root license
*/
var DDResizableHandle = class DDResizableHandle {
	constructor(host, dir, option) {
		this.host = host;
		this.dir = dir;
		this.option = option;
		this._mouseDown = this._mouseDown.bind(this);
		this._mouseMove = this._mouseMove.bind(this);
		this._mouseUp = this._mouseUp.bind(this);
		this._keyEvent = this._keyEvent.bind(this);
		this._init();
	}
	/** @internal */
	_init() {
		if (this.option.element) try {
			this.el = this.option.element instanceof HTMLElement ? this.option.element : this.host.querySelector(this.option.element);
		} catch (error) {
			this.option.element = void 0;
			console.error("Query for resizeable handle failed, falling back", error);
		}
		if (!this.el) {
			this.el = document.createElement("div");
			this.host.appendChild(this.el);
		}
		this.el.classList.add("ui-resizable-handle");
		this.el.classList.add(`${DDResizableHandle.prefix}${this.dir}`);
		this.el.addEventListener("mousedown", this._mouseDown);
		if (isTouch) this.el.addEventListener("touchstart", touchstart);
		return this;
	}
	/** call this when resize handle needs to be removed and cleaned up */
	destroy() {
		if (this.mouseDownEvent) this._mouseUp(this.mouseDownEvent);
		cancelPendingTouchDrag();
		this.el.removeEventListener("mousedown", this._mouseDown);
		if (isTouch) this.el.removeEventListener("touchstart", touchstart);
		if (!this.option.element) this.host.removeChild(this.el);
		return this;
	}
	/** @internal called on mouse down on us: capture move on the entire document (mouse might not stay on us) until we release the mouse */
	_mouseDown(e) {
		this.mouseDownEvent = e;
		document.addEventListener("mousemove", this._mouseMove, {
			capture: true,
			passive: true
		});
		document.addEventListener("mouseup", this._mouseUp, true);
		if (isTouch) {
			this.el.addEventListener("touchmove", touchmove);
			this.el.addEventListener("touchend", touchend);
			this.el.addEventListener("touchcancel", touchend);
		}
		if (DDTouch.wasDelayed) this.el.classList.add("ui-resizable-armed");
		e.stopPropagation();
		e.preventDefault();
	}
	/** @internal */
	_mouseMove(e) {
		const s = this.mouseDownEvent;
		if (this.moving) this._triggerEvent("move", e);
		else if (Math.abs(e.x - s.x) + Math.abs(e.y - s.y) > 2) {
			this.moving = true;
			this.el.classList.remove("ui-resizable-armed");
			this._triggerEvent("start", this.mouseDownEvent);
			this._triggerEvent("move", e);
			document.addEventListener("keydown", this._keyEvent);
		}
		e.stopPropagation();
	}
	/** @internal */
	_mouseUp(e) {
		if (this.moving) {
			this._triggerEvent("stop", e);
			document.removeEventListener("keydown", this._keyEvent);
		}
		this.el.classList.remove("ui-resizable-armed");
		document.removeEventListener("mousemove", this._mouseMove, true);
		document.removeEventListener("mouseup", this._mouseUp, true);
		if (isTouch) {
			this.el.removeEventListener("touchmove", touchmove);
			this.el.removeEventListener("touchend", touchend);
			this.el.removeEventListener("touchcancel", touchend);
		}
		delete this.moving;
		delete this.mouseDownEvent;
		e.stopPropagation();
		e.preventDefault();
	}
	/** @internal call when keys are being pressed - use Esc to cancel */
	_keyEvent(e) {
		if (e.key === "Escape") {
			var _this$host$gridstackN;
			(_this$host$gridstackN = this.host.gridstackNode) === null || _this$host$gridstackN === void 0 || (_this$host$gridstackN = _this$host$gridstackN.grid) === null || _this$host$gridstackN === void 0 || _this$host$gridstackN.engine.restoreInitial();
			this._mouseUp(this.mouseDownEvent);
		}
	}
	/** @internal */
	_triggerEvent(name, event) {
		const opt = this.option;
		if (opt[name]) opt[name](event);
		return this;
	}
};
/** @internal */
DDResizableHandle.prefix = "ui-resizable-";
// node_modules/gridstack/dist/dd-base-impl.js
/**
* dd-base-impl.ts 14.1.1
* Copyright (c) 2021-2026 Alain Dumesny - see GridStack root license
*/
/**
* Abstract base class for all drag & drop implementations.
* Provides common functionality for event handling, enable/disable state,
* and lifecycle management used by draggable, droppable, and resizable implementations.
*/
var DDBaseImplement = class {
	constructor() {
		this._eventRegister = {};
	}
	/**
	* Returns the current disabled state (undefined if not set yet).
	* Note: Use enable()/disable() methods to change state as other operations need to happen.
	*/
	get disabled() {
		return this._disabled;
	}
	/**
	* Register an event callback for the specified event.
	*
	* @param event - Event name to listen for
	* @param callback - Function to call when event occurs
	*/
	on(event, callback) {
		this._eventRegister[event] = callback;
	}
	/**
	* Unregister an event callback for the specified event.
	*
	* @param event - Event name to stop listening for
	*/
	off(event) {
		delete this._eventRegister[event];
	}
	/**
	* Enable this drag & drop implementation.
	* Subclasses should override to perform additional setup.
	*/
	enable() {
		this._disabled = false;
	}
	/**
	* Disable this drag & drop implementation.
	* Subclasses should override to perform additional cleanup.
	*/
	disable() {
		this._disabled = true;
	}
	/**
	* Destroy this drag & drop implementation and clean up resources.
	* Removes all event handlers and clears internal state.
	*/
	destroy() {
		this._eventRegister = {};
	}
	/**
	* Trigger a registered event callback if one exists and the implementation is enabled.
	*
	* @param eventName - Name of the event to trigger
	* @param event - DOM event object to pass to the callback
	* @returns Result from the callback function, if any
	*/
	triggerEvent(eventName, event) {
		if (!this.disabled && this._eventRegister[eventName]) return this._eventRegister[eventName](event);
	}
};
// node_modules/gridstack/dist/dd-resizable.js
/**
* dd-resizable.ts 14.1.1
* Copyright (c) 2021-2026 Alain Dumesny - see GridStack root license
*/
var DDResizable = class DDResizable extends DDBaseImplement {
	constructor(el, option = {}) {
		super();
		this.el = el;
		this.option = option;
		/** @internal */
		this.rectScale = {
			x: 1,
			y: 1
		};
		/** @internal */
		this._ui = () => {
			const containmentRect = this.el.parentElement.getBoundingClientRect();
			const newRect = {
				width: this.originalRect.width,
				height: this.originalRect.height + this.scrolled,
				left: this.originalRect.left,
				right: this.originalRect.right,
				top: this.originalRect.top - this.scrolled
			};
			const rect = this.temporalRect || newRect;
			return {
				position: {
					left: this.option.rtl ? (containmentRect.right - rect.right) * this.rectScale.x : (rect.left - containmentRect.left) * this.rectScale.x,
					top: (rect.top - containmentRect.top) * this.rectScale.y
				},
				size: {
					width: rect.width * this.rectScale.x,
					height: rect.height * this.rectScale.y
				}
			};
		};
		this._mouseOver = this._mouseOver.bind(this);
		this._mouseOut = this._mouseOut.bind(this);
		this.enable();
		this._setupAutoHide(!!this.option.autoHide);
		this._setupHandlers();
	}
	on(event, callback) {
		super.on(event, callback);
	}
	off(event) {
		super.off(event);
	}
	enable() {
		super.enable();
		this.el.classList.remove("ui-resizable-disabled");
		this._setupAutoHide(!!this.option.autoHide);
	}
	disable() {
		super.disable();
		this.el.classList.add("ui-resizable-disabled");
		this._setupAutoHide(false);
	}
	destroy() {
		if (DDManager.resizeElement === this) delete DDManager.resizeElement;
		this._removeHandlers();
		this._setupAutoHide(false);
		delete this.el;
		super.destroy();
	}
	updateOption(opts) {
		const updateHandles = opts.handles && opts.handles !== this.option.handles;
		const updateAutoHide = opts.autoHide && opts.autoHide !== this.option.autoHide;
		Object.assign(this.option, opts);
		if (updateHandles) {
			this._removeHandlers();
			this._setupHandlers();
		}
		if (updateAutoHide) this._setupAutoHide(!!this.option.autoHide);
		return this;
	}
	/** @internal turns auto hide on/off */
	_setupAutoHide(auto) {
		if (auto) {
			this.el.classList.add("ui-resizable-autohide");
			this.el.addEventListener("mouseover", this._mouseOver);
			this.el.addEventListener("mouseout", this._mouseOut);
		} else {
			this.el.classList.remove("ui-resizable-autohide");
			this.el.removeEventListener("mouseover", this._mouseOver);
			this.el.removeEventListener("mouseout", this._mouseOut);
			if (DDManager.overResizeElement === this) delete DDManager.overResizeElement;
		}
		return this;
	}
	/** @internal */
	_mouseOver(e) {
		if (DDManager.overResizeElement || DDManager.dragElement) return;
		DDManager.overResizeElement = this;
		if (!DDManager.resizeElement) this.el.classList.remove("ui-resizable-autohide");
	}
	/** @internal */
	_mouseOut(e) {
		if (DDManager.overResizeElement !== this) return;
		delete DDManager.overResizeElement;
		this.el.classList.add("ui-resizable-autohide");
	}
	/** @internal */
	_setupHandlers() {
		var _this$option$handles;
		this.handlers = ((_this$option$handles = this.option.handles) !== null && _this$option$handles !== void 0 ? _this$option$handles : "se").split(",").map((dir) => dir.trim()).map((dir) => new DDResizableHandle(this.el, dir, {
			element: this.option.element,
			start: (event) => this._resizeStart(event),
			stop: (event) => this._resizeStop(event),
			move: (event) => this._resizing(event, dir)
		}));
		return this;
	}
	/** @internal */
	_resizeStart(event) {
		this.sizeToContent = Utils.shouldSizeToContent(this.el.gridstackNode, true);
		this.originalRect = this.el.getBoundingClientRect();
		this.scrollEl = Utils.getScrollElement(this.el);
		this.scrollY = this.scrollEl.scrollTop;
		this.scrolled = 0;
		this.startEvent = event;
		Utils.pauseIframePointerEvents(true);
		this._setupHelper();
		this._applyChange();
		const ev = Utils.initEvent(event, {
			type: "resizestart",
			target: this.el
		});
		DDManager.resizeElement = this;
		if (this.option.start) this.option.start(ev, this._ui());
		this.el.classList.add("ui-resizable-resizing");
		this.triggerEvent("resizestart", ev);
		return this;
	}
	/** @internal */
	_resizing(event, dir) {
		this.scrolled = this.scrollEl.scrollTop - this.scrollY;
		this.temporalRect = this._getChange(event, dir);
		this._applyChange();
		const ev = Utils.initEvent(event, {
			type: "resize",
			target: this.el
		});
		ev.resizeDir = dir;
		ev.hasMovedX = this.option.rtl ? dir.includes("e") : dir.includes("w");
		ev.hasMovedY = dir.includes("n");
		if (this.option.resize) this.option.resize(ev, this._ui());
		this.triggerEvent("resize", ev);
		return this;
	}
	/** @internal */
	_resizeStop(event) {
		const ev = Utils.initEvent(event, {
			type: "resizestop",
			target: this.el
		});
		Utils.pauseIframePointerEvents(false);
		this._cleanHelper();
		if (this.option.stop) this.option.stop(ev);
		this.el.classList.remove("ui-resizable-resizing");
		if (DDManager.resizeElement === this) delete DDManager.resizeElement;
		if (!DDManager.resizeElement && DDManager.overResizeElement) DDManager.overResizeElement.el.classList.remove("ui-resizable-autohide");
		this.triggerEvent("resizestop", ev);
		delete this.startEvent;
		delete this.originalRect;
		delete this.temporalRect;
		delete this.scrollY;
		delete this.scrolled;
		return this;
	}
	/** @internal */
	_setupHelper() {
		this.elOriginStyleVal = DDResizable._originStyleProp.map((prop) => this.el.style[prop]);
		const parentEl = this.el.parentElement;
		this.parentOriginStylePosition = parentEl.style.position;
		const dragTransform = Utils.getValuesFromTransformedElement(parentEl);
		this.rectScale = {
			x: dragTransform.xScale,
			y: dragTransform.yScale
		};
		if (getComputedStyle(parentEl).position.match(/static/)) parentEl.style.position = "relative";
		this.el.style.position = "absolute";
		this.el.style.opacity = "0.8";
		return this;
	}
	/** @internal */
	_cleanHelper() {
		DDResizable._originStyleProp.forEach((prop, i) => {
			this.el.style[prop] = this.elOriginStyleVal[i] || null;
		});
		this.el.parentElement.style.position = this.parentOriginStylePosition || null;
		return this;
	}
	/** @internal */
	_getChange(event, dir) {
		const oEvent = this.startEvent;
		const newRect = {
			width: this.originalRect.width,
			height: this.originalRect.height + this.scrolled,
			left: this.originalRect.left,
			right: this.originalRect.right,
			top: this.originalRect.top - this.scrolled
		};
		const offsetX = event.clientX - oEvent.clientX;
		const offsetY = this.sizeToContent ? 0 : event.clientY - oEvent.clientY;
		let moveLeft = false;
		let moveUp = false;
		const isRtl = this.option.rtl;
		if (!isRtl && dir.indexOf("e") > -1) newRect.width += offsetX;
		else if (isRtl && dir.indexOf("w") > -1) newRect.width -= offsetX;
		else if (!isRtl && dir.indexOf("w") > -1) {
			newRect.width -= offsetX;
			newRect.left += offsetX;
			moveLeft = true;
		} else if (isRtl && dir.indexOf("e") > -1) {
			newRect.width += offsetX;
			newRect.right += offsetX;
			moveLeft = true;
		}
		if (dir.indexOf("s") > -1) newRect.height += offsetY;
		else if (dir.indexOf("n") > -1) {
			newRect.height -= offsetY;
			newRect.top += offsetY;
			moveUp = true;
		}
		const constrain = this._constrainSize(newRect.width, newRect.height, moveLeft, moveUp);
		if (Math.round(newRect.width) !== Math.round(constrain.width)) {
			if (!isRtl && dir.indexOf("w") > -1) newRect.left += newRect.width - constrain.width;
			else if (isRtl && dir.indexOf("e") > -1) newRect.right -= newRect.width - constrain.width;
			newRect.width = constrain.width;
		}
		if (Math.round(newRect.height) !== Math.round(constrain.height)) {
			if (dir.indexOf("n") > -1) newRect.top += newRect.height - constrain.height;
			newRect.height = constrain.height;
		}
		return newRect;
	}
	/** @internal constrain the size to the set min/max values */
	_constrainSize(oWidth, oHeight, moveLeft, moveUp) {
		var _o$minWidth, _o$minHeight;
		const o = this.option;
		const maxWidth = (moveLeft ? o.maxWidthMoveLeft : o.maxWidth) || Number.MAX_SAFE_INTEGER;
		const minWidth = ((_o$minWidth = o.minWidth) !== null && _o$minWidth !== void 0 ? _o$minWidth : 0) / this.rectScale.x || oWidth;
		const maxHeight = (moveUp ? o.maxHeightMoveUp : o.maxHeight) || Number.MAX_SAFE_INTEGER;
		const minHeight = ((_o$minHeight = o.minHeight) !== null && _o$minHeight !== void 0 ? _o$minHeight : 0) / this.rectScale.y || oHeight;
		return {
			width: Math.min(maxWidth, Math.max(minWidth, oWidth)),
			height: Math.min(maxHeight, Math.max(minHeight, oHeight))
		};
	}
	/** @internal */
	_applyChange() {
		let containmentRect = {
			left: 0,
			right: 0,
			top: 0,
			width: 0,
			height: 0
		};
		if (this.el.style.position === "absolute") {
			const { left, right, top } = this.el.parentElement.getBoundingClientRect();
			containmentRect = {
				left,
				right,
				top,
				width: 0,
				height: 0
			};
		}
		if (!this.temporalRect) return this;
		const cRect = containmentRect;
		Object.entries(this.temporalRect).forEach(([key, value]) => {
			if (this.option.rtl ? key === "left" : key === "right") return;
			const scaleReciprocal = key === "width" || key === "left" || key === "right" ? this.rectScale.x : key === "height" || key === "top" ? this.rectScale.y : 1;
			let finalValue;
			if (key === "right") finalValue = (containmentRect.right - value) * this.rectScale.x + "px";
			else finalValue = (value - cRect[key]) * scaleReciprocal + "px";
			this.el.style[key] = finalValue;
		});
		return this;
	}
	/** @internal */
	_removeHandlers() {
		this.handlers.forEach((handle) => handle.destroy());
		delete this.handlers;
		return this;
	}
};
/** @internal */
DDResizable._originStyleProp = [
	"width",
	"height",
	"position",
	"left",
	"right",
	"top",
	"opacity",
	"zIndex"
];
// node_modules/gridstack/dist/dd-droppable.js
/**
* dd-droppable.ts 14.1.1
* Copyright (c) 2021-2026 Alain Dumesny - see GridStack root license
*/
var DDDroppable = class DDDroppable extends DDBaseImplement {
	constructor(el, option = {}) {
		super();
		this.el = el;
		this.option = option;
		this.eventEl = this.el.closest(".grid-stack-item") || this.el;
		DDDroppable.byEventEl.set(this.eventEl, this);
		this.enable();
		this._setupAccept();
	}
	on(event, callback) {
		super.on(event, callback);
	}
	off(event) {
		super.off(event);
	}
	enable() {
		if (this.disabled === false) return;
		super.enable();
		this.el.classList.add("ui-droppable");
		this.el.classList.remove("ui-droppable-disabled");
	}
	disable(forDestroy = false) {
		if (this.disabled === true) return;
		super.disable();
		this.el.classList.remove("ui-droppable");
		if (!forDestroy) this.el.classList.add("ui-droppable-disabled");
	}
	destroy() {
		this.disable(true);
		this.el.classList.remove("ui-droppable");
		this.el.classList.remove("ui-droppable-disabled");
		if (DDDroppable.byEventEl.get(this.eventEl) === this) DDDroppable.byEventEl.delete(this.eventEl);
		super.destroy();
	}
	updateOption(opts) {
		Object.assign(this.option, opts);
		this._setupAccept();
		return this;
	}
	/**
	* @internal the dragged item came in (enough of it is over us, see DDDraggable._checkDropTarget - not the cursor, which depends
	* on where it was grabbed) - prepare for a possible drop
	*/
	_mouseEnter(e) {
		if (!DDManager.dragElement) return;
		if (!this._canDrop(DDManager.dragElement.el)) return;
		DDManager.dragElement._stopScrolling();
		if (DDManager.dropElement && DDManager.dropElement !== this) DDManager.dropElement._mouseLeave(e, true);
		DDManager.dropElement = this;
		const ev = Utils.initEvent(e, {
			target: this.el,
			type: "dropover"
		});
		if (this.option.over) this.option.over(ev, this._ui(DDManager.dragElement));
		this.triggerEvent("dropover", ev);
		this.el.classList.add("ui-droppable-over");
	}
	/** @internal the dragged item went out (calledByEnter: into another target) */
	_mouseLeave(e, calledByEnter = false) {
		if (!DDManager.dragElement || DDManager.dropElement !== this) return;
		if (calledByEnter) DDManager.dragElement._stopScrolling();
		const ev = Utils.initEvent(e, {
			target: this.el,
			type: "dropout"
		});
		if (this.option.out) this.option.out(ev, this._ui(DDManager.dragElement));
		this.triggerEvent("dropout", ev);
		this.el.classList.remove("ui-droppable-over");
		if (DDManager.dropElement === this) delete DDManager.dropElement;
	}
	/**
	* @internal how much (0-1) the two boxes overlap, each way by the smaller of their sides there - so a tall narrow item
	* spanning a short wide sub-grid's whole height is all over it (as much as can fit) rather than stuck at their height ratio.
	* Same as the part of the smaller box covered, when one box is no bigger than the other either way.
	*/
	static overlap(a, b) {
		const w = Math.min(a.right, b.right) - Math.max(a.left, b.left);
		const h = Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top);
		const sw = Math.min(a.width, b.width), sh = Math.min(a.height, b.height);
		return w > 0 && h > 0 && sw > 0 && sh > 0 ? w / sw * (h / sh) : 0;
	}
	/** @internal if a's center is inside b, away from its edges (see hiddenEdge) */
	static inMiddle(a, b) {
		const x = a.left + a.width / 2, y = a.top + a.height / 2, m = Math.min(b.width, b.height) * DDDroppable.hiddenEdge;
		return x > b.left + m && x < b.right - m && y > b.top + m && y < b.bottom - m;
	}
	/** @internal the closest droppable above us (the parent grid when we're a sub-grid) */
	parentDroppable() {
		for (let el = DDDroppable.parentOf(this.el); el; el = DDDroppable.parentOf(el)) {
			var _el$ddElement;
			const parentDrop = (_el$ddElement = el.ddElement) === null || _el$ddElement === void 0 ? void 0 : _el$ddElement.ddDroppable;
			if (parentDrop) return parentDrop;
		}
	}
	/** @internal true if we're the given droppable, or nested inside it */
	within(drop) {
		for (let el = this.el; drop && el; el = DDDroppable.parentOf(el)) if (el === drop.el) return true;
		return false;
	}
	/** @internal the element above, stepping out of a shadow root to its host (a grid inside a web component) */
	static parentOf(el) {
		return el.parentElement || el.getRootNode().host;
	}
	/** item is being dropped on us - called by the drag mouseup handler - this calls the client drop event */
	drop(e) {
		e.preventDefault();
		const ev = Utils.initEvent(e, {
			target: this.el,
			type: "drop"
		});
		if (this.option.drop) this.option.drop(ev, this._ui(DDManager.dragElement));
		this.triggerEvent("drop", ev);
	}
	/** @internal true if element matches the string/method accept option */
	_canDrop(el) {
		return el && (!this.accept || this.accept(el));
	}
	/** @internal */
	_setupAccept() {
		if (!this.option.accept) return this;
		if (typeof this.option.accept === "string") this.accept = (el) => el.classList.contains(this.option.accept) || el.matches(this.option.accept);
		else this.accept = this.option.accept;
		return this;
	}
	/** @internal */
	_ui(drag) {
		return _objectSpread2({ draggable: drag.el }, drag.ui());
	}
};
/** @internal droppable by its eventEl, so DDDraggable can find the ones under the dragged item */
DDDroppable.byEventEl = /* @__PURE__ */ new WeakMap();
/**
* @internal how much of the dragged item must be over a grid (or trash - any non-grid target) for it to go in, and to stay in.
* A sub-grid takes more to go in than to stay (else we'd flip right back out to its parent grid), an outermost grid holds on
* to it longer since nothing else would take it, while a trash lets go soon after (just enough not to flicker on its edge).
*/
DDDroppable.enterOver = {
	grid: .5,
	sub: .75,
	trash: .5
};
DDDroppable.stayOver = {
	grid: .25,
	sub: .5,
	trash: .4
};
/** @internal how much more of the dragged item must be over a neighbor grid than the one it's in to switch to it */
DDDroppable.switchBy = .2;
/** @internal edge of a hidden target (eg: collapsed sub-grid), as part of its smaller side, that puts us beside it */
DDDroppable.hiddenEdge = .25;
// node_modules/gridstack/dist/dd-draggable.js
/**
* dd-draggable.ts 14.1.1
* Copyright (c) 2021-2026 Alain Dumesny - see GridStack root license
*/
var skipMouseDown = "input,textarea,button,select,option,[contenteditable=\"true\"],.ui-resizable-handle";
var DDDraggable = class DDDraggable extends DDBaseImplement {
	constructor(el, option = {}) {
		var _option$handle;
		super();
		this.el = el;
		this.option = option;
		/** @internal */
		this.dragTransform = {
			xScale: 1,
			yScale: 1,
			xOffset: 0,
			yOffset: 0
		};
		/** @internal how far the helper's containing block has slid since dragstart.
		* A transform on an ancestor makes IT - not the viewport - the containing block for our
		* position:fixed helper, so the left/top we write are relative to that element, and it scrolls
		* away from where we measured it at dragstart, drifting the helper off the cursor (#2728).
		* With no transform the probe below always reads (0,0) so this stays zero and nothing changes. */
		this._cbDrift = {
			dx: 0,
			dy: 0
		};
		/** @internal re-probe where our containing block now sits and record how far it moved since dragstart,
		* then re-place the helper right away rather than waiting for the next mouse move. */
		this._updateCBDrift = () => {
			if (!this.dragging || !this.helperContainment) return;
			const t = Utils.getValuesFromTransformedElement(this.helperContainment);
			this._cbDrift = {
				dx: t.xOffset - this.dragTransform.xOffset,
				dy: t.yOffset - this.dragTransform.yOffset
			};
			if (this.lastDrag) this._dragFollow(this.lastDrag);
		};
		/** @internal single tick of the auto-scroll animation loop */
		this._autoScrollTick = () => {
			const el = this.helper;
			const scrollCont = this._autoScrollContainer;
			if (!el || !scrollCont || !this.lastDrag) {
				this._stopScrolling();
				return;
			}
			const scrollAmount = this._getScrollAmount(el, scrollCont, this.lastDrag.clientY);
			if (!scrollAmount) {
				this._stopScrolling();
				return;
			}
			const prevScroll = scrollCont.scrollTop;
			scrollCont.scrollTop += scrollAmount;
			if (scrollCont.scrollTop === prevScroll) {
				const next = scrollCont.parentElement ? Utils.getScrollElement(scrollCont.parentElement) : void 0;
				if (!next || next === scrollCont) {
					this._stopScrolling();
					return;
				}
				const nextPrev = next.scrollTop;
				next.scrollTop += scrollAmount;
				if (next.scrollTop === nextPrev) {
					this._stopScrolling();
					return;
				}
				this._autoScrollContainer = next;
			}
			if (this.dragging && this.lastDrag) {
				this._updateCBDrift();
				this._dragFollow(this.lastDrag);
				this._callDrag(this.lastDrag);
			}
			this._autoScrollAnimId = requestAnimationFrame(this._autoScrollTick);
		};
		const handleName = option === null || option === void 0 || (_option$handle = option.handle) === null || _option$handle === void 0 ? void 0 : _option$handle.substring(1);
		const n = el.gridstackNode;
		this.dragEls = !handleName || el.classList.contains(handleName) ? [el] : (n === null || n === void 0 ? void 0 : n.subGrid) ? [el.querySelector(option.handle) || el] : this.getAllHandles();
		if (this.dragEls.length === 0) this.dragEls = [el];
		this._mouseDown = this._mouseDown.bind(this);
		this._mouseMove = this._mouseMove.bind(this);
		this._mouseUp = this._mouseUp.bind(this);
		this._keyEvent = this._keyEvent.bind(this);
		this.enable();
	}
	/** return all handles omitting other nested `.grid-stack-item` children (in case node.subGrid isn't set for some reason) */
	getAllHandles() {
		const handle = this.option.handle;
		if (!handle) return [];
		const found = [];
		const scan = (root) => {
			found.push(...Array.from(root.querySelectorAll(handle)));
			root.querySelectorAll("*").forEach((child) => {
				const shadow = child.shadowRoot;
				if (shadow) scan(shadow);
			});
		};
		scan(this.el);
		return found.filter((node) => {
			if (!(node instanceof HTMLElement)) return false;
			let owner = node.closest(".grid-stack-item");
			let root = node.getRootNode();
			while (!owner && root instanceof ShadowRoot) {
				owner = root.host.closest(".grid-stack-item");
				root = root.host.getRootNode();
			}
			return owner === this.el || !owner;
		});
	}
	on(event, callback) {
		super.on(event, callback);
	}
	off(event) {
		super.off(event);
	}
	enable() {
		if (this.disabled === false) return;
		super.enable();
		this.dragEls.forEach((dragEl) => {
			dragEl.addEventListener("mousedown", this._mouseDown);
			if (isTouch) dragEl.addEventListener("touchstart", touchstart);
		});
		this.el.classList.remove("ui-draggable-disabled");
	}
	disable(forDestroy = false) {
		if (this.disabled === true) return;
		super.disable();
		cancelPendingTouchDrag();
		this.dragEls.forEach((dragEl) => {
			dragEl.removeEventListener("mousedown", this._mouseDown);
			if (isTouch) dragEl.removeEventListener("touchstart", touchstart);
		});
		if (!forDestroy) this.el.classList.add("ui-draggable-disabled");
	}
	destroy() {
		if (this.dragTimeout) window.clearTimeout(this.dragTimeout);
		delete this.dragTimeout;
		if (this.mouseDownEvent) this._mouseUp(this.mouseDownEvent);
		this.disable(true);
		delete this.el;
		delete this.option;
		super.destroy();
	}
	updateOption(opts) {
		Object.assign(this.option, opts);
		return this;
	}
	/**
	* Re-scans the item element for drag-handle elements after delayed content (React portal,
	* Angular component, etc.) has been rendered into the item.  Removes listeners from the
	* previous handle set, re-queries, then re-attaches.
	* Not needed for the default `.grid-stack-item-content` handle which is always present.
	*/
	refreshHandles() {
		var _this$option;
		const wasDisabled = this.disabled;
		if (!wasDisabled) this.disable(true);
		const handleName = (_this$option = this.option) === null || _this$option === void 0 || (_this$option = _this$option.handle) === null || _this$option === void 0 ? void 0 : _this$option.substring(1);
		const n = this.el.gridstackNode;
		this.dragEls = !handleName || this.el.classList.contains(handleName) ? [this.el] : (n === null || n === void 0 ? void 0 : n.subGrid) ? [this.el.querySelector(this.option.handle) || this.el] : this.getAllHandles();
		if (this.dragEls.length === 0) this.dragEls = [this.el];
		if (!wasDisabled) this.enable();
	}
	/** @internal does any element on the event's path match the selector?
	* Same walk as `e.target.closest(sel)` but through shadow DOM: for a listener outside the shadow
	* tree the browser retargets `e.target` to the *host*, and `closest()` won't cross the boundary
	* either, so a `cancel` selector living inside a web component could never match (#2729). */
	_matchInPath(e, selector) {
		var _e$composedPath, _e$target$closest, _e$target;
		const path = (_e$composedPath = e.composedPath) === null || _e$composedPath === void 0 ? void 0 : _e$composedPath.call(e);
		if (!(path === null || path === void 0 ? void 0 : path.length)) return (_e$target$closest = (_e$target = e.target) === null || _e$target === void 0 ? void 0 : _e$target.closest(selector)) !== null && _e$target$closest !== void 0 ? _e$target$closest : void 0;
		for (const t of path) {
			var _el$matches;
			const el = t;
			if ((el === null || el === void 0 ? void 0 : el.nodeType) !== 1) continue;
			if ((_el$matches = el.matches) === null || _el$matches === void 0 ? void 0 : _el$matches.call(el, selector)) return el;
		}
	}
	/** @internal call when mouse goes down before a dragstart happens */
	_mouseDown(e) {
		if (e.isTrusted) {
			if (DDTouch.touchHandled) DDTouch.touchHandled = false;
			if (DDManager.mouseHandled && e.timeStamp !== DDManager.mouseHandledTimeStamp) delete DDManager.mouseHandled;
		}
		if (DDManager.mouseHandled) return true;
		if (e.button !== 0) return true;
		const skipEl = e.target.closest(skipMouseDown);
		if (skipEl && !this.dragEls.some((el) => el === e.target || el === skipEl)) return true;
		if (this.option.cancel) {
			if (this._matchInPath(e, this.option.cancel)) return true;
		}
		this.mouseDownEvent = e;
		delete this.dragging;
		delete DDManager.dragElement;
		delete DDManager.dropElement;
		delete this._autoScrollMaxSpeed;
		delete this._autoScrollContainer;
		document.addEventListener("mousemove", this._mouseMove, {
			capture: true,
			passive: true
		});
		document.addEventListener("mouseup", this._mouseUp, true);
		if (isTouch && e.currentTarget) {
			this._touchTarget = e.currentTarget;
			this._touchTarget.addEventListener("touchmove", touchmove);
			this._touchTarget.addEventListener("touchend", touchend);
			this._touchTarget.addEventListener("touchcancel", touchend);
		}
		if (DDTouch.wasDelayed) this.el.classList.add("ui-draggable-armed");
		e.preventDefault();
		if (document.activeElement) document.activeElement.blur();
		DDManager.mouseHandled = true;
		DDManager.mouseHandledTimeStamp = e.timeStamp;
		return true;
	}
	/** @internal method to call actual drag event */
	_callDrag(e) {
		if (!this.dragging) return;
		const ev = Utils.initEvent(e, {
			target: this.el,
			type: "drag"
		});
		if (this.option.drag) this.option.drag(ev, this.ui());
		this.triggerEvent("drag", ev);
	}
	/**
	* @internal fraction of the dragged item over the given drop target (a sub-grid's whole cell, as its nested .grid-stack
	* is only as tall as its rows), or undefined while a sub-grid is still sliding into place: its parent grid pushes it
	* out of our way as we go in or out, and deciding on that mid-way position would flip us right back.
	*/
	_overlap(drop, rect) {
		var _drop$eventEl$getAnim, _drop$eventEl, _drop$el$checkVisibil, _drop$el;
		if (drop.eventEl !== drop.el && ((_drop$eventEl$getAnim = (_drop$eventEl = drop.eventEl).getAnimations) === null || _drop$eventEl$getAnim === void 0 ? void 0 : _drop$eventEl$getAnim.call(_drop$eventEl).some((a) => "transitionProperty" in a))) return void 0;
		const b = drop.eventEl.getBoundingClientRect();
		if (((_drop$el$checkVisibil = (_drop$el = drop.el).checkVisibility) === null || _drop$el$checkVisibil === void 0 ? void 0 : _drop$el$checkVisibil.call(_drop$el)) === false) return DDDroppable.inMiddle(rect, b) ? 1 : 0;
		return DDDroppable.overlap(rect, b);
	}
	/** @internal what's measured against drop targets (screen px): the grabbed handle (see _getHandleBox), the widget, else the cursor */
	_dropShape(e) {
		var _this$helper;
		const s = (_this$helper = this.helper) === null || _this$helper === void 0 ? void 0 : _this$helper.getBoundingClientRect();
		if (!(s === null || s === void 0 ? void 0 : s.width) || !s.height) return {
			left: e.clientX,
			top: e.clientY,
			right: e.clientX + 1,
			bottom: e.clientY + 1,
			width: 1,
			height: 1
		};
		const b = this._handleBox;
		if (!b) return s;
		const left = s.left + b.left, top = s.top + b.top;
		return {
			left,
			top,
			width: b.width,
			height: b.height,
			right: left + b.width,
			bottom: top + b.height
		};
	}
	/**
	* @internal the grabbed handle's spot in the widget (px), so a widget dragged by a header goes where that is rather than mostly
	* past an edge. Grown to at least minDropShape of the widget each way (a tiny handle isn't much to hit), kept inside it.
	*/
	_getHandleBox() {
		var _this$mouseDownEvent;
		const target = (_this$mouseDownEvent = this.mouseDownEvent) === null || _this$mouseDownEvent === void 0 ? void 0 : _this$mouseDownEvent.target;
		const handle = target && this.dragEls.find((h) => h !== this.el && h.contains(target));
		if (!handle) return void 0;
		const i = this.el.getBoundingClientRect(), h = handle.getBoundingClientRect();
		if (!h.width || !h.height) return void 0;
		const fit = (start, size, max) => {
			const s = Math.min(max, Math.max(size, max * DDDraggable.minDropShape));
			return [Math.max(0, Math.min(max - s, start - (s - size) / 2)), s];
		};
		const [left, width] = fit(h.left - i.left, h.width, i.width);
		const [top, height] = fit(h.top - i.top, h.height, i.height);
		return {
			left,
			top,
			width,
			height
		};
	}
	/**
	* Which grid (or trash) we're over goes by how much of the item is over it rather than where the cursor is, which depends on
	* where the item was grabbed (and can't get it above/below a sub-grid flush with its parent's edge, as both share that edge).
	* Go into the innermost one under the item's center once enough of it is over it (DDDroppable.enterOver - more for a
	* sub-grid, so coming in at the edge of a nest we go into its outer grid first, as we come out of it), and out once not
	* enough is (stayOver) to the closest outer grid still having enough of it. Going to a neighbor instead takes clearly
	* more of it over that one than ours (switchBy).
	*/
	_checkDropTarget(e) {
		var _document$elementFrom, _document, _this$_overlap3;
		const rect = this._dropShape(e);
		const cur = DDManager.dropElement;
		const x = rect.left + rect.width / 2, y = rect.top + rect.height / 2;
		let el = (_document$elementFrom = (_document = document).elementFromPoint) === null || _document$elementFrom === void 0 ? void 0 : _document$elementFrom.call(_document, x, y);
		while (el === null || el === void 0 ? void 0 : el.shadowRoot) {
			var _el$shadowRoot$elemen, _el$shadowRoot;
			const inner = (_el$shadowRoot$elemen = (_el$shadowRoot = el.shadowRoot).elementFromPoint) === null || _el$shadowRoot$elemen === void 0 ? void 0 : _el$shadowRoot$elemen.call(_el$shadowRoot, x, y);
			if (!inner || !el.shadowRoot.contains(inner)) break;
			el = inner;
		}
		const under = [];
		for (; el; el = DDDroppable.parentOf(el)) {
			const d = DDDroppable.byEventEl.get(el);
			if (d && !d.disabled && d._canDrop(this.el)) under.push(d);
		}
		const kind = (d) => !d.el.gridstack ? "trash" : d.parentDroppable() ? "sub" : "grid";
		const over = cur ? this._overlap(cur, rect) : 0;
		if (over === void 0) return;
		for (const d of under) {
			var _this$_overlap;
			if (cur === null || cur === void 0 ? void 0 : cur.within(d)) break;
			const o = (_this$_overlap = this._overlap(d, rect)) !== null && _this$_overlap !== void 0 ? _this$_overlap : 0;
			const neighbor = cur && !d.within(cur) && DDDroppable.overlap(d.eventEl.getBoundingClientRect(), cur.eventEl.getBoundingClientRect()) < .5;
			if (o >= (neighbor && cur.within(d.parentDroppable()) ? .5 : DDDroppable.enterOver[kind(d)]) && (!neighbor || o >= over + DDDroppable.switchBy)) return d._mouseEnter(e);
		}
		if (!cur || over >= DDDroppable.stayOver[kind(cur)]) return;
		if (under.some((d) => {
			var _this$_overlap2;
			return !cur.within(d) && ((_this$_overlap2 = this._overlap(d, rect)) !== null && _this$_overlap2 !== void 0 ? _this$_overlap2 : 0) >= .5;
		})) return;
		let to = cur.parentDroppable();
		while (to && !(to._canDrop(this.el) && ((_this$_overlap3 = this._overlap(to, rect)) !== null && _this$_overlap3 !== void 0 ? _this$_overlap3 : 1) >= DDDroppable.stayOver[kind(to)])) to = to.parentDroppable();
		if (to) to._mouseEnter(e);
		else cur._mouseLeave(e);
	}
	/** @internal called when the main page (after successful mousedown) receives a move event to drag the item around the screen */
	_mouseMove(e) {
		const s = this.mouseDownEvent;
		this.lastDrag = e;
		if (this.dragging) {
			this._dragFollow(e);
			if (DDManager.pauseDrag) {
				const pause = Number.isInteger(DDManager.pauseDrag) ? DDManager.pauseDrag : 100;
				if (this.dragTimeout) window.clearTimeout(this.dragTimeout);
				this.dragTimeout = window.setTimeout(() => this._callDrag(e), pause);
			} else this._callDrag(e);
			this._checkDropTarget(e);
			if (!DDManager.dropElement && this._autoScrollContainer) this._checkAutoScroll();
		} else if (Math.abs(e.x - s.x) + Math.abs(e.y - s.y) > 3) {
			var _this$el$gridstackNod;
			/**
			* don't start unless we've moved at least 3 pixels
			*/
			this.dragging = true;
			Utils.pauseIframePointerEvents(true);
			this.el.classList.remove("ui-draggable-armed");
			DDManager.dragElement = this;
			this._handleBox = this._getHandleBox();
			const grid = (_this$el$gridstackNod = this.el.gridstackNode) === null || _this$el$gridstackNod === void 0 ? void 0 : _this$el$gridstackNod.grid;
			if (grid) {
				var _grid$el$ddElement, _grid$opts$draggable;
				DDManager.dropElement = (_grid$el$ddElement = grid.el.ddElement) === null || _grid$el$ddElement === void 0 ? void 0 : _grid$el$ddElement.ddDroppable;
				if (((_grid$opts$draggable = grid.opts.draggable) === null || _grid$opts$draggable === void 0 ? void 0 : _grid$opts$draggable.scroll) !== false) this._autoScrollContainer = Utils.getScrollElement(grid.el);
			} else delete DDManager.dropElement;
			this.helper = this._createHelper();
			this._setupHelperContainmentStyle();
			this.dragTransform = Utils.getValuesFromTransformedElement(this.helperContainment);
			this._cbDrift = {
				dx: 0,
				dy: 0
			};
			this.dragOffset = this._getDragOffset(e, this.el, this.helperContainment);
			document.addEventListener("scroll", this._updateCBDrift, {
				capture: true,
				passive: true
			});
			this._setupHelperStyle(e);
			const ev = Utils.initEvent(e, {
				target: this.el,
				type: "dragstart"
			});
			if (this.option.start) this.option.start(ev, this.ui());
			this.triggerEvent("dragstart", ev);
			this._checkAutoScroll();
			document.addEventListener("keydown", this._keyEvent);
		}
		return true;
	}
	/** @internal call when the mouse gets released to drop the item at current location */
	_mouseUp(e) {
		this._stopScrolling();
		this.el.classList.remove("ui-draggable-armed");
		document.removeEventListener("mousemove", this._mouseMove, true);
		document.removeEventListener("mouseup", this._mouseUp, true);
		if (isTouch && this._touchTarget) {
			this._touchTarget.removeEventListener("touchmove", touchmove);
			this._touchTarget.removeEventListener("touchend", touchend);
			this._touchTarget.removeEventListener("touchcancel", touchend);
			delete this._touchTarget;
		}
		if (this.dragging) {
			var _this$el$gridstackNod2, _DDManager$dropElemen, _DDManager$dropElemen2;
			delete this.dragging;
			Utils.pauseIframePointerEvents(false);
			(_this$el$gridstackNod2 = this.el.gridstackNode) === null || _this$el$gridstackNod2 === void 0 || delete _this$el$gridstackNod2._origRotate;
			document.removeEventListener("keydown", this._keyEvent);
			document.removeEventListener("scroll", this._updateCBDrift, true);
			this._cbDrift = {
				dx: 0,
				dy: 0
			};
			delete this._handleBox;
			(_DDManager$dropElemen = DDManager.dropElement) === null || _DDManager$dropElemen === void 0 || _DDManager$dropElemen.el.classList.remove("ui-droppable-over");
			if (((_DDManager$dropElemen2 = DDManager.dropElement) === null || _DDManager$dropElemen2 === void 0 ? void 0 : _DDManager$dropElemen2.el) === this.el.parentElement) delete DDManager.dropElement;
			this.helperContainment.style.position = this.parentOriginStylePosition || null;
			if (this.helper && this.helper !== this.el) this.helper.remove();
			this._removeHelperStyle();
			const ev = Utils.initEvent(e, {
				target: this.el,
				type: "dragstop"
			});
			if (this.option.stop) this.option.stop(ev);
			this.triggerEvent("dragstop", ev);
			if (DDManager.dropElement) DDManager.dropElement.drop(e);
		}
		delete this.helper;
		delete this.mouseDownEvent;
		delete DDManager.dragElement;
		delete DDManager.dropElement;
		delete DDManager.mouseHandled;
		delete DDManager.mouseHandledTimeStamp;
		DDTouch.touchHandled = false;
		e.preventDefault();
	}
	/** @internal call when keys are being pressed - use Esc to cancel, R to rotate */
	_keyEvent(e) {
		var _DDManager$dropElemen3;
		const n = this.el.gridstackNode;
		const grid = (n === null || n === void 0 ? void 0 : n.grid) || ((_DDManager$dropElemen3 = DDManager.dropElement) === null || _DDManager$dropElemen3 === void 0 || (_DDManager$dropElemen3 = _DDManager$dropElemen3.el) === null || _DDManager$dropElemen3 === void 0 ? void 0 : _DDManager$dropElemen3.gridstack);
		if (e.key === "Escape") {
			if (n && n._origRotate) {
				n._orig = n._origRotate;
				delete n._origRotate;
			}
			grid === null || grid === void 0 || grid.cancelDrag();
			this._mouseUp(this.mouseDownEvent);
		} else if (n && grid && (e.key === "r" || e.key === "R")) {
			if (!Utils.canBeRotated(n)) return;
			n._origRotate = n._origRotate || _objectSpread2({}, n._orig);
			delete n._moving;
			grid.setAnimation(false).rotate(n.el, {
				top: -this.dragOffset.offsetTop,
				left: -this.dragOffset.offsetX
			}).setAnimation();
			n._moving = true;
			this.dragOffset = this._getDragOffset(this.lastDrag, n.el, this.helperContainment);
			this._handleBox = this._getHandleBox();
			this.helper.style.width = this.dragOffset.width + "px";
			this.helper.style.height = this.dragOffset.height + "px";
			Utils.swap(n._orig, "w", "h");
			delete n._rect;
			this._mouseMove(this.lastDrag);
		}
	}
	/** @internal create a clone copy (or user defined method) of the original drag item if set */
	_createHelper() {
		let helper = this.el;
		if (typeof this.option.helper === "function") helper = this.option.helper(this.el);
		else if (this.option.helper === "clone") helper = Utils.cloneNode(this.el);
		if (!helper.parentElement) {
			var _this$option$appendTo;
			Utils.appendTo(helper, this.option.appendTo === "parent" ? this.el.parentElement : (_this$option$appendTo = this.option.appendTo) !== null && _this$option$appendTo !== void 0 ? _this$option$appendTo : "body");
		}
		this.dragElementOriginStyle = DDDraggable.originStyleProp.map((prop) => this.el.style[prop]);
		return helper;
	}
	/** @internal set the fix position of the dragged item */
	_setupHelperStyle(e) {
		var _this$el$gridstackNod3;
		this.helper.classList.add("ui-draggable-dragging");
		(_this$el$gridstackNod3 = this.el.gridstackNode) === null || _this$el$gridstackNod3 === void 0 || (_this$el$gridstackNod3 = _this$el$gridstackNod3.grid) === null || _this$el$gridstackNod3 === void 0 || _this$el$gridstackNod3.el.classList.add("grid-stack-dragging");
		const style = this.helper.style;
		style.pointerEvents = "none";
		style.width = this.dragOffset.width + "px";
		style.height = this.dragOffset.height + "px";
		style.willChange = "left, right, top";
		style.position = "fixed";
		this._dragFollow(e);
		style.transition = "none";
		setTimeout(() => {
			if (this.helper) style.transition = null;
		}, 0);
		return this;
	}
	/** @internal restore back the original style before dragging */
	_removeHelperStyle() {
		var _ref, _this$helper2;
		this.helper.classList.remove("ui-draggable-dragging");
		(_ref = this.el._gridstackNodeOrig || this.el.gridstackNode) === null || _ref === void 0 || (_ref = _ref.grid) === null || _ref === void 0 || _ref.el.classList.remove("grid-stack-dragging");
		const node = (_this$helper2 = this.helper) === null || _this$helper2 === void 0 ? void 0 : _this$helper2.gridstackNode;
		if (!(node === null || node === void 0 ? void 0 : node._isAboutToRemove) && this.dragElementOriginStyle) {
			const helper = this.helper;
			const originStyle = this.dragElementOriginStyle;
			const idxOf = DDDraggable.originStyleProp.indexOf("transition");
			const transition = originStyle[idxOf] || null;
			helper.style.transition = originStyle[idxOf] = "none";
			const hStyle = helper.style;
			DDDraggable.originStyleProp.forEach((prop, i) => hStyle[prop] = originStyle[i] || null);
			setTimeout(() => helper.style.transition = transition || "", 50);
		}
		delete this.dragElementOriginStyle;
		return this;
	}
	/** @internal updates the top/left position to follow the mouse */
	_dragFollow(e) {
		const style = this.helper.style;
		const offset = this.dragOffset;
		const { dx, dy } = this._cbDrift;
		if (this.option.rtl) {
			style.right = (window.innerWidth - e.clientX + offset.offsetX + dx) * this.dragTransform.xScale + "px";
			if (style.left) style.left = "";
		} else {
			style.left = (e.clientX + offset.offsetX - dx) * this.dragTransform.xScale + "px";
			if (style.right) style.right = "";
		}
		style.top = (e.clientY + offset.offsetTop - dy) * this.dragTransform.yScale + "px";
	}
	/** @internal */
	_setupHelperContainmentStyle() {
		this.helperContainment = this.helper.parentElement;
		if (this.helper.style.position !== "fixed") {
			this.parentOriginStylePosition = this.helperContainment.style.position;
			if (getComputedStyle(this.helperContainment).position.match(/static/)) this.helperContainment.style.position = "relative";
		}
		return this;
	}
	/** @internal */
	_getDragOffset(event, el, parent) {
		let xformOffsetX = 0;
		let xformOffsetY = 0;
		if (parent) {
			xformOffsetX = this.dragTransform.xOffset;
			xformOffsetY = this.dragTransform.yOffset;
		}
		const targetOffset = el.getBoundingClientRect();
		let x = this.option.rtl ? targetOffset.right : targetOffset.left;
		let offsetX = this.option.rtl ? event.clientX - targetOffset.right + xformOffsetX : -event.clientX + targetOffset.left - xformOffsetX;
		return {
			x,
			top: targetOffset.top,
			offsetX,
			offsetTop: -event.clientY + targetOffset.top - xformOffsetY,
			width: targetOffset.width * this.dragTransform.xScale,
			height: targetOffset.height * this.dragTransform.yScale
		};
	}
	/** @internal starts or continues auto-scroll when the cursor nears a scroll edge during a drag.
	* Takes the grid's own element to find the scroll container so external/sidebar drags work too (#2074). */
	updateScrollPosition(gridEl) {
		this._autoScrollContainer = Utils.getScrollElement(gridEl);
		this._checkAutoScroll();
	}
	/** @internal start/stop auto-scroll of _autoScrollContainer for the current cursor position */
	_checkAutoScroll() {
		var _this$mouseDownEvent$, _this$mouseDownEvent2;
		if (!this.lastDrag || !this.helper || !this._autoScrollContainer) return;
		const y = this.lastDrag.clientY;
		const amount = this._getScrollAmount(this.helper, this._autoScrollContainer, y);
		if (!amount) {
			this._stopScrolling();
			return;
		}
		if (this._autoScrollAnimId) return;
		const dir = Math.sign(amount);
		const moved = (y - ((_this$mouseDownEvent$ = (_this$mouseDownEvent2 = this.mouseDownEvent) === null || _this$mouseDownEvent2 === void 0 ? void 0 : _this$mouseDownEvent2.clientY) !== null && _this$mouseDownEvent$ !== void 0 ? _this$mouseDownEvent$ : y)) * dir;
		const edges = this._scrollEdges(this._autoScrollContainer);
		const toEdge = dir < 0 ? y - edges.top : edges.bottom - y;
		if (moved >= DDDraggable.autoScrollStartMove || toEdge <= DDDraggable.autoScrollStartMove) this._autoScrollAnimId = requestAnimationFrame(this._autoScrollTick);
	}
	/** @internal V edges (viewport coords) of the scroll container that are actually on screen - what's really
	* visible, NOT window.innerHeight which sits under iOS's overlaying tool bars (#2666) */
	_scrollEdges(scrollEl) {
		const rect = scrollEl.getBoundingClientRect();
		const view = Utils.getVisibleViewport();
		return {
			top: Math.max(rect.top, view.top),
			bottom: Math.min(rect.bottom, view.bottom)
		};
	}
	/** @internal how many px to scroll this frame based on the CURSOR: negative = up, positive = down, 0 = don't scroll.
	* We trigger off the cursor nearing an edge (intentional - the user is driving toward it) rather than the dragged
	* box touching it: an item taller than the view overhangs both edges for the whole drag and would scroll non-stop
	* (#3356). We still require the item to be clipped on that side so we don't scroll when nothing of it is left to
	* reveal that way. Speed ramps up the closer the cursor gets to the edge, capped at `_autoScrollMaxSpeed`. */
	_getScrollAmount(el, scrollEl, clientY) {
		const elRect = el.getBoundingClientRect();
		const { top: topEdge, bottom: botEdge } = this._scrollEdges(scrollEl);
		if (botEdge <= topEdge) return 0;
		const band = Math.max((botEdge - topEdge) * DDDraggable.autoScrollBand, DDDraggable.autoScrollBandMin);
		if (!this._autoScrollMaxSpeed) this._autoScrollMaxSpeed = Math.max((botEdge - topEdge) / 50, 12);
		const ramp = (depth) => this._autoScrollMaxSpeed * (DDDraggable.autoScrollMinRatio + (1 - DDDraggable.autoScrollMinRatio) * Math.min(depth / band, 1));
		const topDepth = topEdge + band - clientY;
		if (topDepth > 0 && elRect.top < topEdge - 1) return -ramp(topDepth);
		const botDepth = clientY - (botEdge - band);
		if (botDepth > 0 && elRect.bottom > botEdge + 1) return ramp(botDepth);
		return 0;
	}
	/** @internal stop any active auto-scroll animation */
	_stopScrolling() {
		if (this._autoScrollAnimId) {
			cancelAnimationFrame(this._autoScrollAnimId);
			delete this._autoScrollAnimId;
		}
	}
	/** @internal TODO: set to public as called by DDDroppable! */
	ui() {
		const containmentRect = this.el.parentElement.getBoundingClientRect();
		const offset = this.helper.getBoundingClientRect();
		const leftPos = this.option.rtl ? (containmentRect.right - offset.right) * this.dragTransform.xScale : (offset.left - containmentRect.left) * this.dragTransform.xScale;
		return { position: {
			top: (offset.top - containmentRect.top) * this.dragTransform.yScale,
			left: leftPos
		} };
	}
};
/** @internal properties we change during dragging, and restore back */
DDDraggable.originStyleProp = [
	"width",
	"height",
	"transform",
	"transform-origin",
	"transition",
	"pointerEvents",
	"position",
	"left",
	"right",
	"top",
	"minWidth",
	"willChange"
];
/** @internal smallest the handle drop targets are measured by can be, as a fraction of the widget each way */
DDDraggable.minDropShape = .1;
/** @internal auto-scroll trigger band: cursor within this fraction of the visible scroll height from an
* edge starts scrolling, with a px floor so short containers still trigger. See _getScrollAmount() #3356 */
DDDraggable.autoScrollBand = .08;
DDDraggable.autoScrollBandMin = 30;
/** @internal min fraction of max speed when the cursor just enters the band, ramping to full at the edge #3356 */
DDDraggable.autoScrollMinRatio = .4;
/** @internal px the cursor must have moved toward an edge (from where the drag started) before auto-scroll
* STARTS - unless it's already this close to the edge (or past it). So sitting in the band, or sliding
* sideways along it, with a clipped item doesn't scroll - only heading for that edge does #3356 */
DDDraggable.autoScrollStartMove = 10;
// node_modules/gridstack/dist/dd-element.js
/**
* dd-elements.ts 14.1.1
* Copyright (c) 2021-2026 Alain Dumesny - see GridStack root license
*/
var DDElement = class DDElement {
	static init(el) {
		if (!el.ddElement) el.ddElement = new DDElement(el);
		return el.ddElement;
	}
	constructor(el) {
		this.el = el;
	}
	on(eventName, callback) {
		if (this.ddDraggable && [
			"drag",
			"dragstart",
			"dragstop"
		].indexOf(eventName) > -1) this.ddDraggable.on(eventName, callback);
		else if (this.ddDroppable && [
			"drop",
			"dropover",
			"dropout"
		].indexOf(eventName) > -1) this.ddDroppable.on(eventName, callback);
		else if (this.ddResizable && [
			"resizestart",
			"resize",
			"resizestop"
		].indexOf(eventName) > -1) this.ddResizable.on(eventName, callback);
		return this;
	}
	off(eventName) {
		if (this.ddDraggable && [
			"drag",
			"dragstart",
			"dragstop"
		].indexOf(eventName) > -1) this.ddDraggable.off(eventName);
		else if (this.ddDroppable && [
			"drop",
			"dropover",
			"dropout"
		].indexOf(eventName) > -1) this.ddDroppable.off(eventName);
		else if (this.ddResizable && [
			"resizestart",
			"resize",
			"resizestop"
		].indexOf(eventName) > -1) this.ddResizable.off(eventName);
		return this;
	}
	setupDraggable(opts) {
		if (!this.ddDraggable) this.ddDraggable = new DDDraggable(this.el, opts);
		else this.ddDraggable.updateOption(opts);
		return this;
	}
	cleanDraggable() {
		if (this.ddDraggable) {
			this.ddDraggable.destroy();
			delete this.ddDraggable;
		}
		return this;
	}
	setupResizable(opts) {
		if (!this.ddResizable) this.ddResizable = new DDResizable(this.el, opts);
		else this.ddResizable.updateOption(opts);
		return this;
	}
	cleanResizable() {
		if (this.ddResizable) {
			this.ddResizable.destroy();
			delete this.ddResizable;
		}
		return this;
	}
	setupDroppable(opts) {
		if (!this.ddDroppable) this.ddDroppable = new DDDroppable(this.el, opts);
		else this.ddDroppable.updateOption(opts);
		return this;
	}
	cleanDroppable() {
		if (this.ddDroppable) {
			this.ddDroppable.destroy();
			delete this.ddDroppable;
		}
		return this;
	}
};
// node_modules/gridstack/dist/dd-gridstack.js
/**
* dd-gridstack.ts 14.1.1
* Copyright (c) 2021-2026 Alain Dumesny - see GridStack root license
*/
/**
* HTML Native Mouse and Touch Events Drag and Drop functionality.
*
* This class provides the main drag & drop implementation for GridStack,
* handling resizing, dragging, and dropping of grid items using native HTML5 events.
* It manages the interaction between different DD components and the grid system.
*/
var DDGridStack = class {
	/**
	* Enable/disable/configure resizing for grid elements.
	*
	* @param el - Grid item element(s) to configure
	* @param opts - Resize options or command ('enable', 'disable', 'destroy', 'option', or config object)
	* @param key - Option key when using 'option' command
	* @param value - Option value when using 'option' command
	* @returns this instance for chaining
	*
	* @example
	* dd.resizable(element, 'enable');  // Enable resizing
	* dd.resizable(element, 'option', 'minWidth', 100);  // Set minimum width
	*/
	resizable(el, opts, key, value) {
		this._getDDElements(el, typeof opts === "string" ? opts : void 0).forEach((dEl) => {
			if (opts === "disable" || opts === "enable") dEl.ddResizable && dEl.ddResizable[opts]();
			else if (opts === "destroy") dEl.ddResizable && dEl.cleanResizable();
			else if (opts === "option") dEl.setupResizable({ [key]: value });
			else {
				const grid = dEl.el.gridstackNode.grid;
				let handles = dEl.el.getAttribute("gs-resize-handles") || grid.opts.resizable.handles || "e,s,se";
				if (handles === "all") handles = "n,e,s,w,se,sw,ne,nw";
				const autoHide = !grid.opts.alwaysShowResizeHandle;
				const resOpts = opts;
				dEl.setupResizable(_objectSpread2(_objectSpread2(_objectSpread2({}, grid.opts.resizable), {
					handles,
					autoHide
				}), {
					start: resOpts.start,
					stop: resOpts.stop,
					resize: resOpts.resize,
					rtl: resOpts.rtl
				}));
			}
		});
		return this;
	}
	/**
	* Enable/disable/configure dragging for grid elements.
	*
	* @param el - Grid item element(s) to configure
	* @param opts - Drag options or command ('enable', 'disable', 'destroy', 'option', or config object)
	* @param key - Option key when using 'option' command
	* @param value - Option value when using 'option' command
	* @param rtl - Are we in rtl mode?
	* @returns this instance for chaining
	*
	* @example
	* dd.draggable(element, 'enable');  // Enable dragging
	* dd.draggable(element, {handle: '.drag-handle'});  // Configure drag handle
	*/
	draggable(el, opts, key, value) {
		this._getDDElements(el, typeof opts === "string" ? opts : void 0).forEach((dEl) => {
			if (opts === "disable" || opts === "enable") dEl.ddDraggable && dEl.ddDraggable[opts]();
			else if (opts === "destroy") dEl.ddDraggable && dEl.cleanDraggable();
			else if (opts === "option") dEl.setupDraggable({ [key]: value });
			else {
				const grid = dEl.el.gridstackNode.grid;
				const dragOpts = opts;
				dEl.setupDraggable(_objectSpread2(_objectSpread2({}, grid.opts.draggable), {
					start: dragOpts.start,
					stop: dragOpts.stop,
					drag: dragOpts.drag,
					rtl: dragOpts.rtl
				}));
			}
		});
		return this;
	}
	dragIn(el, opts) {
		this._getDDElements(el).forEach((dEl) => dEl.setupDraggable(opts));
		return this;
	}
	droppable(el, opts, key, value) {
		if (typeof opts !== "string") {
			const o = opts;
			if (typeof o.accept === "function" && !o._accept) {
				o._accept = o.accept;
				o.accept = (el) => o._accept(el);
			}
		}
		const ddOpts = typeof opts === "string" ? opts : void 0;
		this._getDDElements(el, ddOpts).forEach((dEl) => {
			if (opts === "disable" || opts === "enable") dEl.ddDroppable && dEl.ddDroppable[opts]();
			else if (opts === "destroy") dEl.ddDroppable && dEl.cleanDroppable();
			else if (opts === "option") dEl.setupDroppable({ [key]: value });
			else dEl.setupDroppable(opts);
		});
		return this;
	}
	/** true if element is droppable */
	isDroppable(el) {
		var _el$ddElement;
		return !!((el === null || el === void 0 || (_el$ddElement = el.ddElement) === null || _el$ddElement === void 0 ? void 0 : _el$ddElement.ddDroppable) && !el.ddElement.ddDroppable.disabled);
	}
	/** true if element is draggable */
	isDraggable(el) {
		var _el$ddElement2;
		return !!((el === null || el === void 0 || (_el$ddElement2 = el.ddElement) === null || _el$ddElement2 === void 0 ? void 0 : _el$ddElement2.ddDraggable) && !el.ddElement.ddDraggable.disabled);
	}
	/** true if element is draggable */
	isResizable(el) {
		var _el$ddElement3;
		return !!((el === null || el === void 0 || (_el$ddElement3 = el.ddElement) === null || _el$ddElement3 === void 0 ? void 0 : _el$ddElement3.ddResizable) && !el.ddElement.ddResizable.disabled);
	}
	on(el, name, callback) {
		this._getDDElements(el).forEach((dEl) => dEl.on(name, (event) => {
			callback(event, DDManager.dragElement ? DDManager.dragElement.el : event.target, DDManager.dragElement ? DDManager.dragElement.helper : void 0);
		}));
		return this;
	}
	off(el, name) {
		this._getDDElements(el).forEach((dEl) => dEl.off(name));
		return this;
	}
	/** @internal returns a list of DD elements, creating them on the fly by default unless option is to destroy or disable */
	_getDDElements(els, opts) {
		const create = els.gridstack || opts !== "destroy" && opts !== "disable";
		const hosts = Utils.getElements(els);
		if (!hosts.length) return [];
		return hosts.map((e) => e.ddElement || (create ? DDElement.init(e) : null)).filter((d) => !!d);
	}
};
// node_modules/gridstack/dist/gridstack.js
/*!
* GridStack 14.1.1
* https://gridstackjs.com/
*
* Copyright (c) 2021-2026 Alain Dumesny
* see root license https://github.com/gridstack/gridstack.js/tree/master/LICENSE
*/
var _this$el2;
var dd = new DDGridStack();
/**
* Main gridstack class - you will need to call `GridStack.init()` first to initialize your grid.
* Note: your grid elements MUST have the following classes for the CSS layout to work:
* @example
* <div class="grid-stack">
*   <div class="grid-stack-item">
*     <div class="grid-stack-item-content">Item 1</div>
*   </div>
* </div>
*/
var GridStack = class GridStack {
	/**
	* initializing the HTML element, or selector string, into a grid will return the grid. Calling it again will
	* simply return the existing instance (ignore any passed options). There is also an initAll() version that support
	* multiple grids initialization at once. Or you can use addGrid() to create the entire grid from JSON.
	* @param options grid options (optional)
	* @param elOrString element or CSS selector (first one used) to convert to a grid (default to '.grid-stack' class selector)
	*
	* @example
	* const grid = GridStack.init();
	*
	* Note: the HTMLElement (of type GridHTMLElement) will store a `gridstack: GridStack` value that can be retrieve later
	* const grid = document.querySelector('.grid-stack').gridstack;
	*/
	static init(options = {}, elOrString = ".grid-stack") {
		if (typeof document === "undefined") return null;
		const el = GridStack.getGridElement(elOrString);
		if (!el) {
			if (typeof elOrString === "string") console.error("GridStack.initAll() no grid was found with selector \"" + elOrString + "\" - element missing or wrong selector ?\nNote: \".grid-stack\" is required for proper CSS styling and drag/drop, and is the default selector.");
			else console.error("GridStack.init() no grid element was passed.");
			return null;
		}
		if (!el.gridstack) el.gridstack = new GridStack(el, Utils.cloneDeep(options));
		return el.gridstack;
	}
	/**
	* Will initialize a list of elements (given a selector) and return an array of grids.
	* @param options grid options (optional)
	* @param selector elements selector to convert to grids (default to '.grid-stack' class selector)
	*
	* @example
	* const grids = GridStack.initAll();
	* grids.forEach(...)
	*/
	static initAll(options = {}, selector = ".grid-stack") {
		const grids = [];
		if (typeof document === "undefined") return grids;
		GridStack.getGridElements(selector).forEach((el) => {
			if (!el.gridstack) el.gridstack = new GridStack(el, Utils.cloneDeep(options));
			grids.push(el.gridstack);
		});
		if (grids.length === 0) console.error("GridStack.initAll() no grid was found with selector \"" + selector + "\" - element missing or wrong selector ?\nNote: \".grid-stack\" is required for proper CSS styling and drag/drop, and is the default selector.");
		return grids;
	}
	/**
	* call to create a grid with the given options, including loading any children from JSON structure. This will call GridStack.init(), then
	* grid.load() on any passed children (recursively). Great alternative to calling init() if you want entire grid to come from
	* JSON serialized data, including options.
	* @param parent HTML element parent to the grid
	* @param opt grids options used to initialize the grid, and list of children
	*/
	static addGrid(parent, opt = {}) {
		if (!parent) return null;
		let el = parent;
		if (el.gridstack) {
			const grid = el.gridstack;
			if (opt) grid.opts = _objectSpread2(_objectSpread2({}, grid.opts), opt);
			if (opt.children !== void 0) grid.load(opt.children);
			return grid;
		}
		if (!parent.classList.contains("grid-stack") || GridStack.addRemoveCB) {
			if (GridStack.addRemoveCB) el = GridStack.addRemoveCB(parent, opt, true, true);
			else el = Utils.createDiv(["grid-stack", opt.class], parent);
		}
		return GridStack.init(opt, el);
	}
	/** call this method to register your engine instead of the default one.
	* See instead `GridStackOptions.engineClass` if you only need to
	* replace just one instance.
	*/
	static registerEngine(engineClass) {
		GridStack.engineClass = engineClass;
	}
	/** @internal migrates the old `float: boolean` option (removed) to the new `mode` option, for JS callers/saved JSON that still pass it */
	static _migrateFloat(o) {
		const legacyFloat = o.float;
		if (legacyFloat !== void 0) {
			if (o.mode === void 0) o.mode = legacyFloat ? "float" : "top";
			delete o.float;
		}
	}
	/**
	* @internal create placeholder DIV as needed
	* @returns the placeholder element for indicating drop zones during drag operations
	*/
	get placeholder() {
		if (!this._placeholder) {
			this._placeholder = Utils.createDiv([
				this.opts.placeholderClass,
				gridDefaults.itemClass,
				this.opts.itemClass
			]);
			const placeholderChild = Utils.createDiv(["placeholder-content"], this._placeholder);
			if (this.opts.placeholderText) placeholderChild.textContent = this.opts.placeholderText;
		}
		return this._placeholder;
	}
	/**
	* Construct a grid item from the given element and options
	* @param el the HTML element tied to this grid after it's been initialized
	* @param opts grid options - public for classes to access, but use methods to modify!
	*/
	constructor(el, opts = {}) {
		var _opts$draggable;
		this.el = el;
		this.opts = opts;
		/** time to wait for animation (if enabled) to be done so content sizing can happen */
		this.animationDelay = 310;
		/** @internal */
		this._gsEventHandler = {};
		/** @internal extra row added when dragging at the bottom of the grid */
		this._extraDragRow = 0;
		/** @internal meant to store the scale of the active grid */
		this.dragTransform = {
			xScale: 1,
			yScale: 1,
			xOffset: 0,
			yOffset: 0
		};
		el.gridstack = this;
		this.opts = opts = opts || {};
		GridStack._migrateFloat(opts);
		if (!el.classList.contains("grid-stack")) this.el.classList.add("grid-stack");
		if (opts.row) {
			opts.minRow = opts.maxRow = opts.row;
			delete opts.row;
		}
		const rowAttr = Utils.toNumber(el.getAttribute("gs-row"));
		if (opts.column === "auto") delete opts.column;
		if (opts.alwaysShowResizeHandle !== void 0) opts._alwaysShowResizeHandle = opts.alwaysShowResizeHandle;
		const resp = opts.columnOpts;
		if (resp) {
			const bk = resp.breakpoints;
			if (!resp.columnWidth && !(bk === null || bk === void 0 ? void 0 : bk.length)) delete opts.columnOpts;
			else {
				var _resp$columnMax;
				if (bk && bk.length > 1) {
					bk.sort((a, b) => (b.w || 0) - (a.w || 0));
					delete resp.columnWidth;
				}
				(_resp$columnMax = resp.columnMax) !== null && _resp$columnMax !== void 0 || (resp.columnMax = 12);
			}
		}
		const defaults = _objectSpread2(_objectSpread2({}, Utils.cloneDeep(gridDefaults)), {}, {
			column: Utils.toNumber(el.getAttribute("gs-column")) || gridDefaults.column,
			minRow: rowAttr ? rowAttr : Utils.toNumber(el.getAttribute("gs-min-row")) || gridDefaults.minRow,
			maxRow: rowAttr ? rowAttr : Utils.toNumber(el.getAttribute("gs-max-row")) || gridDefaults.maxRow,
			staticGrid: Utils.toBool(el.getAttribute("gs-static")) || gridDefaults.staticGrid,
			sizeToContent: Utils.toBool(el.getAttribute("gs-size-to-content")) || void 0,
			draggable: { handle: (opts.handleClass ? "." + opts.handleClass : opts.handle ? opts.handle : "") || gridDefaults.draggable.handle },
			removableOptions: {
				accept: opts.itemClass || gridDefaults.removableOptions.accept,
				decline: gridDefaults.removableOptions.decline
			}
		});
		if (el.getAttribute("gs-animate")) defaults.animate = Utils.toBool(el.getAttribute("gs-animate"));
		opts = Utils.defaults(opts, defaults);
		this._initMargin();
		this.checkDynamicColumn();
		this._updateColumnVar(opts);
		if (opts.rtl === "auto") opts.rtl = el.style.direction === "rtl";
		if (opts.rtl) this.el.classList.add("grid-stack-rtl");
		const parentGridItem = this.el.closest("." + gridDefaults.itemClass);
		const parentNode = parentGridItem === null || parentGridItem === void 0 ? void 0 : parentGridItem.gridstackNode;
		if (parentNode) {
			parentNode.subGrid = this;
			this.parentGridNode = parentNode;
			this.el.classList.add("grid-stack-nested");
			parentNode.el.classList.add("grid-stack-sub-grid");
		}
		this._isAutoCellHeight = opts.cellHeight === "auto";
		this._isFillCellHeight = opts.cellHeight === "fill";
		if (this._isAutoCellHeight || this._isFillCellHeight || opts.cellHeight === "initial") this.cellHeight(void 0);
		else {
			if (typeof opts.cellHeight == "number" && opts.cellHeightUnit && opts.cellHeightUnit !== gridDefaults.cellHeightUnit) {
				opts.cellHeight = opts.cellHeight + opts.cellHeightUnit;
				delete opts.cellHeightUnit;
			}
			const val = opts.cellHeight;
			delete opts.cellHeight;
			this.cellHeight(val);
		}
		if (opts.alwaysShowResizeHandle === "mobile") opts.alwaysShowResizeHandle = isTouch;
		this._setStaticClass();
		const engineClass = opts.engineClass || GridStack.engineClass || GridStackEngine;
		this.engine = new engineClass({
			column: this.getColumn(),
			mode: opts.mode,
			maxRow: opts.maxRow,
			onChange: (cbNodes) => {
				cbNodes.forEach((n) => {
					const el = n.el;
					if (!el) return;
					if (n._removeDOM) {
						if (el) el.remove();
						delete n._removeDOM;
					} else this._writePosAttr(el, n);
				});
				this._updateContainerHeight();
			}
		});
		if (opts.auto) {
			this.batchUpdate();
			this.engine._loading = true;
			this.getGridItems().forEach((el) => this._prepareElement(el));
			delete this.engine._loading;
			this.batchUpdate(false);
		}
		if (opts.children) {
			const children = opts.children;
			delete opts.children;
			if (children.length) this.load(children);
		}
		this.setAnimation();
		if (opts.subGridDynamic && !DDManager.pauseDrag) DDManager.pauseDrag = true;
		if (((_opts$draggable = opts.draggable) === null || _opts$draggable === void 0 ? void 0 : _opts$draggable.pause) !== void 0) DDManager.pauseDrag = opts.draggable.pause;
		this._setupRemoveDrop();
		this._setupAcceptWidget();
		this._updateResizeEvent();
	}
	_updateColumnVar(opts = this.opts) {
		this.el.classList.add("gs-" + opts.column);
		if (typeof opts.column === "number") {
			this.el.style.setProperty("--gs-column-width", `${100 / opts.column}%`);
			this.el.style.setProperty("--gs-columns", String(opts.column));
		}
	}
	/**
	* add a new widget and returns it.
	*
	* Widget will be always placed even if result height is more than actual grid height.
	* You need to use `willItFit()` before calling addWidget for additional check.
	* See also `makeWidget(el)` for DOM element.
	*
	* @example
	* const grid = GridStack.init();
	* grid.addWidget({w: 3, content: 'hello'});
	*
	* @param w GridStackWidget definition. used MakeWidget(el) if you have dom element instead.
	*/
	addWidget(w) {
		if (!w) return;
		if (typeof w === "string") {
			console.error("V11: GridStack.addWidget() does not support string anymore. see #2736");
			return;
		}
		if (w.ELEMENT_NODE) {
			console.error("V11: GridStack.addWidget() does not support HTMLElement anymore. use makeWidget()");
			return this.makeWidget(w);
		}
		let el;
		let node = w;
		node.grid = this;
		if (node.el) el = node.el;
		else if (GridStack.addRemoveCB) el = GridStack.addRemoveCB(this.el, w, true, false);
		else el = this.createWidgetDivs(node);
		if (!el) return;
		node = el.gridstackNode;
		if (node && el.parentElement === this.el && this.engine.nodes.find((n) => n._id === node._id)) return el;
		const domAttr = this._readAttr(el);
		Utils.defaults(w, domAttr);
		this.engine.prepareNode(w);
		this.el.appendChild(el);
		this.makeWidget(el, w);
		return el;
	}
	/**
	* Create the default grid item divs and content (possibly lazy loaded) by using GridStack.renderCB().
	*
	* @param n GridStackNode definition containing widget configuration
	* @returns the created HTML element with proper grid item structure
	*
	* @example
	* const element = grid.createWidgetDivs({ w: 2, h: 1, content: 'Hello World' });
	*/
	createWidgetDivs(n) {
		const el = Utils.createDiv(["grid-stack-item", this.opts.itemClass]);
		const cont = Utils.createDiv(["grid-stack-item-content"], el);
		if (Utils.lazyLoad(n)) {
			if (!n.visibleObservable) {
				n.visibleObservable = new IntersectionObserver(([entry]) => {
					if (entry.isIntersecting) {
						var _n$visibleObservable, _n$grid;
						(_n$visibleObservable = n.visibleObservable) === null || _n$visibleObservable === void 0 || _n$visibleObservable.disconnect();
						delete n.visibleObservable;
						GridStack.renderCB(cont, n);
						(_n$grid = n.grid) === null || _n$grid === void 0 || _n$grid.prepareDragDrop(n.el);
					}
				});
				window.setTimeout(() => {
					var _n$visibleObservable2;
					return (_n$visibleObservable2 = n.visibleObservable) === null || _n$visibleObservable2 === void 0 ? void 0 : _n$visibleObservable2.observe(el);
				});
			}
		} else GridStack.renderCB(cont, n);
		return el;
	}
	/**
	* Convert an existing gridItem element into a sub-grid with the given (optional) options, else inherit them
	* from the parent's subGrid options.
	* @param el gridItem element to convert
	* @param ops (optional) sub-grid options, else default to node, then parent settings, else defaults
	* @param nodeToAdd (optional) node to add to the newly created sub grid (used when dragging over existing regular item)
	* @param saveContent if true (default) the html inside .grid-stack-content will be saved to child widget
	* @returns newly created grid
	*/
	makeSubGrid(el, ops, nodeToAdd, saveContent = true) {
		var _node$subGrid;
		let node = el.gridstackNode;
		if (!node) node = this.makeWidget(el).gridstackNode;
		if ((_node$subGrid = node.subGrid) === null || _node$subGrid === void 0 ? void 0 : _node$subGrid.el) return node.subGrid;
		let subGridTemplate;
		let grid = this;
		while (grid && !subGridTemplate) {
			var _grid$opts, _grid$parentGridNode;
			subGridTemplate = (_grid$opts = grid.opts) === null || _grid$opts === void 0 ? void 0 : _grid$opts.subGridOpts;
			grid = (_grid$parentGridNode = grid.parentGridNode) === null || _grid$parentGridNode === void 0 ? void 0 : _grid$parentGridNode.grid;
		}
		ops = Utils.cloneDeep(_objectSpread2(_objectSpread2(_objectSpread2({}, this.opts), {}, {
			id: void 0,
			children: void 0,
			column: "auto",
			columnOpts: void 0,
			layout: "list",
			subGridOpts: void 0
		}, subGridTemplate || {}), ops || node.subGridOpts || {}));
		node.subGridOpts = ops;
		let autoColumn = false;
		if (ops.column === "auto") {
			autoColumn = true;
			ops.column = Math.max(node.w || 1, (nodeToAdd === null || nodeToAdd === void 0 ? void 0 : nodeToAdd.w) || 1);
			delete ops.columnOpts;
		}
		let content = node.el.querySelector(".grid-stack-item-content");
		let newItem;
		let newItemOpt;
		if (saveContent) {
			this._removeDD(node.el);
			newItemOpt = _objectSpread2(_objectSpread2({}, node), {}, {
				x: 0,
				y: 0
			});
			Utils.removeInternalForSave(newItemOpt);
			delete newItemOpt.subGridOpts;
			if (node.content) {
				newItemOpt.content = node.content;
				delete node.content;
			}
			if (GridStack.addRemoveCB) newItem = GridStack.addRemoveCB(this.el, newItemOpt, true, false) || void 0;
			else {
				newItem = Utils.createDiv(["grid-stack-item"]);
				newItem.appendChild(content);
				content = Utils.createDiv(["grid-stack-item-content"], node.el);
			}
			this.prepareDragDrop(node.el);
		}
		if (nodeToAdd) {
			const w = autoColumn ? ops.column : node.w;
			const h = node.h + nodeToAdd.h;
			const style = node.el.style;
			style.transition = "none";
			this.update(node.el, {
				w,
				h
			});
			setTimeout(() => style.transition = "");
		}
		const subGrid = node.subGrid = GridStack.addGrid(content, ops) || void 0;
		if (nodeToAdd === null || nodeToAdd === void 0 ? void 0 : nodeToAdd._moving) subGrid._isTemp = true;
		if (autoColumn) subGrid._autoColumn = true;
		if (saveContent) subGrid.makeWidget(newItem, newItemOpt);
		if (nodeToAdd) {
			if (nodeToAdd._moving) window.setTimeout(() => {
				var _subGrid$el$ddElement;
				return (_subGrid$el$ddElement = subGrid.el.ddElement) === null || _subGrid$el$ddElement === void 0 || (_subGrid$el$ddElement = _subGrid$el$ddElement.ddDroppable) === null || _subGrid$el$ddElement === void 0 ? void 0 : _subGrid$el$ddElement._mouseEnter(nodeToAdd._event);
			}, 0);
			else subGrid.makeWidget(node.el, node);
		}
		this.resizeToContentCheck(false, node);
		return subGrid;
	}
	/**
	* called when an item was converted into a nested grid to accommodate a dragged over item, but then item leaves - return back
	* to the original grid-item. Also called to remove empty sub-grids when last item is dragged out (since re-creating is simple)
	*/
	removeAsSubGrid(nodeThatRemoved) {
		var _this$parentGridNode;
		const pGrid = (_this$parentGridNode = this.parentGridNode) === null || _this$parentGridNode === void 0 ? void 0 : _this$parentGridNode.grid;
		if (!pGrid) return;
		pGrid.batchUpdate();
		pGrid.removeWidget(this.parentGridNode.el, true, true);
		this.engine.nodes.forEach((n) => {
			var _n$x, _this$parentGridNode$, _n$y, _this$parentGridNode$2;
			n.x = ((_n$x = n.x) !== null && _n$x !== void 0 ? _n$x : 0) + ((_this$parentGridNode$ = this.parentGridNode.x) !== null && _this$parentGridNode$ !== void 0 ? _this$parentGridNode$ : 0);
			n.y = ((_n$y = n.y) !== null && _n$y !== void 0 ? _n$y : 0) + ((_this$parentGridNode$2 = this.parentGridNode.y) !== null && _this$parentGridNode$2 !== void 0 ? _this$parentGridNode$2 : 0);
			this._removeDD(n.el);
			n.el.remove();
			delete n.el.gridstackNode;
			pGrid.makeWidget(n.el, n);
		});
		pGrid.batchUpdate(false);
		if (this.parentGridNode) delete this.parentGridNode.subGrid;
		delete this.parentGridNode;
		if (nodeThatRemoved) {
			var _nodeThatRemoved$el;
			const origNode = (_nodeThatRemoved$el = nodeThatRemoved.el) === null || _nodeThatRemoved$el === void 0 ? void 0 : _nodeThatRemoved$el.gridstackNode;
			if (origNode && origNode !== nodeThatRemoved) origNode._temporaryRemoved = true;
		}
	}
	/**
	* saves the current layout returning a list of widgets for serialization which might include any nested grids.
	* @param saveContent if true (default) the latest html inside .grid-stack-content will be saved to GridStackWidget.content field, else it will
	* be removed.
	* @param saveGridOpt if true (default false), save the grid options itself, so you can call the new GridStack.addGrid()
	* to recreate everything from scratch. GridStackOptions.children would then contain the widget list instead.
	* @param saveCB callback for each node -> widget, so application can insert additional data to be saved into the widget data structure.
	* @param column if provided, the grid will be saved for the given column size (IFF we have matching internal saved layout, or current layout).
	* Otherwise it will use the largest possible layout (say 12 even if rendering at 1 column) so we can restore to all layouts.
	* NOTE: if you want to save to currently display layout, pass this.getColumn() as column.
	* NOTE2: nested grids will ALWAYS save to the container size to be in sync with parent.
	* @returns list of widgets or full grid option, including .children list of widgets
	*/
	save(saveContent = true, saveGridOpt = false, saveCB = GridStack.saveCB, column) {
		const list = this.engine.save(saveContent, saveCB, column);
		list.forEach((n) => {
			if (saveContent && n.el && !n.subGrid && !saveCB) {
				const itemContent = n.el.querySelector(".grid-stack-item-content");
				n.content = itemContent === null || itemContent === void 0 ? void 0 : itemContent.innerHTML;
				if (!n.content) delete n.content;
			} else {
				var _n$subGrid;
				if (!saveContent && !saveCB) delete n.content;
				if ((_n$subGrid = n.subGrid) === null || _n$subGrid === void 0 ? void 0 : _n$subGrid.el) {
					const column = n.w || n.subGrid.getColumn();
					const listOrOpt = n.subGrid.save(saveContent, saveGridOpt, saveCB, column);
					n.subGridOpts = saveGridOpt ? listOrOpt : { children: listOrOpt };
					delete n.subGrid;
				}
			}
			delete n.el;
		});
		if (saveGridOpt) {
			const o = Utils.cloneDeep(this.opts);
			if (o.marginBottom === o.marginTop && o.marginRight === o.marginLeft && o.marginTop === o.marginRight) {
				o.margin = o.marginTop;
				delete o.marginTop;
				delete o.marginRight;
				delete o.marginBottom;
				delete o.marginLeft;
			}
			if (o.rtl === (this.el.style.direction === "rtl")) o.rtl = "auto";
			if (this._isAutoCellHeight) o.cellHeight = "auto";
			if (this._autoColumn) o.column = "auto";
			const origShow = o._alwaysShowResizeHandle;
			delete o._alwaysShowResizeHandle;
			if (origShow !== void 0) o.alwaysShowResizeHandle = origShow;
			else delete o.alwaysShowResizeHandle;
			Utils.removeInternalAndSame(o, gridDefaults);
			o.children = list;
			return o;
		}
		return list;
	}
	/**
	* Load widgets from a list. This will call update() on each (matching by id) or add/remove widgets that are not there.
	* Used to restore a grid layout for a saved layout list (see `save()`).
	*
	* @param items list of widgets definition to update/create
	* @param addRemove boolean (default true) or callback method can be passed to control if and how missing widgets can be added/removed, giving
	* the user control of insertion.
	* @returns the grid instance for chaining
	*
	* @example
	* // Basic usage with saved layout
	* const savedLayout = grid.save(); // Save current layout
	* // ... later restore it
	* grid.load(savedLayout);
	*
	* // Load with custom add/remove callback
	* grid.load(layout, (items, grid, add) => {
	*   if (add) {
	*     // Custom logic for adding new widgets
	*     items.forEach(item => {
	*       const el = document.createElement('div');
	*       el.innerHTML = item.content || '';
	*       grid.addWidget(el, item);
	*     });
	*   } else {
	*     // Custom logic for removing widgets
	*     items.forEach(item => grid.removeWidget(item.el));
	*   }
	* });
	*
	* // Load without adding/removing missing widgets
	* grid.load(layout, false);
	*
	* @see {@link http://gridstackjs.com/demo/serialization.html} for complete example
	*/
	load(items, addRemove = GridStack.addRemoveCB || true) {
		items.forEach((n) => {
			n.w = n.w || n.minW || 1;
			n.h = n.h || n.minH || 1;
		});
		items = Utils.sort(items);
		this.engine.skipCacheUpdate = this._ignoreLayoutsNodeChange = true;
		let maxColumn = 0;
		items.forEach((n) => {
			maxColumn = Math.max(maxColumn, (n.x || 0) + n.w);
		});
		if (maxColumn > this.engine.defaultColumn) this.engine.defaultColumn = maxColumn;
		const column = this.getColumn();
		if (maxColumn > column) {
			if (this.engine.nodes.length === 0 && this.responseLayout) {
				this.engine.nodes = items;
				this.engine.columnChanged(maxColumn, column, this.responseLayout);
				items = this.engine.nodes;
				this.engine.nodes = [];
				delete this.responseLayout;
			} else this.engine.cacheLayout(items, maxColumn, true);
		}
		const prevCB = GridStack.addRemoveCB;
		if (typeof addRemove === "function") GridStack.addRemoveCB = addRemove;
		const removed = [];
		this.batchUpdate();
		const blank = !this.engine.nodes.length;
		const noAnim = blank && this.opts.animate;
		if (noAnim) this.setAnimation(false);
		if (!blank && addRemove) [...this.engine.nodes].forEach((n) => {
			if (!n.id) return;
			if (!Utils.find(items, n.id)) {
				if (GridStack.addRemoveCB) GridStack.addRemoveCB(this.el, n, false, false);
				removed.push(n);
				this.removeWidget(n.el, true, false);
			}
		});
		this.engine._loading = true;
		const updateNodes = [];
		this.engine.nodes = this.engine.nodes.filter((n) => {
			if (n.id && Utils.find(items, n.id)) {
				updateNodes.push(n);
				return false;
			}
			return true;
		});
		items.forEach((w) => {
			const item = w.id ? Utils.find(updateNodes, w.id) : void 0;
			if (item) {
				var _w$subGridOpts;
				if (Utils.shouldSizeToContent(item)) w.h = item.h;
				this.engine.nodeBoundFix(w);
				if (w.autoPosition || w.x === void 0 || w.y === void 0) {
					w.w = w.w || item.w;
					w.h = w.h || item.h;
					this.engine.findEmptyPosition(w);
				}
				this.engine.nodes.push(item);
				if (Utils.samePos(item, w) && this.engine.nodes.length > 1) {
					this.moveNode(item, _objectSpread2(_objectSpread2({}, w), {}, { forceCollide: true }));
					Utils.copyPos(w, item);
				}
				this.update(item.el, w);
				if ((_w$subGridOpts = w.subGridOpts) === null || _w$subGridOpts === void 0 ? void 0 : _w$subGridOpts.children) {
					const sub = item.el.querySelector(".grid-stack");
					if (sub && sub.gridstack) sub.gridstack.load(w.subGridOpts.children);
				}
			} else if (addRemove) this.addWidget(w);
		});
		delete this.engine._loading;
		this.engine.removedNodes = removed;
		this.batchUpdate(false);
		delete this._ignoreLayoutsNodeChange;
		delete this.engine.skipCacheUpdate;
		prevCB ? GridStack.addRemoveCB = prevCB : delete GridStack.addRemoveCB;
		if (noAnim) this.setAnimation(true, true);
		return this;
	}
	/**
	* use before calling a bunch of `addWidget()` to prevent un-necessary relayouts in between (more efficient)
	* and get a single event callback. You will see no changes until `batchUpdate(false)` is called.
	*/
	batchUpdate(flag = true) {
		this.engine.batchUpdate(flag);
		if (!flag) {
			this._updateContainerHeight();
			this._triggerRemoveEvent();
			this._triggerAddEvent();
			this._triggerChangeEvent();
		}
		return this;
	}
	/**
	* Gets the current cell height in pixels. This takes into account the unit type and converts to pixels if necessary.
	*
	* @param forcePixel if true, forces conversion to pixels even when cellHeight is specified in other units
	* @returns the cell height in pixels
	*
	* @example
	* const height = grid.getCellHeight();
	* console.log('Cell height:', height, 'px');
	*
	* // Force pixel conversion
	* const pixelHeight = grid.getCellHeight(true);
	*/
	getCellHeight(forcePixel = false) {
		if (this.opts.cellHeight && this.opts.cellHeight !== "auto" && (!forcePixel || !this.opts.cellHeightUnit || this.opts.cellHeightUnit === "px")) return this.opts.cellHeight;
		if (this.opts.cellHeightUnit === "rem") return this.opts.cellHeight * parseFloat(getComputedStyle(document.documentElement).fontSize);
		if (this.opts.cellHeightUnit === "em") return this.opts.cellHeight * parseFloat(getComputedStyle(this.el).fontSize);
		if (this.opts.cellHeightUnit === "cm") return this.opts.cellHeight * (96 / 2.54);
		if (this.opts.cellHeightUnit === "mm") return this.opts.cellHeight * (96 / 2.54) / 10;
		if (this.opts.cellHeightUnit === "vw" || this.opts.cellHeightUnit === "vh") {
			const view = this.opts.cellHeightUnit === "vw" ? window.innerWidth || document.documentElement.clientWidth : window.innerHeight || document.documentElement.clientHeight;
			return this.opts.cellHeight * view / 100;
		}
		const el = this.el.querySelector("." + this.opts.itemClass);
		if (el) {
			const h = Utils.toNumber(el.getAttribute("gs-h")) || 1;
			return Math.round(el.offsetHeight / h);
		}
		const rows = parseInt(this.el.getAttribute("gs-current-row") || "0");
		return rows ? Math.round(this.el.getBoundingClientRect().height / rows) : this.opts.cellHeight;
	}
	/**
	* Update current cell height - see `GridStackOptions.cellHeight` for format by updating eh Browser CSS variable.
	*
	* @param val the cell height. Options:
	*   - `undefined`: cells content will be made square (match width minus margin)
	*   - `0`: the CSS will be generated by the application instead
	*   - number: height in pixels
	*   - string: height with units (e.g., '70px', '5rem', '2em')
	* @returns the grid instance for chaining
	*
	* @example
	* grid.cellHeight(100);     // 100px height
	* grid.cellHeight('70px');  // explicit pixel height
	* grid.cellHeight('5rem');  // relative to root font size
	* grid.cellHeight(grid.cellWidth() * 1.2); // aspect ratio
	* grid.cellHeight('auto');  // auto-size based on content
	*/
	cellHeight(val) {
		if (val !== void 0) {
			if (this._isAutoCellHeight !== (val === "auto") || this._isFillCellHeight !== (val === "fill")) {
				this._isAutoCellHeight = val === "auto";
				this._isFillCellHeight = val === "fill";
				this._updateResizeEvent();
			}
		}
		if (val === "initial" || val === "auto" || val === "fill") val = void 0;
		if (val === void 0 && this._isFillCellHeight) {
			let rows = this.getRow() || this.opts.row || this.opts.maxRow || 1;
			const h = this.el.clientHeight;
			if (h > 0) val = Math.max(1, h / rows);
		}
		if (val === void 0) {
			const marginDiff = -this.opts.marginRight - this.opts.marginLeft + this.opts.marginTop + this.opts.marginBottom;
			val = this.cellWidth() + marginDiff;
		}
		const data = Utils.parseHeight(val);
		if (this.opts.cellHeightUnit === data.unit && this.opts.cellHeight === data.h) return this;
		this.opts.cellHeightUnit = data.unit;
		this.opts.cellHeight = data.h;
		this.el.style.setProperty("--gs-cell-height", `${this.opts.cellHeight}${this.opts.cellHeightUnit}`);
		this._updateContainerHeight();
		this.resizeToContentCheck();
		return this;
	}
	/** Gets current cell width. */
	/**
	* Gets the current cell width in pixels. This is calculated based on the grid container width divided by the number of columns.
	*
	* @returns the cell width in pixels
	*
	* @example
	* const width = grid.cellWidth();
	* console.log('Cell width:', width, 'px');
	*
	* // Use cell width to calculate widget dimensions
	* const widgetWidth = width * 3; // For a 3-column wide widget
	*/
	cellWidth() {
		return this._widthOrContainer() / this.getColumn();
	}
	/** return our expected width (or parent) , and optionally of window for dynamic column check */
	_widthOrContainer(forBreakpoint = false) {
		var _this$opts$columnOpts;
		return forBreakpoint && ((_this$opts$columnOpts = this.opts.columnOpts) === null || _this$opts$columnOpts === void 0 ? void 0 : _this$opts$columnOpts.breakpointForWindow) ? window.innerWidth : this.el.clientWidth || this.el.parentElement.clientWidth || window.innerWidth;
	}
	/** checks for dynamic column count for our current size, returning true if changed */
	checkDynamicColumn() {
		var _resp$breakpoints;
		const resp = this.opts.columnOpts;
		if (!resp || !resp.columnWidth && !((_resp$breakpoints = resp.breakpoints) === null || _resp$breakpoints === void 0 ? void 0 : _resp$breakpoints.length)) return false;
		const column = this.getColumn();
		let newColumn = column;
		const w = this._widthOrContainer(true);
		if (resp.columnWidth) newColumn = Math.min(Math.round(w / resp.columnWidth) || 1, resp.columnMax);
		else {
			newColumn = resp.columnMax;
			let i = 0;
			while (i < resp.breakpoints.length && w <= resp.breakpoints[i].w) newColumn = resp.breakpoints[i++].c || column;
		}
		if (newColumn !== column) {
			var _resp$breakpoints2;
			const bk = (_resp$breakpoints2 = resp.breakpoints) === null || _resp$breakpoints2 === void 0 ? void 0 : _resp$breakpoints2.find((b) => b.c === newColumn);
			this.column(newColumn, (bk === null || bk === void 0 ? void 0 : bk.layout) || resp.layout);
			return true;
		}
		return false;
	}
	/**
	* Re-layout grid items to reclaim any empty space. This is useful after removing widgets
	* or when you want to optimize the layout.
	*
	* @param layout layout type. Options:
	*   - 'compact' (default): might re-order items to fill any empty space
	*   - 'list': keep the widget left->right order the same, even if that means leaving an empty slot if things don't fit
	* @param doSort re-sort items first based on x,y position. Set to false to do your own sorting ahead (default: true)
	* @returns the grid instance for chaining
	*
	* @example
	* // Compact layout after removing widgets
	* grid.removeWidget('.widget-to-remove');
	* grid.compact();
	*
	* // Use list layout (preserve order)
	* grid.compact('list');
	*
	* // Compact without sorting first
	* grid.compact('compact', false);
	*/
	compact(layout = "compact", doSort = true) {
		this.engine.compact(layout, doSort);
		this._triggerChangeEvent();
		return this;
	}
	/**
	* Set the number of columns in the grid. Will update existing widgets to conform to new number of columns,
	* as well as cache the original layout so you can revert back to previous positions without loss.
	*
	* Requires `gridstack-extra.css` or `gridstack-extra.min.css` for [2-11] columns,
	* else you will need to generate correct CSS.
	* See: https://github.com/gridstack/gridstack.js#change-grid-columns
	*
	* @param column Integer > 0 (default 12)
	* @param layout specify the type of re-layout that will happen. Options:
	*   - 'moveScale' (default): scale widget positions and sizes
	*   - 'move': keep widget sizes, only move positions
	*   - 'scale': keep widget positions, only scale sizes
	*   - 'none': don't change widget positions or sizes
	*   Note: items will never be outside of the current column boundaries.
	*   Ignored for `column=1` as we always want to vertically stack.
	* @returns the grid instance for chaining
	*
	* @example
	* // Change to 6 columns with default scaling
	* grid.column(6);
	*
	* // Change to 4 columns, only move positions
	* grid.column(4, 'move');
	*
	* // Single column layout (vertical stack)
	* grid.column(1);
	*/
	column(column, layout) {
		var _layout;
		if (!column || column < 1 || this.opts.column === column) return this;
		(_layout = layout) !== null && _layout !== void 0 || (layout = this.opts.mode === "list" || this.opts.mode === "compact" ? this.opts.mode : "moveScale");
		const oldColumn = this.getColumn();
		this.opts.column = column;
		if (!this.engine) {
			this.responseLayout = layout;
			return this;
		}
		this.engine.column = column;
		this.el.classList.remove("gs-" + oldColumn);
		this._updateColumnVar();
		this.engine.columnChanged(oldColumn, column, layout);
		if (this._isAutoCellHeight || this._isFillCellHeight) this.cellHeight();
		this.resizeToContentCheck(true);
		this._ignoreLayoutsNodeChange = true;
		this._triggerChangeEvent();
		delete this._ignoreLayoutsNodeChange;
		return this;
	}
	/**
	* Get the number of columns in the grid (default 12).
	*
	* @returns the current number of columns in the grid
	*
	* @example
	* const columnCount = grid.getColumn(); // returns 12 by default
	*/
	getColumn() {
		return this.opts.column;
	}
	/**
	* Returns an array of grid HTML elements (no placeholder) - used to iterate through our children in DOM order.
	* This method excludes placeholder elements and returns only actual grid items.
	*
	* @returns array of GridItemHTMLElement instances representing all grid items
	*
	* @example
	* const items = grid.getGridItems();
	* items.forEach(item => {
	*   console.log('Item ID:', item.gridstackNode.id);
	* });
	*/
	getGridItems() {
		return Array.from(this.el.children).filter((el) => el.matches("." + this.opts.itemClass) && !el.matches("." + this.opts.placeholderClass));
	}
	/**
	* Returns true if change callbacks should be ignored due to column change, sizeToContent, loading, etc.
	* This is useful for callers who want to implement dirty flag functionality.
	*
	* @returns true if change callbacks are currently being ignored
	*
	* @example
	* if (!grid.isIgnoreChangeCB()) {
	*   // Process the change event
	*   console.log('Grid layout changed');
	* }
	*/
	isIgnoreChangeCB() {
		return !!this._ignoreLayoutsNodeChange;
	}
	/**
	* Destroys a grid instance. DO NOT CALL any methods or access any vars after this as it will free up members.
	* @param removeDOM if `false` grid and items HTML elements will not be removed from the DOM (Optional. Default `true`).
	*/
	destroy(removeDOM = true) {
		var _this$_placeholder;
		if (!this.el) return this;
		this.offAll();
		this._updateResizeEvent(true);
		this.setStatic(true, false);
		this.setAnimation(false);
		if (!removeDOM) {
			this.removeAll(removeDOM);
			this.el.removeAttribute("gs-current-row");
		} else this.el.parentNode.removeChild(this.el);
		if (this.parentGridNode) delete this.parentGridNode.subGrid;
		delete this.parentGridNode;
		delete this.opts;
		(_this$_placeholder = this._placeholder) === null || _this$_placeholder === void 0 || delete _this$_placeholder.gridstackNode;
		delete this._placeholder;
		delete this.engine;
		delete this.el.gridstack;
		delete this.el;
		return this;
	}
	/**
	* Set the layout mode controlling how widgets pack/reflow (default: `'top'`). See {@link GridStackMode}.
	* See [float example](http://gridstackjs.com/demo/float.html) and [list example](http://gridstackjs.com/demo/list.html)
	*
	* @param val the new mode ('top' | 'float' | 'list' | 'compact')
	* @returns the grid instance for chaining
	*
	* @example
	* grid.mode('float'); // no gravity, widgets stay where placed
	* grid.mode('top');   // top gravity packing (default)
	* grid.mode('list');  // continuous sequential reflow, like a re-orderable list
	*/
	mode(val) {
		if (this.opts.mode !== val) {
			this.opts.mode = this.engine.mode = val;
			this._triggerChangeEvent();
		}
		return this;
	}
	/**
	* Get the current layout mode setting.
	*
	* @returns the current mode
	*
	* @example
	* const mode = grid.getMode();
	* console.log('Current mode:', mode);
	*/
	getMode() {
		return this.engine.mode;
	}
	/**
	* Get the position of the cell under a pixel on screen.
	* @param position the position of the pixel to resolve in
	* absolute coordinates, as an object with top and left properties
	* @param useDocRelative if true, value will be based on document position vs parent position (Optional. Default false).
	* Useful when grid is within `position: relative` element
	*
	* Returns an object with properties `x` and `y` i.e. the column and row in the grid.
	*/
	getCellFromPixel(position, useDocRelative = false) {
		const box = this.el.getBoundingClientRect();
		let containerPos;
		if (useDocRelative) containerPos = {
			top: box.top + document.documentElement.scrollTop,
			left: box.left
		};
		else containerPos = {
			top: this.el.offsetTop,
			left: this.el.offsetLeft
		};
		const relativeLeft = position.left - containerPos.left;
		const relativeTop = position.top - containerPos.top;
		const columnWidth = box.width / this.getColumn();
		const rowHeight = box.height / parseInt(this.el.getAttribute("gs-current-row") || "0");
		return {
			x: Math.floor(relativeLeft / columnWidth),
			y: Math.floor(relativeTop / rowHeight)
		};
	}
	/**
	* Returns the current number of rows, which will be at least `minRow` if set.
	* The row count is based on the highest positioned widget in the grid.
	*
	* @returns the current number of rows in the grid
	*
	* @example
	* const rowCount = grid.getRow();
	* console.log('Grid has', rowCount, 'rows');
	*/
	getRow() {
		var _this$engine;
		return Math.max(((_this$engine = this.engine) === null || _this$engine === void 0 ? void 0 : _this$engine.getRow()) || 0, this.opts.minRow || 0);
	}
	/**
	* Checks if the specified rectangular area is empty (no widgets occupy any part of it).
	*
	* @param x the x coordinate (column) of the area to check
	* @param y the y coordinate (row) of the area to check
	* @param w the width in columns of the area to check
	* @param h the height in rows of the area to check
	* @returns true if the area is completely empty, false if any widget overlaps
	*
	* @example
	* // Check if a 2x2 area at position (1,1) is empty
	* if (grid.isAreaEmpty(1, 1, 2, 2)) {
	*   console.log('Area is available for placement');
	* }
	*/
	isAreaEmpty(x, y, w, h) {
		return this.engine.isAreaEmpty(x, y, w, h);
	}
	/**
	* If you add elements to your grid by hand (or have some framework creating DOM), you have to tell gridstack afterwards to make them widgets.
	* If you want gridstack to add the elements for you, use `addWidget()` instead.
	* Makes the given element a widget and returns it.
	*
	* @param els widget or single selector to convert.
	* @param options widget definition to use instead of reading attributes or using default sizing values
	* @returns the converted GridItemHTMLElement
	*
	* @example
	* const grid = GridStack.init();
	*
	* // Create HTML content manually, possibly looking like:
	* // <div id="item-1" gs-x="0" gs-y="0" gs-w="3" gs-h="2"></div>
	* grid.el.innerHTML = '<div id="item-1" gs-w="3"></div><div id="item-2"></div>';
	*
	* // Convert existing elements to widgets
	* grid.makeWidget('#item-1'); // Uses gs-* attributes from DOM
	* grid.makeWidget('#item-2', {w: 2, h: 1, content: 'Hello World'});
	*
	* // Or pass DOM element directly
	* const element = document.getElementById('item-3');
	* grid.makeWidget(element, {x: 0, y: 1, w: 4, h: 2});
	*/
	makeWidget(els, options) {
		const el = GridStack.getElement(els);
		if (!el || el.gridstackNode) return el;
		if (!el.parentElement) this.el.appendChild(el);
		this._prepareElement(el, true, options);
		const node = el.gridstackNode;
		this._updateContainerHeight();
		if (node.subGridOpts) this.makeSubGrid(el, node.subGridOpts, void 0, false);
		let resetIgnoreLayoutsNodeChange = false;
		if (this.opts.column === 1 && !this._ignoreLayoutsNodeChange) resetIgnoreLayoutsNodeChange = this._ignoreLayoutsNodeChange = true;
		this._triggerAddEvent();
		this._triggerChangeEvent();
		if (resetIgnoreLayoutsNodeChange) delete this._ignoreLayoutsNodeChange;
		return el;
	}
	on(name, callback) {
		if (name.indexOf(" ") !== -1) {
			name.split(" ").forEach((name) => this.on(name, callback));
			return this;
		}
		if (name === "change" || name === "added" || name === "removed" || name === "enable" || name === "disable") {
			if (name === "enable" || name === "disable") this._gsEventHandler[name] = (event) => callback(event);
			else this._gsEventHandler[name] = ((event) => {
				if (event.detail) callback(event, event.detail);
			});
			this.el.addEventListener(name, this._gsEventHandler[name]);
		} else if (name === "drag" || name === "dragstart" || name === "dragstop" || name === "resizestart" || name === "resize" || name === "resizestop" || name === "dropped" || name === "resizecontent") this._gsEventHandler[name] = callback;
		else console.error("GridStack.on(" + name + ") event not supported");
		return this;
	}
	/**
	* unsubscribe from the 'on' event GridStackEvent
	* @param name of the event (see possible values) or list of names space separated
	*/
	off(name) {
		if (name.indexOf(" ") !== -1) {
			name.split(" ").forEach((name) => this.off(name));
			return this;
		}
		if (name === "change" || name === "added" || name === "removed" || name === "enable" || name === "disable") {
			if (this._gsEventHandler[name]) this.el.removeEventListener(name, this._gsEventHandler[name]);
		}
		delete this._gsEventHandler[name];
		return this;
	}
	/**
	* Remove all event handlers from the grid. This is useful for cleanup when destroying a grid.
	*
	* @returns the grid instance for chaining
	*
	* @example
	* grid.offAll(); // Remove all event listeners
	*/
	offAll() {
		Object.keys(this._gsEventHandler).forEach((key) => this.off(key));
		return this;
	}
	/**
	* Removes widget from the grid.
	* @param el  widget or selector to modify
	* @param removeDOM if `false` DOM element won't be removed from the tree (Default? true).
	* @param triggerEvent if `false` (quiet mode) element will not be added to removed list and no 'removed' callbacks will be called (Default? true).
	*/
	removeWidget(els, removeDOM = true, triggerEvent = true) {
		if (!els) {
			console.error("Error: GridStack.removeWidget(undefined) called");
			return this;
		}
		GridStack.getElements(els).forEach((el) => {
			if (el.parentElement && el.parentElement !== this.el) return;
			let node = el.gridstackNode;
			if (!node) node = this.engine.nodes.find((n) => el === n.el);
			if (!node) return;
			if (removeDOM && GridStack.addRemoveCB) GridStack.addRemoveCB(this.el, node, false, false);
			delete el.gridstackNode;
			this._removeDD(el);
			this.engine.removeNode(node, removeDOM, triggerEvent);
			if (removeDOM && el.parentElement) el.remove();
		});
		if (triggerEvent) {
			this._triggerRemoveEvent();
			this._triggerChangeEvent();
		}
		return this;
	}
	/**
	* Removes all widgets from the grid.
	* @param removeDOM if `false` DOM elements won't be removed from the tree (Default? `true`).
	* @param triggerEvent if `false` (quiet mode) element will not be added to removed list and no 'removed' callbacks will be called (Default? true).
	*/
	removeAll(removeDOM = true, triggerEvent = true) {
		this.engine.nodes.forEach((n) => {
			if (removeDOM && GridStack.addRemoveCB) GridStack.addRemoveCB(this.el, n, false, false);
			delete n.el.gridstackNode;
			if (!this.opts.staticGrid) this._removeDD(n.el);
		});
		this.engine.removeAll(removeDOM, triggerEvent);
		if (triggerEvent) this._triggerRemoveEvent();
		return this;
	}
	/**
	* Toggle the grid animation state.  Toggles the `grid-stack-animate` class.
	* @param doAnimate if true the grid will animate.
	* @param delay if true setting will be set on next event loop.
	*/
	setAnimation(doAnimate = this.opts.animate, delay) {
		if (delay) setTimeout(() => {
			if (this.opts) this.setAnimation(doAnimate);
		});
		else if (doAnimate) this.el.classList.add("grid-stack-animate");
		else this.el.classList.remove("grid-stack-animate");
		this.opts.animate = doAnimate;
		return this;
	}
	/** @internal */
	hasAnimationCSS() {
		return this.el.classList.contains("grid-stack-animate");
	}
	/**
	* Toggle the grid static state, which permanently removes/add Drag&Drop support, unlike disable()/enable() that just turns it off/on.
	* Also toggle the grid-stack-static class.
	* @param val if true the grid become static.
	* @param updateClass true (default) if css class gets updated
	* @param recurse true (default) if sub-grids also get updated
	*/
	setStatic(val, updateClass = true, recurse = true) {
		if (!!this.opts.staticGrid === val) return this;
		val ? this.opts.staticGrid = true : delete this.opts.staticGrid;
		this._setupRemoveDrop();
		this._setupAcceptWidget();
		this.engine.nodes.forEach((n) => {
			this.prepareDragDrop(n.el);
			if (n.subGrid && recurse) n.subGrid.setStatic(val, updateClass, recurse);
		});
		if (updateClass) this._setStaticClass();
		return this;
	}
	/**
	* Updates the passed in options on the grid (similar to update(widget) for for the grid options).
	* @param options PARTIAL grid options to update - only items specified will be updated.
	* NOTE: not all options updating are currently supported (lot of code, unlikely to change)
	*/
	updateOptions(o) {
		var _o$children;
		const opts = this.opts;
		if (o === opts) return this;
		GridStack._migrateFloat(o);
		if (o.acceptWidgets !== void 0) {
			opts.acceptWidgets = o.acceptWidgets;
			this._setupAcceptWidget();
		}
		if (o.animate !== void 0) this.setAnimation(o.animate);
		if (o.cellHeight) this.cellHeight(o.cellHeight);
		if (o.class !== void 0 && o.class !== opts.class) {
			if (opts.class) this.el.classList.remove(opts.class);
			if (o.class) this.el.classList.add(o.class);
		}
		if (o.columnOpts) {
			const hadColumnOpts = !!this.opts.columnOpts;
			this.opts.columnOpts = o.columnOpts;
			if (hadColumnOpts !== !!this.opts.columnOpts) this._updateResizeEvent();
			this.checkDynamicColumn();
		} else if (o.columnOpts === null && this.opts.columnOpts) {
			delete this.opts.columnOpts;
			this._updateResizeEvent();
		} else if (typeof o.column === "number") this.column(o.column);
		if (o.margin !== void 0) this.margin(o.margin);
		if (o.staticGrid !== void 0) this.setStatic(o.staticGrid);
		if (o.disableDrag !== void 0 && !o.staticGrid) this.enableMove(!o.disableDrag);
		if (o.disableResize !== void 0 && !o.staticGrid) this.enableResize(!o.disableResize);
		if (o.mode !== void 0) this.mode(o.mode);
		if (o.row !== void 0) {
			opts.minRow = opts.maxRow = this.engine.maxRow = opts.row = o.row;
			this._updateContainerHeight();
			if (this.engine.getRow() > o.row) this.compact();
		} else {
			if (o.minRow !== void 0) {
				opts.minRow = o.minRow;
				this._updateContainerHeight();
			}
			if (o.maxRow !== void 0) {
				opts.maxRow = this.engine.maxRow = o.maxRow;
				if (this.engine.getRow() > o.maxRow) this.compact();
			}
		}
		if (o.lazyLoad !== void 0) opts.lazyLoad = o.lazyLoad;
		if ((_o$children = o.children) === null || _o$children === void 0 ? void 0 : _o$children.length) this.load(o.children);
		return this;
	}
	/**
	* Updates widget position/size and other info. This is used to change widget properties after creation.
	* Can update position, size, content, and other widget properties.
	*
	* Note: If you need to call this on all nodes, use load() instead which will update what changed.
	* Setting the same x,y for multiple items will be indeterministic and likely unwanted.
	*
	* @param els widget element(s) or selector to modify
	* @param opt new widget options (x,y,w,h, etc.). Only those set will be updated.
	* @returns the grid instance for chaining
	*
	* @example
	* // Update widget size and position
	* grid.update('.my-widget', { x: 2, y: 1, w: 3, h: 2 });
	*
	* // Update widget content
	* grid.update(widget, { content: '<p>New content</p>' });
	*
	* // Update multiple properties
	* grid.update('#my-widget', {
	*   w: 4,
	*   h: 3,
	*   noResize: true,
	*   locked: true
	* });
	*/
	update(els, opt) {
		GridStack.getElements(els).forEach((el) => {
			const n = el === null || el === void 0 ? void 0 : el.gridstackNode;
			if (!n) return;
			const w = _objectSpread2(_objectSpread2({}, Utils.copyPos({}, n)), Utils.cloneDeep(opt));
			this.engine.nodeBoundFix(w);
			delete w.autoPosition;
			const keys = [
				"x",
				"y",
				"w",
				"h"
			];
			let m;
			const wRec = w;
			const nRec = n;
			if (keys.some((k) => wRec[k] !== void 0 && wRec[k] !== nRec[k])) {
				m = {};
				const mRec = m;
				keys.forEach((k) => {
					mRec[k] = wRec[k] !== void 0 ? wRec[k] : nRec[k];
					delete wRec[k];
				});
			}
			if (!m && (w.minW || w.minH || w.maxW || w.maxH)) m = {};
			if (w.content !== void 0) {
				const itemContent = el.querySelector(".grid-stack-item-content");
				if (itemContent && itemContent.textContent !== w.content) {
					var _n$subGrid2;
					n.content = w.content;
					GridStack.renderCB(itemContent, w);
					if ((_n$subGrid2 = n.subGrid) === null || _n$subGrid2 === void 0 ? void 0 : _n$subGrid2.el) {
						itemContent.appendChild(n.subGrid.el);
						n.subGrid._updateContainerHeight();
					}
				}
				delete w.content;
			}
			let changed = false;
			let ddChanged = false;
			for (const key in wRec) if (key[0] !== "_" && nRec[key] !== wRec[key]) {
				nRec[key] = wRec[key];
				changed = true;
				ddChanged = ddChanged || !this.opts.staticGrid && (key === "noResize" || key === "noMove" || key === "locked");
			}
			Utils.sanitizeMinMax(n);
			if (m) {
				const widthChanged = m.w !== void 0 && m.w !== n.w;
				this.moveNode(n, m);
				if (widthChanged && n.subGrid) n.subGrid.onResize(this.hasAnimationCSS() ? n.w : void 0);
				else this.resizeToContentCheck(widthChanged, n);
				if (!n._updating) delete n._orig;
			}
			if (m || changed) this._writeAttr(el, n);
			if (ddChanged) this.prepareDragDrop(n.el);
			if (GridStack.updateCB) GridStack.updateCB(n);
		});
		return this;
	}
	moveNode(n, m) {
		const wasUpdating = n._updating;
		if (!wasUpdating) this.engine.cleanNodes().beginUpdate(n);
		this.engine.moveNodeCheck(n, m);
		this._updateContainerHeight();
		if (!wasUpdating) {
			this._triggerChangeEvent();
			this.engine.endUpdate();
		}
	}
	/**
	* Updates widget height to match the content height to avoid vertical scrollbars or dead space.
	* This automatically adjusts the widget height based on its content size.
	*
	* Note: This assumes only 1 child under resizeToContentParent='.grid-stack-item-content'
	* (sized to gridItem minus padding) that represents the entire content size.
	*
	* @param el the grid item element to resize
	*
	* @example
	* // Resize a widget to fit its content
	* const widget = document.querySelector('.grid-stack-item');
	* grid.resizeToContent(widget);
	*
	* // This is commonly used with dynamic content:
	* widget.querySelector('.content').innerHTML = 'New longer content...';
	* grid.resizeToContent(widget);
	*/
	resizeToContent(el) {
		var _n$subGridOpts;
		if (!el) return;
		el.classList.remove("size-to-content-max");
		if (!el.clientHeight) return;
		const n = el.gridstackNode;
		if (!n) return;
		const grid = n.grid;
		if (!grid || el.parentElement !== grid.el) return;
		const cell = grid.getCellHeight(true);
		if (!cell) return;
		let height = n.h ? n.h * cell : el.clientHeight;
		let item = null;
		if (n.resizeToContentParent) item = el.querySelector(n.resizeToContentParent);
		if (!item) item = el.querySelector(GridStack.resizeToContentParent);
		if (!item) return;
		const padding = el.clientHeight - item.clientHeight;
		const itemH = n.h ? n.h * cell - padding : item.clientHeight;
		let wantedH;
		if (n.subGrid) {
			wantedH = n.subGrid.getRow() * n.subGrid.getCellHeight(true);
			const subRec = n.subGrid.el.getBoundingClientRect();
			const parentRec = el.getBoundingClientRect();
			wantedH += subRec.top - parentRec.top;
		} else if ((_n$subGridOpts = n.subGridOpts) === null || _n$subGridOpts === void 0 || (_n$subGridOpts = _n$subGridOpts.children) === null || _n$subGridOpts === void 0 ? void 0 : _n$subGridOpts.length) return;
		else {
			const child = item.firstElementChild;
			if (!child) {
				console.error(`Error: GridStack.resizeToContent() widget id:${n.id} '${GridStack.resizeToContentParent}'.firstElementChild is null, make sure to have a div like container. Skipping sizing.`);
				return;
			}
			wantedH = child.getBoundingClientRect().height || itemH;
		}
		if (itemH === wantedH) return;
		height += wantedH - itemH;
		let h = Math.ceil(height / cell);
		const softMax = Number.isInteger(n.sizeToContent) ? n.sizeToContent : 0;
		if (softMax && h > softMax) {
			h = softMax;
			el.classList.add("size-to-content-max");
		}
		if (n.minH && h < n.minH) h = n.minH;
		else if (n.maxH && h > n.maxH) h = n.maxH;
		if (h !== n.h) {
			grid._ignoreLayoutsNodeChange = true;
			grid.moveNode(n, { h });
			delete grid._ignoreLayoutsNodeChange;
		}
	}
	/** call the user resize (so they can do extra work) else our build in version */
	resizeToContentCBCheck(el) {
		if (GridStack.resizeToContentCB) GridStack.resizeToContentCB(el);
		else this.resizeToContent(el);
	}
	/**
	* Rotate widgets by swapping their width and height. This is typically called when the user presses 'r' during dragging.
	* The rotation swaps the w/h dimensions and adjusts min/max constraints accordingly.
	*
	* @param els widget element(s) or selector to rotate
	* @param relative optional pixel coordinate relative to upper/left corner to rotate around (keeps that cell under cursor)
	* @returns the grid instance for chaining
	*
	* @example
	* // Rotate a specific widget
	* grid.rotate('.my-widget');
	*
	* // Rotate with relative positioning during drag
	* grid.rotate(widget, { left: 50, top: 30 });
	*/
	rotate(els, relative) {
		GridStack.getElements(els).forEach((el) => {
			const n = el.gridstackNode;
			if (!n || !Utils.canBeRotated(n)) return;
			const rot = {
				w: n.h,
				h: n.w,
				minH: n.minW,
				minW: n.minH,
				maxH: n.maxW,
				maxW: n.maxH
			};
			if (relative) {
				const pivotX = relative.left > 0 ? Math.floor(relative.left / this.cellWidth()) : 0;
				const pivotY = relative.top > 0 ? Math.floor(relative.top / this.opts.cellHeight) : 0;
				rot.x = n.x + pivotX - (n.h - (pivotY + 1));
				rot.y = n.y + pivotY - pivotX;
			}
			const rotRec = rot;
			Object.keys(rotRec).forEach((k) => {
				if (rotRec[k] === void 0) delete rotRec[k];
			});
			const _orig = n._orig;
			this.update(el, rot);
			n._orig = _orig;
		});
		return this;
	}
	/**
	* Updates the margins which will set all 4 sides at once - see `GridStackOptions.margin` for format options.
	* Supports CSS string format of 1, 2, or 4 values or a single number.
	*
	* @param value margin value - can be:
	*   - Single number: `10` (applies to all sides)
	*   - Two values: `'10px 20px'` (top/bottom, left/right)
	*   - Four values: `'10px 20px 5px 15px'` (top, right, bottom, left)
	* @returns the grid instance for chaining
	*
	* @example
	* grid.margin(10);           // 10px all sides
	* grid.margin('10px 20px');  // 10px top/bottom, 20px left/right
	* grid.margin('5px 10px 15px 20px'); // Different for each side
	*/
	margin(value) {
		if (!(typeof value === "string" && value.split(" ").length > 1)) {
			const data = Utils.parseHeight(value);
			if (this.opts.marginUnit === data.unit && this.opts.margin === data.h) return this;
		}
		this.opts.margin = value;
		this.opts.marginTop = this.opts.marginBottom = this.opts.marginLeft = this.opts.marginRight = void 0;
		this._initMargin();
		return this;
	}
	/**
	* Returns the current margin value as a number (undefined if the 4 sides don't match).
	* This only returns a number if all sides have the same margin value.
	*
	* @returns the margin value in pixels, or undefined if sides have different values
	*
	* @example
	* const margin = grid.getMargin();
	* if (margin !== undefined) {
	*   console.log('Uniform margin:', margin, 'px');
	* } else {
	*   console.log('Margins are different on different sides');
	* }
	*/
	getMargin() {
		return this.opts.margin;
	}
	/**
	* Returns true if the height of the grid will be less than the vertical
	* constraint. Always returns true if grid doesn't have height constraint.
	* @param node contains x,y,w,h,auto-position options
	*
	* @example
	* if (grid.willItFit(newWidget)) {
	*   grid.addWidget(newWidget);
	* } else {
	*   alert('Not enough free space to place the widget');
	* }
	*/
	willItFit(node) {
		return this.engine.willItFit(node);
	}
	/** @internal */
	_triggerChangeEvent() {
		if (this.engine.batchMode) return this;
		const elements = this.engine.getDirtyNodes(true);
		if (elements && elements.length) {
			if (!this._ignoreLayoutsNodeChange) this.engine.layoutsNodesChange(elements);
			this._triggerEvent("change", elements);
		}
		this.engine.saveInitial();
		this._sortDom();
		if (this._isFillCellHeight) this.cellHeight();
		return this;
	}
	/** @internal Re-orders the HTML DOM nodes to match the visual layout for accessibility (Tab navigation) and printing (when not using CSS grids). */
	_sortDom() {
		let nodes = this.engine.nodes;
		nodes.forEach((n) => {
			if (n.subGrid) n.subGrid._sortDom();
		});
		if (nodes.length < 2) return this;
		this.engine.sortNodes();
		nodes = this.engine.nodes;
		const children = this.el.children;
		if (nodes.some((n, i) => n.el !== children[i])) {
			var _this$el$moveBefore;
			const moveBefore = (_this$el$moveBefore = this.el.moveBefore) === null || _this$el$moveBefore === void 0 ? void 0 : _this$el$moveBefore.bind(this.el);
			nodes.forEach((n) => {
				if (n.el && n.el.parentElement === this.el) {
					if (moveBefore) moveBefore(n.el, null);
					else this.el.appendChild(n.el);
				}
			});
		}
		return this;
	}
	/** @internal */
	_triggerAddEvent() {
		var _this$engine$addedNod;
		if (this.engine.batchMode) return this;
		if ((_this$engine$addedNod = this.engine.addedNodes) === null || _this$engine$addedNod === void 0 ? void 0 : _this$engine$addedNod.length) {
			if (!this._ignoreLayoutsNodeChange) this.engine.layoutsNodesChange(this.engine.addedNodes);
			this.engine.addedNodes.forEach((n) => {
				delete n._dirty;
			});
			const addedNodes = [...this.engine.addedNodes];
			this.engine.addedNodes = [];
			this._triggerEvent("added", addedNodes);
		}
		return this;
	}
	/** @internal */
	_triggerRemoveEvent() {
		var _this$engine$removedN;
		if (this.engine.batchMode) return this;
		if ((_this$engine$removedN = this.engine.removedNodes) === null || _this$engine$removedN === void 0 ? void 0 : _this$engine$removedN.length) {
			const removedNodes = [...this.engine.removedNodes];
			this.engine.removedNodes = [];
			this._triggerEvent("removed", removedNodes);
		}
		return this;
	}
	/** @internal */
	_triggerEvent(type, data) {
		const event = data ? new CustomEvent(type, {
			bubbles: false,
			detail: data
		}) : new Event(type);
		let grid = this;
		while (grid.parentGridNode) grid = grid.parentGridNode.grid;
		grid.el.dispatchEvent(event);
		return this;
	}
	/** @internal */
	_updateContainerHeight() {
		if (!this.engine || this.engine.batchMode) return this;
		const parent = this.parentGridNode;
		let row = this.getRow() + this._extraDragRow;
		const cellHeight = this.opts.cellHeight;
		const unit = this.opts.cellHeightUnit;
		if (!cellHeight) return this;
		if (!parent && !this.opts.minRow) {
			const cssMinHeight = Utils.parseHeight(getComputedStyle(this.el)["minHeight"]);
			if (cssMinHeight.h > 0 && cssMinHeight.unit === unit) {
				const minRow = Math.floor(cssMinHeight.h / cellHeight);
				if (row < minRow) row = minRow;
			}
		}
		this.el.setAttribute("gs-current-row", String(row));
		this.el.style.removeProperty("min-height");
		this.el.style.removeProperty("height");
		if (row && (parent || !this._isFillCellHeight)) this.el.style[parent ? "minHeight" : "height"] = row * cellHeight + unit;
		if (parent && Utils.shouldSizeToContent(parent)) parent.grid.resizeToContentCBCheck(parent.el);
		return this;
	}
	/** @internal */
	_prepareElement(el, triggerAddEvent = false, node) {
		node = node || this._readAttr(el);
		el.gridstackNode = node;
		node.el = el;
		node.grid = this;
		node = this.engine.addNode(node, triggerAddEvent);
		this._writeAttr(el, node);
		el.classList.add(gridDefaults.itemClass, this.opts.itemClass);
		const sizeToContent = Utils.shouldSizeToContent(node);
		sizeToContent ? el.classList.add("size-to-content") : el.classList.remove("size-to-content");
		if (sizeToContent) this.resizeToContentCheck(false, node);
		if (!Utils.lazyLoad(node) || !node.visibleObservable) this.prepareDragDrop(node.el);
		return this;
	}
	/** @internal write position CSS vars and x,y,w,h attributes (not used for CSS but by users) back to element */
	_writePosAttr(el, n) {
		var _n$x2, _n$y2;
		if (!n._moving && !n._resizing || this._placeholder === el) {
			const xProp = this.opts.rtl ? "right" : "left";
			const elStyle = el.style;
			elStyle.top = n.y ? n.y === 1 ? `var(--gs-cell-height)` : `calc(${n.y} * var(--gs-cell-height))` : null;
			elStyle[xProp] = n.x ? n.x === 1 ? `var(--gs-column-width)` : `calc(${n.x} * var(--gs-column-width))` : null;
			elStyle.width = n.w > 1 ? `calc(${n.w} * var(--gs-column-width))` : null;
			elStyle.height = n.h > 1 ? `calc(${n.h} * var(--gs-cell-height))` : null;
		}
		el.style.setProperty("--gs-x", String(n.x || 0));
		el.style.setProperty("--gs-y", String(n.y || 0));
		el.style.setProperty("--gs-w", String(n.w || 1));
		el.style.setProperty("--gs-h", String(n.h || 1));
		el.setAttribute("gs-x", String((_n$x2 = n.x) !== null && _n$x2 !== void 0 ? _n$x2 : 0));
		el.setAttribute("gs-y", String((_n$y2 = n.y) !== null && _n$y2 !== void 0 ? _n$y2 : 0));
		n.w > 1 ? el.setAttribute("gs-w", String(n.w)) : el.removeAttribute("gs-w");
		n.h > 1 ? el.setAttribute("gs-h", String(n.h)) : el.removeAttribute("gs-h");
		return this;
	}
	/** @internal call to write any default attributes back to element */
	_writeAttr(el, node) {
		if (!node) return this;
		this._writePosAttr(el, node);
		const attrs = {
			noResize: "gs-no-resize",
			noMove: "gs-no-move",
			locked: "gs-locked",
			id: "gs-id",
			sizeToContent: "gs-size-to-content"
		};
		const nodeRec = node;
		const attrsRec = attrs;
		for (const key in attrsRec) if (nodeRec[key] !== void 0 && nodeRec[key] !== null && nodeRec[key] !== false) el.setAttribute(attrsRec[key], String(nodeRec[key]));
		else el.removeAttribute(attrsRec[key]);
		const print = node.print;
		if (print) {
			if (print.pageBreak) el.setAttribute("gs-page-break", String(print.pageBreak));
			else el.removeAttribute("gs-page-break");
			if (print.hide) el.classList.add("gs-print-hide");
			else el.classList.remove("gs-print-hide");
			if (print.orientation) el.setAttribute("gs-print-orientation", String(print.orientation));
			else el.removeAttribute("gs-print-orientation");
			if (print.breakInside) el.setAttribute("gs-break-inside", String(print.breakInside));
			else el.removeAttribute("gs-break-inside");
		} else {
			el.removeAttribute("gs-page-break");
			el.classList.remove("gs-print-hide");
			el.removeAttribute("gs-print-orientation");
			el.removeAttribute("gs-break-inside");
		}
		return this;
	}
	/** @internal call to read any default attributes from element */
	_readAttr(el, clearDefaultAttr = true) {
		var _el$getAttribute;
		const n = {};
		n.x = Utils.toNumber(el.getAttribute("gs-x"));
		n.y = Utils.toNumber(el.getAttribute("gs-y"));
		n.w = Utils.toNumber(el.getAttribute("gs-w"));
		n.h = Utils.toNumber(el.getAttribute("gs-h"));
		n.autoPosition = Utils.toBool(el.getAttribute("gs-auto-position"));
		n.noResize = Utils.toBool(el.getAttribute("gs-no-resize"));
		n.noMove = Utils.toBool(el.getAttribute("gs-no-move"));
		n.locked = Utils.toBool(el.getAttribute("gs-locked"));
		let pageBreak = el.getAttribute("gs-page-break");
		let hide = el.classList.contains("gs-print-hide");
		let orientation = el.getAttribute("gs-print-orientation");
		let breakInside = el.getAttribute("gs-break-inside");
		if (pageBreak || hide || orientation || breakInside) {
			n.print = {};
			if (pageBreak) n.print.pageBreak = Utils.toBool(pageBreak);
			if (hide) n.print.hide = true;
			if (orientation) n.print.orientation = orientation;
			if (breakInside) n.print.breakInside = Utils.toBool(breakInside);
		}
		const attr = el.getAttribute("gs-size-to-content");
		if (attr) {
			if (attr === "true" || attr === "false") n.sizeToContent = Utils.toBool(attr);
			else n.sizeToContent = parseInt(attr, 10);
		}
		n.id = (_el$getAttribute = el.getAttribute("gs-id")) !== null && _el$getAttribute !== void 0 ? _el$getAttribute : void 0;
		n.maxW = Utils.toNumber(el.getAttribute("gs-max-w"));
		n.minW = Utils.toNumber(el.getAttribute("gs-min-w"));
		n.maxH = Utils.toNumber(el.getAttribute("gs-max-h"));
		n.minH = Utils.toNumber(el.getAttribute("gs-min-h"));
		if (clearDefaultAttr) {
			if (n.w === 1) el.removeAttribute("gs-w");
			if (n.h === 1) el.removeAttribute("gs-h");
			if (n.maxW) el.removeAttribute("gs-max-w");
			if (n.minW) el.removeAttribute("gs-min-w");
			if (n.maxH) el.removeAttribute("gs-max-h");
			if (n.minH) el.removeAttribute("gs-min-h");
		}
		const nRec = n;
		for (const key in nRec) {
			if (!n.hasOwnProperty(key)) continue;
			if (!nRec[key] && nRec[key] !== 0 && key !== "sizeToContent") delete nRec[key];
		}
		return n;
	}
	/** @internal */
	_setStaticClass() {
		const classes = ["grid-stack-static"];
		if (this.opts.staticGrid) {
			this.el.classList.add(...classes);
			this.el.setAttribute("gs-static", "true");
		} else {
			this.el.classList.remove(...classes);
			this.el.removeAttribute("gs-static");
		}
		return this;
	}
	/**
	* called when we are being resized - check if the one Column Mode needs to be turned on/off
	* and remember the prev columns we used, or get our count from parent, as well as check for cellHeight==='auto' (square)
	* or `sizeToContent` gridItem options.
	*/
	onResize(clientWidth = (() => {
		var _this$el;
		return (_this$el = this.el) === null || _this$el === void 0 ? void 0 : _this$el.clientWidth;
	})(), clientHeight = (_this$el2 = this.el) === null || _this$el2 === void 0 ? void 0 : _this$el2.clientHeight) {
		if (!clientWidth) return this;
		if (clientWidth === this.prevWidth && clientHeight === this.prevHeight) return this;
		if (clientWidth === this.prevWidth && !this._isFillCellHeight) return this;
		this.prevWidth = clientWidth;
		this.prevHeight = clientHeight;
		this.batchUpdate();
		let columnChanged = false;
		if (this._autoColumn && this.parentGridNode) {
			if (this.opts.column !== this.parentGridNode.w) {
				this.column(this.parentGridNode.w, this.opts.layout || "list");
				columnChanged = true;
			}
		} else columnChanged = this.checkDynamicColumn();
		if (this._isAutoCellHeight || this._isFillCellHeight) this.cellHeight();
		this.engine.nodes.forEach((n) => {
			if (n.subGrid) n.subGrid.onResize();
		});
		if (!this._skipInitialResize) this.resizeToContentCheck(columnChanged);
		delete this._skipInitialResize;
		this.batchUpdate(false);
		return this;
	}
	/** resizes content for given node (or all) if shouldSizeToContent() is true */
	resizeToContentCheck(delay = false, n) {
		if (!this.engine) return;
		if (delay && this.hasAnimationCSS()) {
			setTimeout(() => this.resizeToContentCheck(false, n), this.animationDelay);
			return;
		}
		if (n) {
			if (Utils.shouldSizeToContent(n)) this.resizeToContentCBCheck(n.el);
		} else if (this.engine.nodes.some((n) => Utils.shouldSizeToContent(n))) {
			const nodes = [...this.engine.nodes];
			this.batchUpdate();
			nodes.forEach((n) => {
				if (Utils.shouldSizeToContent(n)) this.resizeToContentCBCheck(n.el);
			});
			this._ignoreLayoutsNodeChange = true;
			this.batchUpdate(false);
			this._ignoreLayoutsNodeChange = false;
		}
		const rcHandler = this._gsEventHandler["resizecontent"];
		if (rcHandler) rcHandler(new Event("resizecontent"), n ? [n] : this.engine.nodes);
	}
	/** add or remove the grid element size event handler */
	_updateResizeEvent(forceRemove = false) {
		const trackSize = !this.parentGridNode && (this._isAutoCellHeight || this._isFillCellHeight || this.opts.sizeToContent || this.opts.columnOpts || this.engine.nodes.find((n) => n.sizeToContent));
		if (!forceRemove && trackSize && !this.resizeObserver) {
			this._sizeThrottle = Utils.throttle(() => this.onResize(), this.opts.cellHeightThrottle);
			this.resizeObserver = new ResizeObserver(() => this._sizeThrottle());
			this.resizeObserver.observe(this.el);
			this._skipInitialResize = true;
		} else if ((forceRemove || !trackSize) && this.resizeObserver) {
			this.resizeObserver.disconnect();
			delete this.resizeObserver;
			delete this._sizeThrottle;
		}
		return this;
	}
	/** @internal convert a potential selector into actual element */
	static getElement(els = ".grid-stack-item") {
		return Utils.getElement(els);
	}
	/** @internal */
	static getElements(els = ".grid-stack-item") {
		return Utils.getElements(els);
	}
	/** @internal */
	static getGridElement(els) {
		return GridStack.getElement(els);
	}
	/** @internal */
	static getGridElements(els) {
		return Utils.getElements(els);
	}
	/** @internal initialize margin top/bottom/left/right and units */
	_initMargin() {
		let data = {
			h: 0,
			unit: "px"
		};
		let margin = 0;
		let margins = [];
		if (typeof this.opts.margin === "string") margins = this.opts.margin.split(" ");
		if (margins.length === 2) {
			this.opts.marginTop = this.opts.marginBottom = margins[0];
			this.opts.marginLeft = this.opts.marginRight = margins[1];
		} else if (margins.length === 4) {
			this.opts.marginTop = margins[0];
			this.opts.marginRight = margins[1];
			this.opts.marginBottom = margins[2];
			this.opts.marginLeft = margins[3];
		} else {
			data = Utils.parseHeight(this.opts.margin);
			this.opts.marginUnit = data.unit;
			margin = this.opts.margin = data.h;
		}
		const keys = [
			"marginTop",
			"marginRight",
			"marginBottom",
			"marginLeft"
		];
		const optsRec = this.opts;
		keys.forEach((k) => {
			if (optsRec[k] === void 0) optsRec[k] = margin;
			else {
				data = Utils.parseHeight(optsRec[k]);
				optsRec[k] = data.h;
				delete this.opts.margin;
			}
		});
		this.opts.marginUnit = data.unit;
		if (this.opts.marginTop === this.opts.marginBottom && this.opts.marginLeft === this.opts.marginRight && this.opts.marginTop === this.opts.marginRight) this.opts.margin = this.opts.marginTop;
		const style = this.el.style;
		style.setProperty("--gs-item-margin-top", `${this.opts.marginTop}${this.opts.marginUnit}`);
		style.setProperty("--gs-item-margin-bottom", `${this.opts.marginBottom}${this.opts.marginUnit}`);
		style.setProperty("--gs-item-margin-right", `${this.opts.marginRight}${this.opts.marginUnit}`);
		style.setProperty("--gs-item-margin-left", `${this.opts.marginLeft}${this.opts.marginUnit}`);
		return this;
	}
	/**
	* Get the global drag & drop implementation instance.
	* This provides access to the underlying drag & drop functionality.
	*
	* @returns the DDGridStack instance used for drag & drop operations
	*
	* @example
	* const dd = GridStack.getDD();
	* // Access drag & drop functionality
	*/
	static getDD() {
		return dd;
	}
	/**
	* call to setup dragging in from the outside (say toolbar), by specifying the class selection and options.
	* Called during GridStack.init() as options, but can also be called directly (last param are used) in case the toolbar
	* is dynamically create and needs to be set later.
	* @param dragIn string selector (ex: '.sidebar-item') or list of dom elements
	* @param dragInOptions options - see DDDragOpt. (default: {handle: '.grid-stack-item-content', appendTo: 'body'}
	* @param widgets GridStackWidget def to assign to each element which defines what to create on drop
	* @param root optional root which defaults to document (for shadow dom pass the parent HTMLDocument)
	*/
	static setupDragIn(dragIn, dragInOptions, widgets, root = document) {
		if ((dragInOptions === null || dragInOptions === void 0 ? void 0 : dragInOptions.pause) !== void 0) DDManager.pauseDrag = dragInOptions.pause;
		dragInOptions = _objectSpread2({
			appendTo: "body",
			helper: "clone"
		}, dragInOptions || {});
		const userStart = dragInOptions.start, userDrag = dragInOptions.drag, userStop = dragInOptions.stop;
		const emit = (el, type, ui) => el.dispatchEvent(new CustomEvent(type, {
			bubbles: true,
			detail: {
				el,
				ui
			}
		}));
		(typeof dragIn === "string" ? Utils.getElements(dragIn, root) : dragIn).forEach((el, i) => {
			if (!dd.isDraggable(el)) dd.dragIn(el, _objectSpread2(_objectSpread2({}, dragInOptions), {}, {
				start: (event, ui) => {
					userStart === null || userStart === void 0 || userStart(event, ui);
					emit(el, "dragstart", ui);
				},
				drag: (event, ui) => {
					userDrag === null || userDrag === void 0 || userDrag(event, ui);
					emit(el, "drag", ui);
				},
				stop: (event) => {
					userStop === null || userStop === void 0 || userStop(event);
					emit(el, "dragstop");
				}
			}));
			if (widgets === null || widgets === void 0 ? void 0 : widgets[i]) el.gridstackNode = widgets[i];
		});
	}
	/**
	* Enables/Disables dragging by the user for specific grid elements.
	* For all items and future items, use enableMove() instead. No-op for static grids.
	*
	* Note: If you want to prevent an item from moving due to being pushed around by another
	* during collision, use the 'locked' property instead.
	*
	* @param els widget element(s) or selector to modify
	* @param val if true widget will be draggable, assuming the parent grid isn't noMove or static
	* @returns the grid instance for chaining
	*
	* @example
	* // Make specific widgets draggable
	* grid.movable('.my-widget', true);
	*
	* // Disable dragging for specific widgets
	* grid.movable('#fixed-widget', false);
	*/
	movable(els, val) {
		if (this.opts.staticGrid) return this;
		GridStack.getElements(els).forEach((el) => {
			const n = el.gridstackNode;
			if (!n) return;
			val ? delete n.noMove : n.noMove = true;
			this.prepareDragDrop(n.el);
		});
		return this;
	}
	/**
	* Enables/Disables user resizing for specific grid elements.
	* For all items and future items, use enableResize() instead. No-op for static grids.
	*
	* @param els widget element(s) or selector to modify
	* @param val if true widget will be resizable, assuming the parent grid isn't noResize or static
	* @returns the grid instance for chaining
	*
	* @example
	* // Make specific widgets resizable
	* grid.resizable('.my-widget', true);
	*
	* // Disable resizing for specific widgets
	* grid.resizable('#fixed-size-widget', false);
	*/
	resizable(els, val) {
		if (this.opts.staticGrid) return this;
		GridStack.getElements(els).forEach((el) => {
			const n = el.gridstackNode;
			if (!n) return;
			val ? delete n.noResize : n.noResize = true;
			this.prepareDragDrop(n.el);
		});
		return this;
	}
	/**
	* Temporarily disables widgets moving/resizing.
	* If you want a more permanent way (which freezes up resources) use `setStatic(true)` instead.
	*
	* Note: This is a no-op for static grids.
	*
	* This is a shortcut for:
	* ```typescript
	* grid.enableMove(false);
	* grid.enableResize(false);
	* ```
	*
	* @param recurse if true (default), sub-grids also get updated
	* @returns the grid instance for chaining
	*
	* @example
	* // Disable all interactions
	* grid.disable();
	*
	* // Disable only this grid, not sub-grids
	* grid.disable(false);
	*/
	disable(recurse = true) {
		if (this.opts.staticGrid) return this;
		this.enableMove(false, recurse);
		this.enableResize(false, recurse);
		this._triggerEvent("disable");
		return this;
	}
	/**
	* Re-enables widgets moving/resizing - see disable().
	* Note: This is a no-op for static grids.
	*
	* This is a shortcut for:
	* ```typescript
	* grid.enableMove(true);
	* grid.enableResize(true);
	* ```
	*
	* @param recurse if true (default), sub-grids also get updated
	* @returns the grid instance for chaining
	*
	* @example
	* // Re-enable all interactions
	* grid.enable();
	*
	* // Enable only this grid, not sub-grids
	* grid.enable(false);
	*/
	enable(recurse = true) {
		if (this.opts.staticGrid) return this;
		this.enableMove(true, recurse);
		this.enableResize(true, recurse);
		this._triggerEvent("enable");
		return this;
	}
	/**
	* Enables/disables widget moving for all widgets. No-op for static grids.
	* Note: locally defined items (with noMove property) still override this setting.
	*
	* @param doEnable if true widgets will be movable, if false moving is disabled
	* @param recurse if true (default), sub-grids also get updated
	* @returns the grid instance for chaining
	*
	* @example
	* // Enable moving for all widgets
	* grid.enableMove(true);
	*
	* // Disable moving for all widgets
	* grid.enableMove(false);
	*
	* // Enable only this grid, not sub-grids
	* grid.enableMove(true, false);
	*/
	enableMove(doEnable, recurse = true) {
		if (this.opts.staticGrid) return this;
		doEnable ? delete this.opts.disableDrag : this.opts.disableDrag = true;
		this.engine.nodes.forEach((n) => {
			this.prepareDragDrop(n.el);
			if (n.subGrid && recurse) n.subGrid.enableMove(doEnable, recurse);
		});
		return this;
	}
	/**
	* Enables/disables widget resizing for all widgets. No-op for static grids.
	* Note: locally defined items (with noResize property) still override this setting.
	*
	* @param doEnable if true widgets will be resizable, if false resizing is disabled
	* @param recurse if true (default), sub-grids also get updated
	* @returns the grid instance for chaining
	*
	* @example
	* // Enable resizing for all widgets
	* grid.enableResize(true);
	*
	* // Disable resizing for all widgets
	* grid.enableResize(false);
	*
	* // Enable only this grid, not sub-grids
	* grid.enableResize(true, false);
	*/
	enableResize(doEnable, recurse = true) {
		if (this.opts.staticGrid) return this;
		doEnable ? delete this.opts.disableResize : this.opts.disableResize = true;
		this.engine.nodes.forEach((n) => {
			this.prepareDragDrop(n.el);
			if (n.subGrid && recurse) n.subGrid.enableResize(doEnable, recurse);
		});
		return this;
	}
	/** @internal call when drag (and drop) needs to be cancelled (Esc key) */
	cancelDrag() {
		var _DDManager$dragElemen, _this$_placeholder3;
		const dragEl = (_DDManager$dragElemen = DDManager.dragElement) === null || _DDManager$dragElemen === void 0 ? void 0 : _DDManager$dragElemen.el;
		if (dragEl === null || dragEl === void 0 ? void 0 : dragEl._gridstackNodeOrig) {
			var _this$_placeholder2;
			const origNode = dragEl._gridstackNodeOrig;
			const origGrid = origNode.grid;
			const n = (_this$_placeholder2 = this._placeholder) === null || _this$_placeholder2 === void 0 ? void 0 : _this$_placeholder2.gridstackNode;
			if (n) {
				n._isAboutToRemove = true;
				this.engine.removeNode(n);
			}
			this.engine.restoreInitial();
			dragEl.gridstackNode = origNode;
			delete dragEl._gridstackNodeOrig;
			delete DDManager.dropElement;
			if (origGrid) {
				origGrid.engine.addNode(origNode, false);
				origGrid.engine.restoreInitial();
			}
			return;
		}
		const n = (_this$_placeholder3 = this._placeholder) === null || _this$_placeholder3 === void 0 ? void 0 : _this$_placeholder3.gridstackNode;
		if (!n) return;
		if (n._isExternal) {
			n._isAboutToRemove = true;
			this.engine.removeNode(n);
		} else if (n._isAboutToRemove) GridStack._itemRemoving(n.el, false);
		if (!n._isExternal && n._temporaryRemoved && n._orig) Utils.copyPos(n, n._orig);
		this.engine.restoreInitial();
	}
	/** @internal removes any drag&drop present (called during destroy) */
	_removeDD(el) {
		dd.draggable(el, "destroy").resizable(el, "destroy");
		if (el.gridstackNode) delete el.gridstackNode._initDD;
		delete el.ddElement;
		return this;
	}
	/** @internal called to add drag over to support widgets being added externally */
	_setupAcceptWidget() {
		if (this.opts.staticGrid || !this.opts.acceptWidgets && !this.opts.removable) {
			dd.droppable(this.el, "destroy");
			return this;
		}
		let cellHeight, cellWidth;
		const onDrag = (event, el, helper) => {
			var _node$grid, _this$el$checkVisibil, _this$el3;
			helper = helper || el;
			const node = helper.gridstackNode;
			if (!node) return;
			if (!((_node$grid = node.grid) === null || _node$grid === void 0 ? void 0 : _node$grid.el)) {
				helper.style.transform = `scale(${1 / this.dragTransform.xScale},${1 / this.dragTransform.yScale})`;
				const helperRect = helper.getBoundingClientRect();
				helper.style.left = helperRect.x + (this.dragTransform.xScale - 1) * (event.clientX - helperRect.x) / this.dragTransform.xScale + "px";
				helper.style.top = helperRect.y + (this.dragTransform.yScale - 1) * (event.clientY - helperRect.y) / this.dragTransform.yScale + "px";
				helper.style.transformOrigin = `0px 0px`;
			}
			let { top, left } = helper.getBoundingClientRect();
			const rect = this.el.getBoundingClientRect();
			left -= rect.left;
			top -= rect.top;
			const ui = { position: {
				top: top * this.dragTransform.xScale,
				left: left * this.dragTransform.yScale
			} };
			if (((_this$el$checkVisibil = (_this$el3 = this.el).checkVisibility) === null || _this$el$checkVisibil === void 0 ? void 0 : _this$el$checkVisibil.call(_this$el3)) === false) {
				if (!node._temporaryRemoved) return;
				node.x = node.y = 0;
				delete node.autoPosition;
				this.engine.nodeBoundFix(node);
				this._onStartMoving(helper, event, ui, node, cellWidth, cellHeight);
				return;
			}
			if (node._temporaryRemoved) {
				node.x = Math.max(0, Math.min(this.getColumn() - node.w, Math.round(left / cellWidth)));
				node.y = Math.max(0, Math.round(top / cellHeight));
				delete node.autoPosition;
				this.engine.nodeBoundFix(node);
				const sub = this._acceptingSubGrid(node);
				if (sub) {
					const drag = DDManager.dragElement, s = (drag === null || drag === void 0 ? void 0 : drag._handleBox) ? drag._dropShape(event) : void 0;
					const cx = s ? (s.left + s.width / 2 - rect.left) / cellWidth : left / cellWidth + node.w / 2;
					const cy = s ? (s.top + s.height / 2 - rect.top) / cellHeight : top / cellHeight + node.h / 2;
					const dx = (cx - (sub.x + sub.w / 2)) / sub.w;
					const dy = (cy - (sub.y + sub.h / 2)) / sub.h;
					if (Math.abs(dy) >= Math.abs(dx)) {
						if (dy > 0) node.y = sub.y + sub.h;
					} else if (dx > 0) {
						if (sub.x + sub.w + node.w <= this.getColumn()) node.x = sub.x + sub.w;
					} else if (sub.x >= node.w) node.x = sub.x - node.w;
				}
				if (!this.engine.willItFit(node)) {
					node.autoPosition = true;
					if (!this.engine.willItFit(node)) {
						dd.off(el, "drag");
						return;
					}
					if (node._willFitPos) {
						Utils.copyPos(node, node._willFitPos);
						delete node._willFitPos;
					}
				}
				this._onStartMoving(helper, event, ui, node, cellWidth, cellHeight);
			} else this._dragOrResize(helper, event, ui, node, cellWidth, cellHeight);
		};
		dd.droppable(this.el, { accept: (el) => {
			const node = el.gridstackNode || this._readAttr(el, false);
			if ((node === null || node === void 0 ? void 0 : node.grid) === this) return true;
			if (!this.opts.acceptWidgets) return false;
			let canAccept = true;
			if (typeof this.opts.acceptWidgets === "function") canAccept = this.opts.acceptWidgets(el);
			else {
				const selector = this.opts.acceptWidgets === true ? ".grid-stack-item" : this.opts.acceptWidgets;
				canAccept = el.matches(selector);
			}
			if (canAccept && node && this.opts.maxRow) {
				const n = {
					w: node.w,
					h: node.h,
					minW: node.minW,
					minH: node.minH
				};
				canAccept = this.engine.willItFit(n);
			}
			return canAccept;
		} }).on(this.el, "dropover", (event, el, helper) => {
			let node = (helper === null || helper === void 0 ? void 0 : helper.gridstackNode) || el.gridstackNode;
			if ((node === null || node === void 0 ? void 0 : node.grid) === this && !node._temporaryRemoved) return false;
			if (node === null || node === void 0 ? void 0 : node._sidebarOrig) {
				node.w = node._sidebarOrig.w;
				node.h = node._sidebarOrig.h;
			}
			if ((node === null || node === void 0 ? void 0 : node.grid) && node.grid !== this && !node._temporaryRemoved) node.grid._leave(el, helper);
			helper = helper || el;
			cellWidth = this.cellWidth();
			cellHeight = this.getCellHeight(true);
			if (!node) {
				const attr = helper.getAttribute("data-gs-widget") || helper.getAttribute("gridstacknode");
				if (attr) {
					try {
						node = JSON.parse(attr);
					} catch (error) {
						console.error("Gridstack dropover: Bad JSON format: ", attr);
					}
					helper.removeAttribute("data-gs-widget");
					helper.removeAttribute("gridstacknode");
				}
				if (!node) node = this._readAttr(helper);
				node._sidebarOrig = {
					w: node.w,
					h: node.h
				};
			}
			if (!node.grid) {
				if (!node.el) node = _objectSpread2({}, node);
				node._isExternal = true;
				helper.gridstackNode = node;
			}
			const w = node.w || Math.round(helper.offsetWidth / cellWidth) || 1;
			const h = node.h || Math.round(helper.offsetHeight / cellHeight) || 1;
			if (node.grid && node.grid !== this) {
				if (!el._gridstackNodeOrig) el._gridstackNodeOrig = node;
				el.gridstackNode = node = _objectSpread2(_objectSpread2({}, node), {}, {
					w,
					h,
					grid: this
				});
				delete node.x;
				delete node.y;
				this.engine.cleanupNode(node).nodeBoundFix(node);
				node._initDD = node._isExternal = node._temporaryRemoved = true;
			} else {
				node.w = w;
				node.h = h;
				node._temporaryRemoved = true;
			}
			GridStack._itemRemoving(node.el, false);
			dd.on(el, "drag", onDrag);
			onDrag(event, el, helper);
			return false;
		}).on(this.el, "dropout", (event, el, helper) => {
			const node = (helper === null || helper === void 0 ? void 0 : helper.gridstackNode) || el.gridstackNode;
			if (!node) return false;
			if (!node.grid || node.grid === this) {
				this._leave(el, helper);
				if (this._isTemp) this.removeAsSubGrid(node);
			}
			return false;
		}).on(this.el, "drop", (event, el, helper) => {
			var _node$grid2, _node$subGrid2;
			const node = (helper === null || helper === void 0 ? void 0 : helper.gridstackNode) || el.gridstackNode;
			if ((node === null || node === void 0 ? void 0 : node.grid) === this && !node._isExternal) return false;
			const wasAdded = !!this.placeholder.parentElement;
			const wasSidebar = el !== helper;
			this.placeholder.remove();
			delete this.placeholder.gridstackNode;
			if (wasAdded && this.opts.animate) {
				this.setAnimation(false);
				this.setAnimation(true, true);
			}
			const origNode = el._gridstackNodeOrig;
			delete el._gridstackNodeOrig;
			if (wasAdded && (origNode === null || origNode === void 0 ? void 0 : origNode.grid) && origNode.grid !== this) {
				const oGrid = origNode.grid;
				oGrid.engine.removeNodeFromLayoutCache(origNode);
				oGrid.engine.removedNodes.push(origNode);
				oGrid._triggerRemoveEvent()._triggerChangeEvent();
				if (oGrid.parentGridNode && !oGrid.engine.nodes.length && oGrid.opts.subGridDynamic) oGrid.removeAsSubGrid();
			}
			if (!node) return false;
			if (wasAdded) {
				this.engine.cleanupNode(node);
				node.grid = this;
			}
			(_node$grid2 = node.grid) === null || _node$grid2 === void 0 || delete _node$grid2._isTemp;
			dd.off(el, "drag");
			if (helper && helper !== el) {
				helper.remove();
				el = helper;
			} else el.remove();
			this._removeDD(el);
			if (!wasAdded) return false;
			const subGrid = (_node$subGrid2 = node.subGrid) === null || _node$subGrid2 === void 0 || (_node$subGrid2 = _node$subGrid2.el) === null || _node$subGrid2 === void 0 ? void 0 : _node$subGrid2.gridstack;
			Utils.copyPos(node, this._readAttr(this.placeholder));
			Utils.removePositioningStyles(el);
			if (wasSidebar && (node.content || node.subGridOpts || GridStack.addRemoveCB)) {
				delete node.el;
				el = this.addWidget(node) || el;
			} else {
				this._prepareElement(el, true, node);
				this.el.appendChild(el);
				this.resizeToContentCheck(false, node);
				if (subGrid) subGrid.parentGridNode = node;
				this._updateContainerHeight();
			}
			this.engine.addedNodes.push(node);
			this._triggerAddEvent();
			this._triggerChangeEvent();
			this.engine.endUpdate();
			if (this._gsEventHandler["dropped"]) this._gsEventHandler["dropped"](_objectSpread2(_objectSpread2({}, event), {}, { type: "dropped" }), origNode && origNode.grid ? origNode : void 0, node);
			return false;
		});
		return this;
	}
	/** @internal mark item for removal */
	static _itemRemoving(el, remove) {
		if (!el) return;
		const node = el ? el.gridstackNode : void 0;
		if (!(node === null || node === void 0 ? void 0 : node.grid) || el.classList.contains(node.grid.opts.removableOptions.decline)) return;
		remove ? node._isAboutToRemove = true : delete node._isAboutToRemove;
		remove ? el.classList.add("grid-stack-item-removing") : el.classList.remove("grid-stack-item-removing");
	}
	/** @internal called to setup a trash drop zone if the user specifies it */
	_setupRemoveDrop() {
		if (typeof this.opts.removable !== "string") return this;
		const trashEl = document.querySelector(this.opts.removable);
		if (!trashEl) return this;
		if (!this.opts.staticGrid && !dd.isDroppable(trashEl)) dd.droppable(trashEl, this.opts.removableOptions).on(trashEl, "dropover", (event, el) => GridStack._itemRemoving(el, true)).on(trashEl, "dropout", (event, el) => GridStack._itemRemoving(el, false));
		return this;
	}
	/**
	* Re-scans one or more widget elements for drag handle elements after delayed content
	* (React portal, Angular component, etc.) has been rendered inside the item.
	* Only needed when you use a custom `draggable.handle` selector that lives *inside* the
	* item's dynamically-created content. The default `.grid-stack-item-content` handle is
	* created synchronously and never needs this call.
	*
	* @param els widget element(s) or selector
	*
	* @example
	* // React: after portal renders (see GridStackItem useEffect)
	* // Angular: after createComp() inside gsCreateNgComponents
	* grid.refreshDragHandles(itemEl);
	*/
	refreshDragHandles(els) {
		GridStack.getElements(els).forEach((el) => {
			var _el$ddElement;
			(_el$ddElement = el.ddElement) === null || _el$ddElement === void 0 || (_el$ddElement = _el$ddElement.ddDraggable) === null || _el$ddElement === void 0 || _el$ddElement.refreshHandles();
		});
		return this;
	}
	/**
	* prepares the element for drag&drop - this is normally called by makeWidget() unless are are delay loading
	* @param el GridItemHTMLElement of the widget
	* @param [force=false]
	* */
	prepareDragDrop(el, force = false) {
		const node = el === null || el === void 0 ? void 0 : el.gridstackNode;
		if (!node) return this;
		const noMove = node.noMove || this.opts.disableDrag;
		const noResize = node.noResize || this.opts.disableResize;
		const disable = this.opts.staticGrid || noMove && noResize;
		if (force || disable) {
			if (node._initDD) {
				this._removeDD(el);
				delete node._initDD;
			}
			if (disable) {
				el.classList.add("ui-draggable-disabled", "ui-resizable-disabled");
				return this;
			}
		}
		if (!node._initDD) {
			let cellWidth;
			let cellHeight;
			/** called when item starts moving/resizing */
			const onStartMoving = (event, ui) => {
				this.triggerEvent(event, event.target);
				cellWidth = this.cellWidth();
				cellHeight = this.getCellHeight(true);
				this._onStartMoving(el, event, ui, node, cellWidth, cellHeight);
			};
			/** called when item is being dragged/resized */
			const dragOrResize = (event, ui) => {
				this._dragOrResize(el, event, ui, node, cellWidth, cellHeight);
			};
			/** called when the item stops moving/resizing */
			const onEndMoving = (event) => {
				this.placeholder.remove();
				delete this.placeholder.gridstackNode;
				delete node._moving;
				delete node._resizing;
				delete node._event;
				delete node._lastTried;
				const widthChanged = !!node._orig && node.w !== node._orig.w;
				const target = event.target;
				if (!target.gridstackNode || target.gridstackNode.grid !== this) return;
				node.el = target;
				if (node._isAboutToRemove) {
					const grid = el.gridstackNode.grid;
					if (grid._gsEventHandler[event.type]) grid._gsEventHandler[event.type](event, target);
					grid.engine.nodes.push(node);
					grid.removeWidget(el, true, true);
				} else {
					Utils.removePositioningStyles(target);
					if (node._temporaryRemoved) {
						this._writePosAttr(target, node);
						this.engine.addNode(node);
					} else this._writePosAttr(target, node);
					this.triggerEvent(event, target);
				}
				this._extraDragRow = 0;
				this._updateContainerHeight();
				this._triggerChangeEvent();
				this.engine.endUpdate();
				if (event.type === "resizestop") {
					if (Number.isInteger(node.sizeToContent)) node.sizeToContent = node.h;
					this.resizeToContentCheck(widthChanged, node);
				}
			};
			dd.draggable(el, {
				start: onStartMoving,
				stop: onEndMoving,
				drag: dragOrResize,
				rtl: this.opts.rtl === "auto" ? void 0 : this.opts.rtl
			}).resizable(el, {
				start: onStartMoving,
				stop: onEndMoving,
				resize: dragOrResize,
				rtl: this.opts.rtl === "auto" ? void 0 : this.opts.rtl
			});
			node._initDD = true;
		}
		dd.draggable(el, noMove ? "disable" : "enable").resizable(el, noResize ? "disable" : "enable");
		return this;
	}
	/** @internal handles actual drag/resize start */
	_onStartMoving(el, event, ui, node, cellWidth, cellHeight) {
		var _node$grid3;
		this.engine.cleanNodes().beginUpdate(node);
		this._writePosAttr(this.placeholder, node);
		this.el.appendChild(this.placeholder);
		this.placeholder.gridstackNode = node;
		if ((_node$grid3 = node.grid) === null || _node$grid3 === void 0 ? void 0 : _node$grid3.el) this.dragTransform = Utils.getValuesFromTransformedElement(el);
		else if (this.placeholder && this.placeholder.closest(".grid-stack")) {
			const gridEl = this.placeholder.closest(".grid-stack");
			this.dragTransform = Utils.getValuesFromTransformedElement(gridEl);
		} else this.dragTransform = {
			xScale: 1,
			xOffset: 0,
			yScale: 1,
			yOffset: 0
		};
		node.el = this.placeholder;
		node._lastUiPosition = ui.position;
		node._prevYPix = ui.position.top;
		node._moving = event.type === "dragstart";
		node._resizing = event.type === "resizestart";
		delete node._lastTried;
		if (event.type === "dropover" && node._temporaryRemoved) {
			this.engine.addNode(node);
			node._moving = true;
		}
		this.engine.cacheRects(cellWidth, cellHeight, this.opts.marginTop, this.opts.marginRight, this.opts.marginBottom, this.opts.marginLeft);
		if (event.type === "resizestart") {
			const colLeft = this.getColumn() - node.x;
			const rowLeft = (this.opts.maxRow || Number.MAX_SAFE_INTEGER) - node.y;
			dd.resizable(el, "option", "minWidth", cellWidth * Math.min(node.minW || 1, colLeft)).resizable(el, "option", "minHeight", cellHeight * Math.min(node.minH || 1, rowLeft)).resizable(el, "option", "maxWidth", cellWidth * Math.min(node.maxW || Number.MAX_SAFE_INTEGER, colLeft)).resizable(el, "option", "maxWidthMoveLeft", cellWidth * Math.min(node.maxW || Number.MAX_SAFE_INTEGER, node.x + node.w)).resizable(el, "option", "maxHeight", cellHeight * Math.min(node.maxH || Number.MAX_SAFE_INTEGER, rowLeft)).resizable(el, "option", "maxHeightMoveUp", cellHeight * Math.min(node.maxH || Number.MAX_SAFE_INTEGER, node.y + node.h));
		}
	}
	/** @internal handles actual drag/resize */
	_dragOrResize(el, event, ui, node, cellWidth, cellHeight) {
		const p = _objectSpread2({}, node._orig);
		let resizing = false;
		let mLeft = this.opts.marginLeft, mRight = this.opts.marginRight, mTop = this.opts.marginTop, mBottom = this.opts.marginBottom;
		const mHeight = Math.round(cellHeight * .1), mWidth = Math.round(cellWidth * .1);
		mLeft = Math.min(mLeft, mWidth);
		mRight = Math.min(mRight, mWidth);
		mTop = Math.min(mTop, mHeight);
		mBottom = Math.min(mBottom, mHeight);
		if (event.type === "drag") {
			if (node._temporaryRemoved) return;
			node._prevYPix = ui.position.top;
			if (this.opts.draggable.scroll !== false) {
				var _DDManager$dragElemen2;
				(_DDManager$dragElemen2 = DDManager.dragElement) === null || _DDManager$dragElemen2 === void 0 || _DDManager$dragElemen2.updateScrollPosition(this.el);
			}
			const left = ui.position.left + (ui.position.left > node._lastUiPosition.left ? -mRight : mLeft);
			const top = ui.position.top + (ui.position.top > node._lastUiPosition.top ? -mBottom : mTop);
			p.x = Math.round(left / cellWidth);
			p.y = Math.round(top / cellHeight);
			const prev = this._extraDragRow;
			if (this.engine.collide(node, p)) {
				const row = this.getRow();
				let extra = Math.max(0, p.y + node.h - row);
				if (this.opts.maxRow && row + extra > this.opts.maxRow) extra = Math.max(0, this.opts.maxRow - row);
				this._extraDragRow = extra;
			} else this._extraDragRow = 0;
			if (this._extraDragRow !== prev) this._updateContainerHeight();
			if (node.x === p.x && node.y === p.y) return;
			if (this._acceptingSubGrid(node, p, (n) => !this._pastCollapsed(n, node, event))) return;
		} else if (event.type === "resize") {
			var _p$x;
			if (((_p$x = p.x) !== null && _p$x !== void 0 ? _p$x : 0) < 0) return;
			Utils.updateScrollResize(event, el, cellHeight);
			const dir = event.resizeDir || "";
			p.w = dir.indexOf("e") > -1 || dir.indexOf("w") > -1 ? Math.round((ui.size.width - mLeft) / cellWidth) : node.w;
			p.h = dir.indexOf("n") > -1 || dir.indexOf("s") > -1 ? Math.round((ui.size.height - mTop) / cellHeight) : node.h;
			if (node.w === p.w && node.h === p.h) return;
			if (node._lastTried && node._lastTried.w === p.w && node._lastTried.h === p.h) return;
			if (event.hasMovedX) {
				const calcPX = node.x - (p.w - node.w);
				p.x = calcPX < 0 ? 0 : calcPX;
			}
			if (event.hasMovedY) {
				const calcPY = node.y - (p.h - node.h);
				p.y = calcPY < 0 ? 0 : calcPY;
			}
			resizing = true;
		}
		node._event = event;
		node._lastTried = p;
		const rect = {
			x: ui.position.left + mLeft,
			y: ui.position.top + mTop,
			w: (ui.size ? ui.size.width : node.w * cellWidth) - mLeft - mRight,
			h: (ui.size ? ui.size.height : node.h * cellHeight) - mTop - mBottom
		};
		if (this.engine.moveNodeCheck(node, _objectSpread2(_objectSpread2({}, p), {}, {
			cellWidth,
			cellHeight,
			rect,
			resizing
		}))) {
			node._lastUiPosition = ui.position;
			this.engine.cacheRects(cellWidth, cellHeight, mTop, mRight, mBottom, mLeft);
			delete node._skipDown;
			if (resizing && node.subGrid) node.subGrid.onResize();
			this._extraDragRow = 0;
			this._updateContainerHeight();
			const target = event.target;
			if (!node._sidebarOrig) this._writePosAttr(target, node);
			this.triggerEvent(event, target);
		}
	}
	/** @internal sub-grid node at the given spot that would take the dragged item in (once mostly over it, see DDDraggable._checkDropTarget) */
	_acceptingSubGrid(node, p = node, keep) {
		const drag = DDManager.dragElement;
		if (!drag) return void 0;
		return this.engine.collideAll(node, _objectSpread2(_objectSpread2({}, node), p)).find((n) => {
			const drop = n.el && DDDroppable.byEventEl.get(n.el);
			return drop && drop.el.gridstack && !drop.disabled && drop._canDrop(drag.el) && (!keep || keep(n));
		});
	}
	/** @internal if we move past this collapsed (hidden) sub-grid like any widget: below us, or above us from its top edge */
	_pastCollapsed(n, node, event) {
		var _drop$el$checkVisibil, _drop$el;
		const drop = DDDroppable.byEventEl.get(n.el), drag = DDManager.dragElement;
		if (((_drop$el$checkVisibil = (_drop$el = drop.el).checkVisibility) === null || _drop$el$checkVisibil === void 0 ? void 0 : _drop$el$checkVisibil.call(_drop$el)) !== false) return false;
		if (n.y >= node.y + node.h) return true;
		const s = drag._dropShape(event), b = drop.eventEl.getBoundingClientRect();
		return s.top + s.height / 2 <= b.top + Math.min(b.width, b.height) * DDDroppable.hiddenEdge;
	}
	/** call given event callback on our main top-most grid (if we're nested) */
	triggerEvent(event, target) {
		let grid = this;
		while (grid.parentGridNode) grid = grid.parentGridNode.grid;
		if (grid._gsEventHandler[event.type]) grid._gsEventHandler[event.type](event, target);
	}
	/** @internal called when item leaving our area by either cursor dropout event
	* or shape is outside our boundaries. remove it from us, and mark temporary if this was
	* our item to start with else restore prev node values from prev grid it came from.
	*/
	_leave(el, helper) {
		helper = helper || el;
		const node = helper.gridstackNode;
		if (!node) return;
		helper.style.transform = helper.style.transformOrigin = "";
		dd.off(el, "drag");
		if (node._temporaryRemoved) return;
		node._temporaryRemoved = true;
		this.engine.removeNode(node);
		node.el = node._isExternal && helper ? helper : el;
		const sidebarOrig = node._sidebarOrig;
		if (node._isExternal) this.engine.cleanupNode(node);
		node._sidebarOrig = sidebarOrig;
		if (this.opts.removable === true) GridStack._itemRemoving(el, true);
		if (el._gridstackNodeOrig) {
			el.gridstackNode = el._gridstackNodeOrig;
			delete el._gridstackNodeOrig;
		} else if (node._isExternal) this.engine.restoreInitial();
	}
};
/**
* callback to create the content of widgets so the app can control how to store and restore it
* By default this lib will do 'el.textContent = w.content' forcing text only support for avoiding potential XSS issues.
*/
GridStack.renderCB = (el, w) => {
	if (el && (w === null || w === void 0 ? void 0 : w.content)) el.textContent = w.content;
};
/** parent class for sizing content. defaults to '.grid-stack-item-content' */
GridStack.resizeToContentParent = ".grid-stack-item-content";
/** scoping so users can call GridStack.Utils.sort() for example */
GridStack.Utils = Utils;
/** scoping so users can call new GridStack.Engine(12) for example */
GridStack.Engine = GridStackEngine;
/** @internal current version compiled in code */
GridStack.GDRev = "14.1.1";
// \0@oxc-project+runtime@0.156.0/helpers/esm/asyncToGenerator.js
function asyncGeneratorStep(n, t, e, r, o, a, c) {
	try {
		var i = n[a](c), u = i.value;
	} catch (n) {
		e(n);
		return;
	}
	i.done ? t(u) : Promise.resolve(u).then(r, o);
}
function _asyncToGenerator(n) {
	return function() {
		var t = this, e = arguments;
		return new Promise(function(r, o) {
			var a = n.apply(t, e);
			function _next(n) {
				asyncGeneratorStep(a, r, o, _next, _throw, "next", n);
			}
			function _throw(n) {
				asyncGeneratorStep(a, r, o, _next, _throw, "throw", n);
			}
			_next(void 0);
		});
	};
}
// resources/assets/glass/appearance.js
var MAX_EDGE = 3840;
var PROPS = [
	"--accent",
	"--accent-ink",
	"--dim",
	"--blur",
	"--focus",
	"--bg-image",
	"--bg-image-phone"
];
var hexToRgb = (hex) => [
	1,
	3,
	5
].map((i) => parseInt(hex.slice(i, i + 2), 16));
var luminance = (hex) => {
	const [r, g, b] = hexToRgb(hex).map((c) => {
		const v = c / 255;
		return v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4);
	});
	return .2126 * r + .7152 * g + .0722 * b;
};
var inkFor = (hex) => luminance(hex) > .4 ? "#0B0F14" : "#FFFFFF";
var hslToHex = (h, s, l) => {
	const a = s * Math.min(l, 1 - l);
	const f = (n) => {
		const k = (n + h / 30) % 12;
		const c = l - a * Math.max(Math.min(k - 3, 9 - k, 1), -1);
		return Math.round(c * 255).toString(16).padStart(2, "0");
	};
	return `#${f(0)}${f(8)}${f(4)}`.toUpperCase();
};
var suggestAccent = (img) => {
	const size = 48;
	const canvas = document.createElement("canvas");
	canvas.width = size;
	canvas.height = size;
	const ctx = canvas.getContext("2d", { willReadFrequently: true });
	ctx.drawImage(img, 0, 0, size, size);
	const { data } = ctx.getImageData(0, 0, size, size);
	const buckets = new Array(24).fill(0);
	const sums = new Array(24).fill(0);
	for (let i = 0; i < data.length; i += 4) {
		const r = data[i] / 255;
		const g = data[i + 1] / 255;
		const b = data[i + 2] / 255;
		const max = Math.max(r, g, b);
		const min = Math.min(r, g, b);
		const l = (max + min) / 2;
		const d = max - min;
		if (d === 0) continue;
		const s = d / (1 - Math.abs(2 * l - 1));
		if (s < .25 || l < .15 || l > .9) continue;
		let h;
		if (max === r) h = (g - b) / d % 6;
		else if (max === g) h = (b - r) / d + 2;
		else h = (r - g) / d + 4;
		h = (h * 60 + 360) % 360;
		const bucket = Math.floor(h / 15);
		buckets[bucket] += s;
		sums[bucket] += h * s;
	}
	const best = buckets.indexOf(Math.max(...buckets));
	if (buckets[best] === 0) return null;
	return hslToHex(sums[best] / buckets[best], .8, .74);
};
var loadImage = (url) => new Promise((resolve, reject) => {
	const img = new Image();
	img.onload = () => resolve(img);
	img.onerror = () => reject(/* @__PURE__ */ new Error("This browser can't open that picture. Try a JPEG or PNG."));
	img.src = url;
});
var prepareImage = function() {
	var _ref = _asyncToGenerator(function* (file) {
		const source = URL.createObjectURL(file);
		try {
			const img = yield loadImage(source);
			const scale = Math.min(1, MAX_EDGE / Math.max(img.naturalWidth, img.naturalHeight));
			const canvas = document.createElement("canvas");
			canvas.width = Math.round(img.naturalWidth * scale);
			canvas.height = Math.round(img.naturalHeight * scale);
			canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
			const blob = yield new Promise((resolve, reject) => {
				canvas.toBlob((b) => b ? resolve(b) : reject(/* @__PURE__ */ new Error("Couldn't re-save the picture.")), "image/jpeg", .86);
			});
			return {
				blob,
				url: URL.createObjectURL(blob),
				img
			};
		} finally {
			URL.revokeObjectURL(source);
		}
	});
	return function prepareImage(_x) {
		return _ref.apply(this, arguments);
	};
}();
function initAppearance() {
	const panel = document.getElementById("glass-appearance");
	const form = document.getElementById("appearance-form");
	const opener = document.getElementById("glass-appearance-open");
	if (!panel || !form || !opener) return;
	const body = document.body;
	const $ = (id) => document.getElementById(id);
	const status = $("appearance-status");
	const focusBox = $("appearance-focus");
	const focusDot = $("appearance-focus-dot");
	const desktopPreview = $("appearance-desktop-preview");
	const phonePreview = $("appearance-phone-preview");
	const dim = $("appearance-dim");
	const blur = $("appearance-blur");
	const custom = $("appearance-accent");
	const suggested = $("appearance-suggested");
	const saved = {
		desktop: form.dataset.desktop || "",
		phone: form.dataset.phone || "",
		accent: form.dataset.accent,
		dim: Number(form.dataset.dim),
		blur: Number(form.dataset.blur),
		fx: Number(form.dataset.focusX),
		fy: Number(form.dataset.focusY)
	};
	let state;
	let savedStyle = {};
	let savedClasses = "";
	const render = () => {
		body.style.setProperty("--accent", state.accent);
		body.style.setProperty("--accent-ink", inkFor(state.accent));
		body.style.setProperty("--dim", String(state.dim / 100));
		body.style.setProperty("--blur", `${state.blur}px`);
		body.style.setProperty("--focus", `${state.fx}% ${state.fy}%`);
		if (state.desktop) body.style.setProperty("--bg-image", `url("${state.desktop}")`);
		else body.style.removeProperty("--bg-image");
		if (state.phone) body.style.setProperty("--bg-image-phone", `url("${state.phone}")`);
		else body.style.removeProperty("--bg-image-phone");
		body.classList.toggle("has-bg", Boolean(state.desktop));
		body.classList.toggle("has-phone-bg", Boolean(state.phone));
		desktopPreview.style.backgroundImage = state.desktop ? `url("${state.desktop}")` : "";
		desktopPreview.style.backgroundPosition = `${state.fx}% ${state.fy}%`;
		focusDot.style.left = `${state.fx}%`;
		focusDot.style.top = `${state.fy}%`;
		focusDot.hidden = !state.desktop;
		focusBox.setAttribute("aria-label", `Focus point: ${state.fx}% across, ${state.fy}% down`);
		phonePreview.style.backgroundImage = state.phone ? `url("${state.phone}")` : state.desktop ? `url("${state.desktop}")` : "";
		dim.value = state.dim;
		blur.value = state.blur;
		$("appearance-dim-out").textContent = `${state.dim}%`;
		$("appearance-blur-out").textContent = `${state.blur} px`;
		form.querySelectorAll(".appearance-swatch[data-accent]").forEach((swatch) => {
			swatch.setAttribute("aria-pressed", String(swatch.dataset.accent.toUpperCase() === state.accent.toUpperCase()));
		});
		custom.value = state.accent.toLowerCase();
	};
	const open = () => {
		state = _objectSpread2(_objectSpread2({}, saved), {}, {
			desktopBlob: null,
			phoneBlob: null,
			removeDesktop: false,
			removePhone: false
		});
		savedStyle = Object.fromEntries(PROPS.map((p) => [p, body.style.getPropertyValue(p)]));
		savedClasses = body.className;
		status.textContent = "";
		suggested.hidden = true;
		document.querySelectorAll(".glass-menu[open]").forEach((menu) => menu.removeAttribute("open"));
		panel.hidden = false;
		render();
		$("appearance-close").focus();
	};
	const close = (revert) => {
		var _opener$closest;
		if (revert) {
			PROPS.forEach((p) => savedStyle[p] ? body.style.setProperty(p, savedStyle[p]) : body.style.removeProperty(p));
			body.className = savedClasses;
		}
		panel.hidden = true;
		(_opener$closest = opener.closest(".glass-menu")) === null || _opener$closest === void 0 || (_opener$closest = _opener$closest.querySelector("summary")) === null || _opener$closest === void 0 || _opener$closest.focus();
	};
	opener.addEventListener("click", open);
	$("appearance-close").addEventListener("click", () => close(true));
	$("appearance-cancel").addEventListener("click", () => close(true));
	panel.addEventListener("keydown", (event) => {
		if (event.key === "Escape") close(true);
	});
	const pick = (which) => function() {
		var _ref2 = _asyncToGenerator(function* (event) {
			const file = event.target.files && event.target.files[0];
			event.target.value = "";
			if (!file) return;
			status.textContent = "Preparing picture…";
			try {
				const { blob, url, img } = yield prepareImage(file);
				if (which === "desktop") {
					Object.assign(state, {
						desktop: url,
						desktopBlob: blob,
						removeDesktop: false,
						fx: 50,
						fy: 50
					});
					const accent = suggestAccent(img);
					if (accent) {
						suggested.dataset.accent = accent;
						suggested.querySelector(".appearance-swatch-chip").style.background = accent;
						suggested.setAttribute("aria-label", `Accent from picture, ${accent}`);
						suggested.hidden = false;
					}
				} else Object.assign(state, {
					phone: url,
					phoneBlob: blob,
					removePhone: false
				});
				status.textContent = "";
				render();
			} catch (error) {
				status.textContent = error.message;
			}
		});
		return function(_x2) {
			return _ref2.apply(this, arguments);
		};
	}();
	$("appearance-desktop").addEventListener("change", pick("desktop"));
	$("appearance-phone").addEventListener("change", pick("phone"));
	$("appearance-desktop-remove").addEventListener("click", () => {
		Object.assign(state, {
			desktop: "",
			desktopBlob: null,
			removeDesktop: true
		});
		render();
	});
	$("appearance-phone-remove").addEventListener("click", () => {
		Object.assign(state, {
			phone: "",
			phoneBlob: null,
			removePhone: true
		});
		render();
	});
	focusBox.addEventListener("click", (event) => {
		if (!state.desktop || event.detail === 0) return;
		const rect = focusBox.getBoundingClientRect();
		state.fx = Math.round(Math.min(100, Math.max(0, (event.clientX - rect.left) / rect.width * 100)));
		state.fy = Math.round(Math.min(100, Math.max(0, (event.clientY - rect.top) / rect.height * 100)));
		render();
	});
	focusBox.addEventListener("keydown", (event) => {
		const step = {
			ArrowLeft: [-5, 0],
			ArrowRight: [5, 0],
			ArrowUp: [0, -5],
			ArrowDown: [0, 5]
		}[event.key];
		if (!step || !state.desktop) return;
		event.preventDefault();
		state.fx = Math.min(100, Math.max(0, state.fx + step[0]));
		state.fy = Math.min(100, Math.max(0, state.fy + step[1]));
		render();
	});
	dim.addEventListener("input", () => {
		state.dim = Number(dim.value);
		render();
	});
	blur.addEventListener("input", () => {
		state.blur = Number(blur.value);
		render();
	});
	form.querySelectorAll(".appearance-swatch[data-accent], #appearance-suggested").forEach((swatch) => {
		swatch.addEventListener("click", () => {
			if (!swatch.dataset.accent) return;
			state.accent = swatch.dataset.accent.toUpperCase();
			render();
		});
	});
	custom.addEventListener("input", () => {
		state.accent = custom.value.toUpperCase();
		render();
	});
	form.addEventListener("submit", function() {
		var _ref3 = _asyncToGenerator(function* (event) {
			event.preventDefault();
			const data = new FormData();
			data.append("dim", String(state.dim));
			data.append("blur", String(state.blur));
			data.append("focus_x", String(state.fx));
			data.append("focus_y", String(state.fy));
			data.append("accent", state.accent);
			if (state.desktopBlob) data.append("desktop", state.desktopBlob, "background.jpg");
			else if (state.removeDesktop) data.append("remove_desktop", "1");
			if (state.phoneBlob) data.append("phone", state.phoneBlob, "background-phone.jpg");
			else if (state.removePhone) data.append("remove_phone", "1");
			status.textContent = "Saving…";
			$("appearance-save").disabled = true;
			try {
				const token = document.querySelector("meta[name=\"csrf-token\"]").getAttribute("content");
				const response = yield fetch(form.dataset.url, {
					method: "POST",
					headers: {
						Accept: "application/json",
						"X-CSRF-TOKEN": token
					},
					credentials: "same-origin",
					body: data
				});
				const result = yield response.json().catch(() => ({}));
				if (!response.ok) {
					const first = result.errors ? Object.values(result.errors)[0][0] : null;
					throw new Error(first || result.message || `The server answered ${response.status}.`);
				}
				Object.assign(saved, {
					desktop: result.desktop || "",
					phone: result.phone || "",
					accent: result.accent,
					dim: state.dim,
					blur: state.blur,
					fx: state.fx,
					fy: state.fy
				});
				state = _objectSpread2({}, saved);
				render();
				status.textContent = "";
				close(false);
			} catch (error) {
				status.textContent = `Not saved: ${error.message}`;
			} finally {
				$("appearance-save").disabled = false;
			}
		});
		return function(_x3) {
			return _ref3.apply(this, arguments);
		};
	}());
}
// resources/assets/glass/live.js
var POLL_MS = 6e4;
var SETUP = {
	weather: "Set WEATHER_LAT and WEATHER_LON in the stack settings to show the weather.",
	internet: "Set UNIFI_API_KEY in the stack settings to show the internet status.",
	calendar: "Set CALENDAR_ICS_URL in the stack settings to show the shared calendar."
};
var ICONS = {
	sun: "<circle cx=\"12\" cy=\"12\" r=\"4.5\"/><path d=\"M12 2v2.5M12 19.5V22M2 12h2.5M19.5 12H22M4.9 4.9l1.8 1.8M17.3 17.3l1.8 1.8M4.9 19.1l1.8-1.8M17.3 6.7l1.8-1.8\"/>",
	moon: "<path d=\"M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5Z\"/>",
	partly: "<path d=\"M8 3.5v1.5M3.5 8H5M4.8 4.8l1 1M12.2 4.8l-1 1\"/><path d=\"M5.6 10.4A3.5 3.5 0 1 1 11.5 7\"/><path d=\"M8 20h9.5a4 4 0 0 0 .4-8 5.5 5.5 0 0 0-10.6 1.6A3.2 3.2 0 0 0 8 20Z\"/>",
	cloud: "<path d=\"M7 19h10.5a4.5 4.5 0 0 0 .5-9 6 6 0 0 0-11.6 1.8A3.6 3.6 0 0 0 7 19Z\"/>",
	fog: "<path d=\"M7 14h10.5a4.5 4.5 0 0 0 .5-9 6 6 0 0 0-11.6 1.8A3.6 3.6 0 0 0 7 14Z\"/><path d=\"M4 18h16M6 21h12\"/>",
	rain: "<path d=\"M7 15h10.5a4.5 4.5 0 0 0 .5-9 6 6 0 0 0-11.6 1.8A3.6 3.6 0 0 0 7 15Z\"/><path d=\"M8 18l-1 3M12 18l-1 3M16 18l-1 3\"/>",
	snow: "<path d=\"M7 15h10.5a4.5 4.5 0 0 0 .5-9 6 6 0 0 0-11.6 1.8A3.6 3.6 0 0 0 7 15Z\"/><path d=\"M8 19h.01M12 21h.01M16 19h.01M10 22h.01M14 22h.01\"/>",
	storm: "<path d=\"M7 15h10.5a4.5 4.5 0 0 0 .5-9 6 6 0 0 0-11.6 1.8A3.6 3.6 0 0 0 7 15Z\"/><path d=\"m12.5 15-2 4h3l-2 4\"/>"
};
function iconFor(code, isDay = true) {
	if (code === 0 || code === 1) return isDay ? "sun" : "moon";
	if (code === 2) return "partly";
	if (code === 3) return "cloud";
	if (code === 45 || code === 48) return "fog";
	if (code >= 71 && code <= 77 || code === 85 || code === 86) return "snow";
	if (code >= 95) return "storm";
	if (code >= 51) return "rain";
	return "cloud";
}
function icon(name, size = 20) {
	const span = document.createElement("span");
	span.className = `live-icon live-icon-${name}`;
	span.setAttribute("aria-hidden", "true");
	span.innerHTML = `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${ICONS[name] || ICONS.cloud}</svg>`;
	return span;
}
function el(tag, className, text) {
	const node = document.createElement(tag);
	if (className) node.className = className;
	if (text !== void 0 && text !== null) node.textContent = String(text);
	return node;
}
function note(text, className = "live-note") {
	return el("p", className, text);
}
function ago(iso, now = Date.now()) {
	if (!iso) return "";
	const seconds = Math.max(0, Math.round((now - Date.parse(iso)) / 1e3));
	if (seconds < 90) return "just now";
	const minutes = Math.round(seconds / 60);
	if (minutes < 90) return `${minutes} min ago`;
	const hours = Math.round(minutes / 60);
	if (hours < 36) return `${hours} h ago`;
	return `${Math.round(hours / 24)} d ago`;
}
function duration(seconds) {
	if (seconds === null || seconds === void 0) return "";
	if (seconds < 3600) return `${Math.max(1, Math.round(seconds / 60))} min`;
	if (seconds < 172800) return `${Math.round(seconds / 3600)} h`;
	return `${Math.round(seconds / 86400)} days`;
}
function dayName(date, index) {
	if (index === 0) return "Today";
	if (index === 1) return "Tomorrow";
	const [y, m, d] = date.split("-").map(Number);
	return new Date(y, m - 1, d).toLocaleDateString(void 0, {
		weekday: "short",
		month: "short",
		day: "numeric"
	});
}
function shortDay(date, index) {
	if (index === 0) return "Today";
	const [y, m, d] = date.split("-").map(Number);
	return new Date(y, m - 1, d).toLocaleDateString(void 0, { weekday: "short" });
}
function row(label, value, className = "") {
	const r = el("div", `live-row ${className}`.trim());
	r.append(el("dt", "", label), el("dd", "", value));
	return r;
}
function weather(data) {
	const f = document.createDocumentFragment();
	const now = data.now || {};
	const today = (data.days || [])[0] || {};
	const units = data.units || {
		temp: "°F",
		wind: "mph"
	};
	const top = el("div", "weather-now");
	top.append(icon(iconFor(now.code, now.is_day), 40));
	const temp = el("p", "weather-temp", now.temp !== null && now.temp !== void 0 ? `${now.temp}°` : "–");
	const desc = el("div", "weather-desc");
	desc.append(el("p", "weather-label", now.label || ""));
	const bits = [];
	if (today.hi !== null && today.hi !== void 0) bits.push(`H ${today.hi}° · L ${today.lo}°`);
	if (now.feels !== null && now.feels !== void 0) bits.push(`Feels ${now.feels}°`);
	desc.append(el("p", "weather-sub", bits.join(" · ")));
	top.append(temp, desc);
	f.append(top);
	const facts = [];
	if (today.rain !== null && today.rain !== void 0) facts.push(`Rain ${today.rain}%`);
	if (now.wind !== null && now.wind !== void 0) facts.push(`Wind ${now.wind} ${units.wind}`);
	if (now.humidity !== null && now.humidity !== void 0) facts.push(`Humidity ${now.humidity}%`);
	if (data.sunset) facts.push(`Sunset ${data.sunset}`);
	if (facts.length) f.append(el("p", "weather-facts", facts.join(" · ")));
	const strip = el("ol", "weather-days");
	(data.days || []).forEach((day, i) => {
		const li = el("li", "weather-day");
		li.setAttribute("aria-label", `${dayName(day.date, i)}: ${day.label}, high ${day.hi}, low ${day.lo}, rain ${day.rain}%`);
		li.append(el("span", "weather-day-name", shortDay(day.date, i)), icon(iconFor(day.code), 22), el("span", "weather-day-hi", day.hi !== null ? `${day.hi}°` : "–"), el("span", "weather-day-lo", day.lo !== null ? `${day.lo}°` : "–"));
		if (day.rain) li.append(el("span", "weather-day-rain", `${day.rain}%`));
		strip.append(li);
	});
	f.append(strip);
	return f;
}
function internet(data, nowMs) {
	const f = document.createDocumentFragment();
	const up = data.status === "up";
	const top = el("div", `net-status ${up ? "is-up" : "is-down"}`);
	top.append(el("span", "net-dot"));
	const text = el("div", "");
	text.append(el("p", "net-state", up ? "Online" : "Offline"));
	const sub = [];
	if (data.isp) sub.push(data.isp);
	if (up && data.up_seconds) sub.push(`up ${duration(data.up_seconds)}`);
	text.append(el("p", "net-sub", sub.join(" · ")));
	top.append(text);
	f.append(top);
	const dl = el("dl", "live-rows");
	if (data.latency_ms !== null && data.latency_ms !== void 0) dl.append(row("Latency", `${data.latency_ms} ms`));
	if (data.speedtest) {
		var _s$down_mbps, _s$up_mbps;
		const s = data.speedtest;
		const speeds = `↓ ${(_s$down_mbps = s.down_mbps) !== null && _s$down_mbps !== void 0 ? _s$down_mbps : "–"}  ↑ ${(_s$up_mbps = s.up_mbps) !== null && _s$up_mbps !== void 0 ? _s$up_mbps : "–"} Mbps`;
		dl.append(row("Last speed test", speeds));
		dl.append(row("", ago(s.at, nowMs), "live-row-sub"));
	}
	const outages = data.outages || [];
	const minutes = outages.reduce((sum, o) => {
		const end = o.end ? Date.parse(o.end) : nowMs;
		return sum + Math.max(1, Math.round((end - Date.parse(o.start)) / 6e4));
	}, 0);
	dl.append(row("Outages, 24 h", outages.length ? `${outages.length} · ${minutes} min` : "None seen", outages.length ? "is-warn" : ""));
	if (data.availability !== null && data.availability !== void 0) dl.append(row("Availability", `${data.availability}%`));
	if (data.drops) dl.append(row("Drops (UniFi)", data.drops));
	f.append(dl);
	return f;
}
function calendar(data) {
	const f = document.createDocumentFragment();
	const days = data.days || [];
	const list = el("ol", "cal-days");
	let any = false;
	days.forEach((day, i) => {
		if (!day.events.length && i !== 0) return;
		const li = el("li", "cal-day");
		li.append(el("h3", "cal-day-name", dayName(day.date, i)));
		if (!day.events.length) li.append(note("Nothing today", "cal-empty"));
		else {
			const ul = el("ul", "cal-events");
			day.events.forEach((event) => {
				const e = el("li", `cal-event${event.all_day ? " is-all-day" : ""}`);
				e.append(el("span", "cal-time", event.all_day ? "All day" : event.time), el("span", "cal-title", event.title));
				ul.append(e);
			});
			li.append(ul);
			any = true;
		}
		list.append(li);
	});
	f.append(list);
	if (!any && days.length > 1) f.append(note(`Nothing else in the next ${days.length} days.`));
	return f;
}
var RENDER = {
	weather,
	internet,
	calendar
};
function initLive() {
	const page = document.getElementById("glass");
	if (!page) return;
	let latest = null;
	try {
		var _document$getElementB;
		latest = JSON.parse(((_document$getElementB = document.getElementById("live-data")) === null || _document$getElementB === void 0 ? void 0 : _document$getElementB.textContent) || "null");
	} catch (_unused) {
		latest = null;
	}
	function draw() {
		if (!latest) return;
		const nowMs = Date.now();
		document.querySelectorAll("[data-live]").forEach((widget) => {
			var _latest$feeds;
			const type = widget.dataset.live;
			const feed = (_latest$feeds = latest.feeds) === null || _latest$feeds === void 0 ? void 0 : _latest$feeds[type];
			const body = widget.querySelector("[data-live-body]");
			const meta = widget.querySelector("[data-live-meta]");
			if (!body || !feed || !RENDER[type]) return;
			body.replaceChildren();
			meta.textContent = "";
			widget.classList.remove("is-stale", "is-error");
			if (!feed.configured) {
				body.append(note(SETUP[type]));
				return;
			}
			if (!feed.data) {
				body.append(note(feed.error || "Waiting for the first update…", feed.error ? "live-note is-error" : "live-note"));
				if (feed.error) widget.classList.add("is-error");
				return;
			}
			body.append(RENDER[type](feed.data, nowMs));
			const stale = (feed.fetched_at ? (nowMs - Date.parse(feed.fetched_at)) / 1e3 : Infinity) > feed.stale_after;
			meta.textContent = feed.fetched_at ? `Updated ${ago(feed.fetched_at, nowMs)}` : "";
			if (stale || feed.error) {
				widget.classList.add("is-stale");
				if (feed.error) body.append(note(feed.error, "live-note is-error"));
			}
		});
	}
	function poll() {
		return _poll.apply(this, arguments);
	}
	function _poll() {
		_poll = _asyncToGenerator(function* () {
			if (document.visibilityState === "hidden" || !page.dataset.liveUrl) return;
			try {
				const response = yield fetch(page.dataset.liveUrl, {
					headers: { Accept: "application/json" },
					credentials: "same-origin"
				});
				if (response.ok) latest = yield response.json();
			} catch (_unused2) {}
			draw();
		});
		return _poll.apply(this, arguments);
	}
	draw();
	setInterval(poll, POLL_MS);
	document.addEventListener("visibilitychange", () => {
		if (document.visibilityState === "visible") poll();
	});
	document.addEventListener("glass:widget-added", draw);
}
// resources/assets/glass/glass.js
var page = document.getElementById("glass");
var gridEl = document.getElementById("glass-grid");
if (page && gridEl) {
	const grid = GridStack.init({
		column: 12,
		cellHeight: 72,
		margin: 8,
		float: false,
		animate: true,
		staticGrid: true,
		handle: ".widget-handle",
		resizable: { handles: "se" },
		columnOpts: {
			breakpointForWindow: true,
			breakpoints: [{
				w: 768,
				c: 1
			}],
			layout: "list"
		}
	}, gridEl);
	const greetingFor = (hour) => {
		if (hour < 12) return "Good morning";
		if (hour < 18) return "Good afternoon";
		return "Good evening";
	};
	const tickClocks = () => {
		const now = /* @__PURE__ */ new Date();
		document.querySelectorAll("[data-clock]").forEach((clock) => {
			const time = clock.querySelector("[data-clock-time]");
			const date = clock.querySelector("[data-clock-date]");
			const greeting = clock.querySelector("[data-clock-greeting]");
			if (time) time.textContent = now.toLocaleTimeString([], {
				hour: "numeric",
				minute: "2-digit"
			});
			if (date) date.textContent = now.toLocaleDateString([], {
				weekday: "long",
				month: "long",
				day: "numeric"
			});
			if (greeting) greeting.textContent = `${greetingFor(now.getHours())}, ${clock.dataset.name}`;
		});
	};
	tickClocks();
	setInterval(tickClocks, 15e3);
	const fitAll = () => gridEl.querySelectorAll(".w-apps, [data-type='apps']").forEach((item) => {
		if (item.gridstackNode) grid.resizeToContent(item);
	});
	if (document.fonts && document.fonts.ready) document.fonts.ready.then(fitAll);
	window.addEventListener("load", fitAll);
	const fitWidget = (item) => {
		if (item && item.gridstackNode) grid.resizeToContent(item);
	};
	const applyTab = (apps, filter) => {
		apps.querySelectorAll(".apps-tab").forEach((tab) => {
			tab.setAttribute("aria-pressed", String(tab.dataset.filter === filter));
		});
		apps.querySelectorAll(".tile-cell").forEach((cell) => {
			cell.hidden = filter !== "all" && !cell.dataset.tags.includes(` ${filter} `);
		});
	};
	gridEl.addEventListener("click", (event) => {
		const tab = event.target.closest(".apps-tab");
		if (!tab) return;
		applyTab(tab.closest(".apps"), tab.dataset.filter);
		fitWidget(tab.closest(".grid-stack-item"));
	});
	const search = document.getElementById("glass-q");
	const visibleTiles = () => [...gridEl.querySelectorAll(".tile-cell")].filter((cell) => !cell.hidden).map((cell) => cell.querySelector(".tile"));
	if (search) {
		search.addEventListener("input", () => {
			const q = search.value.trim().toLowerCase();
			gridEl.querySelectorAll(".apps").forEach((apps) => {
				if (q === "") {
					const pressed = apps.querySelector(".apps-tab[aria-pressed=\"true\"]");
					applyTab(apps, pressed ? pressed.dataset.filter : "all");
				} else apps.querySelectorAll(".tile-cell").forEach((cell) => {
					cell.hidden = !cell.dataset.title.includes(q);
				});
				fitWidget(apps.closest(".grid-stack-item"));
			});
		});
		search.form.addEventListener("submit", (event) => {
			if (search.form.getAttribute("action")) return;
			event.preventDefault();
			const first = visibleTiles()[0];
			if (first && search.value.trim() !== "") first.click();
		});
		document.addEventListener("keydown", (event) => {
			if (event.key !== "/" || event.metaKey || event.ctrlKey || event.altKey) return;
			const tag = document.activeElement && document.activeElement.tagName || "";
			if ([
				"INPUT",
				"TEXTAREA",
				"SELECT"
			].includes(tag) || document.activeElement.isContentEditable) return;
			event.preventDefault();
			search.focus();
		});
	}
	const editBtn = document.getElementById("glass-edit");
	const editbar = document.getElementById("glass-editbar");
	const status = document.getElementById("glass-status");
	let dirty = false;
	const closeMenus = () => document.querySelectorAll(".glass-menu[open]").forEach((menu) => menu.removeAttribute("open"));
	const setEditing = (on) => {
		page.classList.toggle("editing", on);
		if (editbar) editbar.hidden = !on;
		if (editBtn) editBtn.hidden = on;
		grid.setStatic(!on);
		if (!on) status.textContent = "";
	};
	grid.on("change added removed", () => {
		dirty = true;
	});
	window.addEventListener("beforeunload", (event) => {
		if (dirty && page.classList.contains("editing")) event.preventDefault();
	});
	if (editBtn && editbar) {
		editBtn.addEventListener("click", () => {
			dirty = false;
			setEditing(true);
			editbar.querySelector("#glass-save").focus();
		});
		document.getElementById("glass-cancel").addEventListener("click", () => {
			dirty = false;
			window.location.reload();
		});
		editbar.querySelectorAll("[data-add]").forEach((button) => {
			button.addEventListener("click", () => {
				const tpl = document.getElementById(button.dataset.add);
				if (!tpl) return;
				const el = tpl.content.firstElementChild.cloneNode(true);
				gridEl.appendChild(el);
				grid.makeWidget(el);
				if (el.dataset.type === "apps") grid.resizeToContent(el);
				document.dispatchEvent(new CustomEvent("glass:widget-added", { detail: el }));
				closeMenus();
				el.scrollIntoView({
					behavior: "smooth",
					block: "nearest"
				});
				status.textContent = `Added. Drag it into place, then save.`;
			});
		});
		gridEl.addEventListener("click", (event) => {
			const remove = event.target.closest(".widget-remove");
			if (!remove || !page.classList.contains("editing")) return;
			grid.removeWidget(remove.closest(".grid-stack-item"));
			status.textContent = "Removed. Save to keep the change, or Cancel to undo.";
		});
		document.getElementById("glass-save").addEventListener("click", _asyncToGenerator(function* () {
			const widgets = grid.getGridItems().map((el) => {
				const node = el.gridstackNode;
				const widget = {
					type: el.dataset.type,
					x: node.x,
					y: node.y,
					w: node.w,
					h: node.h,
					config: {}
				};
				if (el.dataset.tag) widget.config.tag = el.dataset.tag;
				return widget;
			});
			status.textContent = "Saving…";
			try {
				const token = document.querySelector("meta[name=\"csrf-token\"]").getAttribute("content");
				const response = yield fetch(page.dataset.saveUrl, {
					method: "PUT",
					headers: {
						"Content-Type": "application/json",
						Accept: "application/json",
						"X-CSRF-TOKEN": token
					},
					credentials: "same-origin",
					body: JSON.stringify({ widgets })
				});
				if (!response.ok) {
					const body = yield response.json().catch(() => ({}));
					throw new Error(body.message || `The server answered ${response.status}.`);
				}
				dirty = false;
				setEditing(false);
				editBtn.focus();
			} catch (error) {
				status.textContent = `Not saved: ${error.message}`;
			}
		}));
	}
	document.addEventListener("click", (event) => {
		if (!event.target.closest(".glass-menu")) closeMenus();
	});
	initAppearance();
	initLive();
}
