<?php
/**
 * Importar y exportar contactos, oportunidades y tareas en CSV.
 *
 * El CSV es la puerta de entrada de cualquier cliente real (viene de Excel, de otro CRM o de una hoja) y
 * también el derecho de portabilidad del RGPD. Se usa punto y coma y BOM porque es lo que abre bien Excel
 * en castellano; al importar se aceptan coma, punto y coma y tabulador, cabeceras en español o inglés y
 * archivos de Excel en Windows.
 *
 * El orden natural de una migración es: contactos → oportunidades → tareas. Las oportunidades y las tareas
 * se enlazan con lo que ya existe (por correo, nombre completo o título); aquí no se inventan fichas.
 *
 * @package EncadenaCRM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pantalla y acciones de CSV.
 */
class Encadena_CRM_CSV {

	/**
	 * Tipos que se pueden importar.
	 */
	const TIPOS = array( 'contactos', 'oportunidades', 'tareas' );

	/**
	 * Columnas de cada tipo, en el orden en que se exportan.
	 *
	 * @return array
	 */
	private static function columnas_por_tipo() {
		return array(
			'contactos'     => array(
				'nombre'    => __( 'Name', 'encadena-crm' ),
				'apellidos' => __( 'Last name', 'encadena-crm' ),
				'email'     => __( 'Email', 'encadena-crm' ),
				'telefono'  => __( 'Phone', 'encadena-crm' ),
				'empresa'   => __( 'Company', 'encadena-crm' ),
				'cargo'     => __( 'Job title', 'encadena-crm' ),
				'origen'    => __( 'Source', 'encadena-crm' ),
				'notas'     => __( 'Notes', 'encadena-crm' ),
				'alta'      => __( 'Created on', 'encadena-crm' ),
			),
			'oportunidades' => array(
				'titulo'   => __( 'Title', 'encadena-crm' ),
				'contacto' => __( 'Contact', 'encadena-crm' ),
				'empresa'  => __( 'Company', 'encadena-crm' ),
				'etapa'    => __( 'Stage', 'encadena-crm' ),
				'importe'  => __( 'Amount', 'encadena-crm' ),
				'cierre'   => __( 'Expected close', 'encadena-crm' ),
				'notas'    => __( 'Notes', 'encadena-crm' ),
			),
			'tareas'        => array(
				'asunto'      => __( 'Subject', 'encadena-crm' ),
				'vence'       => __( 'Due', 'encadena-crm' ),
				'contacto'    => __( 'Contact', 'encadena-crm' ),
				'oportunidad' => __( 'Opportunity', 'encadena-crm' ),
				'detalle'     => __( 'Details', 'encadena-crm' ),
				'hecha'       => __( 'Done', 'encadena-crm' ),
			),
		);
	}

	/**
	 * Alias aceptados al importar (en minúsculas y sin acentos).
	 *
	 * @return array
	 */
	private static function alias() {
		return array(
			'nombre'      => array( 'nombre', 'name', 'first name', 'firstname', 'nombres' ),
			'apellidos'   => array( 'apellidos', 'apellido', 'last name', 'lastname', 'surname' ),
			'email'       => array( 'email', 'correo', 'e-mail', 'mail', 'correo electronico' ),
			'telefono'    => array( 'telefono', 'phone', 'movil', 'mobile', 'tel' ),
			'empresa'     => array( 'empresa', 'company', 'organizacion', 'negocio' ),
			'cargo'       => array( 'cargo', 'puesto', 'position', 'job title', 'rol' ),
			'origen'      => array( 'origen', 'source', 'procedencia', 'canal' ),
			'notas'       => array( 'notas', 'notes', 'observaciones', 'comentarios' ),
			'titulo'      => array( 'titulo', 'title', 'concepto', 'oportunidad nombre', 'deal', 'negocio nombre' ),
			'contacto'    => array( 'contacto', 'contact', 'persona', 'nombre contacto' ),
			'etapa'       => array( 'etapa', 'stage', 'fase' ),
			'importe'     => array( 'importe', 'amount', 'valor', 'cuantia', 'total', 'precio' ),
			'cierre'      => array( 'cierre', 'cierre previsto', 'fecha cierre', 'close date', 'fecha prevista', 'prevision' ),
			'asunto'      => array( 'asunto', 'subject', 'tarea', 'task' ),
			'vence'       => array( 'vence', 'vence en', 'due date', 'vencimiento', 'fecha limite' ),
			'oportunidad' => array( 'oportunidad', 'deal name', 'negocio' ),
			'detalle'     => array( 'detalle', 'detail', 'descripcion', 'description' ),
			'hecha'       => array( 'hecha', 'hecho', 'done', 'completada', 'estado tarea' ),
		);
	}

