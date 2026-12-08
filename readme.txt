=== KMBK App Engine — Modern WordPress PWA ===
Contributors: tenet70
Tags: pwa, progressive web app, service worker, offline, add to home screen
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Modern Progressive Web App engine for WordPress with dynamic root-scoped Service Workers, auto maskable & iOS icons, WooCommerce-safe caching, and guided Android + iOS install prompts.

== Description ==

KMBK App Engine transforms any WordPress site into a fast, reliable, installable Progressive Web App without writing fragile static files to your webroot.

= Free Core Features =

* **Dynamic Web App Manifest & Root-Scoped Service Worker** (`/kmbk-app-manifest.webmanifest` & `/kmbk-app-sw.js`) — works on hardened hosts and subdirectory installs.
* **One-Upload Auto Icon Generator** — upload a single 512x512 PNG to auto-generate 192x192, 512x512, Android Maskable safe-zone PNGs, and 180x180 Apple Touch Icons.
* **Smart Caching with WooCommerce & Logged-In Protection** — Network-First HTML, Stale-While-Revalidate assets, capped Cache-First images, and automatic bypass for admin, WooCommerce cart/checkout, and private/logged-in pages.
* **Android + iOS Install Banner & Shortcode** — native install prompt on Chrome/Edge/Android, guided "Share -> Add to Home Screen" sheet on iOS Safari, and `[kmbk_app_engine_install]`.
* **Branded Offline Fallback & Live Status Toasts** — built-in auto-reconnecting offline screen or custom WordPress page, plus Service Worker update refresh prompts.
* **Live PWA Health Check** — verify HTTPS, icons, manifest, and cache status with 1-click Service Worker cache busting.

== Installation ==

1. Upload `kmbk-app-engine.zip` via **Plugins -> Add New -> Upload Plugin** and activate it.
2. Go to **KMBK App Engine -> App Identity & Icons**, upload a 512x512 PNG icon, set your colors, and save.
3. Review **KMBK App Engine -> Health & Setup** to confirm all readiness checks are green.

== Changelog ==

= 1.0.0 =
* Initial release of KMBK App Engine Free Core.
