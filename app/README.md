# MLMS — Phase 1 OOP MVC application

The MLMS application lives in `app/`. The independent PHP exercises at the repository root and in `basics/` remain separate classroom examples. MLMS supports shared authentication, firm onboarding, company customer management, and personal customer profiles with firm selection and KYC review. Loans, payments, accounting, credit scoring and document storage remain later phases.

## Run the site

Requires PHP 8.1+ with `pdo_pgsql` and `mbstring`, plus PostgreSQL.

```bash
cd /home/baraka/php-class-exercises
php -S 127.0.0.1:8002 -t app
```

Keep the terminal running and open **http://127.0.0.1:8002/**. The existing URLs `auth.php`, `customers_dashboard.php` and `customer_dashboard.php` still work.

Database settings are read by `Core/Database.php` from `config/database.php`. Private workstation credentials belong in the Git-ignored `app/config/database.local.php`, which returns an array:

```php
<?php
return ['DB_PASSWORD' => 'your-local-password'];
```

Keep that file readable only by your account (`chmod 600 app/config/database.local.php`). Nonempty `MLMS_DB_HOST`, `MLMS_DB_PORT`, `MLMS_DB_NAME`, `MLMS_DB_USER` and `MLMS_DB_PASSWORD` environment variables override local settings. `.env.example` lists their names; `.env` files are not automatically loaded. The defaults are PostgreSQL at `localhost:5432`, database `money_Lending_Db`, user `postgres`.

On a new database, run both additive migrations:

```bash
psql -h localhost -U postgres -d money_Lending_Db -v ON_ERROR_STOP=1 -f app/database/phase1.sql
psql -h localhost -U postgres -d money_Lending_Db -v ON_ERROR_STOP=1 -f app/database/customer_portal.sql
```

They create/use `mlms_phase1` within the existing database. PDO uses this schema through its connection search path. Existing wider-project tables in `public` are preserved and are not automatically imported. This OOP refactor does not rename database columns or require another data migration.

## Where the files moved

| Previous location / responsibility | Current location |
|---|---|
| Request handling mixed into `auth.php` | `src/Controllers/AuthController.php` |
| Authentication SQL and registration workflow | `src/Services/AuthService.php` and `src/Models/User.php`, `Firm.php`, `LoginAttempt.php`, `CustomerAccount.php` |
| Login and registration HTML from `auth.php` | `views/auth/index.php` |
| Request handling in `customers_dashboard.php` | `src/Controllers/CompanyCustomerController.php` |
| Staff customer permissions and CRUD orchestration | `src/Services/CustomerService.php` |
| Company dashboard HTML | `views/company/customers.php` |
| Request handling in `customer_dashboard.php` | `src/Controllers/CustomerPortalController.php` |
| Personal dashboard and firm selection workflow | `src/Services/CustomerPortalService.php` |
| Personal dashboard HTML | `views/customer/dashboard.php` |
| `models/customerModel.php` | `src/Models/Customer.php` |
| `models/customerPortalModel.php` | `src/Models/CustomerAccount.php` |
| PDO connection previously in `models/baseModel.php` | `src/Core/Database.php` |
| Abstract model contract previously in `models/baseModel.php` | `src/Models/BaseModel.php` |
| Global helpers and session setup in `bootstrap.php` | `src/Core/Session.php`, `Csrf.php`, `Request.php`, `Response.php`, `View.php` |
| Shared HTML head | `views/layouts/head.php` |
| Manager provisioning script logic | `src/Core/CreateManagerCommand.php`, launched by `console/create_manager.php` |

The old model files have been removed. The top-level page filenames remain tiny URL entry points; they contain no SQL, business rules or page templates. `customers.php` and `registerCustomer.php` remain compatibility redirects. `database/create_manager.php` forwards older terminal commands to the new CLI entry point. CSS/JavaScript remain in `assets/`. JavaScript is organized into `PageUI`, `AuthUI` and `CustomerDirectoryUI` classes for shared dialogs, authentication controls and the directory. Private configuration remains in `config/`, and migrations remain in `database/`.

## How a request works

```mermaid
flowchart LR
    Browser --> Entry[URL entry point]
    Entry --> App[Application]
    App --> Controller
    Controller --> Service
    Service --> Model
    Model --> PostgreSQL
    PostgreSQL --> Model
    Model --> Service
    Service --> Controller
    Controller --> View
    View --> Response
    Response --> Browser
```

