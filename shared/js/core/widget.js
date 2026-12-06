jQuery(function($) {
    "use strict";
    var venyo = window.venyo || {};
    venyo.widgetFuntion = function(){
		$('.widget-gallery.carousel').each(function(){
			$(this).find('.main-slider').slick({
				fade:false,
			 	slidesToShow: 1,
			 	slidesToScroll: 1,
			 	dots: true,
			 	focusOnSelect: true
			});
		});
    }
    $(document).ready(function(){
		venyo.widgetFuntion();
	});
});