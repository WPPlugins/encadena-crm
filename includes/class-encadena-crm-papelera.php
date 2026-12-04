<?php
/**
 * Papelera: lo borrado se guarda 30 días y se puede restaurar.
 *
 * No se marca con una columna `borrado_at` en cada tabla porque entonces habría que acordarse de
 * filtrar en todas las consultas (y un día se olvida una). Se guarda la fila entera y sus hijos en
 * JSON; restaurar es volver a insertarla, con el mismo id si sigue libre.
 *
 * @package EncadenaCRM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Papelera de contactos, oportunidades y presupuestos.
 */
class Encadena_CRM_Papelera {

	const DIAS = 30;

	/**
	 * Engancha la pantalla y las acciones.
	 */
	public static function arrancar() {
		add_action( 'admin_post_encadena_crm_papelera', array( __CLASS__, 'accion' ) );
		add_action( 'admin_init', array( __CLASS__, 'purgar_vencida' ) );
	}

	/**
	 * Guarda una entrada antes de borrar de verdad.
	 *
	 * @param string $objeto   contacto|oportunidad.
	 * @param int    $id       Id original.
	 * @param string $titulo   Cómo se llama, para el listado.
	 * @param array  $datos    Fila completa.
	 * @param array  $hijos    Lo que se borra o se desengancha con ella.
	 * @return int Id de la entrada.
	 */
	public static function guardar( $objeto, $id, $titulo, $datos, $hijos = array() ) {
		global $wpdb;
		$wpdb->insert(
			Encadena_CRM_BD::tabla( 'papelera' ),
			array(
				'objeto'     => sanitize_key( $objeto ),
				'objeto_id'  => absint( $id ),
				'titulo'     => mb_substr( wp_strip_all_tags( $titulo ), 0, 185 ),
				'datos'      => wp_json_encode( $datos, JSON_UNESCAPED_UNICODE ),
				'hijos'      => wp_json_encode( $hijos, JSON_UNESCAPED_UNICODE ),
				'user_id'    => get_current_user_id(),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%d', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Entradas sin restaurar.
	 *
	 * @return array
	 */
	public static function entradas() {
		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'papelera' );
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE restaurado_at IS NULL ORDER BY id DESC', $tabla ), ARRAY_A );
	}

	/**
	 * Cuántas hay.
	 *
	 * @return int
	 */
	public static function contar() {
		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'papelera' );
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE restaurado_at IS NULL', $tabla ) );
	}

	/**
	 * Restaura una entrada.
	 *
	 * @param int $id Id de la entrada de papelera.
	 * @return array [ok, mensaje]
	 */
	public static function restaurar( $id ) {
		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'papelera' );
		$e     = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d AND restaurado_at IS NULL", $tabla, (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $e ) {
			return array( false, __( 'That item is no longer in the trash.', 'encadena-crm' ) );
		}

		$datos = json_decode( (string) $e['datos'], true );
		$hijos = json_decode( (string) $e['hijos'], true );
		if ( ! is_array( $datos ) ) {
			return array( false, __( 'The backup of that item is damaged.', 'encadena-crm' ) );
		}

		$mapa_tablas  = array(
			'contacto'    => 'contactos',
			'oportunidad' => 'oportunidades',
			'presupuesto' => 'presupuestos',
		);
		$tabla_objeto = Encadena_CRM_BD::tabla( $mapa_tablas[ $e['objeto'] ] ?? 'contactos' );
		$id_original  = (int) $datos['id'];
		$ocupado      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE id = %d", $tabla_objeto, $id_original ) );
		$nuevo_id     = $id_original;

		// Nulos fuera: las columnas datetime con null se quedan con su valor por defecto.
		$para_insertar = array();
		foreach ( $datos as $campo => $valor ) {
			if ( 'id' === $campo ) {
				continue;
			}
			if ( null === $valor ) {
				continue;
			}
			$para_insertar[ $campo ] = $valor;
		}
		if ( $ocupado ) {
			unset( $para_insertar['id'] );
		} else {
			$para_insertar = array( 'id' => $id_original ) + $para_insertar;
		}

