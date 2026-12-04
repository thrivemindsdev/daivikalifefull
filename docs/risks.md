# Risks & Technical Debt

> Back to [PROJECT_GUIDE.md](../PROJECT_GUIDE.md)

Every item below was observed directly in the codebase and is ranked **High / Medium / Low** priority.

---

## High Priority (Security, Data Integrity & Reliability)

1. **Zero Automated Tests in Laravel (`backend/tests/`) and Frontend**
   - `backend/tests/Feature/` and `backend/tests/Unit/` are completely empty. There are no PHPUnit/Pest tests for `OrderPricing`, `OrderPayment`, `VendorRouting`, `AuthController`, or `PaymentController`.
   - Furthermore, `backend/phpunit.xml` sets `DB_CONNECTION=sqlite` (`:memory:`), whereas `backend/database/migrations/` uses PostgreSQL-only DDL (`JSONB`, `BYTEA`, `DOUBLE PRECISION`) and queries use PostgreSQL operators (`ILIKE`, `@> ?::jsonb`). Running `php artisan test` against SQLite will fail once migrations are executed.
   - Only manual/Playwright parity scripts (`tools/php-conversion/*.js`) and an old Node script (`legacy-node-backend/scripts/api-regression-test.mjs`) exist.

2. **Unauthenticated & Spoofable Review Creation (`backend/app/Http/Controllers/Api/ReviewController.php`)**
   - `POST /api/reviews` (`ReviewController::create()`) does **not** require authentication (`$this->user()` is never checked) and does not verify that the caller actually placed `orderId`.
   - Anyone can submit fake reviews for any `productId`, or overwrite an existing review by supplying matching `(email, productId, orderId)` (`ReviewController.php:156`). Rate limiting is IP-only (15 requests / 15 minutes).

3. **Unprotected Stock Endpoint (`GET /api/products/stock`)**
   - In `backend/app/Http/Controllers/Api/ProductController.php:62-64`, `GET /api/products/stock` calls `stockList()` without calling `$this->admin()`, exposing raw internal main-store inventory rows publicly (even though `requiredPermission()` defines `['stock', 'products']` for it).

4. **Mass Assignment Wide Open on All Models (`backend/app/Models/BaseModel.php`)**
   - `BaseModel` sets `protected $guarded = [];`. While `VendorRouting::saveOrderPatch()` uses `fillColumns()` and most controllers whitelist fields manually, any future `fill($request->all())` or `create($body)` call would allow mass-assigning `role`, `permissions`, `paymentStatus`, or `id`.

5. **Legacy Cashfree Recovery Bypasses `OrderPayment::confirm()` (`backend/app/Http/Controllers/Api/AdminController.php:238-324`)**
   - `POST /api/admin/recover-pending-payments` sets `status = 'Processing'`, `paymentStatus = 'Paid'`, and generates a random `'SPO' . random_int(100000, 999999)` invoice number directly instead of calling `OrderPayment::confirm()`. It skips sequential invoice numbering, vendor routing, and stock decrement.

6. **Destructive Single-Endpoint Inventory Wipe (`DELETE /api/admin/wipe-inventory`)**
   - `AdminController.php:566-581` deletes every row in `Product` and `Category` and deletes all associated media with a single HTTP DELETE call (no confirmation token required server-side).

7. **JWTs Stored in `localStorage` (`context/AuthContext.jsx`)**
   - Auth tokens (`vaugun_token`) are stored in `localStorage`, making them readable by any XSS script (including third-party scripts or GTM tags). There is no token revocation list or short-lived refresh token mechanism (tokens have a 30-day TTL in `Jwt::sign()`).

8. **No Database-Level Foreign Keys (`backend/database/migrations/`)**
   - All relationships (`Order.userId`, `Vendor.userId`, `VendorStock.vendorId`, `VendorStock.productId`, `Review.productId`, `Notification.targetUserId`) are logical string IDs with no SQL `FOREIGN KEY` constraints. Deleting a user, product, or vendor outside the exact controller/service cascade leaves orphaned records.

---

## Medium Priority (Performance, Scalability & Maintainability)

1. **Unbounded Full-Table Queries / Missing Pagination**
   - `GET /api/products` (`ProductController::listProducts()`), `GET /api/orders` (`OrderController::get()`), `GET /api/admin/dashboard-init` (`AdminController.php:115-138`), `GET /api/admin/users`, and `GET /api/reviews` load **every row** in the table into PHP memory and serialize all of it in one JSON response.
   - `Reports::loadContext()` (`backend/app/Services/Reports.php:171`) loads *every* order in the database (`VendorRouting::listAllOrders()`) and aggregates in PHP rather than SQL.
   - `OrderPricing::couponUsageCount()` (`backend/app/Services/OrderPricing.php:121`) loads all orders matching a `couponCode` into memory to filter by normalized phone number.

2. **Database Lock Contention on Every Storefront Event (`MetaPixelController::appendEvent`)**
   - Every page view, product view, and add-to-cart triggers `POST /api/meta-pixel/events` (`lib/meta-pixel.js:110`), which opens a PostgreSQL transaction with `lockForUpdate()` on the `Setting` row `meta_pixel_events_log`, reads/unshifts up to 500 JSON objects, and rewrites the whole JSONB blob (`MetaPixelController.php:91-99`). Under traffic spikes, visitors serialize on this single row lock.

