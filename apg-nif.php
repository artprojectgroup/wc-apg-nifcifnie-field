<?php
/*
Plugin Name: WC - APG NIF/CIF/NIE Field
Requires Plugins: woocommerce
Version: 5.0.0
Plugin URI: https://wordpress.org/plugins/wc-apg-nifcifnie-field/
Description: Add to WooCommerce a NIF/CIF/NIE field.
Author URI: https://artprojectgroup.es/
Author: Art Project Group
License: GNU General Public License v3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html
Requires at least: 5.0
Requires PHP: 7.4
WC requires at least: 5.6
WC tested up to: 11.3.1
Text Domain: wc-apg-nifcifnie-field
Domain Path: /languages

@package   WC_APG_NIFCIFNIE_Field
@category Core
@author Art Project Group
*/

// Igual no deberías poder abrirme.
defined( 'ABSPATH' ) || exit;

/**
 * Constante con la ruta base del plugin.
 *
 * @var string
 */
define( 'DIRECCION_apg_nif', plugin_basename( __FILE__ ) );

/**
 * Constante con la versión actual del plugin.
 *
 * @var string
 */
define( 'VERSION_apg_nif', '5.0.0' );

// Funciones generales de APG. Siempre con ruta absoluta: varios plugins de APG tienen un
// archivo con este mismo nombre, y una ruta relativa puede resolverse contra el
// `include_path` y cargar el de otro plugin.
include_once plugin_dir_path( __FILE__ ) . 'includes/admin/funciones-apg.php';

/**
 * Comprueba si la petición actual puede ejecutar una migración de datos del plugin.
 *
 * Las migraciones cuelgan de `admin_init`, que se dispara para cualquier usuario
 * identificado que abra el Escritorio (incluido un suscriptor en su perfil). Sin esta
 * comprobación, cualquiera de ellos lanzaría consultas masivas sobre `usermeta`,
 * `postmeta` y la tabla de metadatos de HPOS.
 *
 * Además toma un bloqueo de 5 minutos para que dos peticiones simultáneas no ejecuten
 * la misma migración a la vez.
 *
 * @return bool true si la petición puede migrar (y ha tomado el bloqueo).
 */
function apg_nif_puede_migrar() {
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_woocommerce' ) ) {
		return false;
	}

	// Bloqueo simple para evitar ejecuciones solapadas.
	if ( get_transient( 'apg_nif_migrando' ) ) {
		return false;
	}
	set_transient( 'apg_nif_migrando', '1', 5 * MINUTE_IN_SECONDS );

	return true;
}

/**
 * Libera el bloqueo tomado por {@see apg_nif_puede_migrar()}.
 *
 * @return void
 */
function apg_nif_libera_migracion() {
	delete_transient( 'apg_nif_migrando' );
}

/**
 * Migra claves de usermeta antiguas a las nuevas y registra la versión de migración.
 *
 * - `_billing_nif`  -> `billing_nif`
 * - `_shipping_nif` -> `shipping_nif`
 *
 * Se ejecuta una sola vez si la opción `apg_nif_actualizado` es menor que 4.1.
 *
 * @global \wpdb $wpdb Objeto de base de datos de WordPress.
 * @return void
 */
