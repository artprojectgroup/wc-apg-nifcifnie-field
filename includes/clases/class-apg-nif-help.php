<?php
/**
 * Ayuda contextual de la página de ajustes: la pestaña «Ayuda» nativa de WordPress, con un panel
 * por cada bloque de la pantalla y una entrada por cada campo. La versión completa vive en la web
 * y se enlaza desde el lateral.
 *
 * @package WC_APG_NIFCIFNIE_Field
 */

defined( 'ABSPATH' ) || exit;

/**
 * Añade los paneles de ayuda a la pantalla de ajustes.
 */
class APG_NIF_Help {

	/**
	 * Sustituye la ayuda de la pantalla de ajustes por los paneles del plugin.
	 *
	 * La pantalla no tiene pestañas: es una página única con varios bloques, así que se añaden
	 * todos los paneles de una vez, uno por bloque y en el orden en que aparecen. Se engancha en
	 * load-{hook de la página de ajustes}.
	 *
	 * @return void
	 */
	public static function add_tabs() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		// La pestaña del comprobador tiene su propia ayuda.
		if ( 'comprobador' === APG_Campo_NIF::pestana_actual() ) {
			self::add_tabs_comprobador();

			return;
		}

		// La pantalla cuelga del menú de WooCommerce y WooCommerce ya ha añadido sus propios
		// paneles y su lateral (en current_screen, antes que este load-): sólo queda la ayuda de
		// este plugin.
		$screen->remove_help_tabs();

		foreach ( self::get_panels() as $id => $panel ) {
			$screen->add_help_tab(
				array(
					'id'      => 'apg_nif_help_' . $id,
					'title'   => $panel['title'],
					'content' => self::render( $panel['items'] ),
				)
			);
		}

