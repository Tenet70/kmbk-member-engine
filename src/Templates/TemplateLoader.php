<?php
/**
 * Theme-overridable template loader (WooCommerce-style).
 *
 * Themes can override any template by placing a file at:
 *   your-theme/kmbk-member-engine/{template-name}.php
 *
 * @package KMBKMemberEngine\Templates
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Templates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TemplateLoader {

	/**
	 * Locate a template file, checking child theme, parent theme, then plugin.
	 *
	 * @param string $template_name Relative file name (e.g. 'pricing-table.php').
	 */
	public function locate( string $template_name ): string {
		$template_name = ltrim( $template_name, '/' );

		$theme_template = locate_template(
			array(
				'kmbk-member-engine/' . $template_name,
			)
		);

		if ( $theme_template ) {
			return (string) apply_filters( 'kmbk_member_engine_locate_template', $theme_template, $template_name );
		}

		$plugin_template = KMBK_MEMBER_ENGINE_PATH . 'templates/' . $template_name;
		return (string) apply_filters( 'kmbk_member_engine_locate_template', $plugin_template, $template_name );
	}

	/**
	 * Render a template and return its HTML string.
	 *
	 * @param string               $template_name Template filename.
	 * @param array<string, mixed> $args          Variables exposed to the template.
	 */
	public function render( string $template_name, array $args = array() ): string {
		$file = $this->locate( $template_name );

		if ( ! file_exists( $file ) ) {
			return '';
		}

		$args = (array) apply_filters( 'kmbk_member_engine_template_args', $args, $template_name );

		ob_start();
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		extract( $args, EXTR_SKIP );
		include $file;
		return (string) ob_get_clean();
	}
}
