<?php
/**
 * Dynamic root-scoped Service Worker endpoint (/kmbk-app-sw.js & ?kmbk_app_engine_sw=1).
 *
 * Features:
 * - Bounded page/asset/image caches with configurable TTL expiration
 * - Navigation Preload & Range request safety
 * - Proper waiting lifecycle so the Update Refresh toast works reliably
 * - Login/logout page-cache clearing via message channel
 * - Extensible JS hook (kmbk_app_engine_sw_extra_js) for Pro Web Push, Background Sync & Save-for-Offline
 *
 * @package KMBKAppEngine\Pwa
 */

declare(strict_types=1);

namespace KMBKAppEngine\Pwa;

use KMBKAppEngine\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ServiceWorkerEndpoint {

	public function register_hooks(): void {
		add_action( 'init', array( self::class, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_serve_sw' ), 1 );
	}

	public static function register_rewrite_rules(): void {
		add_rewrite_rule( '^kmbk-app-sw\.js$', 'index.php?kmbk_app_engine_sw=1', 'top' );
	}

	/**
	 * @param array<int, string> $vars Query vars.
	 * @return array<int, string>
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = 'kmbk_app_engine_sw';
		return $vars;
	}

	public function maybe_serve_sw(): void {
		if ( ! get_query_var( 'kmbk_app_engine_sw' ) ) {
			return;
		}

		$plugin   = kmbk_app_engine();
		$settings = $plugin->get_settings();
		$scope    = Plugin::default_start_path();

		$raw_exclusions = preg_split( '/\r\n|\r|\n/', (string) ( $settings['excluded_urls'] ?? '' ) ) ?: array();
		$exclusions     = array();
		foreach ( $raw_exclusions as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$exclusions[] = $line;
			}
		}

		// Always protect core WordPress admin & dynamic endpoints.
		$mandatory = array( '/wp-admin/', '/wp-login.php', '/wp-json/', '/xmlrpc.php', 'kmbk-app-sw.js' );
		if ( ! empty( $settings['bypass_woocommerce'] ) ) {
			$mandatory = array_merge( $mandatory, array( '/cart', '/checkout', '/my-account', 'wc-ajax=', 'add-to-cart=' ) );
		}
		$exclusions = array_values( array_unique( array_merge( $mandatory, $exclusions ) ) );

		$offline_url = $plugin->offline_url();
		$precache    = array( $offline_url );
		$icons       = $plugin->icons->get_active_icons();
		if ( ! empty( $icons['icon_192'] ) && 0 === strpos( (string) $icons['icon_192'], home_url() ) ) {
			$precache[] = (string) $icons['icon_192'];
		}
		if ( 'page' === (string) ( $settings['offline_mode'] ?? 'builtin' ) ) {
			$theme_css = get_stylesheet_uri();
			if ( is_string( $theme_css ) && 0 === strpos( $theme_css, home_url() ) ) {
				$precache[] = $theme_css;
			}
		}

		$cache_ver  = preg_replace( '/[^A-Za-z0-9._-]/', '', (string) ( $settings['cache_version'] ?? '1' ) ) ?: '1';
		$strategy   = in_array( $settings['cache_strategy'], array( 'balanced', 'fresh', 'offline' ), true ) ? (string) $settings['cache_strategy'] : 'balanced';
		$max_images = max( 10, min( 300, absint( $settings['max_image_entries'] ?? 60 ) ) );
		$max_pages  = max( 10, min( 200, absint( $settings['max_page_entries'] ?? 50 ) ) );
		$max_assets = max( 20, min( 300, absint( $settings['max_asset_entries'] ?? 80 ) ) );
		$ttl_hours  = max( 1, min( 720, absint( $settings['cache_ttl_hours'] ?? 24 ) ) );

		$sw_config = array(
			'cachePrefix'       => 'kmbkae-v' . $cache_ver,
			'strategy'          => $strategy,
			'offlineUrl'        => $offline_url,
			'precacheUrls'      => $precache,
			'excludedPaths'     => $exclusions,
			'maxImageEntries'   => $max_images,
			'maxPageEntries'    => $max_pages,
			'maxAssetEntries'   => $max_assets,
			'cacheTtlMs'        => $ttl_hours * 3600000,
			'navigationPreload' => ! empty( $settings['navigation_preload'] ),
			'autoSkipWaiting'   => empty( $settings['toast_update_enabled'] ),
			'bypassLoggedIn'    => ! empty( $settings['bypass_logged_in'] ),
			'defaultIcon'       => (string) ( $icons['icon_192'] ?? '' ),
			'siteOrigin'        => home_url( '/' ),
		);

		/**
		 * Filter the Service Worker runtime configuration (e.g. Pro Pre-Cache URLs, Push, Background Sync).
		 *
		 * @param array<string, mixed> $sw_config SW config.
		 * @param array<string, mixed> $settings  Plugin settings.
		 */
		$sw_config                 = (array) apply_filters( 'kmbk_app_engine_sw_config', $sw_config, $settings );
		$sw_config['precacheUrls'] = array_values( array_unique( array_filter( (array) ( $sw_config['precacheUrls'] ?? array() ) ) ) );

		/**
		 * Allow Pro add-on to append Service Worker listeners (e.g. push, notificationclick, sync).
		 *
		 * @param string               $extra_js  Extra JS code.
		 * @param array<string, mixed> $sw_config SW config.
		 * @param array<string, mixed> $settings  Plugin settings.
		 */
		$extra_js = (string) apply_filters( 'kmbk_app_engine_sw_extra_js', '', $sw_config, $settings );

		status_header( 200 );
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Service-Worker-Allowed: ' . $scope );
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );
		header( 'X-Robots-Tag: noindex' );

		$json_cfg = wp_json_encode( $sw_config, JSON_UNESCAPED_SLASHES );

		echo "/* KMBK App Engine Service Worker v" . esc_html( KMBK_APP_ENGINE_VERSION ) . " */\n";
		echo "const CFG = " . $json_cfg . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded config for JS runtime.
		echo <<<'JS'
const CACHE_PAGES  = CFG.cachePrefix + '-pages';
const CACHE_ASSETS = CFG.cachePrefix + '-assets';
const CACHE_IMAGES = CFG.cachePrefix + '-images';
const CACHE_SAVED  = 'kmbkae-saved-offline';
const ACTIVE_CACHES = [CACHE_PAGES, CACHE_ASSETS, CACHE_IMAGES, CACHE_SAVED];

function isExcluded(url) {
  if (url.searchParams.has('preview') || url.searchParams.has('customize_changeset_uuid')) {
    return true;
  }
  const full = url.pathname + url.search;
  for (let i = 0; i < CFG.excludedPaths.length; i++) {
    if (full.indexOf(CFG.excludedPaths[i]) !== -1) {
      return true;
    }
  }
  return false;
}

function isCacheableResponse(res) {
  if (!res || !res.ok || res.type === 'opaque') {
    return false;
  }
  const cc = (res.headers.get('cache-control') || '').toLowerCase();
  if (CFG.bypassLoggedIn && (cc.indexOf('no-store') !== -1 || cc.indexOf('private') !== -1)) {
    return false;
  }
  if (res.headers.get('set-cookie')) {
    return false;
  }
  return true;
}

async function putWithTimestamp(cache, req, res, maxItems) {
  try {
    const headers = new Headers(res.headers);
    headers.set('x-kmbkae-cached-at', String(Date.now()));
    const body = await res.clone().arrayBuffer();
    const stamped = new Response(body, {
      status: res.status,
      statusText: res.statusText,
      headers: headers
    });
    await cache.put(req, stamped);
    if (maxItems && maxItems > 0) {
      await trimCache(cache, maxItems);
    }
  } catch (e) {
    try {
      await cache.put(req, res.clone());
    } catch (e2) {}
  }
}

function isFresh(res) {
  if (!res) return false;
  const ttl = CFG.cacheTtlMs || 86400000;
  const ts = parseInt(res.headers.get('x-kmbkae-cached-at') || '0', 10);
  if (!ts) return true;
  return (Date.now() - ts) < ttl;
}

async function trimCache(cacheOrName, maxItems) {
  const cache = typeof cacheOrName === 'string' ? await caches.open(cacheOrName) : cacheOrName;
  const keys = await cache.keys();
  if (keys.length > maxItems) {
    const overflow = keys.length - maxItems;
    for (let i = 0; i < overflow; i++) {
      if (keys[i].url === CFG.offlineUrl) continue;
      await cache.delete(keys[i]);
    }
  }
}

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_PAGES).then(async (cache) => {
      for (const u of CFG.precacheUrls) {
        try {
          const req = new Request(u, { credentials: 'same-origin' });
          const res = await fetch(req);
          if (res && res.ok) {
            await cache.put(req, res);
          }
        } catch (e) {}
      }
    }).then(() => {
      // Only skipWaiting immediately when Update Toast is disabled; otherwise let the client show the Refresh toast.
      if (CFG.autoSkipWaiting) {
        return self.skipWaiting();
      }
    })
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    Promise.all([
      caches.keys().then((keys) =>
        Promise.all(
          keys.map((key) => {
            if (key.startsWith('kmbkae-') && ACTIVE_CACHES.indexOf(key) === -1) {
              return caches.delete(key);
            }
            return null;
          })
        )
      ),
      (CFG.navigationPreload && self.registration && self.registration.navigationPreload)
        ? self.registration.navigationPreload.enable().catch(() => {})
        : Promise.resolve()
    ]).then(() => self.clients.claim())
  );
});

