<?php
require_once __DIR__ . '/config/config.php';

// Set current page
$active_page = 'home';
$page_title = 'SACCOS MS - Empowering Your Financial Future';

// Check if user is logged in
$is_logged_in = isset($_SESSION['user_id']);
$user_name = $_SESSION['user_name'] ?? '';
$user_role = $_SESSION['user_role'] ?? '';

// Handle language switching
if (isset($_GET['lang'])) {
    $lang = $_GET['lang'];
    if ($lang == 'sw') {
        $_SESSION['lang'] = 'sw';
        setcookie('lang', 'sw', time() + (86400 * 30), '/');
    } else {
        $_SESSION['lang'] = 'en';
        setcookie('lang', 'en', time() + (86400 * 30), '/');
    }
    // Redirect to remove lang parameter from URL
    header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
    exit();
}

$current_lang = $_SESSION['lang'] ?? $_COOKIE['lang'] ?? 'en';

// Translations
$translations = [
    'en' => [
        'site_title' => 'SACCOS MS - Empowering Your Financial Future',
        'hero_title' => 'Empowering Your Financial Future',
        'hero_subtitle' => 'Kukuza Mustakabali Wako wa kifedha',
        'hero_text' => 'Secure your savings, grow your shares, and access affordable loans with Tanzania\'s most trusted SACCOS. Together, we build wealth and strengthen our community.',
        'join_today' => 'Join Today',
        'learn_more' => 'Learn More',
        'active_members' => 'Active Members',
        'trusted_service' => 'Trusted Service',
        'total_assets' => 'Total Assets',
        'our_services' => 'Our Core Services',
        'services_desc' => 'Providing tailored financial solutions designed for sustainable growth and individual empowerment within our community.',
        'savings' => 'Savings (Akiba)',
        'savings_desc' => 'Flexible savings accounts with competitive interest rates to help you build a secure financial cushion for your future needs.',
        'shares' => 'Shares (Hisa)',
        'shares_desc' => 'Become a co-owner by investing in shares. Enjoy annual dividends and a voice in the strategic direction of our SACCOS.',
        'loans' => 'Loans (Mikopo)',
        'loans_desc' => 'Access quick, affordable, and transparent loan products for business growth, education, or personal development.',
        'why_choose_us' => 'Why Choose Us?',
        'why_choose_desc' => 'We are more than just a financial institution; we are a community-driven partner committed to your success through integrity and innovation.',
        'competitive_rates' => 'Competitive Interest Rates',
        'competitive_rates_desc' => 'We offer some of the most favorable rates in the Tanzanian market for both savings and credit.',
        'secure_transparent' => 'Secure & Transparent',
        'secure_transparent_desc' => 'Your data and assets are protected with military-grade security and full regulatory compliance.',
        'community_driven' => 'Community Driven',
        'community_driven_desc' => 'Owned and governed by members, ensuring every decision prioritizes the collective well-being.',
        'three_steps' => 'Three Steps to Growth',
        'step1_title' => 'Register',
        'step1_desc' => 'Simple online application or visit our branches with your ID.',
        'step2_title' => 'Save',
        'step2_desc' => 'Set up automated deposits or pay via mobile money to start saving.',
        'step3_title' => 'Grow',
        'step3_desc' => 'Access loans, earn dividends, and watch your financial future expand.',
        'get_started' => 'Get Started Now',
        'go_dashboard' => 'Go to Dashboard',
        'quick_links' => 'Quick Links',
        'member_dashboard' => 'Member Dashboard',
        'loan_application' => 'Loan Application',
        'dividend_reports' => 'Dividend Reports',
        'annual_meetings' => 'Annual Meetings',
        'contact_us' => 'Contact Us',
        'location' => 'Location',
        'privacy_policy' => 'Privacy Policy',
        'terms_service' => 'Terms of Service',
        'copyright' => 'All rights reserved.',
        'login' => 'Login',
        'register' => 'Register',
        'home' => 'Home',
        'about' => 'About',
        'services' => 'Services',
        'contact' => 'Contact',
        'welcome_back' => 'Welcome Back',
        'login_to_account' => 'Login to your member account',
        'username_email' => 'Username or Email',
        'password' => 'Password',
        'remember_me' => 'Remember me',
        'forgot_password' => 'Forgot password?',
        'no_account' => 'Don\'t have an account?',
        'register_here' => 'Register here',
        'become_member' => 'Become a Member',
        'join_community' => 'Join our thriving financial community',
        'first_name' => 'First Name',
        'last_name' => 'Last Name',
        'email_address' => 'Email Address',
        'phone_number' => 'Phone Number',
        'gender' => 'Gender',
        'male' => 'Male',
        'female' => 'Female',
        'national_id' => 'National ID',
        'username' => 'Username',
        'confirm_password' => 'Confirm Password',
        'reset_password' => 'Reset Password',
        'enter_email' => 'Enter your email to receive reset instructions',
        'send_reset_link' => 'Send Reset Link'
    ],
    'sw' => [
        'site_title' => 'SACCOS MS - Kuwezesha Mustakabali Wako wa Kifedha',
        'hero_title' => 'Kuwezesha Mustakabali Wako wa Kifedha',
        'hero_subtitle' => 'Empowering Your Financial Future',
        'hero_text' => 'Linda akiba yako, panua hisa zako, na pata mikopo nafuu kwa SACCOS inayoaminika zaidi Tanzania. Pamoja, tunaunda utajiri na kuimarisha jamii yetu.',
        'join_today' => 'Jiunge Sasa',
        'learn_more' => 'Jua Zaidi',
        'active_members' => 'Wanachama Wanaoendelea',
        'trusted_service' => 'Huduma Inayoaminika',
        'total_assets' => 'Jumla ya Mali',
        'our_services' => 'Huduma Zetu',
        'services_desc' => 'Kutoa suluhisho maalum za kifedha zilizoundwa kwa ukuaji endelevu na uwezeshaji wa mtu binafsi ndani ya jamii yetu.',
        'savings' => 'Akiba',
        'savings_desc' => 'Akaunti rahisi za akiba zenye viwango vya riba vya ushindani kukusaidia kujenga kinga salama ya kifedha kwa mahitaji yako ya baadaye.',
        'shares' => 'Hisa',
        'shares_desc' => 'Kuwa mmiliki mwenza kwa kuwekeza katika hisa. Furahia gawio la mwaka na sauti katika mwelekeo wa kimkakati wa SACCOS yetu.',
        'loans' => 'Mikopo',
        'loans_desc' => 'Pata mikopo ya haraka, nafuu, na ya uwazi kwa ukuaji wa biashara, elimu, au maendeleo ya kibinafsi.',
        'why_choose_us' => 'Kwa Nini Uchague Sisi?',
        'why_choose_desc' => 'Sisi ni zaidi ya taasisi ya kifedha; ni mshirika anayeongozwa na jamii aliyejitolea kwa mafanikio yako kupitia uadilifu na uvumbuzi.',
        'competitive_rates' => 'Viwango vya Riba vya Ushindani',
        'competitive_rates_desc' => 'Tunatoa viwango vya riba vyema zaidi katika soko la Tanzania kwa akiba na mikopo.',
        'secure_transparent' => 'Salama na Uwazi',
        'secure_transparent_desc' => 'Data na mali zako zinalindwa kwa usalama wa hali ya juu na kufuata kanuni zote.',
        'community_driven' => 'Inayoongozwa na Jamii',
        'community_driven_desc' => 'Inayomilikiwa na kuongozwa na wanachama, kuhakikisha kila uamuzi unatanguliza ustawi wa pamoja.',
        'three_steps' => 'Hatua Tatu za Ukuaji',
        'step1_title' => 'Jisajili',
        'step1_desc' => 'Omba mtandaoni kwa urahisi au tembelea matawi yetu na kitambulisho chako.',
        'step2_title' => 'Weka Akiba',
        'step2_desc' => 'Weka amana za kiotomatiki au lipa kupitia pesa za simu kuanza kuweka akiba.',
        'step3_title' => 'Kua',
        'step3_desc' => 'Pata mikopo, pata gawio, na tazama mustakabali wako wa kifedha unavyozidi kupanuka.',
        'get_started' => 'Anza Sasa',
        'go_dashboard' => 'Nenda kwenye Dashibodi',
        'quick_links' => 'Viungo vya Haraka',
        'member_dashboard' => 'Dashibodi ya Mwanachama',
        'loan_application' => 'Ombi la Mkopo',
        'dividend_reports' => 'Ripoti za Gawio',
        'annual_meetings' => 'Mikutano ya Mwaka',
        'contact_us' => 'Wasiliana Nasi',
        'location' => 'Mahali',
        'privacy_policy' => 'Sera ya Faragha',
        'terms_service' => 'Masharti ya Huduma',
        'copyright' => 'Haki zote zimehifadhiwa.',
        'login' => 'Ingia',
        'register' => 'Jisajili',
        'home' => 'Nyumbani',
        'about' => 'Kuhusu',
        'services' => 'Huduma',
        'contact' => 'Wasiliana',
        'welcome_back' => 'Karibu Tena',
        'login_to_account' => 'Ingia kwenye akaunti yako',
        'username_email' => 'Jina la mtumiaji au Barua pepe',
        'password' => 'Nenosiri',
        'remember_me' => 'Nikumbuke',
        'forgot_password' => 'Umesahau nenosiri?',
        'no_account' => 'Huna akaunti?',
        'register_here' => 'Jisajili hapa',
        'become_member' => 'Kuwa Mwanachama',
        'join_community' => 'Jiunge na jamii yetu inayostawi ya kifedha',
        'first_name' => 'Jina la Kwanza',
        'last_name' => 'Jina la Mwisho',
        'email_address' => 'Barua pepe',
        'phone_number' => 'Nambari ya Simu',
        'gender' => 'Jinsia',
        'male' => 'Me',
        'female' => 'Ke',
        'national_id' => 'Kitambulisho cha Taifa',
        'username' => 'Jina la Mtumiaji',
        'confirm_password' => 'Thibitisha Nenosiri',
        'reset_password' => 'Weka Upya Nenosiri',
        'enter_email' => 'Weka barua pepe yako kupata maelekezo ya kuweka upya',
        'send_reset_link' => 'Tuma Kiungo cha Kuweka Upya'
    ]
];

