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

// Global notification function
function showNotification(message, type = 'info') {
    Swal.fire({
        title: type === 'success' ? 'Success!' : type === 'error' ? 'Error!' : type === 'warning' ? 'Warning!' : 'Information',
        text: message,
        icon: type,
        confirmButtonColor: '#2c694e',
        timer: 3000,
        showConfirmButton: type !== 'info'
    });
}

// Confirm action function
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

// Format currency function
function formatCurrency(amount) {
    return new Intl.NumberFormat('en-TZ', { style: 'currency', currency: 'TZS', minimumFractionDigits: 0 }).format(amount);
}

// Format date function
function formatDate(dateString) {
    if (!dateString) return 'N/A';
    return new Date(dateString).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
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