function apg_nif_actualiza_usermeta() {
	global $wpdb;

	// Versión que registramos tras la última actualización.
	$version = get_option( 'apg_nif_actualizado', '0.0.0' );

	// Si la versión anterior es menor que la 4.1 ejecuta la actualización.
	if ( version_compare( $version, '4.1', '<' ) ) {
		// `admin_init` se ejecuta para cualquier usuario identificado que abra el
		// Escritorio: la migración sólo puede lanzarla quien administra la tienda.
		if ( ! apg_nif_puede_migrar() ) {
			return;
		}

		// Migra _billing_nif a billing_nif.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "UPDATE {$wpdb->usermeta} SET meta_key = 'billing_nif' WHERE meta_key = '_billing_nif'" );

		// Migra _shipping_nif a shipping_nif.
		$wpdb->query( "UPDATE {$wpdb->usermeta} SET meta_key = 'shipping_nif' WHERE meta_key = '_shipping_nif'" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// Marcamos que ya actualizamos los usermeta.
		update_option( 'apg_nif_actualizado', VERSION_apg_nif );

		apg_nif_libera_migracion();
	}
}
add_action( 'admin_init', 'apg_nif_actualiza_usermeta' );

/**
 * Ejecuta una sola vez la normalización de los metadatos de NIF de pedidos tras
 * actualizar a la versión que usa `_billing_nif` / `_shipping_nif` como clave canónica.
 *
 * Migra las claves heredadas sin guion bajo (`billing_nif` / `shipping_nif`) a la
 * canónica con guion bajo —en postmeta y HPOS— y deduplica, sin esperar a que el
 * propietario pulse el botón de limpieza. Se ejecuta solo en el admin (nunca en el
 * frontend, para no penalizar el checkout) y una única vez, gracias a la opción
 * `apg_nif_meta_pedido_migrado`. En tiendas muy grandes el botón de ajustes y el
 * script WP-CLI siguen disponibles como alternativa.
 *
 * @return void
 */
function apg_nif_migra_meta_pedido() {
	$migrado = get_option( 'apg_nif_meta_pedido_migrado' );
	// La 4.14.1 corrige la detección de la tabla HPOS (`wc_orders_meta`). Si una versión
	// anterior marcó la migración como hecha (cuando solo se tocaba postmeta), se vuelve a
	// ejecutar una vez para migrar también los pedidos guardados en HPOS.
	if ( $migrado && version_compare( $migrado, '4.14.1', '>=' ) ) {
		return;
	}

	// La función vive en includes/clases/admin/pedidos.php, que se carga en el admin
	// (apg_nif_registra_opciones, admin_init). Si todavía no está disponible, se
	// reintentará en la siguiente carga del admin sin marcar la migración como hecha.
	if ( ! function_exists( 'apg_nif_normaliza_meta_duplicados' ) ) {
		return;
	}

	// Sólo quien administra la tienda puede lanzar la normalización masiva de metadatos.
	if ( ! apg_nif_puede_migrar() ) {
		return;
	}

	apg_nif_normaliza_meta_duplicados();
	update_option( 'apg_nif_meta_pedido_migrado', VERSION_apg_nif );

	apg_nif_libera_migracion();
}
add_action( 'admin_init', 'apg_nif_migra_meta_pedido', 20 );

// ¿Está activo WooCommerce?
include_once ABSPATH . 'wp-admin/includes/plugin.php';
if ( is_plugin_active( 'woocommerce/woocommerce.php' ) || is_network_only_plugin( 'woocommerce/woocommerce.php' ) ) {

	/**
	 * Declara compatibilidad con HPOS (`custom_order_tables`), Checkout Blocks (`cart_checkout_blocks`)
	 * y caché de instancias de producto (`product_instance_caching`).
	 *
	 * @return void
	 */
	add_action( 'before_woocommerce_init', function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'product_instance_caching', __FILE__, true );
		}
	} );

	/**
	 * Clase principal del campo NIF/CIF/NIE para WooCommerce.
	 *
	 * Registra páginas de administración, opciones, *screen IDs* y carga
	 * las clases que implementan la lógica de pedido, "Mi cuenta" y direcciones.
	 */
	class APG_Campo_NIF {

		/**
		 * Inicializa acciones y carga clases auxiliares.
		 */
		public function __construct() {
			add_action( 'admin_menu', array( $this, 'apg_nif_admin_menu' ), 15 );
			add_action( 'admin_init', array( $this, 'apg_nif_registra_opciones' ) );
			add_action( 'woocommerce_screen_ids', array( $this, 'apg_nif_screen_id' ) );

			// Carga funciones externas.
			include_once plugin_dir_path( __FILE__ ) . 'includes/clases/fiscal.php';
			include_once plugin_dir_path( __FILE__ ) . 'includes/clases/pedido.php';
			include_once plugin_dir_path( __FILE__ ) . 'includes/clases/vies-pendientes.php';
			include_once plugin_dir_path( __FILE__ ) . 'includes/clases/registros.php';
			include_once plugin_dir_path( __FILE__ ) . 'includes/clases/mi-cuenta.php';
			include_once plugin_dir_path( __FILE__ ) . 'includes/clases/direcciones.php';
		}

		/**
		 * Renderiza la pestaña/formulario de configuración del plugin.
		 *
		 * @return void
		 */
		public function apg_nif_tab() {
			if ( 'comprobador' === self::pestana_actual() ) {
				APG_NIF_Comprobador::pantalla();

				return;
			}

			include plugin_dir_path( __FILE__ ) . 'includes/formulario.php';
		}

		/**
		 * Pestaña abierta en la página de ajustes: `ajustes` o `comprobador`.
		 *
		 * @return string
		 */
		public static function pestana_actual() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Sólo elige qué pestaña se pinta; no cambia nada.
			$pestana = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

			return 'comprobador' === $pestana ? 'comprobador' : 'ajustes';
		}

		/**
		 * Pinta las pestañas de la página de ajustes con el marcado nativo de WordPress.
		 *
		 * @param string $actual Pestaña abierta.
		 * @return void
		 */
		public static function pestanas( $actual ) {
			$pestanas = array(
				'ajustes'     => __( 'Settings', 'wc-apg-nifcifnie-field' ),
				'comprobador' => __( 'Tax data check', 'wc-apg-nifcifnie-field' ),
			);

			echo '<nav class="nav-tab-wrapper woo-nav-tab-wrapper">';
			foreach ( $pestanas as $clave => $nombre ) {
				$url = admin_url( 'admin.php?page=wc-apg-nifcifnie-field' . ( 'ajustes' === $clave ? '' : '&tab=' . $clave ) );
				printf(
					'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
					esc_url( $url ),
					$actual === $clave ? ' nav-tab-active' : '',
					$actual === $clave ? ' aria-current="page"' : '',
					esc_html( $nombre )
				);
			}
			echo '</nav>';
		}

		/**
		 * Añade el submenú de ajustes dentro de WooCommerce.
		 *
		 * @return void
		 */
		public function apg_nif_admin_menu() {
			$apg_nif_pantalla = add_submenu_page(
				'woocommerce',
				esc_attr__( 'APG NIF/CIF/NIE field', 'wc-apg-nifcifnie-field' ),
				esc_attr__( 'NIF/CIF/NIE field', 'wc-apg-nifcifnie-field' ),
				'manage_woocommerce',
				'wc-apg-nifcifnie-field',
				array( $this, 'apg_nif_tab' )
			);

			// Ayuda contextual. Se engancha al hook que devuelve add_submenu_page() para que sólo
			// se cargue en esta pantalla y no en el resto del escritorio.
			if ( $apg_nif_pantalla ) {
				include_once plugin_dir_path( __FILE__ ) . 'includes/clases/class-apg-nif-help.php';
				add_action( 'load-' . $apg_nif_pantalla, array( 'APG_NIF_Help', 'add_tabs' ) );
			}

			// Comprobador de datos fiscales: pestaña de esta misma página, que sólo lee pedidos.
			include_once plugin_dir_path( __FILE__ ) . 'includes/clases/admin/comprobador.php';
		}

		/**
		 * Registra opciones, valida dependencias (SOAP/VIES) y carga clases de admin.
		 *
		 * @return void
		 */
		public function apg_nif_registra_opciones() {
			// Comprueba si existe la librería SOAP cuando VIES está habilitado.
			$apg_nif_settings = get_option( 'apg_nif_settings' );
			if ( isset( $apg_nif_settings['validacion_vies'] ) && '1' === $apg_nif_settings['validacion_vies'] && ! class_exists( 'SoapClient' ) ) {
				add_action( 'admin_notices', 'apg_nif_requiere_soap' );

				// Desactiva VIES en memoria para esta petición (sin SOAP no puede validarse).
				$apg_nif_settings['validacion_vies'] = '0';
				$GLOBALS['apg_nif_settings']         = $apg_nif_settings;

				// La opción sólo se reescribe si quien navega administra la tienda: `admin_init`
				// también se dispara para usuarios sin permisos sobre los ajustes.
				if ( current_user_can( 'manage_woocommerce' ) ) {
					update_option( 'apg_nif_settings', $apg_nif_settings );
				}
			}

			register_setting(
				'apg_nif_settings_group',
				'apg_nif_settings',
				array(
					'sanitize_callback' => 'apg_nif_sanitiza_opciones',
				)
			);

			// Carga funciones externas exclusivas del Panel de Administración.
			include_once plugin_dir_path( __FILE__ ) . 'includes/clases/admin/pedidos.php';
			include_once plugin_dir_path( __FILE__ ) . 'includes/clases/admin/usuario.php';
		}

		/**
		 * Añade el *screen ID* del submenú a la lista de WooCommerce para cargar assets.
		 *
		 * @param array<int,string> $woocommerce_screen_ids IDs de pantallas de WooCommerce.
		 * @return array<int,string> IDs de pantallas con el nuevo valor incluido.
		 */
		public function apg_nif_screen_id( $woocommerce_screen_ids ) {
			$woocommerce_screen_ids[] = 'woocommerce_page_wc-apg-nifcifnie-field';

			return $woocommerce_screen_ids;
		}
	}

	/**
	 * Sanitiza y normaliza las opciones del plugin.
	 *
	 * - Aplica valores predeterminados.
	 * - Sanitiza textos y checkboxes.
	 * - Normaliza `prioridad` a entero en formato string.
	 *
	 * @param array<string,mixed> $opciones Valores recibidos desde el formulario de ajustes.
	 * @return array<string,mixed> Opciones saneadas y normalizadas.
	 */
	function apg_nif_sanitiza_opciones( $opciones ) {
		$predeterminadas = array(
			// Campos de texto.
			'etiqueta'          => 'NIF/CIF/NIE',
			'placeholder'       => __( 'NIF/CIF/NIE number', 'wc-apg-nifcifnie-field' ),
			'error'             => __( 'Please enter a valid NIF/CIF/NIE.', 'wc-apg-nifcifnie-field' ),
			'prioridad'         => '31',
			// Importe a partir del cual el campo de facturación es obligatorio ('' = desactivado).
			'importe_requerido' => '',
			// Checkboxes.
			'requerido'         => '0',
			'requerido_envio'   => '0',
			'mostrar_envio'     => '0',
			'validacion'        => '0',
			// Consulta en registros oficiales de fuera de la UE (Noruega, Suiza…).
			'validacion_registro' => '0',
			// VIES.
			'validacion_vies'   => '0',
			'etiqueta_vies'     => 'NIF/CIF/NIE/VAT number',
			'placeholder_vies'  => __( 'NIF/CIF/NIE/VAT number', 'wc-apg-nifcifnie-field' ),
			'error_vies'        => __( 'Please enter a valid VIES VAT number.', 'wc-apg-nifcifnie-field' ),
			'error_vies_max'    => __( 'Error: maximum number of concurrent requests exceeded.', 'wc-apg-nifcifnie-field' ),
			// EORI.
			'validacion_eori'   => '0',
			'etiqueta_eori'     => 'NIF/CIF/NIE/EORI number',
			'placeholder_eori'  => __( 'NIF/CIF/NIE/EORI number', 'wc-apg-nifcifnie-field' ),
			'error_eori'        => __( 'Please enter a valid EORI number.', 'wc-apg-nifcifnie-field' ),
			'eori_paises'       => array(),
			// País que decide la exención: 'facturacion' (lo de siempre) o 'woocommerce'.
			'exencion_pais'     => 'facturacion',
			// Si VIES no responde: '0' cobra el IVA (lo de siempre), '1' aplica la exención y la revisa después.
			'vies_provisional'  => '0',
		);

		$opciones = wp_parse_args( $opciones, $predeterminadas );

		// Importe mínimo: el campo del formulario es de tipo `number`, así que llega con punto
		// decimal. Se admite también la coma y se descartan los valores vacíos, negativos o cero.
		$importe_requerido = (float) str_replace( ',', '.', wc_clean( (string) $opciones['importe_requerido'] ) );
		$importe_requerido = $importe_requerido > 0 ? (string) $importe_requerido : '';

		return array(
			'etiqueta'          => sanitize_text_field( $opciones['etiqueta'] ),
			'placeholder'       => sanitize_text_field( $opciones['placeholder'] ),
			'error'             => sanitize_text_field( $opciones['error'] ),
			'prioridad'         => strval( intval( $opciones['prioridad'] ) ),
			'importe_requerido' => $importe_requerido,
			'requerido'         => '1' === $opciones['requerido'] ? '1' : '0',
			'requerido_envio'   => '1' === $opciones['requerido_envio'] ? '1' : '0',
			'mostrar_envio'     => '1' === $opciones['mostrar_envio'] ? '1' : '0',
			'validacion'        => '1' === $opciones['validacion'] ? '1' : '0',
			'validacion_registro' => '1' === $opciones['validacion_registro'] ? '1' : '0',
			'validacion_vies'   => '1' === $opciones['validacion_vies'] ? '1' : '0',
			'etiqueta_vies'     => sanitize_text_field( $opciones['etiqueta_vies'] ),
			'placeholder_vies'  => sanitize_text_field( $opciones['placeholder_vies'] ),
			'error_vies'        => sanitize_text_field( $opciones['error_vies'] ),
			'error_vies_max'    => sanitize_text_field( $opciones['error_vies_max'] ),
			'validacion_eori'   => '1' === $opciones['validacion_eori'] ? '1' : '0',
			'etiqueta_eori'     => sanitize_text_field( $opciones['etiqueta_eori'] ),
			'placeholder_eori'  => sanitize_text_field( $opciones['placeholder_eori'] ),
			'error_eori'        => sanitize_text_field( $opciones['error_eori'] ),
			'eori_paises'       => is_array( $opciones['eori_paises'] ) ? array_map( 'sanitize_text_field', $opciones['eori_paises'] ) : array(),
			'exencion_pais'     => 'woocommerce' === $opciones['exencion_pais'] ? 'woocommerce' : 'facturacion',
			'vies_provisional'  => '1' === $opciones['vies_provisional'] ? '1' : '0',
		);
	}

	/**
	 * Inicializa el plugin tras cargar WooCommerce (evita errores en llamadas WC).
	 *
	 * @return void
	 */
	add_action( 'woocommerce_loaded', function () {
		new APG_Campo_NIF();
	} );
} else {
	/**
	 * Muestra un aviso en el admin cuando WooCommerce no está activo y desactiva el plugin.
	 *
	 * @return void
	 */
	add_action( 'admin_notices', 'apg_nif_requiere_wc' );
}