self.addEventListener('message', (event) => {
  if (!event.data || !event.data.type) return;
  if (event.data.type === 'KMBKAE_SKIP_WAITING') {
    self.skipWaiting();
  } else if (event.data.type === 'KMBKAE_CLEAR_PAGE_CACHE') {
    event.waitUntil(caches.delete(CACHE_PAGES));
  } else if (event.data.type === 'KMBKAE_SAVE_OFFLINE' && event.data.url) {
    event.waitUntil(
      caches.open(CACHE_SAVED).then(async (cache) => {
        try {
          const req = new Request(event.data.url, { credentials: 'same-origin' });
          const res = await fetch(req);
          if (res && res.ok) {
            await cache.put(req, res);
          }
        } catch (e) {}
      })
    );
  } else if (event.data.type === 'KMBKAE_REMOVE_OFFLINE' && event.data.url) {
    event.waitUntil(
      caches.open(CACHE_SAVED).then((cache) => cache.delete(event.data.url))
    );
  }
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  if (req.headers.has('range')) return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (isExcluded(url)) return;

  const dest = req.destination || '';
  const isNav = req.mode === 'navigate';

  // 1. HTML Navigations
  if (isNav) {
    if (CFG.strategy === 'offline') {
      event.respondWith(
        caches.open(CACHE_PAGES).then(async (cache) => {
          const savedMatch = await caches.open(CACHE_SAVED).then((sc) => sc.match(req));
          const cached = savedMatch || await cache.match(req);
          const networkPromise = fetch(req).then((res) => {
            if (isCacheableResponse(res)) {
              putWithTimestamp(cache, req, res, CFG.maxPageEntries);
            }
            return res;
          }).catch(() => null);
          if (cached && isFresh(cached)) {
            event.waitUntil(networkPromise);
            return cached;
          }
          return (await networkPromise) || cached || (await cache.match(CFG.offlineUrl)) || Response.error();
        })
      );
      return;
    }

    // Network-First (Balanced & Fresh) with Navigation Preload & Offline Fallback
    event.respondWith(
      (async () => {
        try {
          const preloaded = event.preloadResponse ? await event.preloadResponse : null;
          const res = preloaded || await fetch(req);
          if (isCacheableResponse(res)) {
            const copy = res.clone();
            event.waitUntil(
              caches.open(CACHE_PAGES).then((cache) => putWithTimestamp(cache, req, copy, CFG.maxPageEntries))
            );
          }
          return res;
        } catch (err) {
          const saved = await caches.open(CACHE_SAVED).then((sc) => sc.match(req));
          if (saved) return saved;
          const cache = await caches.open(CACHE_PAGES);
          return (await cache.match(req)) || (await cache.match(CFG.offlineUrl)) || new Response('Offline', { status: 503, headers: { 'Content-Type': 'text/plain' } });
        }
      })()
    );
    return;
  }

  // 2. Images (Cache-First with max-entries cap)
  if (dest === 'image' || /\.(png|jpe?g|webp|avif|gif|svg|ico)$/i.test(url.pathname)) {
    event.respondWith(
      caches.open(CACHE_IMAGES).then(async (cache) => {
        const cached = await cache.match(req);
        if (cached) return cached;
        try {
          const res = await fetch(req);
          if (res && res.ok) {
            event.waitUntil(putWithTimestamp(cache, req, res.clone(), CFG.maxImageEntries));
          }
          return res;
        } catch (e) {
          return cached || Response.error();
        }
      })
    );
    return;
  }

  // 3. CSS, JS, Fonts (bounded cache)
  if (dest === 'style' || dest === 'script' || dest === 'font' || /\.(css|js|woff2?|ttf)$/i.test(url.pathname)) {
    if (CFG.strategy === 'fresh') {
      event.respondWith(
        fetch(req).then((res) => {
          if (res && res.ok) {
            const copy = res.clone();
            event.waitUntil(caches.open(CACHE_ASSETS).then((c) => putWithTimestamp(c, req, copy, CFG.maxAssetEntries)));
          }
          return res;
        }).catch(() => caches.match(req))
      );
      return;
    }

    // Stale-While-Revalidate (Balanced & Offline)
    event.respondWith(
      caches.open(CACHE_ASSETS).then(async (cache) => {
        const cached = await cache.match(req);
        const net = fetch(req).then((res) => {
          if (res && res.ok) {
            putWithTimestamp(cache, req, res.clone(), CFG.maxAssetEntries);
          }
          return res;
        }).catch(() => null);
        if (cached) {
          event.waitUntil(net);
          return cached;
        }
        return (await net) || Response.error();
      })
    );
  }
});
JS;
		if ( '' !== trim( $extra_js ) ) {
			echo "\n/* KMBK App Engine Pro Service Worker Extensions */\n";
			echo $extra_js . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted Pro module JS.
		}
		exit;
	}
}
