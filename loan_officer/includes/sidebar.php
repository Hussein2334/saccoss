<?php
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!-- SideNavBar (Desktop Only) -->
<aside class="hidden lg:flex fixed left-0 top-0 h-full w-[280px] bg-primary dark:bg-primary-container flex-col py-gutter overflow-y-auto transition-all duration-200 ease-in-out z-50" id="side-nav">
<!-- Brand Header -->
<div class="px-gutter mb-stack-lg">
<div class="flex items-center gap-3">
<div class="w-10 h-10 bg-on-primary rounded flex items-center justify-center">
<span class="material-symbols-outlined text-primary" style="font-variation-settings: 'FILL' 1;">account_balance</span>
</div>
<div>
<h1 class="font-headline-md text-headline-md font-bold text-on-primary">SACCOS MS</h1>
<p class="font-label-sm text-label-sm text-on-primary/60">Loan Officer Portal</p>
</div>
</div>
</div>

<!-- User Info Section -->
<div class="px-4 mb-6">
<div class="flex items-center gap-3 bg-on-primary-fixed-variant/20 rounded-xl p-3">
<img alt="Profile" class="w-10 h-10 rounded-full border-2 border-secondary-fixed" src="https://ui-avatars.com/api/?name=<?php echo urlencode($user_fullname); ?>&background=2c694e&color=fff"/>
<div class="flex-1">
<p class="font-label-md text-label-md text-on-primary"><?php echo htmlspecialchars($user_fullname); ?></p>
<p class="font-label-sm text-label-sm text-on-primary/60"><?php echo $user_role_display; ?></p>
</div>
</div>
</div>

<!-- Primary Navigation -->
<nav class="flex-1 space-y-1 px-2">
<a class="flex items-center gap-3 px-4 py-3 <?php echo $current_page == 'dashboard.php' ? 'text-secondary-fixed bg-on-primary-fixed-variant' : 'text-on-primary/70 hover:text-on-primary hover:bg-on-primary-fixed-variant/50'; ?> rounded-lg mx-2 transition-colors duration-200" href="dashboard.php">
<span class="material-symbols-outlined" <?php echo $current_page == 'dashboard.php' ? 'style="font-variation-settings: \'FILL\' 1;"' : ''; ?>>dashboard</span>
<span class="font-label-md text-label-md">Dashboard</span>
</a>
<a class="flex items-center gap-3 px-4 py-3 <?php echo $current_page == 'applications.php' ? 'text-secondary-fixed bg-on-primary-fixed-variant' : 'text-on-primary/70 hover:text-on-primary hover:bg-on-primary-fixed-variant/50'; ?> rounded-lg mx-2 transition-colors duration-200" href="applications.php">
<span class="material-symbols-outlined" <?php echo $current_page == 'applications.php' ? 'style="font-variation-settings: \'FILL\' 1;"' : ''; ?>>assignment</span>
<span class="font-label-md text-label-md">Loan Applications</span>
<?php
// Get pending applications count
try {
    if (isset($conn)) {
        $count_stmt = $conn->prepare("SELECT COUNT(*) FROM loans WHERE status = 'pending' OR status = 'under_review'");
        $count_stmt->execute();
        $pending_count = $count_stmt->fetchColumn();
        if ($pending_count > 0):
?>
<span class="ml-auto bg-status-overdue text-white text-xs rounded-full px-2 py-0.5"><?php echo $pending_count; ?></span>
<?php 
        endif;
    }
} catch (Exception $e) {}
?>
</a>
<a class="flex items-center gap-3 px-4 py-3 <?php echo $current_page == 'active_loans.php' ? 'text-secondary-fixed bg-on-primary-fixed-variant' : 'text-on-primary/70 hover:text-on-primary hover:bg-on-primary-fixed-variant/50'; ?> rounded-lg mx-2 transition-colors duration-200" href="active_loans.php">
<span class="material-symbols-outlined" <?php echo $current_page == 'active_loans.php' ? 'style="font-variation-settings: \'FILL\' 1;"' : ''; ?>>payments</span>
<span class="font-label-md text-label-md">Active Loans</span>
</a>
<a class="flex items-center gap-3 px-4 py-3 <?php echo $current_page == 'members.php' ? 'text-secondary-fixed bg-on-primary-fixed-variant' : 'text-on-primary/70 hover:text-on-primary hover:bg-on-primary-fixed-variant/50'; ?> rounded-lg mx-2 transition-colors duration-200" href="members.php">
<span class="material-symbols-outlined">group</span>
<span class="font-label-md text-label-md">Members</span>
</a>
<a class="flex items-center gap-3 px-4 py-3 <?php echo $current_page == 'reports.php' ? 'text-secondary-fixed bg-on-primary-fixed-variant' : 'text-on-primary/70 hover:text-on-primary hover:bg-on-primary-fixed-variant/50'; ?> rounded-lg mx-2 transition-colors duration-200" href="reports.php">
<span class="material-symbols-outlined">description</span>
<span class="font-label-md text-label-md">Reports</span>
</a>
</nav>

