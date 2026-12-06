jQuery(function($) {
	"use strict";
	var venyo = window.venyo || {};

	/*------------------------------------------------------------------
	This file include js code for fullpage page, element in main content
	-------------------------------------------------------------------*/

	// Fullpage Script
    venyo.fullpage = function() {
    	if ( $(window).width() > 1024 ) {
    		$('#fullpage').fullpage({
	            //Navigation
	            navigation: true,
	            navigationPosition: 'right',
	            scrollBar: true,
	            onLeave: function(index, nextIndex, direction){
	            	if ( $('#fullpage :nth-child(' + nextIndex + ')').hasClass('nav-light') ) {
	            		$('body').attr('nav-color','light');
	            	} else {
						$('body').removeAttr('nav-color');
	            	}
	            },
	        });
    	}
    }

	  var $window           = $(window),
	      win_height_padded = $window.height() * 1.1,
	      isTouch           = Modernizr.touch;

	  if (isTouch) { $('.revealOnScroll').addClass('animated'); }

	  $window.on('scroll', revealOnScroll);

	  function revealOnScroll() {
	    var scrolled = $window.scrollTop(),
	        win_height_padded = $window.height() * 1.1;

	    // Showed...
	    $(".wow:not(.animated)").each(function () {
	      var $this     = $(this),
	          offsetTop = $this.offset().top;

	      if (scrolled + win_height_padded > offsetTop) {
	        if ($this.data('timeout')) {
	          window.setTimeout(function(){
	            $this.addClass('animated ' + $this.data('animation'));
	          }, parseInt($this.data('timeout'),10));
	        } else {
	          $this.addClass('animated ' + $this.data('animation'));
	        }
	      }
	    });
	    // Hidden...
	   $(".wow.animated").each(function (index) {
	      var $this     = $(this),
	          offsetTop = $this.offset().top;
	      if (scrolled + win_height_padded < offsetTop) {
	        $(this).removeClass('animated fadeInUp flipInX lightSpeedIn')
	      }
	    });
	  }

	  revealOnScroll();

	/*------------------------------------------------------------------
	Initialize Function
	-------------------------------------------------------------------*/
	// Initialize function when document load
	$(document).ready(function(){
		venyo.fullpage();
		revealOnScroll();
	});

});

