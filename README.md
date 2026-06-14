# SACCOS Management System - Tanzania

![SACCOS MS](https://img.shields.io/badge/Version-1.0.0-green.svg)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-blue.svg)
![MySQL](https://img.shields.io/badge/MySQL-5.7%2B-orange.svg)
![License](https://img.shields.io/badge/License-MIT-red.svg)

## 📋 Overview

**SACCOS Management System (SACCOS MS)** is a comprehensive web-based management system designed specifically for Savings and Credit Cooperative Societies (SACCOS) in Tanzania. The system manages member savings, shares, loans, and financial transactions with role-based access control for different user types.

## 🎯 Features

### Core Modules

| Module | Description |
|--------|-------------|
| **Member Management** | Registration, profile management, member verification |
| **Savings Management** | Deposit tracking, withdrawal processing, interest calculation |
| **Share Management** | Share purchase, dividend calculation, share certificates |
| **Loan Management** | Loan application, approval workflow, repayment scheduling |
| **Financial Reports** | Comprehensive reports for all transactions |
| **Audit Trail** | Complete logging of all system activities |

### 👥 User Roles & Access Levels

| Role | Responsibilities | Default Credentials |
|------|-----------------|---------------------|
| **Admin** | Full system control, user management, settings | `admin@saccos.co.tz` / `admin1234` |
| **Manager** | Loan approval (large amounts), reports | `ali@gmail.com` / `12345678` |
| **Accountant** | Deposits, withdrawals, financial reports | `tatu@gmail.com` / `12345678` |
| **Loan Officer** | Loan processing, repayment monitoring | `loan@gmail.com` / `12345678` |
| **Auditor** | System logs, audit reports, verification | `audit@gmail.com` / `12345678` |
| **Member** | Self-service portal, loan applications | `member@gmail.com` / `12345678` |

## 🏗️ System Architecture

```
SACCOSS/
├── accountant/          # Accountant dashboard & financial modules
├── admin/              # Administrator control panel
├── manager/            # Manager approval workflows
├── loan_officer/       # Loan processing modules
├── auditor/            # Audit and verification tools
├── member/             # Member self-service portal
├── assets/             # CSS, JS, images, fonts
├── config/             # Configuration files & PHPMailer
├── uploads/            # User uploads (photos, documents)
├── logs/               # System and activity logs
├── includes/           # Reusable components
├── database/           # SQL schema and backups
└── public files        # index.php, login.php, etc.
```

## 🗄️ Database Structure

### Core Tables

| Table | Description |
|-------|-------------|
| `users` | System user accounts and authentication |
| `members` | Member profiles and personal information |
| `savings` | Savings deposits and withdrawals |
| `shares` | Share purchases and holdings |
| `loans` | Loan applications and status |
| `loan_payments` | Loan repayment transactions |
| `loan_types` | Loan product configurations |
| `guarantors` | Loan guarantor relationships |
| `notifications` | User notifications |
| `activity_logs` | System activity tracking |
| `settings` | System configuration |
| `password_resets` | Password recovery tokens |

## 💻 Technology Stack

- **Backend**: PHP 7.4+
- **Database**: MySQL 5.7+ / MariaDB 10.4+
- **Frontend**: Bootstrap 5, Tailwind CSS
- **JavaScript**: jQuery, Chart.js, SweetAlert2
- **Email**: PHPMailer with SMTP support
- **Server**: Apache (XAMPP/WAMP/LAMP)

## 🚀 Installation Guide

### Prerequisites

- XAMPP / WAMP / LAMP with PHP 7.4+
- MySQL 5.7+ or MariaDB 10.4+
- Web browser (Chrome, Firefox, Edge)

### Step-by-Step Installation

#### 1. Clone or Download the Project

```bash
git clone https://github.com/yourusername/saccos-system.git
# or extract the ZIP file to your web directory
```

#### 2. Move to Web Directory

- **XAMPP**: `C:\xampp\htdocs\saccoss\`
- **WAMP**: `C:\wamp\www\saccoss\`
- **Linux**: `/var/www/html/saccoss/`

#### 3. Create Database

Open phpMyAdmin or MySQL command line:

```sql
CREATE DATABASE saccos_db;
USE saccos_db;
```

#### 4. Import Database Schema

Import the file: `database/saccos.sql`

Or run the schema directly in phpMyAdmin:

```sql
-- The complete schema is included in the database/saccos.sql file
```

#### 5. Configure Database Connection

Edit `config/database.php`:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'saccos_db');
define('DB_USER', 'root');
define('DB_PASS', '');
```

#### 6. Configure Email Settings (SMTP)

Edit SMTP settings in `forgot_password.php` and `config/mailer.php`:

```php
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'your_email@gmail.com');
define('SMTP_PASS', 'your_app_password');
define('SMTP_SECURE', 'tls');
```

#### 7. Set File Permissions

```bash
chmod 755 uploads/
chmod 755 logs/
chmod 755 config/phpmailer/
```

#### 8. Access the Application

Open your browser and navigate to:

```
http://localhost/saccoss/
```

## 🔐 Default Login Credentials

### Administrator Access
| Role | Email | Password |
|------|-------|----------|
| **Admin** | `admin@saccos.co.tz` | `admin1234` |
| **Manager** | `ali@gmail.com` | `12345678` |
| **Accountant** | `tatu@gmail.com` | `12345678` |
| **Auditor** | `audit@gmail.com` | `12345678` |
| **Loan Officer** | `loan@gmail.com` | `12345678` |
| **Member** | `member@gmail.com` | `12345678` |

## 📱 Features by Role

### 👑 Administrator
- Complete user management
- System settings configuration
- All reports access
- User role assignment
- System backup management

### 📊 Manager
- Loan approval for large amounts
- Financial performance reports
- Member statistics
- Branch performance monitoring

### 💰 Accountant
- Process deposits and withdrawals
- Generate financial statements
- Manage savings accounts
- Interest calculation and posting

### 📝 Loan Officer
- Process loan applications
- Create repayment schedules
- Monitor loan repayments
- Manage loan products

### 🔍 Auditor
- View all transaction logs
- Generate audit reports
- Track system changes
- Verify financial integrity

### 👤 Member
- View savings balance
- Apply for loans
- Check loan status
- Download account statements
- Update profile information
- View transaction history

## 📧 Email Configuration

### Setting up Gmail SMTP

1. **Enable 2-Factor Authentication** on your Gmail account
2. **Generate an App Password**:
   - Go to Google Account → Security
   - Enable 2-Step Verification
   - Go to App Passwords
   - Select "Mail" and "Other (Custom name)"
   - Copy the 16-character password

3. **Update config file**:
   ```php
   define('SMTP_USER', 'your_email@gmail.com');
   define('SMTP_PASS', 'your_16_char_app_password');
   ```

## 🔧 Troubleshooting

### Common Issues and Solutions

| Issue | Solution |
|-------|----------|
| **Database connection error** | Check credentials in `config/database.php` |
| **Email not sending** | Verify SMTP settings and app password |
| **404 Page not found** | Check `.htaccess` and mod_rewrite |
| **Session issues** | Verify `session_start()` in config files |
| **Upload errors** | Check folder permissions (755) |

### Enable Error Reporting

For debugging, add to `config/config.php`:

```php
error_reporting(E_ALL);
ini_set('display_errors', 1);
```

## 📊 System Requirements

| Component | Minimum Requirement |
|-----------|---------------------|
| **PHP** | 7.4 or higher |
| **MySQL** | 5.7 or higher / MariaDB 10.4+ |
| **RAM** | 512 MB (1GB+ recommended) |
| **Storage** | 500 MB (2GB+ for production) |
| **Browser** | Chrome, Firefox, Edge (latest versions) |

## 🔒 Security Features

- Password hashing (bcrypt)
- CSRF protection
- SQL injection prevention (PDO prepared statements)
- XSS protection (output escaping)
- Session security
- Role-based access control
- Activity logging
- Password reset with expiry

## 📈 Database Size Estimates

| Members | Approximate DB Size |
|---------|---------------------|
| 500 | ~50 MB |
| 5,000 | ~200 MB |
| 50,000 | ~1.5 GB |
| 100,000+ | ~3 GB+ |

## 📞 Support

For technical support or inquiries:

- **Email**: support@saccos.co.tz
- **Phone**: +255 XXX XXX XXX
- **Documentation**: [Wiki Link]

## 🤝 Contributing

1. Fork the repository
2. Create your feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit changes (`git commit -m 'Add AmazingFeature'`)
4. Push to branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request

## 📜 License

This project is licensed under the MIT License - see the LICENSE file for details.

## 🙏 Acknowledgments

- Tanzania Cooperative Development Commission
- All SACCOS stakeholders who contributed to requirements
- Open source community for amazing tools

## 📝 Version History

| Version | Date | Changes |
|---------|------|---------|
| 1.0.0 | 2024 | Initial release |
| 1.1.0 | TBD | Mobile app integration |
| 1.2.0 | TBD | SMS gateway integration |

---

## 🚦 Quick Start Commands

```bash
# Start XAMPP services
sudo /opt/lampp/lampp start
# or on Windows: Start XAMPP Control Panel

# Access application
open http://localhost/saccoss/

# Default admin login
Email: admin@saccos.co.tz
Password: admin1234
```

---

**Developed with ❤️ for Tanzanian SACCOS** | © 2024 SACCOS Management System