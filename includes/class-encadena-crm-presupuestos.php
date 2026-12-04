<?php
/**
 * Módulo de presupuestos: cabecera, líneas, PDF con la marca y aceptación por enlace.
 *
 * El cliente abre un enlace con token, ve el presupuesto y lo acepta o lo rechaza sin cuenta.
 * Al aceptar se guarda fecha, IP y navegador, la oportunidad pasa a ganada y queda el evento.
 *
 * @package EncadenaCRM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Presupuestos.
 */
class Encadena_CRM_Presupuestos {

	const ESTADOS = array(
		'borrador'  => 'draft',
		'enviado'   => 'sent',
		'aceptado'  => 'accepted',
		'rechazado' => 'declined',
		'caducado'  => 'expired',
	);

	/**
	 * Etiqueta traducible de un estado.
	 *
	 * @param string $estado Clave del estado.
	 * @return string
	 */
	public static function etiqueta( $estado ) {
		$mapa = array(
			'borrador'  => __( 'Draft', 'encadena-crm' ),
			'enviado'   => __( 'Sent', 'encadena-crm' ),
			'aceptado'  => __( 'Accepted', 'encadena-crm' ),
			'rechazado' => __( 'Declined', 'encadena-crm' ),
			'caducado'  => __( 'Expired', 'encadena-crm' ),
		);

		return $mapa[ $estado ] ?? $estado;
	}

	/**
	 * Engancha acciones y la vista pública.
	 */
	public static function arrancar() {
		// La vista pública y el listado usan los ayudantes de formato del PDF (dinero, fecha).
		if ( ! class_exists( 'Encadena_CRM_PDF' ) ) {
			require_once __DIR__ . '/class-encadena-crm-pdf.php';
		}
		add_action( 'admin_post_encadena_crm_presupuesto', array( __CLASS__, 'guardar' ) );
		add_action( 'admin_post_encadena_crm_presupuesto_accion', array( __CLASS__, 'accion' ) );
		add_action( 'admin_post_encadena_crm_presupuesto_pdf', array( __CLASS__, 'pdf' ) );
		add_action( 'template_redirect', array( __CLASS__, 'vista_publica' ) );
	}

	/* ── Datos ──────────────────────────────────────────────────────────── */

