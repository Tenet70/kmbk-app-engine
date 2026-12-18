<?php
/**
 * One-upload automatic PWA icon & iOS splash screen generator.
 *
 * Generates:
 * - 192x192 & 512x512 standard PNG icons
 * - 192x192 & 512x512 Android Maskable safe-zone PNG icons
 * - 180x180 Apple Touch Icon
 * - Branded iOS apple-touch-startup-image splash PNGs across modern iPhone & iPad viewports
 *
 * @package KMBKAppEngine\Pwa
 */

declare(strict_types=1);

namespace KMBKAppEngine\Pwa;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class IconGenerator {

	/**
	 * Standard iOS portrait & tablet splash screen specifications.
	 *
	 * @return array<string, array{w: int, h: int, dw: int, dh: int, dpr: int, orient: string}>
	 */
	public static function ios_splash_specs(): array {
		return array(
			'iphone-se'        => array( 'w' => 750,  'h' => 1334, 'dw' => 375,  'dh' => 667,  'dpr' => 2, 'orient' => 'portrait' ),
			'iphone-14'        => array( 'w' => 1170, 'h' => 2532, 'dw' => 390,  'dh' => 844,  'dpr' => 3, 'orient' => 'portrait' ),
			'iphone-15-pro'    => array( 'w' => 1179, 'h' => 2556, 'dw' => 393,  'dh' => 852,  'dpr' => 3, 'orient' => 'portrait' ),
			'iphone-16-pro'    => array( 'w' => 1206, 'h' => 2622, 'dw' => 402,  'dh' => 874,  'dpr' => 3, 'orient' => 'portrait' ),
			'iphone-15-max'    => array( 'w' => 1290, 'h' => 2796, 'dw' => 430,  'dh' => 932,  'dpr' => 3, 'orient' => 'portrait' ),
			'iphone-16-max'    => array( 'w' => 1320, 'h' => 2868, 'dw' => 440,  'dh' => 956,  'dpr' => 3, 'orient' => 'portrait' ),
			'ipad-mini-air'    => array( 'w' => 1640, 'h' => 2360, 'dw' => 820,  'dh' => 1180, 'dpr' => 2, 'orient' => 'portrait' ),
			'ipad-pro-11'      => array( 'w' => 1668, 'h' => 2388, 'dw' => 834,  'dh' => 1194, 'dpr' => 2, 'orient' => 'portrait' ),
			'ipad-pro-13'      => array( 'w' => 2048, 'h' => 2732, 'dw' => 1024, 'dh' => 1366, 'dpr' => 2, 'orient' => 'portrait' ),
		);
	}

	/**
	 * Directory where generated PWA icon variants are stored.
	 *
	 * @return array{dir: string, url: string}
	 */
	public static function icon_dir(): array {
		$uploads = wp_upload_dir();
		return array(
			'dir' => trailingslashit( $uploads['basedir'] ) . 'kmbk-app-engine/icons',
			'url' => trailingslashit( $uploads['baseurl'] ) . 'kmbk-app-engine/icons',
		);
	}

	/**
	 * Directory where generated iOS splash screens are stored.
	 *
	 * @return array{dir: string, url: string}
	 */
	public static function splash_dir(): array {
		$uploads = wp_upload_dir();
		return array(
			'dir' => trailingslashit( $uploads['basedir'] ) . 'kmbk-app-engine/splashes',
			'url' => trailingslashit( $uploads['baseurl'] ) . 'kmbk-app-engine/splashes',
		);
	}

