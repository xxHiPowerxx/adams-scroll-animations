/**
 * Adams Scroll Animations — frontend.
 *
 * One canonical config shape drives two sources:
 *  1. Block configs — a `data-adams-config` JSON blob injected server-side by
 *     render_block onto a block's outer element.
 *  2. Selector groups — config supplied by PHP via `adamsScrollGroups`
 *     (localized global), each naming one or more CSS selectors. Used for
 *     markup with no per-block attributes to toggle (e.g. WooCommerce dynamic
 *     blocks), and for admin-configured groups from the settings page.
 *
 * The frontend is the sole authority for timing and gating. It interprets the
 * config and decides, per element:
 *  - whether the element applies at all (matchMedia minWidth/maxWidth, eval'd
 *    once at apply time)
 *  - when it animates (scroll trigger via IntersectionObserver, or dom-ready).
 *    The scroll trigger line sits `triggerOffset`% up from the bottom of the
 *    viewport (default 20, configurable per block/group) rather than a fixed
 *    rootMargin, so different sections can reveal earlier/later relative to
 *    where the user is actually looking. Viewport height for this math is
 *    measured via a one-time `100dvh` probe (cached, re-measured on resize)
 *    rather than window.innerHeight, since dvh tracks the real visible
 *    viewport reliably across mobile browser chrome show/hide.
 *  - its stagger offset (group-anchored: the clock starts when the FIRST
 *    element of a group enters view, and elements animate in ROW order at
 *    staggerIncrement intervals from that one moment — no cap. Row order,
 *    not document-order index: elements that render on the same visual row
 *    (same offsetTop) share one stagger step, so a multi-column grid
 *    cascades row-by-row instead of diagonally across every card. On a
 *    single-column layout (e.g. mobile), each element is its own row, so
 *    this degrades automatically to one-by-one — no breakpoint-specific
 *    code needed.)
 *
 * Hard guarantees (not configurable):
 *  - Block config wins over any settings-group selector that also matches the
 *    same element; the group pass dedupes already-claimed elements.
 *  - Any scroll-trigger element already ABOVE the viewport on load reveals
 *    immediately, so it can never get stuck hidden waiting for a scroll that
 *    will never bring it back into view.
 *  - prefers-reduced-motion reveals everything immediately, no transitions.
 *
 * @package AdamsScrollAnimations
 */