// Translation function
function t($key) {
    global $translations, $current_lang;
    return $translations[$current_lang][$key] ?? $translations['en'][$key] ?? $key;
}

// Get system statistics from database if available
$db = getDbConnection();
$total_members = 0;
$total_savings = 0;
$total_shares = 0;
$total_assets = 0;

if ($db) {
    try {
        $stmt = $db->query("SELECT COUNT(*) as total FROM members WHERE status = 'active'");
        $result = $stmt->fetch();
        $total_members = $result['total'] ?? 0;
    } catch (Exception $e) {}
    
    try {
        $stmt = $db->query("SELECT COALESCE(SUM(amount), 0) as total FROM savings WHERE deposit_type = 'deposit'");
        $result = $stmt->fetch();
        $total_savings = $result['total'] ?? 0;
    } catch (Exception $e) {}
    
    try {
        $stmt = $db->query("SELECT COALESCE(SUM(total_amount), 0) as total FROM shares");
        $result = $stmt->fetch();
        $total_shares = $result['total'] ?? 0;
    } catch (Exception $e) {}
    
    $total_assets = $total_savings + $total_shares;
}

// Use default values if no data
if ($total_members == 0) $total_members = 5000;
if ($total_savings == 0) $total_savings = 1000000000;
if ($total_shares == 0) $total_shares = 500000000;
if ($total_assets == 0) $total_assets = 2000000000;
?>
<!DOCTYPE html>
<html class="light" lang="<?php echo $current_lang; ?>">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title><?php echo t('site_title'); ?></title>
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=JetBrains+Mono&amp;display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
<!-- Shared Tailwind Config -->
<script id="tailwind-config">
      tailwind.config = {
        darkMode: "class",
        theme: {
          extend: {
            "colors": {
                    "surface-container-low": "#f3f4f5",
                    "surface-container": "#edeeef",
                    "surface-bright": "#f8f9fa",
                    "on-primary-fixed": "#101b30",
                    "on-secondary": "#ffffff",
                    "error": "#ba1a1a",
                    "on-tertiary-fixed-variant": "#2b4963",
                    "surface": "#f8f9fa",
                    "secondary-fixed-dim": "#95d4b3",
                    "status-overdue": "#DC3545",
                    "secondary": "#2c694e",
                    "on-primary-container": "#828da7",
                    "secondary-fixed": "#b1f0ce",
                    "outline-variant": "#c5c6cd",
                    "surface-card-dark": "#243046",
                    "status-active": "#0D6EFD",
                    "on-secondary-fixed-variant": "#0e5138",
                    "on-background": "#191c1d",
                    "on-tertiary-container": "#7290ac",
                    "on-primary": "#ffffff",
                    "on-surface-variant": "#45474d",
                    "on-tertiary": "#ffffff",
                    "tertiary-fixed": "#cce5ff",
                    "on-error": "#ffffff",
                    "surface-container-lowest": "#ffffff",
                    "on-tertiary-fixed": "#001d31",
                    "background": "#f8f9fa",
                    "tertiary-fixed-dim": "#abcae8",
                    "outline": "#75777d",
                    "status-approved": "#2D6A4F",
                    "secondary-container": "#aeeecb",
                    "primary-container": "#1b263b",
                    "on-error-container": "#93000a",
                    "on-primary-fixed-variant": "#3c475d",
                    "inverse-primary": "#bbc6e2",
                    "surface-container-highest": "#e1e3e4",
                    "tertiary": "#001221",
                    "surface-dark": "#1B263B",
                    "surface-dim": "#d9dadb",
                    "surface-container-high": "#e7e8e9",
                    "primary-fixed-dim": "#bbc6e2",
                    "error-container": "#ffdad6",
                    "tertiary-container": "#032840",
                    "inverse-surface": "#2e3132",
                    "on-secondary-container": "#316e52",
                    "surface-tint": "#545e76",
                    "primary-fixed": "#d7e2ff",
                    "on-secondary-fixed": "#002114",
                    "inverse-on-surface": "#f0f1f2",
                    "surface-variant": "#e1e3e4",
                    "on-surface": "#191c1d",
                    "status-pending": "#F59E0B",
                    "primary": "#051125"
            },
            "borderRadius": {
                    "DEFAULT": "0.125rem",
                    "lg": "0.25rem",
                    "xl": "0.5rem",
                    "full": "0.75rem"
            },
            "spacing": {
                    "margin-page": "32px",
                    "gutter": "24px",
                    "stack-lg": "48px",
                    "stack-sm": "12px",
                    "base": "8px",
                    "stack-md": "24px",
                    "margin-mobile": "16px"
            },
            "fontFamily": {
                    "headline-sm": ["Inter"],
                    "headline-lg": ["Inter"],
                    "data-mono": ["jetbrainsMono"],
                    "body-md": ["Inter"],
                    "headline-lg-mobile": ["Inter"],
                    "headline-md": ["Inter"],
                    "body-sm": ["Inter"],
                    "body-lg": ["Inter"],
                    "label-sm": ["Inter"],
                    "label-md": ["Inter"]
            },
            "fontSize": {
                    "headline-sm": ["20px", {"lineHeight": "28px", "fontWeight": "600"}],
                    "headline-lg": ["32px", {"lineHeight": "40px", "letterSpacing": "-0.02em", "fontWeight": "700"}],
                    "data-mono": ["14px", {"lineHeight": "20px", "fontWeight": "400"}],
                    "body-md": ["16px", {"lineHeight": "24px", "fontWeight": "400"}],
                    "headline-lg-mobile": ["24px", {"lineHeight": "32px", "fontWeight": "700"}],
                    "headline-md": ["24px", {"lineHeight": "32px", "fontWeight": "600"}],
                    "body-sm": ["14px", {"lineHeight": "20px", "fontWeight": "400"}],
                    "body-lg": ["18px", {"lineHeight": "28px", "fontWeight": "400"}],
                    "label-sm": ["12px", {"lineHeight": "16px", "letterSpacing": "0.02em", "fontWeight": "500"}],
                    "label-md": ["14px", {"lineHeight": "20px", "letterSpacing": "0.01em", "fontWeight": "600"}]
            }
          }
        }
      }
    </script>