	/**
	 * Generate all standard, maskable, and iOS icon sizes from a single WordPress attachment ID.
	 *
	 * @param int    $attachment_id Source image attachment ID.
	 * @param string $maskable_bg   Hex background fill for maskable safe-zone padding.
	 * @return array<string, string> Map of variant key => public URL.
	 */
	public function generate_from_attachment( int $attachment_id, string $maskable_bg = '#ffffff' ): array {
		if ( $attachment_id <= 0 ) {
			return array();
		}

		$source_path = get_attached_file( $attachment_id );
		if ( ! is_string( $source_path ) || '' === $source_path || ! file_exists( $source_path ) ) {
			return array();
		}

		$paths = self::icon_dir();
		if ( ! file_exists( $paths['dir'] ) && ! wp_mkdir_p( $paths['dir'] ) ) {
			return array();
		}

		$version_tag = (string) time();
		$generated   = array();

		$targets = array(
			'icon_192'  => 192,
			'icon_512'  => 512,
			'apple_180' => 180,
		);

		foreach ( $targets as $key => $size ) {
			$filename = sprintf( 'kmbkae-%s-%d.png', $key, $attachment_id );
			$dest     = trailingslashit( $paths['dir'] ) . $filename;
			if ( $this->resize_square_png( $source_path, $dest, $size ) ) {
				$generated[ $key ] = trailingslashit( $paths['url'] ) . $filename . '?v=' . $version_tag;
			}
		}

		// Generate Android Maskable icons with safe-zone centered logo on solid background.
		foreach ( array( 'maskable_192' => 192, 'maskable_512' => 512 ) as $key => $size ) {
			$filename = sprintf( 'kmbkae-%s-%d.png', $key, $attachment_id );
			$dest     = trailingslashit( $paths['dir'] ) . $filename;
			if ( $this->create_maskable_png( $source_path, $dest, $size, $maskable_bg ) ) {
				$generated[ $key ] = trailingslashit( $paths['url'] ) . $filename . '?v=' . $version_tag;
			}
		}

		return $generated;
	}

	/**
	 * Auto-generate branded iOS apple-touch-startup-image splash PNGs with centered app icon on background color.
	 *
	 * @param int    $attachment_id Source icon attachment ID.
	 * @param string $bg_hex        Splash screen background hex color.
	 * @return array<int, array{key: string, url: string, media: string}>
	 */
	public function generate_ios_splashes( int $attachment_id, string $bg_hex = '#ffffff' ): array {
		if ( $attachment_id <= 0 || ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'imagepng' ) ) {
			return array();
		}

		$source_path = get_attached_file( $attachment_id );
		if ( ! is_string( $source_path ) || '' === $source_path || ! file_exists( $source_path ) ) {
			return array();
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;
		$raw = ( $wp_filesystem instanceof \WP_Filesystem_Base ) ? $wp_filesystem->get_contents( $source_path ) : false;
		if ( false === $raw ) {
			return array();
		}

		$src_img = @imagecreatefromstring( $raw );
		if ( false === $src_img ) {
			return array();
		}

		$paths = self::splash_dir();
		if ( ! file_exists( $paths['dir'] ) && ! wp_mkdir_p( $paths['dir'] ) ) {
			imagedestroy( $src_img );
			return array();
		}

		$src_w       = imagesx( $src_img );
		$src_h       = imagesy( $src_img );
		list( $r, $g, $b ) = $this->hex_to_rgb( $bg_hex );
		$version_tag = (string) time();
		$splashes    = array();

		foreach ( self::ios_splash_specs() as $key => $spec ) {
			$w = (int) $spec['w'];
			$h = (int) $spec['h'];

			$canvas = imagecreatetruecolor( $w, $h );
			if ( false === $canvas ) {
				continue;
			}

			$bg_color = imagecolorallocate( $canvas, $r, $g, $b );
			imagefilledrectangle( $canvas, 0, 0, $w, $h, $bg_color );
			imagealphablending( $canvas, true );

			// Place centered icon at ~28% of the narrower screen dimension, capped at 360px.
			$icon_px = min( 360, (int) round( min( $w, $h ) * 0.28 ) );
			$dx      = (int) round( ( $w - $icon_px ) / 2 );
			$dy      = (int) round( ( $h - $icon_px ) / 2 );

			imagecopyresampled( $canvas, $src_img, $dx, $dy, 0, 0, $icon_px, $icon_px, $src_w, $src_h );

			$filename = sprintf( 'kmbkae-splash-%s-%d.png', $key, $attachment_id );
			$dest     = trailingslashit( $paths['dir'] ) . $filename;
			$ok       = imagepng( $canvas, $dest, 7 );
			imagedestroy( $canvas );

			if ( $ok && file_exists( $dest ) ) {
				$media      = sprintf(
					'screen and (device-width: %dpx) and (device-height: %dpx) and (-webkit-device-pixel-ratio: %d) and (orientation: %s)',
					(int) $spec['dw'],
					(int) $spec['dh'],
					(int) $spec['dpr'],
					(string) $spec['orient']
				);
				$splashes[] = array(
					'key'   => $key,
					'url'   => trailingslashit( $paths['url'] ) . $filename . '?v=' . $version_tag,
					'media' => $media,
				);
			}
		}

		imagedestroy( $src_img );
		return $splashes;
	}

