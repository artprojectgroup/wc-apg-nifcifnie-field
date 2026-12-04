<?php
/**
 * Campos NIF/CIF/NIE para el proceso de pedido (checkout clásico y bloques).
 *
 * - Añade/ordena campos (NIF, email, teléfono) en los formularios de dirección.
 * - Registra el campo adicional `apg/nif` para Checkout Blocks y Store API.
 * - Valida NIF/VAT local e internacional, VIES y EORI (AJAX y servidor).
 * - Aplica exención de IVA cuando procede (VIES y reglas de país).
 * - Carga JS de validación al vuelo y provee endpoints AJAX.
 *
 * @package WC_APG_NIFCIFNIE_Field
 */

// Igual no deberías poder abrirme.
defined( 'ABSPATH' ) || exit;

/**
 * Añade los campos en el Pedido.
 */
class APG_Campo_NIF_en_Pedido {
	
	/**
	 * Etiqueta del campo NIF (según ajustes o valor por defecto).
	 *
	 * @var string
	 */
	public $nombre_nif;

	/**
	 * Placeholder del campo NIF.
	 *
	 * @var string
	 */
	public $placeholder;

	/**
	 * Mensaje de error por NIF/VAT no válido.
	 *
	 * @var string
	 */
	public $mensaje_error;

	/**
	 * Prioridad del campo NIF en el formulario.
	 *
	 * Puede recibirse como string desde ajustes; en algunos filtros se castea a int.
	 *
	 * @var int|string
	 */
	public $priority;

	/**
	 * Mensaje de error VIES.
	 *
	 * @var string
	 */
	public $mensaje_vies;

	/**
	 * Mensaje de error por máximo de peticiones concurrentes VIES/SV.
	 *
	 * @var string
	 */
	public $mensaje_max;

	/**
	 * Mensaje de error EORI.
	 *
	 * @var string
	 */
	public $mensaje_eori;

	/**
	 * Listado ISO2 de países para validación internacional propia.
	 *
	 * @var array<int,string>
	 */
	public $listado_paises;

	/**
	 * País de facturación detectado en el flujo de Bloques (se reutiliza entre grupos).
	 *
	 * @var string
	 */
	private static $pais_bloques = '';

	/**
	 * Marca si la petición en curso es una validación al vuelo desde los endpoints AJAX
	 * públicos. Sólo en ese caso se limita el número de consultas a servicios externos:
	 * la comprobación con la que se decide el IVA del pedido nunca se limita.
	 *
	 * @var bool
	 */
	private $peticion_ajax_publica = false;

	/**
	 * Marca si la última exención calculada en esta petición es provisional: VIES no
	 * respondió y la tienda ha elegido aplicarla igualmente y revisarla después. Al crear
	 * el pedido, en la misma petición, se usa para dejarlo pendiente de comprobar.
	 *
	 * @var bool
	 */
	private $exencion_provisional = false;

	/**
	 * Comprueba si un prefijo ISO2 puede tratarse como código de país válido.
	 *
	 * Acepta los países soportados por el plugin y algunos alias usados por VIES.
	 *
	 * @param string $prefijo Prefijo de dos letras.
	 * @return bool
	 */
	private function apg_nif_es_prefijo_pais_valido( string $prefijo ): bool {
		$prefijo = strtoupper( $prefijo );
		return in_array( $prefijo, array_merge( $this->listado_paises, array( 'EL', 'XI' ) ), true );
	}

	/**
	 * Determina si el campo NIF debe mostrarse en el formulario de envío.
	 *
	 * Se controla desde la opción `mostrar_envio` del plugin.
	 *
	 * @return bool
	 */
	private function apg_nif_mostrar_campo_envio(): bool {
		global $apg_nif_settings;
        
		return ! isset( $apg_nif_settings['mostrar_envio'] ) || '1' === $apg_nif_settings['mostrar_envio'];
	}

	/**
	 * Devuelve el importe a partir del cual el campo NIF es obligatorio.
	 *
	 * Se controla desde la opción `importe_requerido` del plugin y sólo afecta
	 * al formulario de facturación.
	 *
	 * @global array<string,mixed> $apg_nif_settings
	 * @return float Importe configurado, o 0 si la opción está desactivada.
	 */
	private function apg_nif_importe_requerido(): float {
		global $apg_nif_settings;

		$importe = isset( $apg_nif_settings['importe_requerido'] ) ? (float) $apg_nif_settings['importe_requerido'] : 0;

		return $importe > 0 ? $importe : 0;
	}

	/**
	 * Determina si la petición actual es un contexto de compra con carrito activo.
	 *
	 * Evita que la obligatoriedad por importe se aplique en el Panel de Administración
	 * o en el formulario de direcciones de "Mi cuenta", donde el carrito no es relevante.
	 *
	 * @return bool
	 */
	private function apg_nif_es_contexto_de_compra(): bool {
		if ( ! function_exists( 'WC' ) || is_null( WC()->cart ) ) {
			return false;
		}

		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}

