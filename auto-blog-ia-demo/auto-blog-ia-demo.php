<?php
/**
 * Plugin Name: Auto Blog IA (Demo)
 * Plugin URI: https://mintuicion.com
 * Description: Demo version of Auto Blog IA. Generates draft posts as native Gutenberg blocks with Google Gemini from a topic queue, in the background. Limited for portfolio purposes.
 * Version: 0.2.0-demo
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Juan Jiménez-Castellanos-Carmona (Mintuicion)
 * Author URI: https://mintuicion.com
 * License: Proprietary - All rights reserved
 * License URI: https://mintuicion.com
 * Text Domain: auto-blog-ia-demo
 * Domain Path: /languages
 */

/*
 * Copyright (c) 2026 Juan Jiménez-Castellanos-Carmona (Mintuicion). All rights reserved.
 * Published for portfolio and evaluation purposes only. Use, copying, modification
 * or distribution requires prior written permission from the author.
 * See the LICENSE file in the repository root.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reduced demo: keeps the architecture of the full plugin (queue, scheduling,
 * lock, log, admin panel and block generation) with a single AI provider and
 * demo limits. All user-facing strings are translatable (text domain
 * "auto-blog-ia-demo"); English is the source language and Spanish is bundled.
 */
final class ABIAD {

	const VERSION = '0.2.0-demo';
	const DOMAIN  = 'auto-blog-ia-demo';
	const HOOK    = 'abiad_cron_run';
	const OPT     = 'abiad_settings';
	const QUEUE   = 'abiad_queue';
	const LOG     = 'abiad_log';
	const SCHED   = 'abiad_schedule';
	const LOCK    = 'abiad_lock';
	const COUNT   = 'abiad_count';

	/** Demo limits. */
	const MAX_QUEUE = 5;
	const MAX_POSTS = 10;

	private static $inst = null;

	public static function instance() {
		if ( null === self::$inst ) {
			self::$inst = new self();
		}
		return self::$inst;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_filter( 'load_textdomain_mofile', array( $this, 'mofile_fallback' ), 10, 2 );
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( self::HOOK, array( $this, 'cron_run' ) );
		foreach ( array( 'save_settings', 'save_queue', 'save_schedule', 'run_now', 'clear_log', 'test_ai' ) as $a ) {
			add_action( 'admin_post_abiad_' . $a, array( $this, 'handle_' . $a ) );
		}
	}

	/* ==================================================================
	 * INTERNATIONALIZATION
	 * ================================================================== */