1. A page such as `auth.php` loads `bootstrap.php` and asks the `Application` object to run its route.
2. `autoload.php` loads the required `MLMS\...` classes from `src/`; no Composer dependency is needed. `Application` starts `Session`, creates the request and security helpers, and chooses a controller.
3. The controller checks authentication, account type and the CSRF token for POST requests. It passes input to a service and receives data or a validation exception. A customer can never bypass routing to reach the company directory.
4. The service coordinates the operation and permissions. Models encapsulate prepared SQL statements, data validation and database transactions. All collaborators share the PDO connection supplied by the `Database` object; models do not open their own connections.
5. The controller returns a `Response`: either a redirect after a successful write or HTML rendered by `View`. Views receive data, escape output through `$this->e()`, and render CSRF fields through `$this->csrf()`. Templates contain presentation loops, not database queries or request processing.
6. `Response` sends the HTTP status, security/cache headers and body. A successful form submission redirects before rendering again, which prevents an ordinary page refresh from repeating that submission.

Only `Request` reads GET/POST values and only `Session` manages session state. The controllers use these objects instead of accessing PHP superglobals. Server error logs contain the exception class/code without submitted passwords, SQL parameter values, or NIDs.

## The two account flows

**Company:** register a firm → an initial Super Admin is created in a transaction → sign in through the common form → company customer directory. A Manager can create, view, edit, delete and review KYC; a Super Admin can view, edit, delete and review KYC; Accountant and Recovery Officer accounts can view. Recovery notes and staff administration screens remain deferred.

**Customer:** personal signup → common login → personal dashboard → complete profile → explicitly choose a firm and share the profile → a pending KYC customer record appears in that firm's directory. No role selector grants access: the stored role determines the destination. Selecting a firm is not a loan application or approval.

A personal account can connect to several firms. The selected firm persists in `customer_profiles.selected_firm_id`; each firm's customer record has its own KYC status and a link to the account through `customers.user_id`. Updating personal details updates linked firm records. Changes to name, NID or date of birth reset KYC to pending. Customers cannot set their own KYC status or choose another account ID. Existing staff-created records are never claimed automatically by matching an NID; controlled staff-assisted linking is a future feature.

A valid 16-digit number is only a format check, not government identity verification. Registration/license details are self-reported, not verified regulatory approval. New directories start empty and display only saved database records.

## Create a Manager account

After registering your firm, find its ID in PostgreSQL:

```sql
SELECT id, legal_name FROM mlms_phase1.firms;
```

Then provision a Manager from the terminal, replacing the ID, email and phone:

```bash
read -rsp 'Manager password (12–72 bytes): ' MLMS_MANAGER_PASSWORD
export MLMS_MANAGER_PASSWORD
php app/console/create_manager.php 1 manager@example.test +250781234567
unset MLMS_MANAGER_PASSWORD
```

Passwords are hashed with `password_hash()`. The CLI utility is unavailable through HTTP. Sign in as the Manager to register customers.

## OOP concepts to explain in class

| Concept | Where it appears |
|---|---|
| Encapsulation | `Customer` keeps attributes private; `Session` controls session state; `Database` owns its PDO connection. |
| Inheritance | `Customer extends BaseModel`; each concrete controller extends `Controller`. |
| Abstraction | `BaseModel` requires `save()`; `Controller` requires `handle(Request): Response`. |
| Polymorphism | `Application` invokes the same controller `handle()` contract for different account workflows. |
| Composition | Controllers receive `Database`, `Session`, `View` and `Csrf` objects; services use model objects. |
| Dependency injection | The existing PDO connection is passed to models/services rather than created inside them. |
| Separation of concerns | Controllers handle HTTP, services coordinate operations, models persist data, and views render HTML. |

Not every file needs a class: HTML templates, configuration arrays, SQL migrations and tiny startup scripts are appropriate support files in an OOP application.

## Checks and limits

```bash
find app -name '*.php' -exec php -l {} \;
node --check app/assets/app.js
bash tests/run_isolated.sh
```

The integration suite starts disposable PostgreSQL and PHP servers and checks CRUD, shared login, role enforcement, CSRF, firm isolation, profile updates, KYC resets, selection persistence and prevention of claiming an existing record. It uses PostgreSQL 18 binaries by default; set `MLMS_TEST_PGBIN` for another installed version. Tests require permission to bind localhost ports and do not change application data in your normal database.

CSV exports follow the visible directory filters and are Excel-compatible (not XLSX). Formula-like values and 16-digit IDs are prefixed to reduce formula execution/precision loss. PDF uses browser printing. Document selection is local-only, without uploaded or stored scans. “Remember device” remains unavailable.

This is a classroom Phase 1 foundation. Public production deployment still needs HTTPS, managed secrets, account verification, password recovery, staff provisioning, session expiry/revocation, durable audit logs, backups, reviewed retention rules and infrastructure abuse controls. The requested Tailwind CDN and pinned Lucide dependencies remain; bundle them and apply a CSP when deploying publicly.