		$fmt = array();
		foreach ( array_keys( $para_insertar ) as $campo ) {
			$fmt[] = in_array( $campo, array( 'id', 'empresa_id', 'propietario_id', 'etapa_id', 'contacto_id', 'oportunidad_id', 'hecha', 'user_id', 'validez_dias' ), true ) ? '%d' : ( in_array( $campo, array( 'importe', 'probabilidad' ), true ) ? '%f' : '%s' );
		}

		$ok = $wpdb->insert( $tabla_objeto, $para_insertar, $fmt );
		if ( ! $ok ) {
			return array( false, /* translators: %s: database error message. */ sprintf( __( 'Could not restore it: %s', 'encadena-crm' ), $wpdb->last_error ) );
		}
		if ( ! $ocupado ) {
			$nuevo_id = $id_original;
		} elseif ( isset( $wpdb->insert_id ) ) {
			$nuevo_id = (int) $wpdb->insert_id;
		}

		// Las oportunidades del contacto vuelven a él.
		if ( 'contacto' === $e['objeto'] && ! empty( $hijos['oportunidades'] ) ) {
			foreach ( (array) $hijos['oportunidades'] as $op_id ) {
				$wpdb->update( Encadena_CRM_BD::tabla( 'oportunidades' ), array( 'contacto_id' => $nuevo_id ), array( 'id' => (int) $op_id ), array( '%d' ), array( '%d' ) );
			}
		}

		// Tareas que se borraron con él.
		if ( ! empty( $hijos['actividades'] ) ) {
			foreach ( (array) $hijos['actividades'] as $act ) {
				$fila = array();
				foreach ( $act as $campo => $valor ) {
					if ( 'id' === $campo || null === $valor ) {
						continue;
					}
					$fila[ $campo ] = $valor;
					if ( 'contacto_id' === $campo && 'contacto' === $e['objeto'] ) {
						$fila[ $campo ] = $nuevo_id;
					}
					if ( 'oportunidad_id' === $campo && 'oportunidad' === $e['objeto'] ) {
						$fila[ $campo ] = $nuevo_id;
					}
				}
				$fmt_act = array();
				foreach ( array_keys( $fila ) as $campo ) {
					$fmt_act[] = in_array( $campo, array( 'contacto_id', 'oportunidad_id', 'hecha', 'user_id' ), true ) ? '%d' : '%s';
				}
				$wpdb->insert( Encadena_CRM_BD::tabla( 'actividades' ), $fila, $fmt_act );
			}
		}

		// Eventos de la línea de tiempo.
		if ( ! empty( $hijos['eventos'] ) ) {
			foreach ( (array) $hijos['eventos'] as $ev ) {
				Encadena_CRM_BD::evento( (string) $ev['objeto'], $nuevo_id, (string) $ev['tipo'], (string) $ev['resumen'] );
			}
		}

		$wpdb->update( $tabla, array( 'restaurado_at' => current_time( 'mysql' ) ), array( 'id' => (int) $id ), array( '%s' ), array( '%d' ) );
		Encadena_CRM_BD::evento( (string) $e['objeto'], $nuevo_id, 'restaurado', /* translators: %s: item title. */ sprintf( __( 'Restored from the trash: %s', 'encadena-crm' ), $e['titulo'] ) );

