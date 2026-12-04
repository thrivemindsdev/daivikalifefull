# Laravel Backend Deep-Dive (`backend/`)

> Back to [PROJECT_GUIDE.md](../PROJECT_GUIDE.md)

The Laravel 12 backend lives in `backend/` and serves two roles:
1. **JSON API (`/api/*`)** consumed by the Next.js storefront (via its `/api/[...path]` proxy) and by the Blade storefront's vanilla JS.
2. **Blade Storefront + Static Dashboard Host (`/*`)** added as part of the Next.js → PHP migration (see [PHP_CONVERSION.md](../PHP_CONVERSION.md) and [GO_LIVE.md](../GO_LIVE.md)).

---

## 1. Request Lifecycle & Routing Pattern (Important!)

Unlike a standard Laravel app where every endpoint is declared individually in `routes/api.php` with route middleware and Form Requests, this codebase mimics the catch-all route structure of the Next.js Node.js API it replaced (`legacy-node-backend/`):

1. **`backend/bootstrap/app.php`**:
   - Registers `routes/web.php`, `routes/api.php`, `routes/console.php`, and Laravel's built-in `/up` health check.
   - Calls `$middleware->trustProxies(at: '*')` so `X-Forwarded-*` headers from Traefik/Coolify and the Next.js proxy work.
   - **Removes** `TrimStrings` and `ConvertEmptyStringsToNull` middleware globally because the frontend intentionally sends empty strings (`''`) and spaces in passwords.
   - Registers a global exception renderer for `api/*` routes that always returns `{ "success": false, "message": "..." }` (HTTP 404, 405, or 500).
2. **`backend/routes/api.php`**:
   - Registers 15 module prefixes (`auth`, `products`, `categories`, `collections`, `sizes`, `popular-searches`, `admin`, `public`, `orders`, `payment`, `reviews`, `notifications`, `vendors`, `reports`, `meta-pixel`) as catch-all routes:
     ```php
     Route::match(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], $prefix.'/{path?}', $controller)->where('path', '.*');
     ```
   - Registers two single-action routes: `GET /api/images/{id}` and `GET /api/health`.
   - Defines an `api` fallback returning `404` JSON.
3. **`backend/app/Http/Controllers/Api/ApiController.php`** (abstract base class for all 15 catch-all controllers):
   - Calls `MultipartParser::apply($request)` in `__invoke()` so `PUT`/`PATCH`/`DELETE` `multipart/form-data` uploads (which PHP natively ignores) populate `$request->request` and `$request->files`.
   - Splits the trailing path into `$this->path` segments (`$this->seg(0)`, `$this->seg(1)`, etc.) and calls `$this->handle($method)`.
   - Provides `$this->user()` (JWT Bearer lookup via `AuthService`), `$this->admin()` (checks `Permissions::allows($user, $this->requiredPermission())`), `$this->body()`, `$this->field()`, `$this->ok()`, `$this->error()`, `$this->notFound()`, and `$this->ip()`.

---

## 2. Complete Route Reference

### 2.1 API Routes (`backend/routes/api.php`)

> **Middleware note:** None of these routes use Laravel's `auth:sanctum` or route-level middleware. Auth and role/permission checks happen **inside each controller** using `ApiController::user()` and `ApiController::admin()`.

#### Health & Images
| Method | Endpoint | Controller / Dispatch | Auth / Access | Purpose |
|---|---|---|---|---|
| `GET` | `/api/health` | `Api\HealthController::__invoke` | Public | Checks PostgreSQL PDO connection (`SELECT 1`) |
| `GET` | `/api/images/{id}` | `Api\ImageController::__invoke` | Public | Serves `StoredImage` binary from PostgreSQL (disk-cached, optional `?w=160\|320\|480\|640\|960\|1280` WebP resize) |

#### Auth (`Api\AuthController`)
| Method | Endpoint | Handler Method | Auth / Access | Purpose |
|---|---|---|---|---|
| `GET` | `/api/auth/me` | `handle()` | Bearer JWT | Returns current `User` profile |
| `POST` | `/api/auth/register` | `register()` | Public (rate-limited 10/hr/IP) | **Disabled** — returns 400 telling users to sign up via mobile + OTP |
| `POST` | `/api/auth/login` | `login()` | Public (rate-limited 30/15m IP, 10/15m ID) | Email or 10-digit Indian mobile + password login (also checks `.env` `ADMIN_EMAIL`/`ADMIN_PHONE` + `ADMIN_PASSWORD`) |
| `POST` | `/api/auth/send-otp` | `sendOtp()` | Public (rate-limited 20/hr IP, 5/hr phone) | Sends MSG91 DLT OTP for `purpose`: `signup`, `login`, or `reset` |
| `POST` | `/api/auth/verify-otp` | `verifyOtp()` | Public (rate-limited 30/15m IP) | Verifies OTP; creates customer (`signup`), resets password (`reset`), or logs in (`login`); returns user + JWT |
| `POST` | `/api/auth/update-avatar` | `updateAvatar()` | Bearer JWT | Uploads `image` via `MediaStorage` and deletes previous avatar |
| `PUT` | `/api/auth/update-profile` | `updateProfile()` | Bearer JWT | Updates `User.name` |
| `PUT` | `/api/auth/update-password` | `updatePassword()` | Bearer JWT | Verifies `currentPassword` and sets `newPassword` |

