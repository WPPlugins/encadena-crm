<?php
/**
 * Esquema de datos y consultas base.
 *
 * @package EncadenaCRM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tablas propias, versión de esquema, permisos y datos de arranque.
 */
class Encadena_CRM_BD {

	const ESQUEMA = '3';

	/**
	 * Nombre completo de una tabla del CRM.
	 *
	 * @param string $nombre contactos|empresas|etapas|oportunidades|actividades|eventos|presupuestos|presupuesto_lineas.
	 * @return string
	 */
	public static function tabla( $nombre ) {
		global $wpdb;
		return $wpdb->prefix . 'ecrm_' . $nombre;
	}

	/**
	 * Crea o actualiza las tablas, siembra las etapas y da permisos.
	 */
	public static function instalar() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();

		$contactos     = self::tabla( 'contactos' );
		$empresas      = self::tabla( 'empresas' );
		$etapas        = self::tabla( 'etapas' );
		$oportunidades = self::tabla( 'oportunidades' );
		$actividades   = self::tabla( 'actividades' );
		$eventos       = self::tabla( 'eventos' );
		$presupuestos  = self::tabla( 'presupuestos' );
		$lineas        = self::tabla( 'presupuesto_lineas' );
		$papelera      = self::tabla( 'papelera' );

		$sql = array();

