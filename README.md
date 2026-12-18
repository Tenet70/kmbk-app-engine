# KMBK App Engine — Modern WordPress PWA

Turn any WordPress site into a fast, installable Progressive Web App with zero fragile webroot file writes, automatic Maskable + iOS touch & splash screen generation, richer install screenshots, WooCommerce-safe bounded caching, guided Android + iOS/iPadOS install prompts, Gutenberg block, WP-CLI, and a live HTTP endpoint Health Check.

## Free Core Features (v1.2.0)

- **Dynamic Manifest & Root-Scoped Service Worker:** Served cleanly via `/kmbk-app-manifest.webmanifest` and `/kmbk-app-sw.js` (`Service-Worker-Allowed: /`) with automatic query fallbacks — works reliably on hardened hosts and subdirectory installs.
- **Richer PWA Install UI & Modern Manifest Fields:** Upload mobile (narrow) & desktop (wide) screenshots to unlock Chrome/Edge's App-Store-style install dialog, configure W3C categories, `display_override`, `launch_handler` (`navigate-existing`), optional **UTM `start_url` tracking**, and Android **Web Share Target** (`share_target`).
- **One-Upload Auto Icon & iOS Splash Generator:** Upload one 512×512 PNG to automatically generate `192×192`, `512×512`, Android safe-zone **Maskable** icons, `180×180` Apple Touch Icon, and branded `apple-touch-startup-image` **iOS Splash Screens** across modern iPhone & iPad viewports — plus configurable iOS status bar style and light/dark `theme-color`.
- **Smart Bounded Caching with WooCommerce & Auth Safety:**
  - Balanced (`Network-First` HTML + **Navigation Preload**, `Stale-While-Revalidate` CSS/JS, capped `Cache-First` images), Fresh-First, and Offline-Heavy presets
  - Configurable max entries for Pages, CSS/JS, and Images + Page TTL expiration
  - Automatic protection for `/wp-admin/`, `/wp-login.php`, `/wp-json/`, `Range` media requests, WooCommerce cart/checkout/my-account, `private`/`no-store` responses, and **automatic page-cache clearing on login/logout**
- **Guided Android + iOS/iPadOS Install Prompts, Gutenberg Block & Shortcode:** Native `beforeinstallprompt` banner on Chrome/Edge/Android, guided *"Tap Share → Add to Home Screen"* sheet on iOS & iPadOS 13+ Safari, auto/light/dark banner themes, dismiss cooldowns, `[kmbk_app_engine_install]`, and the **PWA Install Button** Gutenberg block (`kmbk-app-engine/install-button`).
- **Branded Offline Fallback & Safe Update Toasts:** Built-in auto-reconnecting offline card (or custom WP page with theme CSS precached), online/offline connection toasts, and proper waiting-state *"New version available — Refresh"* Service Worker updates.
- **Live Health Check, Conflict Detector, JSON Export/Import & WP-CLI:** Real HTTP probes verifying Manifest JSON and Service Worker `Service-Worker-Allowed` headers, competing PWA/Push plugin detection, JSON settings export/import, and `wp kmbk-app` CLI commands (`status`, `bump-cache`, `regen-icons`, `flush-rewrites`, `export`, `import`).

## Extend with KMBK App Engine Pro (`kmbk-app-engine-pro`)

Install the companion **KMBK App Engine Pro** add-on alongside KMBK App Engine Free to unlock:

- **Self-Hosted VAPID Web Push Notifications (`web_push`):** Zero-SaaS RFC 8291/8292 encrypted Web Push for Chrome, Edge, Firefox, Android, and iOS 16.4+ PWAs with floating bell & soft opt-in prompt, broadcast composer, audience segmentation, click-through tracking, per-post publish alerts, and WooCommerce order status notifications.
- **Native Mobile App-Shell (`app_shell`):** Standalone Top App Header Bar (Back + Title + native Web Share API), Bottom Tab Navigation Bar with 18 SVG icons + custom icon URLs, live WooCommerce cart count badge, Home Screen App Badging API (`navigator.setAppBadge`), improved Pull-to-Refresh, and standalone CSS.
- **Smart Prompt Targeting & Desktop QR Code (`prompt_targeting`):** Delay, minimum pageviews, scroll depth %, device targeting, URL/logged-in exclusions, and self-contained SVG QR code shortcode (`[kmbk_app_engine_qr]`).
- **Home Screen Shortcuts, Dynamic Pre-Caching & Offline Queue (`shortcuts`):** Up to 6 long-press shortcuts with icons, automatic pre-caching of Homepage / Latest N Posts / WP Nav Menu / WooCommerce Shop & Categories, reader `[kmbk_app_engine_save_offline]` button, and offline POST form queue with auto-replay.
- **1-Click Android APK & Domain Verification (`store_packaging`):** Generate a signed, sideloadable Android `.apk` of your PWA on your own server (no Google Play account or Java SDK needed), with QR code + direct download link, `[kmbk_app_android_apk]` shortcode/block and optional install-banner download. Also serves `/.well-known/assetlinks.json` and `/.well-known/apple-app-site-association`.
- **Time-Series PWA Analytics (`analytics`):** Atomic daily counters with 7/30/90-day trend chart, Android/iOS/Desktop breakdown, bot/rate-limit protection, CSV export, and automatic forwarding to **KMBK Metric Engine**.

## License

KMBK App Engine Free is open-source software licensed under the [GNU General Public License v2.0 or later](LICENSE) (`GPL-2.0-or-later`).
