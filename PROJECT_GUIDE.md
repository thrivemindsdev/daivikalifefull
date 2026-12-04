# Daivika Store — Complete Maintenance & Onboarding Guide

Welcome to the **Daivika** (`daivikalife.com`) codebase! This guide is written for a Laravel developer taking over maintenance of this full-stack e-commerce platform.

Because the repository is large, deep-dive references are split into focused companion docs:
- **[docs/backend.md](docs/backend.md)** — Complete Laravel 12 routes, controllers, 20 models/tables, migrations, services, caching, and tests.
- **[docs/frontend.md](docs/frontend.md)** — Next.js 15 App Router pages, contexts, components, and React concepts explained via Laravel equivalents.
- **[docs/risks.md](docs/risks.md)** — Ranked High / Medium / Low security, performance, and technical-debt findings.

---

## 1. Project Overview

### Business Purpose & Main Features
**Daivika (by Zodimithra)** is an Indian D2C e-commerce store selling spiritual wearables and pooja essentials (Karungali malas, Rudraksha, crystals, bracelets, idols, etc.).
- **Customer Storefront:** Dynamic hero banners, themed product sections, multi-filter catalog (`category`, `subcategory`, `collection`, `size`, `price`, `discount`, `rating`, `inStock`), product variants/colors/textures, bulk quantity & `ProductGroup` pricing, promotional free gifts, server-validated coupons, India Post PIN code autofill, Razorpay full payment & partial-COD advance payment, guest order tracking, wishlist, product reviews & replies, back-in-stock SMS/Web Push alerts, and downloadable GST PDF invoices.
- **Multi-Vendor Fulfillment:** Nearest-vendor order routing based on Indian district coordinates (`IndiaDistricts`), per-vendor product/variant stock management, vendor order acceptance/rejection (with automatic re-routing), thermal 4×6 shipping label printing, and vendor sales report submissions.
- **Admin Dashboard & Marketing:** Full catalog/category/banner/size/group CRUD, order status & routing control, GST/invoice settings, shipping zones & rules, Meta Pixel + server-side Conversions API (CAPI) analytics, Web Push broadcasts, leads/newsletter inbox, and granular sub-user (`staff`) permissions.

### User Types & Roles (`User.role`)
1. **`user` (Customer):** Signs up via mobile number + SMS OTP (`POST /api/auth/send-otp` → `verify-otp`), logs in with mobile/email + password or OTP, manages profile/orders. (Guest checkout is also allowed without an account.)
2. **`vendor` (Vendor Partner):** Created by Admin via `/api/vendors`. Logs in with mobile + password on `/login` and is routed to `/vendor/dashboard`.
3. **`staff` (Sub-user):** Created by Admin via `POST /api/admin/users` (or promoted from `user`). Logs in with mobile + password to `/admin/dashboard`, restricted to the dashboard tab IDs stored in `User.permissions` (checked by `App\Services\Permissions`).
4. **`admin` (Full Administrator):** Authenticated via `ADMIN_EMAIL` / `ADMIN_PHONE` + `ADMIN_PASSWORD` from `backend/.env` on `/login` (which auto-creates/syncs the `admin` row in `User`), or any `User` toggled to `role = 'admin'`.

### Repository Folder Structure
This is a **hybrid single-repo layout** containing two active apps plus historical/migration directories:
- **Repository Root (`/`) — Next.js 15 Storefront & Dashboards:**
  - `app/` — Next.js App Router pages, layouts, `/api/[...path]` reverse proxy, `/uploads` server, `sitemap.js`, `robots.js`.
  - `components/` — Shared React UI components (`Navbar.jsx`, `CartDrawer.jsx`, `admin/`, `vendor/`, `reports/`, `help/`).
  - `context/` — Global React Context state (`AuthContext`, `CartContext`, `WishlistContext`, `AlertContext`, `ThemeContext`).
  - `hooks/` & `lib/` — Custom React hooks (`useMobileAuth`, `usePincodeLookup`, `useRouterShim`) and browser utilities (`gst.js`, `shipping-label.js`, `meta-pixel.js`, `report-export.js`).
  - `styles/` & `public/` — Global CSS and static public assets/uploads.
- **`backend/` — Laravel 12 API + Blade Storefront:**
  - `backend/app/` — Controllers (`Api/`, `StorePageController`, `SiteFilesController`), Models, Services, Support, Casts, View Composer.
  - `backend/routes/` — `api.php` (JSON API) and `web.php` (Laravel Blade storefront routes).
  - `backend/resources/views/` & `backend/public/` — Full Blade storefront + built dashboard bundles (`backend/public/dashboard/`).
  - `backend/database/` — Raw PostgreSQL migrations preserving the original Prisma table names/columns.
- **Tooling & Legacy:**
  - `tools/dashboards/` — `esbuild` script (`build.mjs`) that compiles the React Admin & Vendor dashboards into `backend/public/dashboard/` so Laravel can serve them without Next.js.
  - `tools/php-conversion/` — Playwright parity/E2E verification scripts comparing Next.js vs Laravel Blade.
  - `scripts/` — `backup-db.sh` and `restore-db.sh` for PostgreSQL.
  - `legacy-node-backend/` — **Unused** reference copy of the old Next.js API + Prisma backend.

> **Important Transition Note:** As documented in [PHP_CONVERSION.md](PHP_CONVERSION.md) and [GO_LIVE.md](GO_LIVE.md), a Laravel Blade replacement for the Next.js storefront has already been merged into `master`. Currently, the Next.js container proxies `/api/*` to Laravel, while `GO_LIVE.md` describes switching the domain directly to the Laravel container (port 8000) to retire Next.js. Always confirm which frontend container is receiving live traffic before deploying UI changes!

