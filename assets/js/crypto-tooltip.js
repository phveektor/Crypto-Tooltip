// Crypto Tooltip JS
(function($){
    var touchStartX = 0;
    var touchStartY = 0;
    var touchEndX = 0;
    var touchEndY = 0;

    function getResponsiveCoinCount() {
        // Desktop: 6 coins, Tablet/Mobile: 4 coins
        var width = $(window).width();
        if (width >= 1024) {
            return 6; // Desktop
        } else {
            return 4; // Tablet and Mobile
        }
    }

    function animateBubbles($container) {
        $container.find('.crypto-bubble-container').each(function(i, el){
            $(el).css({opacity:0, transform:'translateY(10px)'});
            setTimeout(function(){
                $(el).css({transition:'all 0.5s cubic-bezier(.4,0,.2,1)', opacity:1, transform:'translateY(0)'});
            }, 100 + i*150);
        });
    }

    function showTooltip($bubble) {
        var tooltip = $bubble.find('.crypto-tooltip-popup');
        if (tooltip.length === 0) {
            tooltip = $('<div class="crypto-tooltip-popup">' + $bubble.attr('data-tooltip') + '</div>');
            $bubble.append(tooltip);
        }
        tooltip.fadeIn(200);
    }

    function hideTooltip($bubble) {
        $bubble.find('.crypto-tooltip-popup').fadeOut(200);
    }

    function handleSwipe($container, direction) {
        var $bubbles = $container.find('.crypto-bubble-container');
        var $visible = $bubbles.filter(':visible');
        var currentIndex = $visible.index();
        var totalVisible = $visible.length;

        if (direction === 'left' && currentIndex < totalVisible - 1) {
            // Swipe left: show next bubble
            $visible.eq(currentIndex + 1).show();
        } else if (direction === 'right' && currentIndex > 0) {
            // Swipe right: show previous bubble
            $visible.eq(currentIndex - 1).show();
        }
    }

    $(document).ready(function(){
        var $container = $('.crypto-bubble-container');
        if ($container.length) {
            animateBubbles($container);
            
            // Initial responsive adjustment on page load
            var responsiveCount = getResponsiveCoinCount();
            var currentCount = $container.find('.crypto-bubble-container').length;
            
            console.log('Crypto Tooltip: Screen width:', $(window).width(), 'Responsive count:', responsiveCount, 'Current count:', currentCount);
            
            if (responsiveCount !== currentCount) {
                // Need different coin count, make AJAX call to get correct count
                console.log('Crypto Tooltip: Adjusting coin count from', currentCount, 'to', responsiveCount);
                var postData = { 
                    action: 'crypto_tooltip_refresh',
                    coins_count: responsiveCount
                };
                $.ajax({
                    url: cryptoTooltipAjax.ajax_url,
                    type: 'POST',
                    data: postData,
                    success: function(response) {
                        if (response) {
                            console.log('Crypto Tooltip: Successfully loaded', responsiveCount, 'coins');
                            $('.crypto-bubble-container').replaceWith(response);
                            animateBubbles($('.crypto-bubble-container'));
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Crypto Tooltip: Failed to adjust coin count:', error);
                    }
                });
            } else {
                console.log('Crypto Tooltip: No adjustment needed');
            }
            
            // Handle window resize for responsive coin count
            var resizeTimeout;
            $(window).on('resize', function() {
                clearTimeout(resizeTimeout);
                resizeTimeout = setTimeout(function() {
                    var newResponsiveCount = getResponsiveCoinCount();
                    var currentVisibleCount = $container.find('.crypto-bubble-container:visible').length;
                    
                    console.log('Crypto Tooltip: Window resized, new responsive count:', newResponsiveCount, 'currently visible:', currentVisibleCount);
                    
                    if (newResponsiveCount !== currentVisibleCount) {
                        console.log('Crypto Tooltip: Adjusting coin count due to resize');
                        var postData = { 
                            action: 'crypto_tooltip_refresh',
                            coins_count: newResponsiveCount
                        };
                        $.ajax({
                            url: cryptoTooltipAjax.ajax_url,
                            type: 'POST',
                            data: postData,
                            success: function(response) {
                                if (response) {
                                    console.log('Crypto Tooltip: Successfully adjusted coin count after resize');
                                    $('.crypto-bubble-container').replaceWith(response);
                                    animateBubbles($('.crypto-bubble-container'));
                                }
                            },
                            error: function(xhr, status, error) {
                                console.error('Crypto Tooltip: Failed to adjust coin count after resize:', error);
                            }
                        });
                    }
                }, 250); // Debounce resize events
            });
            
            // Desktop hover
            $container.on('mouseenter', '.crypto-bubble-container', function(){
                showTooltip($(this));
            }).on('mouseleave', '.crypto-bubble-container', function(){
                hideTooltip($(this));
            });
            // Click to open modal
            $container.on('click', '.crypto-bubble-container', function(e){
                e.preventDefault();
                e.stopPropagation();
                var symbol = $(this).find('.crypto-symbol').text().trim();
                if (symbol) {
                    openCoinModal(symbol);
                }
            });
            // Mobile touch
            $container.on('touchstart', '.crypto-bubble-container', function(e){
                touchStartX = e.originalEvent.touches[0].clientX;
                touchStartY = e.originalEvent.touches[0].clientY;
                e.preventDefault();
                var $this = $(this);
                if ($this.hasClass('active')) {
                    hideTooltip($this);
                    $this.removeClass('active');
                } else {
                    $('.crypto-bubble-container.active').removeClass('active').each(function(){
                        hideTooltip($(this));
                    });
                    showTooltip($this);
                    $this.addClass('active');
                }
            });

            // Swipe gesture handling
            $container.on('touchmove', '.crypto-bubble-container', function(e){
                touchEndX = e.originalEvent.touches[0].clientX;
                touchEndY = e.originalEvent.touches[0].clientY;
            });

            $container.on('touchend', '.crypto-bubble-container', function(e){
                var deltaX = touchStartX - touchEndX;
                var deltaY = touchStartY - touchEndY;
                var minSwipeDistance = 50;

                if (Math.abs(deltaX) > Math.abs(deltaY) && Math.abs(deltaX) > minSwipeDistance) {
                    if (deltaX > 0) {
                        // Swipe left
                        handleSwipe($container, 'left');
                    } else {
                        // Swipe right
                        handleSwipe($container, 'right');
                    }
                }
            });
        }
        // Optional auto-refresh every 60 seconds
        if (typeof cryptoTooltipAjax !== 'undefined' && cryptoTooltipAjax.auto_refresh) {
            setInterval(function(){
                var postData = { 
                    action: 'crypto_tooltip_refresh',
                    coins_count: getResponsiveCoinCount()
                };
                $.ajax({
                    url: cryptoTooltipAjax.ajax_url,
                    type: 'POST',
                    data: postData,
                    success: function(response) {
                        if (response) {
                            $('.crypto-bubble-container').replaceWith(response);
                            animateBubbles($('.crypto-bubble-container'));
                            // Cache successful response for offline use
                            try {
                                localStorage.setItem('crypto_tooltip_cache', JSON.stringify({
                                    data: response,
                                    timestamp: Date.now()
                                }));
                            } catch (e) {
                                console.log('Failed to cache crypto data:', e);
                            }
                        }
                    },
                    error: function() {
                        // Try to load from localStorage cache when offline
                        try {
                            var cached = localStorage.getItem('crypto_tooltip_cache');
                            if (cached) {
                                var cacheData = JSON.parse(cached);
                                if (cacheData.timestamp && (Date.now() - cacheData.timestamp < 3600000)) { // 1 hour
                                    $('.crypto-bubble-container').replaceWith(cacheData.data);
                                    animateBubbles($('.crypto-bubble-container'));
                                    console.log('Loaded crypto data from cache');
                                }
                            }
                        } catch (e) {
                            console.log('Failed to load cached crypto data:', e);
                        }
                    }
                });
            }, 60000);
        }
    // No client-side insertion fallback: placement is handled server-side.
    });

    // Modal functionality - simplified
    function openCoinModal(symbol) {
        var $modal = $('#crypto-modal');
        var $loading = $modal.find('.crypto-modal-loading');
        var $body = $modal.find('.crypto-modal-body');

        // Show modal with loading state
        $loading.show();
        $body.hide();
        $modal.fadeIn(200);

        // Fetch coin details
        $.ajax({
            url: cryptoTooltipAjax.ajax_url,
            type: 'POST',
            data: {
                action: 'crypto_tooltip_details',
                symbol: symbol,
                _wpnonce: cryptoTooltipAjax.details_nonce
            },
            success: function(response) {
                if (response.error) {
                    alert('Error: ' + response.error);
                    closeCoinModal();
                    return;
                }
                populateModal(response);
            },
            error: function() {
                alert('Failed to load coin details. Please try again.');
                closeCoinModal();
            }
        });
    }

    function populateModal(data) {
        var $modal = $('#crypto-modal');
        var $body = $modal.find('.crypto-modal-body');

        // Populate basic info
        $body.find('.crypto-coin-name').text(data.name || 'Unknown');
        $body.find('.crypto-coin-symbol').text('(' + (data.symbol || 'N/A') + ')');
        $body.find('.crypto-rank-value').text(data.rank || 'N/A');
        $body.find('.crypto-price-value').text('$' + (data.price ? parseFloat(data.price).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) : 'N/A'));

        // Populate stats
        $body.find('.crypto-market-cap').text(data.market_cap ? formatLargeNumber(data.market_cap) : 'N/A');
        $body.find('.crypto-volume-24h').text(data.volume_24h ? formatLargeNumber(data.volume_24h) : 'N/A');
        $body.find('.crypto-circulating-supply').text(data.circulating_supply ? formatLargeNumber(data.circulating_supply, 0) : 'N/A');
        $body.find('.crypto-max-supply').text(data.max_supply ? formatLargeNumber(data.max_supply, 0) : '∞');
        $body.find('.crypto-symbol-small').text(data.symbol || 'N/A');

        // Price changes
        updatePriceChange('.crypto-change-1h', data.change_1h);
        updatePriceChange('.crypto-change-24h', data.change_24h);
        updatePriceChange('.crypto-change-7d', data.change_7d);

        // Timestamp
        if (data.last_updated) {
            $body.find('.crypto-timestamp').text(new Date(data.last_updated * 1000).toLocaleString());
        }

        // Show content
        $modal.find('.crypto-modal-loading').hide();
        $body.show();
    }

    function updatePriceChange(selector, change) {
        var $element = $(selector);
        var $value = $element.find('.value');
        if (typeof change === 'number') {
            var formatted = (change >= 0 ? '+' : '') + change.toFixed(2) + '%';
            $value.text(formatted);
            $element.removeClass('positive negative').addClass(change >= 0 ? 'positive' : 'negative');
        } else {
            $value.text('N/A');
            $element.removeClass('positive negative');
        }
    }

    function closeCoinModal() {
        $('#crypto-modal').fadeOut(200);
    }

    function formatLargeNumber(num, decimals = 2) {
        if (!num || num === 0) return 'N/A';
        num = parseFloat(num);
        if (num >= 1e12) return (num / 1e12).toFixed(decimals) + 'T';
        if (num >= 1e9) return (num / 1e9).toFixed(decimals) + 'B';
        if (num >= 1e6) return (num / 1e6).toFixed(decimals) + 'M';
        if (num >= 1e3) return (num / 1e3).toFixed(decimals) + 'K';
        return num.toFixed(decimals);
    }

    // Modal event handlers
    $(document).on('click', '.crypto-modal-overlay, .crypto-modal-close', closeCoinModal);
    $(document).on('keydown', function(e) {
        if (e.keyCode === 27 && $('#crypto-modal').is(':visible')) {
            closeCoinModal();
        }
    });

})(jQuery);