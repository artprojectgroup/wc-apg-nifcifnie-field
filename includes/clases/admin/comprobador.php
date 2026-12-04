<?php
/**
 * Comprobador de datos fiscales: revisa los pedidos de un periodo y dice qué les falta para
 * poder emitir una factura completa.
 *
 * Sólo diagnostica. No emite, no firma, no numera ni guarda nada: lee los pedidos y, si hay
 * un plugin de facturas, el número que ese plugin ya les puso.
 *
 * @package WC_APG_NIFCIFNIE_Field
 */

// Igual no deberías poder abrirme.
defined( 'ABSPATH' ) || exit;

/**
 * Pestaña «Comprobador de datos fiscales» de la página de ajustes del plugin.
 */
class APG_NIF_Comprobador {

	/**
	 * Claves de metadatos de pedido donde los plugins de facturas guardan el número.
	 *
	 * - `_wcpdf_invoice_number`: PDF Invoices & Packing Slips for WooCommerce (WP Overnight).
	 * - `wf_invoice_number`: WooCommerce PDF Invoices, Packing Slips and Credit Notes (WebToffee).
	 *
	 * Ampliable con el filtro `apg_nif_claves_numero_factura`.
	 *
	 * @return string[]
	 */
	private static function claves_numero_factura(): array {
		return (array) apply_filters( 'apg_nif_claves_numero_factura', array( '_wcpdf_invoice_number', 'wf_invoice_number' ) );
	}

	/**
	 * Textos de cada incidencia.
	 *
	 * @return array<string,string>
	 */
	private static function incidencias(): array {
		return array(
			'nif_falta'        => __( 'No NIF/CIF/NIE/VAT number', 'wc-apg-nifcifnie-field' ),
			'nif_no_valido'    => __( 'NIF/CIF/NIE/VAT number not valid for its country', 'wc-apg-nifcifnie-field' ),
			'nombre_falta'     => __( 'No name or company name', 'wc-apg-nifcifnie-field' ),
			'razon_social'     => __( 'Company tax number without company name', 'wc-apg-nifcifnie-field' ),
			'domicilio'        => __( 'Incomplete billing address', 'wc-apg-nifcifnie-field' ),
			'iva_sin_desglose' => __( 'No VAT broken down and no exemption recorded', 'wc-apg-nifcifnie-field' ),
			'iva_sin_tipo'     => __( 'Tax line without its rate stored', 'wc-apg-nifcifnie-field' ),
			'exento_sin_vat'   => __( 'VAT exempt without a valid VAT number', 'wc-apg-nifcifnie-field' ),
			'vies_pendiente'   => __( 'VAT exemption still waiting for VIES', 'wc-apg-nifcifnie-field' ),
			'vies_no_valido'   => __( 'VAT exemption refused by VIES afterwards', 'wc-apg-nifcifnie-field' ),
			'vies_sin_verificar' => __( 'VAT exemption never confirmed by VIES', 'wc-apg-nifcifnie-field' ),
		);
	}