### Tech Stack & Exact Versions
Verified from `backend/composer.json`, `backend/composer.lock`, `package.json`, `package-lock.json`, `Dockerfile`, `backend/Dockerfile`, `docker-compose.yml`, and `docker-compose.local.yml`:
- **Backend Language & Framework:** PHP `^8.2` (`php:8.3-apache` in `backend/Dockerfile`), Laravel Framework `^12.0` (`v12.70.2`), `minishlink/web-push` `11.0.0`, `laravel/tinker` `2.11.1`, `laravel/pint` `^1.24`, `phpunit/phpunit` `^11.5.50`.
- **Frontend Language & Framework:** Node `20` (`node:20-alpine` in `Dockerfile`), Next.js `^15.1.0` (`15.5.28`), React & React DOM `^19.2.5` (`19.2.6`).
- **Frontend Libraries:** `framer-motion` `12.40.0`, `gsap` `3.15.0`, `recharts` `3.8.1`, `lucide-react` `^1.12.0`, `exceljs` `^4.4.0`, `jspdf` `^4.2.1`, `jspdf-autotable` `^5.0.7` (`react-router-dom` `^7.14.2` is listed in `package.json` but unused).
- **Database:** PostgreSQL (`postgres:16-alpine` in `docker-compose.local.yml`, `postgres:17-alpine` in `docker-compose.yml`).
- **Cache / Session / Queue (Laravel defaults in `backend/Dockerfile` & `.env.example`):**
  - Cache: `file` (`storage/framework/cache/data`) — Redis optional for multi-instance deployments.
  - Session: `array` (stateless JWT API).
  - Queue: `sync` (side effects use `app()->terminating()`).
- **External Services:** Razorpay (primary payments + webhooks), Cashfree (legacy verification/recovery), Cloudinary (image/video storage, with PostgreSQL `StoredImage` BYTEA fallback), MSG91 (DLT SMS OTP & restock alerts), India Post API (`api.postalpincode.in`), Meta Pixel & Conversions API (`graph.facebook.com/v19.0`), SMTP (`daivika_smtp` dynamic mailer), Web Push (VAPID).

---

## 2. Architecture & How the Two Apps Connect

### Request Flow Diagram
```text
Browser (https://daivikalife.com)
   │
   ├── Page Requests (/, /products, /checkout, /admin/dashboard ...)
   │      ▼
   │   Next.js Server (port 3000) ──► Renders HTML + Client React Bundle
   │
   └── API Requests (/api/*, with Authorization: Bearer <jwt> from localStorage)
          ▼
       Next.js Catch-All Proxy (app/api/[...path]/route.js)
          │  Forwards method, body, headers + X-Forwarded-For/Host/Proto
          │  Target: process.env.BACKEND_URL (e.g. http://127.0.0.1:8000 or http://backend:8000)
          ▼
       Laravel API (backend/, port 8000)
          │  routes/api.php ──► ApiController ──► Services ──► Eloquent / PDO
          ▼
       PostgreSQL (port 5432)
```
*(If Blade mode from `GO_LIVE.md` is active, the Browser talks directly to Laravel on port 8000 for both pages and `/api/*`.)*

### How Next.js Talks to Laravel & Base URLs
- **Browser → Next.js (`config.js`):** In the browser (`typeof window !== 'undefined'`), `API_BASE_URL` is hardcoded to relative `'/api'`. Every `fetch()` hits the Next.js server on the same origin.
- **Next.js → Laravel (`app/api/[...path]/route.js`, `app/sitemap.js`):** Reads runtime env `BACKEND_URL` (defaults to `http://127.0.0.1:8000`; Docker Compose sets `http://backend:8000`), forwards all HTTP methods (`GET`, `POST`, `PUT`, `PATCH`, `DELETE`, `HEAD`, `OPTIONS`), buffers the request body to include `Content-Length` (for PHP compatibility), preserves client IP in `x-forwarded-for`, and streams Laravel's response back.
- **Server-side SSR fallback (`config.js`):** Uses `NEXT_PUBLIC_API_BASE_URL || 'http://localhost:3000/api'`.

### End-to-End Authentication Flow (JWT, Not Cookies)
This project does **not** use Laravel Sanctum, Passport, session cookies, or NextAuth. It uses **stateless HS256 JWTs** (`backend/app/Support/Jwt.php`) compatible with the old Node backend (`JWT_SECRET`):
1. **Password Login (`POST /api/auth/login`):**
   - User submits `emailOrPhone` + `password` on `/login` (`app/(auth)/login/page.jsx` → `hooks/useMobileAuth.js` → `AuthContext.login()`).
   - Next.js proxy forwards to `AuthController::login()`.
   - Controller checks rate limits, checks `.env` admin credentials (`AuthService::envAdmin()` — auto-creates/updates the `admin` user row if matched), otherwise looks up `User` by normalized 10-digit Indian mobile (`User::findByMobile()`) or email and verifies bcrypt password (`User::matchPassword()`).
   - Returns `{ success: true, data: { _id, name, email, phone, role, permissions, avatar, token } }`.
