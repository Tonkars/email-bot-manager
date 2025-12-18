# Email Manager - Sfakianakis Group

A professional email management Kanban board application for organizing and tracking emails across multiple business units.

## Features

✅ **Kanban Board** - Organize emails into 4 columns: Unseen, Seen, Answered, Completed
✅ **Drag & Drop** - Move emails between columns with smooth drag-and-drop
✅ **Email Display** - View subject, body preview, sender, and date
✅ **User Management** - Create and manage multiple users with roles
✅ **Archive System** - Archive completed emails to keep the board clean
✅ **Light/Dark Mode** - Toggle between light and dark themes
✅ **Session-Based Auth** - Secure login with sessions
✅ **Responsive Design** - Works on desktop and mobile

## Tech Stack

- **Backend**: PHP 7.4+ with PDO
- **Database**: MySQL 5.7+ (MariaDB)
- **Frontend**: HTML5, CSS3, Vanilla JavaScript
- **Server**: XAMPP (Apache + MySQL)

## Installation

### Prerequisites
- XAMPP with PHP 7.4+ and MySQL
- Local development environment

### Setup Steps

1. **Clone the repository**
```bash
git clone <your-repo-url>
cd email-bot-manager
```

2. **Database Setup**
```bash
# Import the database schema
mysql -u root email_bot_manager < database.sql

# Or visit http://localhost/email-bot-manager/setup.php in browser
```

3. **Configure Database** (config.php)
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'email_bot_manager');
define('DB_USER', 'root');
define('DB_PASS', '');
```

4. **Start XAMPP**
- Start Apache
- Start MySQL

5. **Access the Application**
```
http://localhost/email-bot-manager/
```

## Directory Structure

```
email-bot-manager/
├── index.html              # Main dashboard
├── login.html              # Login page
├── manage-users.html       # User management
├── config.php              # Database config & auth functions
├── auth.php                # Authentication API
├── emails.php              # Email CRUD API
├── users.php               # User management API
├── archive.php             # Archive API
├── database.sql            # Database schema
├── setup.php               # Database initialization
├── reset.php               # Reset test data
└── _archive/               # Archived files
```

## Database Schema

### users table
- id, username, password, full_name, source_bu, role, created_at, last_login, active

### emails table
- id, source_bu, subject, body, from_email, received_at, completed, seen_date, seen_by, answered_date, answered_by, created_at, updated_at

### activity_log table
- id, email_id, user_id, action, old_value, new_value, created_at

## API Endpoints

### Authentication
- `POST /auth.php?action=login` - Login
- `POST /auth.php?action=logout` - Logout
- `GET /auth.php` - Check auth status

### Emails
- `GET /emails.php` - List emails
- `POST /emails.php` - Create email
- `PUT /emails.php` - Update email status
- `DELETE /emails.php` - Delete email

### Users (Admin Only)
- `GET /users.php` - List users
- `POST /users.php` - Create user
- `DELETE /users.php` - Delete user

### Archive
- `POST /archive.php` - Archive completed emails

## Default User

**Username**: admin  
**Password**: Use the password set during setup

## Future Enhancements

- [ ] Microsoft Graph OAuth integration
- [ ] Real email sync from Outlook
- [ ] Email filtering and search
- [ ] Bulk operations
- [ ] Email templates
- [ ] Notifications
- [ ] Analytics dashboard
- [ ] Production deployment

## License

All rights reserved © 2025 Sfakianakis Group

## Support

For issues or questions, contact the development team.