	/**
	 * Engancha las acciones.
	 */
	public static function arrancar() {
		add_action( 'admin_post_encadena_crm_exportar', array( __CLASS__, 'exportar' ) );
		add_action( 'admin_post_encadena_crm_importar', array( __CLASS__, 'importar' ) );
	}

	/**
	 * URL firmada de exportación.
	 *
	 * @param string $tipo contactos|oportunidades|tareas.
	 * @return string
	 */
	public static function url_exportar( $tipo = 'contactos' ) {
		$url = admin_url( 'admin-post.php?action=encadena_crm_exportar&tipo=' . $tipo );
		return wp_nonce_url( $url, 'encadena_crm_exportar' );
	}

	/**
	 * Descarga en CSV lo que se pida.
	 */
	public static function exportar() {
		check_admin_referer( 'encadena_crm_exportar' );

		if ( ! current_user_can( 'encadena_crm_editar' ) ) {
			wp_die( esc_html__( 'You do not have permission to export.', 'encadena-crm' ) );
		}

		$tipo = isset( $_GET['tipo'] ) ? sanitize_key( wp_unslash( $_GET['tipo'] ) ) : 'contactos'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- el nonce se comprueba arriba.
		if ( ! in_array( $tipo, self::TIPOS, true ) ) {
			$tipo = 'contactos';
		}

		$columnas = self::columnas_por_tipo()[ $tipo ];
		$filas    = self::filas_para_exportar( $tipo );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $tipo . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );

		$salida = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- es un flujo HTTP, WP_Filesystem no sirve para esto.
		// BOM: sin esto Excel abre el archivo en ANSI y rompe los acentos.
		fwrite( $salida, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- idem.
		fputcsv( $salida, array_values( $columnas ), ';', '"', '\\' );

		foreach ( $filas as $fila ) {
			$valores = array();
			foreach ( array_keys( $columnas ) as $campo ) {
				$valores[] = isset( $fila[ $campo ] ) ? (string) $fila[ $campo ] : '';
			}
			fputcsv( $salida, $valores, ';', '"', '\\' );
		}

		fclose( $salida ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- idem.
		exit;
	}

	/**
	 * Filas listas para el CSV, con los nombres ya resueltos.
	 *
	 * @param string $tipo Tipo.
	 * @return array
	 */
	private static function filas_para_exportar( $tipo ) {
		if ( 'oportunidades' === $tipo ) {
			return Encadena_CRM_BD::oportunidades_exportar();
		}
		if ( 'tareas' === $tipo ) {
			return Encadena_CRM_BD::tareas_exportar();
		}
		return Encadena_CRM_BD::contactos_exportar();
	}

	/**
	 * Pantalla de importación con su resultado.
	 */
	public static function pantalla() {
		if ( ! current_user_can( 'encadena_crm_editar' ) ) {
			wp_die( esc_html__( 'You do not have permission to import.', 'encadena-crm' ) );
		}

		$tipo = isset( $_GET['tipo'] ) ? sanitize_key( wp_unslash( $_GET['tipo'] ) ) : 'contactos'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo elige la pestaña.
		if ( ! in_array( $tipo, self::TIPOS, true ) ) {
			$tipo = 'contactos';
		}

		$resumen = get_transient( 'ecrm_importacion_' . get_current_user_id() );
		if ( $resumen ) {
			delete_transient( 'ecrm_importacion_' . get_current_user_id() );
		}

		$columnas  = self::columnas_por_tipo()[ $tipo ];
		$base      = Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'accion' => 'importar' ) );