<style>
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
            vertical-align: middle;
        }
        body {
            background-color: #f8f9fa;
        }
        .hero-gradient {
            background: linear-gradient(rgba(5, 17, 37, 0.85), rgba(5, 17, 37, 0.7)), url('https://images.unsplash.com/photo-1542601906990-b4d3fb778b09?auto=format&fit=crop&q=80&w=2000');
            background-size: cover;
            background-position: center;
        }
        .bento-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .bento-card:hover {
            transform: translateY(-4px);
        }
    </style>
</head>
<body class="font-body-md text-on-background">
<!-- Top Navigation Bar -->
<header class="bg-surface fixed top-0 left-0 right-0 h-16 border-b border-outline-variant z-50">
<nav class="flex justify-between items-center px-margin-page h-full max-w-[1440px] mx-auto">
<div class="flex items-center gap-base">
<span class="font-headline-sm text-headline-sm font-bold text-primary">SACCOS MS</span>
</div>
<div class="hidden md:flex items-center gap-stack-md">
<a class="text-label-md font-label-md text-primary font-bold border-b-2 border-primary py-2" href="#"><?php echo t('home'); ?></a>
<a class="text-label-md font-label-md text-on-surface-variant hover:text-primary transition-colors py-2" href="#about"><?php echo t('about'); ?></a>
<a class="text-label-md font-label-md text-on-surface-variant hover:text-primary transition-colors py-2" href="#services"><?php echo t('services'); ?></a>
<a class="text-label-md font-label-md text-on-surface-variant hover:text-primary transition-colors py-2" href="#contact"><?php echo t('contact'); ?></a>
</div>
<div class="flex items-center gap-stack-sm">
<div class="flex bg-surface-container rounded-full p-1 mr-4">
<a href="?lang=en" class="px-3 py-1 text-label-sm font-label-sm rounded-full <?php echo $current_lang == 'en' ? 'bg-primary text-white' : 'text-on-surface-variant hover:bg-surface-container-high transition-all'; ?>">EN</a>
<a href="?lang=sw" class="px-3 py-1 text-label-sm font-label-sm rounded-full <?php echo $current_lang == 'sw' ? 'bg-primary text-white' : 'text-on-surface-variant hover:bg-surface-container-high transition-all'; ?>">SW</a>
</div>
<?php if ($is_logged_in): ?>
<button onclick="window.location.href='dashboard.php'" class="hidden md:flex items-center gap-2 bg-primary text-on-primary px-gutter py-2 rounded-lg font-label-md hover:opacity-90 transition-opacity">
<span class="material-symbols-outlined">dashboard</span>
<?php echo t('go_dashboard'); ?>
</button>
<?php else: ?>
<a href="login.php" class="hidden md:flex items-center gap-2 bg-primary text-on-primary px-gutter py-2 rounded-lg font-label-md hover:opacity-90 transition-opacity">
<span class="material-symbols-outlined">login</span>
<?php echo t('login'); ?>
</a>
<?php endif; ?>
<button class="md:hidden p-2 text-primary" onclick="toggleMobileMenu()">
<span class="material-symbols-outlined">menu</span>
</button>
</div>
</nav>
</header>