/**
 * Muestra el aviso de requerir WooCommerce y desactiva este plugin.
 *
 * @global array<string,string> $apg_nif Datos generales del plugin.
 * @return void
 */
function apg_nif_requiere_wc() {
	global $apg_nif;

	// El aviso sólo interesa a quien puede resolverlo.
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	echo '<div class="notice notice-error is-dismissible" id="wc-apg-nifcifnie-field"><h3>' . esc_html( $apg_nif['plugin'] ) . '</h3><h4>' . esc_html__( 'This plugin requires WooCommerce active to run!', 'wc-apg-nifcifnie-field' ) . '</h4></div>';

	// `deactivate_plugins()` no comprueba permisos por su cuenta.
	deactivate_plugins( DIRECCION_apg_nif );
}

/**
 * Muestra el aviso de que falta la extensión SOAP cuando se habilita la validación VIES.
 *
 * @global array<string,string> $apg_nif Datos generales del plugin.
 * @return void
 */
function apg_nif_requiere_soap() {
	global $apg_nif;

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	$enlace = '<a href="https://www.php.net/manual/en/class.soapclient.php" target="_blank" rel="noopener noreferrer">SoapClient</a>';

	echo '<div class="notice notice-error is-dismissible" id="wc-apg-nifcifnie-field"><h3>' . esc_html( $apg_nif['plugin'] ) . '</h3><h4>' . wp_kses(
		sprintf(
			/* translators: %s: link to the SoapClient PHP class documentation. */
			__( 'This plugin requires the %s PHP class active to run!', 'wc-apg-nifcifnie-field' ),
			$enlace
		),
		array(
			'a' => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		)
	) . '</h4></div>';
}