		return array( true, $nuevo_id !== $id_original
			/* translators: 1: original id, 2: new id. */
			? sprintf( __( 'Restored. Id %1$d was taken: it came in as %2$d.', 'encadena-crm' ), $id_original, $nuevo_id )
			: __( 'Restored.', 'encadena-crm' ) );
	}

	/**
	 * Borra para siempre una entrada.
	 *
	 * @param int $id Id de papelera.
	 * @return bool
	 */
	public static function borrar_definitivo( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( Encadena_CRM_BD::tabla( 'papelera' ), array( 'id' => absint( $id ) ), array( '%d' ) );
	}

	/**
	 * Limpia lo que lleva más de 30 días.
	 */
	public static function purgar_vencida() {
		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'papelera' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE created_at < %s", $tabla, gmdate( 'Y-m-d H:i:s', time() - self::DIAS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Acción desde el listado.
	 */
	public static function accion() {
		if ( ! current_user_can( 'encadena_crm_editar' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'encadena-crm' ), '', array( 'response' => 403 ) );
		}
		$id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$que = isset( $_GET['que'] ) ? sanitize_key( wp_unslash( $_GET['que'] ) ) : '';
		check_admin_referer( 'encadena_crm_papelera_' . $id );

		if ( 'restaurar' === $que ) {
			$r = self::restaurar( $id );
			$aviso = $r[0] ? 'bien' : 'error';
		} elseif ( 'definitivo' === $que ) {
			self::borrar_definitivo( $id );
			$aviso = 'borrado';
		} else {
			$aviso = 'error';
		}

		wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-papelera', array( 'ecrm_aviso' => $aviso ) ) );
		exit;
	}

	/**
	 * Pantalla.
	 */
	public static function pantalla() {
		if ( ! current_user_can( 'encadena_crm_ver' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'encadena-crm' ), '', array( 'response' => 403 ) );
		}
		$entradas = self::entradas();

		Encadena_CRM_Admin::cabecera( esc_html__( 'Trash', 'encadena-crm' ), /* translators: %d: number of days items are kept. */ sprintf( __( 'Deleted items stay here for %d days and can be restored.', 'encadena-crm' ), self::DIAS ) );
		Encadena_CRM_Admin::aviso();
		?>
		<div class="ecrm-app">
			<?php if ( ! $entradas ) : ?>
				<div class="ecrm-vacio">
					<p><?php esc_html_e( 'The trash is empty.', 'encadena-crm' ); ?></p>
					<p class="ecrm-suave"><?php printf( /* translators: %d: number of days items are kept. */ esc_html__( 'When you delete a contact or an opportunity you can recover it from here for %d days.', 'encadena-crm' ), (int) self::DIAS ); ?></p>
				</div>
			<?php else : ?>
				<table class="ecrm-tabla">
					<thead><tr><th><?php esc_html_e( 'Type', 'encadena-crm' ); ?></th><th><?php esc_html_e( 'Name', 'encadena-crm' ); ?></th><th><?php esc_html_e( 'Deleted', 'encadena-crm' ); ?></th><th><?php esc_html_e( 'By', 'encadena-crm' ); ?></th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $entradas as $e ) : ?>
						<?php
						$quien = $e['user_id'] ? get_userdata( (int) $e['user_id'] ) : null;
						$tipos = array( 'contacto' => __( 'Contact', 'encadena-crm' ), 'oportunidad' => __( 'Opportunity', 'encadena-crm' ), 'presupuesto' => __( 'Quote', 'encadena-crm' ) );
						$caduca = strtotime( $e['created_at'] ) + self::DIAS * DAY_IN_SECONDS;
						?>
						<tr>
							<td><?php Encadena_CRM_Admin::pastilla( $tipos[ $e['objeto'] ] ?? $e['objeto'], 'gris' ); ?></td>
							<td><strong><?php echo esc_html( $e['titulo'] ); ?></strong></td>
							<td><?php echo esc_html( Encadena_CRM_Admin::fecha( $e['created_at'] ) ); ?>
								<span class="ecrm-suave">· <?php printf( /* translators: %d: days left before it is purged. */ esc_html__( '%d days left', 'encadena-crm' ), (int) max( 0, ceil( ( $caduca - time() ) / DAY_IN_SECONDS ) ) ); ?></span></td>
							<td><?php echo esc_html( $quien ? $quien->display_name : '—' ); ?></td>
							<td class="ecrm-acciones">
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=encadena_crm_papelera&que=restaurar&id=' . (int) $e['id'] ), 'encadena_crm_papelera_' . (int) $e['id'] ) ); ?>"><?php esc_html_e( 'Restore', 'encadena-crm' ); ?></a>
								<a class="ecrm-enlace-peligro" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=encadena_crm_papelera&que=definitivo&id=' . (int) $e['id'] ), 'encadena_crm_papelera_' . (int) $e['id'] ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete forever? This cannot be undone.', 'encadena-crm' ) ); ?>')"><?php esc_html_e( 'Delete forever', 'encadena-crm' ); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