<!-- Mobile Menu -->
<div id="mobileMenu" class="fixed top-0 left-0 w-64 h-full bg-white shadow-2xl z-50 transform -translate-x-full transition-transform duration-300">
<div class="p-6">
<div class="flex justify-between items-center mb-8">
<h2 class="text-xl font-bold text-primary">Menu</h2>
<button onclick="toggleMobileMenu()" class="p-1">
<span class="material-symbols-outlined">close</span>
</button>
</div>
<div class="flex flex-col gap-4">
<a href="#" class="text-primary font-semibold py-2" onclick="toggleMobileMenu()"><?php echo t('home'); ?></a>
<a href="#about" class="text-on-surface-variant py-2" onclick="toggleMobileMenu()"><?php echo t('about'); ?></a>
<a href="#services" class="text-on-surface-variant py-2" onclick="toggleMobileMenu()"><?php echo t('services'); ?></a>
<a href="#contact" class="text-on-surface-variant py-2" onclick="toggleMobileMenu()"><?php echo t('contact'); ?></a>
<hr class="my-2">
<?php if ($is_logged_in): ?>
<button onclick="window.location.href='dashboard.php'" class="bg-primary text-white px-4 py-2 rounded-lg w-full">
<?php echo t('go_dashboard'); ?>
</button>
<?php else: ?>
<a href="login.php" class="bg-primary text-white px-4 py-2 rounded-lg w-full block text-center">
<?php echo t('login'); ?>
</a>
<?php endif; ?>
</div>
</div>
</div>
<div id="mobileOverlay" class="hidden fixed inset-0 bg-black/50 z-40" onclick="toggleMobileMenu()"></div>

