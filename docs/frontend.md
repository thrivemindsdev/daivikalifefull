# Next.js Frontend Guide (with Laravel Comparisons)

> Back to [PROJECT_GUIDE.md](../PROJECT_GUIDE.md)

The Next.js 15 storefront and dashboards live at the **repository root** (`app/`, `components/`, `context/`, `hooks/`, `lib/`, `styles/`).

> **Important Dual-Frontend Context:** This repository also contains a Laravel Blade rewrite of the storefront (`backend/resources/views/` + `backend/public/js/`) and an esbuild bundle of the React dashboards (`tools/dashboards/` → `backend/public/dashboard/`). See [PHP_CONVERSION.md](../PHP_CONVERSION.md) and [GO_LIVE.md](../GO_LIVE.md) before modifying UI pages so you know whether production is currently serving Next.js or Blade!

---

## 1. Router Architecture & Complete Page List

This project uses the **Next.js App Router** (`app/` directory), **not** the older Pages Router (`pages/`).

- **Laravel equivalent:** `app/**/page.jsx` ≈ `routes/web.php` + Blade view; folder names map directly to URL paths.
- **Route Groups `(folder)`:** Folders wrapped in parentheses — `(store)`, `(auth)`, `(admin)`, `(vendor)` — organize routes and share layouts **without adding a segment to the URL**. *(Laravel equivalent: `Route::middleware(...)->group(...)` without a URL `prefix`.)*
- **Special files in `app/`:**
  - `layout.jsx` ≈ Blade layout (`@yield('content')`) wrapping all child pages.
  - `loading.jsx` ≈ automatic loading spinner/skeleton shown while a route transitions.
  - `route.js` ≈ pure backend HTTP handler in Next.js (used here for the `/api/[...path]` proxy and `/uploads/[[...path]]` file server).
  - `sitemap.js` / `robots.js` ≈ dynamic controllers for `/sitemap.xml` and `/robots.txt`.

### All Next.js Routes (`app/`)

| URL Path | File | Rendering / Notes |
|---|---|---|
| `/` | `app/(store)/page.jsx` | Client-rendered storefront home (hero banners, collections, themed sections, bestsellers, Sacred Stories) |
| `/products` | `app/(store)/products/page.jsx` → `ProductsClient.jsx` | `force-dynamic` wrapper + client catalog with search, sort, multi-filter sidebar |
| `/product/[id]` | `app/(store)/product/[id]/page.jsx` → `ProductDetailsClient.jsx` | `force-dynamic` wrapper + client PDP (gallery, variants, free gift timer, cart, reviews, notify-me) |
| `/checkout` | `app/(store)/checkout/page.jsx` | Client checkout (address, PIN lookup, coupon, shipping zone, Razorpay / COD advance); hides Navbar & Footer |
| `/profile` | `app/(store)/profile/page.jsx` | Customer profile, orders, invoice PDF (`jspdf`), saved addresses (in `localStorage`), wishlist, password |
| `/wishlist` | `app/(store)/wishlist/page.jsx` | Saved wishlist items |
| `/order-tracking` | `app/(store)/order-tracking/page.jsx` | Order tracking form (local `localStorage` + `GET /api/orders/track`) |
| `/about` | `app/(store)/about/page.jsx` | Brand story page |
| `/contact` | `app/(store)/contact/page.jsx` | Contact form (`POST /api/public/contact`) |
| `/faq` | `app/(store)/faq/page.jsx` | Filterable FAQ accordion |
| `/privacy-policy` | `app/(store)/privacy-policy/page.jsx` | Policy page (configurable via `admin/settings`) |
| `/terms-of-service` | `app/(store)/terms-of-service/page.jsx` | Policy page |
| `/refund-policy` | `app/(store)/refund-policy/page.jsx` | Policy page |
| `/returns-exchanges` | `app/(store)/returns-exchanges/page.jsx` | Policy page |
| `/shipping-policy` | `app/(store)/shipping-policy/page.jsx` | Policy page |
| `/login` | `app/(auth)/login/page.jsx` | Unified login/OTP/signup/reset page (no store Navbar/Footer) |
| `/admin/dashboard` | `app/(admin)/admin/dashboard/page.jsx` | 23,933-line Admin & Staff dashboard (`adminOnly` guard) |
| `/vendor/dashboard` | `app/(vendor)/vendor/dashboard/page.jsx` | Vendor portal (`vendorOnly` guard) |
| `/api/*` | `app/api/[...path]/route.js` | Catch-all reverse proxy forwarding all methods to Laravel (`BACKEND_URL/api/...`) |
| `/uploads/*` | `app/uploads/[[...path]]/route.js` | Serves static images from `public/uploads/` or `public/` |
| `/robots.txt` | `app/robots.js` | Generates crawler rules |
| `/sitemap.xml` | `app/sitemap.js` | Fetches `/api/categories` and `/api/products` from Laravel (`revalidate: 3600`) |