#### Products & Stock (`Api\ProductController`)
*Staff permission required for admin actions: `stock` or `products` for `stock`, `products` otherwise.*

| Method | Endpoint | Handler Method | Auth / Access | Purpose |
|---|---|---|---|---|
| `GET` | `/api/products` | `listProducts()` | Public (cached 15s) | All products with synthesized `inventory`, `ratingInfo`, and merged vendor stock totals |
| `GET` | `/api/products/{id}` | `showProduct($id)` | Public (cached 15s) | Single product, increments `views`, attaches `ratingInfo` and `productGroup` |
| `GET` | `/api/products/groups` | `get()` → `ProductCatalog::populatedGroups()` | Public | Lists `ProductGroup` records with populated `products` |
| `GET` | `/api/products/stock` | `stockList()` | **Public** (no auth check in `stockList()`) | Returns all products with `inventory` |
| `GET` | `/api/products/events` | `events()` | Public | SSE stub: sends `{"type":"connected"}` and closes immediately (triggers client polling fallback) |
| `POST` | `/api/products` | `post()` | Admin / Staff (`products`) | Creates product (`multipart/form-data`, up to 4 `subImageN`, `gstRate`, `hsnCode`, `isWeekendSale`, etc.) |
| `POST` | `/api/products/stock` | `updateStock()` | Admin / Staff (`stock`\|`products`) | Sets or adds (`mode: 'add'`) main store stock for a `(productId, variant, color)` row |
| `PUT` | `/api/products/{id}` | `put()` | Admin / Staff (`products`) | Updates product (`multipart/form-data` parsed by `MultipartParser`), cleans up replaced images |
| `DELETE` | `/api/products/{id}` | `delete()` | Admin / Staff (`products`) | Deletes product and its stored main/sub images |

#### Categories, Collections, Sizes & Popular Searches
| Method | Endpoint | Controller | Auth / Access | Purpose |
|---|---|---|---|---|
| `GET` | `/api/categories` | `Api\CategoryController` | Public | Lists categories ordered by `position` ASC, `createdAt` DESC |
| `POST` | `/api/categories` | `Api\CategoryController` | Admin / Staff (`categories`) | Creates category (`multipart/form-data` with optional `image`, `subcategories`, `gender`) |
| `PUT` | `/api/categories/order` | `Api\CategoryController` | Admin / Staff (`categories`) | Reorders categories from `{ ids: [...] }` inside DB transaction |
| `PUT` | `/api/categories/{id}` | `Api\CategoryController` | Admin / Staff (`categories`) | Updates category and cascades renamed category / removed subcategories to `Product` & `extraCategories` |
| `DELETE` | `/api/categories/{id}` | `Api\CategoryController` | Admin / Staff (`categories`) | **Cascading delete**: deletes category AND all `Product`s whose primary `category` matches |
| `GET` | `/api/collections` | `Api\CollectionController` | Public | Lists collections ordered by `createdAt` |
| `POST\|PUT\|DELETE` | `/api/collections[/{id}]` | `Api\CollectionController` | Admin / Staff (`categories`\|`site-control`) | CRUD collections (`multipart/form-data`); update/delete cascades to `Category.gender` and `Product.gender` |
| `GET` | `/api/sizes` | `Api\SizeController` | Public | Lists sizes ordered by `createdAt` |
| `POST\|PUT\|DELETE` | `/api/sizes[/{id}]` | `Api\SizeController` | Admin / Staff (`sizes`) | CRUD sizes (case-insensitive unique `name`) |
| `GET` | `/api/popular-searches` | `Api\PopularSearchController` | Public | Lists popular search tags |
| `POST\|PUT\|DELETE` | `/api/popular-searches[/{id}]` | `Api\PopularSearchController` | Admin / Staff (`site-control`) | CRUD popular search tags |

