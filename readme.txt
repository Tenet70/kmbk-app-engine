=== KMBK App Engine — Modern WordPress PWA ===
Contributors: tenet70
Tags: pwa, progressive web app, service worker, offline, add to home screen
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn WordPress into an installable PWA: service worker, install prompts, auto icons, offline mode, WooCommerce-safe caching. Pro adds Android APK.

== Description ==

KMBK App Engine transforms any WordPress site into a fast, reliable, installable Progressive Web App without writing fragile static files to your webroot.

= Free Core Features =

* **Dynamic Web App Manifest & Root-Scoped Service Worker** (`/kmbk-app-manifest.webmanifest` & `/kmbk-app-sw.js`) — works on hardened hosts and subdirectory installs.
* **One-Upload Auto Icon & iOS Splash Screen Generator** — upload a single 512x512 PNG to auto-generate 192x192, 512x512, Android Maskable safe-zone PNGs, 180x180 Apple Touch Icons, and branded iOS `apple-touch-startup-image` splash screens.
* **Richer Install UI & Modern Manifest** — upload mobile/desktop screenshots, set W3C categories, UTM `start_url` attribution, light/dark `theme-color`, iOS status bar style, `launch_handler`, and optional Android Web Share Target.
* **Bounded Smart Caching with WooCommerce & Auth Protection** — Network-First HTML with Navigation Preload, Stale-While-Revalidate assets, capped caches with TTL expiration, Range request safety, and automatic page-cache clearing on login/logout.
* **Android + iOS/iPadOS Install Banner, Gutenberg Block & Shortcode** — native install prompt, iOS/iPadOS Safari install sheet, auto/light/dark banner themes, `[kmbk_app_engine_install]`, and the `PWA Install Button` Gutenberg block.
* **Live Health Check, Conflict Detector, JSON Export/Import & WP-CLI** — real HTTP endpoint probes, competing Service Worker plugin detection, JSON settings export/import, and `wp kmbk-app` CLI commands.

== Installation ==

1. Upload `kmbk-app-engine.zip` via **Plugins -> Add New -> Upload Plugin** and activate it.
2. Go to **KMBK App Engine -> App Identity & Icons**, upload a 512x512 PNG icon, set your colors, and save.
3. Review **KMBK App Engine -> Health & Setup** to confirm all live readiness probes are green.

== Changelog ==

= 1.2.1 =
* Updated plugin descriptions.

= 1.2.0 =
* Detects the optional KMBK App Engine Pro Android app and treats it as an installed app.
* Added Android .apk download option to the install banner and shortcode button when Pro provides one.

= 1.1.1 =
* Shortened `readme.txt` short description and plugin header description to pass WordPress.org Plugin Check.
* Replaced direct `file_get_contents()` calls with `WP_Filesystem`, added missing translator comments, and used `wp_print_inline_script_tag()` in the offline fallback page.

= 1.1.0 =
* Added auto-generated branded iOS Splash Screens (`apple-touch-startup-image`), iOS status bar style, and separate Dark Mode `theme-color`.
* Added Richer PWA Install UI screenshots (mobile narrow + desktop wide), W3C app categories, `display_override`, `launch_handler`, UTM `start_url` tracking, and Android Web Share Target.
* Added bounded cache limits for pages and CSS/JS assets, configurable page TTL, Navigation Preload, Range media safety, and automatic page-cache clearing on login/logout.
* Added live HTTP probes for Manifest & Service Worker headers, conflicting PWA/Push plugin detector, JSON settings Export/Import, Gutenberg Install Button block, and `wp kmbk-app` WP-CLI commands.
* Fixed Service Worker waiting-state update reload toast, iPadOS 13+ detection, `fullscreen`/`minimal-ui` standalone mode detection, native install double-counting, and event replay timing for Pro Analytics.

= 1.0.0 =
* Initial release of KMBK App Engine Free Core.
