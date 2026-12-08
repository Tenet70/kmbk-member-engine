<?php
/**
 * Frontend & Dynamic Brand CSS Variables Asset Loader.
 *
 * @package MemberCraft\Frontend
 */

declare(strict_types=1);

namespace MemberCraft\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Assets {

	public function register_hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
	}

	/**
	 * Enqueue frontend stylesheet, dynamic brand CSS variables, and lightweight JS.
	 */
	public function enqueue_frontend(): void {
		wp_enqueue_style(
			'membercraft-frontend',
			MEMBERCRAFT_URL . 'assets/css/frontend.css',
			array(),
			MEMBERCRAFT_VERSION
		);

		$style = membercraft()->get_style_settings();

		$primary     = sanitize_hex_color( (string) $style['primary_color'] ) ?: '#4f46e5';
		$primary_hov = sanitize_hex_color( (string) $style['primary_hover'] ) ?: '#4338ca';
		$accent      = sanitize_hex_color( (string) $style['accent_color'] ) ?: '#10b981';
		$surface     = sanitize_hex_color( (string) $style['surface_color'] ) ?: '#ffffff';
		$border      = sanitize_hex_color( (string) $style['border_color'] ) ?: '#e5e7eb';
		$text        = sanitize_hex_color( (string) $style['text_color'] ) ?: '#111827';
		$muted       = sanitize_hex_color( (string) $style['muted_text_color'] ) ?: '#6b7280';
		$radius      = max( 0, min( 40, (int) $style['border_radius'] ) );
		$btn_radius  = ( 'pill' === $style['button_style'] ) ? '9999px' : max( 4, min( 24, $radius ) ) . 'px';

		$inline_css = ":root {
			--mc-primary: {$primary};
			--mc-primary-hover: {$primary_hov};
			--mc-accent: {$accent};
			--mc-surface: {$surface};
			--mc-border: {$border};
			--mc-text: {$text};
			--mc-muted: {$muted};
			--mc-radius: {$radius}px;
			--mc-btn-radius: {$btn_radius};
		}";

		if ( ! empty( $style['custom_css'] ) ) {
			$inline_css .= "\n" . wp_strip_all_tags( (string) $style['custom_css'] );
		}

		wp_add_inline_style( 'membercraft-frontend', $inline_css );

		wp_enqueue_script(
			'membercraft-frontend',
			MEMBERCRAFT_URL . 'assets/js/frontend.js',
			array(),
			MEMBERCRAFT_VERSION,
			true
		);
	}

	/**
	 * Enqueue admin stylesheet & scripts on MemberCraft screens and Pages/Posts list tables.
	 */
	public function enqueue_admin( string $hook_suffix ): void {
		$is_mc_screen   = ( false !== strpos( $hook_suffix, 'membercraft' ) );
		$is_posts_table = ( 'edit.php' === $hook_suffix );

		if ( ! $is_mc_screen && ! $is_posts_table ) {
			return;
		}

		if ( $is_mc_screen ) {
			wp_enqueue_style(
				'membercraft-admin',
				MEMBERCRAFT_URL . 'assets/css/admin.css',
				array(),
				MEMBERCRAFT_VERSION
			);
		}

		wp_enqueue_script(
			'membercraft-admin',
			MEMBERCRAFT_URL . 'assets/js/admin.js',
			array(),
			MEMBERCRAFT_VERSION,
			true
		);
	}
}
