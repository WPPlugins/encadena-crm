<?php
/**
 * Registro estático de módulos. Un módulo apagado no se carga: su fichero no se incluye.
 *
 * @package EncadenaCRM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registro y estado de los módulos.
 */
class Encadena_CRM_Modulos {

	const OPCION = 'encadena_crm_modulos';

	/**
	 * Todos los módulos, construidos o previstos.
	 *
	 * @return array
	 */
	public static function registro() {
		return array(
			'contactos'    => array(
				'nombre'      => __( 'Contacts', 'encadena-crm' ),
				'descripcion' => __( 'People and companies, with their record and their history.', 'encadena-crm' ),
				'fichero'     => 'includes/class-encadena-crm-contactos.php',
				'clase'       => 'Encadena_CRM_Contactos',
				'construido'  => true,
			),
			'embudo'       => array(
				'nombre'      => __( 'Pipeline', 'encadena-crm' ),
				'descripcion' => __( 'Opportunities by stage, with amount and expected date.', 'encadena-crm' ),
				'fichero'     => 'includes/class-encadena-crm-embudo.php',
				'clase'       => 'Encadena_CRM_Embudo',
				'construido'  => true,
			),
			'tareas'       => array(
				'nombre'      => __( 'Tasks', 'encadena-crm' ),
				'descripcion' => __( 'What needs doing, with a date and a warning when it is overdue.', 'encadena-crm' ),
				'fichero'     => 'includes/class-encadena-crm-tareas.php',
				'clase'       => 'Encadena_CRM_Tareas',
				'construido'  => true,
			),
			'presupuestos' => array(
				'nombre'      => __( 'Quotes', 'encadena-crm' ),
				'descripcion' => __( 'Templates, PDF and client acceptance by link.', 'encadena-crm' ),
				'fichero'     => 'includes/class-encadena-crm-presupuestos.php',
				'clase'       => 'Encadena_CRM_Presupuestos',
				'construido'  => true,
			),
		);
	}

	/**
	 * Módulos con fichero en disco.
	 *
	 * @param array $modulo Entrada del registro.
	 * @return bool
	 */
	public static function disponible( $modulo ) {
		return ! empty( $modulo['fichero'] ) && file_exists( ENCADENA_CRM_DIR . $modulo['fichero'] );
	}

	/**
	 * Estado guardado de todos los módulos.
	 *
	 * @return array id => bool
	 */
	public static function estados() {
		$guardado = get_option( self::OPCION, array() );
		if ( ! is_array( $guardado ) ) {
			$guardado = array();
		}

		$salida = array();
		foreach ( self::registro() as $id => $modulo ) {
			$salida[ $id ] = array_key_exists( $id, $guardado )
				? (bool) $guardado[ $id ]
				: ( ! empty( $modulo['construido'] ) && self::disponible( $modulo ) );
		}
		return $salida;
	}

	/**
	 * ¿Está encendido y tiene fichero?
	 *
	 * @param string $id Identificador.
	 * @return bool
	 */
	public static function activo( $id ) {
		$estados = self::estados();
		$registro = self::registro();
		return ! empty( $estados[ $id ] ) && isset( $registro[ $id ] ) && self::disponible( $registro[ $id ] );
	}

	/**
	 * Los que se cargan de verdad.
	 *
	 * @return array
	 */
	public static function activos() {
		$salida = array();
		foreach ( self::registro() as $id => $modulo ) {
			if ( self::activo( $id ) ) {
				$salida[ $id ] = $modulo;
			}
		}
		return $salida;
	}

	/**
	 * Guarda el estado completo. Los módulos sin construir se quedan apagados.
	 *
	 * @param array $recibidos id => cualquier valor verdadero.
	 */
	public static function guardar( $recibidos ) {
		$limpios = array();
		foreach ( self::registro() as $id => $modulo ) {
			$limpios[ $id ] = ! empty( $modulo['construido'] )
				&& self::disponible( $modulo )
				&& ! empty( $recibidos[ $id ] );
		}
		update_option( self::OPCION, $limpios );
	}
}
