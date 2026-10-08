# Database Access Guide — PostgreSQL

## 1. Switch the app to PostgreSQL

Install/run Postgres and create a database:

```bash
# Docker, if you don't have Postgres installed locally
docker run -d -p 5432:5432 -e POSTGRES_PASSWORD=secret postgres:16

createdb transitx
```

Update `.env`:

```
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=transitx
DB_USERNAME=postgres
DB_PASSWORD=secret
```

Confirm the PHP driver is installed, then migrate and seed:

```bash
php -m | grep pgsql   # install php8.4-pgsql if this prints nothing
php artisan migrate:fresh --seed
```

Note: `phpunit.xml` pins the test suite to sqlite independently, so this only
affects `php artisan serve` / your browser session, not `php artisan test`.

## 2. Access the database

**Laravel's own CLI (easiest):**

```bash
php artisan db
```

Opens `psql` already connected using the credentials from `.env`.

**Directly with `psql`:**

```bash
psql -h 127.0.0.1 -U postgres -d transitx
```

Useful commands once inside: `\dt` (list tables), `\d bookings` (describe a
table), `\q` (quit).

**GUI clients** — connect with the same host/port/user/password/database from
`.env`:
- [TablePlus](https://tableplus.com/)
- [DBeaver](https://dbeaver.io/) (free)
- [pgAdmin](https://www.pgadmin.org/)
