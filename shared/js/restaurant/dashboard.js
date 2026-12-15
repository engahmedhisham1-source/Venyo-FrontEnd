/**
 * Venyo Restaurant Dashboard
 * Handles analytics fetching, chart rendering, and profile progress
 */

$(document).ready(function () {
    // Ensure user is authenticated
    REST_AUTH.checkAccess();

    // Initialize dashboard
    loadDashboardData();
    initSidebarToggle();

    /**
     * Load dashboard statistics and render charts
     */
    function loadDashboardData() {
        VENYO_API.get('/restaurant/statistics/summary', null, true)
            .done(function (response) {
                if (response.success) {
                    renderStats(response.data.overview);
                    renderOpenBookingsCount(response.data.open_bookings_count);
                    renderTrendChart(response.data.daily_trends);
                    renderStatusChart(response.data.status_distribution);
                    renderVisitChart(response.data.visit_trends || []);
                    renderRecentReservations(response.data.recent_reservations || []);
                    renderRecentReviews(response.data.recent_reviews || []);
                }
            })
            .fail(function () {
                VENYO_UI.showToast('Failed to load dashboard data', 'danger');
            });
    }

    /**
     * Render stats cards
     */
    function renderStats(overview) {
        $('#stat-total-reservations').text(overview.total_reservations || 0);
        $('#stat-today-reservations').text(overview.today_reservations || 0);
        $('#stat-today-guests').text(overview.today_guests || 0);
        const rating = parseFloat(overview.avg_rating);
        $('#stat-rating').text(!isNaN(rating) && rating > 0 ? rating.toFixed(1) : '--');
    }

    function renderOpenBookingsCount(count) {
        const openBookings = Number(count) || 0;
        $('#stat-open-bookings').text(openBookings);
        $('#open-bookings-card').toggleClass('has-open-bookings', openBookings > 0);
    }

    /**
     * Render 30-day trend chart
     */
    function renderTrendChart(trends) {
        const ctx = document.getElementById('trendChart').getContext('2d');
        
        const labels = trends.map(t => {
            const date = new Date(t.date);
            return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
        });
        const data = trends.map(t => t.count);

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Guests',
                    data: data,
                    borderColor: '#5f2265',
                    backgroundColor: 'rgba(95, 34, 101, 0.1)',
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: '#5f2265',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { stepSize: 1 }
                    }
                }
            }
        });
    }

    /**
     * Render 30-day profile visits trend chart
     */
    function renderVisitChart(visits) {
        const ctx = document.getElementById('visitChart').getContext('2d');
        
        const labels = visits.map(v => {
            const date = new Date(v.date);
            return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
        });
        const data = visits.map(v => v.count);

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Profile Visits',
                    data: data,
                    borderColor: '#f5af19', // Venyo Gold
                    backgroundColor: 'rgba(245, 175, 25, 0.1)',
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: '#f5af19',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { stepSize: 1 }
                    }
                }
            }
        });
    }

    /**
     * Render status distribution doughnut chart
     */
    function renderStatusChart(distribution) {
        const ctx = document.getElementById('statusChart').getContext('2d');
        
        const statusColors = {
            pending: '#ffc107',
            accepted: '#28a745',
            completed: '#5f2265',
            canceled: '#dc3545',
            rejected: '#6c757d',
            no_show: '#c96a00'
        };

        const labels = Object.keys(distribution);
        const data = Object.values(distribution);
        const colors = labels.map(l => statusColors[l] || '#999');

        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: labels.map(l => { const t = l.replace('_', ' '); return t.charAt(0).toUpperCase() + t.slice(1); }),
                datasets: [{
                    data: data,
                    backgroundColor: colors,
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { padding: 15 }
                    }
                },
                cutout: '65%'
            }
        });
    }

    /**
     * Render recent reservations widget
     */
    function renderRecentReservations(reservations) {
        const $container = $('#recent-reservations');
        $container.empty();

        if (!reservations.length) {
            $container.html('<div class="empty-state"><i class="fa fa-calendar-o"></i><p>No recent reservations</p></div>');
            return;
        }

        reservations.slice(0, 5).forEach(res => {
            const initials = res.user?.name ? res.user.name.split(' ').map(n => n[0]).join('').toUpperCase() : '?';
            const date = new Date(res.reservation_date).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
            
            $container.append(`
                <div class="reservation-item">
                    <div class="reservation-avatar">${initials}</div>
                    <div class="reservation-info">
                        <div class="name">${res.user?.name || 'Guest'}</div>
                        <div class="details">${date} at ${res.reservation_time} • ${res.guests_count} guests</div>
                    </div>
                    <span class="reservation-status ${res.status}">${res.status}</span>
                </div>
            `);
        });
    }

    /**
     * Render recent reviews widget
     */
    function renderRecentReviews(reviews) {
        const $container = $('#recent-reviews');
        $container.empty();

        if (!reviews.length) {
            $container.html('<div class="empty-state"><i class="fa fa-star-o"></i><p>No reviews yet</p></div>');
            return;
        }

        reviews.slice(0, 5).forEach(rev => {
            const stars = '★'.repeat(rev.rating) + '☆'.repeat(5 - rev.rating);
            
            $container.append(`
                <div class="review-item">
                    <div class="review-header">
                        <span class="review-user">${rev.user?.name || 'Guest'}</span>
                        <span class="review-stars">${stars}</span>
                    </div>
                    <p class="review-text">${rev.comment || 'No comment'}</p>
                </div>
            `);
        });
    }





    /**
     * Initialize sidebar toggle for mobile
     */
    function initSidebarToggle() {
        $('#sidebar-toggle').on('click', function () {
            $('#sidebar').toggleClass('open');
        });

        // Close sidebar when clicking outside on mobile
        $(document).on('click', function (e) {
            if ($(window).width() <= 992) {
                if (!$(e.target).closest('#sidebar, #sidebar-toggle').length) {
                    $('#sidebar').removeClass('open');
                }
            }
        });
    }
});
