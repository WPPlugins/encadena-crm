<?php
/**
 * Módulo Tareas: lo que hay que hacer y cuándo.
 *
 * @package EncadenaCRM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pantalla y guardado de tareas.
 */
class Encadena_CRM_Tareas {

	/**
	 * Engancha las acciones.
	 */
	public static function arrancar() {
		add_action( 'admin_post_encadena_crm_tarea', array( __CLASS__, 'guardar' ) );
		add_action( 'admin_post_encadena_crm_tarea_hecha', array( __CLASS__, 'marcar_hecha' ) );
	}

	/**
	 * Pantalla de tareas.
	 */
	public static function pantalla() {
		if ( ! current_user_can( 'encadena_crm_ver' ) ) {
			wp_die( esc_html__( 'You do not have permission to view tasks.', 'encadena-crm' ) );
		}

		global $wpdb;
		$tabla    = Encadena_CRM_BD::tabla( 'actividades' );
		$contactos = Encadena_CRM_BD::tabla( 'contactos' );

		$pendientes = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.*, CONCAT_WS(' ', c.nombre, c.apellidos) AS contacto
				FROM %i a LEFT JOIN %i c ON c.id = a.contacto_id
				WHERE a.hecha = 0
				ORDER BY (a.vence_en IS NULL OR a.vence_en = ''), a.vence_en ASC, a.id DESC",
				$tabla,
				$contactos
			)
		);

		$hechas = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.*, CONCAT_WS(' ', c.nombre, c.apellidos) AS contacto
				FROM %i a LEFT JOIN %i c ON c.id = a.contacto_id
				WHERE a.hecha = 1
				ORDER BY a.hecha_en DESC, a.id DESC LIMIT 20",
				$tabla,
				$contactos
			)
		);

		echo '<div class="wrap ecrm-app">';
		Encadena_CRM_Admin::cabecera( esc_html__( 'Tasks', 'encadena-crm' ), esc_html__( 'What needs doing, with a date. Overdue items are marked in red.', 'encadena-crm' ) );
		Encadena_CRM_Admin::aviso();
		?>

		<form class="ecrm-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="encadena_crm_tarea">
			<?php wp_nonce_field( 'encadena_crm_tarea' ); ?>
			<div class="ecrm-card">
				<div class="ecrm-card-head"><h2><?php esc_html_e( 'New task', 'encadena-crm' ); ?></h2></div>
				<div class="ecrm-campos">
					<label class="ecrm-campo ecrm-campo--ancho">
						<span><?php esc_html_e( 'What needs doing *', 'encadena-crm' ); ?></span>
						<input class="ecrm-input" type="text" name="asunto" required placeholder="<?php echo esc_attr__( 'Call to close the quote', 'encadena-crm' ); ?>">
					</label>
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'Contact', 'encadena-crm' ); ?></span>
						<?php Encadena_CRM_Contactos::selector( 'contacto_id' ); ?>
					</label>
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'When', 'encadena-crm' ); ?></span>
						<input class="ecrm-input" type="datetime-local" name="vence_en">
					</label>
				</div>
				<label class="ecrm-campo ecrm-campo--ancho">
					<span><?php esc_html_e( 'Details', 'encadena-crm' ); ?></span>
					<textarea class="ecrm-input" name="detalle" rows="2"></textarea>
				</label>
				<div class="ecrm-card-foot">
					<button class="ecrm-btn" type="submit"><?php esc_html_e( 'Add task', 'encadena-crm' ); ?></button>
				</div>
			</div>
		</form>

		<div class="ecrm-card">
			<div class="ecrm-card-head">
				<h2><?php esc_html_e( 'Pending', 'encadena-crm' ); ?></h2>
				<span class="ecrm-pill ecrm-pill--gris"><?php echo esc_html( number_format_i18n( count( $pendientes ) ) ); ?></span>
			</div>
			<?php if ( empty( $pendientes ) ) : ?>
				<p class="ecrm-vacio"><?php esc_html_e( 'Nothing pending.', 'encadena-crm' ); ?></p>
			<?php else : ?>
				<ul class="ecrm-lista ecrm-lista--tareas">
					<?php foreach ( $pendientes as $tarea ) : ?>
						<?php
						$vence    = $tarea->vence_en ? strtotime( $tarea->vence_en ) : 0;
						$atrasada = $vence && $vence < current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- comparación local.
						?>
						<li class="ecrm-tarea<?php echo $atrasada ? ' ecrm-tarea--atrasada' : ''; ?>">
							<span class="ecrm-tarea-txt">
								<strong><?php echo esc_html( $tarea->asunto ); ?></strong>
								<small>
									<?php echo esc_html( $tarea->contacto ? $tarea->contacto : esc_html__( 'No contact', 'encadena-crm' ) ); ?>
									<?php if ( $vence ) : ?>
										· <?php echo esc_html( date_i18n( 'd/m/Y H:i', $vence ) ); ?>
										<?php if ( $atrasada ) : ?>
											· <?php esc_html_e( 'overdue', 'encadena-crm' ); ?>
										<?php endif; ?>
									<?php endif; ?>
								</small>
							</span>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="encadena_crm_tarea_hecha">
								<input type="hidden" name="id" value="<?php echo esc_attr( $tarea->id ); ?>">
								<?php wp_nonce_field( 'encadena_crm_tarea_hecha_' . (int) $tarea->id ); ?>
								<button class="ecrm-btn ecrm-btn--mini" type="submit"><?php esc_html_e( 'Done', 'encadena-crm' ); ?></button>
							</form>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>

		<div class="ecrm-card">
			<div class="ecrm-card-head"><h2><?php esc_html_e( 'Done', 'encadena-crm' ); ?></h2></div>
			<?php if ( empty( $hechas ) ) : ?>
				<p class="ecrm-vacio"><?php esc_html_e( 'No closed tasks yet.', 'encadena-crm' ); ?></p>
			<?php else : ?>
				<ul class="ecrm-lista">
					<?php foreach ( $hechas as $tarea ) : ?>
						<li class="ecrm-tarea ecrm-tarea--hecha">
							<span class="ecrm-tarea-txt">
								<strong><?php echo esc_html( $tarea->asunto ); ?></strong>
								<small><?php echo esc_html( $tarea->contacto ? $tarea->contacto : esc_html__( 'No contact', 'encadena-crm' ) ); ?> · <?php echo esc_html( Encadena_CRM_Admin::fecha( $tarea->hecha_en ) ); ?></small>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
		echo '</div>';
	}

	/**
	 * Crea una tarea.
	 */
	public static function guardar() {
		check_admin_referer( 'encadena_crm_tarea' );

		if ( ! current_user_can( 'encadena_crm_editar' ) ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-tareas', array( 'ecrm_aviso' => 'permiso' ) ) );
			exit;
		}

		$asunto = isset( $_POST['asunto'] ) ? sanitize_text_field( wp_unslash( $_POST['asunto'] ) ) : '';
		if ( '' === $asunto ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-tareas', array( 'ecrm_aviso' => 'error' ) ) );
			exit;
		}

		global $wpdb;
		$vence = isset( $_POST['vence_en'] ) ? sanitize_text_field( wp_unslash( $_POST['vence_en'] ) ) : '';
		if ( '' !== $vence ) {
			$vence = str_replace( 'T', ' ', $vence );
			if ( strlen( $vence ) === 16 ) {
				$vence .= ':00';
			}
		}

		$contacto = isset( $_POST['contacto_id'] ) ? absint( $_POST['contacto_id'] ) : 0;
		$wpdb->insert(
			Encadena_CRM_BD::tabla( 'actividades' ),
			array(
				'tipo'        => 'tarea',
				'asunto'      => $asunto,
				'detalle'     => isset( $_POST['detalle'] ) ? sanitize_textarea_field( wp_unslash( $_POST['detalle'] ) ) : '',
				'contacto_id' => $contacto,
				'vence_en'    => $vence,
				'user_id'     => get_current_user_id(),
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%d', '%s' )
		);

		Encadena_CRM_BD::evento( 'contacto', $contacto, 'tarea', /* translators: %s: task subject. */ sprintf( __( 'Task added: %s', 'encadena-crm' ), $asunto ) );
		if ( $contacto > 0 ) {
			$wpdb->update( Encadena_CRM_BD::tabla( 'contactos' ), array( 'last_activity_at' => current_time( 'mysql' ) ), array( 'id' => $contacto ), array( '%s' ), array( '%d' ) );
		}

		wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-tareas', array( 'ecrm_aviso' => 'guardado' ) ) );
		exit;
	}

	/**
	 * Marca una tarea como hecha.
	 */
	public static function marcar_hecha() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( 'encadena_crm_tarea_hecha_' . $id );

		if ( ! current_user_can( 'encadena_crm_editar' ) ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-tareas', array( 'ecrm_aviso' => 'permiso' ) ) );
			exit;
		}

		global $wpdb;
		$ahora = current_time( 'mysql' );
		$wpdb->update(
			Encadena_CRM_BD::tabla( 'actividades' ),
			array(
				'hecha'    => 1,
				'hecha_en' => $ahora,
			),
			array( 'id' => $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);

		Encadena_CRM_BD::evento( 'tarea', $id, 'hecho', 'Tarea completada.' );

		$volver = wp_get_referer();
		wp_safe_redirect( $volver ? $volver : Encadena_CRM_Admin::url( 'encadena-crm-tareas' ) );
		exit;
	}
}
