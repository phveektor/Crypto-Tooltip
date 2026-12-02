/**
 * Crypto Tooltip - Vanilla JS (No jQuery)
 * Lightweight marquee setup, passive mobile/keyboard tooltips, and visibility-aware live updates.
 *
 * @package Crypto_Tooltip
 */

(function () {
    'use strict';

    var MOBILE_QUERY = '(max-width: 768px)';
    var isSetup = false;
    var activeTooltip = null;
    var refreshTimer = null;
    var inFlight = false;

    /**
     * Format coin price cleanly without truncating sub-cent tokens to $0.00.
     */
    function formatPrice(price) {
        if (!price || price <= 0) {
            return '0.00';
        }
        if (price >= 1) {
            return price.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
        if (price >= 0.01) {
            return price.toLocaleString('en-US', { minimumFractionDigits: 4, maximumFractionDigits: 4 });
        }
        return Number(price.toFixed(6)).toString();
    }

    /**
     * Build seamless marquee clones on desktop only, ensuring track fills wrapper width.
     */
    function setupMarquee(isMobile) {
        var containers = document.querySelectorAll('.crypto-bubble-container');
        if (!containers.length) {
            return;
        }

        var plan = [];

        // Clear any existing clone sets first without interleaving layout reads.
        containers.forEach(function (container) {
            container.classList.remove('crypto-marquee-ready');
            container.querySelectorAll('.crypto-bubble-clone-set').forEach(function (c) {
                c.remove();
            });
        });

        if (isMobile) {
            return;
        }

        // Batch DOM geometry reads before mutating the DOM to avoid layout thrashing.
        containers.forEach(function (container) {
            var wrapper = container.closest('.crypto-tooltip-wrapper');
            var origBubbles = container.querySelectorAll('.crypto-bubble:not(.crypto-bubble-clone)');
            if (!origBubbles.length) {
                return;
            }

            var wrapperWidth = wrapper ? wrapper.clientWidth : 0;
            var trackWidth = container.scrollWidth;
            var halfSets = (wrapperWidth > 0 && trackWidth > 0 && trackWidth < wrapperWidth)
                ? Math.min(4, Math.ceil(wrapperWidth / trackWidth))
                : 1;

            plan.push({
                container: container,
                origBubbles: origBubbles,
                halfSets: halfSets
            });
        });

        // Apply DOM writes in a single pass.
        plan.forEach(function (item) {
            var fragment = document.createDocumentFragment();
            var origCopies = item.halfSets - 1;
            var totalClones = (origCopies * 2) + 1; // Base (1) + totalClones = 2 * halfSets for -50% loop

            for (var s = 0; s < totalClones; s++) {
                var wrapSet = document.createElement('span');
                wrapSet.className = 'crypto-bubble-clone-set';
                wrapSet.setAttribute('aria-hidden', 'true');

                item.origBubbles.forEach(function (bubble) {
                    var clone = bubble.cloneNode(true);
                    clone.classList.add('crypto-bubble-clone');
                    clone.setAttribute('tabindex', '-1');
                    clone.setAttribute('aria-hidden', 'true');
                    wrapSet.appendChild(clone);
                });

                fragment.appendChild(wrapSet);
            }

            item.container.appendChild(fragment);
            var pillCount = item.origBubbles.length * item.halfSets;
            item.container.style.setProperty('--crypto-marquee-duration', Math.max(20, pillCount * 4.5) + 's');
            item.container.classList.add('crypto-marquee-ready');
        });
    }

    /**
     * Clamp edge tooltip horizontal position within viewport on activation.
     */
    function adjustTooltipBounds(bubble) {
        bubble.style.removeProperty('--crypto-tt-shift');

        var rect = bubble.getBoundingClientRect();
        var tooltipText = bubble.getAttribute('data-tooltip') || '';
        var estHalfWidth = Math.max(85, Math.min(180, (tooltipText.length * 6.5 + 24) / 2));
        var centerX = rect.left + (rect.width / 2);
        var margin = 12;
        var vw = document.documentElement.clientWidth || window.innerWidth;
        var shift = 0;

        if (centerX - estHalfWidth < margin) {
            shift = Math.ceil(margin - (centerX - estHalfWidth));
        } else if (centerX + estHalfWidth > vw - margin) {
            shift = Math.floor((vw - margin) - (centerX + estHalfWidth));
        }

        if (shift !== 0) {
            bubble.style.setProperty('--crypto-tt-shift', shift + 'px');
        }
    }

    function setActiveBubble(bubble) {
        if (activeTooltip && activeTooltip !== bubble) {
            activeTooltip.classList.remove('tooltip-active');
            activeTooltip.setAttribute('aria-expanded', 'false');
        }

        if (!bubble || bubble.classList.contains('tooltip-active')) {
            if (bubble) {
                bubble.classList.remove('tooltip-active');
                bubble.setAttribute('aria-expanded', 'false');
            }
            activeTooltip = null;
            return;
        }

        adjustTooltipBounds(bubble);
        bubble.classList.add('tooltip-active');
        bubble.setAttribute('aria-expanded', 'true');
        activeTooltip = bubble;
    }

    /**
     * Passive-friendly delegated click and keyboard interactions (no touch scroll blocking).
     */
    function setupInteractions() {
        document.addEventListener('click', function (e) {
            var bubble = e.target.closest('.crypto-bubble');
            if (bubble && e.target.closest('.crypto-tooltip-wrapper')) {
                setActiveBubble(bubble);
                return;
            }
            if (activeTooltip) {
                setActiveBubble(null);
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && activeTooltip) {
                setActiveBubble(null);
                return;
            }
            if (e.key === 'Enter' || e.key === ' ') {
                var bubble = e.target.closest('.crypto-bubble');
                if (bubble && e.target.closest('.crypto-tooltip-wrapper')) {
                    e.preventDefault();
                    setActiveBubble(bubble);
                }
            }
        });

        // Keep desktop hover tooltips inside narrow panes if hovered near left/right edge.
        document.addEventListener('pointerenter', function (e) {
            var bubble = e.target && e.target.closest ? e.target.closest('.crypto-bubble') : null;
            if (bubble && e.pointerType === 'mouse') {
                adjustTooltipBounds(bubble);
            }
        }, true);
    }

    /**
     * In-place update of coin data from JSON payload without CSS selector injection.
     */
    function updateCoinsInPlace(coins) {
        var allBubbles = document.querySelectorAll('.crypto-bubble');
        if (!allBubbles.length) {
            return;
        }

        var bySymbol = {};
        coins.forEach(function (coin) {
            if (coin && !coin.error && coin.symbol) {
                bySymbol[String(coin.symbol).toUpperCase()] = coin;
            }
        });

        allBubbles.forEach(function (bubble) {
            var symbol = String(bubble.dataset.symbol || '').toUpperCase();
            var coin = bySymbol[symbol];
            if (!coin) {
                return;
            }

            var price = parseFloat(coin.price) || 0;
            var change = parseFloat(coin.percent_change_24h) || 0;
            var changeStr = (change >= 0 ? '+' : '') + change.toFixed(2);
            var changeClass = change >= 0 ? 'positive' : 'negative';
            var newText = changeStr + '%';
            var tooltip = (coin.name || symbol) + ' - $' + formatPrice(price) + ' (' + newText + ' 24h)';

            bubble.setAttribute('data-tooltip', tooltip);
            bubble.setAttribute('aria-label', (coin.name || symbol) + ' price $' + formatPrice(price) + ', 24 hour change ' + newText);

            var changeEl = bubble.querySelector('.crypto-change');
            if (changeEl && changeEl.textContent !== newText) {
                changeEl.textContent = newText;
                changeEl.className = 'crypto-change ' + changeClass;

                var tickClass = change >= 0 ? 'tick-up' : 'tick-down';
                bubble.classList.remove('tick-up', 'tick-down');
                bubble.classList.add(tickClass);
                setTimeout(function () {
                    bubble.classList.remove(tickClass);
                }, 600);
            }
        });
    }

    /**
     * Visibility-aware auto-refresh aligned with server/CDN cache interval.
     */
    function setupAutoRefresh() {
        if (typeof cryptoTooltipConfig === 'undefined' || !cryptoTooltipConfig.auto_refresh || !cryptoTooltipConfig.rest_url) {
            return;
        }

        var intervalSec = Math.max(300, Math.min(3600, parseInt(cryptoTooltipConfig.refresh_interval, 10) || 300));
        var intervalMs = intervalSec * 1000;

        function fetchLatest() {
            if (inFlight || document.hidden) {
                return;
            }
            inFlight = true;

            var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
            var timeoutId = controller ? setTimeout(function () { controller.abort(); }, 8000) : null;

            fetch(cryptoTooltipConfig.rest_url, {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                signal: controller ? controller.signal : undefined
            })
            .then(function (res) {
                if (!res.ok) {
                    throw new Error('HTTP ' + res.status);
                }
                return res.json();
            })
            .then(function (json) {
                if (json && json.success && Array.isArray(json.data)) {
                    updateCoinsInPlace(json.data);
                }
            })
            .catch(function (err) {
                if (err && err.name !== 'AbortError') {
                    console.warn('[CryptoTooltip] Refresh skipped:', err);
                }
            })
            .finally(function () {
                if (timeoutId) {
                    clearTimeout(timeoutId);
                }
                inFlight = false;
            });
        }

        function startTimer() {
            if (refreshTimer) {
                return;
            }
            refreshTimer = setInterval(fetchLatest, intervalMs);
        }

        function stopTimer() {
            if (refreshTimer) {
                clearInterval(refreshTimer);
                refreshTimer = null;
            }
        }

        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                stopTimer();
            } else {
                startTimer();
            }
        });

        if (!document.hidden) {
            startTimer();
        }
    }

    /**
     * Watch breakpoint transitions cleanly via matchMedia (ignores mobile URL-bar scroll resize).
     */
    function setupResponsiveObserver() {
        if (typeof window.matchMedia === 'function') {
            var mql = window.matchMedia(MOBILE_QUERY);
            setupMarquee(mql.matches);

            var onBreakpointChange = function (e) {
                if (activeTooltip) {
                    setActiveBubble(null);
                }
                setupMarquee(e.matches);
            };

            if (typeof mql.addEventListener === 'function') {
                mql.addEventListener('change', onBreakpointChange);
            } else if (typeof mql.addListener === 'function') {
                mql.addListener(onBreakpointChange);
            }
            return;
        }

        setupMarquee(window.innerWidth <= 768);
    }

    function init() {
        if (isSetup) {
            return;
        }
        isSetup = true;

        if (!document.querySelector('.crypto-tooltip-wrapper')) {
            return;
        }

        setupResponsiveObserver();
        setupInteractions();
        setupAutoRefresh();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