> **Routing quirk (`hooks/useRouterShim.js`):** The frontend was originally a React Router SPA before moving to Next.js. Instead of rewriting every component, `hooks/useRouterShim.js` provides `useNavigate`, `useLocation`, `useParams`, and `<Link to="...">` wrappers around `next/navigation` and `next/link`.

---

## 2. Layouts, Providers & Shared Components

- **Laravel equivalent:** Nested Blade `@extends` layouts + View Composers (`StoreChrome`) + `@include` partials.
- **`app/layout.jsx` (Root Layout — Server Component):**
  - Renders `<html>`, `<head>` (Google Fonts, Font Awesome, GTM `GTM-KT3M6KN5`, JSON-LD schemas for `WebSite`, `Organization`, `LocalBusiness`, `ItemList`), and `<body>`.
  - Wraps `{children}` in `<Providers>` (`components/Providers.jsx`) and `<PageProgressBar />`.
- **`components/Providers.jsx` (`'use client'`):**
  - Nests 5 React Contexts: `ErrorBoundary` → `AuthProvider` → `WishlistProvider` → `CartProvider` → `AlertProvider` → `ThemeProvider`.
  - Mounts `<MetaPixelTracker />` (`components/MetaPixelTracker.jsx`) which loads Facebook `fbevents.js` and logs `PageView` + UTM params (`fbclid`, `utm_*`) to `POST /api/meta-pixel/events`.
  - Loads external payment `<Script>` tags for **Razorpay** (`checkout.razorpay.com/v1/checkout.js`) and **Cashfree** (`sdk.cashfree.com/js/v3/cashfree.js`).
- **`app/(store)/layout.jsx` (`'use client'`):**
  - Renders store chrome (`Navbar`, `CartDrawer`, `WelcomeCouponPopup`, `FloatingCart`, `Footer`, `ScrollToTop`) except on `/checkout` where header/footer are hidden.
  - Listens for global custom browser events: `show_toast` (pill toast notification) and `vaugun_logout_success` (logout toast), and updates CSS `--mouse-x` / `--mouse-y` for the cursor glow effect.
- **`app/(admin)/layout.jsx` & `app/(vendor)/layout.jsx`:**
  - Wrap dashboard pages in `<ProtectedRoute adminOnly={true}>` or `<ProtectedRoute vendorOnly={true}>`.

### Key Components (`components/`)
- **Navigation & Shell:** `Navbar.jsx` (4,371 lines — desktop header, category drawer, live search, notification bell + Web Push prompt, WhatsApp chat widget, mobile bottom tab bar), `Footer.jsx`, `Breadcrumbs.jsx`, `SubPageHeader.jsx`, `PageLoader.jsx`, `PageProgressBar.jsx`, `ScrollToTop.jsx`, `ErrorBoundary.jsx`.
- **Storefront & Cart:** `ProductCard.jsx`, `AmazonProductCard.jsx`, `ProductFilterSidebar.jsx`, `CartDrawer.jsx`, `FloatingCart.jsx`, `WelcomeCouponPopup.jsx`, `NotifyMeForm.jsx`, `PremiumHero.jsx`, `AnimatedTitle.jsx`, `home/SacredSection.jsx`, `WhatsAppAssist.jsx`, `LoginModal.jsx`, `GenderSelectionModal.jsx`, `SearchableSelect.jsx`.
- **Admin (`components/admin/`):** `AdminOverview.jsx`, `AdminUserModals.jsx`, `AdminVendorsPanel.jsx`, `GstFields.jsx`, `SacredStoriesEditor.jsx`.
- **Vendor (`components/vendor/`):** `VendorUI.jsx`, `VendorStockManager.jsx`.
- **Reports & Help (`components/reports/`, `components/help/`):** `ReportsPanel.jsx`, `ComparisonPanel.jsx`, `ReportUI.jsx`, `HelpCenter.jsx`, `GuidedTour.jsx`, `RichText.jsx`.
- **Analytics:** `MetaAdsDashboardPanel.jsx`.

