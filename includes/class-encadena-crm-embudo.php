<?php
/**
 * Módulo Embudo: tablero por etapas y oportunidades.
 *
 * @package EncadenaCRM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tablero y guardado de oportunidades.
 */
class Encadena_CRM_Embudo {

	/**
	 * Engancha las acciones.
	 */
	public static function arrancar() {
		add_action( 'admin_post_encadena_crm_oportunidad', array( __CLASS__, 'guardar' ) );
		add_action( 'admin_post_encadena_crm_oportunidad_borrar', array( __CLASS__, 'borrar' ) );
	}

	/**
	 * Pantalla: tablero o formulario.
	 */
	public static function pantalla() {
		if ( ! current_user_can( 'encadena_crm_ver' ) ) {
			wp_die( esc_html__( 'You do not have permission to view the pipeline.', 'encadena-crm' ) );
		}

		$accion = isset( $_GET['accion'] ) ? sanitize_key( wp_unslash( $_GET['accion'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo elige la ficha que se abre.

		if ( 'nueva' === $accion || ( 'editar' === $accion && $id > 0 ) ) {
			self::formulario( $id );
			return;
		}

		self::tablero();
	}

	/**
	 * Tablero por etapas.
	 */
	private static function tablero() {
		$etapas = Encadena_CRM_BD::etapas();
		$cifras = Encadena_CRM_BD::cifras_embudo();
		$vista  = ( isset( $_GET['vista'] ) && 'lista' === $_GET['vista'] ) ? 'lista' : 'tablero'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base     = Encadena_CRM_Admin::url( 'encadena-crm-embudo' );
		$yo       = get_current_user_id();
		$revision = Encadena_CRM_BD::revision_embudo();

		$subtitulo = sprintf(
			/* translators: 1: número de oportunidades, 2: importe, 3: importe ponderado. */
			_n( '%1$s open opportunity · %2$s in play · %3$s weighted', '%1$s open opportunities · %2$s in play · %3$s weighted', $cifras['n'], 'encadena-crm' ),
			number_format_i18n( $cifras['n'] ),
			Encadena_CRM_BD::dinero( $cifras['importe'] ),
			Encadena_CRM_BD::dinero( $cifras['ponderado'] )
		);

		echo '<div class="wrap ecrm-app">';
		Encadena_CRM_Admin::cabecera( esc_html__( 'Pipeline', 'encadena-crm' ), $subtitulo );
		Encadena_CRM_Admin::aviso();
		?>

		<div class="ecrm-emb" data-yo="<?php echo esc_attr( (string) $yo ); ?>" data-revision="<?php echo esc_attr( $revision ); ?>">
			<div class="ecrm-emb-barra">
				<div class="ecrm-emb-tabs" role="tablist">
					<a role="tab" class="ecrm-emb-tab <?php echo 'tablero' === $vista ? 'on' : ''; ?>" href="<?php echo esc_url( $base ); ?>" aria-selected="<?php echo 'tablero' === $vista ? 'true' : 'false'; ?>"><?php esc_html_e( 'Board', 'encadena-crm' ); ?></a>
					<a role="tab" class="ecrm-emb-tab <?php echo 'lista' === $vista ? 'on' : ''; ?>" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-embudo', array( 'vista' => 'lista' ) ) ); ?>" aria-selected="<?php echo 'lista' === $vista ? 'true' : 'false'; ?>"><?php esc_html_e( 'List', 'encadena-crm' ); ?></a>
				</div>

				<label class="ecrm-emb-buscar">
					<span class="screen-reader-text"><?php esc_html_e( 'Search opportunity', 'encadena-crm' ); ?></span>
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
					<input type="search" id="ecrm-emb-buscar" placeholder="<?php echo esc_attr__( 'Search by client or subject…', 'encadena-crm' ); ?>" autocomplete="off">
				</label>

				<label class="ecrm-emb-mias">
					<input type="checkbox" id="ecrm-emb-mias">
					<span><?php esc_html_e( 'Only mine', 'encadena-crm' ); ?></span>
				</label>

				<a class="ecrm-btn" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-embudo', array( 'accion' => 'nueva' ) ) ); ?>"><?php esc_html_e( 'New opportunity', 'encadena-crm' ); ?></a>
			</div>

			<div class="ecrm-emb-cuerpo" data-revision="<?php echo esc_attr( $revision ); ?>">
				<?php echo self::cuerpo( $vista, $cifras, $etapas ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML propio ya escapado. ?>
			</div>
		</div>
		<?php
		echo '</div>';
	}


	/**
	 * Cuerpo del embudo (cifras + tablero o lista). Se usa en la pantalla y en la actualización en vivo.
	 *
	 * @param string $vista  tablero|lista.
	 * @param array  $cifras Salida de cifras_embudo().
	 * @param array  $etapas Etapas del embudo.
	 * @return string
	 */
	private static function cuerpo( $vista, $cifras, $etapas ) {
		ob_start();
		?>
			<div class="ecrm-emb-kpis">
				<div class="ecrm-kpi">
					<span class="ecrm-kpi-k"><?php esc_html_e( 'Open pipeline', 'encadena-crm' ); ?></span>
					<strong class="ecrm-kpi-v"><?php echo esc_html( Encadena_CRM_BD::dinero( $cifras['importe'] ) ); ?></strong>
					<span class="ecrm-kpi-d"><?php /* translators: %s: number of opportunities. */ printf( esc_html( _n( '%s opportunity', '%s opportunities', (int) $cifras['n'], 'encadena-crm' ) ), esc_html( number_format_i18n( $cifras['n'] ) ) ); ?></span>
				</div>
				<div class="ecrm-kpi">
					<span class="ecrm-kpi-k"><?php esc_html_e( 'Weighted', 'encadena-crm' ); ?></span>
					<strong class="ecrm-kpi-v"><?php echo esc_html( Encadena_CRM_BD::dinero( $cifras['ponderado'] ) ); ?></strong>
					<span class="ecrm-kpi-d"><?php esc_html_e( 'by each stage probability', 'encadena-crm' ); ?></span>
				</div>
				<div class="ecrm-kpi">
					<span class="ecrm-kpi-k"><?php esc_html_e( 'Average deal', 'encadena-crm' ); ?></span>
					<strong class="ecrm-kpi-v"><?php echo esc_html( Encadena_CRM_BD::dinero( $cifras['n'] > 0 ? $cifras['importe'] / $cifras['n'] : 0 ) ); ?></strong>
					<span class="ecrm-kpi-d"><?php esc_html_e( 'across open deals', 'encadena-crm' ); ?></span>
				</div>
				<div class="ecrm-kpi <?php echo $cifras['paradas'] > 0 ? 'ecrm-kpi--aviso' : ''; ?>">
					<span class="ecrm-kpi-k"><?php esc_html_e( 'Stalled +7 days', 'encadena-crm' ); ?></span>
					<strong class="ecrm-kpi-v"><?php echo esc_html( number_format_i18n( $cifras['paradas'] ) ); ?></strong>
					<span class="ecrm-kpi-d"><?php echo $cifras['paradas'] > 0 ? esc_html__( 'not moving: review them', 'encadena-crm' ) : esc_html__( 'all moving', 'encadena-crm' ); ?></span>
				</div>
			</div>

			<?php
			if ( 'lista' === $vista ) {
				self::lista();
			} else {
				?>
				<?php $total_tarjetas = 0; $total_vista = 0.0; ?>
				<div class="ecrm-board">
					<?php foreach ( $etapas as $etapa ) : ?>
						<?php
						$tipo          = ( 'abierta' === $etapa->tipo ) ? 'abierta' : $etapa->tipo;
						$oportunidades = Encadena_CRM_BD::oportunidades_de_etapa( $etapa->id, $tipo );
						$n             = count( $oportunidades );
						$suma          = 0.0;
						foreach ( $oportunidades as $op ) {
							$suma += (float) $op->importe;
						}
						$total_tarjetas += $n;
						$total_vista    += $suma;
						?>
						<section class="ecrm-col ecrm-col--<?php echo esc_attr( $etapa->tipo ); ?>" data-etapa="<?php echo esc_attr( $etapa->id ); ?>">
							<header class="ecrm-col-head">
								<span class="ecrm-emb-punto" style="background: <?php echo esc_attr( $etapa->color ); ?>"></span>
								<h2><?php echo esc_html( $etapa->nombre ); ?></h2>
								<span class="ecrm-emb-n"><?php echo esc_html( number_format_i18n( $n ) ); ?></span>
								<span class="ecrm-emb-suma"><?php echo esc_html( Encadena_CRM_BD::dinero( $suma ) ); ?></span>
							</header>

							<div class="ecrm-col-body" data-etapa="<?php echo esc_attr( $etapa->id ); ?>">
								<?php foreach ( $oportunidades as $oportunidad ) : ?>
									<?php
									$nombre_empresa = ! empty( $oportunidad->empresa ) ? $oportunidad->empresa : $oportunidad->contacto;
									$responsable    = self::nombre_corto( (string) $oportunidad->propietario );
									$busca          = $oportunidad->titulo . ' ' . $nombre_empresa . ' ' . $oportunidad->contacto . ' ' . $responsable;
									if ( 'abierta' === $etapa->tipo ) {
										$fecha = self::chip_fecha( (string) $oportunidad->cierre_previsto );
									} else {
										$fecha = array( 'texto' => $oportunidad->cerrada_at ? date_i18n( 'j M', strtotime( $oportunidad->cerrada_at ) ) : '', 'clase' => 'ok' );
									}
									$prob = (int) $etapa->probabilidad;
									?>
									<article class="ecrm-op" draggable="true"
										data-id="<?php echo esc_attr( $oportunidad->id ); ?>"
										data-propietario="<?php echo esc_attr( (string) (int) $oportunidad->propietario_id ); ?>"
										data-importe="<?php echo esc_attr( (string) (float) $oportunidad->importe ); ?>"
										data-busca="<?php echo esc_attr( $busca ); ?>">
										<div class="ecrm-op-top">
											<a class="ecrm-op-tit" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-embudo', array( 'accion' => 'editar', 'id' => $oportunidad->id ) ) ); ?>"><?php echo esc_html( $oportunidad->titulo ); ?></a>
											<a class="ecrm-op-menu" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-embudo', array( 'accion' => 'editar', 'id' => $oportunidad->id ) ) ); ?>" title="<?php echo esc_attr__( 'Edit', 'encadena-crm' ); ?>" aria-label="<?php echo esc_attr__( 'Edit opportunity', 'encadena-crm' ); ?>">⋯</a>
										</div>
										<?php if ( '' !== trim( (string) $nombre_empresa ) ) : ?>
											<p class="ecrm-op-emp"><?php echo esc_html( $nombre_empresa ); ?></p>
										<?php endif; ?>
										<div class="ecrm-op-mid">
											<span class="ecrm-op-imp"><?php echo esc_html( Encadena_CRM_BD::dinero( $oportunidad->importe ) ); ?></span>
											<?php if ( '' !== $fecha['texto'] ) : ?>
												<span class="ecrm-emb-chip <?php echo esc_attr( $fecha['clase'] ); ?>"><?php echo esc_html( $fecha['texto'] ); ?></span>
											<?php endif; ?>
										</div>
										<div class="ecrm-op-bot">
											<?php if ( '' !== $responsable ) : ?>
												<span class="ecrm-emb-av" aria-hidden="true"><?php echo esc_html( self::iniciales( (string) $oportunidad->propietario ) ); ?></span>
												<span class="ecrm-op-per"><?php echo esc_html( $responsable ); ?></span>
											<?php endif; ?>
											<span class="ecrm-op-prob"><?php echo esc_html( number_format_i18n( $prob ) ); ?> %</span>
										</div>
										<div class="ecrm-op-barra" aria-hidden="true"><i style="width: <?php echo esc_attr( (string) $prob ); ?>%"></i></div>
									</article>
								<?php endforeach; ?>

								<?php if ( 0 === $n ) : ?>
									<p class="ecrm-col-vacio"><?php echo 'abierta' === $etapa->tipo ? esc_html__( 'No opportunities', 'encadena-crm' ) : esc_html__( 'Nothing this month', 'encadena-crm' ); ?></p>
								<?php endif; ?>

								<a class="ecrm-emb-add" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-embudo', array( 'accion' => 'nueva', 'etapa' => $etapa->id ) ) ); ?>"><?php esc_html_e( 'Add', 'encadena-crm' ); ?></a>
							</div>
						</section>
					<?php endforeach; ?>
				</div>

				<p class="ecrm-emb-pie">
					<?php esc_html_e( 'On the board:', 'encadena-crm' ); ?> <span id="ecrm-emb-visibles"><?php echo esc_html( number_format_i18n( $total_tarjetas ) ); ?></span> <?php esc_html_e( 'cards', 'encadena-crm' ); ?> ·
					<span id="ecrm-emb-suma"><?php echo esc_html( Encadena_CRM_BD::dinero( $total_vista ) ); ?></span> ·
					<?php esc_html_e( 'Date in orange: closes this week; in red: already past.', 'encadena-crm' ); ?>
					<?php esc_html_e( 'Drag a card to change its stage.', 'encadena-crm' ); ?>
				</p>
				<?php
			}
			?>
		<?php
		return ob_get_clean();
	}

	/**
	 * Fragmento para la actualización sin recargar: devuelve el HTML del cuerpo y la revisión.
	 *
	 * @return array{revision:string,html:string}
	 */
	public static function fragmento() {
		// En una petición REST (y en WP-CLI) is_admin() es false y la clase del panel no se ha cargado:
		// sin este require, el HTML del tablero peta a mitad y el endpoint devuelve 500 con medio cuerpo.
		if ( ! class_exists( 'Encadena_CRM_Admin' ) ) {
			require_once __DIR__ . '/class-encadena-crm-admin.php';
		}

		$vista = ( isset( $_GET['vista'] ) && 'lista' === $_GET['vista'] ) ? 'lista' : 'tablero'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return array(
			'revision' => Encadena_CRM_BD::revision_embudo(),
			'html'     => self::cuerpo( $vista, Encadena_CRM_BD::cifras_embudo(), Encadena_CRM_BD::etapas() ),
		);
	}

	/**
	 * Vista de lista: la misma información en tabla, para quien prefiere comparar por importe.
	 */
	private static function lista() {
		$filas = Encadena_CRM_BD::oportunidades_lista();
		?>
		<table class="widefat striped ecrm-emb-tabla">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Opportunity', 'encadena-crm' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Client', 'encadena-crm' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Stage', 'encadena-crm' ); ?></th>
					<th scope="col" class="ecrm-emb-num"><?php esc_html_e( 'Amount', 'encadena-crm' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Close date', 'encadena-crm' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Owner', 'encadena-crm' ); ?></th>
					<th scope="col" class="ecrm-emb-num"><?php esc_html_e( 'Days', 'encadena-crm' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $filas as $fila ) : ?>
					<?php
					$fecha   = self::chip_fecha( (string) $fila->cierre_previsto );
					$cliente = ! empty( $fila->empresa ) ? $fila->empresa : $fila->contacto;
					?>
					<tr data-propietario="<?php echo esc_attr( (string) (int) $fila->propietario_id ); ?>"
						data-busca="<?php echo esc_attr( $fila->titulo . ' ' . $cliente . ' ' . $fila->contacto ); ?>">
						<td><a class="ecrm-op-tit" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-embudo', array( 'accion' => 'editar', 'id' => $fila->id ) ) ); ?>"><?php echo esc_html( $fila->titulo ); ?></a></td>
						<td><?php echo esc_html( (string) $cliente ); ?></td>
						<td><span class="ecrm-emb-etapa"><i style="background: <?php echo esc_attr( $fila->etapa_color ); ?>"></i><?php echo esc_html( (string) $fila->etapa ); ?></span></td>
						<td class="ecrm-emb-num"><strong><?php echo esc_html( Encadena_CRM_BD::dinero( $fila->importe ) ); ?></strong></td>
						<td><?php if ( '' !== $fecha['texto'] ) : ?><span class="ecrm-emb-chip <?php echo esc_attr( $fecha['clase'] ); ?>"><?php echo esc_html( $fecha['texto'] ); ?></span><?php endif; ?></td>
						<td><?php echo esc_html( self::nombre_corto( (string) $fila->propietario ) ); ?></td>
						<td class="ecrm-emb-num <?php echo ( (int) $fila->dias > 7 ) ? 'ecrm-emb-dias--alto' : ''; ?>"><?php echo esc_html( number_format_i18n( (int) $fila->dias ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				<?php if ( empty( $filas ) ) : ?>
					<tr><td colspan="7"><?php esc_html_e( 'No open opportunities yet.', 'encadena-crm' ); ?></td></tr>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Fecha de cierre con su semáforo: vencida, próxima o normal.
	 *
	 * @param string $fecha YYYY-MM-DD.
	 * @return array{texto:string,clase:string}
	 */
	private static function chip_fecha( $fecha ) {
		if ( '' === $fecha ) {
			return array( 'texto' => '', 'clase' => '' );
		}
		$sello = strtotime( $fecha );
		if ( ! $sello ) {
			return array( 'texto' => '', 'clase' => '' );
		}
		$hoy   = strtotime( current_time( 'Y-m-d' ) );
		$dias  = (int) floor( ( $sello - $hoy ) / DAY_IN_SECONDS );
		$clase = '';
		if ( $dias < 0 ) {
			$clase = 'vencido';
		} elseif ( $dias <= 7 ) {
			$clase = 'urge';
		}
		return array( 'texto' => date_i18n( 'j M', $sello ), 'clase' => $clase );
	}

	/**
	 * «Laura Gómez» → «Laura», para que la tarjeta no se llene de apellidos.
	 *
	 * @param string $nombre Nombre completo.
	 * @return string
	 */
	private static function nombre_corto( $nombre ) {
		$nombre = trim( $nombre );
		if ( '' === $nombre ) {
			return '';
		}
		$partes = preg_split( '/\s+/', $nombre );
		return (string) $partes[0];
	}

	/**
	 * Iniciales para el avatar: «Laura Gómez» → «LG».
	 *
	 * @param string $nombre Nombre completo.
	 * @return string
	 */
	private static function iniciales( $nombre ) {
		$partes = preg_split( '/\s+/', trim( $nombre ) );
		$salida = '';
		foreach ( array_slice( $partes, 0, 2 ) as $parte ) {
			if ( '' !== $parte ) {
				$salida .= mb_strtoupper( mb_substr( $parte, 0, 1 ) );
			}
		}
		return $salida;
	}

	/**
	 * Alta o edición de una oportunidad.
	 *
	 * @param int $id Oportunidad; 0 para nueva.
	 */
	private static function formulario( $id ) {
		global $wpdb;
		$oportunidad = null;
		if ( $id > 0 ) {
			$oportunidad = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM  %i  WHERE id = %d', Encadena_CRM_BD::tabla( 'oportunidades' ), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( ! $oportunidad ) {
				echo '<div class="wrap ecrm-app"><div class="ecrm-notice ecrm-notice--error">' . esc_html__( 'That opportunity does not exist.', 'encadena-crm' ) . '</div></div>';
				return;
			}
		}

		$etapas = Encadena_CRM_BD::etapas();
		$etapa_def = isset( $_GET['etapa'] ) ? absint( $_GET['etapa'] ) : ( $etapas ? (int) $etapas[0]->id : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap ecrm-app">';
		Encadena_CRM_Admin::cabecera( $oportunidad ? esc_html__( 'Edit opportunity', 'encadena-crm' ) : esc_html__( 'New opportunity', 'encadena-crm' ), esc_html__( 'An opportunity is money that may come in: enter the amount and the date you think it will close.', 'encadena-crm' ) );
		Encadena_CRM_Admin::aviso();
		?>

		<form class="ecrm-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="encadena_crm_oportunidad">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
			<?php wp_nonce_field( 'encadena_crm_oportunidad_' . $id ); ?>

			<div class="ecrm-card">
				<div class="ecrm-campos">
					<label class="ecrm-campo ecrm-campo--ancho">
						<span><?php esc_html_e( 'Title *', 'encadena-crm' ); ?></span>
						<input class="ecrm-input" type="text" name="titulo" required value="<?php echo esc_attr( $oportunidad ? $oportunidad->titulo : '' ); ?>" placeholder="<?php echo esc_attr__( 'Bathroom refurbishment, restaurant website…', 'encadena-crm' ); ?>">
					</label>
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'Contact', 'encadena-crm' ); ?></span>
						<?php Encadena_CRM_Contactos::selector( 'contacto_id', $oportunidad ? (int) $oportunidad->contacto_id : 0 ); ?>
					</label>
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'Stage', 'encadena-crm' ); ?></span>
						<select class="ecrm-select" name="etapa_id">
							<?php foreach ( $etapas as $etapa ) : ?>
								<option value="<?php echo esc_attr( $etapa->id ); ?>" <?php selected( $oportunidad ? (int) $oportunidad->etapa_id : $etapa_def, (int) $etapa->id ); ?>>
									<?php echo esc_html( $etapa->nombre ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</label>
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'Amount (€)', 'encadena-crm' ); ?></span>
						<input class="ecrm-input" type="number" step="0.01" min="0" name="importe" value="<?php echo esc_attr( $oportunidad ? $oportunidad->importe : '0' ); ?>">
					</label>
					<label class="ecrm-campo">
						<span><?php esc_html_e( 'Expected close', 'encadena-crm' ); ?></span>
						<input class="ecrm-input" type="date" name="cierre_previsto" value="<?php echo esc_attr( $oportunidad && $oportunidad->cierre_previsto ? $oportunidad->cierre_previsto : '' ); ?>">
					</label>
				</div>
				<label class="ecrm-campo ecrm-campo--ancho">
					<span><?php esc_html_e( 'Notes', 'encadena-crm' ); ?></span>
					<textarea class="ecrm-input" name="notas" rows="4"><?php echo esc_textarea( $oportunidad ? $oportunidad->notas : '' ); ?></textarea>
				</label>
				<div class="ecrm-card-foot">
					<button class="ecrm-btn" type="submit"><?php echo $oportunidad ? esc_html__( 'Save changes', 'encadena-crm' ) : esc_html__( 'Create opportunity', 'encadena-crm' ); ?></button>
					<a class="ecrm-btn ecrm-btn--ghost" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-embudo' ) ); ?>"><?php esc_html_e( 'Back to the pipeline', 'encadena-crm' ); ?></a>
					<?php if ( $oportunidad && current_user_can( 'encadena_crm_administrar' ) ) : ?>
						<a class="ecrm-btn ecrm-btn--peligro" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=encadena_crm_oportunidad_borrar&id=' . (int) $oportunidad->id ), 'encadena_crm_oportunidad_borrar_' . (int) $oportunidad->id ) ); ?>"
							onclick="return confirm('<?php /* translators: %s: opportunity title. */ echo esc_js( sprintf( __( 'Delete "%s"? This cannot be undone.', 'encadena-crm' ), $oportunidad->titulo ) ); ?>');"><?php esc_html_e( 'Delete', 'encadena-crm' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		</form>
		<?php
		echo '</div>';
	}

	/**
	 * Borra una oportunidad.
	 */
	public static function borrar() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'encadena_crm_oportunidad_borrar_' . $id );

		if ( ! current_user_can( 'encadena_crm_administrar' ) ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-embudo', array( 'ecrm_aviso' => 'permiso' ) ) );
			exit;
		}

		$hecho = $id > 0 ? Encadena_CRM_BD::borrar_oportunidad( $id ) : false;

		wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-embudo', array( 'ecrm_aviso' => $hecho ? 'borrado' : 'error' ) ) );
		exit;
	}

	/**
	 * Guarda una oportunidad.
	 */
	public static function guardar() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( 'encadena_crm_oportunidad_' . $id );

		if ( ! current_user_can( 'encadena_crm_editar' ) ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-embudo', array( 'ecrm_aviso' => 'permiso' ) ) );
			exit;
		}

		$titulo = isset( $_POST['titulo'] ) ? sanitize_text_field( wp_unslash( $_POST['titulo'] ) ) : '';
		if ( '' === $titulo ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-embudo', array( 'accion' => $id ? 'editar' : 'nueva', 'id' => $id, 'ecrm_aviso' => 'error' ) ) );
			exit;
		}

		global $wpdb;
		$tabla     = Encadena_CRM_BD::tabla( 'oportunidades' );
		$ahora     = current_time( 'mysql' );
		$etapa_id  = isset( $_POST['etapa_id'] ) ? absint( $_POST['etapa_id'] ) : 0;
		$contacto  = isset( $_POST['contacto_id'] ) ? absint( $_POST['contacto_id'] ) : 0;
		$empresa   = 0;

		if ( $contacto > 0 ) {
			$empresa = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT empresa_id FROM  %i  WHERE id = %d', Encadena_CRM_BD::tabla( 'contactos' ), $contacto ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		$cierre = isset( $_POST['cierre_previsto'] ) ? sanitize_text_field( wp_unslash( $_POST['cierre_previsto'] ) ) : '';

		$datos = array(
			'titulo'          => $titulo,
			'contacto_id'     => $contacto,
			'empresa_id'      => $empresa,
			'etapa_id'        => $etapa_id,
			'importe'         => isset( $_POST['importe'] ) ? round( (float) $_POST['importe'], 2 ) : 0,
			'cierre_previsto' => '' !== $cierre ? $cierre : '',
			'notas'           => isset( $_POST['notas'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notas'] ) ) : '',
			'updated_at'      => $ahora,
		);
		$formato = array( '%s', '%d', '%d', '%d', '%f', '%s', '%s', '%s' );

		if ( $id > 0 ) {
			$wpdb->update( $tabla, $datos, array( 'id' => $id ), $formato, array( '%d' ) );
			Encadena_CRM_BD::evento( 'oportunidad', $id, 'editado', /* translators: %s: opportunity title. */ sprintf( __( 'Opportunity updated: %s', 'encadena-crm' ), $titulo ) );
			if ( $contacto > 0 ) {
				$wpdb->update( Encadena_CRM_BD::tabla( 'contactos' ), array( 'last_activity_at' => $ahora ), array( 'id' => $contacto ), array( '%s' ), array( '%d' ) );
			}
		} else {
			$datos['estado']         = 'abierta';
			$datos['propietario_id'] = get_current_user_id();
			$datos['created_at']     = $ahora;
			$formato[]               = '%s';
			$formato[]               = '%d';
			$formato[]               = '%s';
			$wpdb->insert( $tabla, $datos, $formato );
			$id = (int) $wpdb->insert_id;
			Encadena_CRM_BD::evento( 'oportunidad', $id, 'creado', /* translators: %s: opportunity title. */ sprintf( __( 'Opportunity created: %s', 'encadena-crm' ), $titulo ) );
		}

		wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-embudo', array( 'ecrm_aviso' => 'guardado' ) ) );
		exit;
	}

	/**
	 * Mueve una oportunidad de etapa. La usa el arrastre del tablero.
	 *
	 * @param int $id       Oportunidad.
	 * @param int $etapa_id Etapa destino.
	 * @return array|WP_Error
	 */
	public static function mover( $id, $etapa_id ) {
		global $wpdb;
		$oportunidad = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM  %i  WHERE id = %d', Encadena_CRM_BD::tabla( 'oportunidades' ), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! $oportunidad ) {
			return new WP_Error( 'ecrm_no_existe', __( 'That opportunity does not exist.', 'encadena-crm' ), array( 'status' => 404 ) );
		}

		$etapa = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM  %i  WHERE id = %d', Encadena_CRM_BD::tabla( 'etapas' ), $etapa_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! $etapa ) {
			return new WP_Error( 'ecrm_etapa_no_existe', __( 'That stage does not exist.', 'encadena-crm' ), array( 'status' => 404 ) );
		}

		$ahora  = current_time( 'mysql' );
		$estado = 'abierta';
		$cierre = null;
		if ( 'ganada' === $etapa->tipo ) {
			$estado = 'ganada';
			$cierre = $ahora;
		} elseif ( 'perdida' === $etapa->tipo ) {
			$estado = 'perdida';
			$cierre = $ahora;
		}

		$wpdb->update(
			Encadena_CRM_BD::tabla( 'oportunidades' ),
			array(
				'etapa_id'   => (int) $etapa->id,
				'estado'     => $estado,
				'cerrada_at' => $cierre,
				'updated_at' => $ahora,
			),
			array( 'id' => (int) $id ),
			array( '%d', '%s', '%s', '%s' ),
			array( '%d' )
		);

		Encadena_CRM_BD::evento( 'oportunidad', $id, 'etapa', sprintf( '%s → %s', $oportunidad->titulo, $etapa->nombre ) );

		return array(
			'ok'     => true,
			'etapa'  => array(
				'id'     => (int) $etapa->id,
				'nombre' => $etapa->nombre,
				'tipo'   => $etapa->tipo,
			),
			'estado' => $estado,
		);
	}
}
