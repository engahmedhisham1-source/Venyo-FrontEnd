jQuery(function($) {
    "use strict";
    var venyo = window.venyo || {};

    /*------------------------------------------------------------------
    This file include js code for shortcode, element in main content
    -------------------------------------------------------------------*/

    venyo.mainlayoutFuntion = function() {
        var svg_height = 35 - $(window).width() / 2 * 0.06;
        $('.bg-top-header').css('transform','translateY(' + svg_height + 'px) scale(-1,-1)');

        //Init Animation for top slider
        $('.top-bg-parallax, .top-bg-video').each(function(){
            var caption = $(this).find('.animated');

            caption.each(function(){
                var $this = $(this);
                if($this.attr('data-ani-delay') != '') {
                    setTimeout(function(){
                        $this.removeClass($this.attr('data-ani-out')).addClass($this.attr('data-ani-in'));
                    }, $this.attr('data-ani-delay'));
                } else {
                    $this.removeClass($this.attr('data-ani-out')).addClass($this.attr('data-ani-in'));
                }
            });
        });
        // On before slide change
        $('.top-slider').on('beforeChange', function(event, slick, currentIndex, nextIndex){
            var nextSlide = $(this).find("div[data-slick-index='"+nextIndex+"']");
            var next_caption = nextSlide.find('.animated');
            var caption_current = $(this).find('.slick-current .animated');

            caption_current.each(function(){
                var $this = $(this);
                $this.removeClass($this.attr('data-ani-in'));//.addClass($this.attr('data-ani-out'));
            });

            next_caption.each(function(){
                var $this = $(this);
                if($this.attr('data-ani-delay') != '') {
                    setTimeout(function(){
                        $this.removeClass($this.attr('data-ani-out')).addClass($this.attr('data-ani-in'));
                    }, $this.attr('data-ani-delay'));
                } else {
                    $this.removeClass($this.attr('data-ani-out')).addClass($this.attr('data-ani-in'));
                }
            });
        });
        // Auto Play Video Background
        $('.top-bg-video').each(function(){
            var $video = $(this).find('video');
            var $slide = $(this).find('.slides');
            setTimeout(function(){
                if ( $video[0] ) {
                    $slide.addClass('playing');
                    $video[0].play();
                }
            },3000);
        });

        //one page
        $('.home-one-page #main-nav li a').bind('click', function(event){
            var $anchor = $(this);
            $('html, body').stop().animate({
                scrollTop: ($($anchor.attr('href')).offset().top )
            }, 1000, 'easeInOutExpo');
           event.preventDefault();
        });

        // Highlight the top nav as scrolling occurs
        $('body').scrollspy({
            target: '.main-nav-wrapper',
            offset: 50
        });

        //to top
        $('#totop').on('click', function(e){
            e.preventDefault();
            $('html, body').stop().animate({scrollTop:0}, 'slow');
            return false;
        });

        $('.parallax-window').each(function(){
            var $this = $(this);
            var image_src = $this.attr('data-image-src');
            setTimeout(function(){
                $this.parallax({
                    imageSrc: image_src
                })
            },200);
        });
    }

    venyo.niceScroll = function() {
        // Smooth Scroll
        if ( $.fn.niceScroll ) {
            var nice = $("html").niceScroll({
                cursorborder:"",
                horizrailenabled:false,
                smoothscroll: true,
                scrollspeed: 100,
                mousescrollstep: 80,
            });
        }
    }


    // Menu Hover
    venyo.menuHover = function() {

        // Using class swin-transition to check function menuOffcanvas run already or not - Avoid run double time
        $(".wrapper-content").remove('swin-transition');

        // Dropdown Hover
        $('ul#main-nav li.dropdown').hover(function() {
          $(this).addClass('open');
        }, function() {
          $(this).removeClass('open')
        });
    }

    // Menu Offcanvas for table and mobile device
    venyo.menuOffcanvas = function() {

        // Using class swin-transition to check this function run already or not - Avoid run double time
        $(".wrapper-content").addClass('swin-transition');

        // Task in Offcanvas
        function openNav() {
            $('body').addClass('offcanvas-on');
        }

        function closeNav() {
            $('body').removeClass('offcanvas-on');
        }
        $('.open-offcanvas').on('click', function(){
            openNav();
        });
        $('.close-offcanvas').on('click', function(){
            closeNav();
        });
        $('#main-nav .btn-open-dropdown').on('click',function(e){
            e.preventDefault();
            $(this).next().toggleClass('open');
        });
    }

    // Livesetting for demo version
    venyo.livesetting = function() {
        // If cookie already
        if ( !!Cookies.get('color') ) {
            var color_href = 'assets/css/color/'+ Cookies.get('color') +'.css';
            $('#colorpattern').attr('href',color_href);
        }
        if ( !!Cookies.get('layout-setting') ) {
            $('.layout-setting').find('.'+Cookies.get('layout-setting')).addClass("active");
            if( Cookies.get('layout-setting') == 'boxed'){
                $('body').addClass('home-boxed');
                $('#popup').find('.boxed-setting').addClass('open');
            }else{
                $('body').removeClass('home-boxed');
                $('#popup').find('.boxed-setting').removeClass('open');
            }
            $('layout-setting').attr('href',color_href);
        }
        if ( !!Cookies.get('layout-boxed-bg') ) {
            $('.layout-boxed-bg').find("[data-img='"+Cookies.get('layout-boxed-bg')+"']").addClass("active");
            $('.home-boxed').css('background-image','url('+Cookies.get('layout-boxed-bg')+')');
        }
        $('#open-popup').on('click', function(){
            $(this).toggleClass('show');
            $('#popup').toggleClass('showup');
        });
        $('.color-setting li').on('click', function(){
            var color_href = 'assets/css/color/'+$(this).attr('class')+'.css';
            $('#colorpattern').attr('href',color_href);
            Cookies.set('color', $(this).attr('class'));
        });
        $('#live-setting .layout-setting a').on('click', function(){
            var layout = $(this).attr('class');
            jQuery(window).trigger('resize').trigger('scroll');
            if(layout== 'boxed'){
                $('body').addClass('home-boxed');
                $(this).parents('#popup').find('.boxed-setting').addClass('open');
                 if ( !!Cookies.get('layout-boxed-bg') ) {
                    $('.layout-boxed-bg').find("[data-img='"+Cookies.get('layout-boxed-bg')+"']").addClass("active");
                    $('.home-boxed').css('background-image','url('+Cookies.get('layout-boxed-bg')+')');
                }
            }else{
                $('body').removeClass('home-boxed');
                $(this).parents('#popup').find('.boxed-setting').removeClass('open');
            }
            $(this).parents('.layout-setting').find('a').removeClass('active');
            $(this).addClass("active");
            Cookies.set('layout-setting', layout);
        });
        $('#live-setting .layout-boxed-bg a').on('click', function(){
            var img = $(this).find('img').attr('src');
            $('.home-boxed').css('background-image','url('+img+')');
            $(this).parents('.layout-boxed-bg').find('a').removeClass('active');
            $(this).addClass('active');
             Cookies.set('layout-boxed-bg', img);
        });
    }

    /*------------------------------------------------------------------
    Initialize Function
    -------------------------------------------------------------------*/
    $(document).ready(function(){

        // Main function
        venyo.mainlayoutFuntion();

        //page loader
        if ( $('#loader').length ) {
            var loader = new SVGLoader( document.getElementById( 'loader' ), { speedIn : 500, easingIn : mina.easeinout } );
            loader.show();
            window.VENYO_LOADER = loader;
        }

        /* Nicescroll with beautiful effect when scrolling website, but there are some bugs with responsive device, please check this site
        and open below code if you like it https://nicescroll.areaaperta.com */
        // venyo.niceScroll();

        // Check Menu Style
        if ($(window).width() < 1025) {
            // active offcanvas menu
            venyo.menuOffcanvas();
        } else {
            // active hover menu
            venyo.menuHover();
            var s = skrollr.init({forceHeight: false});
        }
        if (typeof WOW !== 'undefined') {
            new WOW().init();
        }

        // Close loader and active Nicescroll
        if ( $('#loader').length && $('#loader').data('manual') !== true ) {
            setTimeout(function(){
                loader.hide();
                $("#loader").css('display','none');
                $('.pageload-overlay').css('background-color','transparent');
                /* Nicescroll with beautiful effect when scrolling website, but there are some bugs with responsive device, please check this site
                and open below code if you like it https://nicescroll.areaaperta.com */
                // venyo.niceScroll();
            }, 800);
        }

        // Live Setting - Close it when you release your project
        venyo.livesetting();
    });

    $( window ).resize(function() {
        if ($(window).width() < 1025) {
            if ( !$(".wrapper-content").hasClass('swin-transition') ) {
                // active offcanvas menu
                $(".wrapper-content").addClass('swin-transition');
                venyo.menuOffcanvas();
            }
        } else {
            // active hover menu
            venyo.menuHover();
        }
        var svg_height = 35 - $(window).width() / 2 * 0.06;
        $('.bg-top-header').css('transform','translateY(' + svg_height + 'px) scale(-1,-1)');
    });

    window.venyo = venyo;
});
