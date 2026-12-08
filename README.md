# KMBK App Engine — Modern WordPress PWA

Turn any WordPress site into a fast, installable Progressive Web App with zero fragile webroot file writes, automatic Maskable + iOS icon generation, WooCommerce-safe smart caching, guided Android + iOS install prompts, and a branded offline fallback screen.

## Free Core Features

- **Dynamic Manifest & Root-Scoped Service Worker:** Served cleanly via `/kmbk-app-manifest.webmanifest` and `/kmbk-app-sw.js` (`Service-Worker-Allowed: /`) with automatic query fallbacks — works reliably on hardened hosts and subdirectory installs.
- **One-Upload Auto Icon Generator:** Upload one 512×512 PNG and automatically generate `192×192`, `512×512`, Android safe-zone **Maskable** icons, and `180×180` iOS `apple-touch-icon`.
- **Smart WooCommerce & Logged-In Safe Caching:**
  - Balanced (`Network-First` HTML, `Stale-While-Revalidate` CSS/JS, capped `Cache-First` images), Fresh-First, and Offline-Heavy presets
  - Automatic protection for `/wp-admin/`, `/wp-login.php`, `/wp-json/`, WooCommerce cart/checkout/my-account, and `private`/`no-store` responses (logged-in users & KMBK Member Engine gated pages)
- **Guided Android + iOS Install Prompts & Shortcode:** Native `beforeinstallprompt` banner on Chrome/Edge/Android, guided *"Tap Share → Add to Home Screen"* sheet on iOS Safari, dismiss cooldowns, and `[kmbk_app_engine_install label="Install App"]`.
- **Branded Offline Fallback & Live Toasts:** Built-in auto-reconnecting offline card (or pick any WP page), online/offline connection toasts, and *"New version available — Refresh"* Service Worker update prompts.
- **PWA Readiness Health Check:** Live dashboard verifying HTTPS, manifest, Service Worker, icons, and 1-click cache busting.

## Extend with KMBK App Engine Pro (`kmbk-app-engine-pro`)

Install the companion **KMBK App Engine Pro** add-on alongside KMBK App Engine Free to unlock:

- **Mobile App-Shell Bottom Tab Bar:** Up to 5 custom native-feel navigation tabs shown exclusively when launched as an installed standalone app.
- **Pull-to-Refresh (Standalone Mode):** Native swipe-down refresh gesture for installed mobile apps.
- **Home Screen App Shortcuts:** Long-press icon quick actions in `manifest.webmanifest`.
- **Offline Pre-Cache URLs:** Pre-fetch key pages on Service Worker install for instant zero-network offline loading.
- **Install & Standalone Analytics:** Track installs, prompt dismissals, and standalone launches locally and automatically forward events to **KMBK Metric Engine** when installed.

## License

KMBK App Engine Free is open-source software licensed under the [GNU General Public License v2.0 or later](LICENSE) (`GPL-2.0-or-later`).
