<?php
/**
 * Desinstalación.
 *
 * Por defecto NO se borran contactos, oportunidades ni tareas: son datos del negocio.
 * Para borrarlos también, define ENCADENA_CRM_BORRAR_DATOS como true en wp-config.php.
 *
 * @package EncadenaCRM
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'encadena_crm_esquema' );
delete_option( 'encadena_crm_modulos' );

global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_encadena_crm_%' OR option_name LIKE '_transient_timeout_encadena_crm_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

if ( defined( 'ENCADENA_CRM_BORRAR_DATOS' ) && ENCADENA_CRM_BORRAR_DATOS ) {
	// Las nueve tablas del esquema (ver Encadena_CRM_BD::instalar). Si se añade una
// tabla nueva, va también aquí o se queda en la base de datos para siempre.
	foreach ( array( 'presupuesto_lineas', 'presupuestos', 'papelera', 'eventos', 'actividades', 'oportunidades', 'etapas', 'contactos', 'empresas' ) as $encadena_crm_tabla ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'ecrm_' . $encadena_crm_tabla ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- borrado de datos al desinstalar.
	}
}