#### Public Endpoints (`Api\PublicController`)
| Method | Endpoint | Handler Method | Auth / Access | Purpose |
|---|---|---|---|---|
| `GET` | `/api/public/bestsellers` | `bestsellers()` | Public (`max-age=300`) | Top 24 product IDs ranked by units sold in confirmed orders |
| `GET` | `/api/public/banners` | `banners()` | Public (`no-store`) | Active banners (filters out legacy placeholder URLs) |
| `GET` | `/api/public/pincode/{pin}` | `pincode()` | Public (60 req/15m IP, cached 7d) | India Post lookup mapped to `{ state, district, city }` |
| `GET` | `/api/public/settings` | `settings()` | Public | All `Setting` rows excluding private keys (`meta_pixel_*`, `vendor_system`, `*secret*`, `*token*`, `*password*`, `*_log`) |
| `POST` | `/api/public/contact` | `contact()` | Public (10 req/15m IP) | Saves `ContactMessage` and triggers `AdminNotifier` |
| `POST` | `/api/public/newsletter` | `newsletter()` | Public (10 req/15m IP) | Saves `Newsletter` subscriber and triggers `AdminNotifier` |
| `POST` | `/api/public/stock-notify` | `stockNotify()` | Public (10 req/15m IP) | Saves `StockNotification` back-in-stock SMS/push alert request |

#### Orders (`Api\OrderController`)
| Method | Endpoint | Handler Method | Auth / Access | Purpose |
|---|---|---|---|---|
| `GET` | `/api/orders` | `get()` | Bearer JWT | If admin/staff (`orders`\|`overview`): routes unassigned orders and returns all confirmed orders. If customer: returns own confirmed orders (by `userId`, `email`, or `phone`) |
| `GET` | `/api/orders/track?ref=&phone=` | `track()` | Public (20 req/15m IP) | Public order tracking matching `id`/`invoiceNumber`/`orderNumber` + 10-digit phone; strips PII |
| `POST` | `/api/orders` | `create()` | Public / Optional JWT (30 req/15m IP) | Server-prices cart via `OrderPricing::price()`, creates `Order` as `Pending Payment` / `Pending`. If `_id` is passed, returns `OrderPayment::publicView()` |
| `POST` | `/api/orders/sync` | `post()` | Bearer JWT | Links historical guest orders matching user's email/phone to `userId` |
| `PUT` | `/api/orders/{id}/status` | `put()` | Admin / Staff (`orders`) | Updates status (`Processing`, `Packed`, `Shipped`, `Delivered`, `Cancelled`); restores/re-deducts stock on cancel/reopen |
| `DELETE` | `/api/orders/*` | `handle()` | Denied (403) | Disabled at this prefix (admins can delete via `/api/admin/orders/{id}`) |

#### Payments (`Api\PaymentController`)
| Method | Endpoint | Handler Method | Auth / Access | Purpose |
|---|---|---|---|---|
| `POST` | `/api/payment/create-order` | `createOrder()` | Public (by `orderId`) | Calls Razorpay Orders API using server-computed `OrderPayment::amountDue($order)` |
| `POST` | `/api/payment/verify` | `verify()` | Public (HMAC signature) | Verifies `razorpay_order_id\|razorpay_payment_id` HMAC-SHA256 signature and calls `OrderPayment::confirm()` |
| `POST` | `/api/payment/webhook` (and `razorpay-webhook`) | `razorpayWebhook()` | Razorpay `x-razorpay-signature` | Handles `payment.captured` webhook asynchronously and calls `OrderPayment::confirm()` |
| `POST` | `/api/payment/cashfree-verify` | `cashfreeVerify()` | Public (queries Cashfree API) | Legacy Cashfree verification |
| `POST` | `/api/payment/cashfree-webhook` | `cashfreeWebhook()` | Cashfree HMAC signature | Legacy Cashfree webhook |

#### Reviews (`Api\ReviewController`)
| Method | Endpoint | Handler Method | Auth / Access | Purpose |
|---|---|---|---|---|
| `GET` | `/api/reviews[?productId=]` | `list()` | Public | Lists reviews (optionally filtered by `productId`) |
| `POST` | `/api/reviews` | `create()` | Public (15 req/15m IP) | Creates or updates review by `(email, productId, orderId)` and notifies admin |
| `POST` | `/api/reviews/reply` | `reply()` | Public (15 req/15m IP; admin check for badge) | Appends reply; marks `isAdmin: true` only if signed in with `product-reviews` permission; notifies author |
| `POST` | `/api/reviews/like` | `like()` | Public (60 req/15m IP) | Increments or decrements `likes` |
| `DELETE` | `/api/reviews/{id}` | `destroy()` | Admin / Staff (`product-reviews`) | Deletes review and clears product cache |