		$screen->set_help_sidebar(
			'<p><strong>' . esc_html__( 'More help', 'wc-apg-nifcifnie-field' ) . '</strong></p>' .
			'<p><a href="' . esc_url( self::documentacion() ) . '" target="_blank">' . esc_html__( 'Full documentation', 'wc-apg-nifcifnie-field' ) . '</a></p>'
		);
	}

	/**
	 * Ayuda de la pantalla del comprobador de datos fiscales.
	 *
	 * @return void
	 */
	public static function add_tabs_comprobador() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$screen->remove_help_tabs();

		$paneles = array(
			'checker' => array(
				'title' => __( 'What it checks', 'wc-apg-nifcifnie-field' ),
				'items' => array(
					__( 'Reviews the orders of the period and statuses you choose and lists, for each one, what it lacks to issue a full invoice. It only reads: it does not issue, sign or number invoices, and it never changes an order. What an invoice must contain depends on your country and your business, so take it as a diagnosis to review with your advisor, not as a certificate.', 'wc-apg-nifcifnie-field' ),
					__( 'No NIF/CIF/NIE/VAT number', 'wc-apg-nifcifnie-field' )                       => __( 'the order has no tax number. A full invoice needs one; some countries allow a simplified invoice without it under a certain amount.', 'wc-apg-nifcifnie-field' ),
					__( 'NIF/CIF/NIE/VAT number not valid for its country', 'wc-apg-nifcifnie-field' ) => __( 'the number fails the official check digit of the billing country, the same check the checkout uses. Countries the plugin cannot validate are not flagged.', 'wc-apg-nifcifnie-field' ),
					__( 'No name or company name', 'wc-apg-nifcifnie-field' )                         => __( 'neither the first and last name nor the company are filled in.', 'wc-apg-nifcifnie-field' ),
					__( 'Company tax number without company name', 'wc-apg-nifcifnie-field' )        => __( 'a Spanish company tax number (CIF) with the company field empty: a company is invoiced by its registered name, not by the name of whoever placed the order.', 'wc-apg-nifcifnie-field' ),
					__( 'Incomplete billing address', 'wc-apg-nifcifnie-field' )                      => __( 'street, city, postcode or state empty, counting only the fields WooCommerce requires in that country.', 'wc-apg-nifcifnie-field' ),
					__( 'No VAT broken down and no exemption recorded', 'wc-apg-nifcifnie-field' )    => __( 'an order inside the European Union with taxes switched on, a total above zero, no tax and no VAT exemption. Sales outside the European Union are not flagged.', 'wc-apg-nifcifnie-field' ),
					__( 'Tax line without its rate stored', 'wc-apg-nifcifnie-field' )                => __( 'the order keeps the tax amount but not the percentage, which happens with orders from before WooCommerce 3.7.', 'wc-apg-nifcifnie-field' ),
					__( 'VAT exempt without a valid VAT number', 'wc-apg-nifcifnie-field' )           => __( 'the order was placed without VAT but has no tax number, or one that fails the check.', 'wc-apg-nifcifnie-field' ),
					__( 'VAT exemption still waiting for VIES', 'wc-apg-nifcifnie-field' )            => __( 'VIES did not answer at checkout and the exemption was applied provisionally; the plugin keeps checking the number every hour.', 'wc-apg-nifcifnie-field' ),
					__( 'VAT exemption refused by VIES afterwards', 'wc-apg-nifcifnie-field' )        => __( 'the exemption was applied provisionally and VIES later said the number is not valid: the order should have been charged VAT.', 'wc-apg-nifcifnie-field' ),
					__( 'VAT exemption never confirmed by VIES', 'wc-apg-nifcifnie-field' )           => __( 'the exemption was applied provisionally and VIES did not answer within the review period: check the number by hand.', 'wc-apg-nifcifnie-field' ),
				),
			),
			'numbering' => array(
				'title' => __( 'Invoice numbering', 'wc-apg-nifcifnie-field' ),
				'items' => array(
					__( 'The plugin does not number invoices. If you use PDF Invoices & Packing Slips for WooCommerce or WebToffee PDF Invoices, it reads the number they gave each order and looks for missing and repeated numbers. Each series is what surrounds the number (prefix and suffix) plus the year, because many shops start again every January. Only the range between the lowest and the highest number of the period is checked, so choose whole months or years. Another invoicing plugin can be added with the apg_nif_claves_numero_factura filter, which receives the list of order meta keys to read.', 'wc-apg-nifcifnie-field' ),
				),
			),
			'limits' => array(
				'title' => __( 'Large shops', 'wc-apg-nifcifnie-field' ),
				'items' => array(
					__( 'Up to 1,000 orders are reviewed at once, the most recent of the period, and the screen tells you when there were more. Choose shorter periods, or raise the limit with the apg_nif_comprobador_maximo filter if your server can take it.', 'wc-apg-nifcifnie-field' ),
				),
			),
		);

		foreach ( $paneles as $id => $panel ) {
			$screen->add_help_tab(
				array(
					'id'      => 'apg_nif_help_' . $id,
					'title'   => $panel['title'],
					'content' => self::render( $panel['items'] ),
				)
			);
		}

		$screen->set_help_sidebar(
			'<p><strong>' . esc_html__( 'More help', 'wc-apg-nifcifnie-field' ) . '</strong></p>' .
			'<p><a href="' . esc_url( self::documentacion() ) . '" target="_blank">' . esc_html__( 'Full documentation', 'wc-apg-nifcifnie-field' ) . '</a></p>'
		);
	}

	/**
	 * Dirección de la documentación en el idioma de quien lee la pantalla.
	 *
	 * @return string
	 */
	private static function documentacion() {
		//El idioma lo decide apg_nif_enlace(), que es quien guarda las dos direcciones.
		return apg_nif_enlace( 'documentacion' );
	}

	/**
	 * Pinta un panel: un párrafo de entrada y una lista de término => explicación.
	 *
	 * @param array $items Primer elemento: texto de entrada (cadena). Después, término => explicación.
	 * @return string
	 */
	private static function render( array $items ) {
		$html = '';
		$list = '';

		foreach ( $items as $term => $text ) {
			if ( is_int( $term ) ) {
				$html .= '<p>' . self::codigo( esc_html( $text ) ) . '</p>';
			} else {
				$list .= '<li><strong>' . esc_html( $term ) . '</strong>: ' . self::codigo( esc_html( $text ) ) . '</li>';
			}
		}

		return $html . ( '' !== $list ? '<ul>' . $list . '</ul>' : '' );
	}

	/**
	 * Envuelve en <code> los filtros del plugin citados en un texto ya escapado.
	 *
	 * @param string $texto Texto escapado.
	 * @return string
	 */
	public static function codigo( string $texto ): string {
		return preg_replace( '/\bapg_nif_[a-z_]+\b/', '<code>$0</code>', $texto );
	}

	/**
	 * Paneles de la pantalla de ajustes, en el orden de sus bloques.
	 *
	 * @return array ID del panel => array( title, items ).
	 */
	private static function get_panels() {
		return array(
			'field'      => array(
				'title' => __( 'The field', 'wc-apg-nifcifnie-field' ),
				'items' => array(
					__( 'How the NIF/CIF/NIE field looks on the billing and shipping forms. Leave any of these boxes empty and the field falls back to the default value shown in grey. The first two boxes leave this screen as soon as you switch the VIES VAT number or the EORI number on: from then on the label of that number is the one in use, for every customer.', 'wc-apg-nifcifnie-field' ),
					__( 'Field label', 'wc-apg-nifcifnie-field' )       => sprintf( /* translators: %s: default value of the setting. */ __( 'the name the customer reads above the field. By default: "%s"', 'wc-apg-nifcifnie-field' ), __( 'NIF/CIF/NIE', 'wc-apg-nifcifnie-field' ) ),
					__( 'Field placeholder', 'wc-apg-nifcifnie-field' ) => sprintf( /* translators: %s: default value of the setting. */ __( 'the hint shown inside the empty field. By default: "%s"', 'wc-apg-nifcifnie-field' ), _x( 'NIF/CIF/NIE number', 'placeholder', 'wc-apg-nifcifnie-field' ) ),
					__( 'Error message', 'wc-apg-nifcifnie-field' )     => sprintf( /* translators: %s: default value of the setting. */ __( 'what the customer reads when the number is not valid. By default: "%s"', 'wc-apg-nifcifnie-field' ), __( 'Please enter a valid NIF/CIF/NIE.', 'wc-apg-nifcifnie-field' ) ),
					__( 'Field priority', 'wc-apg-nifcifnie-field' )    => __( 'where the field sits in the form: the lower the number, the higher it goes. It is 31 by default, which places it right after the company name. The screen lists the priorities your other fields are using, so you can pick a number that puts it where you want.', 'wc-apg-nifcifnie-field' ),
				),
			),

			'required'   => array(
				'title' => __( 'When it is required', 'wc-apg-nifcifnie-field' ),
				'items' => array(
					__( 'Which forms show the field and when the customer is forced to fill it in. Billing and shipping are set separately.', 'wc-apg-nifcifnie-field' ),
					__( 'Require billing field?', 'wc-apg-nifcifnie-field' )                 => __( 'the order cannot be placed without a number on the billing form.', 'wc-apg-nifcifnie-field' ),
					__( 'Require billing field from this amount', 'wc-apg-nifcifnie-field' ) => __( 'makes the billing field required only for orders of that amount or more, taxes included, even when the box above is unticked. Leave it empty to switch it off. It never affects the shipping form.', 'wc-apg-nifcifnie-field' ),
					__( 'Require shipping field?', 'wc-apg-nifcifnie-field' )                => __( 'the same, for the shipping form. It only has an effect when the field is shown there.', 'wc-apg-nifcifnie-field' ),
					__( 'Show shipping field?', 'wc-apg-nifcifnie-field' )                   => __( 'adds the field to the shipping form as well. Unticked, the field exists only on the billing form.', 'wc-apg-nifcifnie-field' ),
				),
			),

			'validation' => array(
				'title' => __( 'Validation', 'wc-apg-nifcifnie-field' ),
				'items' => array(
					__( 'Whether the number is checked before the order goes through, or simply stored as typed.', 'wc-apg-nifcifnie-field' ),
					__( 'Validate field?', 'wc-apg-nifcifnie-field' ) => __( 'checks that the number is a real NIF, CIF or NIE, letter included, and stops the order with the error message above if it is not. Unticked, anything the customer types is accepted.', 'wc-apg-nifcifnie-field' ),
					__( 'Check in official registers?', 'wc-apg-nifcifnie-field' ) => __( 'besides the format, asks the official business register of the customer\'s country whether the number exists, for the countries that offer a free public register (listed under the box). Only business numbers are looked up: in many countries a private customer\'s tax number is their identity card number, which is not in these registers, so it is never asked about. Within the European Union this also checks national business numbers that VIES does not know. With "Validate field?" ticked, a number the register does not know stops the order like a wrong one; without it, the answer only decides a provisional VAT exemption. If the register does not answer, the format decides, so a slow or broken register never blocks a sale. Answers are kept for 30 days, or 1 day when the number does not exist.', 'wc-apg-nifcifnie-field' ),
				),
			),

			'vies'       => array(
				'title' => __( 'VIES VAT number', 'wc-apg-nifcifnie-field' ),
				'items' => array(
					__( 'Lets customers from the rest of the European Union enter their VAT number, which is checked live against the VIES register of the European Commission. It needs the SoapClient PHP class: without it the plugin warns you and keeps this switched off. With the EORI number switched on as well, the two boxes that set the label leave this screen, because the EORI ones take over.', 'wc-apg-nifcifnie-field' ),
					__( 'Allow VIES VAT number?', 'wc-apg-nifcifnie-field' )                  => __( 'switches the VAT number on. The six settings below only matter once it is ticked.', 'wc-apg-nifcifnie-field' ),
					__( 'VIES VAT number field label', 'wc-apg-nifcifnie-field' )             => sprintf( /* translators: %s: default value of the setting. */ __( 'the label the whole field takes, for every customer and not only those outside your country, as soon as the VIES VAT number is switched on. By default: "%s"', 'wc-apg-nifcifnie-field' ), __( 'NIF/CIF/NIE/VAT number', 'wc-apg-nifcifnie-field' ) ),
					__( 'VIES VAT number field placeholder', 'wc-apg-nifcifnie-field' )       => sprintf( /* translators: %s: default value of the setting. */ __( 'the hint inside that field. By default: "%s"', 'wc-apg-nifcifnie-field' ), _x( 'NIF/CIF/NIE/VAT number', 'placeholder', 'wc-apg-nifcifnie-field' ) ),
					__( 'VIES VAT number error message', 'wc-apg-nifcifnie-field' )           => sprintf( /* translators: %s: default value of the setting. */ __( 'what the customer reads when VIES answers that the number does not exist. By default: "%s"', 'wc-apg-nifcifnie-field' ), __( 'Please enter a valid VIES VAT number.', 'wc-apg-nifcifnie-field' ) ),
					__( 'VIES VAT number request error message', 'wc-apg-nifcifnie-field' )   => __( 'what the customer reads when VIES cannot answer because the shop has made too many requests in a short time. This is not a wrong number: it is the register asking you to wait.', 'wc-apg-nifcifnie-field' ),
					__( 'Country that decides the VAT exemption', 'wc-apg-nifcifnie-field' ) => __( 'the exemption only applies when the sale goes to another country of the European Union, and this setting says which address tells it. Billing address, the default, is how the plugin has always worked, and changing it changes the VAT your customers pay, so do it only if your advisor tells you so. With the address WooCommerce uses, the plugin follows WooCommerce > Settings > Tax > Calculate tax based on: if that is the shipping address, a customer billed in your country with a VAT number from another one and shipping there gets the exemption; local pickup counts as a sale in your country, as it does for WooCommerce; and a cart with only virtual or downloadable products has no shipping address, so the billing country decides, which is where the business that buys a digital service is based. In both cases a VAT number shipped to your own country never gets the exemption, and the VAT number always belongs to the billing country.', 'wc-apg-nifcifnie-field' ),
					__( 'If VIES does not answer', 'wc-apg-nifcifnie-field' )                => __( 'what happens when the VIES service of the customer\'s country is down or busy, which happens often with some countries. Charge VAT, the default, lets the order go through with VAT and tells the customer so. Apply the exemption and check the number later places the order without VAT, as long as the number has a valid format, and checks it again in VIES every hour for up to 7 days: the result is written in the order notes, and the Tax data check tab lists the orders still waiting, the ones VIES refused and the ones it never confirmed. If the number turns out not to be valid, or VIES never answers, the site administrator gets an email to sort out the VAT with the customer.', 'wc-apg-nifcifnie-field' ),
				),
			),

			'eori'       => array(
				'title' => __( 'EORI number', 'wc-apg-nifcifnie-field' ),
				'items' => array(
					__( 'The number customs uses to identify a business that imports or exports. Useful for shops that sell to companies outside the European Union.', 'wc-apg-nifcifnie-field' ),
					__( 'Allow EORI number?', 'wc-apg-nifcifnie-field' )              => __( 'switches the EORI number on. The four settings below only matter once it is ticked.', 'wc-apg-nifcifnie-field' ),
					__( 'Countries to validate EORI number', 'wc-apg-nifcifnie-field' ) => __( 'the countries whose customers are asked for an EORI number. Leave the list empty and no country is asked for it.', 'wc-apg-nifcifnie-field' ),
					__( 'EORI number field label', 'wc-apg-nifcifnie-field' )          => sprintf( /* translators: %s: default value of the setting. */ __( 'the label the whole field takes as soon as the EORI number is switched on, over the VIES one when both are on. By default: "%s"', 'wc-apg-nifcifnie-field' ), __( 'NIF/CIF/NIE/EORI number', 'wc-apg-nifcifnie-field' ) ),
					__( 'EORI number field placeholder', 'wc-apg-nifcifnie-field' )    => sprintf( /* translators: %s: default value of the setting. */ __( 'the hint inside that field. By default: "%s"', 'wc-apg-nifcifnie-field' ), _x( 'NIF/CIF/NIE/EORI number', 'placeholder', 'wc-apg-nifcifnie-field' ) ),
					__( 'EORI number error message', 'wc-apg-nifcifnie-field' )        => sprintf( /* translators: %s: default value of the setting. */ __( 'what the customer reads when the EORI number is not valid. By default: "%s"', 'wc-apg-nifcifnie-field' ), __( 'Please enter a valid EORI number.', 'wc-apg-nifcifnie-field' ) ),
				),
			),

			'tools'      => array(
				'title' => __( 'Tools', 'wc-apg-nifcifnie-field' ),
				'items' => array(
					__( 'A one-off repair for shops that come from an older version of the plugin.', 'wc-apg-nifcifnie-field' ),
					__( 'Fix duplicate NIF metadata', 'wc-apg-nifcifnie-field' ) => __( 'removes the duplicated billing_nif and shipping_nif rows that older versions of the plugin left behind on orders placed through Checkout Blocks. You only need it if your shop took orders that way before updating, it can be run as many times as you like, and on a shop with many orders it takes a while.', 'wc-apg-nifcifnie-field' ),
				),
			),
		);
	}
}