<main class="mt-16">
<!-- Hero Section -->
<section class="relative min-h-[819px] flex items-center overflow-hidden">
<div class="absolute inset-0 hero-gradient"></div>
<div class="relative w-full max-w-[1440px] mx-auto px-margin-page py-stack-lg flex flex-col md:flex-row items-center gap-stack-lg">
<div class="md:w-3/5 text-on-primary">
<h1 class="font-headline-lg text-[40px] md:text-[56px] leading-tight mb-stack-sm">
                        <?php echo t('hero_title'); ?> <br/>
<span class="text-secondary-fixed"><?php echo t('hero_subtitle'); ?></span>
</h1>
<p class="font-body-lg text-body-lg text-primary-fixed mb-stack-md max-w-2xl opacity-90">
                        <?php echo t('hero_text'); ?>
                    </p>
<div class="flex flex-wrap gap-stack-sm">
<?php if ($is_logged_in): ?>
<button onclick="window.location.href='dashboard.php'" class="bg-secondary text-white px-8 py-4 rounded-xl font-label-md text-lg hover:bg-on-secondary-fixed-variant transition-all shadow-lg flex items-center gap-2">
<?php echo t('go_dashboard'); ?> <span class="material-symbols-outlined">dashboard</span>
</button>
<?php else: ?>
<a href="register.php" class="bg-secondary text-white px-8 py-4 rounded-xl font-label-md text-lg hover:bg-on-secondary-fixed-variant transition-all shadow-lg flex items-center gap-2">
<?php echo t('join_today'); ?> <span class="material-symbols-outlined">arrow_forward</span>
</a>
<?php endif; ?>
<button onclick="document.getElementById('about').scrollIntoView({behavior: 'smooth'})" class="bg-white/10 backdrop-blur-md border border-white/30 text-white px-8 py-4 rounded-xl font-label-md text-lg hover:bg-white/20 transition-all">
<?php echo t('learn_more'); ?>
</button>
</div>
</div>
</div>
</section>