#### Notifications (`Api\NotificationController`)
| Method | Endpoint | Handler Method | Auth / Access | Purpose |
|---|---|---|---|---|
| `GET` | `/api/notifications` | `get()` | Optional JWT | Guests: returns 2 static welcome/free-shipping notices. Logged-in users: returns `targetUserId` rows (auto-seeds 2 welcome notices if empty) |
| `GET` | `/api/notifications/broadcast` | `get()` | Admin / Staff (`broadcast`) | Grouped broadcast history by `broadcastId` |
| `POST` | `/api/notifications/read` | `post()` | Optional JWT | Marks single `notificationId` or `markAllRead` for user |
| `POST` | `/api/notifications/subscribe` | `post()` | Bearer JWT | Stores Web Push subscription object on `User.pushSubscriptions` |
| `POST` | `/api/notifications/broadcast` | `post()` | Admin / Staff (`broadcast`) | Creates `Notification` for every non-admin user and sends Web Push in `app()->terminating()` |
| `POST` | `/api/notifications` | `post()` | Bearer JWT (can target others only if `broadcast` admin) | Creates single notification and queues Web Push |

#### Vendors (`Api\VendorController`)
| Method | Endpoint | Auth / Access | Purpose |
|---|---|---|---|
| `GET` | `/api/vendors/me` | Vendor JWT | Returns vendor profile and stats (`products`, `units`, `openOrders`, `deliveredOrders`) |
| `GET\|POST\|DELETE` | `/api/vendors/me/products[/{productId}]` | Active Vendor JWT | Lists vendor's stocked products + remaining catalog; adds/removes product rows |
| `PUT` | `/api/vendors/me/stock` | Active Vendor JWT | Updates stock count or `isActive` toggle for vendor's product/variant |
| `GET` | `/api/vendors/me/orders` | Active Vendor JWT | Runs `VendorRouting::routeUnassigned()` and lists vendor's confirmed orders |
| `PUT` | `/api/vendors/me/orders/{orderId}/status` | Active Vendor JWT | Moves order status (`Accepted`, `Packed`, `Shipped`, `Delivered`) + appends `routingLog` |
| `POST` | `/api/vendors/me/orders/{orderId}/reject` | Active Vendor JWT | Rejects non-shipped order and re-routes to next nearest eligible vendor or Main store |
| `PUT` | `/api/vendors/me/password` | Active Vendor JWT | Updates vendor login password |
| `GET\|POST` | `/api/vendors` | Admin / Staff (`vendors`\|`products`\|`reports` for GET; `vendors` for POST) | Lists all vendors with stats / creates vendor + `User` (`role: 'vendor'`) |
| `PUT\|DELETE` | `/api/vendors/{id}` | Admin / Staff (`vendors`) | Updates vendor/linked user; deletes vendor (blocked if open orders exist) |
| `GET\|PUT` | `/api/vendors/{id}/stock` | Admin / Staff (`vendors`) | Views/updates a vendor's stock |
| `GET\|POST\|DELETE` | `/api/vendors/{id}/products[/{productId}]` | Admin / Staff (`vendors`\|`products`) | Manages products assigned to a vendor |
| `GET` | `/api/vendors/orders` | Admin / Staff (`vendors`\|`orders`) | Lists all confirmed orders with routing summaries |
| `PUT` | `/api/vendors/orders/{orderId}/route` | Admin / Staff (`vendors`\|`orders`) | Manually routes order to `'auto'`, `'main'`, or a specific `vendorId` |
| `GET` | `/api/vendors/stock-overview` | Admin / Staff (`vendors`) | Matrix of main vs per-vendor active stock per product |
| `GET` | `/api/vendors/product-map` | Admin / Staff (`vendors`\|`products`) | Returns `{ productId: [vendorId, ...] }` |
| `GET` | `/api/vendors/preview-route` | Admin / Staff (`vendors`) | Previews distance-ranked vendors for `?state=&district=` |
| `GET\|PUT` | `/api/vendors/settings` | Admin / Staff (`vendors`) | Reads/saves `vendor_system` setting (`enabled`, `enabledAt`, `maxDistanceKm`) |

#### Reports (`Api\ReportController`)
| Method | Endpoint | Auth / Access | Purpose |
|---|---|---|---|
| `GET` | `/api/reports?from=&to=&groupBy=&vendor=` | Admin / Staff (`reports`) | Full sales & stock report (`Reports::build()`) |
| `GET` | `/api/reports/compare?periods=&vendor=` | Admin / Staff (`reports`) | Side-by-side multi-period comparison (`Reports::compare()`) |
| `GET` | `/api/reports/submissions[/{id}]` | Admin / Staff (`reports`) | Lists or inspects `VendorReport` submissions |
| `PUT` | `/api/reports/submissions/{id}` | Admin / Staff (`reports`) | Marks vendor report `reviewed`/`submitted` with `adminNote` |
| `GET` | `/api/reports/me?from=&to=&groupBy=` | Vendor JWT | Vendor's own sales & stock report |
| `GET` | `/api/reports/me/compare?periods=` | Vendor JWT | Vendor's multi-period comparison |
| `POST` | `/api/reports/me/submit` | Vendor JWT | Rebuilds report server-side and saves `VendorReport` + notifies admin |
| `GET` | `/api/reports/me/submissions[/{id}]` | Vendor JWT | Vendor's own submitted reports |

