# 🏦 E-Bank

A Laravel 12 JSON API that models bank accounts and account operations: Laravel Sanctum authentication, current / savings / minor account types, co-owners and guardians, deposits, withdrawals, transfers between accounts, and admin block / unblock / close operations, all guarded by daily and monthly limits, overdraft rules, and typed domain exceptions.

Business logic lives in the **service layer** (`app/Services/`); thin API controllers, form requests, and API resources in `app/Http/` expose it over HTTP under `/api`.

---

## 📋 Table of Contents

-   [Overview](#overview)
-   [Key Features](#key-features)
-   [Technologies Used](#technologies-used)
-   [Architecture & Data Model](#architecture--data-model)
-   [Project Structure](#project-structure)
-   [Getting Started](#getting-started)
-   [API Reference](#api-reference)
-   [Verification](#verification)
-   [Testing](#testing)
-   [Current State & Known Limitations](#current-state--known-limitations)
-   [Troubleshooting](#troubleshooting)
-   [Author](#author)
-   [License](#license)

---

## <div id="overview">🎯 Overview</div>

E-Bank is built around three account types — **CURRENT**, **SAVINGS**, and **MINOR** — each with its own overdraft limit, monthly fee, interest rate, and default transaction limits, seeded into the database. Users are linked to accounts through a pivot table carrying a role (**OWNER**, **GUARDIAN**, or **MINOR**) and a closure-consent flag, which enables co-owned accounts and guardian-supervised minor accounts.

**Main objectives implemented:**

-   Register and authenticate users with Laravel Sanctum personal access tokens; logout revokes the token used for the request.
-   Create accounts with a generated 24-character RIB and type-based default limits.
-   Move money with deposits, withdrawals, and account-to-account transfers inside database transactions, enforcing daily limits, monthly limits, overdraft limits, and guardian rules for minor accounts.
-   Let owners consent to account closure, convert a minor account to `CURRENT` once the minor is 18+ with guardian consent, and let admins block, unblock, and close accounts.
-   Fail with typed domain exceptions rendered as JSON with a stable `error_code` and HTTP status.

---

## <div id="key-features">🛠 Key Features</div>

**1. Authentication & User Profile (`AuthService`, `UserService`)**

-   Register with username, first/last name, email, password (hashed via Eloquent cast), and birthdate; returns the user plus a Sanctum bearer token (`201`).
-   Login by email/password issues a new Sanctum token per session; logout deletes only the current token, so other sessions stay signed in. Tokens do not expire unless `SANCTUM_TOKEN_EXPIRATION` (minutes) is set; responses include `expires_in` in seconds or `null`.
-   Invalid credentials raise `InvalidCredentialsException` (`INVALID_CREDENTIALS`, 401).
-   Read the authenticated profile, update first/last name and birthdate (omitting birthdate keeps the stored one), and change password after verifying the current one.
-   `User` uses Sanctum's `HasApiTokens`, hides password/remember token on serialization, and exposes `age()` / `isMinor()` helpers (minor = under 18).

**2. Account Creation & Ownership (`AccountService`)**

-   Create an account of a seeded type (`CURRENT`, `SAVINGS`, `MINOR`); balance starts at `0.00`, status defaults to `ACTIVE`, and daily/monthly limits are copied from the type defaults.
-   Generates a unique 24-character RIB: bank code `170` + 3-digit agency code + 16-digit account number + 2-digit key, retrying until unique.
-   A minor user cannot create any account (`MinorCannotCreateException`, 422); a `MINOR` account additionally requires an adult guardian (attached as `GUARDIAN`, creator as `OWNER`) and optionally the minor user (`minor_user_id`, attached as `MINOR`).
-   List your accounts and view one you belong to (non-members get `404`).
-   Add a co-owner (owner-only; rejected for minor accounts, for yourself, or if the user is already on the account) and remove a co-owner (owner-only; rejected if it would leave the account with no owner).
-   Convert a minor account to `CURRENT` once the minor is 18+ and the guardian has consented via the consent flag; the now-adult minor becomes an `OWNER`.
-   Request closure: an owner (or guardian, for the conversion consent) sets their `accept_closure` pivot flag to `true` (once only).

**3. Deposits (`DepositService`)**

-   Any authenticated user may deposit into an `ACTIVE` account; the deposit row records sender, account, amount, and `is_interest = false`.
-   Enforces the account's daily transaction limit against the sum of today's deposits.
-   Balance increment and deposit record happen in one database transaction with the account row locked (`lockForUpdate`).

**4. Withdrawals (`WithdrawalService`)**

-   Withdraw from an `ACTIVE` account the user belongs to; records `is_fee = false`.
-   On a minor account, only the guardian may withdraw (`GuardianRequiredException`, 403).
-   Daily limit counts today's completed outgoing transfers **plus** today's withdrawals.
-   Monthly withdrawal count limit from the account (a limit of `0` means unlimited).
-   Overdraft rule: `balance - amount` must stay at or above `-overdraft_limit` of the account type.

**5. Transfers (`TransferService`)**

-   Transfer between two `ACTIVE` accounts; the sender must belong to the source account, and source and destination must differ (`SameAccountTransferException`, 422).
-   Same guardian, monthly-limit, and overdraft checks as withdrawals (monthly limit counts completed outgoing transfers; the transfer daily limit counts today's completed outgoing transfers).
-   Both account rows are locked in id order inside one transaction and all checks re-run against the locked rows; the transfer is created as `PENDING`, then completed in that transaction: source decremented, destination incremented, status set to `COMPLETED` (`FAILED` exists as a status constant but no code sets it).

**6. Beneficiaries (`BeneficiaryController`)**

-   Full CRUD over your own saved beneficiaries (`name`, `rib` unique per user, optional `bank_name`); another user's beneficiary returns `404`, never `403`, so existence is not leaked.
-   A transfer may name `beneficiary_id` instead of `receiver_account_id` (exactly one of the two); the beneficiary is resolved to a local account by RIB, and a beneficiary with no local account returns `404`.
-   `GET /accounts/{id}/balance` returns the current balance, and `GET /accounts/{id}/history` merges deposits, withdrawals, and incoming/outgoing transfers newest-first with signed amounts (credit positive, debit negative).

**7. Admin Operations (`AdminService`, `admin` middleware)**

-   Admin endpoints require an authenticated user with `is_admin = true` (there is no endpoint to grant it; set it in the database/Tinker — see [Getting Started](#getting-started)).
-   List all accounts; block an `ACTIVE` account with a reason (status `BLOCKED`, a `blocked_accounts` row records admin, reason, `blocked_at`, `fee_failed = false`); unblock a `BLOCKED` account (status `ACTIVE`, blocked record deleted).
-   Close an account only when it is not already closed, the balance is exactly zero (`NonZeroBalanceException`, 422), and every owner has consented (`PendingClosureConsentException`, 422); status becomes `CLOSED`.

**8. Typed Domain Exceptions (`app/Exceptions/`)**

-   A base `AppException` carrying a message, a stable string error code, and an HTTP status, rendered for `/api/*` as `{"message": ..., "error_code": ...}` (see `bootstrap/app.php`, which also renders unauthenticated, invalid-token, and not-found errors in the same shape).
-   16 specific exceptions grouped under `Account/`, `Auth/`, and `Transfer/` — e.g. `DAILY_LIMIT_EXCEEDED` (422), `INSUFFICIENT_BALANCE` (422), `UNAUTHORIZED_ACCESS` (403), `ACCOUNT_NOT_ACTIVE` (403), `GUARDIAN_REQUIRED` (403).
-   Three are defined but not thrown anywhere yet: `AccountBlockedException`, `MaxWithdrawalsExceededException`, `OverdraftExceededException`.

**9. Reference Data & Invitations Model**

-   Seeders create the three roles (`OWNER`, `GUARDIAN`, `MINOR`) and three account types with their financial parameters (see the table in [Architecture & Data Model](#architecture--data-model)); `config/roles.php` and `config/types.php` also record their expected IDs and defaults.
-   An `Invitation` model and table exist (sender, account, email, unique token auto-generated as a 60-character random string on creation), but no service or route uses invitations yet.

---

## <div id="technologies-used">💻 Technologies Used</div>

Exact versions are taken from `composer.json` and `package.json` (caret ranges as declared there).

**Backend (Composer)**

-   **PHP** `^8.2`
-   **Laravel Framework** `^12.0`
-   **laravel/sanctum** `^4.0` — personal access token authentication (`auth:sanctum`)
-   **Laravel Tinker** `^2.10.1` — REPL for inspecting models/data

**Frontend build tooling (npm, devDependencies only)**

-   **Vite** `^7.0.7` with **laravel-vite-plugin** `^2.0.0`
-   **Tailwind CSS** `^4.0.0` with **@tailwindcss/vite** `^4.0.0`
-   **Axios** `^1.11.0`, **Concurrently** `^9.0.1` (used by the `composer dev` script)

The only web page is Laravel's default welcome view at `GET /`; the banking functionality is the JSON API.

**Development & testing (Composer require-dev)**

-   **PHPUnit** `^11.5.50`, **Mockery** `^1.6`, **Faker** `^1.23`
-   **Laravel Pint** `^1.24` (code style), **Laravel Pail** `^1.2.2` (log tailing), **Laravel Sail** `^1.41` (Docker dev environment, not required), **Collision** `^8.6`

**Database**

-   **SQLite** by default (`.env.example` sets `DB_CONNECTION=sqlite`); MySQL connection is configured in `config/database.php` and shown as commented placeholders in `.env.example`.

---

## <div id="architecture--data-model">🏗 Architecture & Data Model</div>

### Layers

```
routes/api.php          30 JSON endpoints under /api (see API Reference)
routes/web.php          GET / (default Laravel welcome Blade view)
                        + GET /up health endpoint (bootstrap/app.php)
        │
app/Http/Controllers/Api/  Auth, Profile, Account, Transaction,
                        Beneficiary, AdminAccount controllers (thin; call services)
app/Http/Requests/      Validation (register/login/profile/password,
                        account, co-owner, amount, transfer, beneficiary, block)
app/Http/Resources/     JSON shapes (User, Account, AccountUser,
                        Deposit, Withdrawal, Transfer, Beneficiary, BlockedAccount)
app/Http/Middleware/    ForgetCachedJwtUser (prepended to the api group;
                        clears cached guards so each request authenticates
                        from its own Sanctum bearer token),
                        EnsureUserIsAdmin (alias: admin)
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
config/                 auth.php (web session + api Sanctum guards),
                        sanctum.php, cors.php, roles.php, types.php + defaults
```

Services that need the current user call `Auth::shouldUse('api')` (the `api` guard uses the Sanctum driver). Money-moving operations run in `DB::transaction(...)` with `lockForUpdate()` on the account row(s) — transfers lock both accounts in id order — and re-check balance/limits against the locked rows, so concurrent operations cannot both pass a balance check. Domain, authentication, and not-found errors on `/api/*` are rendered as `{"message", "error_code"}` JSON in `bootstrap/app.php`; validation errors use Laravel's default `422` shape (`message` + `errors`).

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
| `User`           | `users`            | `username` (unique), `first_name`, `last_name`, `email` (unique), `password`, `birthdate`, `is_admin` | belongsToMany `Account` via `account_users`; hasMany beneficiaries, transfers/deposits/withdrawals/invitations sent; hasMany `BlockedAccount` as admin |
| `Account`        | `accounts`         | `RIB` (unique, 24 chars), `balance`, `daily_transaction_limit`, `monthly_withdrawal_limit`, `status` (`ACTIVE`/`BLOCKED`/`CLOSED`), `type_id` | belongsTo `Type`; belongsToMany `User`; hasOne `BlockedAccount`; hasMany deposits, withdrawals, invitations, incoming/outgoing transfers |
| `Type`           | `types`            | `name` (unique), `overdraft_limit`, `monthly_fee`, `interest_rate`, `default_daily_transaction_limit`, `default_monthly_withdrawal_limit` | hasMany `Account` |
| `Role`           | `roles`            | `name` (unique): `OWNER` / `GUARDIAN` / `MINOR`                            | hasMany `AccountUser` |
| `AccountUser`    | `account_users`    | composite PK (`user_id`, `account_id`), `role_id`, `accept_closure`, timestamps | Pivot model; belongsTo `User`, `Account`, `Role` |
| `BlockedAccount` | `blocked_accounts` | PK `account_id`, `admin_id` (nullable), `blocked_at`, `reason`, `fee_failed` | belongsTo `Account`, belongsTo `User` as admin |
| `Transfer`       | `transfers`        | `sender_id`, `sender_account_id`, `receiver_account_id`, `amount`, `status` (`PENDING`/`COMPLETED`/`FAILED`), `created_at` | belongsTo sender `User`, sender/receiver `Account` |
| `Deposit`        | `deposits`         | `sender_id` (nullable), `account_id`, `amount`, `is_interest`, `created_at` | belongsTo sender `User`, `Account` |
| `Withdrawal`     | `withdrawals`      | `user_id` (nullable), `account_id`, `amount`, `is_fee`, `created_at`       | belongsTo `User`, `Account` |
| `Beneficiary` | `beneficiaries` | `user_id`, `name`, `rib` (unique per user), `bank_name` | belongsTo `User`; transfers resolve it to a local `Account` by RIB |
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
│   ├── Http/
│   │   ├── Controllers/Api/    # Auth, Profile, Account, Transaction,
│   │   │                       # Beneficiary, AdminAccount controllers
│   │   ├── Middleware/         # ForgetCachedJwtUser (api group), EnsureUserIsAdmin (admin)
│   │   ├── Requests/           # Form-request validation
│   │   └── Resources/          # JSON response shapes
│   ├── Models/                 # User, Account, Type, Role, AccountUser (pivot),
│   │                           # BlockedAccount, Transfer, Deposit, Withdrawal, Beneficiary, Invitation
│   ├── Providers/
│   │   └── AppServiceProvider.php
│   ├── Repositories/
│   │   └── AccountUserRepository.php
│   └── Services/               # Auth, User, Account, Deposit, Withdrawal,
│                               # Transfer, Admin services (all business logic)
├── bootstrap/
│   ├── app.php                 # Routing (web + api + console + /up), admin
│   │                           # middleware alias, JSON exception rendering
│   └── providers.php
├── config/                     # Laravel defaults + auth.php (Sanctum api guard),
│                               # sanctum.php, cors.php, roles.php, types.php
├── database/
│   ├── factories/UserFactory.php
│   ├── migrations/             # users/cache/jobs defaults + types, accounts, roles,
│   │                           # account_users, blocked_accounts, transfers,
│   │                           # deposits, withdrawals, invitations,
│   │                           # personal_access_tokens, beneficiaries
│   └── seeders/                # DatabaseSeeder → RoleSeeder + TypeSeeder
├── public/                     # index.php front controller, favicon, robots.txt
├── resources/
│   ├── css/app.css             # Tailwind entry
│   ├── js/app.js               # Vite entry (imports bootstrap.js / Axios setup)
│   └── views/welcome.blade.php # Default Laravel welcome page
├── routes/
│   ├── api.php                 # 24 JSON API endpoints (see API Reference)
│   ├── web.php                 # GET / → welcome view (only web route)
│   └── console.php             # Default `inspire` Artisan command
├── storage/                    # app/, framework/, logs/ (runtime, git-ignored content)
├── tests/
│   ├── Feature/ApiTest.php     # API flows: auth, operations, minor, admin
│   ├── Feature/ExampleTest.php # GET / returns 200
│   └── Unit/ExampleTest.php    # assertTrue(true)
├── docs/                       # openapi.yaml + E-Bank.postman_collection.json
├── .env.example                # Environment template (SQLite default, FRONTEND_URL)
├── composer.json               # PHP ^8.2, Laravel ^12.0, laravel/sanctum ^4.0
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
-   **Node.js + npm** — only needed to build the Vite/Tailwind assets for the welcome page; the JSON API does not need them. No Node version is pinned in `package.json` (no `engines` field); Vite 7 requires Node `^20.19.0 || >=22.12.0`, so use a current LTS in that range.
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

> Note: `composer.json` requires `laravel/sanctum`; if your checkout's `composer.lock` predates that requirement, run `composer update laravel/sanctum` once to regenerate the lock file before installing.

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

### 4. Generate the application key

```bash
php artisan key:generate
```

`key:generate` fills `APP_KEY` in `.env`. Sanctum tokens need no extra secret: they are stored hashed in `personal_access_tokens` (created by the migrations in step 5). Optionally set `SANCTUM_TOKEN_EXPIRATION` (minutes) and `FRONTEND_URL` (comma-separated browser origins allowed by `config/cors.php`, default includes the AlMadar UI on `http://localhost:5173`).

### 5. Run migrations and seeders

```bash
php artisan migrate --seed
```

This creates all tables and seeds the three roles and three account types. Seeding is required: account creation looks the account type and roles up by name, so it fails on an unseeded database. No user account is seeded; register through the API.

To make a registered user an admin (required for `/api/admin/*`):

```bash
php artisan tinker --execute="\App\Models\User::where('email', 'you@example.com')->update(['is_admin' => true]);"
```

### 6. Link storage (standard Laravel step)

```bash
php artisan storage:link
```

No file-upload code exists yet, but this creates the usual `public/storage` symlink so the setup matches a standard Laravel install.

### 7. Install and build frontend assets (welcome page only)

```bash
npm install
npm run build
```

`npm run build` compiles `resources/css/app.css` and `resources/js/app.js` through Vite/Tailwind into `public/build/`. Alternatively, run `npm run dev` in a second terminal for hot-reloading while you work on the welcome page. Skip this step if you only use the API.

### 8. Start the development server

```bash
php artisan serve
```

Then open:

-   **API base:** http://127.0.0.1:8000/api — see [API Reference](#api-reference).
-   **App:** http://127.0.0.1:8000 — Laravel's default welcome page (the only web route).
-   **Health check:** http://127.0.0.1:8000/up — should return a successful response.

To use another port: `php artisan serve --port=8001` (and update `APP_URL` to match).

> **Shortcut note:** `composer.json` defines a `setup` script (`composer setup`) that installs dependencies, copies `.env`, generates the app key, migrates, and builds assets — but it does **not** run the seeders, so the manual steps above are the complete path. A `composer dev` script also exists; it runs the web server, queue listener, Pail log tail, and Vite together via Concurrently.

---

## <div id="api-reference">🔌 API Reference</div>

Base URL: `http://127.0.0.1:8000/api`. Send and accept JSON. Protected endpoints need the header `Authorization: Bearer <token>` with a Sanctum token from register/login. Full machine-readable documentation: [`docs/openapi.yaml`](docs/openapi.yaml) (OpenAPI 3.0) and [`docs/E-Bank.postman_collection.json`](docs/E-Bank.postman_collection.json) (import into Postman, set `base_url` and `token`). Successful responses wrap the payload in `data` (except the two `message`-only responses). Money fields are decimal strings (e.g. `"1000.00"`).

### Endpoints

| Method | Path | Auth | Body / notes | Success |
| ------ | ---- | ---- | ------------ | ------- |
| `POST` | `/auth/register` | — | `username`, `first_name`, `last_name`, `email`, `password` (min 8), `birthdate` (`YYYY-MM-DD`) | `201` user + token |
| `POST` | `/auth/login` | — | `email`, `password` | `200` user + token |
| `POST` | `/auth/logout` | bearer | — | `200` message |
| `GET` | `/profile` | bearer | — | `200` user |
| `PUT`/`PATCH` | `/profile` | bearer | `first_name`, `last_name`, optional `birthdate` | `200` user |
| `PUT` | `/profile/password` | bearer | `current_password`, `password` (min 8, different) | `200` message |
| `GET` | `/accounts` | bearer | Accounts you belong to, with type | `200` list |
| `POST` | `/accounts` | bearer | `type` (`CURRENT`/`SAVINGS`/`MINOR`); `guardian_id` required for `MINOR`, optional `minor_user_id` | `201` account + members |
| `GET` | `/accounts/{id}` | bearer, member | Non-members get `404` | `200` account + members |
| `GET` | `/accounts/{id}/balance` | bearer, member | — | `200` balance |
| `GET` | `/accounts/{id}/history` | bearer, member | Deposits + withdrawals + transfers merged, signed amounts, newest first | `200` list |
| `POST` | `/accounts/{id}/co-owners` | bearer, owner | `user_id` | `201` membership |
| `DELETE` | `/accounts/{id}/co-owners/{userId}` | bearer, owner | Target must be an owner; last owner cannot be removed | `200` account |
| `POST` | `/accounts/{id}/convert-minor` | bearer, owner/guardian | Minor must be 18+, guardian consent set | `200` account |
| `POST` | `/accounts/{id}/request-closure` | bearer, owner/guardian | Sets your `accept_closure` consent (once) | `200` account |
| `GET` | `/accounts/{id}/deposits` | bearer, member | Newest first | `200` list |
| `POST` | `/accounts/{id}/deposits` | bearer | `amount` > 0; any authenticated user may deposit into an active account | `201` deposit + account |
| `GET` | `/accounts/{id}/withdrawals` | bearer, member | Newest first | `200` list |
| `POST` | `/accounts/{id}/withdrawals` | bearer, member | `amount` > 0; minor accounts: guardian only | `201` withdrawal + account |
| `GET` | `/accounts/{id}/transfers` | bearer, member | Incoming + outgoing, newest first | `200` list |
| `POST` | `/accounts/{id}/transfers` | bearer, member | Exactly one of `receiver_account_id` / `beneficiary_id`, `amount` > 0; atomic debit+credit | `201` transfer + both accounts |
| `GET` | `/beneficiaries` | bearer | Your saved beneficiaries | `200` list |
| `POST` | `/beneficiaries` | bearer | `name`, `rib` (unique per user), optional `bank_name` | `201` beneficiary |
| `GET` | `/beneficiaries/{id}` | bearer, owner | Other users' beneficiaries get `404` | `200` beneficiary |
| `PUT`/`PATCH` | `/beneficiaries/{id}` | bearer, owner | `name`, `rib`, optional `bank_name` | `200` beneficiary |
| `DELETE` | `/beneficiaries/{id}` | bearer, owner | — | `200` message |
| `GET` | `/admin/accounts` | bearer, admin | All accounts, with type | `200` list |
| `POST` | `/admin/accounts/{id}/block` | bearer, admin | `reason` | `200` blocked record + account |
| `POST` | `/admin/accounts/{id}/unblock` | bearer, admin | — | `200` account |
| `POST` | `/admin/accounts/{id}/close` | bearer, admin | Zero balance + all owners consented | `200` account |

Plus `GET /` (welcome page) and `GET /up` (health check) outside the API.

### Example session

```bash
# Register (returns data.token)
curl -s -X POST http://127.0.0.1:8000/api/auth/register \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"username":"sami","first_name":"Sami","last_name":"Regragui",
       "email":"sami@example.com","password":"<your-password>","birthdate":"2000-01-01"}'

TOKEN=<token-from-the-response>

# Create a current account, then deposit into it (use the returned account id)
curl -s -X POST http://127.0.0.1:8000/api/accounts \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"type":"CURRENT"}'

curl -s -X POST http://127.0.0.1:8000/api/accounts/1/deposits \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"amount":1000}'
```

### Errors

Domain/auth errors return `{"message": "...", "error_code": "..."}` — for example `401 INVALID_CREDENTIALS`, `401 UNAUTHENTICATED`, `403 UNAUTHORIZED_ACCESS`, `403 GUARDIAN_REQUIRED`, `404 NOT_FOUND` (including operations on a blocked/closed account, which is not `ACTIVE`), and `422` codes such as `DAILY_LIMIT_EXCEEDED`, `INSUFFICIENT_BALANCE`, `MONTHLY_WITHDRAWAL_LIMIT_REACHED`, `SAME_ACCOUNT_TRANSFER`, `MINOR_CANNOT_CREATE`, `NON_ZERO_BALANCE`, `PENDING_CLOSURE_CONSENT`. Validation failures return Laravel's `422` shape: `{"message": "...", "errors": {"field": ["..."]}}`.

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
    php artisan route:list --path=api
    ```

    Expect the 30 `/api/...` routes from the [API Reference](#api-reference).

4.  **Server responds** (with `php artisan serve` running):

    ```bash
    curl -I http://127.0.0.1:8000/
    curl -I http://127.0.0.1:8000/up
    curl -s http://127.0.0.1:8000/api/profile -H 'Accept: application/json'
    ```

    The first two should return `HTTP/1.1 200 OK`; the profile call without a token should return `401` with `"error_code":"UNAUTHENTICATED"`.

5.  **Test suite:** see [Testing](#testing).

---

## <div id="testing">🧪 Testing</div>

```bash
php artisan test
```

Equivalent alternatives: `vendor/bin/phpunit`, or `composer test` (clears config cache, then runs `php artisan test`).

`phpunit.xml` runs tests against an in-memory SQLite database (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`), so tests never touch your development database. `tests/Feature/ApiTest.php` seeds roles/types and covers register/login/logout (Sanctum token revocation), beneficiaries CRUD + transfer by beneficiary, balance/history, insufficient-funds rejection, deposit/withdrawal/transfer, co-owner authorization, minor-account guardian rules and conversion, and admin block/unblock/close. Laravel's two example tests are also present.

---

## <div id="current-state--known-limitations">⚠️ Current State & Known Limitations</div>

Factual notes from reading the code, so nobody is surprised:

-   **Banking UI is a separate repo.** The only web page here is Laravel's default welcome view; the AlMadar Bank client interface (`e-banking-ui`) consumes this API. CORS allows `http://localhost:5173` / `:8080` by default (`FRONTEND_URL` adds origins).
-   **Invitations are model-only.** Table, model, and token generation exist; nothing sends, accepts, or expires invitations, and there is no invitation endpoint.
-   **Fees and interest are not processed.** Type parameters and `is_fee` / `is_interest` flags exist, but no scheduled job or service charges monthly fees or pays interest. There are no console commands beyond Laravel's default `inspire`.
-   **No password reset or email verification endpoints**, although the default tables/columns exist. Admin rights can only be granted directly in the database (see Getting Started).
-   **Deposits are open:** any authenticated user may deposit into any `ACTIVE` account (existing domain rule). Withdrawals/transfers require membership, co-owner management requires ownership, and admin endpoints require `is_admin`.
-   **Daily-limit accounting differs by operation** (existing rules): deposits count today's deposits, withdrawals count today's withdrawals + outgoing transfers, transfers count today's outgoing transfers.
-   **Money math uses PHP floats** in the services over `decimal(12,2)` columns; amounts are validated as positive numbers, but there is no integer-cents/BCMath arithmetic.
-   **Bonus items not implemented:** notifications, account statements (PDF/email), transfer fees, and scheduled interest/fee processing were not added; the already-present limits, blocking, co-owners, and minor/guardian rules are kept as they were.
-   **Lists are not paginated** (`/accounts`, transaction histories, `/admin/accounts` return everything).
-   **No seeded user.** Seeders create only roles and account types; register through `POST /api/auth/register`.

---

## <div id="troubleshooting">🛠 Troubleshooting</div>

-   **`No application encryption key has been specified`** — you skipped step 4: run `php artisan key:generate`.
-   **`401 UNAUTHENTICATED` with a token you just received** — check the `Authorization: Bearer <token>` header and that migrations ran (`personal_access_tokens` table); a token revoked by logout or past `SANCTUM_TOKEN_EXPIRATION` must be replaced by logging in again.
-   **Browser client blocked by CORS** — add its origin to `FRONTEND_URL` in `.env` (comma-separated) and clear config cache (`php artisan config:clear`).
-   **`Database file at path [...] does not exist`** (SQLite) — create it with `touch database/database.sqlite`, then re-run `php artisan migrate --seed`.
-   **`could not find driver`** — install/enable the PHP PDO extension for your database (`pdo_sqlite` or `pdo_mysql`) and restart the server.
-   **MySQL `Access denied` / `Unknown database`** — check `DB_USERNAME` / `DB_PASSWORD` in `.env` and that you created the database (`CREATE DATABASE e_bank ...`) before migrating.
-   **Account creation fails with a model-not-found error for `Type`/`Role`** — the seeders were not run: `php artisan db:seed` (or `php artisan migrate:fresh --seed` to rebuild from scratch).
-   **`403 UNAUTHORIZED_ACCESS` on `/api/admin/...`** — your user does not have `is_admin = true`; grant it via Tinker as shown in Getting Started.
-   **`Vite manifest not found`** on the welcome page — run `npm install && npm run build`, or keep `npm run dev` running in another terminal. The API does not need Vite.
-   **Port 8000 already in use** — start on another port: `php artisan serve --port=8001`.
-   **`Class "App\..." not found` after adding files** — run `composer dump-autoload`.
-   **Permission errors writing to `storage/` or `bootstrap/cache/`** — make sure your user can write to those directories, e.g. `chmod -R ug+rw storage bootstrap/cache` on Linux/macOS.

---

## <div id="author">👤 Author</div>

Sami Regragui

---

## <div id="license">📄 License</div>

MIT, as declared in `composer.json`. (No separate `LICENSE` file is present in the repository yet.)

---

**Tech stack:** PHP 8.2 | Laravel 12 | Laravel Sanctum | Eloquent ORM | SQLite (default) / MySQL | Vite 7 | Tailwind CSS 4 | PHPUnit 11
**Goal:** A JSON banking API — typed accounts, co-owners and guardians, limit-checked deposits, withdrawals and transfers — over a service-layer domain with typed exceptions.