		$ayudas = array(
			'contactos'     => array(
				__( 'Only <strong>Name</strong> is required. The rest can be left empty.', 'encadena-crm' ),
				__( 'Contacts whose email already exists are skipped, never overwritten.', 'encadena-crm' ),
				__( 'If there is a <strong>Company</strong> column and it does not exist, it is created.', 'encadena-crm' ),
			),
			'oportunidades' => array(
				__( '<strong>Title</strong> is required; the rest helps but is not needed.', 'encadena-crm' ),
				__( '<strong>Contact</strong> and <strong>Company</strong> are linked to what you already have (by email or full name). No records are created here: import the contacts first.', 'encadena-crm' ),
				__( '<strong>Stage</strong> is looked up by name; if it does not match, it goes into the first open stage.', 'encadena-crm' ),
				__( '<strong>Amount</strong> accepts 1,234.56 and 1.234,56. <strong>Close</strong> accepts 2026-11-20 or 20/11/2026.', 'encadena-crm' ),
			),
			'tareas'        => array(
				__( '<strong>Subject</strong> is required.', 'encadena-crm' ),
				__( '<strong>Due</strong> accepts 2026-11-20, 20/11/2026 and also with a time (20/11/2026 09:30). Without a time it is set to 09:00.', 'encadena-crm' ),
				__( '<strong>Contact</strong> and <strong>Opportunity</strong> are linked to what already exists, by email, full name or exact title.', 'encadena-crm' ),
				__( '<strong>Done</strong> accepts yes/no, true/false, 1/0.', 'encadena-crm' ),
			),
		);

		echo '<div class="wrap ecrm-app">';
		Encadena_CRM_Admin::cabecera( esc_html__( 'Import', 'encadena-crm' ), esc_html__( 'Upload a CSV and the CRM adds whatever is missing, without overwriting what you already have.', 'encadena-crm' ) );
		Encadena_CRM_Admin::aviso();
		?>

		<?php if ( $resumen ) : ?>
			<div class="ecrm-card">
				<h2 class="ecrm-h2"><?php printf( /* translators: %s: what was imported (contacts, opportunities or tasks). */ esc_html__( 'Result for %s', 'encadena-crm' ), esc_html( strtolower( self::etiqueta( (string) ( $resumen['tipo'] ?? 'contactos' ) ) ) ) ); ?></h2>
				<p>
					<strong><?php echo esc_html( number_format_i18n( (int) $resumen['creados'] ) ); ?></strong> <?php esc_html_e( 'new', 'encadena-crm' ); ?> ·
					<strong><?php echo esc_html( number_format_i18n( (int) $resumen['repetidos'] ) ); ?></strong> <?php esc_html_e( 'already existed', 'encadena-crm' ); ?> ·
					<strong><?php echo esc_html( number_format_i18n( (int) $resumen['errores'] ) ); ?></strong> <?php esc_html_e( 'with problems', 'encadena-crm' ); ?><?php if ( ! empty( $resumen['avisos'] ) ) : ?> ·
					<strong><?php echo esc_html( number_format_i18n( (int) $resumen['avisos'] ) ); ?></strong> <?php esc_html_e( 'with warnings', 'encadena-crm' ); ?><?php endif; ?>.
				</p>
				<?php if ( ! empty( $resumen['detalles'] ) ) : ?>
					<details class="ecrm-detalle">
						<summary><?php esc_html_e( 'See the rows with problems', 'encadena-crm' ); ?></summary>
						<ul>
							<?php foreach ( array_slice( $resumen['detalles'], 0, 30 ) as $detalle ) : ?>
								<li><?php echo esc_html( $detalle ); ?></li>
							<?php endforeach; ?>
						</ul>
					</details>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="ecrm-emb-barra">
			<div class="ecrm-emb-tabs" role="tablist">
				<?php foreach ( self::TIPOS as $cada ) : ?>
					<a role="tab" class="ecrm-emb-tab <?php echo $cada === $tipo ? 'on' : ''; ?>"
						aria-selected="<?php echo $cada === $tipo ? 'true' : 'false'; ?>"
						href="<?php echo esc_url( add_query_arg( 'tipo', $cada, $base ) ); ?>"><?php echo esc_html( self::etiqueta( $cada ) ); ?></a>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="ecrm-card">
			<h2 class="ecrm-h2"><?php esc_html_e( 'The file', 'encadena-crm' ); ?></h2>
			<p class="ecrm-ayuda">
				<?php esc_html_e( 'The first row must carry the column names. These are accepted:', 'encadena-crm' ); ?>
				<strong><?php echo esc_html( implode( ', ', $columnas ) ); ?></strong> — <?php esc_html_e( 'and also their equivalents in Spanish', 'encadena-crm' ); ?>
				(<em>nombre, email, teléfono, empresa, etapa, importe, vence…</em>).
			</p>
			<p class="ecrm-ayuda">
				<?php esc_html_e( 'Separated by semicolon, comma or tab, and it does not matter if it comes from Excel on Windows: accents are converted automatically.', 'encadena-crm' ); ?>
			</p>
			<?php foreach ( $ayudas[ $tipo ] as $linea ) : ?>
				<p class="ecrm-ayuda"><?php echo wp_kses_post( $linea ); ?></p>
			<?php endforeach; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="ecrm-form">
				<input type="hidden" name="action" value="encadena_crm_importar">
				<input type="hidden" name="tipo" value="<?php echo esc_attr( $tipo ); ?>">
				<?php wp_nonce_field( 'encadena_crm_importar' ); ?>