#### Meta Pixel & CAPI (`Api\MetaPixelController`)
| Method | Endpoint | Auth / Access | Purpose |
|---|---|---|---|
| `GET` | `/api/meta-pixel/config` | Public (full config if `meta-ads` admin) | Returns `pixelId`, `isActive`, and auto-track flags (`capiToken` hidden from public) |
| `GET` | `/api/meta-pixel/analytics?range=` | Admin / Staff (`meta-ads`) | Meta-attributed revenue, ROAS, campaign breakdown, and funnel metrics |
| `POST` | `/api/meta-pixel/config` | Admin / Staff (`meta-ads`) | Saves `meta_pixel_settings` |
| `POST` | `/api/meta-pixel/events` | Public | Appends event to `meta_pixel_events_log` (max 500) and dispatches Meta Conversions API (`graph.facebook.com/v19.0`) in `app()->terminating()` |
| `POST` | `/api/meta-pixel/test-event` | Admin / Staff (`meta-ads`) | Sends diagnostic `TestEvent` to CAPI and logs it |

#### Admin (`Api\AdminController`)
| Method | Endpoint | Permission Required | Purpose |
|---|---|---|---|
| `GET` | `/api/admin/dashboard-init` | Any `Permissions::ALL` | Single bootstrap payload: `stats`, `users` (if `users` perm), `categories`, `productGroups`, `orders` (if `orders`\|`overview`), `banners`, `popularSearches`, `sizes`, `products` |
| `GET` | `/api/admin/stats` | `overview` | Counts of users, products, categories, recent 5 users |
| `GET` | `/api/admin/users[/{id}]` | `users` | All users, or one customer with their confirmed orders |
| `POST` | `/api/admin/users` | Full `admin` only | Creates `staff` sub-user with mobile + password + `permissions[]` |
| `PUT` | `/api/admin/users/{id}/role` | Full `admin` only | Toggles user between `user` and `admin` |
| `PUT` | `/api/admin/users/{id}/permissions` | Full `admin` only | Grants/updates/revokes `staff` permissions |
| `DELETE` | `/api/admin/users/{id}` | Full `admin` only | Deletes user and avatar |
| `GET\|PUT` | `/api/admin/settings` | GET: any perm; PUT: per-key (`SETTING_PERMISSIONS`) | Reads all settings (strips `PRIVATE_SETTINGS` for non-admin staff); updates settings transactionally (protects `nextInvoiceNum`/`nextOrderNum` from decreasing) |
| `POST` | `/api/admin/upload-image`, `/upload-logo` | Any `Permissions::ALL` | Stores image via `MediaStorage` and returns `{ imageUrl }` |
| `POST` | `/api/admin/cloudinary-signature` | Any `Permissions::ALL` | Returns signed Cloudinary upload params for direct browser video upload |
| `PUT` | `/api/admin/banners` | `site-control` | Replaces all `Banner` rows (up to 6; requires `confirmRemoveAll` if empty) |
| `GET\|POST\|PUT\|DELETE` | `/api/admin/groups[/{id}]` | `product-groups` | CRUD `ProductGroup` |
| `GET\|PUT\|DELETE` | `/api/admin/contact-messages[/{id}][/status]` | `leads-inbox` | Manage contact leads |
| `GET\|DELETE` | `/api/admin/newsletter-subscribers[/{id}]` | `leads-inbox`\|`broadcast` | Manage newsletter subscribers |
| `POST` | `/api/admin/recover-pending-payments` | `orders` | Legacy Cashfree pending-order recovery |
| `DELETE` | `/api/admin/orders/{id}` | Full `admin` only | Deletes order (`clear-dummy` / `clear-all-dummy` removes legacy test orders) |
| `DELETE` | `/api/admin/wipe-inventory` | Full `admin` only | **Dangerous**: deletes ALL `Product` and `Category` rows and their media |

---

### 2.2 Web / Blade Routes (`backend/routes/web.php`)
Served by `StorePageController` and `SiteFilesController` when Laravel is accessed directly on port 8000 (or in PHP-frontend mode per [GO_LIVE.md](../GO_LIVE.md)):