<!-- CTA & Footer -->
<div class="mt-auto px-4 space-y-4">
<button class="w-full bg-secondary-container text-on-secondary-container py-3 rounded-xl font-label-md flex items-center justify-center gap-2 hover:opacity-90 transition-opacity" onclick="window.location.href='new_application.php'">
<span class="material-symbols-outlined">add_circle</span>
New Application
</button>
<div class="pt-4 border-t border-on-primary/10">
<a class="flex items-center gap-3 px-4 py-2 text-on-primary/70 hover:text-on-primary transition-colors" href="settings.php">
<span class="material-symbols-outlined">settings</span>
<span class="font-label-sm text-label-sm">Settings</span>
</a>
<a class="flex items-center gap-3 px-4 py-2 text-on-primary/70 hover:text-on-primary transition-colors" href="#" onclick="showNotification('Support: Contact IT department', 'info')">
<span class="material-symbols-outlined">help</span>
<span class="font-label-sm text-label-sm">Support</span>
</a>
<a class="flex items-center gap-3 px-4 py-2 text-on-primary/70 hover:text-status-overdue transition-colors" href="../logout.php">
<span class="material-symbols-outlined">logout</span>
<span class="font-label-sm text-label-sm">Logout</span>
</a>
</div>
</div>
</aside>

<!-- Mobile Bottom Navigation -->
<nav class="lg:hidden fixed bottom-0 left-0 right-0 bg-surface-container-highest border-t border-outline-variant flex items-center justify-around px-2 py-2 z-50 mobile-bottom-nav">
<a class="flex flex-col items-center gap-1 <?php echo $current_page == 'dashboard.php' ? 'text-primary' : 'text-on-surface-variant'; ?> py-1" href="dashboard.php">
<span class="material-symbols-outlined" <?php echo $current_page == 'dashboard.php' ? 'style="font-variation-settings: \'FILL\' 1;"' : ''; ?>>dashboard</span>
<span class="text-[10px] font-label-sm">Dash</span>
</a>
<a class="flex flex-col items-center gap-1 <?php echo $current_page == 'applications.php' ? 'text-primary' : 'text-on-surface-variant'; ?> py-1" href="applications.php">
<span class="material-symbols-outlined" <?php echo $current_page == 'applications.php' ? 'style="font-variation-settings: \'FILL\' 1;"' : ''; ?>>assignment</span>
<span class="text-[10px] font-label-sm">Apps</span>
</a>
<a class="flex flex-col items-center gap-1 <?php echo $current_page == 'active_loans.php' ? 'text-primary' : 'text-on-surface-variant'; ?> py-1" href="active_loans.php">
<span class="material-symbols-outlined" <?php echo $current_page == 'active_loans.php' ? 'style="font-variation-settings: \'FILL\' 1;"' : ''; ?>>payments</span>
<span class="text-[10px] font-label-sm">Loans</span>
</a>
<a class="flex flex-col items-center gap-1 <?php echo $current_page == 'members.php' ? 'text-primary' : 'text-on-surface-variant'; ?> py-1" href="members.php">
<span class="material-symbols-outlined">group</span>
<span class="text-[10px] font-label-sm">Members</span>
</a>
<div class="relative -top-6">
<button class="w-12 h-12 bg-secondary text-on-secondary rounded-full flex items-center justify-center shadow-lg" onclick="window.location.href='new_application.php'">
<span class="material-symbols-outlined">add</span>
</button>
</div>
<a class="flex flex-col items-center gap-1 <?php echo $current_page == 'reports.php' ? 'text-primary' : 'text-on-surface-variant'; ?> py-1" href="reports.php">
<span class="material-symbols-outlined">description</span>
<span class="text-[10px] font-label-sm">Reports</span>
</a>
<a class="flex flex-col items-center gap-1 <?php echo $current_page == 'settings.php' ? 'text-primary' : 'text-on-surface-variant'; ?> py-1" href="settings.php">
<span class="material-symbols-outlined">settings</span>
<span class="text-[10px] font-label-sm">Settings</span>
</a>
<a class="flex flex-col items-center gap-1 text-on-surface-variant py-1" href="../logout.php">
<span class="material-symbols-outlined">logout</span>
<span class="text-[10px] font-label-sm">Logout</span>
</a>
</nav>