				<label class="ecrm-campo ecrm-campo--ancho">
					<span class="ecrm-label"><?php esc_html_e( 'CSV file', 'encadena-crm' ); ?></span>
					<input class="ecrm-input" type="file" name="archivo" accept=".csv,.txt,text/csv" required>
				</label>

				<div class="ecrm-form-acciones">
					<button class="ecrm-btn" type="submit"><?php esc_html_e( 'Import', 'encadena-crm' ); ?></button>
					<a class="ecrm-btn ecrm-btn--ghost" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-contactos' ) ); ?>"><?php esc_html_e( 'Back to contacts', 'encadena-crm' ); ?></a>
					<a class="ecrm-enlace" href="<?php echo esc_url( self::url_exportar( $tipo ) ); ?>"><?php esc_html_e( 'Download a template with what you already have', 'encadena-crm' ); ?></a>
				</div>
			</form>
		</div>
		<?php
		echo '</div>';
	}

	/**
	 * Nombre legible de un tipo.
	 *
	 * @param string $tipo Tipo.
	 * @return string
	 */
	public static function etiqueta( $tipo ) {
		$mapa = array(
			'contactos'     => __( 'Contacts', 'encadena-crm' ),
			'oportunidades' => __( 'Opportunities', 'encadena-crm' ),
			'tareas'        => __( 'Tasks', 'encadena-crm' ),
		);
		return isset( $mapa[ $tipo ] ) ? $mapa[ $tipo ] : __( 'Contacts', 'encadena-crm' );
	}

	/**
	 * Procesa el archivo subido.
	 */
	public static function importar() {
		check_admin_referer( 'encadena_crm_importar' );

		if ( ! current_user_can( 'encadena_crm_editar' ) ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'ecrm_aviso' => 'permiso' ) ) );
			exit;
		}

		$tipo = isset( $_POST['tipo'] ) ? sanitize_key( wp_unslash( $_POST['tipo'] ) ) : 'contactos';
		if ( ! in_array( $tipo, self::TIPOS, true ) ) {
			$tipo = 'contactos';
		}

		$volver = Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'accion' => 'importar', 'tipo' => $tipo ) );

		if ( empty( $_FILES['archivo']['tmp_name'] ) || ! is_uploaded_file( $_FILES['archivo']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se comprueba con is_uploaded_file.
			wp_safe_redirect( add_query_arg( 'ecrm_aviso', 'error', $volver ) );
			exit;
		}

		if ( isset( $_FILES['archivo']['size'] ) && (int) $_FILES['archivo']['size'] > 2 * MB_IN_BYTES ) {
			wp_safe_redirect( add_query_arg( 'ecrm_aviso', 'error', $volver ) );
			exit;
		}

		$filas = self::leer( $_FILES['archivo']['tmp_name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ruta temporal de PHP.

		if ( is_wp_error( $filas ) ) {
			wp_safe_redirect( add_query_arg( 'ecrm_aviso', 'error', $volver ) );
			exit;
		}

		$resumen = array(
			'tipo'      => $tipo,
			'creados'   => 0,
			'repetidos' => 0,
			'errores'   => 0,
			'avisos'    => 0,
			'detalles'  => array(),
		);

		if ( 'oportunidades' === $tipo ) {
			$resumen = self::importar_oportunidades( $filas, $resumen );
		} elseif ( 'tareas' === $tipo ) {
			$resumen = self::importar_tareas( $filas, $resumen );
		} else {
			$resumen = self::importar_contactos( $filas, $resumen );
		}

		set_transient( 'ecrm_importacion_' . get_current_user_id(), $resumen, 5 * MINUTE_IN_SECONDS );

		wp_safe_redirect( add_query_arg( 'ecrm_aviso', 'importado', $volver ) );
		exit;
	}

	/**
	 * Altas de contactos.
	 *
	 * @param array $filas   Filas leídas.
	 * @param array $resumen Contadores.
	 * @return array
	 */
	private static function importar_contactos( $filas, $resumen ) {
		foreach ( $filas as $numero => $fila ) {
			$nombre = trim( (string) ( $fila['nombre'] ?? '' ) );
			if ( '' === $nombre ) {
				++$resumen['errores'];
				$resumen['detalles'][] = /* translators: %d: row number. */ sprintf( __( 'Row %d: no name.', 'encadena-crm' ), $numero );
				continue;
			}

			$email     = isset( $fila['email'] ) ? sanitize_email( $fila['email'] ) : '';
			$apellidos = isset( $fila['apellidos'] ) ? sanitize_text_field( $fila['apellidos'] ) : '';
			$telefono  = isset( $fila['telefono'] ) ? sanitize_text_field( $fila['telefono'] ) : '';

			if ( '' !== $email && Encadena_CRM_BD::contacto_por_email( $email ) ) {
				++$resumen['repetidos'];
				continue;
			}
			if ( '' === $email && '' !== $telefono && Encadena_CRM_BD::contacto_por_telefono( $telefono ) ) {
				++$resumen['repetidos'];
				continue;
			}

			$ok = Encadena_CRM_BD::insertar_contacto(
				array(
					'nombre'    => sanitize_text_field( $nombre ),
					'apellidos' => $apellidos,
					'email'     => $email,
					'telefono'  => $telefono,
					'empresa'   => isset( $fila['empresa'] ) ? sanitize_text_field( $fila['empresa'] ) : '',
					'cargo'     => isset( $fila['cargo'] ) ? sanitize_text_field( $fila['cargo'] ) : '',
					'origen'    => ( isset( $fila['origen'] ) && '' !== $fila['origen'] ) ? sanitize_text_field( $fila['origen'] ) : 'importado',
					'notas'     => isset( $fila['notas'] ) ? sanitize_textarea_field( $fila['notas'] ) : '',
				)
			);

			if ( $ok ) {
				++$resumen['creados'];
			} else {
				++$resumen['errores'];
				$resumen['detalles'][] = /* translators: 1: row number, 2: name of the record. */ sprintf( __( 'Row %1$d (%2$s): could not be saved.', 'encadena-crm' ), $numero, $nombre );
			}
		}

		return $resumen;
	}

	/**
	 * Altas de oportunidades.
	 *
	 * @param array $filas   Filas leídas.
	 * @param array $resumen Contadores.
	 * @return array
	 */
	private static function importar_oportunidades( $filas, $resumen ) {
		$resumen['avisos'] = isset( $resumen['avisos'] ) ? (int) $resumen['avisos'] : 0;

		foreach ( $filas as $numero => $fila ) {
			$titulo = trim( (string) ( $fila['titulo'] ?? '' ) );
			if ( '' === $titulo ) {
				++$resumen['errores'];
				$resumen['detalles'][] = /* translators: %d: row number. */ sprintf( __( 'Row %d: no title.', 'encadena-crm' ), $numero );
				continue;
			}

			$contacto_txt = isset( $fila['contacto'] ) ? sanitize_text_field( $fila['contacto'] ) : '';
			$empresa_txt  = isset( $fila['empresa'] ) ? sanitize_text_field( $fila['empresa'] ) : '';
			$contacto_id  = Encadena_CRM_BD::contacto_por_referencia( $contacto_txt );
			$empresa_id   = '' !== $empresa_txt ? Encadena_CRM_BD::empresa_id_por_nombre( $empresa_txt ) : 0;

			if ( '' !== $contacto_txt && ! $contacto_id ) {
				++$resumen['avisos'];
				$resumen['detalles'][] = /* translators: 1: row number, 2: contact name. */ sprintf( __( 'Row %1$d: cannot find "%2$s"; the opportunity comes in without a contact.', 'encadena-crm' ), $numero, $contacto_txt );
			}

			if ( Encadena_CRM_BD::oportunidad_por_titulo( $titulo, (int) $contacto_id, (int) $empresa_id ) ) {
				++$resumen['repetidos'];
				continue;
			}

			$etapa_txt = isset( $fila['etapa'] ) ? sanitize_text_field( $fila['etapa'] ) : '';
			$etapa     = Encadena_CRM_BD::etapa_por_nombre( $etapa_txt );
			if ( '' !== $etapa_txt && ! $etapa ) {
				++$resumen['avisos'];
				$resumen['detalles'][] = /* translators: 1: row number, 2: stage name. */ sprintf( __( 'Row %1$d: stage "%2$s" does not exist; it goes into the first open one.', 'encadena-crm' ), $numero, $etapa_txt );
				$etapa = Encadena_CRM_BD::etapa_por_nombre( '' );
			}

			if ( ! $etapa ) {
				++$resumen['errores'];
				$resumen['detalles'][] = /* translators: 1: row number, 2: opportunity title. */ sprintf( __( 'Row %1$d (%2$s): there is no stage in the pipeline.', 'encadena-crm' ), $numero, $titulo );
				continue;
			}

			$importe = self::numero( $fila['importe'] ?? '' );
			$cierre  = self::fecha( $fila['cierre'] ?? '' );

			if ( '' !== trim( (string) ( $fila['importe'] ?? '' ) ) && null === $importe ) {
				++$resumen['avisos'];
				$resumen['detalles'][] = /* translators: 1: row number, 2: amount as written. */ sprintf( __( 'Row %1$d: I cannot read the amount "%2$s"; it comes in as 0.', 'encadena-crm' ), $numero, (string) $fila['importe'] );
			}
			if ( '' !== trim( (string) ( $fila['cierre'] ?? '' ) ) && '' === $cierre ) {
				++$resumen['avisos'];
				$resumen['detalles'][] = /* translators: 1: row number, 2: date as written. */ sprintf( __( 'Row %1$d: I cannot read the date "%2$s"; it comes in without a date.', 'encadena-crm' ), $numero, (string) $fila['cierre'] );
			}

			$ok = Encadena_CRM_BD::insertar_oportunidad(
				array(
					'titulo'      => sanitize_text_field( $titulo ),
					'contacto_id' => (int) $contacto_id,
					'empresa_id'  => (int) $empresa_id,
					'etapa_id'    => (int) $etapa->id,
					'importe'     => null === $importe ? 0.0 : $importe,
					'cierre'      => $cierre,
					'notas'       => isset( $fila['notas'] ) ? sanitize_textarea_field( $fila['notas'] ) : '',
				)
			);

			if ( $ok ) {
				++$resumen['creados'];
			} else {
				++$resumen['errores'];
				$resumen['detalles'][] = /* translators: 1: row number, 2: name of the record. */ sprintf( __( 'Row %1$d (%2$s): could not be saved.', 'encadena-crm' ), $numero, $titulo );
			}
		}

		return $resumen;
	}

	/**
	 * Altas de tareas.
	 *
	 * @param array $filas   Filas leídas.
	 * @param array $resumen Contadores.
	 * @return array
	 */
	private static function importar_tareas( $filas, $resumen ) {
		foreach ( $filas as $numero => $fila ) {
			$asunto = trim( (string) ( $fila['asunto'] ?? '' ) );
			if ( '' === $asunto ) {
				++$resumen['errores'];
				$resumen['detalles'][] = /* translators: %d: row number. */ sprintf( __( 'Row %d: no subject.', 'encadena-crm' ), $numero );
				continue;
			}

			$contacto_id = Encadena_CRM_BD::contacto_por_referencia( isset( $fila['contacto'] ) ? sanitize_text_field( $fila['contacto'] ) : '' );
			// oportunidad_por_titulo() devuelve la fila, no el id: hay que sacar el id a mano.
			$oportunidad    = Encadena_CRM_BD::oportunidad_por_titulo( isset( $fila['oportunidad'] ) ? sanitize_text_field( $fila['oportunidad'] ) : '' );
			$oportunidad_id = $oportunidad ? (int) $oportunidad->id : 0;
			$vence          = self::fecha_hora( $fila['vence'] ?? '' );

			if ( Encadena_CRM_BD::tarea_existe( $asunto, (int) $contacto_id, $vence ) ) {
				++$resumen['repetidos'];
				continue;
			}

			$ok = Encadena_CRM_BD::insertar_tarea(
				array(
					'asunto'         => sanitize_text_field( $asunto ),
					'detalle'        => isset( $fila['detalle'] ) ? sanitize_textarea_field( $fila['detalle'] ) : '',
					'contacto_id'    => (int) $contacto_id,
					'oportunidad_id' => (int) $oportunidad_id,
					'vence'          => $vence,
					'hecha'          => self::booleano( $fila['hecha'] ?? '' ) ? 1 : 0,
				)
			);

			if ( $ok ) {
				++$resumen['creados'];
			} else {
				++$resumen['errores'];
				$resumen['detalles'][] = /* translators: 1: row number, 2: name of the record. */ sprintf( __( 'Row %1$d (%2$s): could not be saved.', 'encadena-crm' ), $numero, $asunto );
			}
		}

		return $resumen;
	}

	/**
	 * Lee el CSV y devuelve filas con claves canónicas.
	 *
	 * @param string $ruta Ruta del archivo temporal.
	 * @return array|WP_Error
	 */
	public static function leer( $ruta ) {
		$contenido = file_get_contents( $ruta ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- archivo temporal local.
		if ( false === $contenido || '' === $contenido ) {
			return new WP_Error( 'ecrm_csv_vacio', __( 'The file is empty.', 'encadena-crm' ) );
		}

		// El BOM se quita ANTES de convertir: si se convierte primero, esos tres bytes se vuelven «ï»¿»
		// y la primera cabecera deja de llamarse «Nombre» (fue un fallo real con archivos de Excel).
		$contenido = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $contenido );

		// Excel en Windows guarda en Windows-1252; si no es UTF-8 válido, se convierte antes de partir.
		if ( ! mb_check_encoding( $contenido, 'UTF-8' ) ) {
			$contenido = mb_convert_encoding( $contenido, 'UTF-8', 'Windows-1252' );
		}

		$lineas  = preg_split( '/\r\n|\n|\r/', (string) $contenido );
		$primera = (string) ( $lineas[0] ?? '' );
		$delim   = self::delimitador( $primera );

		$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- fichero temporal en memoria, no va al disco del sitio.
		fwrite( $fh, (string) $contenido ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- idem.
		rewind( $fh );

		$cabecera = fgetcsv( $fh, 0, $delim, '"', '\\' );
		if ( empty( $cabecera ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- idem.
			return new WP_Error( 'ecrm_csv_cabecera', __( 'The first row could not be read.', 'encadena-crm' ) );
		}

		$mapa = array();
		foreach ( $cabecera as $indice => $titulo ) {
			$clave = self::normalizar( (string) $titulo );
			foreach ( self::alias() as $campo => $nombres ) {
				if ( in_array( $clave, array_map( array( __CLASS__, 'normalizar' ), $nombres ), true ) ) {
					$mapa[ $indice ] = $campo;
					break;
				}
			}
		}

		if ( empty( $mapa ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- idem.
			return new WP_Error( 'ecrm_csv_sin_columnas', __( 'I do not recognise any column in the first row.', 'encadena-crm' ) );
		}

		$filas  = array();
		$numero = 1;
		while ( false !== ( $datos = fgetcsv( $fh, 0, $delim, '"', '\\' ) ) ) {
			++$numero;
			if ( 1 === count( $datos ) && null === $datos[0] ) {
				continue;
			}
			$fila = array();
			foreach ( $mapa as $indice => $campo ) {
				$fila[ $campo ] = isset( $datos[ $indice ] ) ? trim( (string) $datos[ $indice ] ) : '';
			}
			if ( '' === implode( '', $fila ) ) {
				continue;
			}
			$filas[ $numero ] = $fila;
		}

		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- idem.
		return $filas;
	}

	/**
	 * Delimitador más probable según la primera línea.
	 *
	 * @param string $linea Primera línea.
	 * @return string
	 */
	private static function delimitador( $linea ) {
		$cuentas = array(
			';'  => substr_count( $linea, ';' ),
			','  => substr_count( $linea, ',' ),
			"\t" => substr_count( $linea, "\t" ),
		);
		arsort( $cuentas );
		$ganador = key( $cuentas );
		return $cuentas[ $ganador ] > 0 ? $ganador : ';';
	}

	/**
	 * Minúsculas, sin acentos y sin espacios de sobra.
	 *
	 * @param string $texto Texto.
	 * @return string
	 */
	public static function normalizar( $texto ) {
		$texto = strtolower( trim( (string) $texto ) );
		$texto = str_replace( array( 'á', 'é', 'í', 'ó', 'ú', 'ü', 'ñ', 'º', 'ª', 'ï', '¿' ), array( 'a', 'e', 'i', 'o', 'u', 'u', 'n', '', '', '', '' ), $texto );
		// Cabeceras con basura de codificación o de Excel («Teléfono (móvil)») siguen valiendo.
		$texto = preg_replace( '/[^a-z0-9 \-_]/u', '', $texto );
		return trim( preg_replace( '/\s+/', ' ', (string) $texto ) );
	}

	/**
	 * Importe en formato español o inglés.
	 *
	 * «1.234,56», «1,234.56», «1234.56 €», «1 234,56» → 1234.56. Null si no hay número.
	 *
	 * @param string $texto Texto.
	 * @return float|null
	 */
	public static function numero( $texto ) {
		$texto = trim( (string) $texto );
		$texto = preg_replace( '/[^0-9,.\-]/u', '', $texto );
		if ( '' === $texto || '-' === $texto ) {
			return null;
		}

		$ultima_coma  = strrpos( $texto, ',' );
		$ultimo_punto = strrpos( $texto, '.' );

		if ( false !== $ultima_coma && false !== $ultimo_punto ) {
			// El separador que aparece más a la derecha es el decimal.
			if ( $ultima_coma > $ultimo_punto ) {
				$texto = str_replace( ',', '#', $texto );
				$texto = str_replace( '.', '', $texto );
				$texto = str_replace( '#', '.', $texto );
			} else {
				$texto = str_replace( ',', '', $texto );
			}
		} elseif ( false !== $ultima_coma ) {
			// Solo comas: son miles si hay varias o si dejan exactamente tres dígitos detrás.
			$decimales = strlen( $texto ) - $ultima_coma - 1;
			$texto     = ( substr_count( $texto, ',' ) > 1 || 3 === $decimales ) ? str_replace( ',', '', $texto ) : str_replace( ',', '.', $texto );
		}

		return is_numeric( $texto ) ? (float) $texto : null;
	}

	/**
	 * Fecha en YYYY-MM-DD, aceptando 20/11/2026, 20-11-2026 y 2026-11-20.
	 *
	 * @param string $texto Texto.
	 * @return string Vacío si no es una fecha válida.
	 */
	public static function fecha( $texto ) {
		$texto = trim( (string) $texto );
		if ( '' === $texto ) {
			return '';
		}
		$texto = preg_replace( '/\s+\d{1,2}:\d{2}.*$/', '', $texto );

		if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $texto, $m ) ) {
			$anio = (int) $m[1];
			$mes  = (int) $m[2];
			$dia  = (int) $m[3];
		} elseif ( preg_match( '/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2,4})$/', $texto, $m ) ) {
			$dia  = (int) $m[1];
			$mes  = (int) $m[2];
			$anio = (int) $m[3];
			if ( $anio < 100 ) {
				$anio += 2000;
			}
		} else {
			return '';
		}

		if ( ! checkdate( $mes, $dia, $anio ) ) {
			return '';
		}

		return sprintf( '%04d-%02d-%02d', $anio, $mes, $dia );
	}

	/**
	 * Fecha y hora para las tareas. Sin hora, a las 09:00 (la hora a la que se empieza a trabajar).
	 *
	 * @param string $texto Texto.
	 * @return string|null YYYY-MM-DD HH:MM:SS, o null si no hay fecha.
	 */
	public static function fecha_hora( $texto ) {
		$texto = trim( (string) $texto );
		if ( '' === $texto ) {
			return null;
		}

		$hora = '09:00:00';
		if ( preg_match( '/(\d{1,2}):(\d{2})/', $texto, $h ) ) {
			$hora = sprintf( '%02d:%02d:00', min( 23, (int) $h[1] ), min( 59, (int) $h[2] ) );
		}

		$fecha = self::fecha( $texto );
		return '' === $fecha ? null : $fecha . ' ' . $hora;
	}

	/**
	 * Sí/no desde texto de Excel.
	 *
	 * @param string $texto Texto.
	 * @return bool
	 */
	public static function booleano( $texto ) {
		return in_array( self::normalizar( (string) $texto ), array( 'si', 's', 'yes', 'y', 'true', '1', 'x', 'hecha', 'hecho', 'done', 'completada' ), true );
	}
}