- Storefront pages (`StorePageController`): `/`, `/products`, `/product/{id}`, `/profile`, `/checkout`, `/login`, `/faq`, `/about`, `/contact`, `/wishlist`, `/order-tracking`, plus policy slugs (`privacy-policy`, `terms-of-service`, `refund-policy`, `returns-exchanges`, `shipping-policy` from `App\Support\PolicyPages::PAGES`).
- Dashboards (`StorePageController`): `/admin/dashboard`, `/vendor/dashboard` → renders `views/pages/dashboard.blade.php` loading `backend/public/dashboard/{admin,vendor}.js`.
- Site files (`SiteFilesController`): `/robots.txt`, `/sitemap.xml`, `/uploads/{path}`, and fallback 404 (`pages/not-found.blade.php`, aborted on `api/*` so API 404 stays JSON).
- View composer (`AppServiceProvider`): `partials.navbar` and `partials.footer` receive shared chrome data from `App\View\StoreChrome`.

---

## 3. Models & Casts (`backend/app/Models/`)

All Eloquent models (except `StoredImage`) extend `BaseModel` (`backend/app/Models/BaseModel.php`):
- **Primary keys:** String CUID (`Cuid::make()`, 25 chars starting with `c`), `$incrementing = false`, `$keyType = 'string'`.
- **Timestamps:** `CREATED_AT = 'createdAt'`, `UPDATED_AT = 'updatedAt'`, `$dateFormat = 'Y-m-d H:i:s.v'`, serialized as UTC ISO-8601 (`2026-01-31T10:20:30.123Z`).
- **Mass assignment:** `protected $guarded = [];` (wide open at model level; `BaseModel::fillColumns(array $data)` filters against `static::COLUMNS`).
- **API serialization:** `BaseModel::toArray()` prepends `'_id' => $this->getKey()` because the frontend expects Mongo/Prisma-style `_id`.
- **JSONB casting:** `App\Casts\JsonValue` preserves empty JSON objects `{}` (`stdClass`) vs arrays `[]`.
- **Eloquent relationships:** **None are defined** on any model class; all cross-table lookups/joins are performed manually in Controllers and Services.

| Model | Table | Key Casts | Scopes / Hooks / Special Methods |
|---|---|---|---|
| `User` | `"User"` | `pushSubscriptions`, `permissions` (`JsonValue`) | `$hidden = ['password', 'pushSubscriptions']`; `setPasswordAttribute` bcrypts (`cost: 10`); `matchPassword()` supports legacy plaintext `hash_equals`; `findByMobile($mobile)` matches `98...`, `9198...`, `+9198...` |
| `Product` | `"Product"` | `price`, `mrp`, `bulkPrice`, `gstRate` (`float`), `bulkMinQty`, `views` (`int`), `featured`, `isWeekendSale` (`bool`), `extraCategories`, `subImages`, `specifications`, `highlights`, `colors`, `textures`, `variants`, `inventory` (`JsonValue`) | `booted()` hook: when `inventory` changes on save, calls `RestockAlerts::schedule()` |
| `Order` | `"Order"` | `total`, `shippingCharge`, `advanceAmount`, `remainingAmount`, `codPercent`, `discount` (`float`), `isPartialCod`, `isGuest`, `isStockDecremented` (`bool`), `address`, `itemsList`, `companyDetails`, `routingLog` (`JsonValue`) | Custom IDs (`ORD_...`) passed on creation |
| `Category` | `"Category"` | `subcategories` (`JsonValue`), `position` (`integer`) | `Category::ordered()` static query builder (`position` ASC, `createdAt` DESC, `id` ASC) |
| `Collection` | `"Collection"` | timestamps only | `gender` field on `Category` & `Product` links to `Collection.name` |
| `Banner` | `"Banner"` | timestamps only | — |
| `ProductGroup` | `"ProductGroup"` | `productIds` (`JsonValue`) | Used for bulk pricing across grouped products |
| `Review` | `"Review"` | `rating`, `likes` (`int`), `replies` (`JsonValue`) | — |
| `Setting` | `"Setting"` | `value` (`JsonValue`) | Key/value JSONB store |
| `ContactMessage` | `"ContactMessage"` | timestamps only | — |
| `Newsletter` | `"Newsletter"` | timestamps only | — |
| `Notification` | `"Notification"` | `isRead` (`bool`), `readBy` (`JsonValue`) | `toArray()` aliases `userId = targetUserId` and `read = isRead` |
| `PopularSearch` | `"PopularSearch"` | `count` (`int`) | — |
| `Size` | `"Size"` | `order` (`int`) | — |
| `StockNotification` | `"StockNotification"` | `notifiedAt` (`datetime`) | Tracks back-in-stock SMS/push requests |
| `Vendor` | `"Vendor"` | `isActive` (`bool`) | Linked logically to `User` via `userId` |
| `VendorStock` | `"VendorStock"` | `stock` (`int`), `isActive` (`bool`) | `booted()` hook: calls `RestockAlerts::schedule()` on create or `stock`/`isActive` change |
| `VendorReport` | `"VendorReport"` | `rangeFrom`, `rangeTo`, `reviewedAt` (`datetime`), `summary`, `data` (`JsonValue`) | Stores vendor-submitted report snapshots |
| `StoredImage` | `"StoredImage"` | **Not an Eloquent model** | Raw PDO helper (`create`, `find`, `delete`) using `PDO::PARAM_LOB` for PostgreSQL `BYTEA` |