		// Checkout clásico por AJAX (`wc-ajax=checkout`) y Store API del Bloque de Finalizar compra.
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return true;
		}

		return function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' );
	}

	/**
	 * Devuelve el importe del carrito con el que comparar el mínimo configurado.
	 *
	 * Si los totales todavía no se han calculado en esta petición (por ejemplo, al encolar
	 * los scripts, antes de que se pinte la plantilla de Finalizar compra), se calculan aquí.
	 *
	 * @return float|null Total del carrito (impuestos incluidos) o null si no hay carrito o está vacío.
	 */
	private function apg_nif_total_del_carrito(): ?float {
		// Evita reentradas si el cálculo de totales acaba llamando de nuevo a esta comprobación.
		static $calculando = false;

		$carrito = WC()->cart;

		if ( is_null( $carrito ) || $carrito->is_empty() ) {
			return null;
		}

		$total = (float) $carrito->get_total( 'edit' );

		if ( $total <= 0 && ! $calculando ) {
			$calculando = true;
			$carrito->calculate_totals();
			$calculando = false;
			$total      = (float) $carrito->get_total( 'edit' );
		}

		return $total;
	}

	/**
	 * Comprueba si el importe del pedido alcanza el mínimo configurado.
	 *
	 * Hook: `apg_nif_importe_del_pedido` (permite comparar otro importe, por ejemplo
	 * el subtotal sin impuestos o sin gastos de envío).
	 *
	 * @return bool
	 */
	private function apg_nif_supera_importe_requerido(): bool {
		$importe = $this->apg_nif_importe_requerido();

		if ( $importe <= 0 || ! $this->apg_nif_es_contexto_de_compra() ) {
			return false;
		}

		$total = $this->apg_nif_total_del_carrito();

		if ( null === $total ) {
			return false;
		}

		$total = (float) apply_filters( 'apg_nif_importe_del_pedido', $total, $importe );

		// Pequeño margen para evitar falsos negativos por redondeo en coma flotante.
		return ( $total + 0.0001 ) >= $importe;
	}

	/**
	 * Determina si el campo NIF es obligatorio para un grupo concreto.
	 *
	 * Además de la obligatoriedad configurada en ajustes, el formulario de facturación
	 * puede volverse obligatorio a partir del importe indicado en `importe_requerido`.
	 * El formulario de envío nunca se ve afectado por ese importe.
	 *
	 * Permite anular por hook la obligatoriedad configurada en ajustes,
	 * de forma análoga a `apg_nif_skip_validation`.
	 *
	 * Hook: `apg_nif_skip_required`.
	 *
	 * @param string $group          Grupo de campos: `billing` o `shipping`.
	 * @param bool   $aplica_importe Si se tiene en cuenta la obligatoriedad por importe.
	 * @return bool
	 */
	private function apg_nif_es_campo_requerido( string $group, bool $aplica_importe = true ): bool {
		global $apg_nif_settings;

		$group                 = 'shipping' === $group ? 'shipping' : 'billing';
		$setting_key           = 'shipping' === $group ? 'requerido_envio' : 'requerido';
		$requerido_ajustes     = isset( $apg_nif_settings[ $setting_key ] ) && '1' === $apg_nif_settings[ $setting_key ];
		$requerido             = $requerido_ajustes || ( $aplica_importe && 'billing' === $group && $this->apg_nif_supera_importe_requerido() );
		$omitir_obligatoriedad = apply_filters( 'apg_nif_skip_required', false, $group, $requerido_ajustes, $setting_key );

		return $requerido && ! $omitir_obligatoriedad;
	}

	/**
	 * Determina si el campo puede marcarse como obligatorio de forma nativa en Bloques.
	 *
	 * La API de campos adicionales del Bloque de Finalizar compra no distingue entre
	 * facturación y envío, así que sólo puede usarse cuando ambos grupos son obligatorios
	 * por ajustes (la obligatoriedad por importe se resuelve en la validación del plugin,
	 * porque el campo se registra en `woocommerce_init`, antes de que exista el carrito).
	 *
	 * @return bool
	 */
	private function apg_nif_requerido_nativo_bloques(): bool {
		return $this->apg_nif_es_campo_requerido( 'billing', false )
			&& $this->apg_nif_es_campo_requerido( 'shipping', false )
			&& $this->apg_nif_mostrar_campo_envio();
	}

	/**
	 * Detecta si el formulario clásico de envío está realmente en uso.
	 *
	 * Se considera activo únicamente si el cliente ha marcado
	 * "Enviar a una dirección diferente".
	 *
	 * @return bool
	 */
	private function apg_nif_checkout_clasico_tiene_envio_activo(): bool {
		$campos                    = $this->apg_nif_campos_enviados_al_comprar();
		$ship_to_different_address = isset( $campos['ship_to_different_address'] ) ? $campos['ship_to_different_address'] : '';

		// WooCommerce sólo mira que no esté vacío (WC_Checkout::get_posted_data()). Con
		// wc_string_to_bool() el «on» que mandan algunos checkouts, FunnelKit entre ellos,
		// se leía como «no» y el NIF de envío se quedaba sin validar.
		return '' !== $ship_to_different_address && ! in_array( strtolower( $ship_to_different_address ), array( '0', 'no', 'false' ), true );
	}

	/**
	 * Indica si el formulario pide el NIF sólo en el envío y no envía el de facturación.
	 *
	 * Hay checkouts que piden primero la dirección de envío y copian sus campos a la de
	 * facturación (FunnelKit con «Facturación igual que envío», el más usado), pero sólo los
	 * campos que conocen: `billing_nif` ni siquiera llega. Entonces el NIF del cliente es el
	 * de envío. Si el formulario trae el campo de facturación, aunque vacío, no se toca nada.
	 *
	 * @param array<string,mixed> $enviado Datos tal como llegan del formulario.
	 * @return bool
	 */
	private function apg_nif_formulario_sin_nif_de_facturacion( array $enviado ): bool {
		return ! array_key_exists( 'billing_nif', $enviado ) && isset( $enviado['shipping_nif'] ) && '' !== trim( (string) $enviado['shipping_nif'] );
	}

	/**
	 * Inicializa hooks de campos, validación y AJAX (clásico y bloques).
	 *
	 * Hooks destacados:
	 * - Filtros de campos clásicos: `woocommerce_default_address_fields`,
	 *   `woocommerce_billing_fields`, `woocommerce_shipping_fields`.
	 * - Bloques / Store API: registro de campo adicional, sanitización, schema y prioridad.
	 * - Validaciones: `woocommerce_checkout_process` (clásico) y
	 *   `woocommerce_blocks_validate_location_address_fields` (bloques).
	 * - JS y AJAX: encola scripts y endpoints para VAT/VIES/EORI.
	 *
	 * @global array<string,mixed> $apg_nif_settings
	 * @return void
	 */
    public function __construct() {
        global $apg_nif_settings;

		// Listado de países que se pueden validar.
        $this->listado_paises = array(
            'AL', // Albania.
            'AD', // Andorra.
            'AT', // Austria.
            'AR', // Argentina.
            'AX', // Islas de Åland.
            'BR', // Brasil.
            'BE', // Bélgica. 
            'BG', // Bulgaria. 
            'BY', // Bielorusia. 
            'CH', // Suiza.
            'CL', // Chile.
            'CO', // Colombia.
            'CY', // Chipre. 
            'CZ', // República Checa.
            'DE', // Alemania. 
            'DK', // Dinamarca. 
            'EE', // Estonia. 
            'ES', // España. 
            'EU', // Unión Europea. 
            'FI', // Finlandia.
            'FO', // Islas Feroe.
            'FR', // Francia. 
            'GB', // Gran Bretaña. 
            'GR', // Grecia.
            'HR', // Croacia. 
            'HU', // Hungría. 
            'IE', // Irlanda.
            'IS', // Islandia. 
            'IT', // Italia. 
            'LI', // Liechtenstein.
            'LT', // Lituania. 
            'LU', // Luxemburgo. 
            'LV', // Letonia.
            'MC', // Mónaco.
            'MD', // Moldavia.
            'ME', // Montenegro.
            'MK', // Macedonia del Norte.
            'MT', // Malta. 
            'MX', // México.
            'NL', // Países Bajos. 
            'NO', // Noruega. 
            'PE', // Perú.
            'PL', // Polonia. 
            'PT', // Portugal. 
            'RO', // Rumanía. 
            'RS', // Serbia. 
            'SE', // Suecia.             
            'SI', // Eslovenia. 
            'SK', // República Eslovaca.
            'SM', // San Marino.
            'UA', // Ucrania.
            'UY', // Uruguay.
            // Fuera de Europa, con algoritmo portado de python-stdnum.
            'AU', // Australia.
            'AZ', // Azerbaiyán.
            'CA', // Canadá.
            'CN', // China.
            'EC', // Ecuador.
            'EG', // Egipto.
            'GH', // Ghana.
            'GT', // Guatemala.
            'IL', // Israel.
            'IN', // India.
            'JP', // Japón.
            'KE', // Kenia.
            'KR', // Corea del Sur.
            'MA', // Marruecos.
            'NZ', // Nueva Zelanda.
            'PK', // Pakistán.
            'PY', // Paraguay.
            'RU', // Rusia.
            'SG', // Singapur.
            'SV', // El Salvador.
            'TH', // Tailandia.
            'TN', // Túnez.
            'TR', // Turquía.
            'TW', // Taiwán.
            'VE', // Venezuela.
            'VN', // Vietnam.
            'ZA', // Sudáfrica.
        );

        add_filter( 'woocommerce_default_address_fields', array( $this, 'apg_nif_campos_de_direccion' ) );
        add_filter( 'woocommerce_billing_fields', array( $this, 'apg_nif_formulario_de_facturacion' ) );
        add_filter( 'woocommerce_shipping_fields', array( $this, 'apg_nif_formulario_de_envio' ) );
		add_filter( 'woocommerce_shipping_fields', array( $this, 'apg_nif_forzar_oculta_campo_envio' ), 9999 );
		add_filter( 'woocommerce_checkout_fields', array( $this, 'apg_nif_forzar_oculta_campo_envio_checkout' ), 9999 );
        add_action( 'after_setup_theme', array( $this, 'apg_nif_traducciones' ) );
        // Y otra vez cuando WPML o Polylang fijan o cambian el idioma de la petición.
        add_action( 'wpml_language_has_switched', array( $this, 'apg_nif_traducciones' ) );
        add_action( 'pll_language_defined', array( $this, 'apg_nif_traducciones' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'apg_nif_forzar_oculta_campo_envio_ui' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'apg_nif_carga_campo_obligatorio' ) );

		// Estado de obligatoriedad en vivo: el total del pedido puede cambiar durante la compra.
		if ( isset( $apg_nif_settings['importe_requerido'] ) && (float) $apg_nif_settings['importe_requerido'] > 0 ) {
			add_action( 'wp_ajax_nopriv_apg_nif_estado_obligatorio', array( $this, 'apg_nif_estado_obligatorio' ) );
			add_action( 'wp_ajax_apg_nif_estado_obligatorio', array( $this, 'apg_nif_estado_obligatorio' ) );
		}
		// Normaliza la clave del NIF en el checkout clásico (WooCommerce guarda los
		// campos personalizados como `_billing_nif`; lo unificamos a `billing_nif`).
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'apg_nif_normaliza_nif_checkout_clasico' ), 20, 2 );

		// El NIF del checkout clásico y de «Mi cuenta» lo guarda WooCommerce tras un
		// wc_clean(), que deja pasar etiquetas escritas como `< div`: se limpia antes.
		// Lo ya guardado (pedidos anteriores a este arreglo) lo pinta WooCommerce en la
		// pantalla del pedido con wp_kses_post(), que rearma etiquetas escritas como `< div`.
		add_filter( 'woocommerce_admin_billing_fields', array( $this, 'apg_nif_limpia_campos_del_pedido' ), 99 );
		add_filter( 'woocommerce_admin_shipping_fields', array( $this, 'apg_nif_limpia_campos_del_pedido' ), 99 );

		foreach ( array( 'billing_nif', 'shipping_nif' ) as $apg_nif_campo ) {
			add_filter( 'woocommerce_process_checkout_field_' . $apg_nif_campo, 'apg_nif_limpia_numero' );
			add_filter( 'woocommerce_process_myaccount_field_' . $apg_nif_campo, 'apg_nif_limpia_numero' );
		}

		// Bloques.
        add_action( 'woocommerce_init', array( $this, 'apg_nif_formulario_bloques' ) );
        add_action( 'woocommerce_set_additional_field_value', array( $this, 'apg_nif_retrocompatibilidad_formulario_bloques' ), 10, 4 );
        add_filter( 'woocommerce_get_default_value_for_apg/nif', array( $this, 'apg_nif_retrocompatibilidad_campo_formulario_bloques' ), 10, 3 );
        add_action( 'woocommerce_blocks_loaded', array( $this, 'apg_nif_recarga_checkout' ) );
        add_action( 'woocommerce_blocks_checkout_enqueue_data', array( $this, 'apg_nif_textos_bloques_traducidos' ) );

		// Validación (solo si está activa en ajustes).
        $valida_en_checkout = (
            ( isset( $apg_nif_settings['validacion'] ) && '1' === $apg_nif_settings['validacion'] ) ||  // Valida el campo NIF/CIF/NIE
            ( isset( $apg_nif_settings['validacion_vies'] ) && '1' === $apg_nif_settings['validacion_vies'] ) || // Valida el número VIES
            ( isset( $apg_nif_settings['validacion_eori'] ) && '1' === $apg_nif_settings['validacion_eori'] ) // Valida el número EORI
        );

        if ( $valida_en_checkout ) {
            add_action( 'woocommerce_checkout_process', array( $this, 'apg_nif_validacion_de_campo' ) );
        }

		// Obligatoriedad en el checkout clásico, comprobada sobre lo enviado y no sobre la
		// definición del campo, que los editores de campos pueden sustituir.
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'apg_nif_obligatoriedad_clasico' ), 10, 2 );

		// Validación en el Bloque de Finalizar compra. Se registra siempre, porque además del
		// formato también resuelve la obligatoriedad por grupo y por importe, que la API nativa
		// de Bloques no puede cubrir (no distingue entre facturación y envío).
        add_action( 'woocommerce_blocks_validate_location_address_fields', array( $this, 'apg_nif_validacion_de_campo_bloques' ), 10, 3 );

		// Carga el JavaScript (cuando haya algún tipo de validación activa).
        if ( $valida_en_checkout ) {
            if ( function_exists( 'has_block' ) && has_block( 'woocommerce/checkout', wc_get_page_id( 'checkout' ) ) ) {
                add_action( 'enqueue_block_assets', array( $this, 'apg_nif_carga_ajax' ) );
            } else {
                add_action( 'wp_enqueue_scripts', array( $this, 'apg_nif_carga_ajax' ) );
            }
        }
        
		// Endpoints AJAX en función de la validación configurada.
        // Validación al vuelo
        if ( isset( $apg_nif_settings['validacion'] ) && '1' === $apg_nif_settings['validacion'] ) {
            add_action( 'wp_ajax_nopriv_apg_nif_valida_VAT', array( $this, 'apg_nif_valida_VAT' ) );
            add_action( 'wp_ajax_apg_nif_valida_VAT', array( $this, 'apg_nif_valida_VAT' ) );
        }
        
		// VIES.
        if ( isset( $apg_nif_settings['validacion_vies'] ) && '1' === $apg_nif_settings['validacion_vies'] ) {
            add_action( 'wp_ajax_nopriv_apg_nif_valida_VIES', array( $this, 'apg_nif_valida_VIES' ) );
            add_action( 'wp_ajax_apg_nif_valida_VIES', array( $this, 'apg_nif_valida_VIES' ) );
            add_action( 'woocommerce_checkout_update_order_review', array( $this, 'apg_nif_quita_iva' ) );
            add_action( 'wc_ajax_nopriv_apg_nif_quita_iva_bloques', array( $this, 'apg_nif_quita_iva_bloques' ) );
            add_action( 'wc_ajax_apg_nif_quita_iva_bloques', array( $this, 'apg_nif_quita_iva_bloques' ) );

			// La exención se recalcula con los datos definitivos justo antes de que se
			// calculen los totales del pedido, en los dos flujos de compra. Sin esto, la
			// marca de exención guardada en la sesión por una llamada AJAX anterior
			// sobreviviría aunque el pedido acabe enviándose con otro NIF u otro país.
			// Clásico: WC_Checkout::process_checkout() dispara `woocommerce_checkout_process`
			// antes de update_session() -> WC()->cart->calculate_totals().
			add_action( 'woocommerce_checkout_process', array( $this, 'apg_nif_revalida_exencion_clasico' ), 5 );
			// Bloques/Store API: `woocommerce_store_api_checkout_update_customer_from_request`
			// se dispara antes de CartController::calculate_totals(), con el cliente ya
			// actualizado a partir de la petición.
			add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( $this, 'apg_nif_revalida_exencion_bloques' ), 10, 2 );

			// Exención provisional (VIES no respondió): el pedido recién creado queda pendiente
			// de comprobar. Los dos hooks llegan después de la revalidación de arriba.
			add_action( 'woocommerce_checkout_order_created', array( $this, 'apg_nif_marca_exencion_provisional' ) );
			add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'apg_nif_marca_exencion_provisional' ) );
			// WooCommerce anterior a la 7.2 sólo tiene el nombre antiguo del hook de Bloques. En
			// las versiones nuevas no se engancha: sigue existiendo, pero como obsoleto y avisando.
			if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '7.2', '<' ) ) {
				add_action( 'woocommerce_blocks_checkout_order_processed', array( $this, 'apg_nif_marca_exencion_provisional' ) );
			}
        }
		
		// EORI.
        if ( isset( $apg_nif_settings['validacion_eori'] ) && '1' === $apg_nif_settings['validacion_eori'] ) {
            add_action( 'wp_ajax_nopriv_apg_nif_valida_EORI', array( $this, 'apg_nif_valida_EORI' ) );
            add_action( 'wp_ajax_apg_nif_valida_EORI', array( $this, 'apg_nif_valida_EORI' ) );
        }
    }

	/**
	 * Lee los ajustes y configura etiquetas, placeholders y mensajes traducibles.
	 *
	 * También adapta los textos cuando están activos VIES/EORI.
	 *
	 * @global array<string,mixed> $apg_nif_settings
	 * @return void
	 */
    public function apg_nif_traducciones() {
        global $apg_nif_settings;

        // Se vuelve a leer la opción: la copia global se carga con el plugin, antes de que
        // WPML o Polylang registren el filtro que traduce los textos guardados en ella
        // (declarados en wpml-config.xml), y con esa copia la etiqueta y los mensajes salían
        // siempre en el idioma en que se escribieron.
        // Sólo se refrescan los textos: el resto de la copia global puede haberse ajustado en
        // memoria (por ejemplo, VIES se apaga si falta SoapClient) y no debe pisarse.
        $leidos = get_option( 'apg_nif_settings' );
        if ( is_array( $leidos ) ) {
            $apg_nif_settings = is_array( $apg_nif_settings ) ? $apg_nif_settings : array();
            foreach ( array( 'etiqueta', 'placeholder', 'error', 'etiqueta_vies', 'placeholder_vies', 'error_vies', 'error_vies_max', 'etiqueta_eori', 'placeholder_eori', 'error_eori' ) as $texto ) {
                if ( isset( $leidos[ $texto ] ) ) {
                    $apg_nif_settings[ $texto ] = $leidos[ $texto ];
                }
            }
        }

        $this->nombre_nif    = isset( $apg_nif_settings['etiqueta'] ) && $apg_nif_settings['etiqueta'] ? sanitize_text_field( $apg_nif_settings['etiqueta'] ) : esc_attr__( 'NIF/CIF/NIE', 'wc-apg-nifcifnie-field' ); // Nombre original del campo.
        $this->placeholder   = isset( $apg_nif_settings['placeholder'] ) && $apg_nif_settings['placeholder'] ? sanitize_text_field( $apg_nif_settings['placeholder'] ) : esc_attr_x( 'NIF/CIF/NIE number', 'placeholder', 'wc-apg-nifcifnie-field' ); // Nombre original del placeholder.
        $this->mensaje_error = isset( $apg_nif_settings['error'] ) && $apg_nif_settings['error'] ? sanitize_text_field( $apg_nif_settings['error'] ) : esc_attr__( 'Please enter a valid NIF/CIF/NIE.', 'wc-apg-nifcifnie-field' ); // Mensaje de error.
        $this->priority      = isset( $apg_nif_settings['prioridad'] ) ? esc_attr( $apg_nif_settings['prioridad'] ) : 31; // Prioridad del campo.
                
		// VIES.
        if ( isset( $apg_nif_settings['validacion_vies'] ) && '1' === $apg_nif_settings['validacion_vies'] ) {
            $this->nombre_nif   = isset( $apg_nif_settings['etiqueta_vies'] ) && $apg_nif_settings['etiqueta_vies'] ? sanitize_text_field( $apg_nif_settings['etiqueta_vies'] ) : esc_attr__( 'NIF/CIF/NIE/VAT number', 'wc-apg-nifcifnie-field' ); // Nombre modificado del campo.
            $this->placeholder  = isset( $apg_nif_settings['placeholder_vies'] ) && $apg_nif_settings['placeholder_vies'] ? sanitize_text_field( $apg_nif_settings['placeholder_vies'] ) : esc_attr_x( 'NIF/CIF/NIE/VAT number', 'placeholder', 'wc-apg-nifcifnie-field' ); // Nombre modificado del placeholder.
            $this->mensaje_vies = isset( $apg_nif_settings['error_vies'] ) && $apg_nif_settings['error_vies'] ? sanitize_text_field( $apg_nif_settings['error_vies'] ) : esc_attr__( 'Please enter a valid VIES VAT number.', 'wc-apg-nifcifnie-field' ); // Mensaje de error.
            $this->mensaje_max  = isset( $apg_nif_settings['error_vies_max'] ) && $apg_nif_settings['error_vies_max'] ? sanitize_text_field( $apg_nif_settings['error_vies_max'] ) : esc_attr__( 'Error: maximum number of concurrent requests exceeded.', 'wc-apg-nifcifnie-field' ); // Mensaje de error.
        }
		
		// EORI.
        if ( isset( $apg_nif_settings['validacion_eori'] ) && '1' === $apg_nif_settings['validacion_eori'] ) {
            $this->nombre_nif   = isset( $apg_nif_settings['etiqueta_eori'] ) && $apg_nif_settings['etiqueta_eori'] ? sanitize_text_field( $apg_nif_settings['etiqueta_eori'] ) : esc_attr__( 'NIF/CIF/NIE/EORI number', 'wc-apg-nifcifnie-field' ); // Nombre modificado del campo.
            $this->placeholder  = isset( $apg_nif_settings['placeholder_eori'] ) && $apg_nif_settings['placeholder_eori'] ? sanitize_text_field( $apg_nif_settings['placeholder_eori'] ) : esc_attr_x( 'NIF/CIF/NIE/EORI number', 'placeholder', 'wc-apg-nifcifnie-field' ); // Nombre modificado del placeholder.
            $this->mensaje_eori = isset( $apg_nif_settings['error_eori'] ) && $apg_nif_settings['error_eori'] ? sanitize_text_field( $apg_nif_settings['error_eori'] ) : esc_attr__( 'Please enter a valid EORI number.', 'wc-apg-nifcifnie-field' ); // Mensaje de error.
        }
    }

	/**
	 * Limpia el NIF que WooCommerce va a pintar en la pantalla del pedido.
	 *
	 * Cubre el campo del plugin (`nif`) y el campo adicional del Bloque de Finalizar
	 * compra (`apg/nif`, guardado por WooCommerce como `_wc_{grupo}/apg/nif`), también en
	 * pedidos guardados antes de que el número se limpiara al guardarse.
	 *
	 * Hooks: `woocommerce_admin_billing_fields`, `woocommerce_admin_shipping_fields`.
	 *
	 * @param array<string,array<string,mixed>> $campos Campos de la dirección.
	 * @return array<string,array<string,mixed>>
	 */
	public function apg_nif_limpia_campos_del_pedido( $campos ) {
		if ( ! is_array( $campos ) ) {
			return $campos;
		}

		foreach ( $campos as $clave => $campo ) {
			if ( ( 'nif' === $clave || false !== strpos( (string) $clave, 'apg/nif' ) ) && is_array( $campo ) && isset( $campo['value'] ) ) {
				$campos[ $clave ]['value'] = apg_nif_limpia_numero( $campo['value'] );
			}
		}

		return $campos;
	}

	/**
	 * Pasa al Bloque de Finalizar compra la etiqueta en el idioma de la petición.
	 *
	 * WooCommerce guarda la etiqueta del campo al registrarlo en `woocommerce_init`, y
	 * WPML o Polylang pueden fijar el idioma después (Polylang, con el idioma tomado del
	 * contenido, no lo sabe hasta `wp`). Cuando se pintan los datos del bloque el idioma ya
	 * está decidido, así que se corrigen ahí los textos en `wcSettings`, antes de que los
	 * lean los scripts del bloque.
	 *
	 * Hook: `woocommerce_blocks_checkout_enqueue_data`.
	 *
	 * @return void
	 */
	public function apg_nif_textos_bloques_traducidos() {
		$textos = array(
			'label'         => $this->nombre_nif,
			/* translators: %s is the field label (e.g., NIF/CIF/NIE) */
			'optionalLabel' => sprintf( esc_attr__( '%s (optional)', 'wc-apg-nifcifnie-field' ), $this->nombre_nif ),
			'title'         => $this->placeholder,
		);

		wp_add_inline_script(
			'wc-settings',
			'(function(t){var c=window.wcSettings&&window.wcSettings.defaultFields&&window.wcSettings.defaultFields["apg/nif"];if(!c){return;}c.label=t.label;c.optionalLabel=t.optionalLabel;if(c.attributes){c.attributes.title=t.title;}})(' . wp_json_encode( $textos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ');',
			'after'
		);
	}

	/**
	 * Ajusta los campos de dirección por defecto (clásico y excepciones de Bloques).
	 *
	 * - Inserta `nif` con su etiqueta/placeholder/prioridad.
	 * - Opcionalmente añade `email` y `phone`.
	 * - Fuerza actualización de totales en `postcode` y `state`.
	 * - En Checkout de Bloques, solo se ejecuta en la pantalla del diseñador de campos
	 *   (para compatibilidad con *Checkout Field Editor for WooCommerce*).
	 *
	 * Hook: `woocommerce_default_address_fields`.
	 *
	 * @param array<string,array<string,mixed>> $campos Estructura de campos de dirección por defecto.
	 * @return array<string,array<string,mixed>> Campos ajustados.
	 */
	public function apg_nif_campos_de_direccion( $campos ) {
		// En tiendas con Checkout Blocks, este filtro también se reutiliza en "Mi cuenta".
		// Debe omitirse tanto en el checkout de bloques renderizado como en sus peticiones
		// REST/Store API, o WooCommerce puede tratar el NIF como campo nativo de dirección
		// y validarlo por su cuenta antes de que intervenga el plugin.
        if ( class_exists( 'WC_Blocks_Utils' ) && WC_Blocks_Utils::has_block_in_page( wc_get_page_id( 'checkout' ), 'woocommerce/checkout' ) ) {
			// Compatibilidad con Checkout Field Editor for WooCommerce.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Sólo identifica la pantalla del diseñador de campos para decidir qué campos se devuelven; no cambia nada.
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Ídem.
			$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
			$es_checkout_bloques = function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' );
			$es_store_api_bloques = defined( 'REST_REQUEST' ) && REST_REQUEST;
			// El diseñador de campos de Checkout Field Editor for WooCommerce es la única
			// pantalla en la que sí hay que devolver el campo; es `page` Y `tab` a la vez,
			// así que la negación de esa pareja es un OR, no un AND.
			$es_disenador_de_campos = ( 'checkout_form_designer' === $page && 'fields' === $tab );

			if ( ! $es_disenador_de_campos && ( $es_checkout_bloques || $es_store_api_bloques ) ) {
            	return $campos;
			}
        }

        $campos['nif'] = array(
            'label'       => $this->nombre_nif,
            'placeholder' => $this->placeholder,
            'priority'    => (int) $this->priority,
            'required'    => $this->apg_nif_es_campo_requerido( 'billing' ),
        );

        if ( apply_filters( 'apg_nif_add_fields', true ) ) { // Si no quieren añadirse: add_filter( 'apg_nif_add_fields', '__return_false' );
            // El correo electrónico no forma parte de los campos de dirección de WooCommerce:
            // se añade para que esté también en el formulario de envío. Si ya existe, se
            // respeta tal cual esté definido.
            if ( ! isset( $campos['email'] ) ) {
                $campos['email'] = array(
                    'label'        => esc_attr__( 'Email address', 'wc-apg-nifcifnie-field' ),
                    'required'     => false,
                    'type'         => 'email',
                    'validate'     => array(
                        'email',
                    ),
                    'autocomplete' => 'email username',
                    'priority'     => 110,
                );
            }

            // El teléfono sí lo trae WooCommerce, con la obligatoriedad que haya elegido el
            // administrador en Personalizar > WooCommerce > Finalizar compra. No se toca:
            // sólo se añade si falta, respetando esa misma configuración. Redefinirlo lo
            // dejaba siempre como opcional y devolvía a la vista el campo que se hubiera
            // ocultado.
            $telefono = $this->apg_nif_visibilidad_del_telefono();

            if ( ! isset( $campos['phone'] ) && 'hidden' !== $telefono ) {
                $campos['phone'] = array(
                    'label'        => esc_attr__( 'Phone', 'wc-apg-nifcifnie-field' ),
                    'required'     => 'required' === $telefono,
                    'type'         => 'tel',
                    'validate'     => array(
                        'phone',
                    ),
                    'autocomplete' => 'tel',
                    'priority'     => 100,
                );
            }
        }

		// Fuerza actualización de totales al cambiar Código postal o Provincia.
        $campos['postcode']['class'][] = 'update_totals_on_change';
        $campos['state']['class'][]    = 'update_totals_on_change';

        return $campos;
    }

	/**
	 * Devuelve cómo ha configurado el administrador el campo Teléfono.
	 *
	 * Hook de WooCommerce: Personalizar > WooCommerce > Finalizar compra.
	 *
	 * @return string `required`, `optional` o `hidden`.
	 */
	private function apg_nif_visibilidad_del_telefono(): string {
		if ( is_callable( array( '\Automattic\WooCommerce\Utilities\CartCheckoutUtils', 'get_phone_field_visibility' ) ) ) {
			return (string) \Automattic\WooCommerce\Utilities\CartCheckoutUtils::get_phone_field_visibility();
		}

		return (string) get_option( 'woocommerce_checkout_phone_field', 'required' );
	}

	/**
	 * Ajusta requerimiento de `billing_nif` en el formulario de facturación (clásico).
	 *
	 * Hook: `woocommerce_billing_fields`.
	 *
	 * @param array<string,array<string,mixed>> $campos Campos de facturación.
	 * @return array<string,array<string,mixed>>
	 */
    public function apg_nif_formulario_de_facturacion( $campos ) {
		if ( isset( $campos['billing_nif'] ) && is_array( $campos['billing_nif'] ) ) {
        	$campos['billing_nif']['label']       = $this->nombre_nif;
        	$campos['billing_nif']['placeholder'] = $this->placeholder;
        	$campos['billing_nif']['priority']    = (int) $this->priority;
        	$campos['billing_nif']['required']    = $this->apg_nif_es_campo_requerido( 'billing' );
		}

        return $campos;
    }
    
	/**
	 * Registra el campo adicional `apg/nif` para Checkout Blocks y Store API.
	 *
	 * Efectos:
	 * - `woocommerce_register_additional_checkout_field`: añade el campo en la UI de bloques
	 *   y fija su orden mediante `priority` y `index` (estable incluso con Checkout Field Editor for WooCommerce).
	 * - `woocommerce_store_api_register_additional_field`: sincroniza con metadatos del pedido.
	 * - `woocommerce_sanitize_additional_field`: sanea el valor enviado.
	 * - `woocommerce_get_country_locale`: aplica la prioridad por país solo en el checkout de bloques (frontend).
	 *
	 * Hooks usados: woocommerce_register_additional_checkout_field,
	 *               woocommerce_store_api_register_additional_field,
	 *               woocommerce_sanitize_additional_field,
	 *               woocommerce_get_country_locale.
	 *
	 * @return void
	 */
    public function apg_nif_formulario_bloques() {
		// Solo marcar como "required" nativo cuando ambos grupos lo son por ajustes.
		$requerido_bloques = $this->apg_nif_requerido_nativo_bloques();

        if ( function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			$etiqueta      = $this->nombre_nif;
			$prioridad     = (int) $this->priority;
			$index_bloques = defined( 'THWCFD_VERSION' ) ? $prioridad * 10 : $prioridad;


			woocommerce_register_additional_checkout_field( array(
                'id'            => 'apg/nif',
                'label'         => $etiqueta,
                // translators: %s is the field label (e.g., NIF/CIF/NIE)
                'optionalLabel' => sprintf( esc_attr__( '%s (optional)', 'wc-apg-nifcifnie-field' ), $etiqueta ),
				'location'      => 'address',
                'required'      => $requerido_bloques,
                'type'          => 'text',
				'priority'      => $prioridad,
				'index'         => $index_bloques,
                'attributes'    => array(
                    'autocomplete'   => 'nif',
                    'data-attribute' => 'nif',
                    'title'          => $this->placeholder,
                ),
            ) );              
        }

        if ( function_exists( 'woocommerce_store_api_register_additional_field' ) ) {
            woocommerce_store_api_register_additional_field(
                'apg/nif',
                array(
                    'getter' => function ( $order, $group ) {
                        $meta_key = ( 'billing' === $group ) ? '_billing_nif' : '_shipping_nif';
                        $valor    = $order->get_meta( $meta_key );
                        if ( '' === (string) $valor ) {
                            $valor = $order->get_meta( ltrim( $meta_key, '_' ) ); // Retrocompatibilidad con pedidos antiguos.
                        }
                        return apg_nif_limpia_numero( $valor );
                    },
                    'setter' => function ( $order, $value, $group ) {
                        $meta_key = ( 'billing' === $group ) ? '_billing_nif' : '_shipping_nif';
                        $order->delete_meta_data( ltrim( $meta_key, '_' ) ); // Limpia la clave heredada sin guion bajo.
                        $order->delete_meta_data( $meta_key );
                        $order->add_meta_data( $meta_key, apg_nif_limpia_numero( sanitize_text_field( (string) $value ) ) );
                    },
                    'schema' => array(
                        'description' => $this->nombre_nif,
                        'type'        => 'string',
                        'context'     => array( 'view', 'edit' ),
                    ),
                )
            );
        }

		// Sanitiza el valor del campo adicional.
        add_action( 'woocommerce_sanitize_additional_field', function ( $field_value, $field_key ) {
            if ( 'apg/nif' === $field_key ) {
                $field_value    = strtoupper( preg_replace( '/[^A-Z0-9]/', '', strtoupper( apg_nif_cifras_latinas( (string) $field_value ) ) ) );
            }

            return $field_value;
        }, 10 , 2 );

		// Aplica prioridad al campo por país.
        add_filter( 'woocommerce_get_country_locale', function ( $locale ) {
			// No aplicar en admin, REST o si no estamos en la página de checkout.
			if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
				return $locale;
			}
			// Solo si el checkout usa bloques.
			if ( ! function_exists( 'has_block' ) || ! has_block( 'woocommerce/checkout', wc_get_page_id( 'checkout' ) ) ) {
				return $locale;
			}
			
			$prioridad     = (int) $this->priority;
			$index_bloques = defined( 'THWCFD_VERSION' ) ? $prioridad * 10 : $prioridad;

            foreach ( array_keys( WC()->countries->get_countries() ) as $iso ) {
                if ( ! isset( $locale[ $iso ]['address'] ) ) {
                    $locale[ $iso ]['address'] = array();
                }
				// Compatibilidad entre versiones de Blocks que resuelven distintas claves.
				foreach ( array( 'apg/nif', 'apg-nif' ) as $clave ) {
                	if ( ! isset( $locale[ $iso ]['address'][ $clave ] ) ) {
                    	$locale[ $iso ]['address'][ $clave ] = array();
                	}
                	$locale[ $iso ]['address'][ $clave ]['priority'] = $prioridad;
                	$locale[ $iso ]['address'][ $clave ]['index']    = $index_bloques;
				}
            }
            
            return $locale;
        } );
	}
    
	/**
	 * Registra callback de actualización en Store API (stub actual).
	 *
	 * Hook: `woocommerce_blocks_loaded`.
	 *
	 * @return void
	 */
    public function apg_nif_recarga_checkout() {
        if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
            woocommerce_store_api_register_update_callback( array(
                    'namespace' => 'apg_nif_valida_vies',
                    'callback'  => function () {
                        return array(); // Reemplaza a $this->apg_nif_quita_iva().
                    },
            ) );
       }
    }
    
	/**
	 * Retrocompatibilidad: guarda metadatos de NIF al establecer valor del campo adicional (bloques).
	 *
	 * Hook: `woocommerce_set_additional_field_value`.
	 *
	 * @param string             $key       Clave del campo adicional.
	 * @param mixed              $value     Valor recibido.
	 * @param string             $group     'billing' o 'shipping'.
	 * @param \WC_Data|\WC_Order $wc_object Objeto WooCommerce (pedido/datos).
	 * @return void
	 */
    public function apg_nif_retrocompatibilidad_formulario_bloques( $key, $value, $group, $wc_object ) {
		if ( 'apg/nif' !== $key ) {
			return;
		}

		$clave = ( 'billing' === $group ) ? '_billing_nif' : '_shipping_nif';

		// Elimina entradas previas para evitar duplicados (el setter del Store API puede
		// haber escrito ya el mismo dato en la misma solicitud) y la copia heredada sin guion bajo.
		$wc_object->delete_meta_data( ltrim( $clave, '_' ) );
		$wc_object->delete_meta_data( $clave );
		$wc_object->add_meta_data( $clave, apg_nif_limpia_numero( $value ) );
	}
	
	/**
	 * Retrocompatibilidad: obtiene valor por defecto del campo adicional a partir de metadatos (bloques).
	 *
	 * Hook: `woocommerce_get_default_value_for_apg/nif`.
	 *
	 * @param mixed              $value     Valor por defecto actual.
	 * @param string             $group     'billing' o 'shipping'.
	 * @param \WC_Data|\WC_Order $wc_object Objeto WooCommerce.
	 * @return string Valor a mostrar en el campo.
	 */
    public function apg_nif_retrocompatibilidad_campo_formulario_bloques( $value, $group, $wc_object ) {
		$clave = ( 'billing' === $group ) ? '_billing_nif' : '_shipping_nif';
		$valor = $wc_object->get_meta( $clave );
		if ( '' === (string) $valor ) {
			$valor = $wc_object->get_meta( ltrim( $clave, '_' ) ); // Retrocompatibilidad con pedidos antiguos.
		}

		// Limpio al leer: WooCommerce guarda este valor como metadato del pedido cuando el
		// Store API no envía el campo, y lo pinta después en la pantalla del pedido.
		return apg_nif_limpia_numero( $valor );
	}

	/**
	 * Normaliza la clave del NIF al finalizar un pedido en el checkout clásico.
	 *
	 * WooCommerce guarda los campos personalizados de facturación/envío con prefijo
	 * de guion bajo (`_billing_nif` / `_shipping_nif`, ver WC_Checkout::create_order),
	 * que es la clave canónica del plugin (nativa de WooCommerce y la que leen los ERP).
	 * Este método elimina la copia heredada sin guion bajo (`billing_nif` / `shipping_nif`)
	 * que dejaban versiones anteriores y asegura el valor en `_billing_nif` / `_shipping_nif`,
	 * evitando metadatos duplicados. No afecta al checkout de bloques, que no dispara este hook.
	 *
	 * Hook: `woocommerce_checkout_update_order_meta`.
	 *
	 * @param int                  $order_id Id del pedido recién creado.
	 * @param array<string,mixed>  $data     Datos enviados en el checkout.
	 * @return void
	 */
	public function apg_nif_normaliza_nif_checkout_clasico( $order_id, $data ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$cambios = false;
		foreach ( array( 'billing', 'shipping' ) as $grupo ) {
			$canonica = '_' . $grupo . '_nif'; // Clave nativa de WooCommerce (con guion bajo).
			$heredada = $grupo . '_nif';       // Copia sin guion bajo de versiones anteriores.

			// Elimina la copia sin guion bajo que dejaban versiones anteriores del plugin.
			if ( '' !== (string) $order->get_meta( $heredada, true ) ) {
				$order->delete_meta_data( $heredada );
				$cambios = true;
			}

			// Asegura el valor canónico (con guion bajo) a partir de los datos enviados.
			// El campo del checkout clásico se llama `billing_nif` / `shipping_nif` (sin guion bajo).
			if ( isset( $data[ $heredada ] ) ) {
				$valor = sanitize_text_field( $data[ $heredada ] );
				$order->delete_meta_data( $canonica );
				if ( '' !== $valor ) {
					$order->add_meta_data( $canonica, $valor );
				}
				$cambios = true;
			}
		}

		// Formularios que sólo piden el NIF en el envío: se guarda también como el de
		// facturación, que es el que leen las facturas, los correos y los ERP.
		$enviado = $this->apg_nif_campos_enviados_al_comprar();
		if ( '' === (string) $order->get_meta( '_billing_nif', true ) && $this->apg_nif_formulario_sin_nif_de_facturacion( $enviado ) ) {
			$order->update_meta_data( '_billing_nif', apg_nif_limpia_numero( $enviado['shipping_nif'] ) );
			$cambios = true;
		}

		if ( $cambios ) {
			$order->save();
		}
	}

	/**
	 * Ajusta etiquetas/requerimientos en el formulario de envío (clásico).
	 *
	 * Copia prioridad/etiquetas de email/teléfono desde facturación si se ha optado por añadirlos.
	 *
	 * Hook: `woocommerce_shipping_fields`.
	 *
	 * @param array<string,array<string,mixed>> $campos Campos de envío.
	 * @return array<string,array<string,mixed>>
	 */
    public function apg_nif_formulario_de_envio( $campos ) {
		if ( ! $this->apg_nif_mostrar_campo_envio() ) {
			unset( $campos['shipping_nif'] );
			return $campos;
		}

		if ( isset( $campos['shipping_nif'] ) && is_array( $campos['shipping_nif'] ) ) {
        	$campos['shipping_nif']['label']    = $this->nombre_nif;
        	$campos['shipping_nif']['required'] = $this->apg_nif_es_campo_requerido( 'shipping' );
		}
        if ( apply_filters( 'apg_nif_add_fields', true ) ) { // Si no quieren añadirse: add_filter( 'apg_nif_add_fields', '__return_false' );
			// Sólo se consultan los campos de facturación si realmente van a usarse.
			$facturacion = WC()->countries->get_address_fields( WC()->countries->get_base_country(), 'billing_' );

			if ( isset( $campos['shipping_email'] ) && isset( $facturacion['billing_email'] ) ) {
            	$campos['shipping_email']['priority'] = $facturacion['billing_email']['priority'];
            	$campos['shipping_email']['label']    = $facturacion['billing_email']['label'];
			}
			if ( isset( $campos['shipping_phone'] ) && isset( $facturacion['billing_phone'] ) ) {
            	$campos['shipping_phone']['priority'] = $facturacion['billing_phone']['priority'];
            	$campos['shipping_phone']['label']    = $facturacion['billing_phone']['label'];
			}
        }
        
        return $campos;
    }

	/**
	 * Fuerza la eliminación del NIF de envío en el array de campos de envío (checkout clásico).
	 *
	 * @param array<string,array<string,mixed>> $campos Campos de envío.
	 * @return array<string,array<string,mixed>>
	 */
	public function apg_nif_forzar_oculta_campo_envio( $campos ) {
		if ( ! $this->apg_nif_mostrar_campo_envio() ) {
			unset( $campos['shipping_nif'] );
		}

		return $campos;
	}

	/**
	 * Fuerza la eliminación del NIF de envío en la estructura global de checkout.
	 *
	 * @param array<string,mixed> $campos Campos de checkout.
	 * @return array<string,mixed>
	 */
	public function apg_nif_forzar_oculta_campo_envio_checkout( $campos ) {
		if ( $this->apg_nif_mostrar_campo_envio() ) {
			return $campos;
		}

		if ( isset( $campos['shipping']['shipping_nif'] ) ) {
			unset( $campos['shipping']['shipping_nif'] );
		}

		return $campos;
	}

	/**
	 * Fallback UI: oculta el campo de envío en checkout clásico y bloques.
	 *
	 * Evita que integraciones de terceros lo vuelvan a pintar en frontend.
	 *
	 * @return void
	 */
	public function apg_nif_forzar_oculta_campo_envio_ui() {
		if ( $this->apg_nif_mostrar_campo_envio() || ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}

		wp_register_script( 'apg-nif-hide-shipping-field', '', array(), VERSION_apg_nif, true );
		wp_enqueue_script( 'apg-nif-hide-shipping-field' );
		wp_add_inline_script(
			'apg-nif-hide-shipping-field',
			"(function(){function hide(){var c=document.getElementById('shipping_nif_field');if(c){c.style.display='none';}var b=document.getElementById('shipping-apg-nif');if(b){var w=b.closest('.wc-block-components-address-form__apg-nif')||b.closest('.wc-block-components-text-input')||b.parentElement;if(w){w.style.display='none';}}}if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',hide);}else{hide();}if(window.MutationObserver){new MutationObserver(hide).observe(document.body,{childList:true,subtree:true});}})();"
		);
	}

	/**
	 * Encola el script que mantiene la etiqueta y el estado obligatorio del campo al día.
	 *
	 * Es necesario cuando el campo es obligatorio pero no puede registrarse como tal de forma
	 * nativa en Bloques (obligatoriedad por importe, o sólo en uno de los dos formularios) y,
	 * en cualquiera de los dos checkouts, cuando la obligatoriedad depende del importe: el total
	 * puede cambiar durante el proceso de compra (cupones, gastos de envío) sin recargar la página.
	 *
	 * Hook: `wp_enqueue_scripts`.
	 *
	 * @return void
	 */
	public function apg_nif_carga_campo_obligatorio() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-received' ) ) {
			return;
		}

		$es_bloques      = function_exists( 'has_block' ) && has_block( 'woocommerce/checkout', wc_get_page_id( 'checkout' ) );
		$dinamico        = $this->apg_nif_importe_requerido() > 0;
		$requerido       = $this->apg_nif_es_campo_requerido( 'billing' );
		$requerido_envio = $this->apg_nif_es_campo_requerido( 'shipping' );

		// En el checkout clásico WooCommerce ya pinta la etiqueta correcta al cargar la página,
		// así que sólo hace falta el script si el importe puede cambiar durante el proceso.
		$necesario_bloques = $es_bloques && ( $requerido || $requerido_envio ) && ! $this->apg_nif_requerido_nativo_bloques();

		if ( ! $dinamico && ! $necesario_bloques ) {
			return;
		}

		$dependencias = array( 'jquery' );
		if ( $es_bloques && wp_script_is( 'wp-data', 'registered' ) ) {
			$dependencias[] = 'wp-data';
		}

		wp_enqueue_script( 'apg_nif_campo_obligatorio', plugin_dir_url( DIRECCION_apg_nif ) . 'assets/js/campo-obligatorio-nif.js', $dependencias, VERSION_apg_nif, true );
		wp_localize_script(
			'apg_nif_campo_obligatorio',
			'apg_nif_obligatorio',
			array(
				'url'             => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( 'apg_nif_nonce' ),
				'bloques'         => $es_bloques,
				'dinamico'        => $dinamico,
				'requerido'       => $requerido,
				'requerido_envio' => $requerido_envio,
				'mostrar_envio'   => $this->apg_nif_mostrar_campo_envio(),
				'etiqueta'        => $this->nombre_nif,
			)
		);
	}

	/**
	 * Endpoint AJAX: devuelve si el campo es obligatorio ahora mismo en cada formulario.
	 *
	 * Permite que el checkout actualice la etiqueta cuando el total del pedido cambia
	 * (cupones, gastos de envío) sin duplicar en JavaScript las reglas del servidor.
	 *
	 * Actions: `wp_ajax_{apg_nif_estado_obligatorio, nopriv_apg_nif_estado_obligatorio}`.
	 *
	 * @return void  Finaliza con `wp_send_json_success` o `wp_send_json_error`.
	 */
	public function apg_nif_estado_obligatorio() {
		if ( ! check_ajax_referer( 'apg_nif_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'mensaje' => __( 'Invalid nonce.', 'wc-apg-nifcifnie-field' ) ), 403 );
		}

		wp_send_json_success(
			array(
				'requerido'       => $this->apg_nif_es_campo_requerido( 'billing' ),
				'requerido_envio' => $this->apg_nif_es_campo_requerido( 'shipping' ),
			)
		);
	}

	/**
	 * Aplica o retira la exención de IVA sobre el cliente actual.
	 *
	 * Hace exactamente lo que hacía el plugin antes de la 4.16.0: fijar el estado que
	 * corresponde al NIF/VAT y al país en curso. La única diferencia es la comprobación
	 * previa de que exista el objeto cliente.
	 *
	 * @param bool $exento Si el pedido queda exento de IVA.
	 * @return void
	 */
	private function apg_nif_aplica_exencion( bool $exento ): void {
		if ( ! function_exists( 'WC' ) || is_null( WC()->customer ) ) {
			return;
		}

		WC()->customer->set_is_vat_exempt( $exento );
	}

	/**
	 * Recalcula la exención de IVA al finalizar la compra en el checkout clásico.
	 *
	 * Hook: `woocommerce_checkout_process` (prioridad 5).
	 *
	 * WooCommerce ya ha verificado `woocommerce-process_checkout` antes de disparar este
	 * hook (ver WC_Checkout::process_checkout()); se vuelve a comprobar aquí para que la
	 * lectura de `$_POST` tenga su propia verificación y no dependa del llamador.
	 *
	 * @return void
	 */
	public function apg_nif_revalida_exencion_clasico() {
		// Sólo los campos del NIF y de los países, con el nonce verificado en el propio método.
		$campos = $this->apg_nif_campos_enviados_al_comprar();
		if ( empty( $campos ) ) {
			return;
		}

		$this->apg_nif_quita_iva( $campos );
	}

	/**
	 * Recalcula la exención de IVA en el Bloque de Finalizar compra (Store API).
	 *
	 * Los datos se leen del objeto cliente, que la Store API ya ha actualizado con la
	 * dirección y los campos adicionales de la petición, y no de lo que envíe el
	 * navegador a los endpoints AJAX del plugin.
	 *
	 * Hook: `woocommerce_store_api_checkout_update_customer_from_request`.
	 *
	 * @param \WC_Customer      $cliente  Cliente de la petición.
	 * @param \WP_REST_Request  $peticion Petición de la Store API.
	 * @return void
	 */
	public function apg_nif_revalida_exencion_bloques( $cliente, $peticion = null ) {
		if ( ! $cliente instanceof WC_Customer || ! $peticion instanceof WP_REST_Request ) {
			return;
		}

		// Sólo en el POST que realiza el pedido. Mientras el cliente rellena el formulario,
		// el Bloque envía peticiones PATCH continuamente y quien manda sobre la exención es
		// el endpoint AJAX del plugin, que ya recalcula en cada cambio del NIF o del país.
		// Intervenir en esas peticiones intermedias haría que un valor anterior volviese a
		// aplicarse y el IVA no reapareciera al cambiar a un número no válido.
		if ( 'POST' !== strtoupper( (string) $peticion->get_method() ) ) {
			return;
		}

		// Manda el NIF de facturación, como en el checkout clásico y en el endpoint AJAX
		// (que envía siempre `billing_nif`). Si no viaja ahí se mira el de envío, porque
		// hay configuraciones en las que el campo sólo se muestra en el formulario de
		// envío o se copia desde él con "usar la misma dirección para facturación": sin
		// este respaldo, un pedido legítimo perdería la exención al finalizar la compra.
		$nif = '';

		foreach ( array( 'billing_address', 'shipping_address' ) as $grupo ) {
			$direccion = $peticion[ $grupo ];

			if ( ! is_array( $direccion ) ) {
				continue;
			}

			foreach ( array( 'apg/nif', 'apg-nif' ) as $clave ) {
				if ( isset( $direccion[ $clave ] ) && '' !== trim( (string) $direccion[ $clave ] ) ) {
					$nif = trim( (string) $direccion[ $clave ] );
					break 2;
				}
			}
		}

		// Y, si la petición no lo trae, el valor que la Store API acaba de guardar en el cliente.
		if ( '' === $nif ) {
			foreach ( array( '_wc_billing/apg/nif', '_wc_shipping/apg/nif' ) as $meta ) {
				$valor = trim( (string) $cliente->get_meta( $meta, true ) );

				if ( '' !== $valor ) {
					$nif = $valor;
					break;
				}
			}
		}

		$nif = sanitize_text_field( $nif );

		if ( '' === $nif ) {
			$this->apg_nif_aplica_exencion( false );
			$this->exencion_provisional = false;

			return;
		}

		$resultado = $this->apg_nif_valida_exencion(
			$nif,
			(string) $cliente->get_billing_country(),
			(string) $cliente->get_shipping_country()
		);

		$this->apg_nif_aplica_exencion( (bool) $resultado['es_exento'] );
		$this->exencion_provisional = $resultado['es_exento'] && $resultado['provisional'];
	}

	/**
	 * Deja pendiente de comprobar un pedido creado con exención provisional.
	 *
	 * Hooks: `woocommerce_checkout_order_created` (clásico) y
	 * `woocommerce_store_api_checkout_order_processed` (bloques).
	 *
	 * @param WC_Order $pedido Pedido recién creado.
	 * @return void
	 */
	public function apg_nif_marca_exencion_provisional( $pedido ) {
		if ( ! $this->exencion_provisional || ! $pedido instanceof WC_Order || 'yes' !== $pedido->get_meta( 'is_vat_exempt', true ) ) {
			return;
		}

		APG_NIF_VIES_Pendientes::marca( $pedido );
	}

	/**
	 * Comprueba que la petición actual es un envío de pedido legítimo de WooCommerce.
	 *
	 * @return bool
	 */
	private function apg_nif_peticion_de_compra_verificada(): bool {
		$nonce = '';
		if ( isset( $_POST['woocommerce-process-checkout-nonce'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) );
		} elseif ( isset( $_POST['_wpnonce'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) );
		}

		if ( '' !== $nonce && wp_verify_nonce( $nonce, 'woocommerce-process_checkout' ) ) {
			return true;
		}

		// Algunas pasarelas invocan WC_Checkout::process_checkout() desde su propio flujo,
		// sin reenviar el campo del nonce. WooCommerce define WOOCOMMERCE_CHECKOUT antes de
		// disparar el hook, así que sigue siendo un proceso de compra real y no una
		// petición arbitraria: la validación del NIF no debe perderse en esos casos.
		return defined( 'WOOCOMMERCE_CHECKOUT' ) && WOOCOMMERCE_CHECKOUT;
	}

	/**
	 * Campos del NIF que ha enviado el formulario de compra, saneados y sólo si la petición
	 * es un envío de pedido verificado.
	 *
	 * Sólo devuelve las claves que el plugin necesita (las que existen en la petición: que
	 * falte `billing_nif` es información), nunca el `$_POST` entero. El nonce se verifica
	 * aquí mismo aunque WooCommerce ya lo haya hecho antes de disparar sus hooks.
	 *
	 * @return array<string,string>
	 */
	private function apg_nif_campos_enviados_al_comprar(): array {
		$nonce = '';
		if ( isset( $_POST['woocommerce-process-checkout-nonce'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) );
		} elseif ( isset( $_POST['_wpnonce'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) );
		}

		// Algunas pasarelas procesan el pedido sin reenviar el nonce; WooCommerce define
		// WOOCOMMERCE_CHECKOUT antes de disparar sus hooks, así que sigue siendo una compra
		// real (el mismo criterio que apg_nif_peticion_de_compra_verificada()).
		if ( ! wp_verify_nonce( $nonce, 'woocommerce-process_checkout' ) && ! ( defined( 'WOOCOMMERCE_CHECKOUT' ) && WOOCOMMERCE_CHECKOUT ) ) {
			return array();
		}

		$campos = array();
		foreach ( array( 'billing_nif', 'shipping_nif', 'billing_country', 'shipping_country', 'ship_to_different_address' ) as $clave ) {
			if ( isset( $_POST[ $clave ] ) ) {
				$campos[ $clave ] = sanitize_text_field( wp_unslash( $_POST[ $clave ] ) );
				if ( in_array( $clave, array( 'billing_nif', 'shipping_nif' ), true ) ) {
					$campos[ $clave ] = apg_nif_limpia_numero( $campos[ $clave ] );
				}
			}
		}

		return $campos;
	}

	/**
	 * Limita las consultas a los servicios externos (VIES/EORI) por dirección IP.
	 *
	 * Los endpoints AJAX de validación son públicos (`nopriv`) y cada llamada puede abrir
	 * una petición SOAP/HTTP que mantiene ocupado un proceso PHP. Aun así, **viene
	 * desactivado**: cualquier límite puede hacer que un cliente legítimo se quede sin la
	 * exención justo cuando más números distintos se están comprobando. Quien quiera
	 * activarlo debe fijar un máximo con el filtro.
	 *
	 * Sólo se contabilizan las consultas que de verdad salen a la red: un número ya
	 * guardado en caché no gasta cupo, de modo que rellenar el formulario de compra nunca
	 * agota el límite (el mismo número se resuelve siempre desde la caché).
	 *
	 * Hook: `apg_nif_maximo_consultas_por_minuto` (0 o menos desactiva el límite).
	 *
	 * @return bool true si la IP ha superado el límite y debe omitirse la consulta externa.
	 */
	private function apg_nif_supera_limite_de_consultas(): bool {
		// Fuera de los endpoints AJAX públicos no hay límite: la comprobación que decide
		// el IVA del pedido tiene que consultar siempre.
		if ( ! $this->peticion_ajax_publica ) {
			return false;
		}

		$maximo = (int) apply_filters( 'apg_nif_maximo_consultas_por_minuto', 0 );

		if ( $maximo <= 0 ) {
			return false;
		}

		// Sólo REMOTE_ADDR: WC_Geolocation se fía de X-Real-IP y X-Forwarded-For, que elige el
		// visitante, y con ellos se esquivaría el límite o se agotaría el de otra IP. Detrás de
		// un proxy, el filtro permite dar la IP real ya validada.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = (string) apply_filters( 'apg_nif_ip_cliente', filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '' );

		if ( '' === $ip ) {
			return false;
		}

		$clave  = 'apg_nif_consultas_' . md5( $ip );
		$usadas = (int) get_transient( $clave );

		if ( $usadas >= $maximo ) {
			return true;
		}

		set_transient( $clave, $usadas + 1, MINUTE_IN_SECONDS );

		return false;
	}

	/**
	 * Confirma en el registro oficial del país un número con formato válido.
	 *
	 * Sólo con «¿Comprobar en registros oficiales?» activado y para países con registro
	 * consultable (APG_NIF_Registros). Devuelve false únicamente cuando el registro dice
	 * que el número no existe: si no contesta, o se ha superado el límite de consultas
	 * de la IP, manda el formato y el número se acepta.
	 *
	 * @param string $nif  Número normalizado.
	 * @param string $pais ISO2 del país del número.
	 * @return bool
	 */
	private function apg_nif_confirma_en_registro( string $nif, string $pais ): bool {
		global $apg_nif_settings;

		if ( empty( $apg_nif_settings['validacion_registro'] ) || '1' !== $apg_nif_settings['validacion_registro'] || ! APG_NIF_Registros::soporta( $pais ) ) {
			return true;
		}

		if ( $this->apg_nif_supera_limite_de_consultas() ) {
			return true;
		}

		return false !== APG_NIF_Registros::consulta( $pais, $nif );
	}

	/**
	 * Valida un VAT/NIF internacional por país (regex o validadores específicos).
	 *
	 * @param string $vat_number  Número VAT/NIF (puede incluir prefijo de país).
	 * @param string $vat_country ISO2 del país del VAT (referencia).
	 * @param string $pais        Prefijo/país detectado (ISO2) o sugerido.
	 * @return bool               true si cumple el formato y reglas; false en caso contrario.
	 */
     public function apg_nif_validacion_internacional( $vat_number, $vat_country, $pais ) {
		// Carga el validador.
        require_once plugin_dir_path( __FILE__ ) . 'validador.php';

		// Limpieza y normalización.
        $vat_number     = preg_replace( '/[^A-Z0-9+*]/', '', strtoupper( apg_nif_cifras_latinas( (string) $vat_number ) ) );
        $vat_country    = strtoupper( $vat_country );
        $pais           = strtoupper( $pais );

		// Detecta prefijo de país en el número VAT.
		$prefijo_detectado = '';
		if ( preg_match( '/^[A-Z]{2}/', $vat_number, $match ) && $this->apg_nif_es_prefijo_pais_valido( $match[0] ) ) {
			$prefijo_detectado = $match[0];
		}

		// Un btw-id neerlandés puede empezar por dos letras que coincidan con un prefijo de
		// país: si el número tiene su forma, manda el país y no se le quitan esas letras.
		if ( '' !== $prefijo_detectado && 'NL' !== $prefijo_detectado && 'NL' === $vat_country
			&& preg_match( '/^[A-Z0-9+*]{9}B\d{2}$/', $vat_number ) ) {
			$prefijo_detectado = '';
		}

		// Prioriza prefijo detectado, luego país explícito, luego el de facturación.
        $valida_pais    = $prefijo_detectado ?: ( preg_match( '/^[A-Z]{2}$/', $pais ) ? $pais : $vat_country );

		// Elimina el prefijo del número para validar.
        if ( $prefijo_detectado ) {
            $vat_number = substr( $vat_number, 2 );
        }

		if ( $this->apg_nif_valida_por_pais( $valida_pais, $vat_number ) ) {
			return true;
		}

		// Unas letras iniciales que coinciden con un código de país no siempre son un prefijo:
		// un PAN indio puede empezar por «AT» y la Ghana Card empieza por «GHA». Si con ese
		// supuesto prefijo no es válido, se prueba el número entero con el país del cliente.
		if ( '' !== $prefijo_detectado && preg_match( '/^[A-Z]{2}$/', $vat_country ) ) {
			return $this->apg_nif_valida_por_pais( $vat_country, $prefijo_detectado . $vat_number );
		}

		return false;
    }

	/**
	 * Valida un número con las reglas de un país concreto (algoritmo propio o expresión
	 * regular genérica).
	 *
	 * @param string $valida_pais ISO2 del país cuyas reglas se aplican.
	 * @param string $vat_number  Número normalizado, sin el prefijo de ese país.
	 * @return bool
	 */
	private function apg_nif_valida_por_pais( string $valida_pais, string $vat_number ): bool {
		// Validaciones específicas o regex genérica.
        switch ( $valida_pais ) {
            case 'AD': // Andorra.
                return apg_nif_valida_ad( $vat_number );
            case 'AL': // Albania.
                return apg_nif_valida_al( $vat_number );
            case 'AR': // Argentina.
                return apg_nif_valida_ar( $vat_number );
            case 'AT': // Austria.
                return apg_nif_valida_at( $vat_number );
            case 'BE': // Bélgica.
                return apg_nif_valida_be( $vat_number );
            case 'BG': // Bulgaria.
                return apg_nif_valida_bg( $vat_number );
            case 'BY': // Bielorrusia (UNP).
                return apg_nif_valida_by( $vat_number );
            case 'BR': // Brasil (CNPJ y CPF).
                return apg_nif_valida_br( $vat_number );
            case 'CH': // Suiza.
                return apg_nif_valida_ch( $vat_number );
            case 'CL': // Chile.
                return apg_nif_valida_cl( $vat_number );
            case 'CO': // Colombia (NIT).
                return apg_nif_valida_co( $vat_number );
            case 'CY': // Chipre.
                return apg_nif_valida_cy( $vat_number );
            case 'CZ': // República Checa.
                return apg_nif_valida_cz( $vat_number );
            case 'DE': // Alemania.
                return apg_nif_valida_de( $vat_number );
            case 'DK': // Dinamarca.
                return apg_nif_valida_dk( $vat_number );
            case 'EE': // Estonia.
                return apg_nif_valida_ee( $vat_number );
            case 'EL': // Grecia (código alternativo a GR).
            case 'GR': // Grecia.
                return apg_nif_valida_gr( $vat_number );
            case 'ES': // España.
                return apg_nif_valida_es( $vat_number );
            case 'FI': // Finlandia.
            case 'AX': // Islas Åland: forman parte de Finlandia a efectos de IVA.
                return apg_nif_valida_fi( $vat_number );
            case 'FR': // Francia.
            case 'MC': // Mónaco: sus números se emiten dentro del sistema francés.
                return apg_nif_valida_fr( $vat_number );
            case 'GB': // Gran Bretaña.
            case 'XI': // Irlanda del Norte: sus números se emiten dentro del sistema británico.
                return apg_nif_valida_gb( $vat_number );
            case 'HR': // Croacia.
                return apg_nif_valida_hr( $vat_number );
            case 'HU': // Hungría.
                return apg_nif_valida_hu( $vat_number );
            case 'IE': // Irlanda.
                return apg_nif_valida_ie( $vat_number );
            case 'IS': // Islandia (VSK y kennitala).
                return apg_nif_valida_is( $vat_number );
            case 'IT': // Italia.
                return apg_nif_valida_it( $vat_number );
            case 'LT': // Lituania.
                return apg_nif_valida_lt( $vat_number );
            case 'LU': // Luxemburgo.
                return apg_nif_valida_lu( $vat_number );
            case 'LV': // Letonia.
                return apg_nif_valida_lv( $vat_number );
            case 'MT': // Malta.
                return apg_nif_valida_mt( $vat_number );
            case 'MD': // Moldavia (IDNO).
                return apg_nif_valida_md( $vat_number );
            case 'ME': // Montenegro (PIB).
                return apg_nif_valida_me( $vat_number );
            case 'MK': // Macedonia del Norte (EDB).
                return apg_nif_valida_mk( $vat_number );
            case 'MX': // México (RFC).
                return apg_nif_valida_mx( $vat_number );
            case 'NL': // Países Bajos.
                return apg_nif_valida_nl( $vat_number );
            case 'NO': // Noruega.
                return apg_nif_valida_no( $vat_number );
            case 'PE': // Perú (RUC).
                return apg_nif_valida_pe( $vat_number );
            case 'PL': // Polonia.
                return apg_nif_valida_pl( $vat_number );
            case 'PT': // Portugal.
                return apg_nif_valida_pt( $vat_number );
            case 'RO': // Rumanía.
                return apg_nif_valida_ro( $vat_number );
            case 'RS': // Serbia.
                return apg_nif_valida_rs( $vat_number );
            case 'SE': // Suecia.
                return apg_nif_valida_se( $vat_number );
            case 'SI': // Eslovenia.
                return apg_nif_valida_si( $vat_number );
            case 'SK': // Eslovaquia.
                return apg_nif_valida_sk( $vat_number );
            case 'SM': // San Marino (COE).
                return apg_nif_valida_sm( $vat_number );
            case 'UA': // Ucrania (EDRPOU).
                return apg_nif_valida_ua( $vat_number );
            case 'UY': // Uruguay (RUT).
                return apg_nif_valida_uy( $vat_number );
            case 'AU': // Australia.
                return apg_nif_valida_au( $vat_number );
            case 'AZ': // Azerbaiyán.
                return apg_nif_valida_az( $vat_number );
            case 'CA': // Canadá.
                return apg_nif_valida_ca( $vat_number );
            case 'CN': // China.
                return apg_nif_valida_cn( $vat_number );
            case 'EC': // Ecuador.
                return apg_nif_valida_ec( $vat_number );
            case 'EG': // Egipto.
                return apg_nif_valida_eg( $vat_number );
            case 'GH': // Ghana.
                return apg_nif_valida_gh( $vat_number );
            case 'GT': // Guatemala.
                return apg_nif_valida_gt( $vat_number );
            case 'IL': // Israel.
                return apg_nif_valida_il( $vat_number );
            case 'IN': // India.
                return apg_nif_valida_in( $vat_number );
            case 'JP': // Japón.
                return apg_nif_valida_jp( $vat_number );
            case 'KE': // Kenia.
                return apg_nif_valida_ke( $vat_number );
            case 'KR': // Corea del Sur.
                return apg_nif_valida_kr( $vat_number );
            case 'MA': // Marruecos.
                return apg_nif_valida_ma( $vat_number );
            case 'NZ': // Nueva Zelanda.
                return apg_nif_valida_nz( $vat_number );
            case 'PK': // Pakistán.
                return apg_nif_valida_pk( $vat_number );
            case 'PY': // Paraguay.
                return apg_nif_valida_py( $vat_number );
            case 'RU': // Rusia.
                return apg_nif_valida_ru( $vat_number );
            case 'SG': // Singapur.
                return apg_nif_valida_sg( $vat_number );
            case 'SV': // El Salvador.
                return apg_nif_valida_sv( $vat_number );
            case 'TH': // Tailandia.
                return apg_nif_valida_th( $vat_number );
            case 'TN': // Túnez.
                return apg_nif_valida_tn( $vat_number );
            case 'TR': // Turquía.
                return apg_nif_valida_tr( $vat_number );
            case 'TW': // Taiwán.
                return apg_nif_valida_tw( $vat_number );
            case 'VE': // Venezuela.
                return apg_nif_valida_ve( $vat_number );
            case 'VN': // Vietnam.
                return apg_nif_valida_vn( $vat_number );
            case 'ZA': // Sudáfrica.
                return apg_nif_valida_za( $vat_number );
            default:
                return apg_nif_valida_regex( $valida_pais, $vat_number );
        }
	}

	/**
	 * Valida campos de NIF/VAT/EORI en checkout clásico y muestra avisos.
	 *
	 * Hook: `woocommerce_checkout_process`.
	 *
	 * @global array<string,mixed> $apg_nif_settings
	 * @return void
	 */
    public function apg_nif_validacion_de_campo() {
        global $apg_nif_settings;

		$validar_formato = isset( $apg_nif_settings['validacion'] ) && '1' === $apg_nif_settings['validacion'];
		$validar_eori    = isset( $apg_nif_settings['validacion_eori'] ) && '1' === $apg_nif_settings['validacion_eori'];

		// Verificación propia del nonce del formulario de compra, sin depender de que el
		// llamador lo haya hecho (ver apg_nif_peticion_de_compra_verificada()).
		if ( ! $this->apg_nif_peticion_de_compra_verificada() ) {
			return;
		}

        // Procesa los campos (ya saneados y con el nonce verificado en el propio método).
        $campos             = $this->apg_nif_campos_enviados_al_comprar();
        $billing_nif        = isset( $campos['billing_nif'] ) ? $campos['billing_nif'] : '';
        $billing_country    = isset( $campos['billing_country'] ) ? $campos['billing_country'] : '';
        $shipping_nif       = isset( $campos['shipping_nif'] ) ? $campos['shipping_nif'] : '';
        $shipping_country   = isset( $campos['shipping_country'] ) ? $campos['shipping_country'] : '';

		// Formularios que sólo piden el NIF en el envío: ése es el del cliente.
		$solo_envio = $this->apg_nif_formulario_sin_nif_de_facturacion( $campos );
		if ( $solo_envio ) {
			$billing_nif     = $shipping_nif;
			$billing_country = '' !== $billing_country ? $billing_country : $shipping_country;
		}

		// Facturación. Si el campo está vacío no se valida el formato: de la obligatoriedad
		// ya se encarga WooCommerce con su propio mensaje de "campo obligatorio", y así no se
		// muestran dos errores por lo mismo.
        if ( '' !== $billing_nif && ( $validar_formato || $validar_eori ) ) {
            $validacion     = $this->apg_nif_valida_exencion( $billing_nif, $billing_country, $shipping_country );

            // La validación estricta del campo sólo bloquea por formato inválido.
            if ( $validar_formato && ! $validacion['vat_valido'] ) {
                wc_add_notice( $this->mensaje_error, 'error' );
            }

			// Mensaje personalizado (si así se decide por filtro).
            if ( $validar_formato && apply_filters( 'apg_nif_display_error_message', false, $billing_nif, $billing_country ) ) {
                $mensaje = apply_filters( 'apg_nif_error_message', $this->mensaje_error, $billing_nif, $billing_country );
                wc_add_notice( $mensaje, 'error' );
            }

			// EORI.
            if ( $validar_eori ) {
                if ( $validacion['usar_eori'] && ! $validacion['valido_eori'] ) {
                    wc_add_notice( $this->mensaje_eori, 'error' );
                }
            }
        }

		// Envío. En checkout clásico sólo debe validarse el NIF de envío si el campo se muestra
		// y el cliente ha marcado "Enviar a una dirección diferente".
		// Si el NIF de envío ya se ha validado como el del cliente, no se repite el aviso.
		if ( $solo_envio || ! $this->apg_nif_mostrar_campo_envio() || ! $this->apg_nif_checkout_clasico_tiene_envio_activo() ) {
			return;
		}

        if ( '' !== $shipping_nif && ( $validar_formato || $validar_eori ) ) {
            $validacion_envio   = $this->apg_nif_valida_exencion( $shipping_nif, $shipping_country, $shipping_country );

            if ( $validar_formato && ! $validacion_envio['vat_valido'] ) {
                wc_add_notice( $this->mensaje_error . ' - ' . esc_attr__( 'Shipping details', 'wc-apg-nifcifnie-field' ), 'error' );
            }

			// EORI.
            if ( $validar_eori ) {
                if ( $validacion_envio['usar_eori'] && ! $validacion_envio['valido_eori'] ) {
                    wc_add_notice( $this->mensaje_eori, 'error' );
                }
            }
        }
    }

	/**
	 * Exige el NIF en el checkout clásico cuando el plugin lo hace obligatorio.
	 *
	 * Normalmente lo hace WooCommerce, porque el campo se registra como obligatorio. Pero los
	 * editores de campos (Checkout Field Editor y similares) guardan su propia copia de los
	 * campos y la aplican encima, con el «obligatorio» que tuviera el campo el día que se
	 * guardó: desde entonces ni el ajuste «¿Requerir campo de facturación?» ni el importe
	 * mínimo tenían efecto y el pedido entraba sin NIF. Se usa el mismo código de error que
	 * WooCommerce (`{campo}_required`), así que, si WooCommerce ya lo ha añadido, no se repite.
	 *
	 * Hook: `woocommerce_after_checkout_validation`.
	 *
	 * @param array<string,mixed> $datos   Datos enviados, ya procesados por WooCommerce.
	 * @param \WP_Error           $errores Errores de la validación.
	 * @return void
	 */
	public function apg_nif_obligatoriedad_clasico( $datos, $errores ) {
		if ( ! $errores instanceof WP_Error || ! is_array( $datos ) ) {
			return;
		}

		$grupos = array( 'billing' );
		if ( ! empty( $datos['ship_to_different_address'] ) && $this->apg_nif_mostrar_campo_envio() ) {
			$grupos[] = 'shipping';
		}

		foreach ( $grupos as $grupo ) {
			$clave = $grupo . '_nif';

			if ( isset( $datos[ $clave ] ) && '' !== trim( (string) $datos[ $clave ] ) ) {
				continue;
			}

			// Formularios que sólo piden el NIF en el envío: el campo de facturación no existe
			// para el cliente, así que la obligatoriedad se exige (y se avisa) en el de envío.
			$enviado = $this->apg_nif_campos_enviados_al_comprar();
			if ( 'billing' === $grupo && ! array_key_exists( 'billing_nif', $enviado ) && array_key_exists( 'shipping_nif', $enviado ) ) {
				if ( '' !== trim( (string) $enviado['shipping_nif'] ) ) {
					continue;
				}
				$clave = 'shipping_nif';
				$grupo = 'shipping';
				if ( ! $this->apg_nif_es_campo_requerido( 'billing' ) || $errores->get_error_message( $clave . '_required' ) ) {
					continue;
				}
			} elseif ( ! $this->apg_nif_es_campo_requerido( $grupo ) || $errores->get_error_message( $clave . '_required' ) ) {
				continue;
			}

			// Un editor de campos lo ha quitado del formulario: no se puede exigir lo que el
			// cliente no tiene dónde escribir (el pedido quedaría bloqueado sin remedio).
			$campos = WC()->checkout()->get_checkout_fields( $grupo );
			if ( ! isset( $campos[ $clave ] ) ) {
				continue;
			}

			$etiqueta = ! empty( $campos[ $clave ]['label'] ) ? wp_strip_all_tags( $campos[ $clave ]['label'] ) : 'NIF/CIF/NIE';
			/* translators: %s: field label, as WooCommerce builds it */
			$etiqueta = 'shipping' === $grupo ? sprintf( _x( 'Shipping %s', 'checkout-validation', 'woocommerce' ), $etiqueta ) : sprintf( _x( 'Billing %s', 'checkout-validation', 'woocommerce' ), $etiqueta ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Mismo texto que WooCommerce para que el aviso sea idéntico al suyo.

			$errores->add(
				$clave . '_required',
				/* translators: %s: field label */
				apply_filters( 'woocommerce_checkout_required_field_notice', sprintf( __( '%s is a required field.', 'woocommerce' ), '<strong>' . esc_html( $etiqueta ) . '</strong>' ), $etiqueta, $clave ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Ídem.
				array( 'id' => $clave )
			);
		}
	}

	/**
	 * Valida NIF/VAT/EORI en Checkout Blocks y añade errores a WP_Error.
	 *
	 * Hook: `woocommerce_blocks_validate_location_address_fields`.
	 *
	 * @param \WP_Error                 $errors Contenedor de errores de validación.
	 * @param array<string,mixed>       $fields Campos enviados para el grupo.
	 * @param string   $group  Grupo de campos ('billing' o 'shipping').
	 * @phpstan-param 'billing'|'shipping' $group
	 * @return \WP_Error
	 */
    public function apg_nif_validacion_de_campo_bloques( WP_Error $errors, $fields, $group ) {
        global $apg_nif_settings;

		$validar_formato = isset( $apg_nif_settings['validacion'] ) && '1' === $apg_nif_settings['validacion'];
		$validar_eori    = isset( $apg_nif_settings['validacion_eori'] ) && '1' === $apg_nif_settings['validacion_eori'];

        if ( ! defined( 'REST_REQUEST' ) || REST_REQUEST !== true ) {
            return $errors;
        }

        if ( ! WC_Blocks_Utils::has_block_in_page( wc_get_page_id( 'checkout' ), 'woocommerce/checkout' ) ) {
            return $errors;
        }

		if ( 'shipping' === $group && ! $this->apg_nif_mostrar_campo_envio() ) {
			return $errors;
		}
        
        // Procesa los campos.
		$nif = '';
		foreach ( array( 'apg/nif', 'apg-nif', '_wc_billing/apg/nif', '_wc_shipping/apg/nif' ) as $clave_nif ) {
			if ( isset( $fields[ $clave_nif ] ) ) {
				$nif = trim( sanitize_text_field( (string) $fields[ $clave_nif ] ) );
				break;
			}
		}
        $pais           = isset( $fields['country'] ) ? sanitize_text_field( $fields['country'] ) : '';
        
		// Guarda país de facturación para usarlo con shipping.
		if ( 'billing' === $group ) {
            self::$pais_bloques = $pais;
        }
        $pais_factura   = ( $group === 'billing' ) ? $pais : ( self::$pais_bloques ?: $pais );
        $pais_envio     = ( $group === 'shipping' ) ? $pais : '';

        // Confirma si es requerido (incluye la obligatoriedad por importe en facturación).
        $es_requerido      = $this->apg_nif_es_campo_requerido( ( 'shipping' === $group ) ? 'shipping' : 'billing' );
		$requerido_bloques = $this->apg_nif_requerido_nativo_bloques();

		// Si solo uno de los grupos es obligatorio, la API nativa de Blocks no distingue entre ambos.
		// En ese caso hacemos la obligatoriedad por grupo aquí para preservar compatibilidad.
		if ( $es_requerido && ! $requerido_bloques && '' === $nif ) {
			$errors->add(
				'required_apg_nif_' . sanitize_key( (string) $group ),
				sprintf(
					/* translators: %s: field label */
						__( '%s is a required field.', 'wc-apg-nifcifnie-field' ),
					$this->nombre_nif
				)
			);
			return $errors;
		}

		if ( '' === $nif ) {
			return $errors;
		}

        // Sólo valida si el campo está relleno o es obligatorio.
        if ( $validar_formato || $validar_eori ) {
            $validacion = $this->apg_nif_valida_exencion( $nif, $pais_factura, $pais_envio );
            
            if ( $validar_formato && ! $validacion['vat_valido'] ) {
                $errors->add( 'invalid_vat', $this->mensaje_error );
            }

            // Muestra el mensaje de error personalizado.
            if ( $validar_formato && apply_filters( 'apg_nif_display_error_message', false, $nif, $pais ) ) {
                $mensaje = apply_filters( 'apg_nif_error_message', $this->mensaje_error, $nif, $pais );
                $errors->add( 'invalid_vat', $mensaje );
            }

            // Validación EORI.
            if ( $validar_eori ) {
                if ( $validacion['usar_eori'] && ! $validacion['valido_eori'] ) {
                    $errors->add( 'invalid_eori', $this->mensaje_eori );
                }
            }

        }
        
        return $errors;
    }

	/**
	 * Encola el script de validación y pasa variables al frontend (clásico/bloques).
	 *
	 * @global array<string,mixed> $apg_nif_settings
	 * @return void
	 */
    public function apg_nif_carga_ajax() {
        global $apg_nif_settings;

		// Solo en checkout.
        if ( ! is_checkout() ) {
            return;
        }
    
        // Detección segura del tipo de checkout.
        $is_blocks_checkout = function_exists( 'has_block' ) && has_block( 'woocommerce/checkout', wc_get_page_id( 'checkout' ) );
		$script_dependencies = array( 'jquery' );

		if ( $is_blocks_checkout ) {
			if ( wp_script_is( 'wc-blocks-checkout', 'registered' ) ) {
				$script_dependencies[] = 'wc-blocks-checkout';
			}
			if ( wp_script_is( 'wc-blocks-checkout-events', 'registered' ) ) {
				$script_dependencies[] = 'wc-blocks-checkout-events';
			}
		} else {
			if ( wp_script_is( 'wc-checkout', 'registered' ) ) {
				$script_dependencies[] = 'wc-checkout';
			}
			if ( wp_script_is( 'wc-country-select', 'registered' ) ) {
				$script_dependencies[] = 'wc-country-select';
			}
		}

        // Script y manejador unificado.
        $script_handle      = 'apg_nif_validacion';
        $script_file        = $is_blocks_checkout ? 'valida-bloques-nif.js' : 'valida-nif.js';
        
        // Sólo carga si está correctamente definido.
        if ( defined( 'DIRECCION_apg_nif' ) && defined( 'VERSION_apg_nif' ) ) {
            // Evita cargar el script más de una vez.
            if ( ! wp_script_is( $script_handle, 'enqueued' ) ) {
                wp_enqueue_script( $script_handle, plugin_dir_url( DIRECCION_apg_nif ) . 'assets/js/' . $script_file, $script_dependencies, VERSION_apg_nif, true );
            }

			// Polylang sólo sabe el idioma de una petición a la API REST si lleva `lang`, y las
			// del Bloque de Finalizar compra (Store API) no lo llevan: sin él, los errores que
			// devuelve el servidor al pagar salían en el idioma por defecto. Se añade a esas
			// peticiones el idioma de la página, salvo que otro plugin ya lo haya puesto.
			if ( $is_blocks_checkout && function_exists( 'pll_current_language' ) && pll_current_language() ) {
				wp_add_inline_script(
					$script_handle,
					'(function(l){if(!window.wp||!wp.apiFetch){return;}wp.apiFetch.use(function(o,n){var k=o.path?"path":(o.url?"url":"");if(k&&o[k].indexOf("/wc/store/")>-1&&!/[?&]lang=/.test(o[k])){o=Object.assign({},o);o[k]+=(o[k].indexOf("?")<0?"?":"&")+"lang="+encodeURIComponent(l);}return n(o);});})(' . wp_json_encode( (string) pll_current_language(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ');',
					'before'
				);
			}
            
            // Evalúa la prioridad antes de pasarla al JavaScript.
            $tipo_validacion = 'vat';
            if ( isset( $apg_nif_settings['validacion_eori'] ) && '1' === $apg_nif_settings['validacion_eori'] ) {
                $tipo_validacion = 'eori';
            } elseif ( isset( $apg_nif_settings['validacion_vies'] ) && '1' === $apg_nif_settings['validacion_vies'] ) {
                $tipo_validacion = 'vies';
            }
            
            // Localiza variables compartidas con JavaScript.
            wp_localize_script( $script_handle, 'apg_nif_ajax', array(
                'pais_base'     => WC()->countries->get_base_country(),
                'url'           => admin_url( 'admin-ajax.php' ),
                'vies_error'    => $this->mensaje_vies,
                'max_error'     => $this->mensaje_max,
                'vies_info'     => __( 'We could not validate the VAT number in VIES at this time. The order can continue with VAT applied.', 'wc-apg-nifcifnie-field' ),
                'vies_info_provisional' => __( 'We could not validate the VAT number in VIES at this time. The VAT exemption is applied and the number will be checked later.', 'wc-apg-nifcifnie-field' ),
                'vat_error'     => $this->mensaje_error,
                'eori_error'    => $this->mensaje_eori,
                'validacion'    => $tipo_validacion,
                'requerido'     => $this->apg_nif_es_campo_requerido( 'billing' ),
                'requerido_envio' => $this->apg_nif_es_campo_requerido( 'shipping' ),
                'mostrar_envio' => $this->apg_nif_mostrar_campo_envio(),
                'bloquear_envio' => ( isset( $apg_nif_settings['validacion'] ) && '1' === $apg_nif_settings['validacion'] ),
                'nonce'         => wp_create_nonce( 'apg_nif_nonce' ),
            ) );
        }
    }
    
	/**
	 * Calcula si procede la exención de IVA y devuelve banderas de validación.
	 *
	 * Reglas:
	 * - `vat_valido`: resultado de validación de formato/país.
	 * - `valido_vies`: válido en VIES cuando procede.
	 * - `valido_eori`: válido en EORI cuando procede.
	 * - `usar_eori`: indica si debe validarse vía EORI según ajustes/países.
	 * - `es_exento`: VIES válido y operación intracomunitaria (no mismo país base),
	 *   salvo que el envío sea a país base (anula exención).
	 *
	 * @param string $nif          Número introducido por el cliente.
	 * @param string $pais_cliente ISO2 del país de facturación.
	 * @param string $pais_envio   ISO2 del país de envío (opcional).
	 * @return array{provisional:bool,es_exento:bool,valido_vies:bool|int,valido_eori:bool,usar_eori:bool,vat_valido:bool}
	 */
    public function apg_nif_valida_exencion( string $nif, string $pais_cliente, string $pais_envio = '' ): array {
        global $apg_nif_settings;

        // Permite omitir toda la validación por país/condición externa.
        if ( apply_filters( 'apg_nif_skip_validation', false, $nif, $pais_cliente, $pais_envio ) ) {
            return array(
                'es_exento'   => false,
                'valido_vies' => false,
                'valido_eori' => false,
                'usar_eori'   => false,
                'vat_valido'  => true,
                'provisional' => false,
            );
        }

        $nif            = apg_nif_cifras_latinas( $nif );
        $pais_base      = WC()->countries->get_base_country();
        $prefijo_nif    = strtoupper( substr( $nif, 0, 2 ) );
        $pais_cliente   = strtoupper( $pais_cliente );

        // Normaliza el NIF/VAT y detecta el prefijo.
        $prefijo_valido   = $this->apg_nif_es_prefijo_pais_valido( $prefijo_nif );
        $nif_normalizado  = strtoupper( preg_replace( '/[^A-Z0-9]/', '', $nif ) );
        if ( ! $prefijo_valido ) {
            $nif_normalizado = $pais_cliente . $nif_normalizado;
            $prefijo_nif     = $pais_cliente;
        }

        $eori_activo    = isset( $apg_nif_settings['validacion_eori'] ) && '1' === $apg_nif_settings['validacion_eori'];
        $vies_activo    = isset( $apg_nif_settings['validacion_vies'] ) && '1' === $apg_nif_settings['validacion_vies'];
        $eori_paises    = $apg_nif_settings['eori_paises'] ?? array();

		// Si coincide país del cliente y prefijo, se valida EORI.
        $usar_eori      = $eori_activo && in_array( $pais_cliente, $eori_paises, true ) && in_array( $prefijo_nif, $eori_paises, true );

        // País de destino de la operación. Con el ajuste de siempre es el de facturación; con
        // «el que use WooCommerce» puede ser el de envío o el de la tienda (recogida local).
        // El NIF sigue llevando el prefijo de facturación: es el número del cliente, no del
        // lugar de entrega.
        $pais_destino   = apg_nif_pais_destino_exencion(
            (string) ( $apg_nif_settings['exencion_pais'] ?? 'facturacion' ),
            (string) get_option( 'woocommerce_tax_based_on', 'shipping' ),
            $pais_cliente,
            $pais_envio,
            $pais_base,
            $this->apg_nif_recogida_local_elegida()
        );

        $valido_eori    = false;
        $valido_vies    = false;
        $vat_valido     = ( in_array( $pais_cliente, $this->listado_paises, true ) ) ? $this->apg_nif_validacion_internacional( $nif_normalizado, $pais_cliente, $prefijo_nif ) : true;
        if ( $vat_valido ) {
            $vat_valido = $this->apg_nif_confirma_en_registro( $nif_normalizado, $prefijo_nif );
        }
        if ( $usar_eori ) {
            $valido_eori    = $this->apg_nif_comprobacion_eori( $nif_normalizado, $pais_cliente );
        } elseif ( $vies_activo && $pais_destino !== $pais_base && $prefijo_nif !== $pais_base ) {
            $valido_vies    = $this->apg_nif_comprobacion_vies( $nif_normalizado, $pais_cliente );
        }

        $es_exento  = ( true === $valido_vies && $pais_destino !== $pais_base && $prefijo_nif !== $pais_base );
        
		// Si el envío es a país base, no hay exención.
        if ( strtoupper( $pais_envio ) === strtoupper( $pais_base ) ) {
            $es_exento  = false;
        }

        // VIES no ha respondido (`44`): con el ajuste de siempre se cobra el IVA; si la tienda
        // ha elegido revisarla después, la exención se aplica igual que si VIES la hubiese
        // confirmado, siempre que el número tenga un formato válido y se cumpla todo lo demás.
        $provisional = 44 === $valido_vies
            && $vat_valido
            && APG_NIF_VIES_Pendientes::activo()
            && $pais_destino !== $pais_base
            && $prefijo_nif !== $pais_base
            && strtoupper( $pais_envio ) !== strtoupper( $pais_base );
        if ( $provisional ) {
            $es_exento = true;
        }

        return array(
            'provisional'   => $provisional,
            'es_exento'     => $es_exento,
            'valido_vies'   => $valido_vies,
            'valido_eori'   => $valido_eori,
            'usar_eori'     => $usar_eori,
            'vat_valido'    => $vat_valido,
        );
    }

	/**
	 * Indica si el cliente ha elegido una recogida local que WooCommerce grava con el
	 * impuesto de la tienda.
	 *
	 * Reproduce la comprobación de WC_Customer::get_taxable_address(), con sus mismos filtros,
	 * para que la exención y los impuestos de WooCommerce decidan con el mismo criterio.
	 *
	 * @return bool
	 */
	private function apg_nif_recogida_local_elegida(): bool {
		if ( ! function_exists( 'wc_get_chosen_shipping_method_ids' ) || ! function_exists( 'WC' ) || is_null( WC()->session ) ) {
			return false;
		}

		if ( true !== apply_filters( 'woocommerce_apply_base_tax_for_local_pickup', true ) ) {
			return false;
		}

		$recogidas = apply_filters( 'woocommerce_local_pickup_methods', array( 'legacy_local_pickup', 'local_pickup', 'pickup_location' ) );

		return count( array_intersect( wc_get_chosen_shipping_method_ids(), (array) $recogidas ) ) > 0;
	}

	/**
	 * Aplica/retira la exención de IVA en checkout clásico según validación VIES.
	 *
	 * Hook: `woocommerce_checkout_update_order_review`.
	 *
	 * @param string|array<mixed>|true $post_data Datos recibidos (querystring, array o flag de WC).
	 * @return void
	 */
    public function apg_nif_quita_iva( $post_data = '' ) {
        if ( $post_data === true || empty( $post_data ) ) {
            // Sin la cadena `post_data`, se leen los campos sueltos de la petición de
            // WooCommerce, verificando aquí su nonce `update-order-review` y sólo las claves
            // que hacen falta.
            $data   = array();
            if ( check_ajax_referer( 'update-order-review', 'security', false ) ) {
                foreach ( array( 'billing_nif', 'shipping_nif', 'billing_country', 'shipping_country', 'ship_to_different_address' ) as $clave ) {
                    if ( isset( $_POST[ $clave ] ) ) {
                        $data[ $clave ] = sanitize_text_field( wp_unslash( $_POST[ $clave ] ) );
                    }
                }
            }
        } elseif ( is_string( $post_data ) && strpos( $post_data, '&' ) !== false ) {
            parse_str( $post_data, $data );
        } elseif ( is_array( $post_data ) ) {
            $data   = $post_data;
        } else {
            $data   = array();
        }

        // Extrae los datos necesarios.
        $nif        = isset( $data['billing_nif'] ) ? sanitize_text_field( $data['billing_nif'] ) : '';
        $pais       = isset( $data['billing_country'] ) ? sanitize_text_field( $data['billing_country'] ) : '';
        $pais_envio = isset( $data['shipping_country'] ) ? sanitize_text_field( $data['shipping_country'] ) : '';

        // Formularios que sólo piden el NIF en el envío: ése es el del cliente.
        if ( is_array( $data ) && $this->apg_nif_formulario_sin_nif_de_facturacion( $data ) ) {
            $nif  = sanitize_text_field( $data['shipping_nif'] );
            $pais = '' !== $pais ? $pais : $pais_envio;
        }

        // Sin «¿Enviar a una dirección diferente?» marcada, el formulario manda igualmente el
        // país de envío oculto, que conserva el de la tienda: tomarlo por bueno anulaba la
        // exención de todo cliente que no marcase la casilla. WooCommerce usa entonces la
        // dirección de facturación como envío (WC_Checkout::get_posted_data()), y aquí igual.
        if ( empty( $data['ship_to_different_address'] ) || ( function_exists( 'wc_ship_to_billing_address_only' ) && wc_ship_to_billing_address_only() ) ) {
            $pais_envio = $pais;
        }

        // No hay datos.
        if ( empty( $nif ) || empty( $pais ) ) {
            $this->apg_nif_aplica_exencion( false );
            $this->exencion_provisional = false;
            return;
        }

        // Valida y aplica la exención.
        $resultado  = $this->apg_nif_valida_exencion( $nif, $pais, $pais_envio );
        $exento     = (bool) $resultado['es_exento'];

        $this->apg_nif_aplica_exencion( $exento );
        // Sólo esta llamada y la de bloques deciden la exención del pedido: otras
        // validaciones de la misma petición no deben cambiar si es provisional.
        $this->exencion_provisional = $exento && $resultado['provisional'];
    }
    
	/**
	 * Endpoint (WC AJAX) para aplicar/retirar exención de IVA en Checkout Blocks.
	 *
	 * La exención NUNCA se aplica a partir de lo que envía el navegador: se recalcula
	 * en el servidor con `apg_nif_valida_exencion()` a partir del NIF/VAT y del país
	 * recibidos, de modo que sólo se retira el IVA si el número es válido en VIES y se
	 * cumplen las reglas de operación intracomunitaria.
	 *
	 * Hooks: `wc_ajax_{apg_nif_quita_iva_bloques, nopriv_apg_nif_quita_iva_bloques}`.
	 *
	 * @return void  Finaliza con `wp_send_json_success` o `wp_send_json_error`.
	 */
    public function apg_nif_quita_iva_bloques() {
        if ( ! function_exists( 'WC' ) || is_null( WC()->customer ) ) {
            wp_send_json_error( array( 'mensaje' => __( 'Invalid context.', 'wc-apg-nifcifnie-field' ) ), 400 );
        }

        // Verifica el nonce sin cortar la ejecución, para poder responder siempre en JSON
        // y que el checkout no se quede bloqueado si el nonce ha caducado.
        if ( ! check_ajax_referer( 'apg_nif_nonce', 'nonce', false ) ) {
            $this->apg_nif_aplica_exencion( false );

            wp_send_json_error( array( 'mensaje' => __( 'Invalid nonce.', 'wc-apg-nifcifnie-field' ) ), 403 );
        }

        $nif        = isset( $_POST['billing_nif'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_nif'] ) ) : '';
        $pais       = isset( $_POST['billing_country'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) ) : '';
        $pais_envio = isset( $_POST['shipping_country'] ) ? sanitize_text_field( wp_unslash( $_POST['shipping_country'] ) ) : '';

        // Sin datos suficientes no puede haber exención.
        if ( '' === $nif || '' === $pais ) {
            $this->apg_nif_aplica_exencion( false );

            wp_send_json_success( array( 'exento' => false ) );
        }

        // Recalcula la exención en el servidor (la definitiva se recalcula de nuevo al
        // crear el pedido, en apg_nif_revalida_exencion_bloques()).
        $this->peticion_ajax_publica = true;
        $resultado                   = $this->apg_nif_valida_exencion( $nif, $pais, $pais_envio );
        $this->peticion_ajax_publica = false;
        $exento                      = (bool) $resultado['es_exento'];

        $this->apg_nif_aplica_exencion( $exento );

        wp_send_json_success( array( 'exento' => $exento ) );
    }
    
	/**
	 * Recoge y sanea datos comunes de las peticiones AJAX (NIF, país y país de envío).
	 *
	 * - Solo permite ejecución en contexto AJAX.
	 * - Verifica nonce `apg_nif_nonce`.
	 *
	 * @return array{0:string,1:string,2:string} [ $nif, $pais, $pais_envio ]
	 */
    private function apg_nif_recoge_datos_ajax(): array {
		// No funciona en el panel de administración (salvo AJAX).
        if ( is_admin() && ! wp_doing_ajax() ) {
            wp_send_json_error( __( 'Invalid context.', 'wc-apg-nifcifnie-field' ) );
        }

        // Verifica el nonce.
        check_ajax_referer( 'apg_nif_nonce', 'nonce' );

        // Procesa los campos.
        $nif        = isset( $_POST['billing_nif'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_nif'] ) ) : '';
        $pais       = isset( $_POST['billing_country'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) ) : '';
        $pais_envio = isset( $_POST['shipping_country'] ) ? sanitize_text_field( wp_unslash( $_POST['shipping_country'] ) ) : '';

        return array( $nif, $pais, $pais_envio );
    }
    
	/**
	 * Endpoint AJAX: valida VAT/NIF y devuelve bandera `vat_valido`.
	 *
	 * Actions: `wp_ajax_{apg_nif_valida_VAT, nopriv_apg_nif_valida_VAT}`.
	 *
	 * @return void  Finaliza con `wp_send_json_success`.
	 */
    public function apg_nif_valida_VAT() {
        list( $nif, $pais ) = $this->apg_nif_recoge_datos_ajax();
        $prefijo_nif        = strtoupper( substr( $nif, 0, 2 ) );
        if ( ! $this->apg_nif_es_prefijo_pais_valido( $prefijo_nif ) ) {
            $prefijo_nif = strtoupper( $pais );
        }
        $valido             = $this->apg_nif_validacion_internacional( $nif, $pais, $prefijo_nif );
        if ( $valido ) {
            $this->peticion_ajax_publica = true;
            $valido                      = $this->apg_nif_confirma_en_registro( $nif, $prefijo_nif );
            $this->peticion_ajax_publica = false;
        }

        wp_send_json_success( array( 'vat_valido' => $valido ) );
    }
    
	/**
	 * Endpoint AJAX: valida VIES/EORI y devuelve estructura de validación y exención.
	 *
	 * Actions: `wp_ajax_{apg_nif_valida_VIES, nopriv_apg_nif_valida_VIES}`.
	 *
	 * @return void  Finaliza con `wp_send_json_success`.
	 */
    public function apg_nif_valida_VIES() {
        list( $nif, $pais, $pais_envio ) = $this->apg_nif_recoge_datos_ajax();
        $this->peticion_ajax_publica    = true;
        $resultado                      = $this->apg_nif_valida_exencion( $nif, $pais, $pais_envio );
        $this->peticion_ajax_publica    = false;
		// Necesario para instalaciones personalizadas que miran sesión.
		if ( function_exists( 'WC' ) && ! is_null( WC()->session ) ) {
        	WC()->session->set( 'apg_nif', $resultado['es_exento'] );
		}

        wp_send_json_success( $resultado );
    }
    
	/**
	 * Endpoint AJAX: valida EORI y devuelve estructura de validación y exención.
	 *
	 * Actions: `wp_ajax_{apg_nif_valida_EORI, nopriv_apg_nif_valida_EORI}`.
	 *
	 * @return void  Finaliza con `wp_send_json_success`.
	 */
    public function apg_nif_valida_EORI() {
        list( $nif, $pais, $pais_envio ) = $this->apg_nif_recoge_datos_ajax();
        $this->peticion_ajax_publica    = true;
        $resultado                      = $this->apg_nif_valida_exencion( $nif, $pais, $pais_envio );
        $this->peticion_ajax_publica    = false;

        wp_send_json_success( $resultado );
    }
    
	/**
	 * Validaciones previas y comprobación de VIES (incluye exclusiones y países soportados).
	 *
	 * Devuelve:
	 * - `false` si no procede comprobar (p.ej. país no VIES o requiere EORI).
	 * - `true`/`false` según respuesta del servicio.
	 * - `44` cuando la API REST del VIES devuelve error por concurrencia o no disponible.
	 *
	 * @param string $nif         NIF/VAT completo (con prefijo ISO2).
	 * @param string $pais_tienda ISO2 del país base de la tienda.
	 * @return bool|int           true/false o `44` en caso de concurrencia/servicio no disponible.
	 */
    public function apg_nif_comprobacion_vies( string $nif, string $pais_tienda ) {
        global $apg_nif_settings;

        if ( empty( $nif ) || empty( $pais_tienda ) ) {
            return false;
        }

        $pais_vies      = strtoupper( substr( $nif, 0, 2 ) );
		
        // Listado de países válidos.
        $paises_validos = array(
            'AT',
            'BE',
            'BG',
            'CY',
            'CZ',
            'DE',
            'DK',
            'EE',
            'EL',
            'ES',
            'EU',
            'FI',
            'FR',
            'GR',
            'HR',
            'HU',
            'IE',
            'IT',
            'LT',
            'LU',
            'LV',
            'MT',
            'NL',
            'PL',
            'PT',
            'RO',
            'SE',
            'SI',
            'SK',
        );

		// País no compatible VIES.
        if ( ! in_array( $pais_vies, $paises_validos, true ) ) {
            return false;
        }

		// Si el país requiere EORI (según ajustes), no validar VIES.
        if ( isset( $apg_nif_settings['validacion_eori'], $apg_nif_settings['eori_paises'] ) && '1' === $apg_nif_settings['validacion_eori'] && in_array( $pais_vies, $apg_nif_settings['eori_paises'], true ) && in_array( $pais_tienda, $apg_nif_settings['eori_paises'], true ) ) {
            return false;
        }

        return $this->apg_nif_es_valido_vies( $nif, $pais_vies );
    }

	/**
	 * Consulta la validez VIES (SOAP; fallback REST) con caché de resultado.
	 *
	 * Devuelve `true/false` o `44` si hay exceso de peticiones/concurrencia en el MS.
	 *
	 * @param string $nif_completo       VAT completo con prefijo ISO2.
	 * @param string $pais_de_facturacion ISO2 del país detectado para el VAT. (No usado actualmente; reservado para compatibilidad.)
	 * @return bool|int                  true/false o `44` (concurrencia/SV no disponible).
	 */
    public function apg_nif_es_valido_vies( string $nif_completo, string $pais_de_facturacion ) {
        // Procesa los campos.
        $nif_completo = preg_replace( '/[^A-Z0-9]/', '', strtoupper( $nif_completo ) );
        $pais         = substr( $nif_completo, 0, 2 );
        $nif          = substr( $nif_completo, 2 );

		// Hack para Grecia.
        $iso_vies = array( 'EL' => 'GR' );

        if ( isset( $iso_vies[ $pais ] ) ) {
            $pais   = $iso_vies[ $pais ];
        }

        $key    = array_search( $pais, $iso_vies, true );
        if ( $key !== false ) {
            $pais   = $key;
        }
        
        // Gestión de caché.
        $cache_key  = 'apg_vies_' . md5( $pais . '_' . $nif );
        $cached     = get_transient( $cache_key );
        if ( $cached !== false ) {
            if ( '1' === $cached || 1 === $cached || true === $cached ) {
                return true;
            }

            if ( '0' === $cached || 0 === $cached || false === $cached ) {
                return false;
            }

            return $cached;
        }

        // A partir de aquí sí hay consulta externa: es lo único que gasta cupo.
        if ( $this->apg_nif_supera_limite_de_consultas() ) {
            return 44; // No verificable ahora mismo: no concede exención y el JS ya muestra el aviso.
        }

        // Permite responder en lugar de VIES (otro servicio de consulta, o pruebas): `true`
        // válido, `false` no válido, `44` no verificable ahora; `null` sigue con VIES. Las
        // respuestas concluyentes se guardan en caché igual que las de VIES.
        $previa = apply_filters( 'apg_nif_vies_pre_consulta', null, $pais, $nif );
        if ( null !== $previa ) {
            if ( is_bool( $previa ) ) {
                set_transient( $cache_key, $previa ? '1' : '0', $previa ? 30 * DAY_IN_SECONDS : DAY_IN_SECONDS );

                return $previa;
            }

            return 44;
        }

        // Comprueba el VIES.
        try {
            $soap       = new SoapClient( 'https://ec.europa.eu/taxation_customs/vies/checkVatService.wsdl', array( 'connection_timeout' => 10, 'exceptions' => true ) );
            $respuesta  = $soap->checkVat( [
                'countryCode'   => $pais,
                'vatNumber'     => $nif,
            ] );
            // Sólo se guarda en caché una respuesta concluyente del servicio (la propiedad
            // `valid` presente). Si VIES contesta cualquier otra cosa —una caída, un error
            // del Estado miembro, una respuesta inesperada—, no se guarda nada: dar por no
            // válido un número que sí lo es, y recordarlo durante días, deja sin exención a
            // un cliente legítimo hasta que caduque la caché.
            if ( ! isset( $respuesta->valid ) ) {
                return 44;
            }

            $resultado = ( true === $respuesta->valid );
            // Se guarda como '1'/'0': un `false` guardado tal cual es indistinguible de
            // «no hay caché» al leerlo con get_transient(). Los no válidos caducan antes,
            // porque un número puede darse de alta en cualquier momento.
            set_transient( $cache_key, $resultado ? '1' : '0', $resultado ? 30 * DAY_IN_SECONDS : DAY_IN_SECONDS );

            return $resultado;
        } catch ( SoapFault $e ) {
            // Comprueba el VIES por otra vía. MS_MAX_CONCURRENT_REQ es que el servicio del
            // Estado miembro está saturado en ese instante (Francia lo devuelve a menudo):
            // un segundo después suele contestar, así que se reintenta una sola vez antes de
            // darlo por no verificable. MS_UNAVAILABLE es una caída y no se reintenta.
            for ( $intento = 1; $intento <= 2; $intento++ ) {
                $respuesta  = wp_remote_get( "https://ec.europa.eu/taxation_customs/vies/rest-api/ms/$pais/vat/$nif" );
                if ( is_wp_error( $respuesta ) ) {
                    return 44; // Error de conexión: no se sabe si es válido, no es que no lo sea.
                }

                $data       = json_decode( wp_remote_retrieve_body( $respuesta ) );
                if ( 1 === $intento && isset( $data->userError ) && 'MS_MAX_CONCURRENT_REQ' === $data->userError ) {
                    sleep( 1 );
                    continue;
                }
                break;
            }

			// 44: error de concurrencia o servicio no disponible.
            if ( isset( $data->userError ) && in_array( $data->userError, array( 'MS_MAX_CONCURRENT_REQ', 'MS_UNAVAILABLE' ), true ) ) {
                return 44;
            }
            // Igual que arriba: sin respuesta concluyente no se guarda nada en caché, y el número
            // queda como no verificable ahora mismo.
            if ( ! isset( $data->isValid ) ) {
                return 44;
            }

            $resultado = ( true === $data->isValid );
            set_transient( $cache_key, $resultado ? '1' : '0', $resultado ? 30 * DAY_IN_SECONDS : DAY_IN_SECONDS );

            return $resultado;
        }
    }
    
	/**
	 * Validaciones previas y comprobación del EORI (con caché y múltiples fuentes).
	 *
	 * @param string $nif  EORI a validar.
	 * @param string $pais ISO2 del país a considerar.
	 * @return bool        true si es válido o no procede validar; false si inválido.
	 */
    public function apg_nif_comprobacion_eori( string $nif, string $pais ): bool {
        global $apg_nif_settings;

        if ( empty( $nif ) || empty( $pais ) ) {
            return false;
        }

        if ( ! isset( $apg_nif_settings['validacion_eori'] ) || '1' !== $apg_nif_settings['validacion_eori'] ) {
            return true;
        }

        if ( ! isset( $apg_nif_settings['eori_paises'] ) || ! in_array( $pais, $apg_nif_settings['eori_paises'], true ) ) {
            return true;
        }

        // Un EORI es el código de país seguido de hasta quince caracteres alfanuméricos.
        // Comprobarlo aquí evita consultar a HMRC o a la Comisión Europea con algo que no
        // puede ser un EORI, y ahorra esas esperas al cliente.
        if ( ! preg_match( '/^[A-Z]{2}[A-Z0-9]{1,15}$/', strtoupper( $nif ) ) ) {
            return false;
        }

        return $this->apg_nif_es_valido_eori( $nif, $pais );
    }    
    
	/**
	 * Comprueba el EORI con fuentes oficiales, con caché: el registro del propio país
	 * (Noruega, Suiza, Tailandia), HMRC (GB) o la Comisión Europea (UE e Irlanda del Norte).
	 *
	 * @param string $nif  EORI a validar.
	 * @param string $pais ISO2 del país.
	 * @return bool        true si válido; false en caso contrario.
	 */
    public function apg_nif_es_valido_eori( string $nif, string $pais ): bool {
        // Gestión de caché.
        $cache_key  = 'apg_eori_' . md5( $pais . '_' . $nif );
        $cached     = get_transient( $cache_key );
        if ( $cached !== false ) {
            return '1' === $cached || 1 === $cached || true === $cached;
        }

        // A partir de aquí sí hay consulta externa: es lo único que gasta cupo.
        if ( $this->apg_nif_supera_limite_de_consultas() ) {
            return true; // Sin consulta no se bloquea la venta; al finalizar la compra se comprueba de verdad.
        }

        // Países sin EORI que identifican a las empresas con el número de su registro oficial.
        // Sólo ellos: Francia, Chequia o Finlandia también tienen registro, pero su EORI se
        // comprueba en el servicio de la Comisión, que es el que dice si está dado de alta.
        $pais_numero = strtoupper( substr( $nif, 0, 2 ) );
        if ( in_array( $pais_numero, array( 'NO', 'CH', 'TH' ), true ) && APG_NIF_Registros::soporta( $pais_numero ) ) {
            $resultado = APG_NIF_Registros::consulta( $pais_numero, $nif );

            // Sin respuesta concluyente no se guarda nada en caché (el registro ya guarda la suya).
            return true === $resultado;
        }

		// HMRC (GB sin XI).
        if ( $pais === 'GB' && strpos( $nif, 'XI' ) === false ) {
            $response   = wp_remote_post( 'https://api.service.hmrc.gov.uk/customs/eori/lookup/check-multiple-eori', array(
                'headers'   => array( 'Content-Type' => 'application/json' ),
                'body'      => json_encode( array( 'eoris' => array( $nif ) ) ),
            ) );
            $eori       = json_decode( wp_remote_retrieve_body( $response ) );

            // Sin respuesta concluyente no se guarda nada en caché.
            if ( ! isset( $eori->eoris[0]->valid ) ) {
                return false;
            }

            $resultado  = ( true === $eori->eoris[0]->valid );
            set_transient( $cache_key, $resultado ? '1' : '0', $resultado ? 30 * DAY_IN_SECONDS : DAY_IN_SECONDS );

            return $resultado;
		// SOAP UE: EORI de la Unión y de Irlanda del Norte (XI), que HMRC no admite.
        } else {
            try {
                $soap       = new SoapClient( 'https://ec.europa.eu/taxation_customs/dds2/eos/validation/services/validation?wsdl', array( 'connection_timeout' => 10, 'exceptions' => true ) );
                $respuesta  = $soap->validateEORI( array( 'eori' => $nif ) );
                // Sin respuesta concluyente no se guarda nada en caché.
                if ( ! isset( $respuesta->return->result->statusDescr ) ) {
                    return false;
                }

                $resultado  = ( 'Valid' === $respuesta->return->result->statusDescr );
                set_transient( $cache_key, $resultado ? '1' : '0', $resultado ? 30 * DAY_IN_SECONDS : DAY_IN_SECONDS );

                return $resultado;
            } catch ( SoapFault $e ) {
                return false;
            }
        }
    }
}

// Se guarda la instancia para que el comprobador de datos fiscales valide con ella sin
// volver a registrar los ganchos.
$GLOBALS['apg_nif_pedido'] = new APG_Campo_NIF_en_Pedido();

/**
 * Divide una cadena con varios objetos JSON contiguos en un array de objetos (como strings).
 *
 * Útil cuando la fuente devuelve múltiples objetos JSON sin separadores válidos para `json_decode()`.
 *
 * @param string $json Cadena con uno o varios objetos/arrays JSON contiguos.
 * @return array<int,string> Objetos JSON individuales como cadenas.
 *
 * Ya no la usa el plugin (servía para vatapp.net); se conserva porque es una función
 * global que alguien puede estar llamando.
 *
 * @see http://ryanuber.com/07-31-2012/split-and-decode-json-php.html
 */
function apg_nif_json_split_objects( string $json ): array {
    $q          = false;
    $len        = strlen( $json );
    $objects    = array();
    for ( $l = $c = $i = 0; $i < $len; $i++ ) {
        $json[ $i ] == '"' && ( $i > 0 ? $json[ $i - 1 ] : '' ) != '\\' && $q = !$q;
        if ( ! $q && in_array( $json[ $i ], array( " ", "\r", "\n", "\t" ) ) ) {
            continue;
        }
        in_array( $json[ $i ], array( '{', '[' ) ) && ! $q && $l++;
        in_array( $json[ $i ], array( '}', ']' ) ) && ! $q && $l--;
        ( isset( $objects[ $c ] ) && $objects[ $c ] .= $json[ $i ] ) || $objects[ $c ] = $json[ $i ];
        $c += ( $l == 0 );
    }
    
    return $objects;
}
