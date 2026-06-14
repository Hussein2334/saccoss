<!-- Footer Content -->
<script>
// Mobile bottom navigation active state
const mobileNavItems = document.querySelectorAll('.mobile-bottom-nav a');
mobileNavItems.forEach(item => {
    item.addEventListener('click', function() {
        mobileNavItems.forEach(nav => {
            nav.classList.remove('text-primary');
            nav.classList.add('text-on-surface-variant');
            const icon = nav.querySelector('.material-symbols-outlined');
            if (icon) icon.style.fontVariationSettings = "'FILL' 0";
        });
        this.classList.add('text-primary');
        this.classList.remove('text-on-surface-variant');
        const icon = this.querySelector('.material-symbols-outlined');
        if (icon) icon.style.fontVariationSettings = "'FILL' 1";
    });
});

// Close sidebar on mobile when clicking outside
document.addEventListener('click', function(event) {
    const sidebar = document.getElementById('side-nav');
    const isMobile = window.innerWidth < 1024;
    if (isMobile && sidebar && !sidebar.contains(event.target) && !event.target.closest('.mobile-menu-btn')) {
        // Add logic for mobile sidebar if needed
    }
});

// Function to show notifications
function showNotification(message, type = 'info') {
    Swal.fire({
        title: type === 'success' ? 'Success!' : type === 'error' ? 'Error!' : 'Notification',
        text: message,
        icon: type,
        confirmButtonColor: '#2c694e',
        timer: 3000,
        showConfirmButton: false
    });
}

// Function to confirm action
function confirmAction(message, callback) {
    Swal.fire({
        title: 'Are you sure?',
        text: message,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#2c694e',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Yes, proceed!'
    }).then((result) => {
        if (result.isConfirmed && callback) {
            callback();
        }
    });
}

// Auto-hide alerts after 5 seconds
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert-message');
    alerts.forEach(alert => {
        alert.style.display = 'none';
    });
}, 5000);
</script>
</body>
</html>