---

## 3. Data Fetching & Where API Calls Live

- **No React Query, SWR, or Redux:** The app uses plain browser `fetch()` inside React `useEffect` hooks and event handlers.
- **No Server-Side Data Fetching in Pages:** Nearly all pages use `'use client'` at the top (or thin `force-dynamic` server wrappers rendering a `*Client.jsx` component). Only `app/sitemap.js` fetches from `BACKEND_URL` on the server.
  - *Laravel equivalent:* Instead of a Laravel controller querying Eloquent and passing `$products` to Blade, Next.js serves an empty shell/skeleton and the browser calls `/api/...` via `fetch()` after mount.
- **Centralized API Config (`config.js`):**
  - `API_BASE_URL` resolves to `'/api'` in the browser (`typeof window !== 'undefined'`) and `NEXT_PUBLIC_API_BASE_URL || 'http://localhost:3000/api'` on the server.
  - `getHeaders()` reads `localStorage.getItem('vaugun_token')` and returns `Content-Type: application/json` + `Authorization: Bearer <token>`.
- **Vendor API Helper (`components/vendor/VendorUI.jsx`):** Defines a local `api(path, opts)` wrapper around `fetch(API_BASE_URL + path)` that injects the Bearer token and throws on `!res.ok || !json.success`.
- **Real-time Product Sync (`context/CartContext.jsx`):**
  - Prefetches `GET /api/products` and `GET /api/products/groups` into `latestProductsMap`.
  - Opens `new EventSource('/api/products/events')`. Because Laravel's `ProductController::events()` closes immediately, `onerror` fires and activates a **60-second polling fallback** (`fetch('/api/products?t=...')` when tab is visible), plus a 5-minute visibility-change refresh.

---

## 4. State Management (`context/`)

*Laravel equivalent: Global React Context ≈ Laravel `Session` + `View::share()`, except it lives in browser RAM + `localStorage`.*

| Context | File | LocalStorage Keys Used | Responsibility |
|---|---|---|---|
| `AuthContext` | `context/AuthContext.jsx` | `vaugun_token`, `vaugun_user_offline` | Holds `user`, `token`, `loading`, `isAuthenticated`; syncs logins/logouts across browser tabs via `window.addEventListener('storage')`; exposes `login`, `sendOtp`, `loginWithOtp`, `logout`, `updateAvatar`, `updateProfile`, `updatePassword` |
| `CartContext` | `context/CartContext.jsx` | `drop_cart`, `daivika_keep_shopping_products`, `kinzo_keep_shopping_product` | Manages cart items, promotional free gifts (`freeGiftParentCartId`), `ProductGroup` bulk-discount recalculation (`recalculateCartItemPrices`), stock ceiling validation against `latestProductsMap`, and Meta Pixel `AddToCart` events |
| `WishlistContext` | `context/WishlistContext.jsx` | `wishlist` | Persists wishlist in `localStorage` and reconciles items against live `GET /api/products` |
| `AlertContext` | `context/AlertContext.jsx` | — | Promise-based `showAlert(msg, title)` and `showConfirm(msg, title)` modal dialogs |
| `ThemeContext` | `context/ThemeContext.jsx` | `daivika_theme` | Locks theme to `'daivika'` (`data-theme="daivika"` on `<html>` and `<body>`) |

