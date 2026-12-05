# API Development practical: presentation and testing guide

## What the activity asks

The lecturer asks you to extend MLMS with REST endpoints that other software can call. Unlike the existing pages, an API responds with JSON and HTTP status codes. The activity has nine tasks: REST routes/methods; customer and firm registration; authentication/authorization; loan applications and loan management; disbursement and repayment; credit scoring; security; Postman tests; and developer documentation.

The assignment language options include PHP, so this implementation stays in the existing PHP MVC project. The implemented slice includes firm/customer onboarding, Bearer-token authentication, firm-scoped customer CRUD, and an educational affordability scoring endpoint. Loan application, approval, disbursement, and repayment lifecycle endpoints are not yet implemented.

## Presentable endpoint slice

| Method | Endpoint | Access | Purpose |
|---|---|---|---|
| GET | `/api/health` | Public | API health response |
| POST | `/api/auth/login` | Public | Validate email/phone and password; return an 8-hour Bearer token |
| POST | `/api/auth/logout` | Bearer token | Revoke the current token |
| POST | `/api/firms` | Unassigned platform Super Admin | Register a platform-managed firm (not ordinary self-service firm registration) |
| POST | `/api/customers` | Public | Customer self-signup; customer chooses firms after login |
| POST | `/api/firms/{firmId}/customers` | Manager of that firm | Create a pending-KYC directory record |
| GET | `/api/customers` | Firm staff | List records in that staff member's firm only |
| GET | `/api/customers/{id}` | Firm staff | Read one record in that firm |
| PUT | `/api/customers/{id}` | Manager or Super Admin | Replace the customer record (send every required field) |
| PATCH | `/api/customers/{id}` | Manager or Super Admin | Update selected fields; omitted fields keep their current values |
| DELETE | `/api/customers/{id}` | Manager or Super Admin | Delete a customer, subject to database relationships |
| POST | `/api/customers/{id}/credit-score` | Firm staff in the customer's firm | Calculate an educational affordability estimate (not loan approval) |

Responses have a `data` or `error` object. Expected status codes are `200` success, `201` created, `204` deleted, `400` malformed JSON, `401` missing/invalid token, `403` role/firm restriction, `404` unknown route/record, `409` database uniqueness/relationship conflict, and `422` invalid fields. The token is returned at login only; the database stores its SHA-256 digest and expiry.

### Example requests

Health:

```http
GET /api/health
```

```json
{"data":{"status":"ok"}}
```

Login:

```http
POST /api/auth/login
Content-Type: application/json
```

```json
{"identifier":"manager@example.test","password":"your-manager-password"}
```

Copy the returned `data.token` into Postman's Bearer Token authorization. Do not publish or commit real tokens.

Register a firm (unassigned platform Super Admin account only; ordinary firm registration still uses the browser form):

```json
{"legal_name":"Urugero Finance Ltd","registration_number":"RDB-CLASS-001","email":"office@example.test","address":"Kigali, Gasabo","phone":"+250781234567"}
```

Register a customer account (public self-signup; no Bearer token required):

```json
{"name":"Aline Uwase","email":"aline@example.test","phone":"+250788123456","nid":"1199580023456789","dob":"1995-08-21","physicalAddress":"Kigali, Kicukiro","password":"class-only-password"}
```

Patch one field:

```json
{"phone":"+250788654321"}
```

Base URL for PHP's built-in server is `http://127.0.0.1:8000`. For PHP's built-in server, the API URL format is `http://127.0.0.1:8000/api.php/api/...`. A production web server can rewrite `/api/*` to `api.php` to provide clean URLs.

## Run it

1. Open a terminal in the repository and start the site: `php -S 127.0.0.1:8000 -t app`.
2. Apply the Phase 1 and customer portal migrations. They now also create the `api_tokens` table: `psql -h localhost -U postgres -d money_Lending_Db -v ON_ERROR_STOP=1 -f app/database/phase1.sql` followed by `psql -h localhost -U postgres -d money_Lending_Db -v ON_ERROR_STOP=1 -f app/database/customer_portal.sql`.
3. Register a firm in the existing browser app. This creates its first Super Admin.
4. The API does not create a Manager account over HTTP. Provision one through `MLMS_MANAGER_PASSWORD='a-long-class-password' php app/console/create_manager.php FIRM_ID manager@example.test +250781234568`. For class work, use throwaway credentials. A Manager is allowed to manage customers; a Super Admin can administer existing customer records.
5. Import `app/api/postman_collection.json` into Postman. Set `baseUrl` to `http://127.0.0.1:8000` for the PHP built-in server. Set the Manager email/password, firm ID, and `runSuffix` to valid values before a run. Customer signup is public and creates the personal account; Manager login stores `managerToken` for firm directory actions. Run health, signup, login, customer create/list/get/patch/score/delete cases.
6. Open Swagger UI at `http://127.0.0.1:8000/swagger.php`. The UI loads `app/api/openapi.yaml`; use **Authorize** to enter a Manager Bearer token before trying protected routes. Swagger UI's JavaScript and CSS load from unpkg, so the browser needs internet access to render the interactive UI.

## Postman walk-through