	public function load_textdomain() {
		load_plugin_textdomain( self::DOMAIN, false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}

	/**
	 * Any Spanish locale (es_MX, es_AR, ...) without its own file falls back
	 * to the bundled es_ES translation.
	 */
	public function mofile_fallback( $mofile, $domain ) {
		if ( self::DOMAIN === $domain && ! file_exists( $mofile ) && 0 === strpos( basename( $mofile ), self::DOMAIN . '-es_' ) ) {
			$fallback = plugin_dir_path( __FILE__ ) . 'languages/' . self::DOMAIN . '-es_ES.mo';
			if ( file_exists( $fallback ) ) {
				return $fallback;
			}
		}
		return $mofile;
	}

	private function is_spanish_site() {
		return 0 === strpos( determine_locale(), 'es' );
	}

	/* ==================================================================
	 * SETTINGS
	 * ================================================================== */

	public function defaults() {
		$es = $this->is_spanish_site();
		return array(
			'gemini_key'   => '',
			'gemini_model' => 'gemini-flash-latest',
			// These two are sent to the AI as-is, so they follow the site language.
			'language'     => $es ? 'español de España' : 'English',
			'tone'         => $es ? 'cercano y profesional' : 'friendly and professional',
			'site_context' => '',
			'words'        => 800,
			'post_status'  => 'draft',
		);
	}

	/** The API key may be set in wp-config.php; that definition takes priority. */
	private function opt( $key ) {
		if ( 'gemini_key' === $key && defined( 'ABIAD_GEMINI_KEY' ) && ABIAD_GEMINI_KEY ) {
			return ABIAD_GEMINI_KEY;
		}
		$o = wp_parse_args( get_option( self::OPT, array() ), $this->defaults() );
		return isset( $o[ $key ] ) ? $o[ $key ] : '';
	}

	/* ==================================================================
	 * MENU AND ADMIN PAGE
	 * ================================================================== */

	public function menu() {
		add_menu_page( 'Auto Blog IA (Demo)', 'Auto Blog IA Demo', 'manage_options', 'auto-blog-ia-demo', array( $this, 'page' ), 'dashicons-edit-page', 58 );
	}

	private function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'auto-blog-ia-demo' ), 403 );
		}
		check_admin_referer( 'abiad_' . $action );
	}

	private function back( $tab, $ok, $msg ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => 'auto-blog-ia-demo',
					'tab'       => $tab,
					'abiad_ok'  => $ok ? 1 : 0,
					'abiad_msg' => rawurlencode( $msg ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	private function form_open( $action ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="abiad_' . esc_attr( $action ) . '" />';
		wp_nonce_field( 'abiad_' . $action );
	}

	public function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array(
			'settings' => __( 'Settings', 'auto-blog-ia-demo' ),
			'queue'    => __( 'Topic queue', 'auto-blog-ia-demo' ),
			'schedule' => __( 'Schedule', 'auto-blog-ia-demo' ),
			'log'      => __( 'Log', 'auto-blog-ia-demo' ),
			'about'    => __( 'About this demo', 'auto-blog-ia-demo' ),
		);
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'settings';
		}

		echo '<div class="wrap"><h1>Auto Blog IA <small>(Demo)</small></h1>';
		if ( isset( $_GET['abiad_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$cls = ! empty( $_GET['abiad_ok'] ) ? 'notice-success' : 'notice-error'; // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice ' . esc_attr( $cls ) . ' is-dismissible"><p>' . esc_html( wp_unslash( $_GET['abiad_msg'] ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'Demo version.', 'auto-blog-ia-demo' ) . '</strong> '
			. esc_html(
				sprintf(
					/* translators: 1: max topics in queue, 2: max generated posts, 3: posts generated so far */
					__( 'Limits: %1$d topics in the queue and %2$d generated posts in total (%3$d used).', 'auto-blog-ia-demo' ),
					self::MAX_QUEUE,
					self::MAX_POSTS,
					(int) get_option( self::COUNT, 0 )
				)
			) . '</p></div>';

		echo '<h2 class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $label ) {
			printf(
				'<a href="%s" class="nav-tab %s">%s</a>',
				esc_url( admin_url( 'admin.php?page=auto-blog-ia-demo&tab=' . $k ) ),
				esc_attr( $k === $tab ? 'nav-tab-active' : '' ),
				esc_html( $label )
			);
		}
		echo '</h2>';
		call_user_func( array( $this, 'tab_' . $tab ) );
		echo '<hr><p style="color:#646970">Auto Blog IA Demo v' . esc_html( self::VERSION ) . ' · ' . esc_html__( 'Developed by', 'auto-blog-ia-demo' ) . ' <strong>Juan Jiménez-Castellanos-Carmona</strong> (Mintuicion) · <a href="https://mintuicion.com" target="_blank" rel="noopener">mintuicion.com</a></p>';
		echo '</div>';
	}

	private function tab_settings() {
		$locked = defined( 'ABIAD_GEMINI_KEY' ) && ABIAD_GEMINI_KEY;
		$has    = $locked || '' !== (string) $this->opt( 'gemini_key' );
		$status = (string) $this->opt( 'post_status' );
		$link   = '<a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">aistudio.google.com/apikey</a>';

		$this->form_open( 'save_settings' );
		echo '<table class="form-table" role="presentation">';

		echo '<tr><th scope="row">' . esc_html__( 'Gemini API key', 'auto-blog-ia-demo' ) . '</th><td>';
		if ( $locked ) {
			echo '<em>' . esc_html__( 'Defined in wp-config.php (ABIAD_GEMINI_KEY)', 'auto-blog-ia-demo' ) . '</em>';
		} else {
			printf(
				'<input type="password" name="gemini_key" value="" class="regular-text" autocomplete="new-password" placeholder="%s" />',
				esc_attr( $has ? __( '•••••••• saved (leave empty to keep it)', 'auto-blog-ia-demo' ) : __( 'Paste your key here', 'auto-blog-ia-demo' ) )
			);
		}
		/* translators: %s: link to Google AI Studio */
		echo '<p class="description">' . wp_kses( sprintf( __( 'Get a free one at %s.', 'auto-blog-ia-demo' ), $link ), $this->allowed_html() ) . '</p></td></tr>';

		/* translators: %s: default model name */
		$model_desc = sprintf( __( 'Default: %s.', 'auto-blog-ia-demo' ), '<code>gemini-flash-latest</code>' );
		printf(
			'<tr><th scope="row">%s</th><td><input type="text" name="gemini_model" value="%s" class="regular-text" /><p class="description">%s</p></td></tr>',
			esc_html__( 'Model', 'auto-blog-ia-demo' ),
			esc_attr( $this->opt( 'gemini_model' ) ),
			wp_kses( $model_desc, $this->allowed_html() )
		);
		printf(
			'<tr><th scope="row">%s</th><td><input type="text" name="language" value="%s" class="regular-text" /><p class="description">%s</p></td></tr>',
			esc_html__( 'Language', 'auto-blog-ia-demo' ),
			esc_attr( $this->opt( 'language' ) ),
			esc_html__( 'The language the articles are written in.', 'auto-blog-ia-demo' )
		);
		printf(
			'<tr><th scope="row">%s</th><td><input type="text" name="tone" value="%s" class="regular-text" /></td></tr>',
			esc_html__( 'Tone', 'auto-blog-ia-demo' ),
			esc_attr( $this->opt( 'tone' ) )
		);
		printf(
			'<tr><th scope="row">%s</th><td><textarea name="site_context" rows="3" class="large-text">%s</textarea><p class="description">%s</p></td></tr>',
			esc_html__( 'Site context', 'auto-blog-ia-demo' ),
			esc_textarea( $this->opt( 'site_context' ) ),
			esc_html__( 'Describe your business, niche and audience in 2-3 sentences.', 'auto-blog-ia-demo' )
		);
		printf(
			'<tr><th scope="row">%s</th><td><input type="number" name="words" value="%d" min="300" max="1500" step="50" /> %s</td></tr>',
			esc_html__( 'Approximate length', 'auto-blog-ia-demo' ),
			(int) $this->opt( 'words' ),
			esc_html__( 'words', 'auto-blog-ia-demo' )
		);
		echo '<tr><th scope="row">' . esc_html__( 'Final status', 'auto-blog-ia-demo' ) . '</th><td><select name="post_status">';
		foreach ( array(
			'draft'   => __( 'Draft', 'auto-blog-ia-demo' ),
			'pending' => __( 'Pending review', 'auto-blog-ia-demo' ),
		) as $v => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $status, $v, false ), esc_html( $l ) );
		}
		echo '</select><p class="description">' . esc_html__( 'In the demo nothing is published automatically: everything goes through review.', 'auto-blog-ia-demo' ) . '</p></td></tr>';

		echo '</table>';
		submit_button( __( 'Save settings', 'auto-blog-ia-demo' ) );
		echo '</form>';

		$this->form_open( 'test_ai' );
		submit_button( __( 'Test Gemini connection', 'auto-blog-ia-demo' ), 'secondary' );
		echo '</form>';
	}

	private function tab_queue() {
		$queue = $this->get_queue();
		$this->form_open( 'save_queue' );
		/* translators: 1: Topic | keyword format, 2: bold "first line", 3: max topics */
		$help = sprintf(
			__( 'One topic per line. Format: %1$s (the keyword is optional). The %2$s is processed on each run and removed once generated. Maximum %3$d topics in the demo.', 'auto-blog-ia-demo' ),
			'<code>' . esc_html__( 'Topic | keyword', 'auto-blog-ia-demo' ) . '</code>',
			'<strong>' . esc_html__( 'first line', 'auto-blog-ia-demo' ) . '</strong>',
			self::MAX_QUEUE
		);
		echo '<p>' . wp_kses( $help, $this->allowed_html() ) . '</p>';
		printf(
			'<textarea name="queue" rows="8" class="large-text code" placeholder="%s">%s</textarea>',
			esc_attr( __( 'How to care for a succulent at home | succulent care', 'auto-blog-ia-demo' ) . "\n" . __( 'Best ceramic mugs to give as gifts | ceramic mugs', 'auto-blog-ia-demo' ) ),
			esc_textarea( implode( "\n", $queue ) )
		);
		submit_button( __( 'Save queue', 'auto-blog-ia-demo' ) );
		echo '</form>';
		/* translators: %d: number of topics in the queue */
		echo '<p class="description">' . esc_html( sprintf( __( 'Topics in queue: %d.', 'auto-blog-ia-demo' ), count( $queue ) ) ) . '</p>';
	}

	private function tab_schedule() {
		$mode = (string) get_option( self::SCHED, 'none' );
		$next = wp_next_scheduled( self::HOOK );
		$opts = array(
			'none'    => __( 'No schedule', 'auto-blog-ia-demo' ),
			'once_1h' => __( 'Once, in 1 hour', 'auto-blog-ia-demo' ),
			'hourly'  => __( 'Every hour', 'auto-blog-ia-demo' ),
			'daily'   => __( 'Once a day', 'auto-blog-ia-demo' ),
		);

		echo '<h2>' . esc_html__( 'Run now', 'auto-blog-ia-demo' ) . '</h2>';
		$this->form_open( 'run_now' );
		echo '<p>' . esc_html__( 'Processes one topic from the queue in this same request (it may take up to a minute).', 'auto-blog-ia-demo' ) . '</p>';
		submit_button( __( 'Generate 1 post now', 'auto-blog-ia-demo' ), 'primary', 'submit', false );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Schedule', 'auto-blog-ia-demo' ) . '</h2>';
		$this->form_open( 'save_schedule' );
		echo '<fieldset>';
		foreach ( $opts as $v => $l ) {
			printf(
				'<label style="display:block;margin:4px 0"><input type="radio" name="mode" value="%s"%s /> %s</label>',
				esc_attr( $v ),
				checked( $mode, $v, false ),
				esc_html( $l )
			);
		}
		echo '</fieldset>';
		if ( $next ) {
			/* translators: %s: date and time of the next scheduled run */
			echo '<p class="description">' . esc_html( sprintf( __( 'Next run: %s', 'auto-blog-ia-demo' ), wp_date( 'd/m/Y H:i', $next ) ) ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( 'WP-Cron only fires when someone visits the site. Each run processes a single topic.', 'auto-blog-ia-demo' ) . '</p>';
		submit_button( __( 'Save schedule', 'auto-blog-ia-demo' ) );
		echo '</form>';
	}

	private function tab_log() {
		$log    = get_option( self::LOG, array() );
		$labels = array(
			'info'  => __( 'Info', 'auto-blog-ia-demo' ),
			'ok'    => __( 'OK', 'auto-blog-ia-demo' ),
			'error' => __( 'Error', 'auto-blog-ia-demo' ),
		);
		$this->form_open( 'clear_log' );
		submit_button( __( 'Clear log', 'auto-blog-ia-demo' ), 'secondary', 'submit', false );
		echo '</form>';
		echo '<table class="widefat striped" style="margin-top:12px"><thead><tr>'
			. '<th>' . esc_html__( 'Date', 'auto-blog-ia-demo' ) . '</th>'
			. '<th>' . esc_html__( 'Topic', 'auto-blog-ia-demo' ) . '</th>'
			. '<th>' . esc_html__( 'Status', 'auto-blog-ia-demo' ) . '</th>'
			. '<th>' . esc_html__( 'Message', 'auto-blog-ia-demo' ) . '</th>'
			. '<th>' . esc_html__( 'Post', 'auto-blog-ia-demo' ) . '</th>'
			. '</tr></thead><tbody>';
		if ( ! $log ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No entries yet.', 'auto-blog-ia-demo' ) . '</td></tr>';
		}
		foreach ( $log as $e ) {
			$link = '';
			if ( ! empty( $e['post'] ) && get_edit_post_link( (int) $e['post'] ) ) {
				$link = '<a href="' . esc_url( get_edit_post_link( (int) $e['post'] ) ) . '">' . esc_html__( 'Edit', 'auto-blog-ia-demo' ) . '</a>';
			}
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( wp_date( 'd/m/Y H:i:s', (int) $e['time'] ) ),
				esc_html( $e['topic'] ),
				esc_html( $labels[ $e['status'] ] ?? $e['status'] ),
				esc_html( $e['msg'] ),
				$link // phpcs:ignore WordPress.Security.EscapeOutput -- built with esc_url / esc_html__ above.
			);
		}
		echo '</tbody></table>';
	}

	private function tab_about() {
		$contact = '<a href="https://mintuicion.com" target="_blank" rel="noopener">mintuicion.com</a>';
		echo '<div style="max-width:800px;line-height:1.6">';

		echo '<h2>' . esc_html__( 'What this demo is', 'auto-blog-ia-demo' ) . '</h2>';
		echo '<p>' . wp_kses(
			sprintf(
				/* translators: %s: product name in bold */
				__( 'A reduced version of %s, a WordPress plugin that writes complete posts with AI and leaves them ready in the block editor. This demo keeps the architecture and the admin panel, but with a single provider and usage limits.', 'auto-blog-ia-demo' ),
				'<strong>Auto Blog IA</strong>'
			),
			$this->allowed_html()
		) . '</p>';

		echo '<h2>' . esc_html__( 'What the demo includes', 'auto-blog-ia-demo' ) . '</h2><ul style="list-style:disc;margin-left:20px">';
		foreach ( array(
			__( 'A topic queue with an optional keyword.', 'auto-blog-ia-demo' ),
			__( 'Text generation with Google Gemini, converted to native Gutenberg blocks (headings, paragraphs and lists).', 'auto-blog-ia-demo' ),
			__( 'Manual or scheduled runs with WP-Cron, one topic per run, with a lock against overlapping runs.', 'auto-blog-ia-demo' ),
			__( 'Activity log and error handling with retries.', 'auto-blog-ia-demo' ),
			__( 'API key stored masked, or defined in wp-config.php (ABIAD_GEMINI_KEY).', 'auto-blog-ia-demo' ),
		) as $li ) {
			echo '<li>' . esc_html( $li ) . '</li>';
		}
		echo '</ul>';

		echo '<h2>' . esc_html__( 'What only the full (private) version includes', 'auto-blog-ia-demo' ) . '</h2><ul style="list-style:disc;margin-left:20px">';
		foreach ( array(
			__( 'More text providers: OpenAI, Claude and compatible APIs.', 'auto-blog-ia-demo' ),
			__( 'Featured images with vision-based quality control and AVIF compression.', 'auto-blog-ia-demo' ),
			__( 'Automatic internal links (products, categories, pages).', 'auto-blog-ia-demo' ),
			__( 'Multilingual support with Polylang and WPML.', 'auto-blog-ia-demo' ),
			__( 'SEO (Yoast, Rank Math, SEOPress) and social networks.', 'auto-blog-ia-demo' ),
			__( 'Automatic resume, image regeneration and a built-in usage guide.', 'auto-blog-ia-demo' ),
		) as $li ) {
			echo '<li>' . esc_html( $li ) . '</li>';
		}
		echo '</ul>';

		/* translators: %s: link to the author's website */
		echo '<p>' . wp_kses( sprintf( __( 'Interested in the full version or a commercial license? Write to me at %s.', 'auto-blog-ia-demo' ), $contact ), $this->allowed_html() ) . '</p>';
		echo '</div>';
	}

	/** Tags allowed in the few strings that embed markup. */
	private function allowed_html() {
		return array(
			'a'      => array( 'href' => array(), 'target' => array(), 'rel' => array() ),
			'code'   => array(),
			'strong' => array(),
			'em'     => array(),
		);
	}

	/* ==================================================================
	 * FORM HANDLERS
	 * ================================================================== */

	public function handle_save_settings() {
		$this->guard( 'save_settings' );
		$in = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard().
		$n  = wp_parse_args( get_option( self::OPT, array() ), $this->defaults() );

		if ( isset( $in['gemini_key'] ) && '' !== trim( $in['gemini_key'] ) ) {
			$n['gemini_key'] = sanitize_text_field( $in['gemini_key'] );
		}
		$n['gemini_model'] = sanitize_text_field( $in['gemini_model'] ?? '' ) ?: 'gemini-flash-latest';
		$n['language']     = sanitize_text_field( $in['language'] ?? $n['language'] );
		$n['tone']         = sanitize_text_field( $in['tone'] ?? $n['tone'] );
		$n['site_context'] = sanitize_textarea_field( $in['site_context'] ?? '' );
		$n['words']        = max( 300, min( 1500, (int) ( $in['words'] ?? 800 ) ) );
		$st                = sanitize_key( $in['post_status'] ?? 'draft' );
		$n['post_status']  = in_array( $st, array( 'draft', 'pending' ), true ) ? $st : 'draft';

		update_option( self::OPT, $n, false );
		$this->back( 'settings', true, __( 'Settings saved.', 'auto-blog-ia-demo' ) );
	}

	public function handle_save_queue() {
		$this->guard( 'save_queue' );
		$raw   = isset( $_POST['queue'] ) ? sanitize_textarea_field( wp_unslash( $_POST['queue'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard().
		$lines = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) ) ) );
		$lines = array_map(
			function ( $l ) {
				return mb_substr( $l, 0, 200 );
			},
			$lines
		);
		$cut   = count( $lines ) > self::MAX_QUEUE;
		$lines = array_slice( $lines, 0, self::MAX_QUEUE );
		update_option( self::QUEUE, implode( "\n", $lines ), false );

		/* translators: %d: number of topics saved */
		$msg = sprintf( __( 'Queue saved (%d topics).', 'auto-blog-ia-demo' ), count( $lines ) );
		if ( $cut ) {
			/* translators: %d: maximum number of topics */
			$msg .= ' ' . sprintf( __( 'The demo allows a maximum of %d.', 'auto-blog-ia-demo' ), self::MAX_QUEUE );
		}
		$this->back( 'queue', true, $msg );
	}

	public function handle_save_schedule() {
		$this->guard( 'save_schedule' );
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'none'; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard().
		$this->apply_schedule( $mode );
		$next = wp_next_scheduled( self::HOOK );
		if ( $next ) {
			/* translators: %s: date and time of the next scheduled run */
			$this->back( 'schedule', true, sprintf( __( 'Schedule saved. Next run: %s', 'auto-blog-ia-demo' ), wp_date( 'd/m/Y H:i', $next ) ) );
		}
		$this->back( 'schedule', true, __( 'Schedule disabled.', 'auto-blog-ia-demo' ) );
	}

	public function handle_run_now() {
		$this->guard( 'run_now' );
		list( $ok, $msg ) = $this->run();
		$this->back( 'log', $ok, $msg );
	}

	public function handle_clear_log() {
		$this->guard( 'clear_log' );
		delete_option( self::LOG );
		$this->back( 'log', true, __( 'Log cleared.', 'auto-blog-ia-demo' ) );
	}

	public function handle_test_ai() {
		$this->guard( 'test_ai' );
		if ( ! $this->has_key() ) {
			$this->back( 'settings', false, __( 'The Gemini API key is missing.', 'auto-blog-ia-demo' ) );
		}
		$r = $this->ai_request( 'Reply with exactly the word OK.', 'Connection test.', array( 'json' => false, 'max' => 20 ) );
		if ( is_wp_error( $r ) ) {
			/* translators: %s: error message */
			$this->back( 'settings', false, sprintf( __( 'Error: %s', 'auto-blog-ia-demo' ), $r->get_error_message() ) );
		}
		/* translators: %s: text returned by the model */
		$this->back( 'settings', true, sprintf( __( 'Connection successful. Model response: %s', 'auto-blog-ia-demo' ), mb_substr( trim( $r ), 0, 60 ) ) );
	}

	private function apply_schedule( $mode ) {
		wp_clear_scheduled_hook( self::HOOK );
		$valid = array( 'none', 'once_1h', 'hourly', 'daily' );
		$mode  = in_array( $mode, $valid, true ) ? $mode : 'none';
		update_option( self::SCHED, $mode, false );

		switch ( $mode ) {
			case 'once_1h':
				wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::HOOK );
				break;
			case 'hourly':
			case 'daily':
				wp_schedule_event( time() + 60, $mode, self::HOOK );
				break;
		}
	}

	/* ==================================================================
	 * QUEUE AND LOG
	 * ================================================================== */

	private function get_queue() {
		$raw = (string) get_option( self::QUEUE, '' );
		return array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) ) ) );
	}

	private function pop_queue() {
		$q = $this->get_queue();
		array_shift( $q );
		update_option( self::QUEUE, implode( "\n", $q ), false );
	}

	private function parse_line( $line ) {
		$parts = array_map( 'trim', explode( '|', $line ) );
		return array(
			'topic' => sanitize_text_field( $parts[0] ),
			'kw'    => sanitize_text_field( $parts[1] ?? '' ),
		);
	}

	/** Log messages are stored already translated (in the language active when they happened). */
	private function log( $topic, $status, $msg, $post_id = 0 ) {
		$log = get_option( self::LOG, array() );
		array_unshift(
			$log,
			array(
				'time'   => time(),
				'topic'  => mb_substr( (string) $topic, 0, 120 ),
				'status' => $status,
				'msg'    => mb_substr( (string) $msg, 0, 500 ),
				'post'   => (int) $post_id,
			)
		);
		update_option( self::LOG, array_slice( $log, 0, 30 ), false );
	}

	/* ==================================================================
	 * EXECUTION
	 * ================================================================== */

	public function cron_run() {
		$this->run();
	}

	private function has_key() {
		return '' !== trim( (string) $this->opt( 'gemini_key' ) );
	}

	/** Runs one topic from the queue, with a lock against overlapping runs. */
	public function run() {
		if ( get_transient( self::LOCK ) ) {
			return array( false, __( 'A run is already in progress (the lock expires after 15 minutes).', 'auto-blog-ia-demo' ) );
		}
		set_transient( self::LOCK, 1, 15 * MINUTE_IN_SECONDS );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore Generic.PHP.NoSilencedErrors
		}
		ignore_user_abort( true );
		try {
			$r = $this->process();
		} catch ( \Throwable $e ) {
			/* translators: %s: exception message */
			$r = array( false, sprintf( __( 'Exception: %s', 'auto-blog-ia-demo' ), $e->getMessage() ) );
			$this->log( '—', 'error', $r[1] );
		}
		delete_transient( self::LOCK );
		return $r;
	}

	private function process() {
		if ( (int) get_option( self::COUNT, 0 ) >= self::MAX_POSTS ) {
			/* translators: %d: demo post limit */
			$msg = sprintf( __( 'Demo limit reached (%d posts). The full version has no such limit.', 'auto-blog-ia-demo' ), self::MAX_POSTS );
			$this->log( '—', 'info', $msg );
			return array( false, $msg );
		}
		$queue = $this->get_queue();
		if ( ! $queue ) {
			$msg = __( 'The queue is empty.', 'auto-blog-ia-demo' );
			$this->log( '—', 'info', $msg );
			return array( true, $msg );
		}
		$p     = $this->parse_line( $queue[0] );
		$topic = $p['topic'];
		if ( '' === $topic ) {
			$this->pop_queue();
			return array( false, __( 'Empty queue line discarded.', 'auto-blog-ia-demo' ) );
		}
		if ( ! $this->has_key() ) {
			$msg = __( 'The Gemini API key is not configured. Set it in Settings.', 'auto-blog-ia-demo' );
			$this->log( $topic, 'error', $msg );
			return array( false, $msg );
		}

		/* translators: %s: time of day */
		$this->log( $topic, 'info', sprintf( __( 'Starting generation (%s).', 'auto-blog-ia-demo' ), wp_date( 'H:i:s' ) ) );
		$data = $this->generate_text( $topic, $p['kw'] );
		if ( is_wp_error( $data ) ) {
			/* translators: %s: error message from Gemini */
			$msg = sprintf( __( 'Gemini: %s', 'auto-blog-ia-demo' ), $data->get_error_message() );
			$this->log( $topic, 'error', $msg );
			return array( false, $msg );
		}

		$admins  = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		$author  = get_current_user_id() ?: ( $admins ? (int) $admins[0] : 1 );
		$post_id = wp_insert_post(
			array(
				'post_title'   => sanitize_text_field( $data['title'] ),
				'post_excerpt' => sanitize_textarea_field( $data['excerpt'] ?? '' ),
				'post_content' => $this->blocks_to_html( $data['blocks'] ),
				'post_status'  => $this->opt( 'post_status' ),
				'post_type'    => 'post',
				'post_author'  => $author,
				'tags_input'   => ! empty( $data['tags'] ) && is_array( $data['tags'] ) ? array_map( 'sanitize_text_field', array_slice( $data['tags'], 0, 6 ) ) : array(),
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			/* translators: %s: error message */
			$msg = sprintf( __( 'Could not create the post: %s', 'auto-blog-ia-demo' ), $post_id->get_error_message() );
			$this->log( $topic, 'error', $msg );
			return array( false, $msg );
		}

		update_post_meta( $post_id, '_abiad_generated', 1 );
		update_post_meta( $post_id, '_abiad_topic', $topic );
		update_option( self::COUNT, (int) get_option( self::COUNT, 0 ) + 1, false );
		$this->pop_queue();

		/* translators: %s: post title */
		$msg = sprintf( __( 'Post created: “%s”.', 'auto-blog-ia-demo' ), $data['title'] );
		$this->log( $topic, 'ok', $msg, $post_id );
		return array( true, $msg );
	}

	/* ==================================================================
	 * AI (Google Gemini)
	 * Prompts are sent to the model, not shown to the user: they stay in
	 * English and the output language is set by the "Language" setting.
	 * ================================================================== */

	private function generate_text( $topic, $kw ) {
		$system = 'You are an expert editorial writer. You write clear, useful, well-structured blog articles. '
			. 'Reply ONLY with a valid JSON object that follows the given schema, with no extra text.';

		$user  = 'Write a blog article about: ' . $topic . "\n";
		$user .= '' !== $kw ? 'Main keyword: ' . $kw . "\n" : '';
		$user .= 'Write it in this language: ' . $this->opt( 'language' ) . '. Tone: ' . $this->opt( 'tone' ) . '. Approximate length: ' . (int) $this->opt( 'words' ) . " words.\n";
		$ctx   = trim( (string) $this->opt( 'site_context' ) );
		$user .= '' !== $ctx ? 'Site context: ' . $ctx . "\n" : '';
		$user .= 'Structure: introduction, several sections with headings (level 2 or 3), lists where they add clarity, and a conclusion. '
			. 'You may use <strong> and <em> inside the text. Do not invent data, figures or links.';

		$raw = $this->ai_request( $system, $user, array( 'schema' => $this->schema(), 'max' => 8000 ) );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		$data = $this->parse_json( $raw );
		if ( ! is_array( $data ) || empty( $data['title'] ) || empty( $data['blocks'] ) || ! is_array( $data['blocks'] ) ) {
			return new WP_Error( 'abiad_json', __( 'The AI did not return valid JSON. Retry or try another model.', 'auto-blog-ia-demo' ) );
		}
		return $data;
	}

	private function schema() {
		$str = array( 'type' => 'STRING' );
		return array(
			'type'       => 'OBJECT',
			'properties' => array(
				'title'   => $str,
				'excerpt' => $str,
				'tags'    => array( 'type' => 'ARRAY', 'items' => $str ),
				'blocks'  => array(
					'type'  => 'ARRAY',
					'items' => array(
						'type'       => 'OBJECT',
						'properties' => array(
							'type'    => array( 'type' => 'STRING', 'enum' => array( 'heading', 'paragraph', 'list' ) ),
							'level'   => array( 'type' => 'INTEGER' ),
							'text'    => $str,
							'items'   => array( 'type' => 'ARRAY', 'items' => $str ),
							'ordered' => array( 'type' => 'BOOLEAN' ),
						),
						'required'   => array( 'type' ),
					),
				),
			),
			'required'   => array( 'title', 'blocks' ),
		);
	}

	private function parse_json( $text ) {
		$t = trim( (string) $text );
		$t = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $t );
		$d = json_decode( $t, true );
		if ( is_array( $d ) ) {
			return $d;
		}
		$s = strpos( $t, '{' );
		$e = strrpos( $t, '}' );
		if ( false !== $s && $e > $s ) {
			$d = json_decode( substr( $t, $s, $e - $s + 1 ), true );
			if ( is_array( $d ) ) {
				return $d;
			}
		}
		return null;
	}

	private function http_post_json( $url, $headers, $body, $tries = 2, $timeout = 120 ) {
		$res = null;
		for ( $i = 0; $i < $tries; $i++ ) {
			$res = wp_remote_post(
				$url,
				array(
					'timeout' => $timeout,
					'headers' => $headers,
					'body'    => wp_json_encode( $body ),
				)
			);
			if ( ! is_wp_error( $res ) && ! in_array( wp_remote_retrieve_response_code( $res ), array( 429, 500, 502, 503 ), true ) ) {
				break;
			}
			if ( $i < $tries - 1 ) {
				sleep( 4 * ( $i + 1 ) );
			}
		}
		return $res;
	}

	private function err_msg( $res ) {
		if ( is_wp_error( $res ) ) {
			return $res->get_error_message();
		}
		$code = wp_remote_retrieve_response_code( $res );
		$j    = json_decode( wp_remote_retrieve_body( $res ), true );
		$m    = $j['error']['message'] ?? wp_remote_retrieve_body( $res );
		return 'HTTP ' . $code . ' — ' . mb_substr( (string) $m, 0, 300 );
	}

	/**
	 * Request to Gemini. Returns the response text or WP_Error.
	 * If the model rejects the schema (HTTP 400), it retries without it.
	 */
	private function ai_request( $system, $user, $args = array() ) {
		$a     = wp_parse_args( $args, array( 'schema' => null, 'max' => 8000, 'json' => true ) );
		$model = trim( (string) $this->opt( 'gemini_model' ) ) ?: 'gemini-flash-latest';
		$last  = new WP_Error( 'abiad_ai', __( 'No response from Gemini.', 'auto-blog-ia-demo' ) );

		foreach ( array( true, false ) as $use_schema ) {
			$gen = array( 'maxOutputTokens' => (int) $a['max'] );
			if ( $a['json'] ) {
				$gen['responseMimeType'] = 'application/json';
				if ( $use_schema && $a['schema'] ) {
					$gen['responseSchema'] = $a['schema'];
				}
			}
			$res = $this->http_post_json(
				'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent',
				array( 'Content-Type' => 'application/json', 'x-goog-api-key' => $this->opt( 'gemini_key' ) ),
				array(
					'systemInstruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
					'contents'          => array( array( 'role' => 'user', 'parts' => array( array( 'text' => $user ) ) ) ),
					'generationConfig'  => $gen,
				)
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$code = wp_remote_retrieve_response_code( $res );
			if ( 200 === $code ) {
				$j    = json_decode( wp_remote_retrieve_body( $res ), true );
				$text = $j['candidates'][0]['content']['parts'][0]['text'] ?? '';
				if ( '' === trim( $text ) ) {
					/* translators: %s: finish reason reported by the API */
					return new WP_Error( 'abiad_ai', sprintf( __( 'Empty response (finishReason: %s).', 'auto-blog-ia-demo' ), $j['candidates'][0]['finishReason'] ?? __( 'unknown', 'auto-blog-ia-demo' ) ) );
				}
				return $text;
			}
			$last = new WP_Error( 'abiad_ai', $this->err_msg( $res ) );
			if ( 400 === $code && $use_schema && $a['schema'] ) {
				continue; // Retry without schema.
			}
			return $last;
		}
		return $last;
	}

	/* ==================================================================
	 * GUTENBERG BLOCKS
	 * ================================================================== */

	private function render_inline( $text ) {
		$t = trim( (string) $text );
		return '' === $t ? '' : wp_kses( $t, array( 'strong' => array(), 'em' => array(), 'br' => array() ) );
	}

	private function blocks_to_html( $blocks ) {
		$out = array();
		foreach ( $blocks as $b ) {
			switch ( $b['type'] ?? '' ) {
				case 'heading':
					$t = trim( wp_strip_all_tags( (string) ( $b['text'] ?? '' ) ) );
					if ( '' === $t ) {
						break;
					}
					$lvl   = max( 2, min( 4, (int) ( $b['level'] ?? 2 ) ) );
					$att   = 2 === $lvl ? '' : ' {"level":' . $lvl . '}';
					$out[] = '<!-- wp:heading' . $att . " -->\n<h{$lvl} class=\"wp-block-heading\">" . esc_html( $t ) . "</h{$lvl}>\n<!-- /wp:heading -->";
					break;

				case 'paragraph':
					$t = $this->render_inline( $b['text'] ?? '' );
					if ( '' !== $t ) {
						$out[] = "<!-- wp:paragraph -->\n<p>" . $t . "</p>\n<!-- /wp:paragraph -->";
					}
					break;

				case 'list':
					$items = array();
					foreach ( (array) ( $b['items'] ?? array() ) as $it ) {
						$it = $this->render_inline( $it );
						if ( '' !== $it ) {
							$items[] = $it;
						}
					}
					if ( ! $items ) {
						break;
					}
					$ord  = ! empty( $b['ordered'] );
					$tag  = $ord ? 'ol' : 'ul';
					$att  = $ord ? ' {"ordered":true}' : '';
					$html = "<!-- wp:list{$att} -->\n<{$tag} class=\"wp-block-list\">";
					foreach ( $items as $it ) {
						$html .= "<!-- wp:list-item -->\n<li>" . $it . "</li>\n<!-- /wp:list-item -->";
					}
					$html .= "</{$tag}>\n<!-- /wp:list -->";
					$out[] = $html;
					break;
			}
		}
		return implode( "\n\n", $out );
	}

	/* ==================================================================
	 * ACTIVATION / UNINSTALL
	 * ================================================================== */

	public static function deactivate() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	public static function uninstall() {
		wp_clear_scheduled_hook( self::HOOK );
		foreach ( array( self::OPT, self::QUEUE, self::LOG, self::SCHED, self::COUNT ) as $o ) {
			delete_option( $o );
		}
		delete_transient( self::LOCK );
	}
}

register_deactivation_hook( __FILE__, array( 'ABIAD', 'deactivate' ) );
register_uninstall_hook( __FILE__, array( 'ABIAD', 'uninstall' ) );
ABIAD::instance();