	/**
	 * Pinta la pantalla.
	 *
	 * @return void
	 */
	public static function pantalla() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'wc-apg-nifcifnie-field' ) );
		}

		$estados_wc = wc_get_order_statuses();
		$revisar    = isset( $_GET['apg_nif_revisar'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'apg_nif_comprobador' );

		// Por omisión, el mes en curso y los pedidos completados y en proceso.
		// date_i18n() y no wp_date(), que exige WordPress 5.3: el plugin admite desde la 5.0.
		$desde    = date_i18n( 'Y-m-01' );
		$hasta    = date_i18n( 'Y-m-d' );
		$estados  = array( 'wc-completed', 'wc-processing' );
		$con_fallos = true;

		if ( $revisar ) {
			$desde      = self::fecha( isset( $_GET['desde'] ) ? sanitize_text_field( wp_unslash( $_GET['desde'] ) ) : '', $desde );
			$hasta      = self::fecha( isset( $_GET['hasta'] ) ? sanitize_text_field( wp_unslash( $_GET['hasta'] ) ) : '', $hasta );
			$estados    = isset( $_GET['estados'] ) ? array_values( array_intersect( array_map( 'sanitize_key', (array) wp_unslash( $_GET['estados'] ) ), array_keys( $estados_wc ) ) ) : array();
			$con_fallos = ! empty( $_GET['con_fallos'] );
		}
		?>
<div class="wrap woocommerce">
	<h2><?php esc_html_e( 'APG NIF/CIF/NIE field Options.', 'wc-apg-nifcifnie-field' ); ?></h2>
	<h3><a href="<?php echo esc_url( apg_nif_enlace( 'plugin_url' ) ); ?>" title="Art Project Group"><?php echo esc_html( $GLOBALS['apg_nif']['plugin'] ); ?></a></h3>
		<?php APG_Campo_NIF::pestanas( 'comprobador' ); ?>
	<p><?php esc_html_e( 'Add to WooCommerce a NIF/CIF/NIE field, validate the field before submission and let the admin configure the billing and shipping forms.', 'wc-apg-nifcifnie-field' ); ?></p>
		<?php
		// La misma cabecera y el mismo cuadro de información que la pestaña de ajustes.
		global $apg_nif;
		include dirname( __DIR__, 2 ) . '/cuadro-informacion.php';
		// phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage -- Static plugin image does not require attachment ID
		?>
	<div class="cabecera"><a href="<?php echo esc_url( apg_nif_enlace( 'plugin_url' ) ); ?>" title="<?php echo esc_attr( $GLOBALS['apg_nif']['plugin'] ); ?>" target="_blank"><img src="<?php echo esc_url( plugins_url( 'assets/images/cabecera.jpg', DIRECCION_apg_nif ) ); ?>" class="imagen" alt="<?php echo esc_attr( $GLOBALS['apg_nif']['plugin'] ); ?>" /></a></div>
	<div class="apg-comprobador-formulario">
	<h2><?php esc_html_e( 'Tax data check', 'wc-apg-nifcifnie-field' ); ?></h2>
	<p><?php esc_html_e( 'Reviews the orders of a period and tells you what each one lacks to issue a full invoice: tax number, name or company name, full address and VAT breakdown, plus gaps and duplicates in the invoice numbering if you use an invoicing plugin.', 'wc-apg-nifcifnie-field' ); ?></p>
	<div class="notice notice-info inline"><p><?php esc_html_e( 'This is a diagnosis only. The plugin does not issue, sign or number invoices, and it does not change any order. What an invoice must contain depends on your country and your business: check with your tax advisor before acting on it.', 'wc-apg-nifcifnie-field' ); ?></p></div>

	<form method="get">
		<input type="hidden" name="page" value="wc-apg-nifcifnie-field" />
		<input type="hidden" name="tab" value="comprobador" />
		<input type="hidden" name="apg_nif_revisar" value="1" />
		<?php wp_nonce_field( 'apg_nif_comprobador', '_wpnonce', false ); ?>
		<table class="form-table">
			<tr>
				<th scope="row"><label for="apg_nif_desde"><?php esc_html_e( 'Period', 'wc-apg-nifcifnie-field' ); ?></label></th>
				<td>
					<span class="apg-periodo">
						<input type="date" id="apg_nif_desde" name="desde" value="<?php echo esc_attr( $desde ); ?>" />
						<span aria-hidden="true">&ndash;</span>
						<input type="date" id="apg_nif_hasta" name="hasta" value="<?php echo esc_attr( $hasta ); ?>" aria-label="<?php esc_attr_e( 'Until', 'wc-apg-nifcifnie-field' ); ?>" />
					</span>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Order statuses', 'wc-apg-nifcifnie-field' ); ?></th>
				<td>
					<select name="estados[]" multiple="multiple" class="wc-enhanced-select" aria-label="<?php esc_attr_e( 'Order statuses', 'wc-apg-nifcifnie-field' ); ?>">
						<?php foreach ( $estados_wc as $clave => $nombre ) : ?>
						<option value="<?php echo esc_attr( $clave ); ?>" <?php selected( in_array( $clave, $estados, true ) ); ?>><?php echo esc_html( $nombre ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Show', 'wc-apg-nifcifnie-field' ); ?></th>
				<td><label><input type="checkbox" name="con_fallos" value="1" <?php checked( $con_fallos ); ?> /> <?php esc_html_e( 'Only orders with something missing', 'wc-apg-nifcifnie-field' ); ?></label></td>
			</tr>
		</table>
		<?php submit_button( __( 'Check orders', 'wc-apg-nifcifnie-field' ), 'primary', '', false ); ?>
	</form>
	</div>
	<div class="apg-comprobador">
		<?php
		if ( $revisar ) {
			self::resultado( $desde, $hasta, $estados, $con_fallos );
		}
		?>
	</div>
</div>
		<?php
	}

	/**
	 * Devuelve la fecha si es válida (AAAA-MM-DD) y, si no, la alternativa.
	 *
	 * @param string $fecha       Fecha recibida.
	 * @param string $alternativa Fecha por omisión.
	 * @return string
	 */
	private static function fecha( string $fecha, string $alternativa ): string {
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $p ) && checkdate( (int) $p[2], (int) $p[3], (int) $p[1] ) ) {
			return $fecha;
		}

		return $alternativa;
	}

	/**
	 * Revisa los pedidos y pinta el resultado.
	 *
	 * @param string   $desde      Fecha inicial (incluida).
	 * @param string   $hasta      Fecha final (incluida).
	 * @param string[] $estados    Estados de pedido con el prefijo wc-.
	 * @param bool     $con_fallos Mostrar sólo los pedidos con incidencias.
	 * @return void
	 */
	private static function resultado( string $desde, string $hasta, array $estados, bool $con_fallos ) {
		if ( empty( $estados ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Choose at least one order status.', 'wc-apg-nifcifnie-field' ) . '</p></div>';
			return;
		}

		// Tope de pedidos por revisión: cada pedido se carga entero, y en una tienda grande un
		// periodo largo puede ser demasiado para una sola petición.
		$maximo  = max( 1, (int) apply_filters( 'apg_nif_comprobador_maximo', 1000 ) );
		$pedidos = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => $estados,
				'date_created' => $desde . '...' . $hasta,
				'limit'        => $maximo + 1,
				'orderby'      => 'date',
				'order'        => 'DESC',
			)
		);

		$recortado = count( $pedidos ) > $maximo;
		if ( $recortado ) {
			$pedidos = array_slice( $pedidos, 0, $maximo );
		}

		$textos    = self::incidencias();
		$recuento  = array_fill_keys( array_keys( $textos ), 0 );
		$filas     = array();
		$facturas  = array();
		$con_numero = 0;
		$gratuitos  = 0;

		foreach ( $pedidos as $pedido ) {
			// Un pedido de importe cero no se factura: no se revisa ni se cuenta como incidencia.
			if ( (float) $pedido->get_total() <= 0 ) {
				$gratuitos++;
				continue;
			}

			$fallos = self::revisa_pedido( $pedido );
			foreach ( array_keys( $fallos ) as $clave ) {
				$recuento[ $clave ]++;
			}

			if ( ! $con_fallos || ! empty( $fallos ) ) {
				$filas[] = array( $pedido, $fallos );
			}

			$numero = self::numero_factura( $pedido );
			if ( null !== $numero ) {
				$con_numero++;
				$facturas[] = $numero;
			}
		}
		?>
	<h2><?php esc_html_e( 'Summary', 'wc-apg-nifcifnie-field' ); ?></h2>
		<?php if ( $recortado ) : ?>
	<div class="notice notice-warning inline"><p>
			<?php
			printf(
				/* translators: %s: maximum number of orders reviewed */
				esc_html__( 'The period has more orders than can be reviewed at once: only the %s most recent ones have been checked. Choose a shorter period to see the rest.', 'wc-apg-nifcifnie-field' ),
				esc_html( number_format_i18n( $maximo ) )
			);
			?>
	</p></div>
		<?php endif; ?>
	<p>
		<?php
		printf(
			/* translators: %s: number of orders reviewed */
			esc_html( _n( '%s order reviewed.', '%s orders reviewed.', count( $pedidos ) - $gratuitos, 'wc-apg-nifcifnie-field' ) ),
			esc_html( number_format_i18n( count( $pedidos ) - $gratuitos ) )
		);
		if ( $gratuitos > 0 ) {
			echo ' ';
			printf(
				/* translators: %s: number of orders with a zero total */
				esc_html( _n( '%s order with a zero total has been left out, because there is nothing to invoice.', '%s orders with a zero total have been left out, because there is nothing to invoice.', $gratuitos, 'wc-apg-nifcifnie-field' ) ),
				esc_html( number_format_i18n( $gratuitos ) )
			);
		}
		?>
	</p>
	<table class="widefat striped">
		<thead><tr><th><?php esc_html_e( 'What is missing', 'wc-apg-nifcifnie-field' ); ?></th><th><?php esc_html_e( 'Orders', 'wc-apg-nifcifnie-field' ); ?></th></tr></thead>
		<tbody>
		<?php foreach ( $textos as $clave => $texto ) : ?>
			<tr><td><?php echo esc_html( $texto ); ?></td><td><?php echo esc_html( number_format_i18n( $recuento[ $clave ] ) ); ?></td></tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Invoice numbering', 'wc-apg-nifcifnie-field' ); ?></h2>
		<?php self::pinta_numeracion( $facturas, $con_numero, count( $pedidos ) - $gratuitos ); ?>

	<h2><?php esc_html_e( 'Orders', 'wc-apg-nifcifnie-field' ); ?></h2>
		<?php if ( empty( $filas ) ) : ?>
	<p><?php echo esc_html( $con_fallos ? __( 'No order of the period is missing anything.', 'wc-apg-nifcifnie-field' ) : __( 'There are no orders in the period.', 'wc-apg-nifcifnie-field' ) ); ?></p>
		<?php else : ?>
	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'Order', 'wc-apg-nifcifnie-field' ); ?></th>
			<th><?php esc_html_e( 'Date', 'wc-apg-nifcifnie-field' ); ?></th>
			<th><?php esc_html_e( 'Total', 'wc-apg-nifcifnie-field' ); ?></th>
			<th><?php esc_html_e( 'NIF/CIF/NIE/VAT', 'wc-apg-nifcifnie-field' ); ?></th>
			<th><?php esc_html_e( 'What is missing', 'wc-apg-nifcifnie-field' ); ?></th>
		</tr></thead>
		<tbody>
			<?php
			foreach ( $filas as $fila ) :
				list( $pedido, $fallos ) = $fila;
				$fecha = $pedido->get_date_created();
				?>
			<tr>
				<td><a href="<?php echo esc_url( $pedido->get_edit_order_url() ); ?>">#<?php echo esc_html( $pedido->get_order_number() ); ?></a></td>
				<td><?php echo esc_html( $fecha ? wc_format_datetime( $fecha ) : '' ); ?></td>
				<td><?php echo wp_kses_post( wc_price( $pedido->get_total(), array( 'currency' => $pedido->get_currency() ) ) ); ?></td>
				<td><?php echo esc_html( self::nif( $pedido ) ); ?></td>
				<td>
				<?php
				if ( empty( $fallos ) ) {
					echo '&mdash;';
				} else {
					echo '<ul style="margin:0">';
					foreach ( $fallos as $clave => $detalle ) {
						echo '<li>' . esc_html( $textos[ $clave ] ) . ( '' !== $detalle ? ': ' . esc_html( $detalle ) : '' ) . '</li>';
					}
					echo '</ul>';
				}
				?>
				</td>
			</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
		<?php endif; ?>
		<?php
	}

	/**
	 * NIF del pedido: la clave canónica y, en pedidos antiguos, la heredada sin guion bajo.
	 *
	 * @param WC_Order $pedido Pedido.
	 * @return string
	 */
	private static function nif( $pedido ): string {
		$nif = (string) $pedido->get_meta( '_billing_nif', true );
		if ( '' === $nif ) {
			$nif = (string) $pedido->get_meta( 'billing_nif', true );
		}

		return strtoupper( trim( $nif ) );
	}

	/**
	 * Revisa un pedido.
	 *
	 * @param WC_Order $pedido Pedido.
	 * @return array<string,string> Incidencia => detalle ('' si no hay detalle).
	 */
	private static function revisa_pedido( $pedido ): array {
		$fallos = array();
		$pais   = strtoupper( (string) $pedido->get_billing_country() );
		$nif    = self::nif( $pedido );
		$valido = null; // null: no se sabe validar ese país.

		if ( '' === $nif ) {
			$fallos['nif_falta'] = '';
		} else {
			$valido = self::nif_valido( $nif, $pais );
			if ( false === $valido ) {
				$fallos['nif_no_valido'] = $nif;
			}
		}

		$nombre  = trim( $pedido->get_billing_first_name() . ' ' . $pedido->get_billing_last_name() );
		$empresa = trim( (string) $pedido->get_billing_company() );
		if ( '' === $nombre && '' === $empresa ) {
			$fallos['nombre_falta'] = '';
		}

		$nif_es = preg_replace( '/[^A-Z0-9]/', '', $nif );
		if ( '' === $empresa && ( 'ES' === $pais || 0 === strpos( $nif_es, 'ES' ) ) && apg_nif_es_nif_de_entidad( $nif_es ) ) {
			$fallos['razon_social'] = '';
		}

		$faltan = self::domicilio_incompleto( $pedido, $pais );
		if ( ! empty( $faltan ) ) {
			$fallos['domicilio'] = implode( ', ', $faltan );
		}

		$exento = 'yes' === $pedido->get_meta( 'is_vat_exempt', true );
		if ( wc_tax_enabled() ) {
			// En las ventas fuera de la UE lo normal es no llevar IVA: sólo se avisa dentro.
			$pais_iva = $pedido->get_shipping_country() ? $pedido->get_shipping_country() : $pais;
			$en_ue    = in_array( strtoupper( $pais_iva ), WC()->countries->get_european_union_countries( 'eu_vat' ), true );

			if ( ! $exento && $en_ue && (float) $pedido->get_total() > 0 && 0.0 === (float) $pedido->get_total_tax() ) {
				$fallos['iva_sin_desglose'] = '';
			}

			foreach ( $pedido->get_taxes() as $impuesto ) {
				if ( method_exists( $impuesto, 'get_rate_percent' ) && null === $impuesto->get_rate_percent() ) {
					$fallos['iva_sin_tipo'] = $impuesto->get_label();
					break;
				}
			}
		}

		if ( $exento && ( '' === $nif || false === $valido ) ) {
			$fallos['exento_sin_vat'] = '';
		}

		// Exenciones aplicadas mientras VIES no respondía (ajuste «Si VIES no responde»).
		$vies = (string) $pedido->get_meta( '_apg_nif_vies', true );
		if ( in_array( $vies, array( 'pendiente', 'no_valido', 'sin_verificar' ), true ) ) {
			$fallos[ 'vies_' . $vies ] = '';
		}

		return $fallos;
	}

	/**
	 * Valida el NIF con el mismo validador que usa el formulario de compra.
	 *
	 * @param string $nif  NIF del pedido.
	 * @param string $pais País de facturación.
	 * @return bool|null null si el plugin no sabe validar ese país.
	 */
	private static function nif_valido( string $nif, string $pais ) {
		$validador = isset( $GLOBALS['apg_nif_pedido'] ) ? $GLOBALS['apg_nif_pedido'] : null;
		if ( ! $validador instanceof APG_Campo_NIF_en_Pedido ) {
			return null;
		}

		$limpio  = preg_replace( '/[^A-Z0-9+*]/', '', strtoupper( $nif ) );
		$prefijo = substr( $limpio, 0, 2 );
		$paises  = array_merge( (array) $validador->listado_paises, array( 'EL', 'XI' ) );

		if ( ! in_array( $prefijo, $paises, true ) ) {
			$prefijo = $pais;
		}

		if ( ! in_array( $pais, (array) $validador->listado_paises, true ) && ! in_array( $prefijo, $paises, true ) ) {
			return null;
		}

		return (bool) $validador->apg_nif_validacion_internacional( $limpio, $pais, $prefijo );
	}

	/**
	 * Campos del domicilio que faltan, según lo que WooCommerce exige en ese país.
	 *
	 * @param WC_Order $pedido Pedido.
	 * @param string   $pais   País de facturación.
	 * @return string[] Etiquetas de los campos vacíos.
	 */
	private static function domicilio_incompleto( $pedido, string $pais ): array {
		if ( '' === $pais ) {
			return array( __( 'Country / Region', 'wc-apg-nifcifnie-field' ) );
		}

		$campos = WC()->countries->get_address_fields( $pais, 'billing_' );
		$faltan = array();

		foreach ( array( 'address_1', 'city', 'postcode', 'state' ) as $campo ) {
			$clave = 'billing_' . $campo;
			if ( empty( $campos[ $clave ] ) || empty( $campos[ $clave ]['required'] ) || ! empty( $campos[ $clave ]['hidden'] ) ) {
				continue;
			}

			$getter = 'get_billing_' . $campo;
			if ( '' === trim( (string) $pedido->$getter() ) ) {
				$faltan[] = isset( $campos[ $clave ]['label'] ) ? wp_strip_all_tags( $campos[ $clave ]['label'] ) : $campo;
			}
		}

		return $faltan;
	}

	/**
	 * Número de factura que le puso al pedido un plugin de facturas, con su año.
	 *
	 * @param WC_Order $pedido Pedido.
	 * @return array{numero:string,anio:int,pedido:int}|null
	 */
	private static function numero_factura( $pedido ) {
		foreach ( self::claves_numero_factura() as $clave ) {
			$numero = trim( (string) $pedido->get_meta( $clave, true ) );
			if ( '' === $numero ) {
				continue;
			}

			// El año de la factura, si el plugin lo guarda; si no, el del pedido.
			$fecha = (int) $pedido->get_meta( '_wcpdf_invoice_date', true );
			if ( $fecha <= 0 && $pedido->get_date_created() ) {
				$fecha = $pedido->get_date_created()->getTimestamp();
			}

			// El año en la zona horaria de la tienda: en UTC, una factura del 1 de enero a las
			// 00:30 en Madrid contaría en el año anterior.
			$momento = new DateTime( '@' . ( $fecha > 0 ? $fecha : time() ) );
			$momento->setTimezone( new DateTimeZone( wc_timezone_string() ) );

			return array(
				'numero' => $numero,
				'anio'   => (int) $momento->format( 'Y' ),
				'pedido' => $pedido->get_id(),
			);
		}

		return null;
	}

	/**
	 * Pinta los huecos y duplicados de la numeración.
	 *
	 * @param array $facturas   Facturas encontradas.
	 * @param int   $con_numero Pedidos con número de factura.
	 * @param int   $total      Pedidos revisados.
	 * @return void
	 */
	private static function pinta_numeracion( array $facturas, int $con_numero, int $total ) {
		if ( 0 === $con_numero ) {
			echo '<p>' . wp_kses( APG_NIF_Help::codigo( esc_html__( 'No invoice numbers found in these orders. The check works with PDF Invoices & Packing Slips for WooCommerce and with WebToffee PDF Invoices; other invoicing plugins can be added with the apg_nif_claves_numero_factura filter.', 'wc-apg-nifcifnie-field' ) ), array( 'code' => array() ) ) . '</p>';
			return;
		}

		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: orders with an invoice number, 2: orders reviewed */
					__( '%1$s of %2$s orders have an invoice number. Only the range between the lowest and the highest number of the period is checked.', 'wc-apg-nifcifnie-field' ),
					number_format_i18n( $con_numero ),
					number_format_i18n( $total )
				)
			)
		);

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Series', 'wc-apg-nifcifnie-field' ) . '</th>';
		echo '<th>' . esc_html__( 'Range', 'wc-apg-nifcifnie-field' ) . '</th>';
		echo '<th>' . esc_html__( 'Missing numbers', 'wc-apg-nifcifnie-field' ) . '</th>';
		echo '<th>' . esc_html__( 'Repeated numbers', 'wc-apg-nifcifnie-field' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( apg_nif_revisa_numeracion( $facturas ) as $serie ) {
			$nombre = ( '#' === $serie['serie'] ? __( 'No prefix', 'wc-apg-nifcifnie-field' ) : str_replace( '#', '…', $serie['serie'] ) ) . ' (' . $serie['anio'] . ')';
			$faltan = $serie['faltan'];
			$texto  = empty( $faltan ) ? '—' : implode( ', ', array_slice( $faltan, 0, 50 ) ) . ( count( $faltan ) > 50 ? ' (+' . number_format_i18n( count( $faltan ) - 50 ) . ')' : '' );
			$repes  = array();
			foreach ( $serie['duplicados'] as $numero => $pedidos ) {
				// El número de pedido que ve la tienda, que con un plugin de numeración
				// secuencial no es el ID interno.
				$numeros_pedido = array();
				foreach ( $pedidos as $id_pedido ) {
					$del_pedido       = wc_get_order( $id_pedido );
					$numeros_pedido[] = $del_pedido ? $del_pedido->get_order_number() : $id_pedido;
				}
				$repes[] = $numero . ' (#' . implode( ', #', $numeros_pedido ) . ')';
			}

			echo '<tr><td>' . esc_html( $nombre ) . '</td>';
			echo '<td>' . esc_html( $serie['desde'] . ' – ' . $serie['hasta'] ) . '</td>';
			echo '<td>' . esc_html( $texto ) . '</td>';
			echo '<td>' . esc_html( empty( $repes ) ? '—' : implode( '; ', $repes ) ) . '</td></tr>';
		}

		echo '</tbody></table>';
	}
}