2. **Customer OTP Signup / Login / Reset (`POST /api/auth/send-otp` → `verify-otp`):**
   - `send-otp` validates 10-digit Indian mobile, blocks admin/non-customer OTP login, generates a 6-digit OTP, stores `sha256("$phone:$otp:" . Jwt::secret())` in Laravel `Cache` for `OTP_EXPIRY_MINUTES` (default 5 min), and sends via MSG91 (or logs to `storage/logs/laravel.log` in non-production).
   - `verify-otp` verifies the hashed OTP, creates the `User` (for `signup`) or updates password (for `reset`), and returns the user + JWT.
3. **Frontend Storage & Subsequent Requests (`context/AuthContext.jsx`):**
   - Browser saves `token` in `localStorage.getItem('vaugun_token')` and syncs across tabs via the `storage` event.
   - On page load, `AuthProvider` calls `GET /api/auth/me` with `Authorization: Bearer <token>`.
   - On the server, `AuthService::user()` verifies the HS256 JWT signature & `exp` using `JWT_SECRET`, extracts `payload['id']`, and loads the `User` from PostgreSQL (role and permissions always come from the DB, never the token).

### CORS, CSRF, and Cookie/Domain Settings
- **CORS:** Not configured in Laravel (no `config/cors.php` needed) because the browser always calls `/api/...` on the same origin via `app/api/[...path]/route.js`.
- **CSRF:** `/api/*` routes in `routes/api.php` are stateless and have no CSRF middleware (`web` middleware is only on `routes/web.php`).
- **Cookies / Sessions:** `backend/Dockerfile` sets `SESSION_DRIVER=array`. Auth state is purely `Authorization: Bearer <token>` in `localStorage`.
- **Proxies:** `backend/bootstrap/app.php` sets `$middleware->trustProxies(at: '*')`.

---

## 3. Laravel Backend (Summary)

> **Full reference:** See **[docs/backend.md](docs/backend.md)** for all API & Web routes, controller methods, all 20 models/tables, migrations, services, caching, and test status.

Key architectural differences from a textbook Laravel app:
- **Catch-all routing (`backend/routes/api.php`):** 15 module prefixes route all subpaths and HTTP verbs into a controller extending `ApiController`, which manually dispatches based on HTTP method and path segments (`$this->seg(0)`).
- **`MultipartParser` (`backend/app/Support/MultipartParser.php`):** Parses `multipart/form-data` on `PUT`/`PATCH`/`DELETE` requests because PHP only populates `$_POST`/`$_FILES` for `POST`.
- **Prisma-compatible DB schema:** Tables are PascalCase (`"Product"`, `"Order"`, `"User"`), columns are camelCase (`createdAt`, `updatedAt`, `itemsList`), primary keys are string CUIDs (`Cuid::make()`), JSON uses `App\Casts\JsonValue`, and `BaseModel::toArray()` exposes `_id`. No SQL foreign keys exist.
- **No Laravel middleware/FormRequests/Policies/Queues:** Auth & `Permissions` checks live inside controllers; validation is inline; async work (emails, Web Push, restock SMS, Meta CAPI) runs in `app()->terminating()`.

---

## 4. Next.js Frontend (Summary)

> **Full reference:** See **[docs/frontend.md](docs/frontend.md)** for the complete page table, layouts, contexts, data fetching, styling, env vars, and Laravel-to-React comparisons.

Key takeaways for a Laravel developer:
- **App Router (`app/`):** Folders map to URLs; `(group)` folders organize layouts without affecting URLs.
- **Client-heavy rendering:** Almost all pages are `'use client'` components that render skeletons and fetch JSON from `/api/...` in `useEffect` (not SSR Blade-style data injection).
- **No Tailwind / React Query / Redux:** Uses plain `fetch()`, 5 React Contexts (`context/`), inline styles + `styles/globals.css`, and `hooks/useRouterShim.js` (wrapping `next/navigation` with React Router-like APIs).

---

## 5. Local Setup (Step by Step)

### Prerequisites
- PHP 8.2+ (8.3 recommended) with extensions: `pdo_pgsql`, `pgsql`, `gd` (with WebP/JPEG/AVIF), `mbstring`, `openssl`, `curl`, `intl`, `zip`, `bcmath`, `exif`
- Composer 2
- Node.js 20+ & npm
- PostgreSQL 14+ (or Docker for `docker-compose.local.yml`)

### Step 1: Start PostgreSQL
Option A — using the provided local Docker Compose file (`docker-compose.local.yml`):
```bash
docker compose -f docker-compose.local.yml up -d
```
This starts `postgres:16-alpine` on `localhost:5432` with DB `daivika_db`, user `daivika_user`, password `daivika_pass`.
Option B — use your own local PostgreSQL instance and create a database.

### Step 2: Install & Run the Laravel Backend (`backend/`)
```bash
cd backend
composer install
cp .env.example .env
# Edit backend/.env: set APP_ENV=local, APP_DEBUG=true, DATABASE_URL, JWT_SECRET, ADMIN_EMAIL, ADMIN_PASSWORD
php artisan key:generate
php artisan migrate
php artisan serve --port=8000
```
*Notes:*
- `php artisan storage:link` is **not** required because uploaded images go to Cloudinary or PostgreSQL (`StoredImage`), and static files live in `public/uploads/`.
- No queue worker (`queue:work`) is required locally because `QUEUE_CONNECTION=sync` and side effects run in `app()->terminating()`.
- Without MSG91 SMS env vars in `APP_ENV=local`, OTP codes are written to `backend/storage/logs/laravel.log`.

