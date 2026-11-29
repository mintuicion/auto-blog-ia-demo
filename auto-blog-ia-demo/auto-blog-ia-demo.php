<?php
/**
 * Plugin Name: Auto Blog IA (Demo)
 * Plugin URI: https://mintuicion.com
 * Description: Versión de demostración de Auto Blog IA. Genera borradores en bloques nativos de Gutenberg con Google Gemini a partir de una cola de temas, en segundo plano. Limitada a efectos de portafolio.
 * Version: 0.1.0-demo
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Juan Jiménez-Castellanos-Carmona (Mintuicion)
 * Author URI: https://mintuicion.com
 * License: Proprietary - All rights reserved
 * License URI: https://mintuicion.com
 * Text Domain: auto-blog-ia-demo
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
 * Demo reducida: mantiene la arquitectura del plugin completo (cola, programación,
 * bloqueo, registro, panel de administración y generación a bloques) con un único
 * proveedor de IA y límites de demostración.
 */
final class ABIAD {

	const VERSION   = '0.1.0-demo';
	const HOOK      = 'abiad_cron_run';
	const OPT       = 'abiad_settings';
	const QUEUE     = 'abiad_queue';
	const LOG       = 'abiad_log';
	const SCHED     = 'abiad_schedule';
	const LOCK      = 'abiad_lock';
	const COUNT     = 'abiad_count';

