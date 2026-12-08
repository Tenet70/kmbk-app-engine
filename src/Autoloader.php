<?php
/**
 * Zero-dependency PSR-4 autoloader for KMBK App Engine.
 *
 * @package KMBKAppEngine
 */

declare(strict_types=1);

namespace KMBKAppEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Autoloader {

	private const PREFIX = 'KMBKAppEngine\\';

	public static function register(): void {
		spl_autoload_register( array( self::class, 'autoload' ) );
	}

	public static function autoload( string $class ): void {
		if ( 0 !== strpos( $class, self::PREFIX ) ) {
			return;
		}

		$relative = substr( $class, strlen( self::PREFIX ) );
		$file     = KMBK_APP_ENGINE_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
}