---

## 4. Database Schema, Migrations & Seeders (`backend/database/`)

Migrations use raw PostgreSQL SQL (`CREATE TABLE IF NOT EXISTS "..."`, `ALTER TABLE ... ADD COLUMN IF NOT EXISTS`) with quoted PascalCase table names and camelCase columns to remain 100% compatible with the legacy Prisma schema. All `down()` methods are empty no-ops to protect production data.

**Important:** There are **no database-level foreign key constraints** (`REFERENCES`) in any table; referential integrity is enforced only in application code.

### Migration Timeline
1. `2026_10_28_000000_create_store_tables.php`: Creates `Product`, `Category`, `Collection`, `Banner`, `User`, `Order`, `Review`, `Setting`, `ContactMessage`, `Newsletter`, `Notification` (+ `broadcastId`), `PopularSearch`, `Size`, `ProductGroup`, `StoredImage`, `Vendor`, `VendorStock`, `VendorReport`, plus their indexes/unique indexes.
2. `2026_10_29_000000_add_category_position.php`: Adds `Category.position` (`INTEGER DEFAULT 0`).
3. `2026_11_01_000000_add_staff_order_numbers_stock_alerts.php`: Adds `User.permissions` (`JSONB DEFAULT '[]'`), `Order.orderNumber` (unique partial index where non-empty), creates `StockNotification` table (with partial unique index on `(productId, variant, color, phone) WHERE status = 'pending'`), and repairs corrupted `Setting` rows.
4. `2026_11_04_000000_add_product_gst.php`: Adds `Product.gstRate` (`DOUBLE PRECISION`) and `Product.hsnCode` (`TEXT DEFAULT ''`).
5. `2026_11_13_000000_add_product_weekend_sale.php`: Adds `Product.isWeekendSale` (`BOOLEAN DEFAULT false`).

### Seeders & Factories
- `backend/database/seeders/DatabaseSeeder.php` is **intentionally empty** (no demo data; the first admin user is auto-created in the DB on first login using `ADMIN_EMAIL` / `ADMIN_PASSWORD`).
- No `database/factories/` directory exists.

---

## 5. Architecture Patterns: Services, Support, Validation & Responses

- **Pattern:** Fat Services + Catch-all Controllers (no Repositories, no Actions, no DTOs, no FormRequest classes, no Eloquent API Resource classes, no Laravel Policies/Gates).
- **Validation:** Handled inline inside controllers/services using `App\Support\Text` helpers (`Text::indianMobile()`, `Text::numOrNull()`, `Text::clean()`, regex checks) and throwing `App\Services\PricingError` or returning `$this->error(..., 400)`.
- **Response Format:** Standardized via `App\Support\Api`:
  - Success: `{ "success": true, "data": <mixed>, ...extra }`
  - Error: `{ "success": false, "message": "<string>", ...extra }`
- **Authorization:** Role check (`admin`, `staff`, `vendor`, `user`) + `App\Services\Permissions` tab-level string array (`overview`, `reports`, `meta-ads`, `orders`, `products`, `product-groups`, `stock`, `vendors`, `categories`, `sizes`, `users`, `coupons`, `free-gift`, `product-reviews`, `leads-inbox`, `invoice-control`, `shipping-control`, `site-control`, `broadcast`, `settings`).