// --------------------------------------
   $(document).ready(function() {
            // Character counter for special request
            $('#special-request').on('input', function() {
                var maxLength = 75;
                var currentLength = $(this).val().length;
                $('.char-counter').text(currentLength + '/' + maxLength + ' characters');
                
                if (currentLength >= maxLength) {
                    $('.char-counter').css('color', 'var(--primary-color)');
                } else {
                    $('.char-counter').css('color', 'var(--text-gray)');
                }
            });

            // Timer countdown
            var minutes = 4;
            var seconds = 54;
            var timerElement = $('.timer-message');
            
            setInterval(function() {
                seconds--;
                if (seconds < 0) {
                    seconds = 59;
                    minutes--;
                }
                
                if (minutes < 0) {
                    timerElement.html('<i class="fas fa-exclamation-triangle"></i> Your reservation time has expired!');
                    timerElement.css('background', '#ffebee');
                    timerElement.css('color', 'var(--primary-color)');
                    return;
                }
                
                var timeString = minutes + ':' + (seconds < 10 ? '0' : '') + seconds;
                timerElement.html('<i class="fas fa-hourglass-half"></i> We\'re holding this table for you for ' + timeString + ' minutes');
            }, 1000);

            // Form submission
            $('form').on('submit', function(e) {
                e.preventDefault();
                
                // Add loading state to button
                $('.submit-btn').html('<i class="fas fa-spinner fa-spin"></i> Processing...').prop('disabled', true);
                
                // Simulate API call
                setTimeout(function() {
                    $('.submit-btn').html('<i class="fas fa-check"></i> Reservation Confirmed!').css('background', 'var(--success-color)');
                    
                    // Show success message
                    $('<div class="alert alert-success mt-3">Your reservation has been confirmed! Check your email for details.</div>').insertAfter('.submit-btn');
                }, 2000);
            });

            // Add smooth scroll behavior
            $('a[href^="#"]').on('click', function(e) {
                var href = this.getAttribute('href');
                if (href === '#') return;
                e.preventDefault();
                var target = $(href);
                if (target.length) {
                    $('html, body').animate({
                        scrollTop: target.offset().top - 20
                    }, 600);
                }
            });
        });
		// ---------------------------
		        $(document).ready(function() {
            // Add smooth scroll behavior
            $('a[href^="#"]').on('click', function(e) {
                var href = this.getAttribute('href');
                if (href === '#') return;
                e.preventDefault();
                var target = $(href);
                if (target.length) {
                    $('html, body').animate({
                        scrollTop: target.offset().top - 20
                    }, 600);
                }
            });

            // Form submission handling
            $('form').on('submit', function(e) {
                e.preventDefault();
                // Add any form handling logic here
            });
        });
		// -------------------
        $(document).ready(function() {
            // Load user data from localStorage
            const userData = localStorage.getItem('userData');
            if (userData) {
                const user = JSON.parse(userData);
                
                // Update user information
                if (user.firstName && user.lastName) {
                    const fullName = user.firstName + ' ' + user.lastName;
                    $('#userName').text(fullName);
                    $('#userAvatar').text(fullName.charAt(0).toUpperCase());
                }
                
                if (user.email) {
                    $('#userEmail').text(user.email);
                }
                
                if (user.phone) {
                    $('#userPhone').text(user.phone);
                }
            }

            // Home button click handler
            $('#homeBtn').on('click', function(e) {
                e.preventDefault();
                // In a real application, this would navigate to the restaurants/home page
                // For now, we'll show a message and redirect to a placeholder
                alert('Restaurants page coming soon! For now, you can make a reservation.');
                window.location.href = 'complete-reversition.html';
            });

            // Add smooth scroll behavior
            $('a[href^="#"]').on('click', function(e) {
                var href = this.getAttribute('href');
                if (href === '#') return;
                e.preventDefault();
                var target = $(href);
                if (target.length) {
                    $('html, body').animate({
                        scrollTop: target.offset().top - 20
                    }, 600);
                }
            });

            // Add hover effects to feature cards
            $('.feature-card').on('mouseenter', function() {
                $(this).find('.feature-icon').css('transform', 'scale(1.1)');
            }).on('mouseleave', function() {
                $(this).find('.feature-icon').css('transform', 'scale(1)');
            });
        });
