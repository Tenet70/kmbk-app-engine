<?php
/**
 * Dynamic root-scoped Service Worker endpoint (/kmbk-app-sw.js & ?kmbk_app_engine_sw=1).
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

		$offline_url  = $plugin->offline_url();
		$precache     = array( $offline_url );
		$cache_ver    = preg_replace( '/[^A-Za-z0-9._-]/', '', (string) ( $settings['cache_version'] ?? '1' ) ) ?: '1';
		$strategy     = in_array( $settings['cache_strategy'], array( 'balanced', 'fresh', 'offline' ), true ) ? $settings['cache_strategy'] : 'balanced';
		$max_images   = max( 10, min( 300, absint( $settings['max_image_entries'] ?? 60 ) ) );

		$sw_config = array(
			'cachePrefix'     => 'kmbkae-v' . $cache_ver,
			'strategy'        => $strategy,
			'offlineUrl'      => $offline_url,
			'precacheUrls'    => $precache,
			'excludedPaths'   => $exclusions,
			'maxImageEntries' => $max_images,
			'bypassLoggedIn'  => ! empty( $settings['bypass_logged_in'] ),
		);

		/**
		 * Filter the Service Worker runtime configuration (e.g. Pro Pre-Cache URLs).
		 *
		 * @param array<string, mixed> $sw_config SW config.
		 * @param array<string, mixed> $settings  Plugin settings.
		 */
		$sw_config = (array) apply_filters( 'kmbk_app_engine_sw_config', $sw_config, $settings );
		$sw_config['precacheUrls'] = array_values( array_unique( array_filter( (array) ( $sw_config['precacheUrls'] ?? array() ) ) ) );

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
const ACTIVE_CACHES = [CACHE_PAGES, CACHE_ASSETS, CACHE_IMAGES];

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

async function trimCache(cacheName, maxItems) {
  const cache = await caches.open(cacheName);
  const keys = await cache.keys();
  if (keys.length > maxItems) {
    await cache.delete(keys[0]);
    return trimCache(cacheName, maxItems);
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
    }).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys.map((key) => {
          if (key.startsWith('kmbkae-') && ACTIVE_CACHES.indexOf(key) === -1) {
            return caches.delete(key);
          }
          return null;
        })
      )
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'KMBKAE_SKIP_WAITING') {
    self.skipWaiting();
  }
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (isExcluded(url)) return;

  const dest = req.destination || '';
  const isNav = req.mode === 'navigate' || (req.headers.get('accept') || '').indexOf('text/html') !== -1;

  // 1. HTML Navigations
  if (isNav) {
    if (CFG.strategy === 'offline') {
      event.respondWith(
        caches.open(CACHE_PAGES).then(async (cache) => {
          const cached = await cache.match(req);
          const networkPromise = fetch(req).then((res) => {
            if (isCacheableResponse(res)) {
              cache.put(req, res.clone());
            }
            return res;
          }).catch(() => null);
          return cached || (await networkPromise) || (await cache.match(CFG.offlineUrl)) || Response.error();
        })
      );
      return;
    }

    // Network-First (Balanced & Fresh) with offline fallback
    event.respondWith(
      fetch(req).then((res) => {
        if (isCacheableResponse(res)) {
          const copy = res.clone();
          caches.open(CACHE_PAGES).then((cache) => cache.put(req, copy));
        }
        return res;
      }).catch(async () => {
        const cache = await caches.open(CACHE_PAGES);
        return (await cache.match(req)) || (await cache.match(CFG.offlineUrl)) || new Response('Offline', { status: 503, headers: { 'Content-Type': 'text/plain' } });
      })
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
            cache.put(req, res.clone()).then(() => trimCache(CACHE_IMAGES, CFG.maxImageEntries));
          }
          return res;
        } catch (e) {
          return cached || Response.error();
        }
      })
    );
    return;
  }

  // 3. CSS, JS, Fonts
  if (dest === 'style' || dest === 'script' || dest === 'font' || /\.(css|js|woff2?|ttf)$/i.test(url.pathname)) {
    if (CFG.strategy === 'fresh') {
      event.respondWith(
        fetch(req).then((res) => {
          if (res && res.ok) {
            const copy = res.clone();
            caches.open(CACHE_ASSETS).then((c) => c.put(req, copy));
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
            cache.put(req, res.clone());
          }
          return res;
        }).catch(() => null);
        return cached || (await net) || Response.error();
      })
    );
  }
});
JS;
		exit;
	}
}
