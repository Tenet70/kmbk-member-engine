<?php
/**
 * Zero-dependency PSR-4 autoloader for KMBK Member Engine.
 *
 * @package KMBKMemberEngine
 */

declare(strict_types=1);

namespace KMBKMemberEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Autoloader {

	/**
	 * Namespace prefix.
	 */
	private const PREFIX = 'KMBKMemberEngine\\';

	/**
	 * Register the autoloader.
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'autoload' ) );
	}

	/**
	 * Load a class file matching the KMBK Member Engine namespace.
	 *
	 * @param string $class Fully-qualified class name.
	 */
	public static function autoload( string $class ): void {
		if ( 0 !== strpos( $class, self::PREFIX ) ) {
			return;
		}

		$relative = substr( $class, strlen( self::PREFIX ) );
		$file     = KMBK_MEMBER_ENGINE_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
}
