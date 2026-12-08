<?php
/**
 * One-upload automatic PWA icon generator (192x192, 512x512, maskable safe-zone, and 180x180 Apple Touch).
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

		// Generate Android Maskable icons with 80% inner safe zone padded by $maskable_bg.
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
	 * Create a maskable icon PNG (draws source scaled to 76% centered on a solid background canvas).
	 * Falls back to standard square resize if GD is unavailable.
	 */
	private function create_maskable_png( string $source, string $dest, int $size, string $hex_bg ): bool {
		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'imagepng' ) ) {
			return $this->resize_square_png( $source, $dest, $size );
		}

		$raw = file_get_contents( $source );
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