### Step 3: Install & Run the Next.js Frontend (Project Root)
In a new terminal at `/Users/apple/Sites/FinalDraft`:
```bash
npm install
cp .env.example .env.local
# Ensure .env.local has: BACKEND_URL=http://127.0.0.1:8000
npm run dev
```
Open **http://localhost:3000** (Next.js) or **http://127.0.0.1:8000** (Laravel Blade/API).

### Required Environment Variables

#### Next.js Root (`.env.local` for dev, `.env` / build args for Docker)
| Variable | Scope | Purpose |
|---|---|---|
| `BACKEND_URL` | Server runtime | Base URL of Laravel API (e.g. `http://127.0.0.1:8000` locally, `http://backend:8000` in Docker Compose). |
| `FRONTEND_URL` | Server runtime | Public site URL used for `metadataBase` in `app/layout.jsx`. |
| `NEXT_PUBLIC_SITE_URL` | Build-time (browser) | Canonical base URL used in `sitemap.js` and `robots.js`. |
| `NEXT_PUBLIC_API_BASE_URL` | Build-time (browser) | Fallback API base URL for SSR (`config.js`); browser uses relative `/api`. |
| `NEXT_PUBLIC_RAZORPAY_KEY_ID` | Build-time (browser) | Public Razorpay Key ID fallback for checkout (`checkout/page.jsx`). |
| `NEXT_PUBLIC_VAPID_PUBLIC_KEY` | Build-time (browser) | Public VAPID key for browser Web Push subscription (`Navbar.jsx`, `admin/dashboard`). |

