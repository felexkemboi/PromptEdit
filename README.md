# PromptEdit

A Laravel + Vue (TypeScript) application scaffolded with Laravel Breeze.

## Login Credentials (after seeding)

| Role     | Email                  | Password       |
|----------|------------------------|----------------|
| Admin    | `admin@promptedit.test`| `Password@123` |
| Test user| `user@promptedit.test` | `Password@123` |

> These accounts are for **local development only** and are created by `UserSeeder`.

---

## Prerequisites

| Tool       | Version     | Check with            |
|------------|-------------|-----------------------|
| PHP        | 8.2+        | `php -v`              |
| Composer   | 2.x         | `composer -V`         |
| Node.js    | 18+         | `node -v`             |
| npm        | 9+          | `npm -v`              |
| MySQL      | 8.0+        | `mysql --version`     |

---

## Setup (Fresh Clone)

### 1. Install PHP dependencies

```bash
composer install
```

### 2. Create your environment file

```bash
cp .env.example .env
php artisan key:generate
```

### 4. Create the database
```
Create a mysql db called 'promptedit'
```

### 5. Configure `.env`

Update the database block in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=promptedit
DB_USERNAME=root
DB_PASSWORD=your_mysql_password_here
```

> **Tip:** Use `127.0.0.1` instead of `localhost` to force TCP. This avoids the `/tmp/mysql.sock` mismatch that sometimes appears on macOS.

> **Forgot your MySQL root password?** See the "Resetting the MySQL root password" section at the bottom.

### 6. Run migrations and seeders

```bash
php artisan migrate --seed
```

This creates all tables **and** the login accounts listed at the top of this file.

If you ever need to reset the database from scratch:

```bash
php artisan migrate:fresh --seed
```

### 7. Install frontend dependencies and build assets

```bash
npm install
npm run dev
```

### 8. Serve the application

In a **second terminal** (keep `npm run dev` running in the first):

```bash
php artisan serve
```

Open **http://127.0.0.1:8000** and log in with the credentials above.

---

## Project Structure (quick reference)

```
app/
├── Http/Controllers/       # Backend controllers
├── Models/User.php         # User model
database/
├── migrations/             # Schema
└── seeders/
    ├── DatabaseSeeder.php  # Calls all seeders
    └── UserSeeder.php      # Dev login accounts
resources/
└── js/
    ├── Components/         # Vue components
    ├── Layouts/            # Breeze layouts
    └── Pages/              # Inertia pages
routes/
├── web.php                 # Web routes
└── auth.php                # Breeze auth routes
```
---

## Useful Commands

| Task                        | Command                          |
|-----------------------------|----------------------------------|
| Run all tests               | `php artisan test`               |
| Reset DB + reseed           | `php artisan migrate:fresh --seed` |
| Rebuild frontend (prod)     | `npm run build`                  |
| Clear Laravel caches        | `php artisan optimize:clear`     |