<!-- Stats Bar -->
<section class="bg-primary py-stack-md -mt-12 relative z-10 mx-margin-page rounded-2xl shadow-2xl overflow-hidden border border-white/10">
<div class="max-w-[1200px] mx-auto grid grid-cols-1 md:grid-cols-3 gap-stack-md px-gutter">
<div class="flex flex-col items-center md:items-start text-center md:text-left border-b md:border-b-0 md:border-r border-white/10 pb-base md:pb-0">
<span class="text-secondary-fixed font-headline-lg text-headline-lg"><?php echo number_format($total_members); ?>+</span>
<span class="text-primary-fixed font-label-md uppercase tracking-wider"><?php echo t('active_members'); ?></span>
</div>
<div class="flex flex-col items-center md:items-start text-center md:text-left border-b md:border-b-0 md:border-r border-white/10 pb-base md:pb-0">
<span class="text-secondary-fixed font-headline-lg text-headline-lg">10+ Years</span>
<span class="text-primary-fixed font-label-md uppercase tracking-wider"><?php echo t('trusted_service'); ?></span>
</div>
<div class="flex flex-col items-center md:items-start text-center md:text-left">
<span class="text-secondary-fixed font-headline-lg text-headline-lg">Tsh <?php echo number_format($total_assets / 1000000, 0); ?>M+</span>
<span class="text-primary-fixed font-label-md uppercase tracking-wider"><?php echo t('total_assets'); ?></span>
</div>
</div>
</section>

<!-- Core Services Section -->
<section id="services" class="py-stack-lg max-w-[1440px] mx-auto px-margin-page mt-stack-lg">
<div class="text-center mb-stack-lg">
<h2 class="font-headline-lg text-headline-lg text-primary mb-base"><?php echo t('our_services'); ?></h2>
<div class="h-1 w-24 bg-secondary mx-auto rounded-full"></div>
<p class="text-on-surface-variant mt-stack-sm max-w-2xl mx-auto"><?php echo t('services_desc'); ?></p>
</div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-gutter">
<!-- Savings -->
<div class="bento-card bg-surface-container-lowest border border-outline-variant p-gutter rounded-xl flex flex-col items-start gap-stack-sm group">
<div class="w-14 h-14 bg-secondary-container text-on-secondary-container rounded-xl flex items-center justify-center mb-base group-hover:scale-110 transition-transform">
<span class="material-symbols-outlined text-4xl" data-weight="fill">account_balance_wallet</span>
</div>
<h3 class="font-headline-sm text-headline-sm text-primary"><?php echo t('savings'); ?></h3>
<p class="text-on-surface-variant font-body-md"><?php echo t('savings_desc'); ?></p>
</div>
<!-- Shares -->
<div class="bento-card bg-surface-container-lowest border border-outline-variant p-gutter rounded-xl flex flex-col items-start gap-stack-sm group">
<div class="w-14 h-14 bg-primary-fixed text-primary rounded-xl flex items-center justify-center mb-base group-hover:scale-110 transition-transform">
<span class="material-symbols-outlined text-4xl" data-weight="fill">pie_chart</span>
</div>
<h3 class="font-headline-sm text-headline-sm text-primary"><?php echo t('shares'); ?></h3>
<p class="text-on-surface-variant font-body-md"><?php echo t('shares_desc'); ?></p>
</div>
<!-- Loans -->
<div class="bento-card bg-surface-container-lowest border border-outline-variant p-gutter rounded-xl flex flex-col items-start gap-stack-sm group">
<div class="w-14 h-14 bg-secondary-container text-on-secondary-container rounded-xl flex items-center justify-center mb-base group-hover:scale-110 transition-transform">
<span class="material-symbols-outlined text-4xl" data-weight="fill">payments</span>
</div>
<h3 class="font-headline-sm text-headline-sm text-primary"><?php echo t('loans'); ?></h3>
<p class="text-on-surface-variant font-body-md"><?php echo t('loans_desc'); ?></p>
</div>
</div>
</section>