3. **23,933-Line Monolithic Admin Dashboard (`app/(admin)/admin/dashboard/page.jsx`)**
   - Nearly the entire admin panel lives in a single 23,933-line JSX file, making edits error-prone, diffs hard to review, and IDE/build performance slow (`Dockerfile` allocates `NODE_OPTIONS="--max-old-space-size=2048"` for `next build`).

4. **Dual Storefront Codebase & Drift Risk (`app/` vs `backend/resources/views/`)**
   - The repo currently contains **both** the Next.js storefront (`app/`) and the Laravel Blade storefront (`backend/resources/views/` + `backend/public/js/`), plus static copies of `public/uploads/` in both `public/uploads/` and `backend/public/uploads/`, and duplicated logic (e.g., `lib/gst.js` vs `backend/public/js/gst.js`, `lib/india-districts.js` vs `backend/app/Services/IndiaDistricts.php` & `backend/public/js/india-districts.js`, `lib/home-sections.js` vs `backend/app/Support/HomeSections.php`).
   - `PHP_CONVERSION.md` explicitly notes that recent client fixes (multi-tick filters in `products.js`) were applied to Blade only and not Next.js.

5. **Build-Time Quality Checks Disabled (`next.config.js:43-48`)**
   - `eslint: { ignoreDuringBuilds: true }`, `typescript: { ignoreBuildErrors: true }`, and `reactStrictMode: false` suppress build errors and lint warnings during `npm run build`.

6. **Redundant Client-Side Catalog Fetches & Polling (`CartContext`, `WishlistContext`, `ProductsClient`)**
   - On page load, `CartContext` fetches `/api/products`, `WishlistContext` fetches `/api/products`, and page components (`Home`, `ProductsClient`) fetch `/api/products` again.
   - `CartContext` opens `EventSource('/api/products/events')` knowing Laravel closes it immediately (`ProductController::events()`), intentionally causing an error event that starts 60-second polling of the full `/api/products` list per open browser tab.

7. **File-Based Cache & Image Cache Limit Horizontal Scaling**
   - `CACHE_STORE=file` stores OTP hashes and rate-limit buckets on local container disk; `ImageCache` stores resized images on local container disk (`storage/app/image-cache`). Multiple API containers without Redis + shared volume will cause OTP verification failures and inconsistent rate limiting.

8. **All Async Side Effects Run in `app()->terminating()` with `QUEUE_CONNECTION=sync`**
   - `AdminNotifier` (SMTP email + Web Push), `RestockAlerts` (up to 500 DLT SMS + Web Push), `NotificationController::broadcast()`, and Meta CAPI forwarding run synchronously inside the PHP/Apache request worker after response flush (`app()->terminating()`), tying up PHP worker processes and lacking retry/dead-letter queues on transient third-party failures.

---

## Low Priority (Code Hygiene, Config & Minor Quirks)

1. **`HealthController` Uses `env('DB_HOST')` Outside Config (`backend/app/Http/Controllers/Api/HealthController.php:14`)**
   - Once `php artisan config:cache` runs in `backend/docker/entrypoint.sh`, `env()` returns `null`. If `DATABASE_URL` is unset and only `DB_HOST` is used, `/api/health` misreports `not-configured` when DB is unreachable.

2. **Unused NPM Dependency & Legacy Directories**
   - `package.json` includes `react-router-dom: ^7.14.2`, which is never imported anywhere (routing uses `hooks/useRouterShim.js`).
   - `legacy-node-backend/` (old Next.js API + Prisma) and `data/*.json` / `assets/` remain in the repo root as historical artifacts.

3. **Unconditional `Product.views` DB Write on Cached Detail Views (`ProductController.php:120`)**
   - On cache miss (every 15 seconds), `GET /api/products/{id}` performs an `UPDATE "Product" SET views = views + 1` inside a `GET` request.

4. **Missing `/og-image.png` Asset**
   - Both `app/layout.jsx` and `backend/resources/views/partials/head.blade.php` reference `/og-image.png`, which does not exist in `public/` or `backend/public/` (also flagged in `FRONTEND_PARITY_AUDIT.md`).

5. **Hardcoded Branding / Fallback Strings**
   - `public/sw.js:23` falls back to notification title `'Kinzo'` (an older brand name); `CartContext.jsx:372` writes `kinzo_keep_shopping_product`; many `localStorage` keys use `vaugun_*` or `drop_cart`.
   - `shipping-label.js:26` and `StorePageController.php:148-159` contain hardcoded fallback company/phone/shipping IDs if `invoice_settings` is not configured in DB.

6. **`Category::destroy()` Silently Deletes All Products in That Category (`CategoryController.php:244`)**
   - Deleting a category inside `CategoryController::destroy()` executes `Product::query()->where('category', $oldName)->delete()` without cleaning up those products' images from `MediaStorage`.

7. **Unused `ProductController` `vendorIds` Tag Side Effect**
   - `ProductController::post()` and `put()` validate `vendorIds` (`validVendorTags`), yet `Product` has no `vendorIds` column — vendor product tagging is actually persisted separately via `POST/DELETE /api/vendors/{id}/products`.