( function () {
	'use strict';

	var ANIMATIONS = [ 'fade-in', 'slide-up', 'slide-left', 'slide-right' ];
	var TRIGGERS = [ 'scroll', 'dom-ready' ];

	// Elements already claimed by a block config, so the group pass can skip
	// them (block config wins — locked precedence rule).
	var claimed = ( typeof WeakSet !== 'undefined' ) ? new WeakSet() : null;

	// Per-group runtime state for group-anchored stagger. Keyed by an integer
	// group id assigned at scan time.
	var groupState = {};
	var nextGroupId = 1;

	function isClaimed( node ) {
		return claimed ? claimed.has( node ) : !! node.getAttribute( 'data-adams-claimed' );
	}

	function claim( node ) {
		if ( claimed ) {
			claimed.add( node );
		} else {
			node.setAttribute( 'data-adams-claimed', '1' );
		}
	}

	/**
	 * Coerce an arbitrary parsed config into a complete, valid shape. Mirrors
	 * the PHP Adams_Schema::sanitize defaults so the client never trusts raw
	 * input. No cap on staggerIncrement (locked decision).
	 *
	 * @param {Object} raw
	 * @return {Object}
	 */
	function normalizeConfig( raw ) {
		raw = raw && typeof raw === 'object' ? raw : {};

		var animation = ANIMATIONS.indexOf( raw.animation ) !== -1 ? raw.animation : 'fade-in';
		var trigger = TRIGGERS.indexOf( raw.trigger ) !== -1 ? raw.trigger : 'scroll';
		var delay = Math.max( 0, parseInt( raw.delay, 10 ) || 0 );
		var stagger = !! raw.stagger;
		var staggerIncrement = Math.max( 0, parseInt( raw.staggerIncrement, 10 ) || 0 );
		var minWidth = sanitizeBreakpoint( raw.minWidth );
		var maxWidth = sanitizeBreakpoint( raw.maxWidth );
		var triggerOffset = sanitizeTriggerOffset( raw.triggerOffset );

		return {
			selectors: Array.isArray( raw.selectors ) ? raw.selectors : [],
			animation: animation,
			trigger: trigger,
			delay: delay,
			stagger: stagger,
			staggerIncrement: staggerIncrement,
			minWidth: minWidth,
			maxWidth: maxWidth,
			triggerOffset: triggerOffset
		};
	}

	/**
	 * Sanitize a trigger offset: an integer percent clamped to 0-100. Falls
	 * back to 20 (not 0) when missing/invalid, matching the PHP schema
	 * default — 0 would mean "fire right at the bottom edge," which is the
	 * old too-late-to-notice behavior, not an empty/unset value.
	 *
	 * @param {*} value
	 * @return {number}
	 */
	function sanitizeTriggerOffset( value ) {
		if ( value === null || value === undefined || value === '' ) {
			return 20;
		}
		var n = parseInt( value, 10 );
		if ( isNaN( n ) ) {
			return 20;
		}
		return Math.max( 0, Math.min( 100, n ) );
	}

	function sanitizeBreakpoint( value ) {
		if ( value === null || value === undefined || value === '' ) {
			return null;
		}
		var n = parseInt( value, 10 );
		return n > 0 ? n : null;
	}

	/**
	 * Evaluate a config's media bounds ONCE, now. minWidth/maxWidth gate the
	 * whole config: if the current viewport is outside the bounds at this
	 * single evaluation, the config does not apply (and we never re-check on
	 * resize — locked decision).
	 *
	 * @param {Object} config
	 * @return {boolean} true if the config applies at the current viewport
	 */
	function mediaMatches( config ) {
		var queries = [];

		if ( config.minWidth !== null ) {
			queries.push( '(min-width: ' + config.minWidth + 'px)' );
		}
		if ( config.maxWidth !== null ) {
			queries.push( '(max-width: ' + config.maxWidth + 'px)' );
		}

		if ( ! queries.length ) {
			return true;
		}

		if ( ! window.matchMedia ) {
			// No matchMedia support: fail open, the element still animates.
			return true;
		}

		return window.matchMedia( queries.join( ' and ' ) ).matches;
	}

	/**
	 * Apply the visual config (animation type + base transition delay) to an
	 * element via data-* attributes and an inline transition-delay. The actual
	 * reveal (.adams-is-visible) happens later, gated by trigger.
	 *
	 * @param {Element} node
	 * @param {Object}  config
	 * @param {number}  computedDelay Total delay in ms (base + stagger offset).
	 */
	function applyVisual( node, config, computedDelay ) {
		node.setAttribute( 'data-adams-scroll', '' );
		node.setAttribute( 'data-adams-animation', config.animation );
		node.style.transitionDelay = computedDelay + 'ms';
	}

	function reveal( node ) {
		node.classList.add( 'adams-is-visible' );
	}

	/**
	 * Is the element entirely above the current viewport (scrolled past)?
	 * Such elements must reveal immediately on load — a scroll trigger would
	 * otherwise never fire for them.
	 *
	 * @param {Element} node
	 * @return {boolean}
	 */
	function isAboveViewport( node ) {
		var rect = node.getBoundingClientRect();
		return rect.bottom <= 0;
	}

	// Cached dvh-based viewport height in px, lazily resolved once via a
	// zero-footprint probe element. dvh tracks the browser's actual visible
	// viewport (adjusts as mobile chrome shows/hides), where window.innerHeight
	// can read stale/inconsistent values mid-resize on mobile. Cached rather
	// than probed on every call since layout reads are not free; resize
	// listener keeps it current if mobile chrome toggles after first read.
	var cachedDvhPx = null;

	function measureDvhPx() {
		var probe = document.createElement( 'div' );
		probe.style.cssText = 'position:fixed;top:0;left:0;height:100dvh;width:0;visibility:hidden;pointer-events:none;';
		document.documentElement.appendChild( probe );
		var px = probe.offsetHeight;
		probe.parentNode.removeChild( probe );
		return px || window.innerHeight || document.documentElement.clientHeight;
	}

	function getViewportHeightPx() {
		if ( cachedDvhPx === null ) {
			cachedDvhPx = measureDvhPx();
			window.addEventListener( 'resize', function () {
				cachedDvhPx = measureDvhPx();
			} );
		}
		return cachedDvhPx;
	}

	/**
	 * Has the element already crossed this config's trigger line (the same
	 * line the IntersectionObserver uses, expressed as triggerOffset% up from
	 * the bottom of the viewport)? Mirrors the observer's rootMargin so the
	 * synchronous in-viewport check at registration time agrees with where
	 * the observer will actually fire.
	 *
	 * @param {Element} node
	 * @param {number}  triggerOffset Percent (0-100) up from the bottom.
	 * @return {boolean}
	 */
	function isPastTriggerLine( node, triggerOffset ) {
		var rect = node.getBoundingClientRect();
		var vh = getViewportHeightPx();
		var triggerLine = vh - ( vh * triggerOffset / 100 );
		return rect.top < triggerLine && rect.bottom > 0;
	}

	/**
	 * Build the ordered element list for a config, in document order.
	 *
	 * For a block config, the target is the single host element. For a group
	 * config, it's every element matching any of the group's selectors,
	 * deduped and sorted by DOM position (NOT selector-list order — locked).
	 *
	 * Elements already claimed by a block config are skipped (block wins).
	 *
	 * @param {Object}  config
	 * @param {Element} [host] The block host element (block configs only).
	 * @return {Element[]}
	 */
	function collectElements( config, host ) {
		if ( host ) {
			return isClaimed( host ) ? [] : [ host ];
		}

		var set = [];
		var seen = ( typeof WeakSet !== 'undefined' ) ? new WeakSet() : null;
		var seenList = [];

		config.selectors.forEach( function ( selector ) {
			var matches;
			try {
				matches = document.querySelectorAll( selector );
			} catch ( e ) {
				return;
			}

			Array.prototype.forEach.call( matches, function ( node ) {
				if ( isClaimed( node ) ) {
					return; // block config already owns this element.
				}
				var already = seen ? seen.has( node ) : seenList.indexOf( node ) !== -1;
				if ( already ) {
					return;
				}
				if ( seen ) {
					seen.add( node );
				} else {
					seenList.push( node );
				}
				set.push( node );
			} );
		} );

		// Sort by document order so stagger cascades top-to-bottom regardless
		// of which selector matched which element.
		set.sort( function ( a, b ) {
			var pos = a.compareDocumentPosition( b );
			if ( pos & Node.DOCUMENT_POSITION_FOLLOWING ) {
				return -1;
			}
			if ( pos & Node.DOCUMENT_POSITION_PRECEDING ) {
				return 1;
			}
			return 0;
		} );

		return set;
	}

	/**
	 * Assign a row index to each element based on its rendered vertical
	 * position, so a multi-column grid staggers row-by-row instead of by
	 * flat document-order index (which produces a diagonal sweep across
	 * every card rather than a row-at-a-time cascade).
	 *
	 * Elements are already in document order (collectElements). Walking
	 * them in order and starting a new row whenever document-relative top
	 * increases beyond a small tolerance correctly groups same-row elements
	 * even across wrapped flex/grid layouts, without needing to know the
	 * column count. Single-column layouts (e.g. mobile) naturally produce
	 * one element per row.
	 *
	 * Uses getBoundingClientRect().top + scrollY rather than offsetTop:
	 * offsetTop is relative to offsetParent, which resets to 0 inside each
	 * separate grid container — e.g. two stacked WC Product Collection
	 * blocks each have their own offsetParent, so row 1 of block 2 would
	 * read the same offsetTop as row 1 of block 1 and collapse into one
	 * "row." Viewport-relative + scroll position is document-absolute
	 * regardless of how many nested containers an element sits inside.
	 *
	 * @param  {Element[]} elements Document-order elements.
	 * @return {number[]}           Row index per element (same length/order).
	 */
	function assignRowIndexes( elements ) {
		var ROW_TOLERANCE = 4; // px — absorbs sub-pixel rendering jitter.
		var rows = [];
		var currentRow = -1;
		var currentTop = null;

		elements.forEach( function ( node ) {
			var top = node.getBoundingClientRect().top + window.scrollY;

			if ( currentTop === null || Math.abs( top - currentTop ) > ROW_TOLERANCE ) {
				currentRow += 1;
				currentTop = top;
			}

			rows.push( currentRow );
		} );

		return rows;
	}

	/**
	 * Register one config (block or group) into the runtime: gate by media,
	 * compute per-element stagger offsets, apply visuals, and wire the trigger.
	 *
	 * @param {Object}                config
	 * @param {Element}               [host] Block host element (block configs).
	 * @param {ObserverCache}         observerCache Lazily-built, margin-keyed
	 *                                              IntersectionObserver cache.
	 * @param {boolean}               revealNow Skip triggers, reveal immediately
	 *                                        (reduced motion / no observer).
	 */
	function registerConfig( config, host, observerCache, revealNow ) {
		// Media gating, evaluated once, now.
		if ( ! mediaMatches( config ) ) {
			// Element(s) are not animated at this viewport. Block hosts still
			// need to be visible (they carry real content), so reveal them
			// outright with no transition by leaving them untouched — they
			// never receive [data-adams-scroll], so the hidden CSS never
			// applies. Nothing to do.
			return;
		}

		var elements = collectElements( config, host );

		if ( ! elements.length ) {
			return;
		}

		var isGroup = ! host;
		var gid = nextGroupId++;
		var increment = config.stagger ? config.staggerIncrement : 0;

		// Row index per element (group configs only — a block config is a
		// single host element, so row grouping is meaningless there and
		// falls back to its own document-order index, i.e. itself).
		var rowIndexes = isGroup ? assignRowIndexes( elements ) : null;

		// Claim + apply visuals to each element up front so its hidden initial
		// state is in place before any reveal. Stagger offset is by ROW index
		// for groups (same-row elements share a step, cascading row-by-row),
		// falling back to flat index for a single block host.
		elements.forEach( function ( node, index ) {
			claim( node );
			var stepIndex = rowIndexes ? rowIndexes[ index ] : index;
			var offset = increment * stepIndex;
			applyVisual( node, config, config.delay + offset );
		} );

		// dom-ready trigger: clock starts now. Reveal all elements; the
		// inline transition-delay produces the stagger cascade.
		if ( config.trigger === 'dom-ready' || revealNow ) {
			elements.forEach( reveal );
			return;
		}

		// scroll trigger, group-anchored stagger.
		//
		// Above-viewport guarantee: any element already scrolled past must
		// reveal immediately. We also need a single anchor moment for the
		// whole group — the first element to cross the threshold starts the
		// clock for all of them.
		groupState[ gid ] = {
			elements: elements,
			increment: increment,
			baseDelay: config.delay,
			triggerOffset: config.triggerOffset,
			started: false
		};

		var observer = observerCache.get( config.triggerOffset );

		elements.forEach( function ( node, index ) {
			// Already scrolled past: reveal now, do not observe.
			if ( isAboveViewport( node ) ) {
				node.style.transitionDelay = '0ms';
				reveal( node );
				node.setAttribute( 'data-adams-anchored', '1' );
				return;
			}

			// Already past this config's trigger line on load (e.g. first
			// element above the fold): start the group clock immediately.
			// This anchors timing only — it does not reveal elements still
			// below the trigger line (see startGroup).
			if ( isPastTriggerLine( node, config.triggerOffset ) && ! groupState[ gid ].started ) {
				startGroup( gid );
			}

			// Elements revealed synchronously by startGroup's own in-viewport
			// pass below don't need observing; everything else still does, so
			// below-fold elements keep their scroll-triggered cascade.
			if ( node.classList.contains( 'adams-is-visible' ) ) {
				return;
			}

			node.setAttribute( 'data-adams-gid', String( gid ) );
			node.setAttribute( 'data-adams-index', String( index ) );
			observer.observe( node );
		} );
	}

	/**
	 * Start a group's stagger clock: this anchors the timing baseline and
	 * reveals only elements that are CURRENTLY in (or above) the viewport.
	 * Elements still below the fold are left alone — they stay on the
	 * IntersectionObserver and reveal individually (at their pre-computed
	 * row-order delay) when they actually scroll into view. This is
	 * what produces the scroll-linked cascade instead of the whole group
	 * popping in at once the moment the first card is on screen.
	 *
	 * @param {number} gid
	 */
	function startGroup( gid ) {
		var state = groupState[ gid ];
		if ( ! state || state.started ) {
			return;
		}
		state.started = true;

		state.elements.forEach( function ( node ) {
			if ( node.classList.contains( 'adams-is-visible' ) ) {
				return; // already revealed (above-viewport case).
			}
			if ( ! isPastTriggerLine( node, state.triggerOffset ) ) {
				return; // below the trigger line — wait for its own scroll trigger.
			}
			// Delay was already set in registerConfig's up-front visual pass;
			// just reveal.
			reveal( node );
		} );
	}

	/**
	 * Build one IntersectionObserver for a given trigger offset. On the first
	 * intersection of any element belonging to a group, the whole group's
	 * clock starts.
	 *
	 * The trigger line sits `triggerOffset`% up from the bottom of the
	 * viewport (not at the very edge) so the reveal transition has room to
	 * actually play before the element reaches eye level during a normal
	 * scroll. At a flat -8px the trigger fired right at the bottom edge,
	 * which on fast/mobile scrolling meant elements were already fully
	 * scrolled into the visible area before anyone could see them animate in
	 * — reading as "no animation" — and on slower desktop scrolling fired
	 * noticeably too early relative to where the user is looking. The offset
	 * is configurable per block/group (default 20) rather than a single
	 * sitewide constant.
	 *
	 * @param {number} triggerOffset Percent (0-100) up from the bottom.
	 * @return {IntersectionObserver}
	 */
	function buildObserver( triggerOffset ) {
		return new IntersectionObserver(
			function ( entries, obs ) {
				entries.forEach( function ( entry ) {
					if ( ! entry.isIntersecting ) {
						return;
					}
					var node = entry.target;
					obs.unobserve( node );

					var gid = parseInt( node.getAttribute( 'data-adams-gid' ), 10 );
					if ( gid && groupState[ gid ] ) {
						// Anchors the group on first intersection (no-op if
						// already anchored), then always reveal THIS node —
						// startGroup only reveals nodes that are in-viewport
						// at the moment it runs, which may predate this one
						// scrolling into view.
						startGroup( gid );
						reveal( node );
					} else {
						reveal( node );
					}
				} );
			},
			{
				root: null,
				rootMargin: '0px 0px -' + triggerOffset + '% 0px',
				threshold: 0
			}
		);
	}

	/**
	 * Lazily-built, margin-keyed cache of IntersectionObservers — one per
	 * distinct triggerOffset value actually used on the page. Most pages use
	 * only the default, so this is a cache of size 1 in practice, but any
	 * block or group can opt into its own offset without affecting others.
	 *
	 * @return {{ get: function(number): IntersectionObserver }}
	 */
	function createObserverCache() {
		var cache = {};

		return {
			get: function ( triggerOffset ) {
				var key = String( triggerOffset );
				if ( ! cache[ key ] ) {
					cache[ key ] = buildObserver( triggerOffset );
				}
				return cache[ key ];
			}
		};
	}

	/**
	 * Parse and register every block-config element currently in the DOM.
	 *
	 * @param {ObserverCache} observerCache
	 * @param {boolean}       revealNow
	 */
	function processBlocks( observerCache, revealNow ) {
		var hosts = document.querySelectorAll( '[data-adams-config]' );

		Array.prototype.forEach.call( hosts, function ( host ) {
			if ( isClaimed( host ) ) {
				return;
			}
			var raw;
			try {
				raw = JSON.parse( host.getAttribute( 'data-adams-config' ) );
			} catch ( e ) {
				return;
			}
			var config = normalizeConfig( raw );
			registerConfig( config, host, observerCache, revealNow );
		} );
	}

	/**
	 * Register every selector group. Runs AFTER block configs so block-claimed
	 * elements are already off the table (block precedence).
	 *
	 * @param {Object[]}      groups
	 * @param {ObserverCache} observerCache
	 * @param {boolean}       revealNow
	 */
	function processGroups( groups, observerCache, revealNow ) {
		groups.forEach( function ( raw ) {
			var config = normalizeConfig( raw );
			if ( ! config.selectors.length ) {
				return;
			}
			registerConfig( config, null, observerCache, revealNow );
		} );
	}

	function init() {
		var groups = window.adamsScrollGroups || [];

		var reduceMotion =
			window.matchMedia &&
			window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

		var noObserverSupport = typeof window.IntersectionObserver === 'undefined';
		var revealNow = !! ( reduceMotion || noObserverSupport );

		var observerCache = revealNow ? null : createObserverCache();

		// Block configs first (they win precedence), then selector groups.
		processBlocks( observerCache, revealNow );
		processGroups( groups, observerCache, revealNow );

		// Watch for late-inserted markup (WC product cards hydrated after
		// initial render, Dokan AJAX, etc.). Re-scan both sources; claimed
		// elements are skipped so this is idempotent.
		if ( window.MutationObserver ) {
			var mo = new MutationObserver( function () {
				processBlocks( observerCache, revealNow );
				processGroups( groups, observerCache, revealNow );
			} );
			mo.observe( document.body, { childList: true, subtree: true } );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
