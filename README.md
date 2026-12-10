<<<<<<< HEAD
# Project and Task Management System (PTMS)

PTMS is a CodeIgniter 4 workspace for managing projects, assigning tasks, and monitoring progress. Open [PTMS on XAMPP](http://localhost/PTMS/) after starting Apache and MariaDB or MySQL.

## Local setup

1. Create a MariaDB or MySQL database for PTMS. Use a database account with access to that database.
2. Copy the bundled env template to .env and configure the database connection and app.baseURL. Keep the actual values in .env, which is ignored by Git.
3. Apply the migrations from the project root.

~~~powershell
php spark migrate
~~~

Use the PHP executable from your XAMPP installation if your shell points to a different PHP version. PTMS uses PHP 8.2 or newer with MySQLi, Intl, Mbstring, Argon2id password hashing, Phar, XMLWriter, and Iconv.

The project and task pages show records the signed-in user can access. Members manage their own projects and can update the status of tasks assigned to them. Administrators can manage all projects and tasks, change other users’ roles, and view the audit trail. Grant the first administrator role from the project root after registering that account.

~~~powershell
php spark ptms:admin your-email@example.com
~~~

## Email

Set the SMTP values in .env to send sign-in verification codes, password reset codes, and task notifications. Use the sender address permitted by your mail provider.

~~~ini
email.protocol = smtp
email.fromEmail = your-sender@example.com
email.fromName = PTMS
email.SMTPHost = smtp.example.com
email.SMTPPort = 587
email.SMTPCrypto = tls
email.SMTPUser = ''
email.SMTPPass = ''
~~~

New and existing accounts use email verification by default. PTMS compares the current IP with the most recent entry in the account’s IP history and checks the last verified sign-in date. Repeat sign-ins from that IP use the password on the same Philippine calendar day. A different IP or a new day requires a six-digit email code that expires in five minutes. Test SMTP delivery before requiring email verification on a live server.

For an HTTPS deployment, set app.baseURL to the HTTPS URL and enable app.forceGlobalSecureRequests and cookie.secure in .env. Use the public directory as the web document root on that deployment.

## Reports and recovery

The Tasks page exports records matching the current search and filters to PDF or Excel. The filesystem and database commands below are intended for server operators.

~~~powershell
php spark ptms:backup
php spark ptms:restore ptms-YYYYMMDD-HHMMSS-xxxxxxxxxxxx.json --confirm
~~~

Backups are stored in writable/backups and contain user data and password hashes. Store a protected copy outside the server for recovery. Restore replaces the PTMS data in the configured database and expires existing sessions and reset codes. Stop web requests during recovery, migrate the target database, and back up its current data before replacing it.

## CodeIgniter 4 Framework

## What is CodeIgniter?

CodeIgniter is a PHP full-stack web framework that is light, fast, flexible and secure.
More information can be found at the [official site](https://codeigniter.com).

This repository holds the distributable version of the framework.
It has been built from the
[development repository](https://github.com/codeigniter4/CodeIgniter4).

More information about the plans for version 4 can be found in [CodeIgniter 4](https://forum.codeigniter.com/forumdisplay.php?fid=28) on the forums.

You can read the [user guide](https://codeigniter.com/user_guide/)
corresponding to the latest version of the framework.

## Important Change with index.php

`index.php` is no longer in the root of the project! It has been moved inside the *public* folder,
for better security and separation of components.

This means that you should configure your web server to "point" to your project's *public* folder, and
not to the project root. A better practice would be to configure a virtual host to point there. A poor practice would be to point your web server to the project root and expect to enter *public/...*, as the rest of your logic and the
framework are exposed.

**Please** read the user guide for a better explanation of how CI4 works!

## Repository Management

We use GitHub issues, in our main repository, to track **BUGS** and to track approved **DEVELOPMENT** work packages.
We use our [forum](http://forum.codeigniter.com) to provide SUPPORT and to discuss
FEATURE REQUESTS.

This repository is a "distribution" one, built by our release preparation script.
Problems with it can be raised on our forum, or as issues in the main repository.

## Contributing

We welcome contributions from the community.

Please read the [*Contributing to CodeIgniter*](https://github.com/codeigniter4/CodeIgniter4/blob/develop/CONTRIBUTING.md) section in the development repository.

## Server Requirements

PHP version 8.2 or higher is required, with the following extensions installed:

- [intl](http://php.net/manual/en/intl.requirements.php)
- [mbstring](http://php.net/manual/en/mbstring.installation.php)

> [!WARNING]
> - The end of life date for PHP 7.4 was November 28, 2022.
> - The end of life date for PHP 8.0 was November 26, 2023.
> - The end of life date for PHP 8.1 was December 31, 2025.
> - If you are still using below PHP 8.2, you should upgrade immediately.
> - The end of life date for PHP 8.2 will be December 31, 2026.

Additionally, make sure that the following extensions are enabled in your PHP:

- json (enabled by default - don't turn it off)
- [mysqlnd](http://php.net/manual/en/mysqlnd.install.php) if you plan to use MySQL
- [libcurl](http://php.net/manual/en/curl.requirements.php) if you plan to use the HTTP\CURLRequest library
=======
A web-based project and task management system that allows users to organize projects, assign tasks, set deadlines, and monitor progress. It features a clean, responsive, and user-friendly interface designed to improve productivity, collaboration, and workflow management.
>>>>>>> 69cb77394b6673c8313911e17f6e33f0e252607a