	/** Límites de la versión de demostración. */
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
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( self::HOOK, array( $this, 'cron_run' ) );
		foreach ( array( 'save_settings', 'save_queue', 'save_schedule', 'run_now', 'clear_log', 'test_ai' ) as $a ) {
			add_action( 'admin_post_abiad_' . $a, array( $this, 'handle_' . $a ) );
		}
	}

	/* ==================================================================
	 * AJUSTES
	 * ================================================================== */

	public static function defaults() {
		return array(
			'gemini_key'   => '',
			'gemini_model' => 'gemini-flash-latest',
			'language'     => 'español de España',
			'tone'         => 'cercano y profesional',
			'site_context' => '',
			'words'        => 800,
			'post_status'  => 'draft',
		);
	}

	/** Las claves pueden fijarse en wp-config.php; esa definición tiene prioridad. */
	private function opt( $key ) {
		if ( 'gemini_key' === $key && defined( 'ABIAD_GEMINI_KEY' ) && ABIAD_GEMINI_KEY ) {
			return ABIAD_GEMINI_KEY;
		}
		$o = wp_parse_args( get_option( self::OPT, array() ), self::defaults() );
		return isset( $o[ $key ] ) ? $o[ $key ] : '';
	}

	/* ==================================================================
	 * MENÚ Y PÁGINA DE ADMINISTRACIÓN
	 * ================================================================== */

	public function menu() {
		add_menu_page( 'Auto Blog IA (Demo)', 'Auto Blog IA Demo', 'manage_options', 'auto-blog-ia-demo', array( $this, 'page' ), 'dashicons-edit-page', 58 );
	}

	private function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Sin permisos.', 403 );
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
			'settings' => 'Ajustes',
			'queue'    => 'Cola de temas',
			'schedule' => 'Programación',
			'log'      => 'Registro',
			'about'    => 'Acerca de la demo',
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
		echo '<div class="notice notice-info inline"><p><strong>Versión de demostración.</strong> Límites: ' . (int) self::MAX_QUEUE . ' temas en cola y ' . (int) self::MAX_POSTS . ' entradas generadas en total (' . (int) get_option( self::COUNT, 0 ) . ' usadas).</p></div>';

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
		echo '<hr><p style="color:#646970">Auto Blog IA Demo v' . esc_html( self::VERSION ) . ' · Desarrollado por <strong>Juan Jiménez-Castellanos-Carmona</strong> (Mintuicion) · <a href="https://mintuicion.com" target="_blank" rel="noopener">mintuicion.com</a></p>';
		echo '</div>';
	}

	private function tab_settings() {
		$locked = defined( 'ABIAD_GEMINI_KEY' ) && ABIAD_GEMINI_KEY;
		$has    = $locked || '' !== (string) $this->opt( 'gemini_key' );
		$status = (string) $this->opt( 'post_status' );

		$this->form_open( 'save_settings' );
		echo '<table class="form-table" role="presentation">';

		echo '<tr><th scope="row">Clave de API de Gemini</th><td>';
		if ( $locked ) {
			echo '<em>Definida en wp-config.php (ABIAD_GEMINI_KEY)</em>';
		} else {
			printf(
				'<input type="password" name="gemini_key" value="" class="regular-text" autocomplete="new-password" placeholder="%s" />',
				esc_attr( $has ? '•••••••• guardada (deja vacío para conservarla)' : 'Pega aquí tu clave' )
			);
		}
		echo '<p class="description">Consigue una gratis en <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">aistudio.google.com/apikey</a>.</p></td></tr>';

		printf(
			'<tr><th scope="row">Modelo</th><td><input type="text" name="gemini_model" value="%s" class="regular-text" /><p class="description">Por defecto <code>gemini-flash-latest</code>.</p></td></tr>',
			esc_attr( $this->opt( 'gemini_model' ) )
		);
		printf(
			'<tr><th scope="row">Idioma</th><td><input type="text" name="language" value="%s" class="regular-text" /></td></tr>',
			esc_attr( $this->opt( 'language' ) )
		);
		printf(
			'<tr><th scope="row">Tono</th><td><input type="text" name="tone" value="%s" class="regular-text" /></td></tr>',
			esc_attr( $this->opt( 'tone' ) )
		);
		printf(
			'<tr><th scope="row">Contexto del sitio</th><td><textarea name="site_context" rows="3" class="large-text">%s</textarea><p class="description">Describe tu negocio, nicho y público en 2-3 frases.</p></td></tr>',
			esc_textarea( $this->opt( 'site_context' ) )
		);
		printf(
			'<tr><th scope="row">Longitud aproximada</th><td><input type="number" name="words" value="%d" min="300" max="1500" step="50" /> palabras</td></tr>',
			(int) $this->opt( 'words' )
		);
		echo '<tr><th scope="row">Estado final</th><td><select name="post_status">';
		foreach ( array( 'draft' => 'Borrador', 'pending' => 'Pendiente de revisión' ) as $v => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $status, $v, false ), esc_html( $l ) );
		}
		echo '</select><p class="description">En la demo no se publica automáticamente: todo pasa por revisión.</p></td></tr>';

		echo '</table>';
		submit_button( 'Guardar ajustes' );
		echo '</form>';

		$this->form_open( 'test_ai' );
		submit_button( 'Probar conexión con Gemini', 'secondary' );
		echo '</form>';
	}

	private function tab_queue() {
		$queue = $this->get_queue();
		$this->form_open( 'save_queue' );
		echo '<p>Un tema por línea. Formato: <code>Tema | palabra clave</code> (la palabra clave es opcional). Se procesa la <strong>primera línea</strong> en cada ejecución y se elimina al generarse. Máximo ' . (int) self::MAX_QUEUE . ' temas en la demo.</p>';
		printf(
			'<textarea name="queue" rows="8" class="large-text code" placeholder="%s">%s</textarea>',
			esc_attr( "Cómo cuidar una planta suculenta en casa | cuidar suculentas\nMejores tazas de cerámica para regalar | tazas de cerámica" ),
			esc_textarea( implode( "\n", $queue ) )
		);
		submit_button( 'Guardar cola' );
		echo '</form>';
		echo '<p class="description">Temas en cola: ' . (int) count( $queue ) . '.</p>';
	}

	private function tab_schedule() {
		$mode = (string) get_option( self::SCHED, 'none' );
		$next = wp_next_scheduled( self::HOOK );
		$opts = array(
			'none'     => 'Sin programación',
			'once_1h'  => 'Una sola vez, dentro de 1 hora',
			'hourly'   => 'Cada hora',
			'daily'    => 'Una vez al día',
		);

		echo '<h2>Generar ahora</h2>';
		$this->form_open( 'run_now' );
		echo '<p>Procesa un tema de la cola en esta misma petición (puede tardar hasta un minuto).</p>';
		submit_button( 'Generar 1 post ahora', 'primary', 'submit', false );
		echo '</form>';

		echo '<h2>Programación</h2>';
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
			echo '<p class="description">Próxima ejecución: ' . esc_html( wp_date( 'd/m/Y H:i', $next ) ) . '</p>';
		}
		echo '<p class="description">WP-Cron solo se dispara cuando alguien visita la web. Cada ejecución procesa un único tema.</p>';
		submit_button( 'Guardar programación' );
		echo '</form>';
	}

	private function tab_log() {
		$log = get_option( self::LOG, array() );
		$this->form_open( 'clear_log' );
		submit_button( 'Vaciar registro', 'secondary', 'submit', false );
		echo '</form>';
		echo '<table class="widefat striped" style="margin-top:12px"><thead><tr><th>Fecha</th><th>Tema</th><th>Estado</th><th>Mensaje</th><th>Entrada</th></tr></thead><tbody>';
		if ( ! $log ) {
			echo '<tr><td colspan="5">Sin registros todavía.</td></tr>';
		}
		foreach ( $log as $e ) {
			$link = '';
			if ( ! empty( $e['post'] ) && get_edit_post_link( (int) $e['post'] ) ) {
				$link = '<a href="' . esc_url( get_edit_post_link( (int) $e['post'] ) ) . '">Editar</a>';
			}
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( wp_date( 'd/m/Y H:i:s', (int) $e['time'] ) ),
				esc_html( $e['topic'] ),
				esc_html( $e['status'] ),
				esc_html( $e['msg'] ),
				$link // phpcs:ignore WordPress.Security.EscapeOutput -- construido con esc_url arriba.
			);
		}
		echo '</tbody></table>';
	}

	private function tab_about() {
		?>
		<div style="max-width:800px;line-height:1.6">
			<h2>Qué es esta demo</h2>
			<p>Es una versión reducida de <strong>Auto Blog IA</strong>, un plugin de WordPress que escribe entradas completas con IA y las deja listas en el editor de bloques. Esta demo conserva la arquitectura y el panel, pero con un único proveedor y límites de uso.</p>

			<h2>Qué incluye la demo</h2>
			<ul style="list-style:disc;margin-left:20px">
				<li>Cola de temas con palabra clave opcional.</li>
				<li>Generación de texto con Google Gemini y conversión a bloques nativos de Gutenberg (títulos, párrafos y listas).</li>
				<li>Ejecución manual o programada con WP-Cron, un tema por ejecución, con bloqueo contra ejecuciones solapadas.</li>
				<li>Registro de actividad y gestión de errores con reintentos.</li>
				<li>Clave de API guardada enmascarada o definida en <code>wp-config.php</code> (<code>ABIAD_GEMINI_KEY</code>).</li>
			</ul>

			<h2>Qué incluye solo la versión completa (privada)</h2>
			<ul style="list-style:disc;margin-left:20px">
				<li>Más proveedores de texto: OpenAI, Claude y APIs compatibles.</li>
				<li>Generación de imágenes destacadas con control de calidad por visión y compresión AVIF.</li>
				<li>Enlaces internos automáticos (productos, categorías, páginas).</li>
				<li>Multiidioma con Polylang y WPML.</li>
				<li>SEO (Yoast, Rank Math, SEOPress) y redes sociales.</li>
				<li>Reanudación automática, regeneración de imágenes y guía de uso integrada.</li>
			</ul>

			<p>¿Te interesa la versión completa o una licencia comercial? Escríbeme en <a href="https://mintuicion.com" target="_blank" rel="noopener">mintuicion.com</a>.</p>
		</div>
		<?php
	}

	/* ==================================================================
	 * MANEJADORES DE FORMULARIO
	 * ================================================================== */

	public function handle_save_settings() {
		$this->guard( 'save_settings' );
		$in = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- verificado en guard().
		$n  = wp_parse_args( get_option( self::OPT, array() ), self::defaults() );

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
		$this->back( 'settings', true, 'Ajustes guardados.' );
	}

	public function handle_save_queue() {
		$this->guard( 'save_queue' );
		$raw   = isset( $_POST['queue'] ) ? sanitize_textarea_field( wp_unslash( $_POST['queue'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verificado en guard().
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
		$this->back( 'queue', true, 'Cola guardada (' . count( $lines ) . ' temas).' . ( $cut ? ' La demo admite un máximo de ' . self::MAX_QUEUE . '.' : '' ) );
	}

	public function handle_save_schedule() {
		$this->guard( 'save_schedule' );
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'none'; // phpcs:ignore WordPress.Security.NonceVerification -- verificado en guard().
		$this->apply_schedule( $mode );
		$next = wp_next_scheduled( self::HOOK );
		$this->back( 'schedule', true, $next ? 'Programación guardada. Próxima ejecución: ' . wp_date( 'd/m/Y H:i', $next ) : 'Programación desactivada.' );
	}

	public function handle_run_now() {
		$this->guard( 'run_now' );
		list( $ok, $msg ) = $this->run();
		$this->back( 'log', $ok, $msg );
	}

	public function handle_clear_log() {
		$this->guard( 'clear_log' );
		delete_option( self::LOG );
		$this->back( 'log', true, 'Registro vaciado.' );
	}

	public function handle_test_ai() {
		$this->guard( 'test_ai' );
		if ( ! $this->has_key() ) {
			$this->back( 'settings', false, 'Falta la clave de API de Gemini.' );
		}
		$r = $this->ai_request( 'Responde exactamente con la palabra OK.', 'Prueba de conexión.', array( 'json' => false, 'max' => 20 ) );
		if ( is_wp_error( $r ) ) {
			$this->back( 'settings', false, 'Error: ' . $r->get_error_message() );
		}
		$this->back( 'settings', true, 'Conexión correcta. Respuesta del modelo: ' . mb_substr( trim( $r ), 0, 60 ) );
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
	 * COLA Y REGISTRO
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
	 * EJECUCIÓN
	 * ================================================================== */

	public function cron_run() {
		$this->run();
	}

	private function has_key() {
		return '' !== trim( (string) $this->opt( 'gemini_key' ) );
	}

	/** Ejecuta un tema de la cola con bloqueo contra ejecuciones solapadas. */
	public function run() {
		if ( get_transient( self::LOCK ) ) {
			return array( false, 'Ya hay una ejecución en curso (el bloqueo caduca a los 15 minutos).' );
		}
		set_transient( self::LOCK, 1, 15 * MINUTE_IN_SECONDS );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore Generic.PHP.NoSilencedErrors
		}
		ignore_user_abort( true );
		try {
			$r = $this->process();
		} catch ( \Throwable $e ) {
			$r = array( false, 'Excepción: ' . $e->getMessage() );
			$this->log( '—', 'error', $r[1] );
		}
		delete_transient( self::LOCK );
		return $r;
	}

	private function process() {
		if ( (int) get_option( self::COUNT, 0 ) >= self::MAX_POSTS ) {
			$msg = 'Límite de la demo alcanzado (' . self::MAX_POSTS . ' entradas). La versión completa no tiene este límite.';
			$this->log( '—', 'info', $msg );
			return array( false, $msg );
		}
		$queue = $this->get_queue();
		if ( ! $queue ) {
			$this->log( '—', 'info', 'La cola está vacía.' );
			return array( true, 'La cola está vacía.' );
		}
		$p     = $this->parse_line( $queue[0] );
		$topic = $p['topic'];
		if ( '' === $topic ) {
			$this->pop_queue();
			return array( false, 'Línea de cola vacía descartada.' );
		}
		if ( ! $this->has_key() ) {
			$msg = 'Falta configurar la clave de Gemini en Ajustes.';
			$this->log( $topic, 'error', $msg );
			return array( false, $msg );
		}

		$this->log( $topic, 'info', 'Iniciando generación (' . wp_date( 'H:i:s' ) . ').' );
		$data = $this->generate_text( $topic, $p['kw'] );
		if ( is_wp_error( $data ) ) {
			$msg = 'Gemini: ' . $data->get_error_message();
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
			$msg = 'No se pudo crear la entrada: ' . $post_id->get_error_message();
			$this->log( $topic, 'error', $msg );
			return array( false, $msg );
		}

		update_post_meta( $post_id, '_abiad_generated', 1 );
		update_post_meta( $post_id, '_abiad_topic', $topic );
		update_option( self::COUNT, (int) get_option( self::COUNT, 0 ) + 1, false );
		$this->pop_queue();

		$msg = 'Entrada creada: «' . $data['title'] . '».';
		$this->log( $topic, 'ok', $msg, $post_id );
		return array( true, $msg );
	}

	/* ==================================================================
	 * IA (Google Gemini)
	 * ================================================================== */

	private function generate_text( $topic, $kw ) {
		$system = 'Eres un redactor editorial experto. Escribes artículos de blog claros, útiles y bien estructurados. '
			. 'Respondes SOLO con un objeto JSON válido que siga el esquema indicado, sin texto adicional.';

		$user  = 'Escribe un artículo de blog sobre: ' . $topic . "\n";
		$user .= '' !== $kw ? 'Palabra clave principal: ' . $kw . "\n" : '';
		$user .= 'Idioma: ' . $this->opt( 'language' ) . '. Tono: ' . $this->opt( 'tone' ) . '. Longitud aproximada: ' . (int) $this->opt( 'words' ) . " palabras.\n";
		$ctx   = trim( (string) $this->opt( 'site_context' ) );
		$user .= '' !== $ctx ? 'Contexto del sitio: ' . $ctx . "\n" : '';
		$user .= 'Estructura: introducción, varias secciones con encabezados (nivel 2 o 3), listas cuando aporten claridad y una conclusión. '
			. 'Puedes usar <strong> y <em> dentro del texto. No inventes datos, cifras ni enlaces.';

		$raw = $this->ai_request( $system, $user, array( 'schema' => $this->schema(), 'max' => 8000 ) );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		$data = $this->parse_json( $raw );
		if ( ! is_array( $data ) || empty( $data['title'] ) || empty( $data['blocks'] ) || ! is_array( $data['blocks'] ) ) {
			return new WP_Error( 'abiad_json', 'La IA no devolvió un JSON válido. Reintenta o prueba otro modelo.' );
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
	 * Petición a Gemini. Devuelve el texto de la respuesta o WP_Error.
	 * Si el modelo rechaza el esquema (HTTP 400), reintenta sin él.
	 */
	private function ai_request( $system, $user, $args = array() ) {
		$a     = wp_parse_args( $args, array( 'schema' => null, 'max' => 8000, 'json' => true ) );
		$model = trim( (string) $this->opt( 'gemini_model' ) ) ?: 'gemini-flash-latest';
		$last  = new WP_Error( 'abiad_ai', 'Sin respuesta de Gemini.' );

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
					return new WP_Error( 'abiad_ai', 'Respuesta vacía (finishReason: ' . ( $j['candidates'][0]['finishReason'] ?? 'desconocido' ) . ').' );
				}
				return $text;
			}
			$last = new WP_Error( 'abiad_ai', $this->err_msg( $res ) );
			if ( 400 === $code && $use_schema && $a['schema'] ) {
				continue; // Reintenta sin esquema.
			}
			return $last;
		}
		return $last;
	}

	/* ==================================================================
	 * BLOQUES DE GUTENBERG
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
	 * ACTIVACIÓN / DESINSTALACIÓN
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