	/**
	 * Resolve effective icon URLs (falls back to WP Site Icon if user hasn't picked a dedicated app icon).
	 *
	 * @return array<string, string>
	 */
	public function get_active_icons(): array {
		$settings  = kmbk_app_engine()->get_settings();
		$generated = is_array( $settings['generated_icons'] ?? null ) ? $settings['generated_icons'] : array();

		if ( ! empty( $generated['icon_192'] ) && ! empty( $generated['icon_512'] ) ) {
			return $generated;
		}

		// Fallback to WordPress Site Icon (Customizer) if configured.
		$site_icon_192 = get_site_icon_url( 192 );
		$site_icon_512 = get_site_icon_url( 512 );
		$site_icon_180 = get_site_icon_url( 180 );

		$fallback = array();
		if ( '' !== $site_icon_192 ) {
			$fallback['icon_192'] = $site_icon_192;
		}
		if ( '' !== $site_icon_512 ) {
			$fallback['icon_512'] = $site_icon_512;
		}
		if ( '' !== $site_icon_180 ) {
			$fallback['apple_180'] = $site_icon_180;
		}

		return array_merge( $fallback, $generated );
	}

	/**
	 * Resize source image to an exact square PNG via WP_Image_Editor.
	 */
	private function resize_square_png( string $source, string $dest, int $size ): bool {
		$editor = wp_get_image_editor( $source );
		if ( is_wp_error( $editor ) ) {
			return false;
		}

		$resized = $editor->resize( $size, $size, true );
		if ( is_wp_error( $resized ) ) {
			return false;
		}

		$saved = $editor->save( $dest, 'image/png' );
		return ! is_wp_error( $saved ) && file_exists( $dest );
	}

	/**
	 * Create a maskable icon PNG (draws source scaled to 74% centered on a solid background canvas).
	 * Falls back to standard square resize if GD is unavailable.
	 */
	private function create_maskable_png( string $source, string $dest, int $size, string $hex_bg ): bool {
		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'imagepng' ) ) {
			return $this->resize_square_png( $source, $dest, $size );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;
		$raw = ( $wp_filesystem instanceof \WP_Filesystem_Base ) ? $wp_filesystem->get_contents( $source ) : false;
		if ( false === $raw ) {
			return false;
		}

		$src_img = @imagecreatefromstring( $raw );
		if ( false === $src_img ) {
			return $this->resize_square_png( $source, $dest, $size );
		}

		$canvas = imagecreatetruecolor( $size, $size );
		if ( false === $canvas ) {
			imagedestroy( $src_img );
			return false;
		}

		list( $r, $g, $b ) = $this->hex_to_rgb( $hex_bg );
		$bg_color          = imagecolorallocate( $canvas, $r, $g, $b );
		imagefilledrectangle( $canvas, 0, 0, $size, $size, $bg_color );
		imagealphablending( $canvas, true );

		$src_w = imagesx( $src_img );
		$src_h = imagesy( $src_img );

		// W3C Maskable safe zone is central 80% circle; 74% leaves comfortable breathing room.
		$inner  = (int) round( $size * 0.74 );
		$offset = (int) round( ( $size - $inner ) / 2 );

		imagecopyresampled( $canvas, $src_img, $offset, $offset, 0, 0, $inner, $inner, $src_w, $src_h );

		$ok = imagepng( $canvas, $dest, 6 );
		imagedestroy( $src_img );
		imagedestroy( $canvas );

		return (bool) $ok && file_exists( $dest );
	}

	/**
	 * Convert a hex color string to RGB integers.
	 *
	 * @return array{0: int, 1: int, 2: int}
	 */
	private function hex_to_rgb( string $hex ): array {
		$clean = ltrim( trim( $hex ), '#' );
		if ( 3 === strlen( $clean ) ) {
			$clean = $clean[0] . $clean[0] . $clean[1] . $clean[1] . $clean[2] . $clean[2];
		}
		if ( 6 !== strlen( $clean ) || ! ctype_xdigit( $clean ) ) {
			return array( 255, 255, 255 );
		}

		return array(
			(int) hexdec( substr( $clean, 0, 2 ) ),
			(int) hexdec( substr( $clean, 2, 2 ) ),
			(int) hexdec( substr( $clean, 4, 2 ) ),
		);
	}
}
