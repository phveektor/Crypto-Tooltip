// Crypto Tooltip JS - Simplified
(function($){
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

    $(document).ready(function(){
        var $container = $('.crypto-bubble-container');
        if ($container.length) {
            animateBubbles($container);

            // Desktop hover
            $container.on('mouseenter', '.crypto-bubble-container', function(){
                showTooltip($(this));
            }).on('mouseleave', '.crypto-bubble-container', function(){
                hideTooltip($(this));
            });

            // Mobile touch
            $container.on('touchstart', '.crypto-bubble-container', function(e){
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
        }
    });
})(jQuery);