<?php
/**
 * API REST del CRM.
 *
 * @package EncadenaCRM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Endpoints propios.
 */
class Encadena_CRM_REST {

	/**
	 * Engancha las rutas.
	 */
	public static function arrancar() {
		add_action( 'rest_api_init', array( __CLASS__, 'rutas' ) );
	}

	/**
	 * Rutas del CRM.
	 */
	public static function rutas() {
		register_rest_route(
			'encadena-crm/v1',
			'/oportunidad/(?P<id>\d+)/etapa',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'mover_oportunidad' ),
				'permission_callback' => static function () {
					return current_user_can( 'encadena_crm_editar' );
				},
				'args'                => array(
					'etapa' => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
		register_rest_route(
			'encadena-crm/v1',
			'/embudo',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'fragmento_embudo' ),
				'permission_callback' => static function () {
					return current_user_can( 'encadena_crm_ver' );
				},
			)
		);
	}

	/**
	 * Cuerpo del embudo ya pintado, para refrescarlo sin recargar la página.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function fragmento_embudo() {
		if ( ! class_exists( 'Encadena_CRM_Embudo' ) ) {
			return new WP_Error( 'ecrm_modulo_apagado', __( 'The Pipeline module is turned off.', 'encadena-crm' ), array( 'status' => 503 ) );
		}
		return new WP_REST_Response( Encadena_CRM_Embudo::fragmento(), 200 );
	}

	/**
	 * Mueve una oportunidad de etapa.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function mover_oportunidad( $request ) {
		if ( ! class_exists( 'Encadena_CRM_Embudo' ) ) {
			return new WP_Error( 'ecrm_modulo_apagado', __( 'The Pipeline module is turned off.', 'encadena-crm' ), array( 'status' => 503 ) );
		}

		$resultado = Encadena_CRM_Embudo::mover( (int) $request['id'], (int) $request->get_param( 'etapa' ) );
		if ( is_wp_error( $resultado ) ) {
			return $resultado;
		}

		return new WP_REST_Response( $resultado, 200 );
	}
}