<!-- Why Choose Us Section -->
<section class="bg-surface-container-low py-stack-lg mt-stack-lg">
<div class="max-w-[1440px] mx-auto px-margin-page">
<div class="flex flex-col md:flex-row items-center gap-stack-lg">
<div class="md:w-1/2 relative h-[400px] w-full rounded-2xl overflow-hidden shadow-xl border-4 border-white">
<img alt="Professional Banking Interaction" class="w-full h-full object-cover" src="https://lh3.googleusercontent.com/aida-public/AB6AXuDVna7egn09leYyKP_ZH9QjHTULUbkcN-4WploHisrYmgC1MyinqDcxj5B3f1N9og73HvlzF8A6Qzng2_wFPhoWrPM10pfi55kndqN8ct3KZqI5XJajrC_oK3wFRwjwJeBCbkdAnuuph0RJvj0Kd4uVcbWCv3on0Y0fhnAb5pzKcDb5AJE4fftT0BLaCmn5C389MTMzTawtLMssTQPBPcqNiHPLjyJrXUUuIwK2TLhk92wJ9KDXhvw"/>
</div>
<div class="md:w-1/2">
<h2 class="font-headline-lg text-headline-lg text-primary mb-stack-sm"><?php echo t('why_choose_us'); ?></h2>
<p class="text-on-surface-variant font-body-md mb-stack-md"><?php echo t('why_choose_desc'); ?></p>
<ul class="space-y-stack-sm">
<li class="flex gap-gutter items-start">
<div class="bg-secondary text-white p-1 rounded-full shrink-0">
<span class="material-symbols-outlined text-lg">check</span>
</div>
<div>
<h4 class="font-label-md text-primary"><?php echo t('competitive_rates'); ?></h4>
<p class="text-on-surface-variant text-body-sm"><?php echo t('competitive_rates_desc'); ?></p>
</div>
</li>
<li class="flex gap-gutter items-start">
<div class="bg-secondary text-white p-1 rounded-full shrink-0">
<span class="material-symbols-outlined text-lg">verified_user</span>
</div>
<div>
<h4 class="font-label-md text-primary"><?php echo t('secure_transparent'); ?></h4>
<p class="text-on-surface-variant text-body-sm"><?php echo t('secure_transparent_desc'); ?></p>
</div>
</li>
<li class="flex gap-gutter items-start">
<div class="bg-secondary text-white p-1 rounded-full shrink-0">
<span class="material-symbols-outlined text-lg">groups</span>
</div>
<div>
<h4 class="font-label-md text-primary"><?php echo t('community_driven'); ?></h4>
<p class="text-on-surface-variant text-body-sm"><?php echo t('community_driven_desc'); ?></p>
</div>
</li>
</ul>
</div>
</div>
</div>
</section>

<!-- How it Works -->
<section class="py-stack-lg max-w-[1440px] mx-auto px-margin-page text-center">
<h2 class="font-headline-lg text-headline-lg text-primary mb-stack-lg"><?php echo t('three_steps'); ?></h2>
<div class="grid grid-cols-1 md:grid-cols-3 gap-gutter relative">
<div class="hidden md:block absolute top-1/3 left-[15%] right-[15%] h-[2px] bg-outline-variant z-0"></div>
<div class="relative z-10 flex flex-col items-center">
<div class="w-20 h-20 bg-surface-bright border-2 border-secondary text-secondary rounded-full flex items-center justify-center font-headline-md mb-stack-sm shadow-sm bg-white">1</div>
<h3 class="font-headline-sm text-headline-sm text-primary"><?php echo t('step1_title'); ?></h3>
<p class="text-on-surface-variant font-body-sm mt-base"><?php echo t('step1_desc'); ?></p>
</div>
<div class="relative z-10 flex flex-col items-center">
<div class="w-20 h-20 bg-surface-bright border-2 border-secondary text-secondary rounded-full flex items-center justify-center font-headline-md mb-stack-sm shadow-sm bg-white">2</div>
<h3 class="font-headline-sm text-headline-sm text-primary"><?php echo t('step2_title'); ?></h3>
<p class="text-on-surface-variant font-body-sm mt-base"><?php echo t('step2_desc'); ?></p>
</div>
<div class="relative z-10 flex flex-col items-center">
<div class="w-20 h-20 bg-surface-bright border-2 border-secondary text-secondary rounded-full flex items-center justify-center font-headline-md mb-stack-sm shadow-sm bg-white">3</div>
<h3 class="font-headline-sm text-headline-sm text-primary"><?php echo t('step3_title'); ?></h3>
<p class="text-on-surface-variant font-body-sm mt-base"><?php echo t('step3_desc'); ?></p>
</div>
</div>
<?php if (!$is_logged_in): ?>
<a href="register.php" class="inline-block mt-stack-lg bg-primary text-on-primary px-10 py-4 rounded-xl font-label-md text-lg hover:bg-secondary transition-colors shadow-lg">
<?php echo t('get_started'); ?>
</a>
<?php else: ?>
<button onclick="window.location.href='dashboard.php'" class="mt-stack-lg bg-primary text-on-primary px-10 py-4 rounded-xl font-label-md text-lg hover:bg-secondary transition-colors shadow-lg">
<?php echo t('go_dashboard'); ?>
</button>
<?php endif; ?>
</section>
</main>