// ----------------------------
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('toggleIcon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }

        $(document).ready(function() {
            // Form submission handling
            $('form').on('submit', function(e) {
                e.preventDefault();
                
                // Add loading state to button
                $('.login-btn').html('<i class="fas fa-spinner fa-spin"></i> Signing In...').prop('disabled', true);
                
                // Simulate API call
                setTimeout(function() {
                    $('.login-btn').html('<i class="fas fa-check"></i> Success!').css('background', 'var(--success-color)');
                    
                    // Show success message
                    setTimeout(function() {
                        window.location.href = 'reservation-details.html';
                    }, 1500);
                }, 2000);
            });

            // Add smooth scroll behavior
            $('a[href^="#"]').on('click', function(e) {
                var href = this.getAttribute('href');
                if (href === '#') return;
                e.preventDefault();
                var target = $(href);
                if (target.length) {
                    $('html, body').animate({
                        scrollTop: target.offset().top - 20
                    }, 600);
                }
            });
        });
// -----------------------------
                function switchTab(tabName) {
                    // Hide all tab contents
                    $('.tab-content').removeClass('active');
                    
                    // Remove active class from all tab buttons
                    $('.tab-btn').removeClass('active');
                    
                    // Show selected tab content
                    $('#' + tabName + '-tab').addClass('active');
                    
                    // Add active class to clicked tab button
                    event.target.closest('.tab-btn').classList.add('active');
                }

                function verifyPhone() {
                    alert('Phone verification feature coming soon! You will be redirected to the verification page.');
                    window.location.href = 'Verify.html';
                }
            
                function addAddress() {
                    alert('Address management feature coming soon!');
                }

                function saveAccountDetails() {
                    // Show loading state
                    const btn = event.target;
                    const originalText = btn.innerHTML;
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
                    btn.disabled = true;
                    
                    // Simulate save operation
                    setTimeout(function() {
                        btn.innerHTML = '<i class="fas fa-check"></i> Saved!';
                        btn.style.background = 'var(--success-color)';
                        
                        // Reset button after 2 seconds
                        setTimeout(function() {
                            btn.innerHTML = originalText;
                            btn.style.background = '';
                            btn.disabled = false;
                        }, 2000);
                    }, 1500);
                }

                function saveDiningPreferences() {
                    saveAccountDetails(); // Reuse the same save function
                }

                function saveCommunicationPreferences() {
                    saveAccountDetails(); // Reuse the same save function
                }

                function openPicturePopup() {
                    document.getElementById('picturePopup').style.display = 'flex';
                }

                function closePicturePopup() {
                    document.getElementById('picturePopup').style.display = 'none';
                }

                function selectPicture() {
                    document.getElementById('fileInput').click();
                }

                function handleFileSelect(event) {
                    const file = event.target.files[0];
                    if (file && file.type.startsWith('image/')) {
                        const reader = new FileReader();
                        reader.onload = function(e) {
                            document.getElementById('profilePicture').src = e.target.result;
                            // Save to localStorage
                            localStorage.setItem('profilePicture', e.target.result);
                            closePicturePopup();
                        };
                        reader.readAsDataURL(file);
                    }
                }

                function removePicture() {
                    document.getElementById('profilePicture').src = 'https://picsum.photos/seed/default-avatar/120/120.jpg';
                    localStorage.removeItem('profilePicture');
                    closePicturePopup();
                }

                function bookRestaurant(restaurantId) {
                    // Simulate booking functionality
                    const restaurantNames = {
                        'sabaya': 'Sabaya by the Nile',
                        'saigon': 'Saigon Restaurant & Lounge',
                        'koshary': 'Koshary El Tahrir'
                    };
                    
                    const restaurantName = restaurantNames[restaurantId] || 'Restaurant';
                    
                    // Show booking confirmation
                    if (confirm(`Would you like to make a reservation at ${restaurantName}?`)) {
                        alert(`Redirecting to booking page for ${restaurantName}...`);
                        // In a real application, this would redirect to a booking page
                        // window.location.href = 'booking.html?restaurant=' + restaurantId;
                    }
                }

                function viewRestaurant(restaurantId) {
                    // Simulate viewing restaurant details
                    const restaurantInfo = {
                        'sabaya': {
                            name: 'Sabaya by the Nile',
                            cuisine: 'Egyptian',
                            price: '$$$',
                            rating: 4.5,
                            description: 'Experience authentic Egyptian cuisine with a modern twist at this elegant restaurant overlooking the Nile.'
                        },
                        'saigon': {
                            name: 'Saigon Restaurant & Lounge',
                            cuisine: 'Vietnamese',
                            price: '$$$',
                            rating: 4.0,
                            description: 'Authentic Vietnamese cuisine in a sophisticated lounge setting. Perfect for special occasions.'
                        },
                        'koshary': {
                            name: 'Koshary El Tahrir',
                            cuisine: 'Egyptian Street Food',
                            price: '$',
                            rating: 5.0,
                            description: 'Traditional Egyptian koshary served with love. A taste of authentic Cairo street food culture.'
                        }
                    };
                    
                    const info = restaurantInfo[restaurantId];
                    if (info) {
                        alert(`Restaurant Details:\n\nName: ${info.name}\nCuisine: ${info.cuisine}\nPrice Range: ${info.price}\nRating: ${info.rating}/5\n\n${info.description}\n\nClick OK to see more details.`);
                        // In a real application, this would redirect to a restaurant details page
                        // window.location.href = 'restaurant-details.html?id=' + restaurantId;
                    }
                }

                $(document).ready(function() {
                    // Load user data from localStorage
                    const userData = localStorage.getItem('userData');
                    if (userData) {
                        const user = JSON.parse(userData);
                        
                        // Update form fields with user data
                        if (user.firstName) $('#firstName').val(user.firstName);
                        if (user.lastName) $('#lastName').val(user.lastName);
                        if (user.email) $('#email').val(user.email);
                        if (user.phone) $('#phone').val(user.phone);
                        
                        // Update profile header info
                        if (user.firstName && user.lastName) {
                            const fullName = user.firstName + ' ' + user.lastName;
                            $('#profileName').text(fullName);
                        }
                        if (user.email) {
                            $('#profileEmail').text(user.email);
                        }
                        
                        // Load profile picture from localStorage
                        const savedPicture = localStorage.getItem('profilePicture');
                        if (savedPicture) {
                            $('#profilePicture').attr('src', savedPicture);
                        }
                    }

                    // Add smooth scroll behavior
                    $('a[href^="#"]').on('click', function(e) {
                        e.preventDefault();
                        var target = $(this.getAttribute('href'));
                        if (target.length) {
                            $('html, body').animate({
                                scrollTop: target.offset().top - 20
                            }, 600);
                        }
                    });
                });
// -------------------------------------------
      // Smooth scroll for navigation tabs
      document.addEventListener('DOMContentLoaded', function() {
        // Handle tab navigation with smooth scroll
        var navTabs = document.querySelectorAll('.restaurant-nav-tabs a');
        navTabs.forEach(function(tab) {
          tab.addEventListener('click', function(e) {
            e.preventDefault();
            var targetId = this.getAttribute('href');
            if (targetId && targetId !== '#') {
              var targetElement = document.querySelector(targetId);
              if (targetElement) {
                var offset = 100; // Account for sticky header
                var elementPosition = targetElement.offsetTop - offset;
                window.scrollTo({
                  top: elementPosition,
                  behavior: 'smooth'
                });
                // Update active tab
                navTabs.forEach(function(t) { t.parentElement.classList.remove('active'); });
                this.parentElement.classList.add('active');
              }
            }
          });
        });

        // Update active tab on scroll
        var sections = document.querySelectorAll('.restaurant-section');
        var navTabsList = document.querySelectorAll('.restaurant-nav-tabs li');
        
        function updateActiveTab() {
          var scrollPosition = window.scrollY + 150;
          
          sections.forEach(function(section, index) {
            var sectionTop = section.offsetTop;
            var sectionBottom = sectionTop + section.offsetHeight;
            var sectionId = section.getAttribute('id');
            
            if (scrollPosition >= sectionTop && scrollPosition < sectionBottom) {
              navTabsList.forEach(function(tab) { tab.classList.remove('active'); });
              var correspondingTab = document.querySelector('.restaurant-nav-tabs a[href="#' + sectionId + '"]');
              if (correspondingTab) {
                correspondingTab.parentElement.classList.add('active');
              }
            }
          });
        }

        window.addEventListener('scroll', updateActiveTab);

        // Handle time slot clicks
        var timeSlots = document.querySelectorAll('.time-slot-btn');
        timeSlots.forEach(function(btn) {
          btn.addEventListener('click', function() {
            timeSlots.forEach(function(b) { b.classList.remove('active'); });
            this.classList.add('active');
            // Update the time select
            var timeText = this.textContent.trim();
            var timeSelect = document.querySelector('.reservation-time');
            if (timeSelect) {
              for (var i = 0; i < timeSelect.options.length; i++) {
                if (timeSelect.options[i].text === timeText) {
                  timeSelect.selectedIndex = i;
                  break;
                }
              }
            }
          });
        });

        // Handle FAQ toggle functionality
        var faqQuestions = document.querySelectorAll('.faq-question');
        faqQuestions.forEach(function(question) {
          question.addEventListener('click', function() {
            var faqItem = this.parentElement;
            var isActive = faqItem.classList.contains('active');
            
            // Close all FAQ items
            faqQuestions.forEach(function(q) {
              q.parentElement.classList.remove('active');
            });
            
            // Open clicked item if it wasn't active
            if (!isActive) {
              faqItem.classList.add('active');
            }
          });
        });

        // Hero Mosaic gallery logic (6 images, rotating featured)
        var mosaic = document.getElementById('heroMosaic');
        var cards = mosaic ? mosaic.querySelectorAll('.hero-card') : [];
        var viewAllBtn = document.getElementById('viewAllPhotosBtn');
        var autoplayTimer = null;
        var intervalMs = 3000;

        function getCurrentIndex() {
          var idx = 0;
          cards.forEach(function(el, i){ if (el.classList.contains('featured')) idx = i; });
          return idx;
        }

        function setFeatured(index) {
          cards.forEach(function(el){ el.classList.remove('featured'); });
          if (cards[index]) { cards[index].classList.add('featured'); }
        }

        function startAutoplay() {
          stopAutoplay();
          autoplayTimer = setInterval(function(){
            var i = getCurrentIndex();
            var next = (i + 1) % cards.length;
            setFeatured(next);
          }, intervalMs);
        }

        function stopAutoplay() {
          if (autoplayTimer) { clearInterval(autoplayTimer); autoplayTimer = null; }
        }

        if (cards.length) {
          // Ensure exactly one featured at start
          setFeatured(getCurrentIndex());

          // Hover to feature and pause autoplay
          cards.forEach(function(card, i){
            card.addEventListener('mouseenter', function(){
              stopAutoplay();
              setFeatured(i);
            });
            card.addEventListener('mouseleave', function(){
              startAutoplay();
            });
            // Click opens lightbox on this image
            card.addEventListener('click', function(e){
              // let swipebox handle
            });
          });

          // Pause autoplay if user hovers mosaic container
          mosaic.addEventListener('mouseenter', stopAutoplay);
          mosaic.addEventListener('mouseleave', startAutoplay);

          // View all => open from current featured
          if (viewAllBtn) {
            viewAllBtn.addEventListener('click', function(e){
              e.preventDefault();
              var idx = getCurrentIndex();
              if (cards[idx]) {
                var evt = new MouseEvent('click', { bubbles:true, cancelable:true, view:window });
                cards[idx].dispatchEvent(evt);
              }
            });
          }

          startAutoplay();
        }

        // ===== Custom Lightbox (Popup Carousel) =====
        var lightbox = document.getElementById('imageLightbox');
        var lbTrack = document.getElementById('lbTrack');
        var btnPrev = document.querySelector('.lb-prev');
        var btnNext = document.querySelector('.lb-next');
        var btnCloseEls = document.querySelectorAll('[data-lb-close]');
        var galleryAnchors = document.querySelectorAll('#heroMosaic a, .hidden-gallery a');
        var slides = [];
        var current = 0;

        function buildSlides() {
          slides = [];
          lbTrack.innerHTML = '';
          galleryAnchors.forEach(function(a, i){
            var src = a.getAttribute('href');
            var slide = document.createElement('div');
            slide.className = 'lb-slide' + (i === 0 ? ' active' : '');
            var img = document.createElement('img');
            img.src = src;
            img.alt = 'Photo ' + (i+1);
            slide.appendChild(img);
            lbTrack.appendChild(slide);
            slides.push(slide);
          });
        }

        function openLightbox(index){
          if (!galleryAnchors.length) return;
          if (!slides.length) buildSlides();
          current = Math.max(0, Math.min(index || 0, slides.length-1));
          slides.forEach(function(s){ s.classList.remove('active'); });
          slides[current].classList.add('active');
          lightbox.setAttribute('aria-hidden','false');
          document.body.style.overflow = 'hidden';
        }

        function closeLightbox(){
          lightbox.setAttribute('aria-hidden','true');
          document.body.style.overflow = '';
        }

        function show(delta){
          if (!slides.length) return;
          slides[current].classList.remove('active');
          current = (current + delta + slides.length) % slides.length;
          slides[current].classList.add('active');
        }

        if (lightbox && lbTrack) {
          // Open from hero cards
          var heroCards = document.querySelectorAll('#heroMosaic .hero-card');
          heroCards.forEach(function(card){
            card.addEventListener('click', function(e){
              e.preventDefault();
              var href = this.getAttribute('href');
              var idx = 0;
              galleryAnchors.forEach(function(a,i){ if (a.getAttribute('href') === href) idx = i; });
              openLightbox(idx);
            });
          });

          // Open from View All
          if (viewAllBtn) {
            viewAllBtn.addEventListener('click', function(e){
              e.preventDefault();
              openLightbox(getCurrentIndex());
            });
          }

          // Controls
          if (btnPrev) btnPrev.addEventListener('click', function(){ show(-1); });
          if (btnNext) btnNext.addEventListener('click', function(){ show(1); });
          btnCloseEls.forEach(function(btn){ btn.addEventListener('click', closeLightbox); });
          lightbox.addEventListener('click', function(e){
            if (e.target === lightbox || e.target.classList.contains('lb-backdrop')) closeLightbox();
          });
          document.addEventListener('keydown', function(e){
            if (lightbox.getAttribute('aria-hidden') === 'false') {
              if (e.key === 'Escape') closeLightbox();
              if (e.key === 'ArrowLeft') show(-1);
              if (e.key === 'ArrowRight') show(1);
            }
          });
        }
      });
      
      // Swipebox disabled: using custom lightbox only
// ------------------------------
    
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('toggleIcon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }

        function toggleConfirmPassword() {
            const confirmPasswordInput = document.getElementById('confirmPassword');
            const toggleConfirmIcon = document.getElementById('toggleConfirmIcon');
            
            if (confirmPasswordInput.type === 'password') {
                confirmPasswordInput.type = 'text';
                toggleConfirmIcon.classList.remove('fa-eye');
                toggleConfirmIcon.classList.add('fa-eye-slash');
            } else {
                confirmPasswordInput.type = 'password';
                toggleConfirmIcon.classList.remove('fa-eye-slash');
                toggleConfirmIcon.classList.add('fa-eye');
            }
        }

        $(document).ready(function() {
            // Form submission handling
            $('#signupForm').on('submit', function(e) {
                e.preventDefault();
                
                const firstName = $('#firstName').val();
                const lastName = $('#lastName').val();
                const email = $('#email').val();
                const phone = $('#phone').val();
                const password = $('#password').val();
                const confirmPassword = $('#confirmPassword').val();
                const terms = $('#terms').is(':checked');
                
                // Hide previous messages
                $('#successMessage').hide();
                $('#errorMessage').hide();
                
                // Validation
                if (!firstName || !lastName || !email || !phone || !password || !confirmPassword) {
                    $('#errorMessage').html('<i class="fas fa-times-circle"></i><p>Please fill in all required fields.</p>').show();
                    return;
                }
                
                if (password !== confirmPassword) {
                    $('#errorMessage').html('<i class="fas fa-times-circle"></i><p>Passwords do not match.</p>').show();
                    return;
                }
                
                if (!terms) {
                    $('#errorMessage').html('<i class="fas fa-times-circle"></i><p>Please accept the terms and conditions.</p>').show();
                    return;
                }
                
                // Add loading state to button
                $('.signup-btn').html('<i class="fas fa-spinner fa-spin"></i> Creating Account...').prop('disabled', true);
                
                // Simulate API call
                setTimeout(function() {
                    $('#successMessage').show();
                    $('.signup-btn').html('<i class="fas fa-check"></i> Account Created!').css('background', 'var(--success-color)');
                    
                    // Store user data (in real app, this would be sent to backend)
                    const userData = {
                        firstName: firstName,
                        lastName: lastName,
                        email: email,
                        phone: phone
                    };
                    localStorage.setItem('userData', JSON.stringify(userData));
                    
                    // Redirect to done page
                    setTimeout(function() {
                        window.location.href = 'done.html';
                    }, 2000);
                }, 2000);
            });

            // Add smooth scroll behavior
            $('a[href^="#"]').on('click', function(e) {
                var href = this.getAttribute('href');
                if (href === '#') return;
                e.preventDefault();
                var target = $(href);
                if (target.length) {
                    $('html, body').animate({
                        scrollTop: target.offset().top - 20
                    }, 600);
                }
            });
        });
// ----------------------------------------
        let countdown = 30;
        let timerInterval;
        const correctCode = "123456"; // This would come from your backend

        // Initialize code inputs
        document.addEventListener('DOMContentLoaded', function() {
            const codeInputs = document.querySelectorAll('.code-input');
            
            codeInputs.forEach((input, index) => {
                input.addEventListener('input', function(e) {
                    // Only allow numbers
                    this.value = this.value.replace(/[^0-9]/g, '');
                    
                    if (this.value.length === 1) {
                        this.classList.add('filled');
                        // Move to next input
                        if (index < codeInputs.length - 1) {
                            codeInputs[index + 1].focus();
                        }
                    } else {
                        this.classList.remove('filled');
                    }
                    
                    checkAllInputs();
                });

                input.addEventListener('keydown', function(e) {
                    // Handle backspace
                    if (e.key === 'Backspace' && this.value === '') {
                        if (index > 0) {
                            codeInputs[index - 1].focus();
                        }
                    }
                });

                input.addEventListener('paste', function(e) {
                    e.preventDefault();
                    const pastedData = e.clipboardData.getData('text').replace(/[^0-9]/g, '').slice(0, 6);
                    
                    for (let i = 0; i < pastedData.length && i < codeInputs.length; i++) {
                        codeInputs[i].value = pastedData[i];
                        codeInputs[i].classList.add('filled');
                    }
                    
                    if (pastedData.length > 0 && pastedData.length < codeInputs.length) {
                        codeInputs[pastedData.length].focus();
                    }
                    
                    checkAllInputs();
                });
            });

            // Start countdown timer
            startTimer();
        });

        function checkAllInputs() {
            const codeInputs = document.querySelectorAll('.code-input');
            const verifyBtn = document.getElementById('verifyBtn');
            let allFilled = true;
            
            codeInputs.forEach(input => {
                if (input.value === '') {
                    allFilled = false;
                }
            });
            
            verifyBtn.disabled = !allFilled;
        }

        function verifyCode() {
            const codeInputs = document.querySelectorAll('.code-input');
            const enteredCode = Array.from(codeInputs).map(input => input.value).join('');
            const successMessage = document.getElementById('successMessage');
            const errorMessage = document.getElementById('errorMessage');
            const verifyBtn = document.getElementById('verifyBtn');
            
            // Hide previous messages
            successMessage.style.display = 'none';
            errorMessage.style.display = 'none';
            
            if (enteredCode === correctCode) {
                // Show loading state
                verifyBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Verifying...';
                verifyBtn.disabled = true;
                
                // Simulate API call
                setTimeout(function() {
                    // Show success popup instead of inline message
                    showSuccessPopup();
                    verifyBtn.innerHTML = '<i class="fas fa-check"></i> Verified!';
                    verifyBtn.style.background = 'var(--success-color)';
                }, 1500);
            } else {
                errorMessage.style.display = 'block';
                
                // Clear inputs
                codeInputs.forEach(input => {
                    input.value = '';
                    input.classList.remove('filled');
                });
                
                codeInputs[0].focus();
                verifyBtn.disabled = true;
                
                // Hide error message after 3 seconds
                setTimeout(function() {
                    errorMessage.style.display = 'none';
                }, 3000);
            }
        }

        function startTimer() {
            const timerElement = document.getElementById('timer');
            const resendLink = document.getElementById('resendLink');
            
            timerInterval = setInterval(function() {
                countdown--;
                if (timerElement) {
                    timerElement.textContent = countdown;
                }
                
                if (countdown <= 0) {
                    clearInterval(timerInterval);
                    resendLink.disabled = false;
                    resendLink.style.textDecoration = 'underline';
                    document.querySelector('.resend-timer').style.display = 'none';
                }
            }, 1000);
        }

        function resendCode(event) {
            event.preventDefault();
            
            if (countdown > 0) {
                return;
            }
            
            const resendLink = document.getElementById('resendLink');
            const timerElement = document.getElementById('timer');
            const resendTimer = document.querySelector('.resend-timer');
            
            // Reset timer
            countdown = 30;
            timerElement.textContent = countdown;
            resendLink.disabled = true;
            resendLink.style.textDecoration = 'none';
            resendTimer.style.display = 'block';
            
            // Show success message
            const successMessage = document.getElementById('successMessage');
            successMessage.innerHTML = '<i class="fas fa-envelope"></i><p>Code sent successfully!</p>';
            successMessage.style.display = 'block';
            
            // Hide message after 3 seconds
            setTimeout(function() {
                successMessage.style.display = 'none';
                successMessage.innerHTML = '<i class="fas fa-check-circle"></i><p>Verification successful! Redirecting...</p>';
            }, 3000);
            
            // Restart timer
            startTimer();
        }

        function showSuccessPopup() {
            const popup = document.getElementById('successPopup');
            popup.style.display = 'flex';
        }

        function closePopup() {
            const popup = document.getElementById('successPopup');
            popup.style.display = 'none';
            // Redirect to complete-reversition page
            window.location.href = 'complete-reversition.html';
        }

        $(document).ready(function() {
            // Add smooth scroll behavior
            $('a[href^="#"]').on('click', function(e) {
                var href = this.getAttribute('href');
                if (href === '#') return;
                e.preventDefault();
                var target = $(href);
                if (target.length) {
                    $('html, body').animate({
                        scrollTop: target.offset().top - 20
                    }, 600);
                }
            });
        });
