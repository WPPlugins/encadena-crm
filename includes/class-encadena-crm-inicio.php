<?php
/**
 * Primeros pasos: la guía de tres pasos para poner el CRM en marcha.
 *
 * No es un asistente que bloquea: es una pantalla con lo que falta por hacer, que se puede cerrar y
 * volver a abrir cuando se quiera. El progreso no se guarda a mano, se deduce de los datos: si hay
 * contactos, hay presupuestos y hay etapas propias, los pasos están hechos.
 *
 * @package EncadenaCRM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pantalla de primeros pasos y plantillas de embudo por sector.
 */
class Encadena_CRM_Inicio {

	/**
	 * Slug de la pantalla.
	 */
	const PAGINA = 'encadena-crm-inicio';

	/**
	 * Opción: la guía está oculta en el resumen.
	 */
	const OPCION = 'encadena_crm_inicio_oculto';

	/**
	 * Opción: plantilla de embudo aplicada.
	 */
	const PLANTILLA = 'encadena_crm_plantilla';

	/**
	 * Enganches.
	 */
	public static function arrancar() {
		add_action( 'admin_post_encadena_crm_plantilla', array( __CLASS__, 'aplicar_plantilla' ) );
		add_action( 'admin_post_encadena_crm_inicio_ocultar', array( __CLASS__, 'ocultar' ) );
	}

	/**
	 * Plantillas de embudo por tipo de negocio.
	 *
	 * Solo describen las etapas abiertas: las cerradas (ganada y perdida) se conservan siempre.
	 *
	 * @return array
	 */
	public static function plantillas() {
		return array(
			'oficios'   => array(
				'nombre' => __( 'Trades and refurbishment', 'encadena-crm' ),
				'para'   => __( 'Plumbing, electrical, painting, small building work.', 'encadena-crm' ),
				'etapas' => array(
					array( __( 'Enquiry received', 'encadena-crm' ), 10 ),
					array( __( 'Site visit done', 'encadena-crm' ), 30 ),
					array( __( 'Quote sent', 'encadena-crm' ), 60 ),
					array( __( 'Accepted', 'encadena-crm' ), 90 ),
				),
			),
			'gestoria'  => array(
				'nombre' => __( 'Accountancy and advisory', 'encadena-crm' ),
				'para'   => __( 'Bookkeeping, payroll, taxes and paperwork.', 'encadena-crm' ),
				'etapas' => array(
					array( __( 'Enquiry', 'encadena-crm' ), 10 ),
					array( __( 'Documents requested', 'encadena-crm' ), 30 ),
					array( __( 'Proposal sent', 'encadena-crm' ), 60 ),
					array( __( 'Accepted', 'encadena-crm' ), 90 ),
				),
			),
			'tienda'    => array(
				'nombre' => __( 'Online shop', 'encadena-crm' ),
				'para'   => __( 'For anyone selling by web, phone or WhatsApp.', 'encadena-crm' ),
				'etapas' => array(
					array( __( 'Interested', 'encadena-crm' ), 10 ),
					array( __( 'Trial or cart', 'encadena-crm' ), 35 ),
					array( __( 'Follow-up', 'encadena-crm' ), 60 ),
					array( __( 'Purchase', 'encadena-crm' ), 90 ),
				),
			),
			'freelance' => array(
				'nombre' => __( 'Freelancers and studios', 'encadena-crm' ),
				'para'   => __( 'Design, development, marketing and consulting.', 'encadena-crm' ),
				'etapas' => array(
					array( __( 'Contact', 'encadena-crm' ), 10 ),
					array( __( 'Brief', 'encadena-crm' ), 30 ),
					array( __( 'Proposal sent', 'encadena-crm' ), 55 ),
					array( __( 'Negotiation', 'encadena-crm' ), 75 ),
					array( __( 'Deal closed', 'encadena-crm' ), 95 ),
				),
			),
		);
	}