The collection includes health, invalid-login, Manager login, no-token rejection, customer creation, list, get, patch, delete, and token logout. A duplicate customer request demonstrates `409`; change NID, email and phone if rerunning after cleanup. The create request stores its record ID for later requests. The logout request revokes the token, so log in again before running protected requests afterward.

For a five-minute live presentation:

1. Explain API vs page: pages return HTML; the API returns JSON/status codes.
2. Call health in Postman.
3. Sign in as Manager and point out the opaque token and stored role.
4. Call list before and after creating a customer; show JSON and `201`.
5. Try the same request with no token (`401`), a Customer token against the staff directory (`403`), and a duplicate NID (`409`).
6. Patch a phone number, retrieve the updated record, then delete it (`204`).
7. Call the credit-score endpoint and explain that its score is an educational estimate. Point to the OpenAPI spec; loan applications, disbursements, and repayments remain future work.

## Security concepts to describe

API passwords are hashed with PHP's `password_hash`; SQL uses PDO prepared statements; login attempts reuse the database limiter; tokens are generated with cryptographic random bytes, stored only as SHA-256 hashes and expire after eight hours; logout revokes a token; roles and firm scope come from the authenticated database account, never request fields; inputs are validated; JSON errors avoid SQL details; POST/PATCH/DELETE require a Bearer identity; secrets and tokens should not be put in source control. For a public deployment, use HTTPS, key rotation, rate controls by IP/account, stronger token scopes, audit logging and reviewed lifecycle policies.

## Credit scoring formula

`CreditScoringService` calculates a 300–850 estimate: 300 base points, up to 200 affordability points, up to 150 employment stability points, and 200 points when staff have marked KYC verified. Affordability ratio is `max(0, income - expenses - monthly debt payments) / income`; it earns 200 points at a ratio of 50% or more, scaled linearly below 50%. Employment earns up to 150 points over 24 months. Grades are A (750–850), B (650–749), C (550–649), and D (300–549). Inputs are integer RWF. This is a transparent class-project illustration only, not a lending approval or a validated/regulated score.

## Where the required services and access controls live

- `app/src/Services/AuthService.php`: checks login credentials, hashes passwords, issues API tokens, and provisions Managers.
- `app/src/Models/ApiToken.php`: stores token hashes, checks expiry/revocation, and revokes tokens.
- `app/src/Controllers/ApiController.php`: extracts the authenticated user, routes API calls, and enforces role/firm restrictions for each operation.
- `app/src/Services/CustomerService.php`: applies staff and firm authorization rules to customer directory actions.
- `app/src/Services/CreditScoringService.php`: validates score inputs, confirms the customer belongs to the caller's firm, applies the formula, and returns score components.
- `app/src/Core/HttpException.php`: carries HTTP authorization and not-found status codes.

A Manager must be provisioned for the correct firm. The role and firm ID are stored on the user account; do not put a role in the Postman body. To create a Manager, run `MLMS_MANAGER_PASSWORD='a-long-class-password' php app/console/create_manager.php FIRM_ID manager@example.test +250781234568`. Then log in as that Manager at `POST /api/auth/login`; use the returned token and that same firm ID in `/api/firms/{firmId}/customers`. A token with another role or a different firm correctly receives `403`.

## What remains for full assignment credit

The document asks for loan applications/management, disbursement, repayment, credit scoring, security, testing and documentation. This project currently covers the API foundation, firm/customer registration and CRUD, authentication/authorization, and a documented educational scoring formula. Still to implement are loan/application schema and state transitions, approval separation, RWF disbursement, transactional repayment and immutable audit records, and broader API test coverage. The assignment does not specify every lender workflow rule; confirm those with the lecturer before presenting them as real policy.

## Suggested implementation sequence after today's presentation

1. Agree loan statuses, allowed transitions, roles, and repayment allocation.
2. Add loan applications and loans tables with constraints/foreign keys and a migration.
3. Add model/service/API-controller endpoints for applications and approval. Enforce that an approving Manager cannot disburse.
4. Add transactional disbursement and repayment endpoints, unique external references, RWF integer amounts, immutable entries and audit logging.
5. Extend scoring only when reliable repayment history exists; test score boundaries and missing inputs.
6. Expand the OpenAPI file and Postman collection with success and failure cases for every route.

## OOP flow for the API

`api.php` → `Application` → `ApiRequest` → `ApiController` → `AuthService` / `CustomerService` → models (`User`, `ApiToken`, `Firm`, `Customer`) → `Database`/PDO → `Response::json()`.

The existing browser MVC remains in place. The API reuses account, database, customer validation and firm-scoped customer service rules instead of making a second HTML interface. `ApiRequest` parses JSON and Bearer headers. `ApiController` maps HTTP method/path to an operation and status code. Services enforce business rules. Models encapsulate SQL. `Database` owns PDO. `Response` formats JSON. `openapi.yaml` documents the endpoint contract, and the Postman collection exercises it.

## Current API feature boundary

The PHP endpoints implement health, public customer signup, authentication, firm registration, Manager-scoped firm customer registration and CRUD, plus educational credit scoring. Roles and firm scope for protected actions come from the authenticated user record; a customer-role token cannot access the staff directory or scoring endpoint. Loan applications, disbursements, and repayments have no routes yet and should be presented as future work.