<!-- Footer -->
<footer class="bg-primary text-on-primary-container pt-stack-lg pb-stack-md">
<div class="max-w-[1440px] mx-auto px-margin-page">
<div class="grid grid-cols-1 md:grid-cols-4 gap-stack-lg mb-stack-lg border-b border-white/10 pb-stack-lg">
<div class="col-span-1 md:col-span-1">
<h3 class="text-white font-headline-sm mb-stack-sm">SACCOS MS</h3>
<p class="text-on-primary-container font-body-sm mb-stack-sm">The leading member-owned financial cooperative in Tanzania, fostering economic development for over a decade.</p>
<div class="flex gap-stack-sm">
<a class="w-10 h-10 bg-white/5 rounded-full flex items-center justify-center hover:bg-secondary transition-colors" href="#"><span class="material-symbols-outlined text-white">face_nod</span></a>
<a class="w-10 h-10 bg-white/5 rounded-full flex items-center justify-center hover:bg-secondary transition-colors" href="#"><span class="material-symbols-outlined text-white">alternate_email</span></a>
<a class="w-10 h-10 bg-white/5 rounded-full flex items-center justify-center hover:bg-secondary transition-colors" href="#"><span class="material-symbols-outlined text-white">share</span></a>
</div>
</div>
<div>
<h4 class="text-white font-label-md uppercase tracking-widest mb-stack-sm"><?php echo t('quick_links'); ?></h4>
<ul class="space-y-base text-body-sm">
<li><a class="hover:text-secondary-fixed transition-colors" href="#"><?php echo t('member_dashboard'); ?></a></li>
<li><a class="hover:text-secondary-fixed transition-colors" href="#"><?php echo t('loan_application'); ?></a></li>
<li><a class="hover:text-secondary-fixed transition-colors" href="#"><?php echo t('dividend_reports'); ?></a></li>
<li><a class="hover:text-secondary-fixed transition-colors" href="#"><?php echo t('annual_meetings'); ?></a></li>
</ul>
</div>
<div id="contact">
<h4 class="text-white font-label-md uppercase tracking-widest mb-stack-sm"><?php echo t('contact_us'); ?></h4>
<ul class="space-y-base text-body-sm">
<li class="flex gap-2"><span class="material-symbols-outlined text-secondary-fixed text-sm">call</span> +255 22 2123456</li>
<li class="flex gap-2"><span class="material-symbols-outlined text-secondary-fixed text-sm">mail</span> info@saccosms.co.tz</li>
<li class="flex gap-2"><span class="material-symbols-outlined text-secondary-fixed text-sm">location_on</span> P.O. Box 1234, Dar es Salaam, Tanzania</li>
</ul>
</div>
<div>
<h4 class="text-white font-label-md uppercase tracking-widest mb-stack-sm"><?php echo t('location'); ?></h4>
<div class="h-32 w-full rounded-lg bg-white/5 border border-white/10 overflow-hidden relative">
<div class="absolute inset-0 flex items-center justify-center bg-primary-container opacity-50">
<img alt="Map Location" class="w-full h-full object-cover" src="https://lh3.googleusercontent.com/aida-public/AB6AXuAR-d_eZiveswPXITDFzVjADcTDpm501heN3jZO-vqshmLOGGNmngVFLMuAZkM-ohguRAXgRRlt3qBBcfDCOgclMcDPcCB_nWFpaXiqbV6aSh5LyLih3-QWQfzsrJ5opTWOBDYlBXX_OfRmI8_zhFKMRDHYtj6iw9qqeSrjl-Ff3I96LKrn4qhOm4eDBJ7wRdejeEfrhjlGQ0y4xczQAHf7r2E2b5lPVDpcw_ATwcB6tALYFCctuio"/>
</div>
<div class="absolute inset-0 bg-gradient-to-t from-primary/80 to-transparent flex items-end p-2">
<span class="text-[10px] text-white">Headquarters, Posta Mpya</span>
</div>
</div>
</div>
</div>
<div class="flex flex-col md:flex-row justify-between items-center text-body-sm gap-stack-sm">
<p>© 2024 SACCOS MS. <?php echo t('copyright'); ?></p>
<div class="flex gap-stack-md opacity-70">
<a class="hover:underline" href="#"><?php echo t('privacy_policy'); ?></a>
<a class="hover:underline" href="#"><?php echo t('terms_service'); ?></a>
</div>
</div>
</div>
</footer>

<script>
// Mobile Menu
function toggleMobileMenu() {
    const menu = document.getElementById('mobileMenu');
    const overlay = document.getElementById('mobileOverlay');
    menu.classList.toggle('-translate-x-full');
    overlay.classList.toggle('hidden');
    document.body.style.overflow = menu.classList.contains('-translate-x-full') ? 'auto' : 'hidden';
}

// Smooth scroll for anchor links
document.querySelectorAll('a[href^="#"]').forEach(anchor => {
    anchor.addEventListener('click', function (e) {
        e.preventDefault();
        const target = document.querySelector(this.getAttribute('href'));
        if (target) {
            target.scrollIntoView({ behavior: 'smooth' });
        }
    });
});
</script>
</body>
</html>