<?php
/**
 * Plugin Name:       Encadena CRM
 * Plugin URI:        https://farowp.com/encadena-crm
 * Description:       CRM for WordPress: contacts, sales pipeline, tasks and quotes with PDF and client acceptance by link. Your data stays on your site.
 * Version: 0.7.7
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            fwp
 * Author URI:        https://farowp.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       encadena-crm
 * Domain Path:       /languages
 *
 * @package EncadenaCRM
 */

defined( 'ABSPATH' ) || exit;

define( 'ENCADENA_CRM_VERSION', '0.7.7' );
define( 'ENCADENA_CRM_ESQUEMA', '3' );
define( 'ENCADENA_CRM_FILE', __FILE__ );
define( 'ENCADENA_CRM_DIR', plugin_dir_path( __FILE__ ) );
define( 'ENCADENA_CRM_URL', plugin_dir_url( __FILE__ ) );

require_once ENCADENA_CRM_DIR . 'includes/class-encadena-crm-bd.php';
require_once ENCADENA_CRM_DIR . 'includes/class-encadena-crm-modulos.php';
require_once ENCADENA_CRM_DIR . 'includes/class-encadena-crm-csv.php';
require_once ENCADENA_CRM_DIR . 'includes/class-encadena-crm-papelera.php';
require_once ENCADENA_CRM_DIR . 'includes/class-encadena-crm-inicio.php';

// Actualizaciones desde farowp.com. El fichero no viaja en el ZIP del directorio de
// WordPress.org (allí manda su propio sistema), así que la carga va condicionada.
if ( file_exists( ENCADENA_CRM_DIR . 'includes/class-encadena-crm-actualizaciones.php' ) ) {
	require_once ENCADENA_CRM_DIR . 'includes/class-encadena-crm-actualizaciones.php';
}

register_activation_hook( __FILE__, array( 'Encadena_CRM_BD', 'instalar' ) );

/**
 * Arranca el plugin: esquema, módulos encendidos y REST.
 */
function encadena_crm_arrancar() {
	if ( get_option( 'encadena_crm_esquema' ) !== ENCADENA_CRM_ESQUEMA ) {
		Encadena_CRM_BD::instalar();
	}

	foreach ( Encadena_CRM_Modulos::activos() as $modulo ) {
		require_once ENCADENA_CRM_DIR . $modulo['fichero'];
		$clase = (string) $modulo['clase'];
		if ( class_exists( $clase ) && method_exists( $clase, 'arrancar' ) ) {
			$clase::arrancar();
		}
	}

	require_once ENCADENA_CRM_DIR . 'includes/class-encadena-crm-rest.php';
	Encadena_CRM_REST::arrancar();

	if ( is_admin() ) {
		require_once ENCADENA_CRM_DIR . 'includes/class-encadena-crm-admin.php';
		Encadena_CRM_Admin::arrancar();
		Encadena_CRM_CSV::arrancar();
		Encadena_CRM_Papelera::arrancar();
		Encadena_CRM_Inicio::arrancar();
	}
}
add_action( 'plugins_loaded', 'encadena_crm_arrancar', 5 );

if ( class_exists( 'Encadena_CRM_Actualizaciones' ) ) {
	new Encadena_CRM_Actualizaciones( plugin_basename( ENCADENA_CRM_FILE ), ENCADENA_CRM_VERSION );
}