/**
 * Registra el *uninstall hook* en la activación del plugin.
 *
 * @return void
 */
function apg_nif_instalar() {
	register_uninstall_hook( __FILE__, 'apg_nif_desinstalar' );
}
register_activation_hook( __FILE__, 'apg_nif_instalar' );

/**
 * Quita la revisión programada de exenciones provisionales al desactivar el plugin.
 *
 * La lista de pedidos pendientes se conserva: al reactivarlo se sigue revisando.
 *
 * @return void
 */
function apg_nif_desactivar() {
	wp_clear_scheduled_hook( 'apg_nif_revisa_vies' );
}
register_deactivation_hook( __FILE__, 'apg_nif_desactivar' );

/**
 * Elimina opciones y *transients* del plugin en su desinstalación.
 *
 * Además de las opciones fijas, borra los *transients* con nombre dinámico:
 * la caché de consultas a VIES (`apg_vies_*`) y EORI (`apg_eori_*`) y el
 * resultado de la limpieza de metadatos por usuario.
 *
 * @global \wpdb $wpdb Objeto de base de datos de WordPress.
 * @return void
 */
function apg_nif_desinstalar() {
	global $wpdb;

	// Transients de nombre fijo.
	delete_transient( 'apg_nif_plugin' );
	delete_transient( 'apg_nif_duplicados' );

	// Opciones del plugin.
	delete_option( 'apg_nif_settings' );
	delete_option( 'apg_nif_actualizado' );
	delete_option( 'apg_nif_meta_pedido_migrado' );
	delete_option( 'apg_nif_vies_pendientes' );
	wp_clear_scheduled_hook( 'apg_nif_revisa_vies' );

	// Transients de nombre dinámico (caché de VIES/EORI y resultado de la limpieza).
	foreach ( array( 'apg_vies_', 'apg_eori_', 'apg_reg_', 'apg_nif_limpieza_resultado_' ) as $prefijo ) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . $prefijo ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . $prefijo ) . '%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	wp_cache_flush();
}