---

## 5. Auth Handling & Route Protection

- **Token storage:** JWT is stored in `localStorage` under `vaugun_token` (NOT HTTP-only cookies).
- **Startup hydration:** `AuthProvider` checks `localStorage.getItem('vaugun_token')` and calls `GET /api/auth/me` with `Authorization: Bearer <token>`. On 401/invalid token, it clears state and `localStorage`; on network error, it falls back to `vaugun_user_offline`.
- **Route protection:**
  - There is **no Next.js `middleware.ts`**.
  - Protection is purely client-side via `components/ProtectedRoute.jsx`:
    - Unauthenticated → `<Navigate to="/login" replace />`
    - `adminOnly`: allows `user.role === 'admin'` or `user.role === 'staff'` (per-tab visibility for `staff` is enforced inside `AdminDashboard` and by Laravel `Permissions`).
    - `vendorOnly`: allows `user.role === 'vendor'`.
  - Real security enforcement relies on Laravel validating the Bearer JWT on every protected API call.

---

## 6. Forms, Validation, Styling & Packages

- **Forms & Validation:** No `react-hook-form`, `formik`, or `zod` is used. Forms use controlled `useState` inputs and manual validation (e.g., `hooks/useMobileAuth.js` validates Indian 10-digit mobile regex `/^[6-9]\d{9}$/`, checkout validates fields imperatively).
- **Styling:**
  - **No Tailwind CSS or UI component library (MUI/Chakra/shadcn).**
  - Styling uses global CSS files (`styles/globals.css`, `styles/App.css`, `components/PremiumHero.css`), inline JSX `style={{ ... }}` objects, and `<style dangerouslySetInnerHTML={{ ... }}>` blocks inside components.
  - Note: `styles/globals.css` enforces `border-radius: 6px !important` on buttons in many places unless overridden.
- **Environment Variables:**
  - **Server-only (runtime):** `BACKEND_URL` (used by `app/api/[...path]/route.js` and `app/sitemap.js`), `FRONTEND_URL` (used by `app/layout.jsx` `metadataBase`).
  - **Browser-exposed (`NEXT_PUBLIC_*`, baked in at `npm run build` time!):**
    - `NEXT_PUBLIC_SITE_URL`
    - `NEXT_PUBLIC_API_BASE_URL`
    - `NEXT_PUBLIC_RAZORPAY_KEY_ID`
    - `NEXT_PUBLIC_VAPID_PUBLIC_KEY`
- **Key npm Packages (`package.json`):**
  - `next` (`15.5.28`), `react` / `react-dom` (`19.2.6`): Framework & UI runtime.
  - `framer-motion` (`12.40.0`) & `gsap` (`3.15.0`): Page transitions, modals, drawers, and hero/scroll animations.
  - `lucide-react` (`^1.12.0`): Icon library.
  - `recharts` (`3.8.1`): Analytics charts in Admin & Vendor dashboards.
  - `exceljs` (`^4.4.0`): Exports orders and reports to `.xlsx` in the browser (`lib/orders-excel.js`, `lib/report-export.js`).
  - `jspdf` (`^4.2.1`) & `jspdf-autotable` (`^5.0.7`): Generates downloadable PDF invoices & reports in the browser (`app/(store)/profile/page.jsx`, `lib/report-export.js`).
  - `react-router-dom` (`^7.14.2`): Listed in `package.json`, **unused** (replaced by `hooks/useRouterShim.js`).

---

## 7. Building the Static Dashboards for Laravel (`tools/dashboards/`)

When Laravel serves `/admin/dashboard` and `/vendor/dashboard` directly (`backend/resources/views/pages/dashboard.blade.php`), it loads pre-built ESM bundles from `backend/public/dashboard/`.
If you edit `app/(admin)/`, `app/(vendor)/`, `components/`, `context/`, `hooks/`, or `lib/`, and Laravel Blade is serving the dashboards, you must rebuild them:

```bash
cd tools/dashboards
npm install   # once
npm run build # runs esbuild (tools/dashboards/build.mjs) -> outputs to backend/public/dashboard/
```
