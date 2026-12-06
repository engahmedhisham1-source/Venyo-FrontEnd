/**
 * Contact Form Handler
 */
const VENYO_CONTACT = {
    init: function() {
        this.bindEvents();
    },

    bindEvents: function() {
        const _this = this;
        $('#contactForm').on('submit', function(e) {
            e.preventDefault();
            _this.handleSubmit();
        });
    },

    handleSubmit: function() {
        const $btn = $('#contactSubmit');
        const originalText = $btn.find('span').text();
        
        // Prepare data
        const formData = {
            name: $('#contactName').val(),
            email: $('#contactEmail').val(),
            phone: $('#contactPhone').val(),
            message: $('#contactMessage').val()
        };

        // Basic validation
        if (!formData.name || !formData.email || !formData.message) {
            VENYO_UI.showToast('Please fill in all required fields.', 'error');
            return;
        }

        // Disable button and show loading
        $btn.prop('disabled', true).find('span').text('Sending...');

        // AJAX Submission
        VENYO_API.post('/customer/contact', formData)
            .done(response => {
                VENYO_UI.showToast(response.message || 'Message sent successfully!', 'success');
                $('#contactForm')[0].reset();
            })
            .fail(error => {
                console.error('Contact error:', error);
                let msg = 'Failed to send message. Please try again later.';
                if (error.responseJSON && error.responseJSON.message) {
                    msg = error.responseJSON.message;
                }
                VENYO_UI.showToast('We Facing Some Issue, Please Try Again Later', 'error');
            })
            .always(() => {
                $btn.prop('disabled', false).find('span').text(originalText);
            });
    }
};

$(document).ready(function() {
    VENYO_CONTACT.init();
});
