# EssayIQ

## Local setup

1. Install XAMPP (Apache, PHP, and MySQL/MariaDB), then clone or pull this repository into `C:\xampp\htdocs\EssayIQ`.
2. Start Apache and MySQL from the XAMPP Control Panel.
3. Open phpMyAdmin at `http://localhost/phpmyadmin`, import the repository's `db.sql`, and run the import.
4. Open `http://localhost/EssayIQ/`.

The SQL file creates the empty `essayiq` database and all tables used by the app. It does not include local accounts, submissions, or other database content. PHP database connections currently expect a local MySQL server at `localhost` with user `root` and a blank password, as in a default XAMPP setup; update the connection settings in the PHP files if your local MySQL credentials differ.