#### Laravel Backend (`backend/.env`)
| Variable | Required? | Purpose |
|---|---|---|
| `APP_KEY` | **Required** | Laravel encryption key (`php artisan key:generate --show`). Container exits if empty. |
| `APP_ENV`, `APP_DEBUG`, `APP_URL` | **Required** | Environment mode (`local`/`production`), debug flag, and backend URL. |
| `DATABASE_URL` | **Required** | PostgreSQL connection string (`postgresql://USER:PASS@HOST:5432/daivika_db`). |
| `JWT_SECRET` | **Required** | HS256 signing secret (≥16 chars; 32+ recommended). Must match legacy Node secret to keep old tokens valid. |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `ADMIN_NAME`, `ADMIN_PHONE` | **Required in prod** | Built-in admin login credentials. In `production`, admin env login is disabled unless both email & password are set; in `local`, defaults to `admin@daivika.in` / `admin@123`. |
| `FRONTEND_URL` | **Required** | Public storefront URL for email links, `SiteUrl::base()`, sitemap, and robots.txt. |
| `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET` | **Required for payments** | Razorpay order creation, signature verification, and `/api/payment/webhook` verification. |
| `CASHFREE_APP_ID`, `CASHFREE_SECRET_KEY`, `CASHFREE_ENV` | Optional (legacy) | Only needed for legacy `/api/payment/cashfree-*` and `/api/admin/recover-pending-payments`. |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT` | Optional | Enables browser Web Push (`minishlink/web-push`). |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `ADMIN_NOTIFICATION_EMAIL` | Optional | Enables admin alert emails (`AdminNotifier`). |
| `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET`, `CLOUDINARY_FOLDER` | Optional | Stores uploaded images/videos on Cloudinary; without these, images are saved in PostgreSQL `StoredImage` (videos require Cloudinary). |
| `SMS_PROVIDER`, `SMS_API_KEY`, `DLT_ENTITY_ID`, `DLT_SENDER_ID`, `DLT_OTP_TEMPLATE_ID`, `DLT_OTP_TEMPLATE_TEXT`, `DLT_RESTOCK_TEMPLATE_ID`, `DLT_RESTOCK_TEMPLATE_TEXT`, `OTP_EXPIRY_MINUTES`, `OTP_MAX_ATTEMPTS` | Optional (required for live OTP/restock SMS) | MSG91 DLT SMS configuration. Template texts must contain `{#var#}`. |
| `CACHE_STORE`, `SESSION_DRIVER`, `QUEUE_CONNECTION`, `LOG_CHANNEL`, `LOG_LEVEL` | Runtime | Defaults: `file`, `array`, `sync`, `stack`/`stderr`, `warning`. |

### Common Setup Errors & Fixes
- **`JWT_SECRET must be set (at least 16 characters) in production`**: Occurs if `APP_ENV=production` and `JWT_SECRET` is empty/short. Set a ≥32-char secret or set `APP_ENV=local`.
- **Next.js `/api/*` returns `502 The store server is not reachable right now`**: Laravel isn't running on `BACKEND_URL` (check `http://127.0.0.1:8000/api/health`).
- **`php artisan migrate` fails with SQLite syntax errors**: `backend/.env` or `phpunit.xml` is pointing to `sqlite` instead of `pgsql` + `DATABASE_URL`. Migrations use PostgreSQL DDL (`JSONB`, `BYTEA`).
- **`APP_KEY is not set` in Docker**: Generate one with `php artisan key:generate --show` and add to `backend/.env`.
- **Upload fails for WebP/AVIF or large image**: Verify PHP `gd` extension has `--with-jpeg --with-webp --with-freetype --with-avif` and `upload_max_filesize=20M` / `post_max_size=60M`.
- **`NEXT_PUBLIC_*` changes don't show up**: Next.js bakes `NEXT_PUBLIC_*` variables into the client bundle at **build time** (`next build`), not runtime. Rebuild after changing them.

---

## 6. Deployment

### Production Architecture (`docker-compose.yml` & Coolify)
There are two deployment setups documented in the repo:
1. **Docker Compose (`docker-compose.yml`):** Runs 3 containers on one host:
   - `postgres` (`postgres:17-alpine`, volume `pgdata`)
   - `backend` (built from `backend/Dockerfile`: PHP 8.3 + Apache on port 8000, mounts `backend-storage:/var/www/html/storage`)
   - `frontend` (built from root `Dockerfile`: Node 20 standalone Next.js on port 3000, `BACKEND_URL=http://backend:8000`)
   - Command: `docker compose up -d --build` (put Nginx/Caddy/Coolify TLS reverse proxy in front of port 3000).
2. **Coolify (documented in `backend/README.md` & `GO_LIVE.md`):**
   - Two separate Coolify applications from the same repo (Storefront at `/`, API at `backend/`), OR single Laravel application after switching the domain to port 8000 per [GO_LIVE.md](GO_LIVE.md).
   - No `.github/workflows`, `vercel.json`, `Procfile`, or Supervisor configs exist in the repo.

### Container Startup, Build Commands & Production Differences
- **Laravel Container (`backend/Dockerfile` + `backend/docker/entrypoint.sh`):**
  - Installs Composer deps with `--no-dev --optimize-autoloader`.
  - Configures Apache DocumentRoot to `backend/public` on port 8000 (`AllowOverride All`, `mod_rewrite`, `mod_headers`, security headers in `backend/public/.htaccess`).
  - Sets PHP limits (`upload_max_filesize=20M`, `post_max_size=60M`, `memory_limit=512M`, `opcache.validate_timestamps=0`).
  - On every container start (`entrypoint.sh`): checks `APP_KEY`, runs `php artisan config:cache`, `php artisan route:cache`, and retries `php artisan migrate --force` up to 10 times.
  - Forces `APP_ENV=production`, `APP_DEBUG=false`, `LOG_CHANNEL=stderr`, `CACHE_STORE=file`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`.
- **Next.js Container (`Dockerfile`):**
  - Runs `npm ci` → `npm run build` (`output: 'standalone'`, `NODE_OPTIONS="--max-old-space-size=2048"`) → `node server.js` on port 3000.
  - `NEXT_PUBLIC_*` vars are passed as Docker `ARG`s at build time.
- **Queue Workers / Cron / Supervisor:**
  - **Not configured.** Laravel queues run `sync`, and async work uses `app()->terminating()`.
  - Database backups can be scheduled via system cron using `scripts/backup-db.sh` (retains 7 days of `pg_dump` `.sql.gz` files in `backups/`).
- **Razorpay Webhook:** Must be configured in Razorpay Dashboard pointing to `https://YOUR_DOMAIN/api/payment/webhook` for the `payment.captured` event with `RAZORPAY_WEBHOOK_SECRET`.

---

## 7. Feature Walkthrough (End-to-End Traces)

### Walkthrough 1: Customer Login / Mobile OTP Authentication
1. **UI Page (`app/(auth)/login/page.jsx`):** Renders login/OTP/signup/reset tabs powered by `hooks/useMobileAuth.js`.
2. **Client Validation & API Call (`hooks/useMobileAuth.js` → `context/AuthContext.jsx`):**
   - For password login: `doLogin()` calls `AuthContext.login()`, which `POST`s `{ emailOrPhone, password }` to `/api/auth/login`.
   - For OTP signup/login/reset: `requestOtp()` calls `sendOtp()` → `POST /api/auth/send-otp`, then `verifyAndLogin()` / `verifyAndSetPassword()` calls `loginWithOtp()` → `POST /api/auth/verify-otp`.
3. **Next.js Proxy (`app/api/[...path]/route.js`):** Forwards to `${BACKEND_URL}/api/auth/...` with client IP in `x-forwarded-for`.
4. **Laravel Controller (`backend/app/Http/Controllers/Api/AuthController.php`):**
   - `login()` applies `RateLimit::hit()`, checks `AuthService::envAdmin()`, or finds `User` via `User::findByMobile()` / `email`, verifies `User::matchPassword()`.
   - `sendOtp()` / `verifyOtp()` calls `SmsOtp::send()` / `SmsOtp::verify()`, creates `User` + welcome `Notification` on signup.
5. **JWT Issuance & UI Hydration (`backend/app/Services/AuthService.php` → `backend/app/Support/Jwt.php`):**
   - Signs 30-day HS256 JWT (`['id' => $user->id]`) and returns user payload + `token`.
   - `AuthContext` saves `vaugun_token` in `localStorage`, updates React `user` state, and `login/page.jsx` redirects to `/admin/dashboard`, `/vendor/dashboard`, or `/`.

### Walkthrough 2: Product Browsing, Filtering & Detail View
1. **Catalog Load (`context/CartContext.jsx` & `app/(store)/products/ProductsClient.jsx`):**
   - `CartContext` prefetches `GET /api/products` and `GET /api/products/groups` on mount into `latestProductsMap` and keeps it refreshed via polling every 60s (after `/api/products/events` closes).
   - `ProductsClient` also fetches `/api/products` and `/api/categories` and performs client-side filtering/sorting by URL query params (`?category=`, `?subcategory=`, `?theme=`, `?collection=`, `?search=`, `?size=`) + `components/ProductFilterSidebar.jsx`.
2. **Backend Catalog Assembly (`backend/app/Http/Controllers/Api/ProductController.php`):**
   - `GET /api/products` checks 15-second versioned `Cache` (`products:<version>:...`). On miss, loads `Product` rows, ensures `inventory` via `ProductCatalog::ensureInventory()`, attaches `ratingInfo` from `ProductCatalog::ratings()`, and merges active vendor stock totals via `VendorStore::stockTotals()` + `VendorStore::withVendorStock()`.
3. **Product Detail & Reviews (`app/(store)/product/[id]/ProductDetailsClient.jsx`):**
   - Fetches `GET /api/products/{id}` (`ProductController::showProduct()` increments `views`, attaches `productGroup`) and `GET /api/reviews?productId={id}` (`ReviewController::list()`).
   - Adding to cart calls `CartContext.addToCart()`, which calculates bulk/group discounts (`recalculateCartItemPrices()`), links any qualifying promotional free gift (`freeGiftParentCartId`), saves to `localStorage.drop_cart`, and fires `trackMetaPixelEvent('AddToCart')` (`lib/meta-pixel.js` → `POST /api/meta-pixel/events`).

### Walkthrough 3: Checkout, Razorpay Payment, Stock Deduction & Vendor Routing
1. **Checkout UI (`app/(store)/checkout/page.jsx`):**
   - Customer fills delivery address; typing a 6-digit PIN triggers `hooks/usePincodeLookup.js` → `GET /api/public/pincode/{pin}` → `Pincode::lookup()` (calls India Post API, caches 7 days).
   - Customer picks Razorpay (100% online) or Cash on Delivery (partial COD advance %, e.g. 30%), optionally applies a coupon, and clicks Pay.
2. **Server-Side Order Creation (`POST /api/orders` → `OrderController::create()`):**
   - Ignores any prices/totals from the browser. Calls `OrderPricing::price()` (`backend/app/Services/OrderPricing.php`) to compute line prices, bulk/group discounts, stock availability, free gifts, coupon validity & per-phone usage limit, shipping zone charges, and COD advance.
   - Creates `Order` (`ORD_...`) with `status = 'Pending Payment'`, `paymentStatus = 'Pending'`, and saves UTM attribution inside `companyDetails.utmData`.
3. **Razorpay Order & Modal (`POST /api/payment/create-order` → `PaymentController::createOrder()`):**
   - Server computes `OrderPayment::amountDue($order)`, calls `https://api.razorpay.com/v1/orders`, stores the Razorpay order ID in `Order.razorpay_payment_id`, and returns `{ order, keyId }`.
   - Frontend opens `new window.Razorpay(options)`.
4. **Payment Verification & Atomic Confirmation (`POST /api/payment/verify` or `/api/payment/webhook`):**
   - `PaymentController::verify()` validates the HMAC-SHA256 signature (`razorpay_order_id|razorpay_payment_id`) with `RAZORPAY_WEBHOOK_SECRET`/`key_secret`. (If the browser closes early, Razorpay's `payment.captured` webhook hits `PaymentController::razorpayWebhook()`.)
   - Both paths call `OrderPayment::confirm()` (`backend/app/Services/OrderPayment.php`):
     - Atomically flips `paymentStatus` from `'Pending'` → `'Verifying'` (`claim()`) so duplicate verify + webhook calls cannot double-confirm.
     - Locks `Setting` row `invoice_settings` (`lockForUpdate()`) to allocate sequential `invoiceNumber` (`SPO000001`) and `orderNumber` (`DVK000001`).
     - If vendor routing is enabled (`VendorRouting::shouldAutoRoute()`), `VendorRouting::route()` ranks active vendors by Haversine distance (`IndiaDistricts`), finds the nearest vendor who can fulfil every item (`VendorStore::canFulfil()`), decrements `VendorStock`, and sets `vendorId` / `stockSource = 'vendor'`. Otherwise decrements main `Product.inventory` (`VendorRouting::adjustMainStock()`, drawing from vendors if main store is short).
     - Sets `status = 'Processing'`, `paymentStatus = 'Paid'` (or `'Partially Paid'`), triggers `AdminNotifier::notify()` in `app()->terminating()`.
   - Frontend saves order snapshot to `localStorage.vaugun_orders`, fires Meta Pixel `Purchase`, and displays confirmation.

### Walkthrough 4: Admin Product Creation & Image Upload
1. **Admin UI (`app/(admin)/admin/dashboard/page.jsx`):**
   - Protected by `app/(admin)/layout.jsx` → `ProtectedRoute` (`adminOnly`).
   - Product modal builds a `FormData` payload (name, price, MRP, category, subcategory, variants, colors, textures, `gstRate`, `hsnCode`, `isWeekendSale`, `vendorIds`, `image`, `subImage0..3`) and sends `POST /api/products` (or `PUT /api/products/{id}`) with `Authorization: Bearer <token>`.
2. **Backend Handling (`ProductController::post()` / `put()`):**
   - `ApiController::__invoke()` runs `MultipartParser::apply()` so `PUT` `multipart/form-data` fields and files are parsed.
   - `$this->admin()` verifies `Permissions::allows($user, ['products'])`.
   - Validates fields (`gstError()`, `validVendorTags()`), uploads images via `MediaStorage::store()` (validates magic bytes, auto-rotates EXIF, converts to WebP max 2048px, uploads to `Cloudinary` or saves binary into PostgreSQL `StoredImage` + warms `ImageCache`).
   - Saves `Product` (which triggers `RestockAlerts::schedule()` if `inventory` changed) and calls `ProductCatalog::clearCache()` to bust the 15s catalog cache.

---

## 8. Maintenance Guide for You

### Checklist: How to Add a New Full-Stack Feature
1. **Database (`backend/database/migrations/`):**
   - Create a new migration using PostgreSQL `IF NOT EXISTS` DDL (`CREATE TABLE IF NOT EXISTS "..."` or `ALTER TABLE "..." ADD COLUMN IF NOT EXISTS "..."`) with quoted PascalCase table names and camelCase columns. Leave `down()` empty.
2. **Model (`backend/app/Models/`):**
   - Extend `BaseModel` (auto CUID, `createdAt`/`updatedAt`, `_id` in `toArray()`).
   - Add all column names to `public const COLUMNS = [...]` and cast JSONB columns with `JsonValue::class`.
3. **Business Logic (`backend/app/Services/`):**
   - Put reusable domain/pricing/routing logic in a Service class. Remember to call `ProductCatalog::clearCache()` if product/group/settings data changes.
4. **Controller & Route (`backend/app/Http/Controllers/Api/` + `backend/routes/api.php`):**
   - Add a new action inside an existing `ApiController` subclass (e.g., `PublicController`, `AdminController`), OR create a new controller extending `ApiController` and register its prefix in `backend/routes/api.php`.
   - Enforce auth with `$this->user()` or `$this->admin()` and define `requiredPermission()` for staff sub-users!
   - Return `Api::ok(...)` or `Api::error(...)` so `{ success, data | message }` stays consistent.
5. **Next.js API Call & UI (`app/`, `components/`, `context/`):**
   - Call `${API_BASE_URL}/your-endpoint` using `fetch()` (with `getHeaders()` from `config.js` if authenticated). It automatically routes through `app/api/[...path]/route.js`.
   - Add/update the page under `app/(store)/...`, `app/(admin)/...`, or `app/(vendor)/...` (`'use client'` if using hooks/state).
6. **Keep Blade / Static Dashboards in Sync (if applicable):**
   - If editing `app/(admin)/`, `app/(vendor)/`, `components/`, `context/`, `hooks/`, or `lib/`, rebuild the static dashboard bundle (`cd tools/dashboards && npm run build`) if Laravel serves `/admin/dashboard` or `/vendor/dashboard`.
   - If the Blade storefront is live (`GO_LIVE.md`), mirror storefront page changes into `backend/resources/views/` + `backend/public/js/`.

### How to Add a New API Endpoint & Consume It in Next.js
1. Add a `match` branch inside the target controller's `handle(string $method)` (e.g., `'wishlist' => $this->wishlist()` in `AuthController.php`), check `$this->user()` / `$this->admin()`, validate inputs, and return `$this->ok($data)`.
2. In Next.js, call it directly (no proxy config needed because `app/api/[...path]/route.js` forwards all `/api/*` paths dynamically):
   ```js
   import { API_BASE_URL, getHeaders } from '@/config';

   const res = await fetch(`${API_BASE_URL}/auth/wishlist`, {
     method: 'POST',
     headers: getHeaders(),
     body: JSON.stringify({ productId }),
   });
   const json = await res.json();
   if (!res.ok || !json.success) throw new Error(json.message);
   ```

### Debugging & Logs
- **Laravel logs:** `backend/storage/logs/laravel.log` locally (in Docker, `LOG_CHANNEL=stderr` → `docker compose logs -f backend`). Also view real-time logs with `cd backend && php artisan pail`.
- **OTP codes in local dev:** Logged as `[sms-otp] SMS not configured. Dev OTP for <phone>: <otp>` in `laravel.log`.
- **Next.js server/proxy logs:** Terminal running `npm run dev` or `docker compose logs -f frontend` (logs `[api proxy] ... failed` on 502s).
- **Browser debugging:** Chrome DevTools Console & Network tab (all API calls hit `/api/...`), plus `Application → Local Storage` (`vaugun_token`, `drop_cart`, `wishlist`, `vaugun_orders`).
- **Installed debugging packages:** `laravel/pail` (log tailing) and `laravel/tinker` (REPL) are installed. **Telescope, Debugbar, and Horizon are NOT installed.**

### Coding Conventions
- **Laravel:** PSR-12 formatting (`./vendor/bin/pint` is installed in `require-dev`), PascalCase DB tables, camelCase DB columns, strict `'... === ...'` comparisons, `App\Support\Json` for `{}` vs `[]` preservation, `App\Support\Text` for JS-compatible string/number coercion.
- **Next.js / React:** `.jsx` for React components, `.js` for utilities/API routes; `'use client'` directive at top of interactive files; `@/` path alias pointing to repo root (`jsconfig.json`); `eslint` & `typescript` checks are ignored during `next build` (`next.config.js`), so run `npm run lint` manually if desired.

---

## 9. Risks & Technical Debt (Highlights)

> **Full ranked list:** See **[docs/risks.md](docs/risks.md)** for all High / Medium / Low items with exact file paths.

Top risks to be aware of before making changes:
- **High:** Zero PHPUnit tests (`backend/tests/Feature` & `Unit` are empty, and `phpunit.xml` points to SQLite while migrations require PostgreSQL); `POST /api/reviews` is unauthenticated and allows overwriting reviews by matching `(email, productId, orderId)`; `GET /api/products/stock` has no auth check; `BaseModel` has `$guarded = []`; `DELETE /api/admin/wipe-inventory` wipes all products & categories in one call.
- **Medium:** No pagination on `/api/products`, `/api/orders`, `/api/admin/dashboard-init`, or `Reports::loadContext()` (loads all rows into PHP memory); `POST /api/meta-pixel/events` takes a `lockForUpdate()` DB lock on `Setting` per page view; `app/(admin)/admin/dashboard/page.jsx` is a 23,933-line monolith; dual Next.js + Blade storefront codebases risk feature drift.

---

## 10. Quick Reference

### Command Cheat Sheet
| Task | Command | Where to Run |
|---|---|---|
| Start local Postgres | `docker compose -f docker-compose.local.yml up -d` | Repo root |
| Run Laravel migrations | `php artisan migrate` | `backend/` |
| Start Laravel API/Blade | `php artisan serve --port=8000` | `backend/` |
| Tail Laravel logs | `php artisan pail` | `backend/` |
| Interactive Laravel shell | `php artisan tinker` | `backend/` |
| Format PHP code | `./vendor/bin/pint` | `backend/` |
| Start Next.js dev server | `npm run dev` | Repo root |
| Build Next.js prod bundle | `npm run build` | Repo root |
| Rebuild static dashboards for Blade | `npm run build` | `tools/dashboards/` |
| Full stack Docker Compose | `docker compose up -d --build` | Repo root |
| Backup PostgreSQL DB | `./scripts/backup-db.sh` | Repo root |
| Restore PostgreSQL DB | `./scripts/restore-db.sh backups/<file>.sql.gz` | Repo root |

### Next.js / React Glossary (for Laravel Developers)
- **App Router (`app/`):** File-system routing where every `page.jsx` defines a GET route (≈ `routes/web.php` + Blade view).
- **Route Group `(store)/`:** Parenthesized folder sharing a `layout.jsx` without appearing in the URL (≈ `Route::group()` without a prefix).
- **`layout.jsx`:** Persistent wrapper around child pages (≈ Blade `@extends('layouts.store')` + `@yield('content')`).
- **`'use client'`:** Marks a component to run interactively in the browser with React state/effects (unlike Server Components, which run only on Node during render ≈ Blade).
- **`route.js`:** Pure HTTP API endpoint handler in Next.js (≈ a Laravel API Controller; used here for `/api/[...path]` proxy).
- **`useState` / `useEffect`:** Component-local reactive variable and lifecycle hook (runs on mount/dependency change).
- **React Context (`context/*.jsx`):** App-wide shared client state provider (≈ `Session` / `View::share()` in browser memory).
- **`localStorage`:** Browser-persisted key-value storage surviving page reloads (where `vaugun_token` JWT and `drop_cart` live).
- **`next/link` & `useRouterShim`:** Client-side SPA navigation without full page reloads (≈ Turbolinks/Livewire `wire:navigate`).
- **`NEXT_PUBLIC_*`:** Env vars inlined into JavaScript at `next build` time (visible to anyone in DevTools).

### Top 18 Files to Read First (In Order)
1. [README.md](README.md) — High-level system overview & checkout summary.
2. [GO_LIVE.md](GO_LIVE.md) & [PHP_CONVERSION.md](PHP_CONVERSION.md) — Crucial context on Next.js vs Blade transition.
3. [app/api/\[...path\]/route.js](app/api/[...path]/route.js) — How Next.js proxies `/api/*` to Laravel.
4. [backend/routes/api.php](backend/routes/api.php) — API prefix routing map.
5. [backend/bootstrap/app.php](backend/bootstrap/app.php) — Proxy trust, middleware removals, JSON exception handling.
6. [backend/app/Http/Controllers/Api/ApiController.php](backend/app/Http/Controllers/Api/ApiController.php) — Base controller, `MultipartParser`, auth/permission helpers.
7. [backend/config/daivika.php](backend/config/daivika.php) — All store env config mappings.
8. [backend/database/migrations/2026_10_28_000000_create_store_tables.php](backend/database/migrations/2026_10_28_000000_create_store_tables.php) — Core PostgreSQL schema.
9. [backend/app/Models/BaseModel.php](backend/app/Models/BaseModel.php) — CUIDs, timestamps, `_id` serialization, `fillColumns`.
10. [backend/app/Services/AuthService.php](backend/app/Services/AuthService.php) & [backend/app/Support/Jwt.php](backend/app/Support/Jwt.php) — JWT authentication.
11. [backend/app/Http/Controllers/Api/AuthController.php](backend/app/Http/Controllers/Api/AuthController.php) — Login, `.env` admin bootstrap, OTP flows.
12. [backend/app/Services/OrderPricing.php](backend/app/Services/OrderPricing.php) — Server-side cart pricing, bulk/group discounts, coupons, shipping.
13. [backend/app/Services/OrderPayment.php](backend/app/Services/OrderPayment.php) — Atomic payment confirmation, invoice serials, stock & routing trigger.
14. [backend/app/Services/VendorRouting.php](backend/app/Services/VendorRouting.php) & [backend/app/Services/VendorStore.php](backend/app/Services/VendorStore.php) — Nearest-vendor routing & stock.
15. [backend/app/Http/Controllers/Api/PaymentController.php](backend/app/Http/Controllers/Api/PaymentController.php) — Razorpay orders, verification, and webhook.
16. [context/AuthContext.jsx](context/AuthContext.jsx) & [context/CartContext.jsx](context/CartContext.jsx) — Frontend auth, cart, polling, and bulk price sync.
17. [app/(store)/checkout/page.jsx](app/(store)/checkout/page.jsx) — End-to-end checkout & Razorpay integration on the frontend.
18. [tools/dashboards/build.mjs](tools/dashboards/build.mjs) — How React dashboards are compiled for Laravel.
