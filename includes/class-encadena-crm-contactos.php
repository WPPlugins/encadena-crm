<?php
/**
 * Módulo Contactos: listado, ficha e historial.
 *
 * @package EncadenaCRM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pantallas y guardado de contactos.
 */
class Encadena_CRM_Contactos {

	/**
	 * Engancha las acciones.
	 */
	public static function arrancar() {
		add_action( 'admin_post_encadena_crm_contacto', array( __CLASS__, 'guardar' ) );
		add_action( 'admin_post_encadena_crm_contacto_borrar', array( __CLASS__, 'borrar' ) );
	}

	/**
	 * Pantalla: listado o ficha.
	 */
	public static function pantalla() {
		if ( ! current_user_can( 'encadena_crm_ver' ) ) {
			wp_die( esc_html__( 'You do not have permission to view contacts.', 'encadena-crm' ) );
		}

		$accion = isset( $_GET['accion'] ) ? sanitize_key( wp_unslash( $_GET['accion'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo elige la vista.
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo elige la ficha que se abre.

		if ( 'importar' === $accion ) {
			Encadena_CRM_CSV::pantalla();
			return;
		}

		if ( 'nuevo' === $accion || ( 'editar' === $accion && $id > 0 ) ) {
			self::ficha( $id );
			return;
		}

		self::listado();
	}

	/**
	 * Listado con búsqueda y paginación.
	 */
	private static function listado() {
		$buscar  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pagina  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$por_pag = 20;
		$datos   = Encadena_CRM_BD::contactos( $buscar, $pagina, $por_pag );

		echo '<div class="wrap ecrm-app">';
		Encadena_CRM_Admin::cabecera( esc_html__( 'Contacts', 'encadena-crm' ), esc_html__( 'People and companies. Each card keeps everything that has happened.', 'encadena-crm' ) );
		Encadena_CRM_Admin::aviso();
		?>

		<div class="ecrm-barra">
			<form class="ecrm-buscador" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="encadena-crm-contactos">
				<input class="ecrm-input" type="search" name="s" value="<?php echo esc_attr( $buscar ); ?>" placeholder="<?php echo esc_attr__( 'Search by name, email or phone', 'encadena-crm' ); ?>">
				<button class="ecrm-btn ecrm-btn--ghost" type="submit"><?php esc_html_e( 'Search', 'encadena-crm' ); ?></button>
			</form>
			<a class="ecrm-btn ecrm-btn--ghost" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'accion' => 'importar' ) ) ); ?>"><?php esc_html_e( 'Import CSV', 'encadena-crm' ); ?></a>
			<a class="ecrm-btn ecrm-btn--ghost" href="<?php echo esc_url( Encadena_CRM_CSV::url_exportar() ); ?>"><?php esc_html_e( 'Export CSV', 'encadena-crm' ); ?></a>
			<a class="ecrm-btn" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'accion' => 'nuevo' ) ) ); ?>"><?php esc_html_e( 'New contact', 'encadena-crm' ); ?></a>
		</div>

		<div class="ecrm-card">
			<?php if ( empty( $datos['filas'] ) ) : ?>
				<p class="ecrm-vacio">
					<?php echo '' !== $buscar ? esc_html__( 'Nobody matches that search.', 'encadena-crm' ) : esc_html__( 'No contacts yet. Start with the first one.', 'encadena-crm' ); ?>
				</p>
			<?php else : ?>
				<table class="ecrm-tabla ecrm-tabla--lista">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Name', 'encadena-crm' ); ?></th>
							<th><?php esc_html_e( 'Company', 'encadena-crm' ); ?></th>
							<th><?php esc_html_e( 'Contact', 'encadena-crm' ); ?></th>
							<th><?php esc_html_e( 'Source', 'encadena-crm' ); ?></th>
							<th><?php esc_html_e( 'Last activity', 'encadena-crm' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $datos['filas'] as $contacto ) : ?>
							<?php
			$empresa       = self::empresa( $contacto->empresa_id );
			/* translators: %s: contact name. */
			$aviso_borrado = sprintf( __( 'Delete %s? Their tasks will be deleted and their opportunities will be left without a person.', 'encadena-crm' ), trim( $contacto->nombre . ' ' . $contacto->apellidos ) );
			?>
							<tr>
								<td>
									<a class="ecrm-fuerte" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'accion' => 'editar', 'id' => $contacto->id ) ) ); ?>">
										<?php echo esc_html( trim( $contacto->nombre . ' ' . $contacto->apellidos ) ); ?>
									</a>
									<?php if ( '' !== (string) $contacto->cargo ) : ?>
										<small class="ecrm-suave"><?php echo esc_html( $contacto->cargo ); ?></small>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $empresa ? $empresa->nombre : '—' ); ?></td>
								<td>
									<?php if ( '' !== (string) $contacto->email ) : ?>
										<a href="mailto:<?php echo esc_attr( $contacto->email ); ?>"><?php echo esc_html( $contacto->email ); ?></a><br>
									<?php endif; ?>
									<?php if ( '' !== (string) $contacto->telefono ) : ?>
										<small class="ecrm-suave"><?php echo esc_html( $contacto->telefono ); ?></small>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( '' !== (string) $contacto->origen ? $contacto->origen : '—' ); ?></td>
								<td><?php echo esc_html( Encadena_CRM_Admin::fecha( $contacto->last_activity_at ? $contacto->last_activity_at : $contacto->created_at ) ); ?></td>
								<td class="ecrm-col-accion">
									<a class="ecrm-link" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'accion' => 'editar', 'id' => $contacto->id ) ) ); ?>"><?php esc_html_e( 'Open', 'encadena-crm' ); ?></a>
									<?php if ( current_user_can( 'encadena_crm_administrar' ) ) : ?>
										<a class="ecrm-link ecrm-link--peligro" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=encadena_crm_contacto_borrar&id=' . (int) $contacto->id ), 'encadena_crm_contacto_borrar_' . (int) $contacto->id ) ); ?>"
											onclick="return confirm('<?php echo esc_js( $aviso_borrado ); ?>');"><?php esc_html_e( 'Delete', 'encadena-crm' ); ?></a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php
				$total_paginas = (int) ceil( $datos['total'] / $por_pag );
				if ( $total_paginas > 1 ) {
					echo '<div class="ecrm-paginacion">';
					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%' ),
								'format'    => '',
								'current'   => $pagina,
								'total'     => $total_paginas,
								'prev_text' => '‹',
								'next_text' => '›',
							)
						)
					);
					echo '</div>';
				}
				?>
			<?php endif; ?>
		</div>
		<?php
		echo '</div>';
	}

	/**
	 * Ficha de un contacto (alta o edición).
	 *
	 * @param int $id Contacto; 0 para nuevo.
	 */
	private static function ficha( $id ) {
		global $wpdb;
		$contacto = null;
		if ( $id > 0 ) {
			$contacto = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM  %i  WHERE id = %d', Encadena_CRM_BD::tabla( 'contactos' ), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( ! $contacto ) {
				echo '<div class="wrap ecrm-app"><div class="ecrm-notice ecrm-notice--error">' . esc_html__( 'That contact does not exist.', 'encadena-crm' ) . '</div></div>';
				return;
			}
		}

		$empresa    = $contacto ? self::empresa( $contacto->empresa_id ) : null;
		$eventos    = $id > 0 ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM  %i  WHERE objeto = %s AND objeto_id = %d ORDER BY id DESC LIMIT 20', Encadena_CRM_BD::tabla( 'eventos' ), 'contacto', $id ) ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$oportunidades = $id > 0 ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM  %i  WHERE contacto_id = %d ORDER BY id DESC', Encadena_CRM_BD::tabla( 'oportunidades' ), $id ) ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		echo '<div class="wrap ecrm-app">';
		Encadena_CRM_Admin::cabecera(
			$contacto ? trim( $contacto->nombre . ' ' . $contacto->apellidos ) : esc_html__( 'New contact', 'encadena-crm' ),
			$contacto ? esc_html__( 'Card and history.', 'encadena-crm' ) : esc_html__( 'Only the name is required; the rest can be filled in later.', 'encadena-crm' )
		);
		Encadena_CRM_Admin::aviso();
		?>

		<?php if ( $contacto && current_user_can( 'encadena_crm_administrar' ) ) : ?>
			<div class="ecrm-barra ecrm-barra--peligro">
				<a class="ecrm-btn ecrm-btn--peligro" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=encadena_crm_contacto_borrar&id=' . (int) $contacto->id ), 'encadena_crm_contacto_borrar_' . (int) $contacto->id ) ); ?>"
					onclick="return confirm('<?php echo esc_js( sprintf( /* translators: %s: contact name. */ __( 'Delete %s? Their tasks will be deleted and their opportunities will be left without a person.', 'encadena-crm' ), trim( $contacto->nombre . ' ' . $contacto->apellidos ) ) ); ?>');"><?php esc_html_e( 'Delete contact', 'encadena-crm' ); ?></a>
				<span class="ecrm-suave"><?php esc_html_e( 'This cannot be undone.', 'encadena-crm' ); ?></span>
			</div>
		<?php endif; ?>

		<form class="ecrm-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="encadena_crm_contacto">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
			<?php wp_nonce_field( 'encadena_crm_contacto_' . $id ); ?>

			<div class="ecrm-card">
				<div class="ecrm-card-head">
					<h2><?php esc_html_e( 'Details', 'encadena-crm' ); ?></h2>
				</div>
				<div class="ecrm-campos">
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'Name *', 'encadena-crm' ); ?></span>
						<input class="ecrm-input" type="text" name="nombre" required value="<?php echo esc_attr( $contacto ? $contacto->nombre : '' ); ?>">
					</label>
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'Surname', 'encadena-crm' ); ?></span>
						<input class="ecrm-input" type="text" name="apellidos" value="<?php echo esc_attr( $contacto ? $contacto->apellidos : '' ); ?>">
					</label>
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'Email', 'encadena-crm' ); ?></span>
						<input class="ecrm-input" type="email" name="email" value="<?php echo esc_attr( $contacto ? $contacto->email : '' ); ?>">
					</label>
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'Phone', 'encadena-crm' ); ?></span>
						<input class="ecrm-input" type="text" name="telefono" value="<?php echo esc_attr( $contacto ? $contacto->telefono : '' ); ?>">
					</label>
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'Company', 'encadena-crm' ); ?></span>
						<input class="ecrm-input" type="text" name="empresa" value="<?php echo esc_attr( $empresa ? $empresa->nombre : '' ); ?>" placeholder="<?php echo esc_attr__( 'If it does not exist, it is created', 'encadena-crm' ); ?>">
					</label>
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'Job title', 'encadena-crm' ); ?></span>
						<input class="ecrm-input" type="text" name="cargo" value="<?php echo esc_attr( $contacto ? $contacto->cargo : '' ); ?>">
					</label>
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'Source', 'encadena-crm' ); ?></span>
						<input class="ecrm-input" type="text" name="origen" value="<?php echo esc_attr( $contacto ? $contacto->origen : '' ); ?>" placeholder="<?php echo esc_attr__( 'web, referral, phone call…', 'encadena-crm' ); ?>">
					</label>
				</div>
				<label class="ecrm-campo ecrm-campo--ancho">
					<span><?php esc_html_e( 'Notes', 'encadena-crm' ); ?></span>
					<textarea class="ecrm-input" name="notas" rows="4"><?php echo esc_textarea( $contacto ? $contacto->notas : '' ); ?></textarea>
				</label>
				<div class="ecrm-card-foot">
					<button class="ecrm-btn" type="submit"><?php echo $contacto ? esc_html__( 'Save changes', 'encadena-crm' ) : esc_html__( 'Create contact', 'encadena-crm' ); ?></button>
					<a class="ecrm-btn ecrm-btn--ghost" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-contactos' ) ); ?>"><?php esc_html_e( 'Back', 'encadena-crm' ); ?></a>
				</div>
			</div>
		</form>

		<?php if ( $contacto ) : ?>
			<div class="ecrm-grid-2">
				<div class="ecrm-card">
					<div class="ecrm-card-head"><h2><?php esc_html_e( 'Opportunities', 'encadena-crm' ); ?></h2></div>
					<?php if ( empty( $oportunidades ) ) : ?>
						<p class="ecrm-vacio"><?php esc_html_e( 'None yet. They are opened from the pipeline.', 'encadena-crm' ); ?></p>
					<?php else : ?>
						<ul class="ecrm-lista">
							<?php foreach ( $oportunidades as $oportunidad ) : ?>
								<li>
									<span class="ecrm-fuerte"><?php echo esc_html( $oportunidad->titulo ); ?></span>
									<small class="ecrm-suave"><?php echo esc_html( Encadena_CRM_BD::dinero( $oportunidad->importe ) ); ?> · <?php echo esc_html( $oportunidad->estado ); ?></small>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>

				<div class="ecrm-card">
					<div class="ecrm-card-head"><h2><?php esc_html_e( 'History', 'encadena-crm' ); ?></h2></div>
					<?php if ( empty( $eventos ) ) : ?>
						<p class="ecrm-vacio"><?php esc_html_e( 'No activity recorded.', 'encadena-crm' ); ?></p>
					<?php else : ?>
						<ul class="ecrm-timeline">
							<?php foreach ( $eventos as $evento ) : ?>
								<li>
									<span class="ecrm-dot"></span>
									<span><?php echo esc_html( $evento->resumen ); ?></span>
									<small><?php echo esc_html( Encadena_CRM_Admin::fecha( $evento->created_at ) ); ?></small>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</div>
		<?php endif; ?>
		<?php
		echo '</div>';
	}

	/**
	 * Guarda un contacto (alta o edición).
	 */
	public static function guardar() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( 'encadena_crm_contacto_' . $id );

		if ( ! current_user_can( 'encadena_crm_editar' ) ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'ecrm_aviso' => 'permiso' ) ) );
			exit;
		}

		$nombre = isset( $_POST['nombre'] ) ? sanitize_text_field( wp_unslash( $_POST['nombre'] ) ) : '';
		if ( '' === $nombre ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'accion' => $id ? 'editar' : 'nuevo', 'id' => $id, 'ecrm_aviso' => 'error' ) ) );
			exit;
		}

		global $wpdb;
		$tabla   = Encadena_CRM_BD::tabla( 'contactos' );
		$empresa = isset( $_POST['empresa'] ) ? sanitize_text_field( wp_unslash( $_POST['empresa'] ) ) : '';
		$emp_id  = $empresa ? self::empresa_por_nombre( $empresa ) : 0;
		$ahora   = current_time( 'mysql' );

		$datos = array(
			'nombre'           => $nombre,
			'apellidos'        => isset( $_POST['apellidos'] ) ? sanitize_text_field( wp_unslash( $_POST['apellidos'] ) ) : '',
			'email'            => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
			'telefono'         => isset( $_POST['telefono'] ) ? sanitize_text_field( wp_unslash( $_POST['telefono'] ) ) : '',
			'empresa_id'       => $emp_id,
			'cargo'            => isset( $_POST['cargo'] ) ? sanitize_text_field( wp_unslash( $_POST['cargo'] ) ) : '',
			'origen'           => isset( $_POST['origen'] ) ? sanitize_text_field( wp_unslash( $_POST['origen'] ) ) : '',
			'notas'            => isset( $_POST['notas'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notas'] ) ) : '',
			'updated_at'       => $ahora,
			'last_activity_at' => $ahora,
		);
		$formato = array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' );

		if ( $id > 0 ) {
			$wpdb->update( $tabla, $datos, array( 'id' => $id ), $formato, array( '%d' ) );
			/* translators: %s: contact name. */
			Encadena_CRM_BD::evento( 'contacto', $id, 'editado', sprintf( __( 'Card updated: %s', 'encadena-crm' ), $nombre ) );
		} else {
			$datos['propietario_id'] = get_current_user_id();
			$datos['created_at']     = $ahora;
			$formato[]               = '%d';
			$formato[]               = '%s';
			$wpdb->insert( $tabla, $datos, $formato );
			$id = (int) $wpdb->insert_id;
			/* translators: %s: contact name. */
			Encadena_CRM_BD::evento( 'contacto', $id, 'creado', sprintf( __( 'Contact created: %s', 'encadena-crm' ), $nombre ) );
		}

		wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'accion' => 'editar', 'id' => $id, 'ecrm_aviso' => 'guardado' ) ) );
		exit;
	}

	/**
	 * Borra un contacto.
	 */
	public static function borrar() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'encadena_crm_contacto_borrar_' . $id );

		if ( ! current_user_can( 'encadena_crm_administrar' ) ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'ecrm_aviso' => 'permiso' ) ) );
			exit;
		}

		$hecho = $id > 0 ? Encadena_CRM_BD::borrar_contacto( $id ) : false;

		wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'ecrm_aviso' => $hecho ? 'borrado' : 'error' ) ) );
		exit;
	}

	/**
	 * Empresa por id.
	 *
	 * @param int $id Identificador.
	 * @return object|null
	 */
	public static function empresa( $id ) {
		global $wpdb;
		$id = absint( $id );
		if ( $id < 1 ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM  %i  WHERE id = %d', Encadena_CRM_BD::tabla( 'empresas' ), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Busca una empresa por nombre exacto y la crea si no existe.
	 *
	 * @param string $nombre Nombre.
	 * @return int
	 */
	private static function empresa_por_nombre( $nombre ) {
		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'empresas' );
		$id    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE nombre = %s LIMIT 1", $tabla, $nombre ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $id > 0 ) {
			return $id;
		}
		$wpdb->insert(
			$tabla,
			array(
				'nombre'     => $nombre,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Selector de contactos reutilizable.
	 *
	 * @param string $nombre Nombre del campo.
	 * @param int    $valor  Seleccionado.
	 * @param bool   $vacio  Incluir opción vacía.
	 */
	public static function selector( $nombre, $valor = 0, $vacio = true ) {
		global $wpdb;
		$filas = $wpdb->get_results( $wpdb->prepare( 'SELECT id, nombre, apellidos FROM  %i  ORDER BY nombre ASC LIMIT 500', Encadena_CRM_BD::tabla( 'contactos' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		echo '<select class="ecrm-select" name="' . esc_attr( $nombre ) . '">';
		if ( $vacio ) {
			echo '<option value="0">' . esc_html__( '— No contact —', 'encadena-crm' ) . '</option>';
		}
		foreach ( $filas as $fila ) {
			printf(
				'<option value="%d" %s>%s</option>',
				(int) $fila->id,
				selected( (int) $valor, (int) $fila->id, false ),
				esc_html( trim( $fila->nombre . ' ' . $fila->apellidos ) )
			);
		}
		echo '</select>';
	}
}