	/**
	 * Un presupuesto con sus líneas.
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public static function obtener( $id ) {
		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'presupuestos' );
		$fila  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $tabla, (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $fila ) {
			return null;
		}
		$fila['lineas'] = self::lineas( (int) $id );
		return $fila;
	}

	/**
	 * Líneas de un presupuesto.
	 *
	 * @param int $id Id del presupuesto.
	 * @return array
	 */
	public static function lineas( $id ) {
		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'presupuesto_lineas' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE presupuesto_id = %d ORDER BY orden ASC, id ASC", $tabla, (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Listado con el nombre del cliente resuelto.
	 *
	 * @param string $estado Filtro por estado ('' = todos).
	 * @return array
	 */
	public static function listado( $estado = '' ) {
		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'presupuestos' );
		$con   = Encadena_CRM_BD::tabla( 'contactos' );
		$emp   = Encadena_CRM_BD::tabla( 'empresas' );

		if ( $estado && isset( self::ESTADOS[ $estado ] ) ) {
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.*, c.nombre AS contacto_nombre, c.apellidos AS contacto_apellidos, e.nombre AS empresa_nombre
					FROM %i p
					LEFT JOIN %i c ON c.id = p.contacto_id
					LEFT JOIN %i e ON e.id = p.empresa_id
					WHERE p.estado = %s ORDER BY p.id DESC",
					$tabla,
					$con,
					$emp,
					$estado
				),
				ARRAY_A
			);
		}

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.*, c.nombre AS contacto_nombre, c.apellidos AS contacto_apellidos, e.nombre AS empresa_nombre
				FROM %i p
				LEFT JOIN %i c ON c.id = p.contacto_id
				LEFT JOIN %i e ON e.id = p.empresa_id
				ORDER BY p.id DESC",
				$tabla,
				$con,
				$emp
			),
			ARRAY_A
		);
	}

	/**
	 * Siguiente número del año: P-2026-0007.
	 *
	 * @return string
	 */
	public static function siguiente_numero() {
		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'presupuestos' );
		$anyo  = (int) current_time( 'Y' );
		$n     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE numero LIKE %s", $tabla, 'P-' . $anyo . '-%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return sprintf( 'P-%d-%04d', $anyo, $n + 1 );
	}

	/**
	 * Calcula bases, cuotas y total de un conjunto de líneas.
	 *
	 * @param array $lineas Líneas con cantidad, precio e iva.
	 * @return array [subtotal, total_iva, total, cuotas]
	 */
	public static function calcular( $lineas ) {
		$subtotal = 0.0;
		$cuotas   = array();
		foreach ( (array) $lineas as $l ) {
			$base     = round( (float) $l['cantidad'] * (float) $l['precio'], 2 );
			$tipo     = round( (float) $l['iva'], 2 );
			// Clave de texto: un float como clave de array se convierte a entero y
			// dos tipos distintos (21 y 21,5) acabarían sumados en el mismo cajón.
			$clave     = (string) $tipo;
			$subtotal += $base;
			if ( ! isset( $cuotas[ $clave ] ) ) {
				$cuotas[ $clave ] = 0.0;
			}
			$cuotas[ $clave ] += round( $base * $tipo / 100, 2 );
		}
		return array(
			'subtotal'  => round( $subtotal, 2 ),
			'total_iva' => round( array_sum( $cuotas ), 2 ),
			'total'     => round( $subtotal + array_sum( $cuotas ), 2 ),
			'cuotas'    => $cuotas,
		);
	}

	/**
	 * Cliente del presupuesto, listo para el PDF y la vista pública.
	 *
	 * @param array $p Fila.
	 * @return array
	 */
	public static function cliente( $p ) {
		global $wpdb;
		$salida = array(
			'razon'    => '',
			'nif'      => '',
			'email'    => '',
			'telefono' => '',
		);
		if ( ! empty( $p['empresa_id'] ) ) {
			$e = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM  %i  WHERE id = %d', Encadena_CRM_BD::tabla( 'empresas' ), (int) $p['empresa_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( $e ) {
				$salida['razon'] = $e['nombre'];
				$salida['nif']   = $e['nif'];
			}
		}
		if ( ! empty( $p['contacto_id'] ) ) {
			$c = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM  %i  WHERE id = %d', Encadena_CRM_BD::tabla( 'contactos' ), (int) $p['contacto_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( $c ) {
				$nombre = trim( $c['nombre'] . ' ' . $c['apellidos'] );
				if ( '' === $salida['razon'] ) {
					$salida['razon'] = $nombre;
				} else {
					$salida['razon'] .= ' · ' . $nombre;
				}
				$salida['email']    = $c['email'];
				$salida['telefono'] = $c['telefono'];
			}
		}
		if ( '' === $salida['razon'] ) {
			$salida['razon'] = __( 'Client not assigned', 'encadena-crm' );
		}
		return $salida;
	}

	/**
	 * Enlace público del presupuesto.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function enlace( $token ) {
		return add_query_arg( 'encadena_presupuesto', rawurlencode( $token ), home_url( '/' ) );
	}

	/* ── Guardar ────────────────────────────────────────────────────────── */

	/**
	 * Guarda cabecera y líneas.
	 */
	public static function guardar() {
		if ( ! current_user_can( 'encadena_crm_editar' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'encadena-crm' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'encadena_crm_presupuesto' );

		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'presupuestos' );
		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		$titulo = isset( $_POST['titulo'] ) ? sanitize_text_field( wp_unslash( $_POST['titulo'] ) ) : '';
		if ( '' === $titulo ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-presupuestos', array( 'id' => $id ? $id : false, 'ecrm_aviso' => 'error' ) ) );
			exit;
		}

		$lineas = self::lineas_de_post();
		if ( ! $lineas ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-presupuestos', array( 'id' => $id ? $id : false, 'ecrm_aviso' => 'error' ) ) );
			exit;
		}
		$tot = self::calcular( $lineas );

		$datos = array(
			'titulo'         => $titulo,
			'oportunidad_id' => isset( $_POST['oportunidad_id'] ) ? absint( $_POST['oportunidad_id'] ) : 0,
			'contacto_id'    => isset( $_POST['contacto_id'] ) ? absint( $_POST['contacto_id'] ) : 0,
			'empresa_id'     => isset( $_POST['empresa_id'] ) ? absint( $_POST['empresa_id'] ) : 0,
			'fecha'          => isset( $_POST['fecha'] ) ? sanitize_text_field( wp_unslash( $_POST['fecha'] ) ) : current_time( 'Y-m-d' ),
			'validez_dias'   => isset( $_POST['validez_dias'] ) ? max( 1, absint( $_POST['validez_dias'] ) ) : 30,
			'iva'            => isset( $_POST['iva'] ) ? max( 0, min( 100, round( (float) sanitize_text_field( wp_unslash( $_POST['iva'] ) ), 2 ) ) ) : 21,
			'notas'          => isset( $_POST['notas'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notas'] ) ) : '',
			'condiciones'    => isset( $_POST['condiciones'] ) ? sanitize_textarea_field( wp_unslash( $_POST['condiciones'] ) ) : '',
			'subtotal'       => $tot['subtotal'],
			'total_iva'      => $tot['total_iva'],
			'total'          => $tot['total'],
			'updated_at'     => current_time( 'mysql' ),
		);
		$fmt = array( '%s', '%d', '%d', '%d', '%s', '%d', '%f', '%s', '%s', '%f', '%f', '%f', '%s' );

		if ( $id ) {
			$wpdb->update( $tabla, $datos, array( 'id' => $id ), $fmt, array( '%d' ) );
			Encadena_CRM_BD::evento( 'presupuesto', $id, 'editado', /* translators: %s: quote title. */ sprintf( __( 'Quote updated: %s', 'encadena-crm' ), $titulo ) );
		} else {
			$datos['numero']     = self::siguiente_numero();
			$datos['estado']     = 'borrador';
			$datos['user_id']    = get_current_user_id();
			$datos['created_at'] = current_time( 'mysql' );
			$fmt[]               = '%s';
			$fmt[]               = '%s';
			$fmt[]               = '%d';
			$fmt[]               = '%s';
			$wpdb->insert( $tabla, $datos, $fmt );
			$id = (int) $wpdb->insert_id;
			Encadena_CRM_BD::evento( 'presupuesto', $id, 'creado', /* translators: %s: quote title. */ sprintf( __( 'Quote created: %s', 'encadena-crm' ), $titulo ) );
		}

		// Las líneas se reemplazan enteras: es un documento, no un histórico.
		$tabla_l = Encadena_CRM_BD::tabla( 'presupuesto_lineas' );
		$wpdb->delete( $tabla_l, array( 'presupuesto_id' => $id ), array( '%d' ) );
		$orden = 0;
		foreach ( $lineas as $l ) {
			$wpdb->insert(
				$tabla_l,
				array(
					'presupuesto_id' => $id,
					'concepto'       => $l['concepto'],
					'detalle'        => $l['detalle'],
					'cantidad'       => $l['cantidad'],
					'precio'         => $l['precio'],
					'iva'            => $l['iva'],
					'orden'          => $orden++,
				),
				array( '%d', '%s', '%s', '%f', '%f', '%f', '%d' )
			);
		}

		wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-presupuestos', array( 'id' => $id, 'ecrm_aviso' => 'guardado' ) ) );
		exit;
	}

	/**
	 * Líneas limpias desde el POST.
	 *
	 * @return array
	 */
	private static function lineas_de_post() {
		$entrada = isset( $_POST['linea'] ) ? (array) wp_unslash( $_POST['linea'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- el nonce se comprueba en guardar() antes de llegar aquí.
		$salida  = array();
		$total   = count( (array) ( $entrada['concepto'] ?? array() ) );
		for ( $i = 0; $i < $total; $i++ ) {
			$concepto = sanitize_text_field( $entrada['concepto'][ $i ] ?? '' );
			if ( '' === $concepto ) {
				continue;
			}
			$salida[] = array(
				'concepto' => $concepto,
				'detalle'  => sanitize_textarea_field( $entrada['detalle'][ $i ] ?? '' ),
				'cantidad' => max( 0, round( (float) str_replace( ',', '.', (string) ( $entrada['cantidad'][ $i ] ?? 1 ) ), 2 ) ),
				'precio'   => round( (float) str_replace( ',', '.', (string) ( $entrada['precio'][ $i ] ?? 0 ) ), 2 ),
				'iva'      => round( (float) str_replace( ',', '.', (string) ( $entrada['iva'][ $i ] ?? 21 ) ), 2 ),
			);
		}
		return $salida;
	}

	/* ── Acciones ───────────────────────────────────────────────────────── */

	/**
	 * Enviar (crea token), aceptar a mano, rechazar o borrar.
	 */
	public static function accion() {
		if ( ! current_user_can( 'encadena_crm_editar' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'encadena-crm' ), '', array( 'response' => 403 ) );
		}
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$que    = isset( $_GET['que'] ) ? sanitize_key( wp_unslash( $_GET['que'] ) ) : '';
		check_admin_referer( 'encadena_crm_presupuesto_accion_' . $id );

		$p = self::obtener( $id );
		if ( ! $p ) {
			wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-presupuestos', array( 'ecrm_aviso' => 'error' ) ) );
			exit;
		}

		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'presupuestos' );

		switch ( $que ) {
			case 'enviar':
				$token = bin2hex( random_bytes( 24 ) );
				$wpdb->update(
					$tabla,
					array(
						'estado'       => 'enviado',
						'token'        => $token,
						'token_caduca' => gmdate( 'Y-m-d H:i:s', time() + ( (int) $p['validez_dias'] * DAY_IN_SECONDS ) ),
						'enviado_at'   => current_time( 'mysql' ),
						'updated_at'   => current_time( 'mysql' ),
					),
					array( 'id' => $id ),
					array( '%s', '%s', '%s', '%s', '%s' ),
					array( '%d' )
				);
				Encadena_CRM_BD::evento( 'presupuesto', $id, 'enviado', /* translators: %s: quote number. */ sprintf( __( 'Quote sent to the client: %s', 'encadena-crm' ), $p['numero'] ) );
				break;

			case 'aceptado':
				self::marcar_aceptado( $p, __( 'recorded by hand by the team', 'encadena-crm' ) );
				break;

			case 'rechazado':
				$wpdb->update( $tabla, array( 'estado' => 'rechazado', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) );
				Encadena_CRM_BD::evento( 'presupuesto', $id, 'rechazado', /* translators: %s: quote number. */ sprintf( __( 'Quote declined: %s', 'encadena-crm' ), $p['numero'] ) );
				break;

			case 'borrador':
				$wpdb->update( $tabla, array( 'estado' => 'borrador', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) );
				break;

			case 'borrar':
				$wpdb->delete( Encadena_CRM_BD::tabla( 'presupuesto_lineas' ), array( 'presupuesto_id' => $id ), array( '%d' ) );
				$wpdb->delete( $tabla, array( 'id' => $id ), array( '%d' ) );
				Encadena_CRM_BD::evento( 'presupuesto', $id, 'borrado', /* translators: %s: quote number. */ sprintf( __( 'Quote deleted: %s', 'encadena-crm' ), $p['numero'] ) );
				wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-presupuestos', array( 'ecrm_aviso' => 'borrado' ) ) );
				exit;
		}

		wp_safe_redirect( Encadena_CRM_Admin::url( 'encadena-crm-presupuestos', array( 'id' => $id, 'ecrm_aviso' => 'bien' ) ) );
		exit;
	}

	/**
	 * Marca aceptado y arrastra la oportunidad a ganada.
	 *
	 * @param array  $p     Presupuesto.
	 * @param string $nota  Origen de la aceptación.
	 */
	private static function marcar_aceptado( $p, $nota = '' ) {
		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'presupuestos' );
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ua    = isset( $_SERVER['HTTP_USER_AGENT'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 180 ) : '';

		$wpdb->update(
			$tabla,
			array(
				'estado'      => 'aceptado',
				'aceptado_at' => current_time( 'mysql' ),
				'aceptado_ip' => $ip,
				'aceptado_ua' => $ua,
				'updated_at'  => current_time( 'mysql' ),
			),
			array( 'id' => (int) $p['id'] ),
			array( '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		Encadena_CRM_BD::evento(
			'presupuesto',
			(int) $p['id'],
			'aceptado',
			/* translators: 1: how it was accepted, 2: quote number, 3: amount. */
			sprintf( __( 'Quote accepted %1$s: %2$s · %3$s', 'encadena-crm' ), $nota ? '(' . $nota . ')' : '', $p['numero'], Encadena_CRM_BD::dinero( $p['total'] ) )
		);

		if ( ! empty( $p['oportunidad_id'] ) ) {
			$tabla_op = Encadena_CRM_BD::tabla( 'oportunidades' );
			$etapa    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM  %i  WHERE tipo = 'ganada' ORDER BY orden ASC LIMIT 1", Encadena_CRM_BD::tabla( 'etapas' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$datos    = array(
				'estado'     => 'ganada',
				'importe'    => round( (float) $p['total'], 2 ),
				'cerrada_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			);
			$fmt      = array( '%s', '%f', '%s', '%s' );
			if ( $etapa ) {
				$datos['etapa_id'] = (int) $etapa;
				$fmt[]             = '%d';
			}
			$wpdb->update( $tabla_op, $datos, array( 'id' => (int) $p['oportunidad_id'] ), $fmt, array( '%d' ) );
			Encadena_CRM_BD::evento( 'oportunidad', (int) $p['oportunidad_id'], 'ganada', /* translators: %s: quote number. */ sprintf( __( 'Won through acceptance of quote %s', 'encadena-crm' ), $p['numero'] ) );
		}
	}

	/* ── Vista pública ──────────────────────────────────────────────────── */

	/**
	 * Sirve el presupuesto al cliente por su token y recoge la respuesta.
	 *
	 * El enlace lo abre el cliente, que no tiene cuenta: no hay usuario al que atar un nonce,
	 * así que la credencial es el token aleatorio de un solo presupuesto (el mismo modelo que
	 * el enlace de restablecer contraseña de WordPress). Por eso la entrada no se usa tal
	 * cual: se exige la forma exacta que genera el plugin antes de tocar la base de datos, y
	 * esta lectura no escribe nada. Los cambios de estado van por POST con nonce atado al
	 * token, y todas las acciones del escritorio por nonce + capacidad.
	 */
	public static function vista_publica() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- el enlace es anónimo: el token es la credencial y se valida por forma dos líneas más abajo.
		if ( empty( $_GET['encadena_presupuesto'] ) || ! is_string( $_GET['encadena_presupuesto'] ) ) {
			return;
		}
		// 48 caracteres hexadecimales en minúscula: lo único que escribe `enviar`. Cualquier
		// otra cosa (una ruta, SQL, HTML, un array) se queda fuera sin llegar a la consulta.
		$token = (string) wp_unslash( $_GET['encadena_presupuesto'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se valida por forma justo aquí.
		if ( ! preg_match( '/^[a-f0-9]{48}$/', $token ) ) {
			self::enlace_invalido();
		}

		global $wpdb;
		$tabla = Encadena_CRM_BD::tabla( 'presupuestos' );
		$p     = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE token = %s", $tabla, $token ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $p ) {
			self::enlace_invalido();
		}

		// La caducidad manda sobre el estado: con el enlace vencido no se pinta nada del
		// presupuesto (ni líneas, ni importes, ni notas, ni condiciones), esté aceptado,
		// rechazado o pendiente. Se calcula aquí; la página pública no escribe en la base.
		if ( self::caducado( $p ) ) {
			self::pagina(
				sprintf( /* translators: %s: quote number. */ __( 'Quote %s', 'encadena-crm' ), $p['numero'] ),
				'<div class="ecrm-pub-aviso"><strong>' . esc_html__( 'This quote has expired.', 'encadena-crm' ) . '</strong> ' . esc_html__( 'Ask us for a new one and we will update it.', 'encadena-crm' ) . '</div>',
				410
			);
		}

		// El enlace nace al enviar el presupuesto y muere si vuelve a borrador: un borrador
		// nunca se sirve por la calle, ni siquiera con su token.
		if ( ! in_array( $p['estado'], array( 'enviado', 'aceptado', 'rechazado' ), true ) ) {
			self::enlace_invalido();
		}

		$mensaje = '';
		$error   = '';
		if ( isset( $_POST['ecrm_respuesta'] ) ) {
			// Nonce atado al token: la credencial sigue siendo el token, el nonce impide
			// que un tercero fuerce la respuesta desde otra web (CSRF).
			$nonce = isset( $_POST['ecrm_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ecrm_nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'encadena_crm_respuesta_' . $p['token'] ) ) {
				$error = __( 'We could not confirm that the form came from this page. Reload the link and try again.', 'encadena-crm' );
			} else {
				$respuesta = sanitize_key( wp_unslash( $_POST['ecrm_respuesta'] ) );
				if ( 'aceptar' === $respuesta && in_array( $p['estado'], array( 'enviado', 'aceptado' ), true ) ) {
					if ( 'aceptado' !== $p['estado'] ) {
						self::marcar_aceptado( $p, __( 'from the public link', 'encadena-crm' ) );
						$p = self::obtener( (int) $p['id'] );
					}
					$mensaje = 'aceptado';
				} elseif ( 'rechazar' === $respuesta && 'enviado' === $p['estado'] ) {
					$wpdb->update( $tabla, array( 'estado' => 'rechazado', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $p['id'] ), array( '%s', '%s' ), array( '%d' ) );
					Encadena_CRM_BD::evento( 'presupuesto', (int) $p['id'], 'rechazado', /* translators: %s: quote number. */ sprintf( __( 'The client declined quote %s', 'encadena-crm' ), $p['numero'] ) );
					$p['estado'] = 'rechazado';
					$mensaje     = 'rechazado';
				}
			}
		}

		$p['lineas']  = self::lineas( (int) $p['id'] );
		$cliente      = self::cliente( $p );
		$tot          = self::calcular( $p['lineas'] );
		$bloqueado    = 'enviado' !== $p['estado'];

		$html  = '<p class="ecrm-pub-cliente">' . esc_html( $cliente['razon'] ) . '</p>';
		if ( '' !== $error ) {
			$html .= '<div class="ecrm-pub-aviso"><strong>' . esc_html__( 'Action not completed.', 'encadena-crm' ) . '</strong> ' . esc_html( $error ) . '</div>';
		}
		$html .= '<p class="ecrm-pub-p">' . esc_html__( 'Quote', 'encadena-crm' ) . ' <strong>' . esc_html( $p['numero'] ) . '</strong> · ' . esc_html( Encadena_CRM_PDF::fecha_es( $p['fecha'] ) ) . ' · ' . sprintf( /* translators: %d: number of days the quote is valid. */ esc_html__( 'valid %d days', 'encadena-crm' ), (int) $p['validez_dias'] ) . '</p>';
		if ( '' !== (string) $p['titulo'] ) {
			$html .= '<h2 class="ecrm-pub-objeto">' . esc_html( $p['titulo'] ) . '</h2>';
		}

		if ( 'aceptado' === $mensaje || 'aceptado' === $p['estado'] ) {
			$html .= '<div class="ecrm-pub-aviso ecrm-pub-aviso--ok"><strong>' . esc_html__( 'Quote accepted.', 'encadena-crm' ) . '</strong> ' . esc_html__( 'Thank you: it is recorded with the date', 'encadena-crm' )
				. ( ! empty( $p['aceptado_at'] ) ? ' ' . esc_html( Encadena_CRM_PDF::fecha_es( $p['aceptado_at'] ) ) : '' )
				. '. ' . esc_html__( 'We will be in touch to get started.', 'encadena-crm' ) . '</div>';
		} elseif ( 'rechazado' === $p['estado'] ) {
			$html .= '<div class="ecrm-pub-aviso"><strong>' . esc_html__( 'Quote declined.', 'encadena-crm' ) . '</strong> ' . esc_html__( 'If you like, write to us and we will look at it again.', 'encadena-crm' ) . '</div>';
		}

		$html .= '<table class="ecrm-pub-tabla"><thead><tr><th>' . esc_html__( 'Item', 'encadena-crm' ) . '</th><th>' . esc_html__( 'Qty', 'encadena-crm' ) . '</th><th class="num">' . esc_html__( 'Price', 'encadena-crm' ) . '</th><th class="num">' . esc_html__( 'VAT', 'encadena-crm' ) . '</th><th class="num">' . esc_html__( 'Amount', 'encadena-crm' ) . '</th></tr></thead><tbody>';
		foreach ( $p['lineas'] as $l ) {
			$html .= '<tr><td><strong>' . esc_html( $l['concepto'] ) . '</strong>'
				. ( ! empty( $l['detalle'] ) ? '<br><span class="ecrm-pub-det">' . esc_html( $l['detalle'] ) . '</span>' : '' )
				. '</td><td>' . esc_html( Encadena_CRM_PDF::numero( $l['cantidad'] ) ) . '</td>'
				. '<td class="num">' . esc_html( Encadena_CRM_PDF::dinero( $l['precio'] ) ) . ' €</td>'
				. '<td class="num">' . esc_html( Encadena_CRM_PDF::numero( $l['iva'] ) ) . ' %</td>'
				. '<td class="num">' . esc_html( Encadena_CRM_PDF::dinero( (float) $l['cantidad'] * (float) $l['precio'] ) ) . ' €</td></tr>';
		}
		$html .= '</tbody></table>';

		$html .= '<div class="ecrm-pub-totales">';
		$html .= '<div><span>' . esc_html__( 'Tax base', 'encadena-crm' ) . '</span><b>' . esc_html( Encadena_CRM_PDF::dinero( $tot['subtotal'] ) ) . ' €</b></div>';
		foreach ( $tot['cuotas'] as $tipo => $cuota ) {
			$html .= '<div><span>' . esc_html__( 'VAT', 'encadena-crm' ) . ' ' . esc_html( Encadena_CRM_PDF::numero( $tipo ) ) . ' %</span><b>' . esc_html( Encadena_CRM_PDF::dinero( $cuota ) ) . ' €</b></div>';
		}
		$html .= '<div class="ecrm-pub-total"><span>' . esc_html__( 'Total', 'encadena-crm' ) . '</span><b>' . esc_html( Encadena_CRM_PDF::dinero( $tot['total'] ) ) . ' €</b></div>';
		$html .= '</div>';

		if ( ! empty( $p['notas'] ) ) {
			$html .= '<h3 class="ecrm-pub-h3">' . esc_html__( 'Notes', 'encadena-crm' ) . '</h3><p class="ecrm-pub-p">' . nl2br( esc_html( $p['notas'] ) ) . '</p>';
		}
		if ( ! empty( $p['condiciones'] ) ) {
			$html .= '<h3 class="ecrm-pub-h3">' . esc_html__( 'Terms', 'encadena-crm' ) . '</h3><p class="ecrm-pub-p">' . nl2br( esc_html( $p['condiciones'] ) ) . '</p>';
		}

		if ( ! $bloqueado ) {
			$html .= '<form method="post" class="ecrm-pub-acciones">'
				. wp_nonce_field( 'encadena_crm_respuesta_' . $p['token'], 'ecrm_nonce', true, false )
				. '<button type="submit" name="ecrm_respuesta" value="aceptar" class="ecrm-pub-btn">' . esc_html__( 'Accept quote', 'encadena-crm' ) . '</button>'
				. '<button type="submit" name="ecrm_respuesta" value="rechazar" class="ecrm-pub-btn ecrm-pub-btn--gris">' . esc_html__( 'Not for me', 'encadena-crm' ) . '</button>'
				. '</form>'
				. '<p class="ecrm-pub-legal">' . esc_html__( 'On acceptance, the date, the IP and the browser you use are stored as proof of the agreement.', 'encadena-crm' ) . '</p>';
		}

		self::pagina( sprintf( /* translators: %s: quote number. */ __( 'Quote %s', 'encadena-crm' ), $p['numero'] ), $html, 200 );
	}

	/**
	 * ¿El enlace de este presupuesto ha vencido?
	 *
	 * Se calcula, no se guarda: la página pública no escribe en la base de datos.
	 *
	 * Un presupuesto enviado antes de que existiera `token_caduca` no se queda con el
	 * enlace vivo para siempre: vence a los días de validez que tenía al salir. Y si ni
	 * siquiera hay fecha de envío, no hay manera de saber que sigue vigente, así que se
	 * cierra: ante la duda, sin datos sensibles.
	 *
	 * @param array $p Presupuesto.
	 * @return bool
	 */
	private static function caducado( $p ) {
		if ( 'caducado' === $p['estado'] ) {
			return true;
		}
		$vence = null;
		if ( ! empty( $p['token_caduca'] ) ) {
			$vence = strtotime( (string) $p['token_caduca'] );
		} elseif ( ! empty( $p['enviado_at'] ) ) {
			// `enviado_at` se guarda en hora local; se pasa a GMT para comparar con time().
			$vence = strtotime( get_gmt_from_date( (string) $p['enviado_at'] ) ) + (int) $p['validez_dias'] * DAY_IN_SECONDS;
		}
		return null === $vence || $vence < time();
	}

	/**
	 * Página 404 del enlace: ni confirma ni desmiente qué presupuesto había.
	 */
	private static function enlace_invalido() {
		self::pagina( esc_html__( 'Quote not found', 'encadena-crm' ), '<p class="ecrm-pub-p">' . esc_html__( 'This link does not match any quote. It may have been copied incompletely.', 'encadena-crm' ) . '</p>', 404 );
	}

	/**
	 * Pinta una página pública limpia (sin el tema) y termina.
	 *
	 * @param string $titulo Título.
	 * @param string $cuerpo HTML ya escapado.
	 * @param int    $estado Código HTTP.
	 */
	private static function pagina( $titulo, $cuerpo, $estado = 200 ) {
		status_header( $estado );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=utf-8' );

		wp_register_style( 'encadena-crm-publico', false, array(), ENCADENA_CRM_VERSION );
		wp_enqueue_style( 'encadena-crm-publico' );
		wp_add_inline_style( 'encadena-crm-publico', self::css_publico() );
		?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html( $titulo ); ?></title>
<?php wp_print_styles( array( 'encadena-crm-publico' ) ); ?>
</head>
<body>
<div class="ecrm-pub-cab"><div class="n">ENCADENA · CRM</div><div class="p"><?php echo esc_html( $titulo ); ?></div></div>
<main class="ecrm-pub"><?php echo $cuerpo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado al construirlo. ?></main>
</body>
</html>
		<?php
		exit;
	}

	/* ── PDF ────────────────────────────────────────────────────────────── */

	/**
	 * Descarga el PDF del presupuesto.
	 */
	public static function pdf() {
		if ( ! current_user_can( 'encadena_crm_ver' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'encadena-crm' ), '', array( 'response' => 403 ) );
		}
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'encadena_crm_pdf_' . $id );

		$p = self::obtener( $id );
		if ( ! $p ) {
			wp_die( esc_html__( 'That quote does not exist.', 'encadena-crm' ), '', array( 'response' => 404 ) );
		}

		require_once __DIR__ . '/class-encadena-crm-pdf.php';
		$bytes = Encadena_CRM_PDF::presupuesto(
			$p,
			$p['lineas'],
			self::cliente( $p ),
			array(
				'titulo'      => $p['titulo'],
				'notas'       => $p['notas'],
				'condiciones' => $p['condiciones'],
				'aceptado_at' => $p['aceptado_at'],
				'aceptado_ip' => $p['aceptado_ip'],
			)
		);

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="presupuesto-' . sanitize_file_name( $p['numero'] ) . '.pdf"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PDF binario.
		exit;
	}

	/* ── Pantalla ───────────────────────────────────────────────────────── */

	/**
	 * Listado o editor.
	 */
	public static function pantalla() {
		if ( ! current_user_can( 'encadena_crm_ver' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'encadena-crm' ), '', array( 'response' => 403 ) );
		}
		self::marcar_caducados();
		// El botón «Nuevo presupuesto» llega con id=nuevo. Se lee en crudo porque absint()
		// lo convertía en 0 y devolvía al listado: el editor de un presupuesto nuevo era
		// inalcanzable en una instalación recién hecha.
		$crudo = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'nuevo' === $crudo ) {
			self::editor( 0 );
			return;
		}
		$id = absint( $crudo );
		if ( $id ) {
			self::editor( $id );
			return;
		}
		self::listado_pantalla();
	}

	/**
	 * Pasa a «caducado» los presupuestos enviados cuyo enlace ya venció.
	 *
	 * Se hace en una pantalla del escritorio, con la capacidad ya comprobada, y no en la
	 * página pública: una lectura anónima no debe escribir en la base de datos.
	 */
	private static function marcar_caducados() {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"UPDATE %i SET estado = 'caducado', updated_at = %s
				 WHERE estado = 'enviado'
				   AND ( ( token_caduca IS NOT NULL AND token_caduca <> '' AND token_caduca < %s )
				      OR ( ( token_caduca IS NULL OR token_caduca = '' )
				           AND enviado_at IS NOT NULL AND enviado_at <> ''
				           AND DATE_ADD( enviado_at, INTERVAL validez_dias DAY ) < %s ) )",
				Encadena_CRM_BD::tabla( 'presupuestos' ),
				current_time( 'mysql' ),
				gmdate( 'Y-m-d H:i:s' ),
				current_time( 'mysql' )
			)
		);
	}

	/**
	 * Pantalla de listado.
	 */
	private static function listado_pantalla() {
		$estado = isset( $_GET['estado'] ) ? sanitize_key( wp_unslash( $_GET['estado'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filas  = self::listado( $estado );

		Encadena_CRM_Admin::cabecera( esc_html__( 'Quotes', 'encadena-crm' ), esc_html__( 'What you send to the client, with its PDF and its acceptance link.', 'encadena-crm' ) );
		Encadena_CRM_Admin::aviso();
		?>
		<div class="ecrm-app">
			<div class="ecrm-barra">
				<a class="ecrm-btn" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-presupuestos', array( 'id' => 'nuevo' ) ) ); ?>"><?php esc_html_e( 'New quote', 'encadena-crm' ); ?></a>
				<span class="ecrm-barra-sep"></span>
				<?php
				$filtros = array( '' => __( 'All', 'encadena-crm' ) ) + self::ESTADOS;
				foreach ( $filtros as $clave => $etiqueta ) {
					printf(
						'<a class="ecrm-chip %s" href="%s">%s</a>',
						$estado === $clave ? 'is-on' : '',
						esc_url( Encadena_CRM_Admin::url( 'encadena-crm-presupuestos', $clave ? array( 'estado' => $clave ) : array() ) ),
						esc_html( '' === $clave ? $etiqueta : self::etiqueta( $clave ) )
					);
				}
				?>
			</div>

			<?php if ( ! $filas ) : ?>
				<div class="ecrm-vacio">
					<p><?php esc_html_e( 'No quotes yet.', 'encadena-crm' ); ?></p>
					<p class="ecrm-suave"><?php esc_html_e( 'Create one, add lines and send the link to the client: they accept it with no account and nothing to install.', 'encadena-crm' ); ?></p>
				</div>
			<?php else : ?>
				<table class="ecrm-tabla">
					<thead><tr><th><?php esc_html_e( 'Number', 'encadena-crm' ); ?></th><th><?php esc_html_e( 'Client', 'encadena-crm' ); ?></th><th><?php esc_html_e( 'Subject', 'encadena-crm' ); ?></th><th><?php esc_html_e( 'Date', 'encadena-crm' ); ?></th><th class="num"><?php esc_html_e( 'Total', 'encadena-crm' ); ?></th><th><?php esc_html_e( 'Status', 'encadena-crm' ); ?></th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $filas as $f ) : ?>
						<?php
						$nombre = trim( ( $f['empresa_nombre'] ? $f['empresa_nombre'] : '' ) . ( $f['contacto_nombre'] ? ( $f['empresa_nombre'] ? ' · ' : '' ) . $f['contacto_nombre'] . ' ' . $f['contacto_apellidos'] : '' ) );
						$tipos  = array( 'borrador' => 'gris', 'enviado' => 'aviso', 'aceptado' => 'ok', 'rechazado' => 'error', 'caducado' => 'gris' );
						?>
						<tr>
							<td><a href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-presupuestos', array( 'id' => (int) $f['id'] ) ) ); ?>"><strong><?php echo esc_html( $f['numero'] ); ?></strong></a></td>
							<td><?php echo esc_html( $nombre ? $nombre : '—' ); ?></td>
							<td><?php echo esc_html( $f['titulo'] ); ?></td>
							<td><?php echo esc_html( Encadena_CRM_Admin::fecha( $f['fecha'] ) ); ?></td>
							<td class="num"><?php echo esc_html( Encadena_CRM_PDF::dinero( $f['total'] ) ); ?> €</td>
							<td><?php Encadena_CRM_Admin::pastilla( self::etiqueta( $f['estado'] ), $tipos[ $f['estado'] ] ?? 'gris' ); ?></td>
							<td class="ecrm-acciones">
								<a href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-presupuestos', array( 'id' => (int) $f['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'encadena-crm' ); ?></a>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=encadena_crm_presupuesto_pdf&id=' . (int) $f['id'] ), 'encadena_crm_pdf_' . (int) $f['id'] ) ); ?>">PDF</a>
								<?php if ( ! empty( $f['token'] ) ) : ?>
									<a href="<?php echo esc_url( self::enlace( $f['token'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Link', 'encadena-crm' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Editor de un presupuesto.
	 *
	 * @param int $id Id (0 = nuevo).
	 */
	private static function editor( $id = 0 ) {
		global $wpdb;
		$p = $id ? self::obtener( $id ) : null;
		if ( $id && ! $p ) {
			echo '<div class="ecrm-notice ecrm-notice--error">' . esc_html__( 'That quote does not exist.', 'encadena-crm' ) . '</div>';
			return;
		}

		$lineas = $p ? $p['lineas'] : array();
		if ( ! $lineas ) {
			$lineas = array(
				array( 'concepto' => '', 'detalle' => '', 'cantidad' => 1, 'precio' => 0, 'iva' => 21 ),
			);
		}
		$iva_def = $p ? (float) $p['iva'] : 21;
		$tot     = self::calcular( $lineas );

		// La oportunidad ya vinculada se ofrece aunque esté cerrada: si no, editar un
		// presupuesto aceptado lo dejaba sin oportunidad al guardar.
		$op_actual     = $p ? (int) $p['oportunidad_id'] : 0;
		$oportunidades = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, titulo FROM %i WHERE estado = 'abierta' OR id = %d ORDER BY id DESC LIMIT 200",
				Encadena_CRM_BD::tabla( 'oportunidades' ),
				$op_actual
			)
		);
		$contactos     = $wpdb->get_results( $wpdb->prepare( 'SELECT id, nombre, apellidos FROM  %i  ORDER BY nombre ASC LIMIT 500', Encadena_CRM_BD::tabla( 'contactos' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$empresas      = $wpdb->get_results( $wpdb->prepare( 'SELECT id, nombre FROM  %i  ORDER BY nombre ASC LIMIT 500', Encadena_CRM_BD::tabla( 'empresas' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		Encadena_CRM_Admin::cabecera( $p ? sprintf( /* translators: %s: quote number. */ __( 'Quote %s', 'encadena-crm' ), $p['numero'] ) : esc_html__( 'New quote', 'encadena-crm' ), esc_html__( 'Add lines, save and send the link to the client.', 'encadena-crm' ) );
		Encadena_CRM_Admin::aviso();
		?>
		<div class="ecrm-app">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ecrm-pres-form">
				<?php wp_nonce_field( 'encadena_crm_presupuesto' ); ?>
				<input type="hidden" name="action" value="encadena_crm_presupuesto">
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) ( $p ? (int) $p['id'] : 0 ) ); ?>">

				<div class="ecrm-pres-cab">
					<label><?php esc_html_e( 'Quote subject', 'encadena-crm' ); ?>
						<input type="text" name="titulo" required value="<?php echo esc_attr( $p ? $p['titulo'] : '' ); ?>" placeholder="<?php echo esc_attr__( 'Terrace refurbishment, annual maintenance…', 'encadena-crm' ); ?>">
					</label>
					<label><?php esc_html_e( 'Opportunity', 'encadena-crm' ); ?>
						<select name="oportunidad_id">
							<option value="0"><?php esc_html_e( '— no opportunity —', 'encadena-crm' ); ?></option>
							<?php foreach ( $oportunidades as $o ) : ?>
								<option value="<?php echo esc_attr( $o->id ); ?>" <?php selected( $p ? (int) $p['oportunidad_id'] : 0, (int) $o->id ); ?>><?php echo esc_html( $o->titulo ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label><?php esc_html_e( 'Contact', 'encadena-crm' ); ?>
						<select name="contacto_id">
							<option value="0"><?php esc_html_e( '— no contact —', 'encadena-crm' ); ?></option>
							<?php foreach ( $contactos as $c ) : ?>
								<option value="<?php echo esc_attr( $c->id ); ?>" <?php selected( $p ? (int) $p['contacto_id'] : 0, (int) $c->id ); ?>><?php echo esc_html( trim( $c->nombre . ' ' . $c->apellidos ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label><?php esc_html_e( 'Company', 'encadena-crm' ); ?>
						<select name="empresa_id">
							<option value="0"><?php esc_html_e( '— no company —', 'encadena-crm' ); ?></option>
							<?php foreach ( $empresas as $e ) : ?>
								<option value="<?php echo esc_attr( $e->id ); ?>" <?php selected( $p ? (int) $p['empresa_id'] : 0, (int) $e->id ); ?>><?php echo esc_html( $e->nombre ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label><?php esc_html_e( 'Date', 'encadena-crm' ); ?>
						<input type="date" name="fecha" value="<?php echo esc_attr( $p ? $p['fecha'] : current_time( 'Y-m-d' ) ); ?>">
					</label>
					<label><?php esc_html_e( 'Validity (days)', 'encadena-crm' ); ?>
						<input type="number" min="1" max="365" name="validez_dias" value="<?php echo esc_attr( (string) ( $p ? (int) $p['validez_dias'] : 30 ) ); ?>">
					</label>
					<label><?php esc_html_e( 'Default VAT (%)', 'encadena-crm' ); ?>
						<input type="number" min="0" max="50" step="0.5" name="iva" id="ecrm-iva-def" value="<?php echo esc_attr( (string) $iva_def ); ?>">
					</label>
				</div>

				<h2 class="ecrm-pres-h2"><?php esc_html_e( 'Lines', 'encadena-crm' ); ?></h2>
				<table class="ecrm-pres-lineas" id="ecrm-lineas">
					<thead><tr><th><?php esc_html_e( 'Item', 'encadena-crm' ); ?></th><th><?php esc_html_e( 'Details', 'encadena-crm' ); ?></th><th><?php esc_html_e( 'Qty', 'encadena-crm' ); ?></th><th><?php esc_html_e( 'Price', 'encadena-crm' ); ?></th><th><?php esc_html_e( 'VAT %', 'encadena-crm' ); ?></th><th class="num"><?php esc_html_e( 'Amount', 'encadena-crm' ); ?></th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $lineas as $i => $l ) : ?>
						<tr class="ecrm-linea">
							<td><input type="text" name="linea[concepto][]" value="<?php echo esc_attr( $l['concepto'] ); ?>" placeholder="<?php echo esc_attr__( 'Work or material', 'encadena-crm' ); ?>"></td>
							<td><input type="text" name="linea[detalle][]" value="<?php echo esc_attr( $l['detalle'] ); ?>" placeholder="<?php echo esc_attr__( 'Optional', 'encadena-crm' ); ?>"></td>
							<td><input type="number" step="0.01" min="0" class="ecrm-num ecrm-cant" name="linea[cantidad][]" value="<?php echo esc_attr( Encadena_CRM_PDF::numero( $l['cantidad'] ) ); ?>"></td>
							<td><input type="number" step="0.01" class="ecrm-num ecrm-precio" name="linea[precio][]" value="<?php echo esc_attr( Encadena_CRM_PDF::numero( $l['precio'] ) ); ?>"></td>
							<td><input type="number" step="0.5" min="0" class="ecrm-num ecrm-iva" name="linea[iva][]" value="<?php echo esc_attr( Encadena_CRM_PDF::numero( $l['iva'] ) ); ?>"></td>
							<td class="num ecrm-importe">—</td>
							<td><button type="button" class="ecrm-quitar" aria-label="<?php echo esc_attr__( 'Remove line', 'encadena-crm' ); ?>">×</button></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p><button type="button" class="ecrm-btn ecrm-btn--ghost" id="ecrm-anadir-linea"><?php esc_html_e( '+ Add line', 'encadena-crm' ); ?></button></p>

				<div class="ecrm-pres-pie">
					<div class="ecrm-pres-campos">
						<label><?php esc_html_e( 'Notes (they go in the PDF)', 'encadena-crm' ); ?>
							<textarea name="notas" rows="3"><?php echo esc_textarea( $p ? $p['notas'] : '' ); ?></textarea>
						</label>
						<label><?php esc_html_e( 'Terms', 'encadena-crm' ); ?>
							<textarea name="condiciones" rows="3" placeholder="<?php echo esc_attr__( 'Payment terms, deadlines, what is not included…', 'encadena-crm' ); ?>"><?php echo esc_textarea( $p ? $p['condiciones'] : '' ); ?></textarea>
						</label>
					</div>
					<div class="ecrm-pres-totales">
						<div><span><?php esc_html_e( 'Tax base', 'encadena-crm' ); ?></span><b id="ecrm-base"><?php echo esc_html( Encadena_CRM_PDF::dinero( $tot['subtotal'] ) ); ?> €</b></div>
						<div><span><?php esc_html_e( 'VAT', 'encadena-crm' ); ?></span><b id="ecrm-cuota"><?php echo esc_html( Encadena_CRM_PDF::dinero( $tot['total_iva'] ) ); ?> €</b></div>
						<div class="ecrm-pres-total"><span><?php esc_html_e( 'Total', 'encadena-crm' ); ?></span><b id="ecrm-total"><?php echo esc_html( Encadena_CRM_PDF::dinero( $tot['total'] ) ); ?> €</b></div>
					</div>
				</div>

				<p class="ecrm-pres-acciones">
					<button type="submit" class="ecrm-btn"><?php echo $p ? esc_html__( 'Save changes', 'encadena-crm' ) : esc_html__( 'Create quote', 'encadena-crm' ); ?></button>
					<?php if ( $p ) : ?>
						<a class="ecrm-btn ecrm-btn--ghost" href="<?php echo esc_url( Encadena_CRM_Admin::url( 'encadena-crm-presupuestos' ) ); ?>"><?php esc_html_e( 'Back to the list', 'encadena-crm' ); ?></a>
					<?php endif; ?>
				</p>
			</form>

			<?php if ( $p ) : ?>
				<div class="ecrm-pres-estado">
					<h2 class="ecrm-pres-h2"><?php esc_html_e( 'Sending and reply', 'encadena-crm' ); ?></h2>
					<p><?php esc_html_e( 'Status:', 'encadena-crm' ); ?> <strong><?php echo esc_html( self::etiqueta( $p['estado'] ) ); ?></strong>
						<?php if ( ! empty( $p['enviado_at'] ) ) : ?>
							· <?php esc_html_e( 'sent on', 'encadena-crm' ); ?> <?php echo esc_html( Encadena_CRM_Admin::fecha( $p['enviado_at'] ) ); ?>
						<?php endif; ?>
						<?php if ( ! empty( $p['aceptado_at'] ) ) : ?>
							· <?php esc_html_e( 'accepted on', 'encadena-crm' ); ?> <?php echo esc_html( Encadena_CRM_Admin::fecha( $p['aceptado_at'] ) ); ?> <?php esc_html_e( 'from', 'encadena-crm' ); ?> <?php echo esc_html( $p['aceptado_ip'] ); ?>
						<?php endif; ?>
					</p>

					<?php if ( in_array( $p['estado'], array( 'enviado', 'aceptado' ), true ) && ! empty( $p['token'] ) ) : ?>
						<p class="ecrm-suave"><?php printf( /* translators: %s: expiry date. */ esc_html__( 'Client link (expires on %s):', 'encadena-crm' ), esc_html( Encadena_CRM_Admin::fecha( $p['token_caduca'] ) ) ); ?></p>
						<p><input type="text" readonly class="ecrm-enlace" value="<?php echo esc_attr( self::enlace( $p['token'] ) ); ?>" onclick="this.select()"></p>
					<?php endif; ?>

					<p class="ecrm-pres-botones">
						<a class="ecrm-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=encadena_crm_presupuesto_accion&que=enviar&id=' . (int) $p['id'] ), 'encadena_crm_presupuesto_accion_' . (int) $p['id'] ) ); ?>"><?php echo empty( $p['token'] ) ? esc_html__( 'Create link and mark as sent', 'encadena-crm' ) : esc_html__( 'Regenerate link', 'encadena-crm' ); ?></a>
						<a class="ecrm-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=encadena_crm_presupuesto_pdf&id=' . (int) $p['id'] ), 'encadena_crm_pdf_' . (int) $p['id'] ) ); ?>"><?php esc_html_e( 'Download PDF', 'encadena-crm' ); ?></a>
						<?php if ( 'aceptado' !== $p['estado'] ) : ?>
							<a class="ecrm-btn ecrm-btn--ghost" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=encadena_crm_presupuesto_accion&que=aceptado&id=' . (int) $p['id'] ), 'encadena_crm_presupuesto_accion_' . (int) $p['id'] ) ); ?>"><?php esc_html_e( 'Mark as accepted by hand', 'encadena-crm' ); ?></a>
						<?php endif; ?>
						<a class="ecrm-btn ecrm-btn--ghost" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=encadena_crm_presupuesto_accion&que=rechazado&id=' . (int) $p['id'] ), 'encadena_crm_presupuesto_accion_' . (int) $p['id'] ) ); ?>"><?php esc_html_e( 'Mark as declined', 'encadena-crm' ); ?></a>
						<a class="ecrm-btn ecrm-btn--peligro" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=encadena_crm_presupuesto_accion&que=borrar&id=' . (int) $p['id'] ), 'encadena_crm_presupuesto_accion_' . (int) $p['id'] ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this quote? This cannot be undone.', 'encadena-crm' ) ); ?>')"><?php esc_html_e( 'Delete', 'encadena-crm' ); ?></a>
					</p>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Hoja de la página pública del presupuesto.
	 *
	 * @return string
	 */
	private static function css_publico() {
		return <<<'CSS'
:root{--navy:#101b2d;--brasa:#eb6029;--ambar:#ffb020;--linea:#e2e7ee;--fondo:#f6f8fb;--texto:#26323f;--suave:#6b7686}
*{box-sizing:border-box}
body{margin:0;background:var(--fondo);color:var(--texto);font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}
.ecrm-pub-cab{background:var(--navy);color:#fff;padding:22px 20px}
.ecrm-pub-cab .n{font-size:22px;font-weight:700;letter-spacing:.02em}
.ecrm-pub-cab .p{color:#aeb8c7;font-size:13px;margin-top:2px}
.ecrm-pub{max-width:760px;margin:0 auto;padding:26px 20px 60px}
.ecrm-pub-cliente{margin:0;font-size:19px;font-weight:700}
.ecrm-pub-p{color:#3c4857}
.ecrm-pub-objeto{margin:18px 0 6px;font-size:17px;color:var(--navy)}
.ecrm-pub-tabla{width:100%;border-collapse:collapse;margin:18px 0 6px;background:#fff;border:1px solid var(--linea);border-radius:12px;overflow:hidden;font-size:14px}
.ecrm-pub-tabla th{background:#f0f3f7;text-align:left;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#55616f;padding:10px}
.ecrm-pub-tabla td{padding:12px 10px;border-top:1px solid var(--linea);vertical-align:top}
.ecrm-pub-tabla .num{text-align:right;white-space:nowrap}
.ecrm-pub-det{color:var(--suave);font-size:13px}
.ecrm-pub-totales{margin:14px 0 0 auto;max-width:320px;font-size:14px}
.ecrm-pub-totales div{display:flex;justify-content:space-between;padding:6px 0;color:#4b5665}
.ecrm-pub-total{border-top:2px solid var(--navy);margin-top:6px;padding-top:10px!important;font-size:18px;color:var(--navy)}
.ecrm-pub-h3{margin:22px 0 4px;font-size:13px;text-transform:uppercase;letter-spacing:.06em;color:#55616f}
.ecrm-pub-acciones{display:flex;gap:12px;flex-wrap:wrap;margin:26px 0 10px}
.ecrm-pub-btn{appearance:none;border:0;background:var(--brasa);color:#fff;font-size:16px;font-weight:600;padding:14px 22px;border-radius:10px;cursor:pointer}
.ecrm-pub-btn--gris{background:#e7ebf1;color:#3c4857}
.ecrm-pub-legal{color:var(--suave);font-size:12px}
.ecrm-pub-aviso{background:#fff;border-left:4px solid var(--ambar);padding:12px 14px;border-radius:8px;margin:14px 0}
.ecrm-pub-aviso--ok{border-left-color:#1f8a5f}
CSS;
	}
}