		$sql[] = "CREATE TABLE {$contactos} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			nombre varchar(120) NOT NULL DEFAULT '',
			apellidos varchar(160) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			telefono varchar(40) NOT NULL DEFAULT '',
			empresa_id bigint(20) unsigned NOT NULL DEFAULT 0,
			cargo varchar(120) NOT NULL DEFAULT '',
			origen varchar(60) NOT NULL DEFAULT '',
			notas longtext NULL,
			propietario_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NULL DEFAULT NULL,
			updated_at datetime NULL DEFAULT NULL,
			last_activity_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY email (email),
			KEY empresa_id (empresa_id),
			KEY last_activity_at (last_activity_at)
		) {$collate};";

		$sql[] = "CREATE TABLE {$empresas} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			nombre varchar(190) NOT NULL DEFAULT '',
			nif varchar(30) NOT NULL DEFAULT '',
			web varchar(190) NOT NULL DEFAULT '',
			sector varchar(80) NOT NULL DEFAULT '',
			telefono varchar(40) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			notas text NULL,
			created_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY nombre (nombre)
		) {$collate};";

		$sql[] = "CREATE TABLE {$etapas} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			nombre varchar(80) NOT NULL DEFAULT '',
			orden int(11) NOT NULL DEFAULT 0,
			probabilidad tinyint(3) unsigned NOT NULL DEFAULT 20,
			color varchar(7) NOT NULL DEFAULT '#101b2d',
			tipo varchar(20) NOT NULL DEFAULT 'abierta',
			PRIMARY KEY  (id),
			KEY orden (orden)
		) {$collate};";

		$sql[] = "CREATE TABLE {$oportunidades} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			titulo varchar(190) NOT NULL DEFAULT '',
			contacto_id bigint(20) unsigned NOT NULL DEFAULT 0,
			empresa_id bigint(20) unsigned NOT NULL DEFAULT 0,
			etapa_id bigint(20) unsigned NOT NULL DEFAULT 0,
			importe decimal(12,2) NOT NULL DEFAULT 0.00,
			moneda char(3) NOT NULL DEFAULT 'EUR',
			cierre_previsto varchar(10) NOT NULL DEFAULT '',
			estado varchar(20) NOT NULL DEFAULT 'abierta',
			propietario_id bigint(20) unsigned NOT NULL DEFAULT 0,
			notas text NULL,
			created_at datetime NULL DEFAULT NULL,
			updated_at datetime NULL DEFAULT NULL,
			cerrada_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY etapa_id (etapa_id),
			KEY contacto_id (contacto_id),
			KEY estado (estado),
			KEY cierre_previsto (cierre_previsto)
		) {$collate};";

		$sql[] = "CREATE TABLE {$actividades} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			tipo varchar(20) NOT NULL DEFAULT 'tarea',
			asunto varchar(190) NOT NULL DEFAULT '',
			detalle text NULL,
			contacto_id bigint(20) unsigned NOT NULL DEFAULT 0,
			oportunidad_id bigint(20) unsigned NOT NULL DEFAULT 0,
			vence_en datetime NULL DEFAULT NULL,
			hecha tinyint(1) NOT NULL DEFAULT 0,
			hecha_en datetime NULL DEFAULT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY contacto_id (contacto_id),
			KEY oportunidad_id (oportunidad_id),
			KEY hecha_vence (hecha,vence_en)
		) {$collate};";

		$sql[] = "CREATE TABLE {$eventos} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			objeto varchar(20) NOT NULL DEFAULT '',
			objeto_id bigint(20) unsigned NOT NULL DEFAULT 0,
			tipo varchar(40) NOT NULL DEFAULT '',
			resumen varchar(255) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY objeto (objeto,objeto_id),
			KEY created_at (created_at)
		) {$collate};";

		// 0.5.0 — presupuestos. El token entra como NULL (no '') y UNIQUE: MySQL admite varios NULL
		// en un índice único, así que los borradores sin enlace no chocan entre sí.
		$sql[] = "CREATE TABLE {$presupuestos} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			numero varchar(30) NOT NULL DEFAULT '',
			titulo varchar(190) NOT NULL DEFAULT '',
			oportunidad_id bigint(20) unsigned NOT NULL DEFAULT 0,
			contacto_id bigint(20) unsigned NOT NULL DEFAULT 0,
			empresa_id bigint(20) unsigned NOT NULL DEFAULT 0,
			estado varchar(20) NOT NULL DEFAULT 'borrador',
			fecha date NULL DEFAULT NULL,
			validez_dias int(11) NOT NULL DEFAULT 30,
			iva decimal(5,2) NOT NULL DEFAULT 21.00,
			subtotal decimal(12,2) NOT NULL DEFAULT 0.00,
			total_iva decimal(12,2) NOT NULL DEFAULT 0.00,
			total decimal(12,2) NOT NULL DEFAULT 0.00,
			notas text NULL,
			condiciones text NULL,
			token varchar(64) DEFAULT NULL,
			token_caduca datetime NULL DEFAULT NULL,
			enviado_at datetime NULL DEFAULT NULL,
			aceptado_at datetime NULL DEFAULT NULL,
			aceptado_ip varchar(45) NOT NULL DEFAULT '',
			aceptado_ua varchar(190) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NULL DEFAULT NULL,
			updated_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			KEY estado (estado),
			KEY oportunidad_id (oportunidad_id),
			KEY contacto_id (contacto_id)
		) {$collate};";

		$sql[] = "CREATE TABLE {$lineas} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			presupuesto_id bigint(20) unsigned NOT NULL DEFAULT 0,
			concepto varchar(190) NOT NULL DEFAULT '',
			detalle text NULL,
			cantidad decimal(12,2) NOT NULL DEFAULT 1.00,
			precio decimal(12,2) NOT NULL DEFAULT 0.00,
			iva decimal(5,2) NOT NULL DEFAULT 21.00,
			orden int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY presupuesto_id (presupuesto_id)
		) {$collate};";


		// 0.5.0 — papelera: la fila entera en JSON para poder devolverla tal cual.
		$sql[] = "CREATE TABLE {$papelera} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			objeto varchar(20) NOT NULL DEFAULT '',
			objeto_id bigint(20) unsigned NOT NULL DEFAULT 0,
			titulo varchar(190) NOT NULL DEFAULT '',
			datos longtext NULL,
			hijos longtext NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NULL DEFAULT NULL,
			restaurado_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY objeto (objeto,objeto_id),
			KEY created_at (created_at)
		) {$collate};";

		dbDelta( $sql );

		self::sembrar_etapas();
		self::permisos();

		update_option( 'encadena_crm_esquema', self::ESQUEMA );
	}

	/**
	 * Etapas iniciales del embudo, solo si no hay ninguna.
	 */
	public static function sembrar_etapas() {
		global $wpdb;
		$tabla = self::tabla( 'etapas' );
		$hay   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $tabla ) );
		if ( $hay > 0 ) {
			return;
		}

		$defecto = array(
			array( 'Nuevo', 10, 10, '#5d6b7c', 'abierta' ),
			array( 'Contactado', 20, 25, '#12507f', 'abierta' ),
			array( 'Presupuesto enviado', 30, 50, '#a15c00', 'abierta' ),
			array( 'Negociando', 40, 75, '#eb6029', 'abierta' ),
			array( 'Ganada', 50, 100, '#157f3d', 'ganada' ),
			array( 'Perdida', 60, 0, '#b42318', 'perdida' ),
		);

		foreach ( $defecto as $etapa ) {
			$wpdb->insert(
				$tabla,
				array(
					'nombre'       => $etapa[0],
					'orden'        => $etapa[1],
					'probabilidad' => $etapa[2],
					'color'        => $etapa[3],
					'tipo'         => $etapa[4],
				),
				array( '%s', '%d', '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * Permisos propios. Se dan al administrador y a la tienda.
	 */
	public static function permisos() {
		$caps = array(
			'encadena_crm_ver',
			'encadena_crm_editar',
			'encadena_crm_administrar',
		);

		foreach ( array( 'administrator', 'shop_manager' ) as $rol_nombre ) {
			$rol = get_role( $rol_nombre );
			if ( ! $rol ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$rol->add_cap( $cap );
			}
		}
	}

	/**
	 * Apunta un evento en la línea de tiempo.
	 *
	 * @param string $objeto    contacto|oportunidad|empresa.
	 * @param int    $objeto_id Identificador.
	 * @param string $tipo      creado|editado|etapa|tarea|hecho.
	 * @param string $resumen   Texto corto para el historial.
	 */
	public static function evento( $objeto, $objeto_id, $tipo, $resumen ) {
		global $wpdb;
		$wpdb->insert(
			self::tabla( 'eventos' ),
			array(
				'objeto'     => sanitize_key( $objeto ),
				'objeto_id'  => absint( $objeto_id ),
				'tipo'       => sanitize_key( $tipo ),
				'resumen'    => mb_substr( wp_strip_all_tags( $resumen ), 0, 250 ),
				'user_id'    => get_current_user_id(),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%d', '%s', '%s', '%d', '%s' )
		);
	}

	/**
	 * Etapas ordenadas.
	 *
	 * @return array
	 */
	public static function etapas() {
		global $wpdb;
		$tabla = self::tabla( 'etapas' );
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY orden ASC, id ASC', $tabla ) );
	}

	/**
	 * Contactos: listado paginado con búsqueda.
	 *
	 * @param string $buscar   Texto libre.
	 * @param int    $pagina   1..n.
	 * @param int    $por_pag  Tamaño de página.
	 * @return array{filas:array,total:int}
	 */
	public static function contactos( $buscar = '', $pagina = 1, $por_pag = 20 ) {
		global $wpdb;
		$tabla   = self::tabla( 'contactos' );
		$por_pag = (int) $por_pag;
		$offset  = max( 0, ( (int) $pagina - 1 ) * $por_pag );

		if ( '' !== $buscar ) {
			$like  = '%' . $wpdb->esc_like( $buscar ) . '%';
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE (nombre LIKE %s OR apellidos LIKE %s OR email LIKE %s OR telefono LIKE %s)',
					$tabla,
					$like,
					$like,
					$like,
					$like
				)
			);
			$filas = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE (nombre LIKE %s OR apellidos LIKE %s OR email LIKE %s OR telefono LIKE %s) ORDER BY COALESCE(last_activity_at, created_at) DESC, id DESC LIMIT %d OFFSET %d',
					$tabla,
					$like,
					$like,
					$like,
					$like,
					$por_pag,
					$offset
				)
			);
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $tabla ) );
			$filas = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i ORDER BY COALESCE(last_activity_at, created_at) DESC, id DESC LIMIT %d OFFSET %d',
					$tabla,
					$por_pag,
					$offset
				)
			);
		}

		return array(
			'filas' => $filas,
			'total' => $total,
		);
	}

	/**
	 * Número de oportunidades abiertas por etapa.
	 *
	 * @return array etapa_id => array(n, importe)
	 */
	public static function totales_por_etapa() {
		global $wpdb;
		$tabla = self::tabla( 'oportunidades' );
		$filas = $wpdb->get_results( $wpdb->prepare( "SELECT etapa_id, COUNT(*) AS n, COALESCE(SUM(importe),0) AS importe FROM %i WHERE estado = 'abierta' GROUP BY etapa_id", $tabla ) );
		$salida = array();
		foreach ( $filas as $fila ) {
			$salida[ (int) $fila->etapa_id ] = array(
				'n'       => (int) $fila->n,
				'importe' => (float) $fila->importe,
			);
		}
		return $salida;
	}

	/**
	 * Oportunidades de una etapa, con el nombre del contacto.
	 *
	 * @param int $etapa_id Etapa.
	 * @return array
	 */
	public static function oportunidades_de_etapa( $etapa_id, $tipo = 'abierta' ) {
		global $wpdb;
		$op   = self::tabla( 'oportunidades' );
		$con  = self::tabla( 'contactos' );
		$emp  = self::tabla( 'empresas' );
		// Las etapas cerradas enseñan lo del mes en curso: un tablero que enseña «Ganada: 0» siempre
		// parece roto aunque haya ventas cerradas la semana pasada.
		if ( 'abierta' === $tipo ) {
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT o.*, CONCAT_WS(' ', c.nombre, c.apellidos) AS contacto, e.nombre AS empresa,
					COALESCE(u.display_name, '') AS propietario,
					DATEDIFF(NOW(), COALESCE(o.updated_at, o.created_at)) AS dias
					FROM %i o
					LEFT JOIN %i c ON c.id = o.contacto_id
					LEFT JOIN %i e ON e.id = o.empresa_id
					LEFT JOIN %i u ON u.ID = o.propietario_id
					WHERE o.etapa_id = %d AND o.estado = 'abierta' ORDER BY o.importe DESC, o.id DESC",
					$op,
					$con,
					$emp,
					$wpdb->users,
					(int) $etapa_id
				)
			);
		}

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.*, CONCAT_WS(' ', c.nombre, c.apellidos) AS contacto, e.nombre AS empresa,
				COALESCE(u.display_name, '') AS propietario,
				DATEDIFF(NOW(), COALESCE(o.updated_at, o.created_at)) AS dias
				FROM %i o
				LEFT JOIN %i c ON c.id = o.contacto_id
				LEFT JOIN %i e ON e.id = o.empresa_id
				LEFT JOIN %i u ON u.ID = o.propietario_id
				WHERE o.etapa_id = %d AND o.estado = %s AND o.cerrada_at >= %s ORDER BY o.cerrada_at DESC, o.id DESC LIMIT 20",
				$op,
				$con,
				$emp,
				$wpdb->users,
				(int) $etapa_id,
				(string) $tipo,
				current_time( 'Y-m-01 00:00:00' )
			)
		);
	}

	/**
	 * Cifras de cabecera del embudo: abiertas, valor, ponderado por la probabilidad de la etapa y paradas.
	 *
	 * @return array{n:int,importe:float,ponderado:float,paradas:int}
	 */
	public static function cifras_embudo() {
		global $wpdb;
		$op  = self::tabla( 'oportunidades' );
		$eta = self::tabla( 'etapas' );
		$fila = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS n,
				COALESCE(SUM(o.importe), 0) AS importe,
				COALESCE(SUM(o.importe * t.probabilidad / 100), 0) AS ponderado,
				COALESCE(SUM(CASE WHEN DATEDIFF(NOW(), COALESCE(o.updated_at, o.created_at)) > 7 THEN 1 ELSE 0 END), 0) AS paradas
			FROM %i o INNER JOIN %i t ON t.id = o.etapa_id
			WHERE o.estado = 'abierta'",
				$op,
				$eta
			)
		);

		return array(
			'n'         => $fila ? (int) $fila->n : 0,
			'importe'   => $fila ? (float) $fila->importe : 0.0,
			'ponderado' => $fila ? (float) $fila->ponderado : 0.0,
			'paradas'   => $fila ? (int) $fila->paradas : 0,
		);
	}

	/**
	 * Huella del estado del embudo: cambia si alguien crea, mueve o edita una oportunidad.
	 *
	 * @return string
	 */
	public static function revision_embudo() {
		global $wpdb;
		$op = self::tabla( 'oportunidades' );
		return (string) $wpdb->get_var(
			$wpdb->prepare( "SELECT CONCAT(COUNT(*), ':', COALESCE(MAX(updated_at), ''), ':', COALESCE(MAX(id), 0)) FROM %i", $op )
		);
	}

	/**
	 * Todas las oportunidades abiertas para la vista de lista.
	 *
	 * @return array
	 */
	public static function oportunidades_lista() {
		global $wpdb;
		$op  = self::tabla( 'oportunidades' );
		$con = self::tabla( 'contactos' );
		$emp = self::tabla( 'empresas' );
		$eta = self::tabla( 'etapas' );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.*, CONCAT_WS(' ', c.nombre, c.apellidos) AS contacto, e.nombre AS empresa,
				COALESCE(u.display_name, '') AS propietario, t.nombre AS etapa, t.color AS etapa_color,
				t.probabilidad AS etapa_probabilidad,
				DATEDIFF(NOW(), COALESCE(o.updated_at, o.created_at)) AS dias
			FROM %i o
			LEFT JOIN %i c ON c.id = o.contacto_id
			LEFT JOIN %i e ON e.id = o.empresa_id
			LEFT JOIN %i t ON t.id = o.etapa_id
			LEFT JOIN %i u ON u.ID = o.propietario_id
			WHERE o.estado = 'abierta'
			ORDER BY o.importe DESC, o.id DESC",
				$op,
				$con,
				$emp,
				$eta,
				$wpdb->users
			)
		);
	}

	/**
	 * Cifras del resumen.
	 *
	 * @return array
	 */
	public static function resumen() {
		global $wpdb;
		$con   = self::tabla( 'contactos' );
		$op    = self::tabla( 'oportunidades' );
		$act   = self::tabla( 'actividades' );
		$inicio_mes = current_time( 'Y-m-01 00:00:00' );

		$contactos = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $con ) );
		$abiertas  = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(importe),0) AS importe FROM %i WHERE estado = 'abierta'", $op ) );
		$ganado    = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(importe),0) FROM %i WHERE estado = 'ganada' AND cerrada_at >= %s", $op, $inicio_mes ) );
		$tareas    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE hecha = 0', $act ) );

		$cierre_total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE estado IN ('ganada','perdida')", $op ) );
		$cierre_ok    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE estado = 'ganada'", $op ) );
		$cierre       = $cierre_total > 0 ? round( $cierre_ok * 100 / $cierre_total ) : 0;

		return array(
			'contactos'      => $contactos,
			'abiertas'       => (int) $abiertas->n,
			'valor_embudo'   => (float) $abiertas->importe,
			'ganado_mes'     => $ganado,
			'tareas'         => $tareas,
			'tasa_cierre'    => $cierre,
			'cerradas'       => $cierre_total,
		);
	}

	/**
	 * Tareas pendientes, de la más urgente a la más lejana.
	 *
	 * @param int $limite Cuántas.
	 * @return array
	 */
	public static function tareas_pendientes( $limite = 8 ) {
		global $wpdb;
		$act = self::tabla( 'actividades' );
		$con = self::tabla( 'contactos' );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.*, CONCAT_WS(' ', c.nombre, c.apellidos) AS contacto
				FROM %i a LEFT JOIN %i c ON c.id = a.contacto_id
				WHERE a.hecha = 0
				ORDER BY (a.vence_en IS NULL), a.vence_en ASC, a.id DESC
				LIMIT %d",
				$act,
				$con,
				(int) $limite
			)
		);
	}

	/**
	 * Últimos eventos.
	 *
	 * @param int $limite Cuántos.
	 * @return array
	 */
	public static function eventos_recientes( $limite = 10 ) {
		global $wpdb;
		$tabla = self::tabla( 'eventos' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY id DESC LIMIT %d", $tabla, (int) $limite ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Cuántos contactos hay.
	 *
	 * @return int
	 */
	public static function contar_contactos() {
		global $wpdb;
		$tabla = self::tabla( 'contactos' );
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $tabla ) );
	}

	/**
	 * Todos los contactos con el nombre de su empresa, para exportar.
	 *
	 * @return array
	 */
	public static function contactos_exportar() {
		global $wpdb;
		$con = self::tabla( 'contactos' );
		$emp = self::tabla( 'empresas' );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.*, COALESCE(e.nombre, '') AS empresa
				FROM %i c LEFT JOIN %i e ON e.id = c.empresa_id
				ORDER BY c.id ASC",
				$con,
				$emp
			)
		);
	}

	/**
	 * Contacto con ese correo, si existe.
	 *
	 * @param string $email Correo.
	 * @return object|null
	 */
	public static function contacto_por_email( $email ) {
		global $wpdb;
		$tabla = self::tabla( 'contactos' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT id, nombre, apellidos FROM %i WHERE email = %s LIMIT 1", $tabla, $email ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Contacto con ese teléfono, si existe.
	 *
	 * @param string $telefono Teléfono.
	 * @return object|null
	 */
	public static function contacto_por_telefono( $telefono ) {
		global $wpdb;
		$tabla = self::tabla( 'contactos' );
		$digitos = preg_replace( '/\D+/', '', (string) $telefono );
		if ( '' === $digitos ) {
			return null;
		}
		$like = '%' . $wpdb->esc_like( $digitos ) . '%';
		return $wpdb->get_row( $wpdb->prepare( "SELECT id, nombre FROM %i WHERE REPLACE(REPLACE(REPLACE(telefono, ' ', ''), '-', ''), '.', '') LIKE %s LIMIT 1", $tabla, $like ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Empresa por nombre (la crea si no existe).
	 *
	 * @param string $nombre Nombre.
	 * @return int
	 */
	public static function empresa_id_por_nombre( $nombre ) {
		global $wpdb;
		$nombre = trim( (string) $nombre );
		if ( '' === $nombre ) {
			return 0;
		}
		$tabla = self::tabla( 'empresas' );
		$id    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE nombre = %s LIMIT 1", $tabla, $nombre ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $id > 0 ) {
			return $id;
		}
		$wpdb->insert( $tabla, array( 'nombre' => $nombre, 'created_at' => current_time( 'mysql' ) ), array( '%s', '%s' ) );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Alta directa de un contacto (importación). No pasa por el formulario.
	 *
	 * @param array $datos nombre, apellidos, email, telefono, empresa, cargo, origen, notas.
	 * @return bool
	 */
	public static function insertar_contacto( $datos ) {
		global $wpdb;
		$ahora = current_time( 'mysql' );
		$ok    = $wpdb->insert(
			self::tabla( 'contactos' ),
			array(
				'nombre'           => (string) ( $datos['nombre'] ?? '' ),
				'apellidos'        => (string) ( $datos['apellidos'] ?? '' ),
				'email'            => (string) ( $datos['email'] ?? '' ),
				'telefono'         => (string) ( $datos['telefono'] ?? '' ),
				'empresa_id'       => self::empresa_id_por_nombre( (string) ( $datos['empresa'] ?? '' ) ),
				'cargo'            => (string) ( $datos['cargo'] ?? '' ),
				'origen'           => (string) ( $datos['origen'] ?? 'importado' ),
				'notas'            => (string) ( $datos['notas'] ?? '' ),
				'propietario_id'   => get_current_user_id(),
				'created_at'       => $ahora,
				'updated_at'       => $ahora,
				'last_activity_at' => $ahora,
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		if ( $ok ) {
			self::evento( 'contacto', (int) $wpdb->insert_id, 'creado', 'Contacto importado: ' . (string) ( $datos['nombre'] ?? '' ) );
		}

		return (bool) $ok;
	}

	/**
	 * Borra un contacto y deja rastro: sus tareas se van, sus oportunidades se quedan sin persona.
	 *
	 * @param int $id Contacto.
	 * @return bool
	 */
	public static function borrar_contacto( $id ) {
		global $wpdb;
		$id      = absint( $id );
		$con     = self::tabla( 'contactos' );
		$act     = self::tabla( 'actividades' );
		$op      = self::tabla( 'oportunidades' );
		$eventos = self::tabla( 'eventos' );

		$contacto = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $con, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $contacto ) {
			return false;
		}

		// Antes de borrar, copia completa en la papelera (30 días para volver atrás).
		if ( class_exists( 'Encadena_CRM_Papelera' ) ) {
			$tareas   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE contacto_id = %d", $act, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$historial = $wpdb->get_results( $wpdb->prepare( "SELECT objeto, tipo, resumen FROM %i WHERE objeto = 'contacto' AND objeto_id = %d", $eventos, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$sus_ops   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE contacto_id = %d", $op, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			Encadena_CRM_Papelera::guardar(
				'contacto',
				$id,
				trim( $contacto->nombre . ' ' . $contacto->apellidos ),
				(array) $contacto,
				array( 'actividades' => $tareas, 'eventos' => $historial, 'oportunidades' => $sus_ops )
			);
		}

		$wpdb->delete( $act, array( 'contacto_id' => $id ), array( '%d' ) );
		// Las oportunidades no se borran: se quedan sin contacto para no perder dinero en juego.
		$wpdb->update( $op, array( 'contacto_id' => 0 ), array( 'contacto_id' => $id ), array( '%d' ), array( '%d' ) );
		$wpdb->delete( $eventos, array( 'objeto' => 'contacto', 'objeto_id' => $id ), array( '%s', '%d' ) );
		$borrado = $wpdb->delete( $con, array( 'id' => $id ), array( '%d' ) );

		if ( $borrado ) {
			self::evento( 'contacto', 0, 'borrado', 'Contacto borrado: ' . trim( $contacto->nombre . ' ' . $contacto->apellidos ) );
		}

		return (bool) $borrado;
	}

	/**
	 * Borra una oportunidad y sus eventos.
	 *
	 * @param int $id Oportunidad.
	 * @return bool
	 */
	public static function borrar_oportunidad( $id ) {
		global $wpdb;
		$id      = absint( $id );
		$op      = self::tabla( 'oportunidades' );
		$act     = self::tabla( 'actividades' );
		$eventos = self::tabla( 'eventos' );

		$titulo = (string) $wpdb->get_var( $wpdb->prepare( "SELECT titulo FROM %i WHERE id = %d", $op, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( '' === $titulo ) {
			return false;
		}

		if ( class_exists( 'Encadena_CRM_Papelera' ) ) {
			$fila      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $op, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$tareas    = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE oportunidad_id = %d", $act, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$historial = $wpdb->get_results( $wpdb->prepare( "SELECT objeto, tipo, resumen FROM %i WHERE objeto = 'oportunidad' AND objeto_id = %d", $eventos, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $fila ) {
				Encadena_CRM_Papelera::guardar( 'oportunidad', $id, $titulo, $fila, array( 'actividades' => $tareas, 'eventos' => $historial ) );
			}
		}

		$wpdb->delete( $act, array( 'oportunidad_id' => $id ), array( '%d' ) );
		$wpdb->delete( $eventos, array( 'objeto' => 'oportunidad', 'objeto_id' => $id ), array( '%s', '%d' ) );
		$borrado = $wpdb->delete( $op, array( 'id' => $id ), array( '%d' ) );

		if ( $borrado ) {
			self::evento( 'oportunidad', 0, 'borrado', 'Oportunidad borrada: ' . $titulo );
		}

		return (bool) $borrado;
	}

	/**
	 * Oportunidades con los nombres ya resueltos, para exportar.
	 *
	 * @return array
	 */
	public static function oportunidades_exportar() {
		global $wpdb;
		$op  = self::tabla( 'oportunidades' );
		$con = self::tabla( 'contactos' );
		$emp = self::tabla( 'empresas' );
		$eta = self::tabla( 'etapas' );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.titulo, CONCAT_WS(' ', c.nombre, c.apellidos) AS contacto, COALESCE(e.nombre, '') AS empresa,
				COALESCE(t.nombre, '') AS etapa, REPLACE(FORMAT(o.importe, 2), ',', '.') AS importe,
				o.cierre_previsto AS cierre, COALESCE(o.notas, '') AS notas
			FROM %i o
			LEFT JOIN %i c ON c.id = o.contacto_id
			LEFT JOIN %i e ON e.id = o.empresa_id
			LEFT JOIN %i t ON t.id = o.etapa_id
			ORDER BY o.id ASC",
				$op,
				$con,
				$emp,
				$eta
			)
		);
	}

	/**
	 * Tareas con contacto y oportunidad resueltos, para exportar.
	 *
	 * @return array
	 */
	public static function tareas_exportar() {
		global $wpdb;
		$act = self::tabla( 'actividades' );
		$con = self::tabla( 'contactos' );
		$op  = self::tabla( 'oportunidades' );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.asunto, a.vence_en AS vence, CONCAT_WS(' ', c.nombre, c.apellidos) AS contacto,
				COALESCE(o.titulo, '') AS oportunidad, COALESCE(a.detalle, '') AS detalle,
				CASE WHEN a.hecha = 1 THEN 'sí' ELSE 'no' END AS hecha
			FROM %i a
			LEFT JOIN %i c ON c.id = a.contacto_id
			LEFT JOIN %i o ON o.id = a.oportunidad_id
			WHERE a.tipo = 'tarea'
			ORDER BY a.id ASC",
				$act,
				$con,
				$op
			)
		);
	}

	/**
	 * Contacto a partir de un correo o de un nombre completo («Laura Gómez»).
	 *
	 * @param string $texto Correo o nombre.
	 * @return int 0 si no hay coincidencia.
	 */
	public static function contacto_por_referencia( $texto ) {
		global $wpdb;
		$texto = trim( (string) $texto );
		if ( '' === $texto ) {
			return 0;
		}

		if ( is_email( $texto ) ) {
			$fila = self::contacto_por_email( $texto );
			return $fila ? (int) $fila->id : 0;
		}

		$tabla    = self::tabla( 'contactos' );
		$objetivo = preg_replace( '/\s+/', ' ', strtolower( $texto ) );
		$filas    = $wpdb->get_results( $wpdb->prepare( 'SELECT id, nombre, apellidos FROM %i', $tabla ) );

		foreach ( $filas as $fila ) {
			$completo = preg_replace( '/\s+/', ' ', strtolower( trim( $fila->nombre . ' ' . $fila->apellidos ) ) );
			if ( $completo === $objetivo ) {
				return (int) $fila->id;
			}
		}

		return 0;
	}

	/**
	 * Etapa por nombre; sin nombre, la primera abierta del embudo.
	 *
	 * @param string $nombre Nombre de la etapa.
	 * @return object|null
	 */
	public static function etapa_por_nombre( $nombre ) {
		$etapas  = self::etapas();
		$buscado = self::normalizar_texto( $nombre );

		if ( '' !== $buscado ) {
			foreach ( $etapas as $etapa ) {
				if ( self::normalizar_texto( $etapa->nombre ) === $buscado ) {
					return $etapa;
				}
			}
			return null;
		}

		foreach ( $etapas as $etapa ) {
			if ( 'abierta' === $etapa->tipo ) {
				return $etapa;
			}
		}

		return $etapas ? $etapas[0] : null;
	}

	/**
	 * Oportunidad por título. Si se pasa contacto o empresa, además tiene que coincidir uno de los dos.
	 *
	 * @param string $titulo      Título.
	 * @param int    $contacto_id Contacto (0 = no comprobar).
	 * @param int    $empresa_id  Empresa (0 = no comprobar).
	 * @return object|null
	 */
	public static function oportunidad_por_titulo( $titulo, $contacto_id = 0, $empresa_id = 0 ) {
		global $wpdb;
		$titulo = trim( (string) $titulo );
		if ( '' === $titulo ) {
			return null;
		}

		$tabla = self::tabla( 'oportunidades' );
		$filas = $wpdb->get_results( $wpdb->prepare( "SELECT id, titulo, contacto_id, empresa_id FROM %i WHERE titulo = %s", $tabla, $titulo ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		foreach ( $filas as $fila ) {
			if ( ! $contacto_id && ! $empresa_id ) {
				return $fila;
			}
			if ( ( $contacto_id && (int) $fila->contacto_id === (int) $contacto_id ) || ( $empresa_id && (int) $fila->empresa_id === (int) $empresa_id ) ) {
				return $fila;
			}
		}

		return null;
	}

	/**
	 * ¿Existe ya esa tarea?
	 *
	 * @param string      $asunto      Asunto.
	 * @param int         $contacto_id Contacto.
	 * @param string|null $vence       Vencimiento.
	 * @return bool
	 */
	public static function tarea_existe( $asunto, $contacto_id, $vence ) {
		global $wpdb;
		$tabla = self::tabla( 'actividades' );
		if ( ! empty( $vence ) ) {
			return (bool) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i WHERE tipo = 'tarea' AND asunto = %s AND contacto_id = %d AND vence_en = %s",
					$tabla,
					(string) $asunto,
					(int) $contacto_id,
					(string) $vence
				)
			);
		}

		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE tipo = 'tarea' AND asunto = %s AND contacto_id = %d",
				$tabla,
				(string) $asunto,
				(int) $contacto_id
			)
		);
	}

	/**
	 * Alta directa de una oportunidad (importación).
	 *
	 * @param array $datos titulo, contacto_id, empresa_id, etapa_id, importe, cierre, notas.
	 * @return bool
	 */
	public static function insertar_oportunidad( $datos ) {
		global $wpdb;
		$ahora  = current_time( 'mysql' );
		$etapa  = $wpdb->get_row( $wpdb->prepare( 'SELECT tipo FROM %i WHERE id = %d', self::tabla( 'etapas' ), (int) ( $datos['etapa_id'] ?? 0 ) ) );
		$estado = 'abierta';
		$cierre = null;

		if ( $etapa && 'ganada' === $etapa->tipo ) {
			$estado = 'ganada';
			$cierre = $ahora;
		} elseif ( $etapa && 'perdida' === $etapa->tipo ) {
			$estado = 'perdida';
			$cierre = $ahora;
		}

		$ok = $wpdb->insert(
			self::tabla( 'oportunidades' ),
			array(
				'titulo'         => (string) ( $datos['titulo'] ?? '' ),
				'contacto_id'    => (int) ( $datos['contacto_id'] ?? 0 ),
				'empresa_id'     => (int) ( $datos['empresa_id'] ?? 0 ),
				'etapa_id'       => (int) ( $datos['etapa_id'] ?? 0 ),
				'importe'        => (float) ( $datos['importe'] ?? 0 ),
				'cierre_previsto' => (string) ( $datos['cierre'] ?? '' ),
				'estado'         => $estado,
				'propietario_id' => get_current_user_id(),
				'notas'          => (string) ( $datos['notas'] ?? '' ),
				'created_at'     => $ahora,
				'updated_at'     => $ahora,
			),
			array( '%s', '%d', '%d', '%d', '%f', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		if ( $ok ) {
			self::evento( 'oportunidad', (int) $wpdb->insert_id, 'creado', 'Oportunidad importada: ' . (string) ( $datos['titulo'] ?? '' ) );
		}

		return (bool) $ok;
	}

	/**
	 * Alta directa de una tarea (importación).
	 *
	 * @param array $datos asunto, detalle, contacto_id, oportunidad_id, vence, hecha.
	 * @return bool
	 */
	public static function insertar_tarea( $datos ) {
		global $wpdb;
		$ahora = current_time( 'mysql' );
		$hecha = ! empty( $datos['hecha'] ) ? 1 : 0;

		$ok = $wpdb->insert(
			self::tabla( 'actividades' ),
			array(
				'tipo'           => 'tarea',
				'asunto'         => (string) ( $datos['asunto'] ?? '' ),
				'detalle'        => (string) ( $datos['detalle'] ?? '' ),
				'contacto_id'    => (int) ( $datos['contacto_id'] ?? 0 ),
				'oportunidad_id' => (int) ( $datos['oportunidad_id'] ?? 0 ),
				'vence_en'       => ! empty( $datos['vence'] ) ? (string) $datos['vence'] : null,
				'hecha'          => $hecha,
				'hecha_en'       => $hecha ? $ahora : null,
				'user_id'        => get_current_user_id(),
				'created_at'     => $ahora,
			),
			array( '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%d', '%s' )
		);

		if ( $ok ) {
			self::evento( 'tarea', (int) $wpdb->insert_id, 'creado', 'Tarea importada: ' . (string) ( $datos['asunto'] ?? '' ) );
		}

		return (bool) $ok;
	}

	/**
	 * Texto comparable: minúsculas y sin acentos.
	 *
	 * @param string $texto Texto.
	 * @return string
	 */
	public static function normalizar_texto( $texto ) {
		return trim( str_replace(
			array( 'á', 'é', 'í', 'ó', 'ú', 'ü', 'ñ' ),
			array( 'a', 'e', 'i', 'o', 'u', 'u', 'n' ),
			strtolower( (string) $texto )
		) );
	}

	/**
	 * Símbolo de la moneda configurada.
	 *
	 * @return string
	 */
	public static function moneda() {
		return '€';
	}

	/**
	 * Importe con formato español.
	 *
	 * @param float $importe Importe.
	 * @return string
	 */
	public static function dinero( $importe ) {
		return number_format_i18n( (float) $importe, 2 ) . ' ' . self::moneda();
	}
}