	/**
	 * Estado real de los tres pasos, leído de la base de datos.
	 *
	 * @return array{contactos:int,presupuestos:int,oportunidades:int,etapas:bool}
	 */
	public static function progreso() {
		global $wpdb;
		$contactos     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Encadena_CRM_BD::tabla( 'contactos' ) ) );
		$presupuestos  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Encadena_CRM_BD::tabla( 'presupuestos' ) ) );
		$oportunidades = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Encadena_CRM_BD::tabla( 'oportunidades' ) ) );

		$etapas = '' !== (string) get_option( self::PLANTILLA, '' ) || $oportunidades > 0;

		return array(
			'contactos'     => $contactos,
			'presupuestos'  => $presupuestos,
			'oportunidades' => $oportunidades,
			'etapas'        => $etapas,
		);
	}

	/**
	 * Cuántos de los tres pasos están hechos.
	 *
	 * @param array $progreso Salida de progreso().
	 * @return int
	 */
	public static function hechos( $progreso ) {
		return ( $progreso['contactos'] > 0 ? 1 : 0 )
			+ ( $progreso['etapas'] ? 1 : 0 )
			+ ( $progreso['presupuestos'] > 0 ? 1 : 0 );
	}

	/**
	 * Etiqueta de estado de un paso.
	 *
	 * @param bool $hecho Hecho o no.
	 * @return string
	 */
	private static function pastilla( $hecho ) {
		return $hecho
			? '<span class="ecrm-pill ecrm-pill--ok">' . esc_html__( 'Done', 'encadena-crm' ) . '</span>'
			: '<span class="ecrm-pill ecrm-pill--aviso">' . esc_html__( 'Pending', 'encadena-crm' ) . '</span>';
	}

	/**
	 * La pantalla.
	 */
	public static function pantalla() {
		if ( ! current_user_can( 'encadena_crm_ver' ) ) {
			wp_die( esc_html__( 'You do not have permission to view the CRM.', 'encadena-crm' ) );
		}

		$progreso = self::progreso();
		$hechos   = self::hechos( $progreso );
		$etapas   = Encadena_CRM_BD::etapas();
		$nombres  = array();
		foreach ( $etapas as $etapa ) {
			$nombres[] = $etapa->nombre;
		}

		echo '<div class="wrap ecrm-app">';
		Encadena_CRM_Admin::cabecera( esc_html__( 'Getting started', 'encadena-crm' ), esc_html__( 'Three things and the CRM works from today. There is no rush: come back whenever you like.', 'encadena-crm' ) );
		Encadena_CRM_Admin::aviso();
		?>

		<div class="ecrm-card">
			<div class="ecrm-card-head">
				<h2 class="ecrm-h2"><?php /* translators: %d: number of the setup step, 1 to 3. */ printf( esc_html__( 'Step %d of 3', 'encadena-crm' ), (int) min( 3, $hechos + 1 ) ); ?></h2>
				<span class="ecrm-pill <?php echo $hechos >= 3 ? 'ecrm-pill--ok' : 'ecrm-pill--gris'; ?>"><?php echo esc_html( $hechos . '/3' ); ?></span>
			</div>
			<p class="ecrm-ayuda">
				<?php if ( $hechos >= 3 ) : ?>
					<?php esc_html_e( 'Everything is ready. From here on the CRM is normal work: contacts, pipeline and quotes.', 'encadena-crm' ); ?>
				<?php else : ?>
					<?php esc_html_e( 'You do not have to do them in order or on the same day. The counter fills itself as you work.', 'encadena-crm' ); ?>
				<?php endif; ?>
			</p>
			<p class="ecrm-ayuda">
				<a class="ecrm-enlace" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=encadena_crm_inicio_ocultar' ), 'encadena_crm_inicio_ocultar' ) ); ?>"><?php esc_html_e( 'Hide this guide from the overview', 'encadena-crm' ); ?></a>
			</p>
		</div>

		<div class="ecrm-card">
			<div class="ecrm-card-head">
				<h2 class="ecrm-h2"><?php esc_html_e( '1 · Add your contacts', 'encadena-crm' ); ?></h2>
				<?php echo self::pastilla( $progreso['contactos'] > 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML propio y constante. ?>
			</div>
			<p class="ecrm-ayuda">
				<?php if ( $progreso['contactos'] > 0 ) : ?>
					<?php /* translators: %s: number of contacts, wrapped in <strong>. */ printf( esc_html__( 'You already have %s contacts in. If you are missing people, you can import another batch safely: duplicate emails are skipped, never overwritten.', 'encadena-crm' ), '<strong>' . esc_html( number_format_i18n( $progreso['contactos'] ) ) . '</strong>' ); ?>
				<?php else : ?>
					<?php esc_html_e( 'The fastest way is to upload your Excel file or address book as CSV. You can also start with three cards by hand and try it out.', 'encadena-crm' ); ?>
				<?php endif; ?>
			</p>
			<p class="ecrm-acciones">
				<a class="ecrm-btn" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'accion' => 'importar' ) ) ); ?>"><?php esc_html_e( 'Import CSV', 'encadena-crm' ); ?></a>
				<a class="ecrm-btn ecrm-btn--ghost" href="<?php echo esc_url( Encadena_CRM_CSV::url_exportar( 'contactos' ) ); ?>"><?php esc_html_e( 'Download template', 'encadena-crm' ); ?></a>
				<a class="ecrm-btn ecrm-btn--ghost" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-contactos', array( 'accion' => 'nuevo' ) ) ); ?>"><?php esc_html_e( 'Add one by hand', 'encadena-crm' ); ?></a>
			</p>
			<p class="ecrm-ayuda"><?php /* translators: %s: name of the required column, wrapped in <strong>. */ printf( esc_html__( 'Only the %s column is required. It does not matter if it comes from Excel on Windows: accents are converted automatically.', 'encadena-crm' ), '<strong>' . esc_html__( 'Name', 'encadena-crm' ) . '</strong>' ); ?></p>
		</div>

		<div class="ecrm-card">
			<div class="ecrm-card-head">
				<h2 class="ecrm-h2"><?php esc_html_e( '2 · Choose your stages', 'encadena-crm' ); ?></h2>
				<?php echo self::pastilla( $progreso['etapas'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML propio y constante. ?>
			</div>
			<p class="ecrm-ayuda">
				<?php esc_html_e( 'Right now the pipeline looks like this:', 'encadena-crm' ); ?> <span class="ecrm-fuerte"><?php echo esc_html( implode( ' → ', $nombres ) ); ?></span>.
			</p>
			<p class="ecrm-ayuda">
				<?php /* translators: %s: emphasised sentence explaining nothing is deleted. */ printf( esc_html__( 'If that is not how you sell, pick a trade and the open stages are renamed. %s: only the names, the order and the probability change.', 'encadena-crm' ), '<strong>' . esc_html__( 'Nothing is deleted and opportunities are not touched', 'encadena-crm' ) . '</strong>' ); ?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="encadena_crm_plantilla">
				<?php wp_nonce_field( 'encadena_crm_plantilla' ); ?>
				<div class="ecrm-campos">
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'Business type', 'encadena-crm' ); ?></span>
						<select class="ecrm-select" name="plantilla">
							<?php foreach ( self::plantillas() as $clave => $plantilla ) : ?>
								<option value="<?php echo esc_attr( $clave ); ?>"><?php echo esc_html( $plantilla['nombre'] . ' — ' . $plantilla['para'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
				</div>
				<div class="ecrm-acciones">
					<button class="ecrm-btn" type="submit" <?php disabled( ! current_user_can( 'encadena_crm_administrar' ) ); ?>><?php esc_html_e( 'Apply template', 'encadena-crm' ); ?></button>
					<a class="ecrm-btn ecrm-btn--ghost" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-ajustes' ) ); ?>"><?php esc_html_e( 'Edit the stages by hand', 'encadena-crm' ); ?></a>
				</div>
			</form>
		</div>

		<div class="ecrm-card">
			<div class="ecrm-card-head">
				<h2 class="ecrm-h2"><?php esc_html_e( '3 · Issue your first quote', 'encadena-crm' ); ?></h2>
				<?php echo self::pastilla( $progreso['presupuestos'] > 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML propio y constante. ?>
			</div>
			<p class="ecrm-ayuda">
				<?php if ( $progreso['presupuestos'] > 0 ) : ?>
					<?php /* translators: %s: number of quotes, wrapped in <strong>. */ printf( esc_html__( 'You have %s quotes so far. This is the step that really hooks: the client accepts from their phone and the date, the IP and the browser are recorded.', 'encadena-crm' ), '<strong>' . esc_html( number_format_i18n( $progreso['presupuestos'] ) ) . '</strong>' ); ?>
				<?php else : ?>
					<?php esc_html_e( 'This is the step that really hooks: the client opens the link, accepts from their phone and the date, the IP and the browser are recorded. Try one of your own, with no client watching.', 'encadena-crm' ); ?>
				<?php endif; ?>
			</p>
			<p class="ecrm-acciones">
				<a class="ecrm-btn" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-presupuestos', array( 'id' => 'nuevo' ) ) ); ?>"><?php echo $progreso['presupuestos'] > 0 ? esc_html__( 'Create another quote', 'encadena-crm' ) : esc_html__( 'Create the first one', 'encadena-crm' ); ?></a>
				<a class="ecrm-btn ecrm-btn--ghost" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-presupuestos' ) ); ?>"><?php esc_html_e( 'See existing quotes', 'encadena-crm' ); ?></a>
			</p>
			<p class="ecrm-ayuda"><?php esc_html_e( 'It can be sent with no account and nothing for the client to install: the link expires on its own and can be regenerated.', 'encadena-crm' ); ?></p>
		</div>

		<?php
		echo '</div>';
	}

	/**
	 * Aplica una plantilla de embudo.
	 */
	public static function aplicar_plantilla() {
		check_admin_referer( 'encadena_crm_plantilla' );

		if ( ! current_user_can( 'encadena_crm_administrar' ) ) {
			wp_die( esc_html__( 'You do not have permission to change the stages.', 'encadena-crm' ) );
		}

		$clave      = isset( $_POST['plantilla'] ) ? sanitize_key( wp_unslash( $_POST['plantilla'] ) ) : '';
		$plantillas = self::plantillas();

		if ( ! isset( $plantillas[ $clave ] ) ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( self::PAGINA, array( 'ecrm_aviso' => 'error' ) ) );
			exit;
		}

		global $wpdb;
		$tabla    = Encadena_CRM_BD::tabla( 'etapas' );
		$etapas   = Encadena_CRM_BD::etapas();
		$abiertas = array();
		foreach ( $etapas as $etapa ) {
			if ( 'abierta' === $etapa->tipo ) {
				$abiertas[] = $etapa;
			}
		}

		$colores = array( '#5d6b7c', '#12507f', '#a15c00', '#eb6029', '#7a3ea1', '#157f3d' );
		$puestas = 0;

		foreach ( $plantillas[ $clave ]['etapas'] as $indice => $definicion ) {
			$orden   = ( $indice + 1 ) * 10;
			$nombre  = sanitize_text_field( $definicion[0] );
			$prob    = max( 0, min( 100, (int) $definicion[1] ) );
			$anterior = isset( $abiertas[ $indice ] ) ? $abiertas[ $indice ] : null;

			if ( $anterior ) {
				$wpdb->update(
					$tabla,
					array(
						'nombre'       => $nombre,
						'probabilidad' => $prob,
						'orden'        => $orden,
					),
					array( 'id' => (int) $anterior->id ),
					array( '%s', '%d', '%d' ),
					array( '%d' )
				);
			} else {
				$wpdb->insert(
					$tabla,
					array(
						'nombre'       => $nombre,
						'orden'        => $orden,
						'probabilidad' => $prob,
						'color'        => $colores[ $indice % count( $colores ) ],
						'tipo'         => 'abierta',
					),
					array( '%s', '%d', '%d', '%s', '%s' )
				);
			}
			++$puestas;
		}

		// Las etapas que sobran de una plantilla anterior no se borran: se quedan detrás, sin tocar.
		$siguiente = ( $puestas + 1 ) * 10;
		foreach ( array_slice( $abiertas, $puestas ) as $sobrante ) {
			$wpdb->update( $tabla, array( 'orden' => $siguiente ), array( 'id' => (int) $sobrante->id ), array( '%d' ), array( '%d' ) );
			$siguiente += 10;
		}

		// Las cerradas van siempre al final, para que el tablero no las mezcle con las abiertas.
		$cierre = ( $siguiente + 10 );
		foreach ( $etapas as $etapa ) {
			if ( 'ganada' === $etapa->tipo || 'perdida' === $etapa->tipo ) {
				$wpdb->update( $tabla, array( 'orden' => $cierre ), array( 'id' => (int) $etapa->id ), array( '%d' ), array( '%d' ) );
				$cierre += 10;
			}
		}

		update_option( self::PLANTILLA, $clave, false );
		/* translators: %s: name of the pipeline template. */
		Encadena_CRM_BD::evento( 'empresa', 0, 'editado', sprintf( __( 'Pipeline adjusted with the "%s" template.', 'encadena-crm' ), $plantillas[ $clave ]['nombre'] ) );

		wp_safe_redirect( Encadena_CRM_Admin::url( self::PAGINA, array( 'ecrm_aviso' => 'guardado' ) ) );
		exit;
	}

	/**
	 * Oculta la guía del resumen (la pantalla sigue en el menú).
	 */
	public static function ocultar() {
		check_admin_referer( 'encadena_crm_inicio_ocultar' );

		if ( ! current_user_can( 'encadena_crm_ver' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'encadena-crm' ) );
		}

		update_option( self::OPCION, 1, false );
		wp_safe_redirect( Encadena_CRM_Admin::url( self::PAGINA, array( 'ecrm_aviso' => 'bien' ) ) );
		exit;
	}

	/**
	 * Aviso compacto para el resumen.
	 */
	public static function banner() {
		if ( get_option( self::OPCION ) ) {
			return;
		}

		$progreso = self::progreso();
		$hechos   = self::hechos( $progreso );

		if ( $hechos >= 3 ) {
			return;
		}

		/* translators: %1$d: number of setup steps still to do. */
		printf(
			'<div class="ecrm-notice"><strong>' . esc_html__( 'Getting started:', 'encadena-crm' ) . '</strong> ' . /* translators: %d: number of setup steps left. */ esc_html__( '%1$d of 3 left.', 'encadena-crm' ) . ' <a class="ecrm-enlace" href="%2$s">' . esc_html__( 'Finish setting up the CRM', 'encadena-crm' ) . '</a></div>',
			esc_html( (string) ( 3 - $hechos ) ),
			esc_url( Encadena_CRM_Admin::url( self::PAGINA ) )
		);
	}
}
