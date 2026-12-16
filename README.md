# 🏦 E-Bank

A Laravel 12 application that models bank accounts and account operations in code: JWT authentication, current / savings / minor account types, co-owners and guardians, deposits, withdrawals, transfers between accounts, and admin block / unblock / close operations, all guarded by daily and monthly limits, overdraft rules, and typed domain exceptions.

The domain logic currently lives in the **service layer** (`app/Services/`). There is no HTTP API wired to it yet: the only web route is Laravel's default welcome page, plus the framework health endpoint. This README describes exactly what the code does today.

---

## 📋 Table of Contents

-   [Overview](#overview)
-   [Key Features](#key-features)
-   [Technologies Used](#technologies-used)
-   [Architecture & Data Model](#architecture--data-model)
-   [Project Structure](#project-structure)
-   [Getting Started](#getting-started)
-   [Routes & Service Surface](#routes--service-surface)
-   [Verification](#verification)
-   [Testing](#testing)
-   [Current State & Known Limitations](#current-state--known-limitations)
-   [Troubleshooting](#troubleshooting)
-   [Author](#author)
-   [License](#license)

---

## <div id="overview">🎯 Overview</div>

E-Bank is built around three account types — **CURRENT**, **SAVINGS**, and **MINOR** — each with its own overdraft limit, monthly fee, interest rate, and default transaction limits, seeded into the database. Users are linked to accounts through a pivot table carrying a role (**OWNER**, **GUARDIAN**, or **MINOR**) and a closure-consent flag, which enables co-owned accounts and guardian-supervised minor accounts.

**Main objectives implemented in the service layer:**

-   Register and authenticate users with JWT bearer tokens (`tymon/jwt-auth`).
-   Create accounts with a generated 24-character RIB and type-based default limits.
-   Move money with deposits, withdrawals, and account-to-account transfers inside database transactions, enforcing daily limits, monthly limits, overdraft limits, and guardian rules for minor accounts.
-   Let owners consent to account closure, and let an admin service block, unblock, and close accounts.
-   Fail with typed domain exceptions that carry a stable error code and an HTTP status.

**Current state in one line:** models, migrations, seeders, services, a repository, and exceptions are implemented; controllers and API routes are not — see [Current State & Known Limitations](#current-state--known-limitations).

---

## <div id="key-features">🛠 Key Features</div>

**1. Authentication & User Profile (`AuthService`, `UserService`)**

-   Register with username, first/last name, email, password (hashed via Eloquent cast), and birthdate; returns the user plus a JWT bearer token.
-   Login by email/password, token refresh, and logout through the `api` guard (JWT driver, HS256, 60-minute default TTL from `config/jwt.php`).
-   Invalid credentials raise `InvalidCredentialsException` (`INVALID_CREDENTIALS`, 401).
-   Read the authenticated profile, update first/last name and birthdate, and change password after verifying the current one.
-   `User` implements `JWTSubject`, hides password/remember token on serialization, and exposes `age()` / `isMinor()` helpers (minor = under 18).

**2. Account Creation & Ownership (`AccountService`)**

-   Create an account of a seeded type (`CURRENT`, `SAVINGS`, `MINOR`); balance starts at `0.00`, status defaults to `ACTIVE`, and daily/monthly limits are copied from the type defaults.
-   Generates a unique 24-character RIB: bank code `170` + 3-digit agency code + 16-digit account number + 2-digit key, retrying until unique.
-   A minor user cannot create any account (`MinorCannotCreateException`, 422); a `MINOR` account additionally requires an adult guardian, who is attached with the `GUARDIAN` role while the creator is attached as `OWNER`.
-   Add a co-owner (rejected for minor accounts, for yourself, or if the user is already on the account) and remove a co-owner (rejected if it would leave the account with no owner).
-   Convert a minor account to `CURRENT` once the minor is 18+ and the guardian has consented via the closure-consent flag.
-   Request closure: an owner sets their `accept_closure` pivot flag to `true` (once only).

**3. Deposits (`DepositService`)**

-   Deposit into any `ACTIVE` account; the deposit row records sender, account, amount, and `is_interest = false`.
-   Enforces the account's daily transaction limit against the sum of today's deposits.
-   Balance increment and deposit record happen in one database transaction.

**4. Withdrawals (`WithdrawalService`)**

-   Withdraw from an `ACTIVE` account the user belongs to; records `is_fee = false`.
-   On a minor account, only the guardian may withdraw (`GuardianRequiredException`, 403).
-   Daily limit counts today's completed outgoing transfers **plus** today's withdrawals.
-   Monthly withdrawal count limit from the account type (a limit of `0` means unlimited in the service checks).
-   Overdraft rule: `balance - amount` must stay at or above `-overdraft_limit` of the account type.

**5. Transfers (`TransferService`)**

-   Transfer between two `ACTIVE` accounts; the sender must belong to the source account, and source and destination must differ (`SameAccountTransferException`, 422).
-   Same guardian, daily-limit, monthly-limit, and overdraft checks as withdrawals (monthly limit counts completed outgoing transfers).
-   The transfer is created as `PENDING`, then completed in the same transaction: source decremented, destination incremented, status set to `COMPLETED` (`FAILED` exists as a status constant but no code sets it).

**6. Admin Operations (`AdminService`)**

-   Block an `ACTIVE` account with a reason: status becomes `BLOCKED` and a `blocked_accounts` row records the admin, reason, and `fee_failed = false`.
-   Unblock a `BLOCKED` account: status returns to `ACTIVE` and the blocked record is deleted.
-   Close an account only when the balance is exactly zero (`NonZeroBalanceException`, 422) and every owner has consented (`PendingClosureConsentException`, 422); status becomes `CLOSED`.

**7. Typed Domain Exceptions (`app/Exceptions/`)**

-   A base `AppException` carrying a message, a stable string error code, and an HTTP status.
-   16 specific exceptions grouped under `Account/`, `Auth/`, and `Transfer/` — e.g. `DAILY_LIMIT_EXCEEDED` (422), `INSUFFICIENT_BALANCE` (422), `UNAUTHORIZED_ACCESS` (403), `ACCOUNT_NOT_ACTIVE` (403), `GUARDIAN_REQUIRED` (403).
-   Four are defined but not thrown anywhere yet: `AccountBlockedException`, `AccountClosedException`, `MaxWithdrawalsExceededException`, `OverdraftExceededException`.

**8. Reference Data & Invitations Model**

-   Seeders create the three roles (`OWNER`, `GUARDIAN`, `MINOR`) and three account types with their financial parameters (see the table in [Architecture & Data Model](#architecture--data-model)); `config/roles.php` and `config/types.php` also record their expected IDs and defaults.
-   An `Invitation` model and table exist (sender, account, email, unique token auto-generated as a 60-character random string on creation), but no service or route uses invitations yet.

---

## <div id="technologies-used">💻 Technologies Used</div>

Exact versions are taken from `composer.json` and `package.json` (caret ranges as declared there).

**Backend (Composer)**

-   **PHP** `^8.2`
-   **Laravel Framework** `^12.0`
-   **tymon/jwt-auth** `^2.3` — JWT authentication for the `api` guard
-   **Laravel Tinker** `^2.10.1` — REPL for inspecting models/data

**Frontend build tooling (npm, devDependencies only)**

-   **Vite** `^7.0.7` with **laravel-vite-plugin** `^2.0.0`
-   **Tailwind CSS** `^4.0.0` with **@tailwindcss/vite** `^4.0.0`
-   **Axios** `^1.11.0`, **Concurrently** `^9.0.1` (used by the `composer dev` script)

**Development & testing (Composer require-dev)**

-   **PHPUnit** `^11.5.50`, **Mockery** `^1.6`, **Faker** `^1.23`
-   **Laravel Pint** `^1.24` (code style), **Laravel Pail** `^1.2.2` (log tailing), **Laravel Sail** `^1.41` (Docker dev environment, not required), **Collision** `^8.6`

**Database**

-   **SQLite** by default (`.env.example` sets `DB_CONNECTION=sqlite`); MySQL connection is configured in `config/database.php` and shown as commented placeholders in `.env.example`.

---

## <div id="architecture--data-model">🏗 Architecture & Data Model</div>

### Layers

```
routes/web.php          Only GET / (default Laravel welcome Blade view)
                        + GET /up health endpoint (bootstrap/app.php)
        │
app/Http/Controllers/   Only the abstract base Controller — no concrete
                        controllers, no routes/api.php yet
        │
app/Services/           All business logic:
                        AuthService, UserService, AccountService,
                        DepositService, WithdrawalService,
                        TransferService, AdminService
        │
app/Repositories/       AccountUserRepository — role lookups on the
                        account_users pivot (isOwner/isGuardian/isMinor)
        │
app/Models/             Eloquent models + relations, casts, scopes,
                        status/type/role constants and helpers
        │
database/migrations/    Schema; database/seeders/ roles + account types
app/Exceptions/         AppException base + 16 typed domain exceptions
config/                 auth.php (web session + api JWT guards),
                        jwt.php, roles.php, types.php + Laravel defaults
```

Services that need the current user call `Auth::shouldUse('api')`, so they expect a JWT-authenticated user. Money-moving operations wrap their writes in `DB::transaction(...)`.

### Seeded account types (`TypeSeeder`)

| Type      | Overdraft limit | Monthly fee | Interest rate | Default daily limit | Default monthly withdrawal limit |
| --------- | --------------- | ----------- | ------------- | ------------------- | -------------------------------- |
| `CURRENT` | 5000.00         | 50.00       | 0.0000 (0%)   | 10000.00            | 0 (unlimited)                    |
| `SAVINGS` | 0.00            | 0.00        | 0.0350 (3.5%) | 10000.00            | 3                                |
| `MINOR`   | 0.00            | 0.00        | 0.0200 (2%)   | 10000.00            | 2                                |

Monthly fee and interest rate are stored on the type, but no code charges fees or pays interest yet (`is_fee` / `is_interest` are always written as `false`).

### Entities, tables, and relations

| Model            | Table              | Key fields                                                                 | Relations                                                                 |
| ---------------- | ------------------ | -------------------------------------------------------------------------- | ------------------------------------------------------------------------- |
| `User`           | `users`            | `username` (unique), `first_name`, `last_name`, `email` (unique), `password`, `birthdate`, `is_admin` | belongsToMany `Account` via `account_users`; hasMany transfers/deposits/withdrawals/invitations sent; hasMany `BlockedAccount` as admin |
| `Account`        | `accounts`         | `RIB` (unique, 24 chars), `balance`, `daily_transaction_limit`, `monthly_withdrawal_limit`, `status` (`ACTIVE`/`BLOCKED`/`CLOSED`), `type_id` | belongsTo `Type`; belongsToMany `User`; hasOne `BlockedAccount`; hasMany deposits, withdrawals, invitations, incoming/outgoing transfers |
| `Type`           | `types`            | `name` (unique), `overdraft_limit`, `monthly_fee`, `interest_rate`, `default_daily_transaction_limit`, `default_monthly_withdrawal_limit` | hasMany `Account` |
| `Role`           | `roles`            | `name` (unique): `OWNER` / `GUARDIAN` / `MINOR`                            | hasMany `AccountUser` |
| `AccountUser`    | `account_users`    | composite PK (`user_id`, `account_id`), `role_id`, `accept_closure`, timestamps | Pivot model; belongsTo `User`, `Account`, `Role` |
| `BlockedAccount` | `blocked_accounts` | PK `account_id`, `admin_id` (nullable), `blocked_at`, `reason`, `fee_failed` | belongsTo `Account`, belongsTo `User` as admin |
| `Transfer`       | `transfers`        | `sender_id`, `sender_account_id`, `receiver_account_id`, `amount`, `status` (`PENDING`/`COMPLETED`/`FAILED`), `created_at` | belongsTo sender `User`, sender/receiver `Account` |
| `Deposit`        | `deposits`         | `sender_id` (nullable), `account_id`, `amount`, `is_interest`, `created_at` | belongsTo sender `User`, `Account` |
| `Withdrawal`     | `withdrawals`      | `user_id` (nullable), `account_id`, `amount`, `is_fee`, `created_at`       | belongsTo `User`, `Account` |
| `Invitation`     | `invitations`      | `sender_id`, `account_id`, `email`, `token` (unique), `created_at`         | belongsTo sender `User`, `Account` |

Laravel's default tables are also migrated: `password_reset_tokens`, `sessions`, `cache` / `cache_locks`, `jobs` / `job_batches` / `failed_jobs` (`.env.example` uses the `database` driver for session, cache, and queue). Foreign keys mostly use `restrictOnDelete`; the pivot and invitation rows cascade on delete.

---

## <div id="project-structure">📁 Project Structure</div>

```
📦 E-Bank
├── app/
│   ├── Exceptions/
│   │   ├── Account/            # 14 account exceptions (limits, guardian, closure…)
│   │   ├── Auth/               # InvalidCredentialsException
│   │   ├── Transfer/           # SameAccountTransferException
│   │   └── AppException.php    # Base: message + error code + HTTP status
│   ├── Http/Controllers/
│   │   └── Controller.php      # Abstract base only — no concrete controllers yet
│   ├── Models/                 # User, Account, Type, Role, AccountUser (pivot),
│   │                           # BlockedAccount, Transfer, Deposit, Withdrawal, Invitation
│   ├── Providers/
│   │   └── AppServiceProvider.php
│   ├── Repositories/
│   │   └── AccountUserRepository.php
│   └── Services/               # Auth, User, Account, Deposit, Withdrawal,
│                               # Transfer, Admin services (all business logic)
├── bootstrap/
│   ├── app.php                 # Routing: web + console + /up health; no api routes
│   └── providers.php
├── config/                     # Laravel defaults + auth.php (JWT api guard),
│                               # jwt.php, roles.php, types.php
├── database/
│   ├── factories/UserFactory.php
│   ├── migrations/             # users/cache/jobs defaults + types, accounts, roles,
│   │                           # account_users, blocked_accounts, transfers,
│   │                           # deposits, withdrawals, invitations
│   └── seeders/                # DatabaseSeeder → RoleSeeder + TypeSeeder
├── public/                     # index.php front controller, favicon, robots.txt
├── resources/
│   ├── css/app.css             # Tailwind entry
│   ├── js/app.js               # Vite entry (imports bootstrap.js / Axios setup)
│   └── views/welcome.blade.php # Default Laravel welcome page
├── routes/
│   ├── web.php                 # GET / → welcome view (only web route)
│   └── console.php             # Default `inspire` Artisan command
├── storage/                    # app/, framework/, logs/ (runtime, git-ignored content)
├── tests/
│   ├── Feature/ExampleTest.php # GET / returns 200
│   └── Unit/ExampleTest.php    # assertTrue(true)
├── .env.example                # Environment template (SQLite default, no JWT_SECRET)
├── composer.json               # PHP ^8.2, Laravel ^12.0, tymon/jwt-auth ^2.3
├── package.json                # Vite 7 + Tailwind 4 build scripts
├── phpunit.xml                 # SQLite :memory: test database
└── vite.config.js
```

---

## <div id="getting-started">🚀 Getting Started</div>

Follow these steps in order; they are everything needed to run the project from this README alone.

### Prerequisites

-   **PHP `^8.2`** with the extensions Laravel 12 requires (BCMath, Ctype, DOM, Fileinfo, Filter, Hash, MbString, OpenSSL, PCRE, PDO, Session, Tokenizer, XML) plus `pdo_sqlite` for the default SQLite setup (or `pdo_mysql` if you switch to MySQL).
-   **Composer 2.x**
-   **Node.js + npm** — only needed to build the Vite/Tailwind assets for the welcome page. No Node version is pinned in `package.json` (no `engines` field); Vite 7 requires Node `^20.19.0 || >=22.12.0`, so use a current LTS in that range.
-   **Git**
-   A database: **SQLite** (default, nothing to install beyond the PHP extension) **or MySQL** if you prefer.

Check your versions:

```bash
php -v
composer --version
node -v
npm -v
```

### 1. Clone and install PHP dependencies

```bash
git clone https://github.com/Sami-Regragui-Work/E-Bank.git
cd E-Bank
composer install
```

### 2. Create the environment file

```bash
cp .env.example .env
```

On Windows PowerShell: `Copy-Item .env.example .env`.

### 3. Configure `.env`

Open `.env` and adjust at least the app name/URL. The values below are placeholders — replace them with your own local values and never commit a real `.env`.

```dotenv
APP_NAME=E-Bank
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
```

**Option A — SQLite (default, recommended for a first run).** Keep:

```dotenv
DB_CONNECTION=sqlite
```

Then create the empty database file Laravel expects at `database/database.sqlite`:

```bash
touch database/database.sqlite
```

On Windows PowerShell: `New-Item database/database.sqlite -ItemType File`.

**Option B — MySQL.** First create the database in MySQL:

```sql
CREATE DATABASE e_bank CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Then uncomment/set these lines in `.env` with your own credentials:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=e_bank
DB_USERNAME=<your-mysql-username>
DB_PASSWORD=<your-mysql-password>
```

Leave the other defaults as they are for local development: `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `MAIL_MAILER=log`. Their tables are created by the migrations in step 5, so no extra services are needed. No job, mail, or broadcasting code exists in `app/` yet, so no queue worker or mail server is required to run the app.

### 4. Generate the application key and the JWT secret

```bash
php artisan key:generate
php artisan jwt:secret
```

`key:generate` fills `APP_KEY` in `.env`. `jwt:secret` fills `JWT_SECRET`, which `config/jwt.php` needs to sign tokens — it is **not** present in `.env.example`, so this step is mandatory before any auth service code can issue tokens.

### 5. Run migrations and seeders

```bash
php artisan migrate --seed
```

This creates all tables and seeds the three roles and three account types. Seeding is required: `AccountService` looks the account type up by name, so account creation fails on an unseeded database. No user account is seeded.

### 6. Link storage (standard Laravel step)

```bash
php artisan storage:link
```

No file-upload code exists yet, but this creates the usual `public/storage` symlink so the setup matches a standard Laravel install.

### 7. Install and build frontend assets

```bash
npm install
npm run build
```

`npm run build` compiles `resources/css/app.css` and `resources/js/app.js` through Vite/Tailwind into `public/build/`. Alternatively, run `npm run dev` in a second terminal for hot-reloading while you work on the welcome page.

### 8. Start the development server

```bash
php artisan serve
```

Then open:

-   **App:** http://127.0.0.1:8000 — Laravel's default welcome page (the only web route).
-   **Health check:** http://127.0.0.1:8000/up — should return a successful response.

To use another port: `php artisan serve --port=8001` (and update `APP_URL` to match).

> **Shortcut note:** `composer.json` defines a `setup` script (`composer setup`) that installs dependencies, copies `.env`, generates the app key, migrates, and builds assets — but it does **not** run `jwt:secret` or the seeders, so the manual steps above are the complete path. A `composer dev` script also exists; it runs the web server, queue listener, Pail log tail, and Vite together via Concurrently.

---

## <div id="routes--service-surface">🔌 Routes & Service Surface</div>

### HTTP routes that exist today

| Method | Path  | What it does                                              |
| ------ | ----- | --------------------------------------------------------- |
| `GET`  | `/`   | Returns the default Laravel welcome Blade view            |
| `GET`  | `/up` | Laravel health-check endpoint (registered in `bootstrap/app.php`) |

There is **no `routes/api.php`** and no API controller, so the banking services below are not reachable over HTTP yet. They are the internal API surface a future controller layer would call:

| Service             | Public methods                                                                 |
| ------------------- | ------------------------------------------------------------------------------ |
| `AuthService`       | `register(...)`, `login(email, password)`, `refresh()`, `logout()`             |
| `UserService`       | `getProfile()`, `updateProfile(firstName, lastName, ?birthdate)`, `changePassword(current, new)` |
| `AccountService`    | `createAccount(typeName, ?guardianId)`, `addCoOwner(account, userId)`, `removeCoOwner(account, userId)`, `convertMinorToCurrent(account)`, `requestClosure(account)` |
| `DepositService`    | `makeDeposit(accountId, amount)`                                               |
| `WithdrawalService` | `makeWithdrawal(accountId, amount)`                                            |
| `TransferService`   | `initiateTransfer(fromAccountId, receiverAccountId, amount)`                   |
| `AdminService`      | `blockAccount(account, reason)`, `unblockAccount(account)`, `closeAccount(account)` |
| `AccountUserRepository` | `getRoleNameFor(user, account)`, `isOwner(...)`, `isGuardian(...)`, `isMinor(...)` |

All of these except `AdminService` act on the JWT-authenticated user (`Auth::shouldUse('api')`); `AdminService` reads the acting admin's ID from the `api` guard when blocking.

---

## <div id="verification">✅ Verification</div>

After [Getting Started](#getting-started), confirm the install end to end:

1.  **Migrations applied:**

    ```bash
    php artisan migrate:status
    ```

    Every migration should show as `Ran`.

2.  **Seeded reference data present:**

    ```bash
    php artisan tinker --execute="echo \App\Models\Type::pluck('name')->implode(', '), PHP_EOL, \App\Models\Role::pluck('name')->implode(', '), PHP_EOL;"
    ```

    Expected output contains `CURRENT, SAVINGS, MINOR` and `OWNER, GUARDIAN, MINOR`.

3.  **Routes registered:**

    ```bash
    php artisan route:list
    ```

    Expect `GET /` and `GET up` (plus framework routes); no `api/...` routes exist yet.

4.  **Server responds** (with `php artisan serve` running):

    ```bash
    curl -I http://127.0.0.1:8000/
    curl -I http://127.0.0.1:8000/up
    ```

    Both should return `HTTP/1.1 200 OK`.

5.  **Test suite passes:** see [Testing](#testing).

---

## <div id="testing">🧪 Testing</div>

```bash
php artisan test
```

Equivalent alternatives: `vendor/bin/phpunit`, or `composer test` (clears config cache, then runs `php artisan test`).

`phpunit.xml` runs tests against an in-memory SQLite database (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`), so tests never touch your development database.

Current coverage is only Laravel's two example tests — a feature test asserting `GET /` returns 200 and a unit test asserting `true` is `true`. There are no tests yet for the services, models, or business rules.

---

## <div id="current-state--known-limitations">⚠️ Current State & Known Limitations</div>

Factual notes from reading the code, so nobody is surprised:

-   **No HTTP API yet.** No `routes/api.php`, no concrete controllers, no form requests, no API resources. The welcome page is Laravel's default; there is no banking UI.
-   **Authorization is partial.** `users.is_admin` exists, but there is no middleware or policy checking it: `AdminService` does not verify the caller is an admin, `addCoOwner`/`removeCoOwner` do not verify the caller's role on the account, and `makeDeposit` allows depositing into any active account. A future HTTP layer must enforce these.
-   **Invitations are model-only.** Table, model, and token generation exist; nothing sends, accepts, or expires invitations.
-   **Fees and interest are not processed.** Type parameters and `is_fee` / `is_interest` flags exist, but no scheduled job or service charges monthly fees or pays interest. There are no console commands beyond Laravel's default `inspire`.
-   **Minor-account wiring is incomplete.** Creating a `MINOR` account attaches the adult creator as `OWNER` and the guardian as `GUARDIAN`; no code ever attaches a user with the `MINOR` role, which `convertMinorToCurrent` later looks for. That method also reads the minor's age as a property (`$minorUser->age`) while `User` defines an `age()` method, and it dereferences the guardian without a null check.
-   **String constants passed to foreign-key columns.** `AccountService` attaches pivot rows with `'role_id' => Role::OWNER` / `Role::GUARDIAN` (the strings `'OWNER'`/`'GUARDIAN'`) and converts accounts with `'type_id' => Type::CURRENT`, while `role_id`/`type_id` are integer foreign keys and `config/roles.php` / `config/types.php` record the intended numeric IDs. Expect these paths to need fixing (use the seeded IDs) before they run against a fresh database.
-   **`addCoOwner` return type mismatch.** It declares an `AccountUser` return but returns the related `User` model from the `users()` relation.
-   **Timestamp columns vs. disabled model timestamps.** `transfers`, `deposits`, `withdrawals`, and `invitations` have a `created_at` timestamp column and `blocked_accounts` has `blocked_at`, but those models set `$timestamps = false` and the services do not set these values explicitly — verify inserts on your database engine, since strict engines reject missing non-nullable timestamps.
-   **`UserFactory` is out of date.** It still sets a `name` attribute, but the `users` table has `username`, `first_name`, and `last_name` instead — fix the factory before using it to create users.
-   **No seeded user.** Seeders create only roles and account types; create users through `AuthService::register` (once exposed) or Tinker.

---

## <div id="troubleshooting">🛠 Troubleshooting</div>

-   **`No application encryption key has been specified`** — you skipped step 4: run `php artisan key:generate`.
-   **JWT errors such as `Secret is not set` when issuing tokens** — run `php artisan jwt:secret`; `JWT_SECRET` is not in `.env.example`.
-   **`Database file at path [...] does not exist`** (SQLite) — create it with `touch database/database.sqlite`, then re-run `php artisan migrate --seed`.
-   **`could not find driver`** — install/enable the PHP PDO extension for your database (`pdo_sqlite` or `pdo_mysql`) and restart the server.
-   **MySQL `Access denied` / `Unknown database`** — check `DB_USERNAME` / `DB_PASSWORD` in `.env` and that you created the database (`CREATE DATABASE e_bank ...`) before migrating.
-   **Account creation fails with a model-not-found error for `Type`** — the seeders were not run: `php artisan db:seed` (or `php artisan migrate:fresh --seed` to rebuild from scratch).
-   **`Vite manifest not found`** on the welcome page — run `npm install && npm run build`, or keep `npm run dev` running in another terminal.
-   **Port 8000 already in use** — start on another port: `php artisan serve --port=8001`.
-   **`Class "App\..." not found` after adding files** — run `composer dump-autoload`.
-   **Permission errors writing to `storage/` or `bootstrap/cache/`** — make sure your user can write to those directories, e.g. `chmod -R ug+rw storage bootstrap/cache` on Linux/macOS.
-   **`404` on `/api/...` URLs** — expected today: no API routes are registered (see [Routes & Service Surface](#routes--service-surface)).

---

## <div id="author">👤 Author</div>

Sami Regragui

---

## <div id="license">📄 License</div>

MIT, as declared in `composer.json`. (No separate `LICENSE` file is present in the repository yet.)

---

**Tech stack:** PHP 8.2 | Laravel 12 | tymon/jwt-auth | Eloquent ORM | SQLite (default) / MySQL | Vite 7 | Tailwind CSS 4 | PHPUnit 11
**Goal:** A service-layer banking domain — typed accounts, co-owners and guardians, limit-checked deposits, withdrawals and transfers — ready to be exposed through an HTTP API.