### Service Layer Inventory (`backend/app/Services/`)
| Service | Responsibility |
|---|---|
| `AuthService` | Parses `Authorization: Bearer <jwt>`, verifies HS256 JWT (`App\Support\Jwt`), resolves `User` from DB, reads `.env` admin credentials |
| `Permissions` | Checks `admin` or `staff` permission intersection against 20 dashboard tab IDs |
| `OrderPricing` | Authoritative server-side cart pricer: variant pricing, product/group bulk pricing, inventory availability check, free gift eligibility, coupon validation + per-phone usage limit, shipping zone & category rules, COD advance calculation |
| `OrderPayment` | Atomic order confirmation (`paymentStatus: 'Pending' -> 'Verifying' -> 'Paid'/'Partially Paid'`), locked `invoice_settings` serial generator (`SPO000001` / `DVK000001`), auto vendor routing or main stock deduction, admin notification |
| `VendorStore` | Vendor CRUD (creates/updates linked `User` with `role: 'vendor'`), `VendorStock` CRUD, active vendor stock aggregation (`withVendorStock`), `VendorReport` persistence |
| `VendorRouting` | Haversine distance ranking via `IndiaDistricts`, nearest-vendor stock-fulfilment routing, stock transfers on re-route/rejection, `routeUnassigned()` sweep |
| `IndiaDistricts` | Static lookup table of all Indian states/UTs and district `(lat, lng)` centroids |
| `Pincode` | Calls `api.postalpincode.in/pincode/{pin}` with custom User-Agent (India Post blocks default `GuzzleHttp`), maps to `IndiaDistricts`, caches 7 days |
| `ProductCatalog` | 15-second versioned response cache (`products:version`), `ensureInventory()` matrix generator, aggregated `Review` ratings, `ProductGroup` population, `extraCategories` sanitizer |
| `Reports` | Builds IST-bucketed (`UTC+5:30`) sales/customer/product/vendor/stock reports and period comparisons |
| `MediaStorage` | Validates image magic bytes (JPEG/PNG/WebP/GIF/AVIF; blocks SVG), auto-rotates EXIF & converts to WebP (max 2048px) via GD, routes to `Cloudinary` or PostgreSQL `StoredImage` |
| `Cloudinary` | Signed REST upload/destroy (SHA-1 signature) + browser direct-upload signature generator for videos |
| `ImageCache` | File cache on disk (`storage/app/image-cache`) for `StoredImage` originals and resized WebP variants |
| `SmsOtp` | MSG91 DLT SMS sender (`control.msg91.com/api/sendhttp.php`); stores SHA-256-hashed OTPs in Laravel `Cache` (logs OTP to `laravel.log` in non-production when SMS keys are absent) |
| `AdminNotifier` | Runs in `app()->terminating()` to create `Notification` rows for all admins, send Web Push, and send HTML email via dynamic `daivika_smtp` mailer |
| `WebPushService` | Uses `minishlink/web-push` (`VAPID_*` keys) to send browser push notifications and prune expired endpoints |
| `RestockAlerts` | Scheduled via `app()->terminating()` from `Product`/`VendorStock` `saved` hooks; notifies pending `StockNotification` subscribers via DLT SMS + Web Push |
| `RateLimit` | Cache-backed fixed-window rate limiter returning HTTP 429 with `Retry-After` header |
| `Settings` | Thin wrapper around `Setting` table (`get`, `has`, `put`, `all`) |

---

## 6. Async Execution, Queues, Scheduler, Commands & Tests

- **Queues / Events / Listeners:** No `app/Jobs/`, `app/Events/`, or `app/Listeners/` classes exist. `QUEUE_CONNECTION` defaults to `sync`. Instead of queued jobs, background tasks (`AdminNotifier`, `WebPushService::sendLater()`, `RestockAlerts`, Meta CAPI forwarding) use `app()->terminating(...)` callbacks that run after the HTTP response is flushed.
- **Model Observers:** No separate Observer classes; `Product` and `VendorStock` define `static::saved()` closures inside `booted()`.
- **Scheduled Tasks & Console Commands:** `backend/routes/console.php` only contains Laravel's default `inspire` command. No scheduled cron tasks exist inside Laravel.
- **Caching Strategy:**
  - `CACHE_STORE=file` by default (`storage/framework/cache/data`), `CACHE_PREFIX` scoped by `APP_NAME`.
  - Used for: product catalog response cache (15s TTL, version-keyed via `products:version`), India Post PIN lookups (7 days), OTP codes (5 min + 60s), and rate-limiting (`rl:...`).
  - `ImageCache` uses raw files in `storage/app/image-cache` (not Laravel `Cache`).
  - **Multi-server warning:** `backend/README.md` notes that scaling beyond 1 API instance requires switching `CACHE_STORE=redis` so OTPs and rate limits are shared.
- **Composer Packages (`backend/composer.json`):**
  - Production: `php: ^8.2`, `laravel/framework: ^12.0` (`v12.70.2`), `laravel/tinker: ^2.10.1` (`v2.11.1`), `minishlink/web-push: ^11.0` (`v11.0.0`).
  - Dev: `fakerphp/faker`, `laravel/pail`, `laravel/pint`, `laravel/sail`, `mockery/mockery`, `nunomaduro/collision`, `phpunit/phpunit` (`^11.5.50`).
- **Tests:** `backend/tests/Feature/` and `backend/tests/Unit/` are **completely empty** (only `tests/TestCase.php` exists). Note also `phpunit.xml` configures `:memory:` SQLite, whereas migrations use PostgreSQL-specific syntax (`JSONB`, `BYTEA`, `DOUBLE PRECISION`, `ILIKE`, `@> ?::jsonb`), so SQLite tests would fail on migrations without PostgreSQL.
