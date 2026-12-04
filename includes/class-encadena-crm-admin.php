<?php
/**
 * Panel del CRM: menú, estilos, resumen y ajustes.
 *
 * @package EncadenaCRM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Administración del plugin.
 */
class Encadena_CRM_Admin {

	const PAGINA = 'encadena-crm';

	/**
	 * Engancha el menú y las acciones.
	 */
	public static function arrancar() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'estilos' ) );
		add_action( 'admin_post_encadena_crm_modulos', array( __CLASS__, 'guardar_modulos' ) );
		add_action( 'admin_post_encadena_crm_etapas', array( __CLASS__, 'guardar_etapas' ) );
	}

	/**
	 * Menú propio.
	 */
	public static function menu() {
		add_menu_page(
			'Encadena CRM',
			'Encadena CRM',
			'encadena_crm_ver',
			self::PAGINA,
			array( __CLASS__, 'pantalla_resumen' ),
			'dashicons-chart-line',
			26
		);

		add_submenu_page( self::PAGINA, esc_html__( 'Overview', 'encadena-crm' ), esc_html__( 'Overview', 'encadena-crm' ), 'encadena_crm_ver', self::PAGINA, array( __CLASS__, 'pantalla_resumen' ) );
		add_submenu_page( self::PAGINA, esc_html__( 'Getting started', 'encadena-crm' ), esc_html__( 'Getting started', 'encadena-crm' ), 'encadena_crm_ver', Encadena_CRM_Inicio::PAGINA, array( 'Encadena_CRM_Inicio', 'pantalla' ) );

		if ( Encadena_CRM_Modulos::activo( 'contactos' ) ) {
			add_submenu_page( self::PAGINA, esc_html__( 'Contacts', 'encadena-crm' ), esc_html__( 'Contacts', 'encadena-crm' ), 'encadena_crm_ver', 'encadena-crm-contactos', array( 'Encadena_CRM_Contactos', 'pantalla' ) );
		}
		if ( Encadena_CRM_Modulos::activo( 'embudo' ) ) {
			add_submenu_page( self::PAGINA, esc_html__( 'Pipeline', 'encadena-crm' ), esc_html__( 'Pipeline', 'encadena-crm' ), 'encadena_crm_ver', 'encadena-crm-embudo', array( 'Encadena_CRM_Embudo', 'pantalla' ) );
		}
		if ( Encadena_CRM_Modulos::activo( 'tareas' ) ) {
			add_submenu_page( self::PAGINA, esc_html__( 'Tasks', 'encadena-crm' ), esc_html__( 'Tasks', 'encadena-crm' ), 'encadena_crm_ver', 'encadena-crm-tareas', array( 'Encadena_CRM_Tareas', 'pantalla' ) );
		}
		if ( Encadena_CRM_Modulos::activo( 'presupuestos' ) ) {
			add_submenu_page( self::PAGINA, esc_html__( 'Quotes', 'encadena-crm' ), esc_html__( 'Quotes', 'encadena-crm' ), 'encadena_crm_ver', 'encadena-crm-presupuestos', array( 'Encadena_CRM_Presupuestos', 'pantalla' ) );
		}

		add_submenu_page( self::PAGINA, esc_html__( 'Trash', 'encadena-crm' ), esc_html__( 'Trash', 'encadena-crm' ), 'encadena_crm_editar', 'encadena-crm-papelera', array( 'Encadena_CRM_Papelera', 'pantalla' ) );

		add_submenu_page( self::PAGINA, esc_html__( 'Settings', 'encadena-crm' ), esc_html__( 'Settings', 'encadena-crm' ), 'encadena_crm_administrar', 'encadena-crm-ajustes', array( __CLASS__, 'pantalla_ajustes' ) );
	}

	/**
	 * CSS y JS solo en nuestras pantallas.
	 *
	 * @param string $hook Hook de la pantalla.
	 */
	public static function estilos( $hook ) {
		if ( false === strpos( (string) $hook, 'encadena-crm' ) && false === strpos( (string) $hook, 'toplevel_page_encadena-crm' ) ) {
			return;
		}

		wp_enqueue_style( 'encadena-crm-admin', ENCADENA_CRM_URL . 'assets/css/admin.css', array(), ENCADENA_CRM_VERSION );

		if ( Encadena_CRM_Modulos::activo( 'embudo' ) ) {
			wp_enqueue_script( 'encadena-crm-embudo', ENCADENA_CRM_URL . 'assets/js/embudo.js', array(), ENCADENA_CRM_VERSION, true );
			wp_localize_script(
				'encadena-crm-embudo',
				'EncadenaCRM',
				array(
					'raiz'  => esc_url_raw( rest_url( 'encadena-crm/v1/' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
				)
			);
		}

		if ( Encadena_CRM_Modulos::activo( 'presupuestos' ) ) {
			wp_enqueue_script( 'encadena-crm-presupuestos', ENCADENA_CRM_URL . 'assets/js/presupuestos.js', array(), ENCADENA_CRM_VERSION, true );
		}
	}

	/* ── Utilidades de pantalla ─────────────────────────────────────────── */

	/**
	 * URL de una pantalla del CRM.
	 *
	 * @param string $pagina Slug.
	 * @param array  $args   Parámetros extra.
	 * @return string
	 */
	public static function url( $pagina = self::PAGINA, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $pagina ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Cabecera de marca.
	 *
	 * @param string $titulo    Título de la pantalla.
	 * @param string $subtitulo Entradilla.
	 */
	public static function cabecera( $titulo, $subtitulo = '' ) {
		?>
		<div class="ecrm-brand">
			<span class="ecrm-logo" aria-hidden="true">◧</span>
			<span class="ecrm-brand-txt">
				<span class="ecrm-marca">Encadena</span>
				<span class="ecrm-sep">·</span>
				<span class="ecrm-prod">CRM</span>
				<span class="ecrm-ver">v<?php echo esc_html( ENCADENA_CRM_VERSION ); ?></span>
			</span>
		</div>
		<div class="ecrm-hero">
			<div class="ecrm-hero-txt">
				<h1><?php echo esc_html( $titulo ); ?></h1>
				<?php if ( '' !== $subtitulo ) : ?>
					<p><?php echo esc_html( $subtitulo ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Aviso de resultado de una acción.
	 */
	public static function aviso() {
		$codigo = isset( $_GET['ecrm_aviso'] ) ? sanitize_key( wp_unslash( $_GET['ecrm_aviso'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo pinta un mensaje.
		$mapa   = array(
			'guardado'  => array( 'ok', esc_html__( 'Saved.', 'encadena-crm' ) ),
			'bien'      => array( 'ok', esc_html__( 'Done.', 'encadena-crm' ) ),
			'error'     => array( 'error', esc_html__( 'Could not save: required fields are missing.', 'encadena-crm' ) ),
			'permiso'   => array( 'error', esc_html__( 'You do not have permission to do that.', 'encadena-crm' ) ),
			'borrado'   => array( 'ok', esc_html__( 'Deleted.', 'encadena-crm' ) ),
			'importado' => array( 'ok', esc_html__( 'Import complete.', 'encadena-crm' ) ),
		);
		if ( ! isset( $mapa[ $codigo ] ) ) {
			return;
		}
		printf(
			'<div class="ecrm-notice ecrm-notice--%s">%s</div>',
			esc_attr( $mapa[ $codigo ][0] ),
			esc_html( $mapa[ $codigo ][1] )
		);
	}

	/**
	 * Pastilla de estado.
	 *
	 * @param string $texto Texto.
	 * @param string $tipo  ok|gris|aviso|error.
	 */
	public static function pastilla( $texto, $tipo = 'gris' ) {
		printf( '<span class="ecrm-pill ecrm-pill--%s">%s</span>', esc_attr( $tipo ), esc_html( $texto ) );
	}

	/**
	 * Fecha en formato español.
	 *
	 * @param string $mysql Fecha MySQL.
	 * @return string
	 */
	public static function fecha( $mysql ) {
		if ( empty( $mysql ) ) {
			return '—';
		}
		$ts = strtotime( $mysql );
		return $ts ? date_i18n( 'd/m/Y', $ts ) : '—';
	}

	/* ── Resumen ────────────────────────────────────────────────────────── */

	/**
	 * Pantalla de resumen.
	 */
	public static function pantalla_resumen() {
		if ( ! current_user_can( 'encadena_crm_ver' ) ) {
			wp_die( esc_html__( 'You do not have permission to view the CRM.', 'encadena-crm' ) );
		}

		$cifras = Encadena_CRM_BD::resumen();
		$tareas = Encadena_CRM_Modulos::activo( 'tareas' ) ? Encadena_CRM_BD::tareas_pendientes( 6 ) : array();
		$eventos = Encadena_CRM_BD::eventos_recientes( 8 );

		echo '<div class="wrap ecrm-app">';
		self::cabecera( esc_html__( 'Overview', 'encadena-crm' ), esc_html__( 'What is happening right now: contacts, pipeline and what needs doing.', 'encadena-crm' ) );
		self::aviso();
		?>

		<div class="ecrm-kpis">
			<div class="ecrm-kpi">
				<span class="ecrm-kpi-num"><?php echo esc_html( number_format_i18n( $cifras['contactos'] ) ); ?></span>
				<span class="ecrm-kpi-lab"><?php esc_html_e( 'Contacts', 'encadena-crm' ); ?></span>
			</div>
			<div class="ecrm-kpi">
				<span class="ecrm-kpi-num"><?php echo esc_html( number_format_i18n( $cifras['abiertas'] ) ); ?></span>
				<span class="ecrm-kpi-lab"><?php esc_html_e( 'Open opportunities', 'encadena-crm' ); ?></span>
				<span class="ecrm-kpi-sub"><?php echo esc_html( Encadena_CRM_BD::dinero( $cifras['valor_embudo'] ) ); ?> <?php esc_html_e( 'in play', 'encadena-crm' ); ?></span>
			</div>
			<div class="ecrm-kpi">
				<span class="ecrm-kpi-num"><?php echo esc_html( Encadena_CRM_BD::dinero( $cifras['ganado_mes'] ) ); ?></span>
				<span class="ecrm-kpi-lab"><?php esc_html_e( 'Won this month', 'encadena-crm' ); ?></span>
			</div>
			<div class="ecrm-kpi">
				<span class="ecrm-kpi-num"><?php echo esc_html( (string) (int) $cifras['tasa_cierre'] ); ?> %</span>
				<span class="ecrm-kpi-lab"><?php esc_html_e( 'Win rate', 'encadena-crm' ); ?></span>
				<span class="ecrm-kpi-sub"><?php echo esc_html( number_format_i18n( $cifras['cerradas'] ) ); ?> <?php esc_html_e( 'closed', 'encadena-crm' ); ?></span>
			</div>
		</div>

		<?php Encadena_CRM_Inicio::banner(); ?>

		<div class="ecrm-grid-2">
			<div class="ecrm-card">
				<div class="ecrm-card-head">
					<h2><?php esc_html_e( 'What needs doing', 'encadena-crm' ); ?></h2>
					<a class="ecrm-link" href="<?php echo esc_url( self::url( 'encadena-crm-tareas' ) ); ?>"><?php esc_html_e( 'See all', 'encadena-crm' ); ?></a>
				</div>
				<?php if ( empty( $tareas ) ) : ?>
					<p class="ecrm-vacio"><?php esc_html_e( 'Nothing pending. Good sign.', 'encadena-crm' ); ?></p>
				<?php else : ?>
					<ul class="ecrm-lista">
						<?php foreach ( $tareas as $tarea ) : ?>
							<?php
							$vence   = $tarea->vence_en ? strtotime( $tarea->vence_en ) : 0;
							$atrasada = $vence && $vence < strtotime( current_time( 'Y-m-d' ) );
							?>
							<li class="ecrm-tarea<?php echo $atrasada ? ' ecrm-tarea--atrasada' : ''; ?>">
								<span class="ecrm-tarea-txt">
									<strong><?php echo esc_html( $tarea->asunto ); ?></strong>
									<small>
										<?php echo esc_html( $tarea->contacto ? $tarea->contacto : esc_html__( 'No contact', 'encadena-crm' ) ); ?>
										<?php if ( $vence ) : ?>
											· <?php echo esc_html( self::fecha( $tarea->vence_en ) ); ?>
										<?php endif; ?>
									</small>
								</span>
								<?php if ( Encadena_CRM_Modulos::activo( 'tareas' ) ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="encadena_crm_tarea_hecha">
										<input type="hidden" name="id" value="<?php echo esc_attr( $tarea->id ); ?>">
										<?php wp_nonce_field( 'encadena_crm_tarea_hecha_' . (int) $tarea->id ); ?>
										<button class="ecrm-btn ecrm-btn--mini" type="submit"><?php esc_html_e( 'Done', 'encadena-crm' ); ?></button>
									</form>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>

			<div class="ecrm-card">
				<div class="ecrm-card-head">
					<h2><?php esc_html_e( 'Latest activity', 'encadena-crm' ); ?></h2>
				</div>
				<?php if ( empty( $eventos ) ) : ?>
					<p class="ecrm-vacio"><?php esc_html_e( 'No activity yet.', 'encadena-crm' ); ?></p>
				<?php else : ?>
					<ul class="ecrm-timeline">
						<?php foreach ( $eventos as $evento ) : ?>
							<li>
								<span class="ecrm-dot"></span>
								<span><?php echo esc_html( $evento->resumen ); ?></span>
								<small><?php echo esc_html( self::fecha( $evento->created_at ) ); ?></small>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</div>
		<?php
		echo '</div>';
	}

	/* ── Ajustes ────────────────────────────────────────────────────────── */

	/**
	 * Pantalla de ajustes: etapas y módulos.
	 */
	public static function pantalla_ajustes() {
		if ( ! current_user_can( 'encadena_crm_administrar' ) ) {
			wp_die( esc_html__( 'You do not have permission to change the settings.', 'encadena-crm' ) );
		}

		$etapas   = Encadena_CRM_BD::etapas();
		$registro = Encadena_CRM_Modulos::registro();
		$estados  = Encadena_CRM_Modulos::estados();

		echo '<div class="wrap ecrm-app">';
		self::cabecera( esc_html__( 'Settings', 'encadena-crm' ), esc_html__( 'Pipeline stages and which modules are on.', 'encadena-crm' ) );
		self::aviso();
		?>

		<form class="ecrm-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="encadena_crm_etapas">
			<?php wp_nonce_field( 'encadena_crm_etapas' ); ?>
			<div class="ecrm-card">
				<div class="ecrm-card-head">
					<h2><?php esc_html_e( 'Pipeline stages', 'encadena-crm' ); ?></h2>
					<p><?php esc_html_e( 'Order drives the board. Probability is used to calculate the weighted value.', 'encadena-crm' ); ?></p>
				</div>
				<table class="ecrm-tabla">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Name', 'encadena-crm' ); ?></th>
							<th class="ecrm-col-num"><?php esc_html_e( 'Order', 'encadena-crm' ); ?></th>
							<th class="ecrm-col-num"><?php esc_html_e( 'Prob. %', 'encadena-crm' ); ?></th>
							<th class="ecrm-col-color"><?php esc_html_e( 'Color', 'encadena-crm' ); ?></th>
							<th><?php esc_html_e( 'Type', 'encadena-crm' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $etapas as $etapa ) : ?>
						<tr>
							<td>
								<input type="hidden" name="etapa_id[]" value="<?php echo esc_attr( $etapa->id ); ?>">
								<input class="ecrm-input" type="text" name="etapa_nombre[<?php echo esc_attr( $etapa->id ); ?>]" value="<?php echo esc_attr( $etapa->nombre ); ?>" required>
							</td>
							<td class="ecrm-col-num"><input class="ecrm-input ecrm-input--num" type="number" name="etapa_orden[<?php echo esc_attr( $etapa->id ); ?>]" value="<?php echo esc_attr( $etapa->orden ); ?>" step="10"></td>
							<td class="ecrm-col-num"><input class="ecrm-input ecrm-input--num" type="number" name="etapa_prob[<?php echo esc_attr( $etapa->id ); ?>]" value="<?php echo esc_attr( $etapa->probabilidad ); ?>" min="0" max="100"></td>
							<td class="ecrm-col-color"><input class="ecrm-color" type="color" name="etapa_color[<?php echo esc_attr( $etapa->id ); ?>]" value="<?php echo esc_attr( $etapa->color ); ?>"></td>
							<td>
								<select class="ecrm-select" name="etapa_tipo[<?php echo esc_attr( $etapa->id ); ?>]">
									<option value="abierta" <?php selected( $etapa->tipo, 'abierta' ); ?>><?php esc_html_e( 'Open', 'encadena-crm' ); ?></option>
									<option value="ganada" <?php selected( $etapa->tipo, 'ganada' ); ?>><?php esc_html_e( 'Won', 'encadena-crm' ); ?></option>
									<option value="perdida" <?php selected( $etapa->tipo, 'perdida' ); ?>><?php esc_html_e( 'Lost', 'encadena-crm' ); ?></option>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<div class="ecrm-card-foot">
					<button class="ecrm-btn" type="submit"><?php esc_html_e( 'Save stages', 'encadena-crm' ); ?></button>
				</div>
			</div>
		</form>

		<form class="ecrm-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="encadena_crm_modulos">
			<?php wp_nonce_field( 'encadena_crm_modulos' ); ?>
			<div class="ecrm-card">
				<div class="ecrm-card-head">
					<h2><?php esc_html_e( 'Modules', 'encadena-crm' ); ?></h2>
					<p><?php esc_html_e( 'A module that is off does not load a single line of code: it uses no memory and cannot fail.', 'encadena-crm' ); ?></p>
				</div>
				<ul class="ecrm-modulos">
					<?php foreach ( $registro as $id => $modulo ) : ?>
						<?php $disponible = Encadena_CRM_Modulos::disponible( $modulo ); ?>
						<li class="ecrm-modulo<?php echo $disponible ? '' : ' ecrm-modulo--pronto'; ?>">
							<label>
								<input type="checkbox" name="modulos[<?php echo esc_attr( $id ); ?>]" value="1" <?php checked( ! empty( $estados[ $id ] ) ); ?> <?php disabled( ! $disponible ); ?>>
								<span class="ecrm-modulo-txt">
									<strong><?php echo esc_html( $modulo['nombre'] ); ?></strong>
									<small><?php echo esc_html( $modulo['descripcion'] ); ?></small>
								</span>
								<?php
								if ( $disponible ) {
									echo ! empty( $estados[ $id ] ) ? '<span class="ecrm-pill ecrm-pill--ok">' . esc_html__( 'On', 'encadena-crm' ) . '</span>' : '<span class="ecrm-pill ecrm-pill--gris">' . esc_html__( 'Off', 'encadena-crm' ) . '</span>';
								} else {
									echo '<span class="ecrm-pill ecrm-pill--aviso">' . esc_html__( 'In progress', 'encadena-crm' ) . '</span>';
								}
								?>
							</label>
						</li>
					<?php endforeach; ?>
				</ul>
				<div class="ecrm-card-foot">
					<button class="ecrm-btn" type="submit"><?php esc_html_e( 'Save modules', 'encadena-crm' ); ?></button>
				</div>
			</div>
		</form>

		<div class="ecrm-card ecrm-card--info">
			<h2><?php esc_html_e( 'Where the data lives', 'encadena-crm' ); ?></h2>
			<p><?php esc_html_e( 'Everything lives in your WordPress database, in its own tables with the prefix', 'encadena-crm' ); ?> <code><?php echo esc_html( $GLOBALS['wpdb']->prefix ); ?>ecrm_</code>. <?php esc_html_e( 'Nothing leaves this server.', 'encadena-crm' ); ?></p>
			<p class="ecrm-suave"><?php esc_html_e( 'Plugin version', 'encadena-crm' ); ?> <?php echo esc_html( ENCADENA_CRM_VERSION ); ?> · <?php esc_html_e( 'schema', 'encadena-crm' ); ?> <?php echo esc_html( get_option( 'encadena_crm_esquema', '—' ) ); ?></p>
		</div>
		<?php
		echo '</div>';
	}

	/**
	 * Guarda las etapas editadas.
	 */
	public static function guardar_etapas() {
		check_admin_referer( 'encadena_crm_etapas' );
		if ( ! current_user_can( 'encadena_crm_administrar' ) ) {
			wp_safe_redirect( self::url( self::PAGINA, array( 'ecrm_aviso' => 'permiso' ) ) );
			exit;
		}

		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'etapas' );
		$ids   = isset( $_POST['etapa_id'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['etapa_id'] ) ) : array();
		$tipos = array( 'abierta', 'ganada', 'perdida' );

		foreach ( $ids as $id ) {
			if ( $id < 1 ) {
				continue;
			}
			$nombre = isset( $_POST['etapa_nombre'][ $id ] ) ? sanitize_text_field( wp_unslash( $_POST['etapa_nombre'][ $id ] ) ) : '';
			if ( '' === $nombre ) {
				continue;
			}
			$tipo  = isset( $_POST['etapa_tipo'][ $id ] ) ? sanitize_key( wp_unslash( $_POST['etapa_tipo'][ $id ] ) ) : 'abierta';
			$color = isset( $_POST['etapa_color'][ $id ] ) ? sanitize_hex_color( wp_unslash( $_POST['etapa_color'][ $id ] ) ) : '#101b2d';

			$wpdb->update(
				$tabla,
				array(
					'nombre'       => $nombre,
					'orden'        => isset( $_POST['etapa_orden'][ $id ] ) ? (int) $_POST['etapa_orden'][ $id ] : 0,
					'probabilidad' => isset( $_POST['etapa_prob'][ $id ] ) ? max( 0, min( 100, (int) $_POST['etapa_prob'][ $id ] ) ) : 20,
					'color'        => $color ? $color : '#101b2d',
					'tipo'         => in_array( $tipo, $tipos, true ) ? $tipo : 'abierta',
				),
				array( 'id' => $id ),
				array( '%s', '%d', '%d', '%s', '%s' ),
				array( '%d' )
			);
		}

		wp_safe_redirect( self::url( 'encadena-crm-ajustes', array( 'ecrm_aviso' => 'guardado' ) ) );
		exit;
	}

	/**
	 * Guarda el estado de los módulos.
	 */
	public static function guardar_modulos() {
		check_admin_referer( 'encadena_crm_modulos' );
		if ( ! current_user_can( 'encadena_crm_administrar' ) ) {
			wp_safe_redirect( self::url( 'encadena-crm-ajustes', array( 'ecrm_aviso' => 'permiso' ) ) );
			exit;
		}

		$recibidos = array();
		if ( isset( $_POST['modulos'] ) && is_array( $_POST['modulos'] ) ) {
			foreach ( array_keys( wp_unslash( $_POST['modulos'] ) ) as $clave ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- solo se leen las claves.
				$recibidos[ sanitize_key( $clave ) ] = true;
			}
		}

		Encadena_CRM_Modulos::guardar( $recibidos );
		Encadena_CRM_BD::evento( 'ajustes', 0, 'modulos', esc_html__( 'CRM modules updated.', 'encadena-crm' ) );

		wp_safe_redirect( self::url( 'encadena-crm-ajustes', array( 'ecrm_aviso' => 'guardado' ) ) );
		exit;
	}
}
