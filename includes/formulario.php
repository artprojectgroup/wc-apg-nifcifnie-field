<?php
/**
 * Página de ajustes del plugin WC – APG NIF/CIF/NIE Field.
 *
 * Renderiza el formulario de opciones en el admin de WooCommerce
 * (etiquetas, placeholders, prioridad, obligatoriedad y validaciones
 * NIF/VIES/EORI), además de los scripts para mostrar/ocultar campos.
 *
 * @package WC_APG_NIFCIFNIE_Field
 */

// Igual no deberías poder abrirme.
defined( 'ABSPATH' ) || exit;

/**
 * Variables globales del plugin.
 *
 * @global array<string,string> $apg_nif           Metadatos estáticos del plugin (URLs, nombre, etc.).
 * @global array<string,mixed>  $apg_nif_settings  Opciones guardadas del plugin (puede estar vacío).
 */
global $apg_nif, $apg_nif_settings;

/**
 * Muestra notificaciones de la API de Settings.
 *
 * @see https://developer.wordpress.org/reference/functions/settings_errors/
 */
settings_errors();

/**
 * Control de tabulación para los campos del formulario.
 *
 * @var int $tab
 */
$tab = 1;
?>
<div class="wrap woocommerce">
    <h2>
        <?php esc_html_e( 'APG NIF/CIF/NIE field Options.', 'wc-apg-nifcifnie-field' ); ?>
    </h2>
    <h3><a href="<?php echo esc_url( apg_nif_enlace( 'plugin_url' ) ); ?>"
            title="Art Project Group"><?php echo esc_attr( $apg_nif['plugin'] ); ?></a></h3>
    <?php APG_Campo_NIF::pestanas( 'ajustes' ); ?>
    <p>
        <?php esc_html_e( 'Add to WooCommerce a NIF/CIF/NIE field, validate the field before submission and let the admin configure the billing and shipping forms.', 'wc-apg-nifcifnie-field' ); ?>
    </p>
    <?php include plugin_dir_path( __FILE__ ) . 'cuadro-informacion.php'; ?>
    <form method="post" action="options.php">
        <?php settings_fields( 'apg_nif_settings_group' ); ?>
        <?php // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage -- Static plugin image does not require attachment ID ?>
        <div class="cabecera"> <a href="<?php echo esc_url( apg_nif_enlace( 'plugin_url' ) ); ?>"
                title="<?php echo esc_attr( $apg_nif['plugin'] ); ?>" target="_blank"><img
                    src="<?php echo esc_url( plugins_url( 'assets/images/cabecera.jpg', DIRECCION_apg_nif ) ); ?>"
                    class="imagen" alt="<?php echo esc_attr( $apg_nif['plugin'] ); ?>" /></a> </div>
        <table class="form-table apg-table">
            <tr valign="top" class="campo">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[etiqueta]">
                        <?php esc_html_e( 'Field label', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Type your own field label.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[etiqueta]" name="apg_nif_settings[etiqueta]" type="text"
                        value="<?php echo ( isset( $apg_nif_settings['etiqueta'] ) && ! empty( $apg_nif_settings['etiqueta'] ) ? esc_attr( $apg_nif_settings['etiqueta'] ) : 'NIF/CIF/NIE' ); ?>"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>" placeholder="NIF/CIF/NIE" /></td>
            </tr>
            <tr valign="top" class="campo">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[placeholder]">
                        <?php esc_html_e( 'Field placeholder', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Type your own field placeholder.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[placeholder]" name="apg_nif_settings[placeholder]"
                        type="text"
                        value="<?php echo ( isset( $apg_nif_settings['placeholder'] ) && ! empty( $apg_nif_settings['placeholder'] ) ? esc_attr( $apg_nif_settings['placeholder'] ) : esc_attr__( 'NIF/CIF/NIE number', 'wc-apg-nifcifnie-field' ) ); ?>"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>"
                        placeholder="<?php esc_attr_e( 'NIF/CIF/NIE number', 'wc-apg-nifcifnie-field' ); ?>" /></td>
            </tr>
            <tr valign="top">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[error]">
                        <?php esc_html_e( 'Error message', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Type your own error message.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[error]" name="apg_nif_settings[error]" type="text"
                        value="<?php echo ( isset( $apg_nif_settings['error'] ) && ! empty( $apg_nif_settings['error'] ) ? esc_attr( $apg_nif_settings['error'] ) : esc_attr__( 'Please enter a valid NIF/CIF/NIE.', 'wc-apg-nifcifnie-field' ) ); ?>"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>"
                        placeholder="<?php esc_attr_e( 'Please enter a valid NIF/CIF/NIE.', 'wc-apg-nifcifnie-field' ); ?>" />
                </td>
            </tr>
            <tr valign="top">
                <th scope="row" class="titledesc"> <label for="apg_nif_settings[prioridad]">
                        <?php esc_html_e( 'Field priority', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Enter the field priority.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[prioridad]" name="apg_nif_settings[prioridad]"
                        type="number"
                        value="<?php echo ( isset( $apg_nif_settings['prioridad'] ) && ! empty( $apg_nif_settings['prioridad'] ) ? esc_attr( $apg_nif_settings['prioridad'] ) : 31 ); ?>"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>" placeholder="31" />
                    <p class="description"><?php
						esc_html_e( 'Your current values are:', 'wc-apg-nifcifnie-field' );
						echo '<ol>';
							$campos = WC()->countries->get_address_fields( WC()->countries->get_base_country(), 'billing_' );
							foreach ( $campos as $campo ) {
								// Omite entradas técnicas/sin información útil para el admin.
								if ( empty( $campo['label'] ) ) {
									continue;
								}
								$etiqueta  = $campo['label'];
								$prioridad = isset( $campo['priority'] ) ? $campo['priority'] : esc_html__( 'No priority', 'wc-apg-nifcifnie-field' );
								echo '<li>' . esc_html( $etiqueta ) . ': ' . esc_html( $prioridad ) . '.</li>';
							}
						echo '</ol>';
                        ?></p>
                </td>
            </tr>
            <tr valign="top">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[requerido]">
                        <?php esc_html_e( 'Require billing field?', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Check if you need to require the field.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[requerido]" name="apg_nif_settings[requerido]"
                        type="checkbox" value="1"
                        <?php checked( isset( $apg_nif_settings['requerido'] ) ? $apg_nif_settings['requerido'] : '', 1 ); ?>
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>" /></td>
            </tr>
            <tr valign="top">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[importe_requerido]">
                        <?php esc_html_e( 'Require billing field from this amount', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Type the order amount from which the billing field becomes required, even if it is not marked as required above. Leave it empty to disable it. It never affects the shipping form.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[importe_requerido]"
                        name="apg_nif_settings[importe_requerido]" type="number" min="0" step="0.01"
                        value="<?php echo ( isset( $apg_nif_settings['importe_requerido'] ) ? esc_attr( $apg_nif_settings['importe_requerido'] ) : '' ); ?>"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>" placeholder="0" />
                    <p class="description"><?php
						printf(
							/* translators: %s: shop currency symbol */
							esc_html__( 'Order total, taxes included, in %s. The billing field will be required for orders equal to or greater than this amount.', 'wc-apg-nifcifnie-field' ),
							esc_html( html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) )
						);
					?></p>
                </td>
            </tr>
            <tr valign="top">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[requerido_envio]">
                        <?php esc_html_e( 'Require shipping field?', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Check if you need to require the field.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[requerido_envio]"
                        name="apg_nif_settings[requerido_envio]" type="checkbox" value="1"
                        <?php checked( isset( $apg_nif_settings['requerido_envio'] ) ? $apg_nif_settings['requerido_envio'] : '', 1 ); ?>
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>" /></td>
            </tr>
            <tr valign="top">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[mostrar_envio]">
                        <?php esc_html_e( 'Show shipping field?', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Check if you want to show the field in the shipping form.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[mostrar_envio]" name="apg_nif_settings[mostrar_envio]"
                        type="checkbox" value="1"
                        <?php checked( isset( $apg_nif_settings['mostrar_envio'] ) ? $apg_nif_settings['mostrar_envio'] : '1', 1 ); ?>
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>" /></td>
            </tr>
            <tr valign="top" id="requerido">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[validacion]">
                        <?php esc_html_e( 'Validate field?', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Check if you want to validate the field before submission.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[validacion]" name="apg_nif_settings[validacion]"
                        type="checkbox" value="1"
                        <?php checked( isset( $apg_nif_settings['validacion'] ) ? $apg_nif_settings['validacion'] : '', 1 ); ?>
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>" /></td>
            </tr>
			<?php
			// Países con registro oficial consultable, con el nombre que les da WooCommerce.
			$apg_nif_paises_registro = array();
			foreach ( array_keys( APG_NIF_Registros::registros() ) as $apg_nif_codigo ) {
				$apg_nif_paises_registro[] = isset( WC()->countries->countries[ $apg_nif_codigo ] ) ? WC()->countries->countries[ $apg_nif_codigo ] : $apg_nif_codigo;
			}
			sort( $apg_nif_paises_registro );
			?>
            <tr valign="top">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[validacion_registro]">
                        <?php esc_html_e( 'Check in official registers?', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Besides the format, asks the official business register of the customer\'s country whether the number exists. Only for countries with a free public register, and only for business numbers: a private customer\'s number is never looked up. It only stops the order with "Validate field?" ticked.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[validacion_registro]" name="apg_nif_settings[validacion_registro]"
                        type="checkbox" value="1"
                        <?php checked( isset( $apg_nif_settings['validacion_registro'] ) ? $apg_nif_settings['validacion_registro'] : '', 1 ); ?>
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>" />
                    <p class="description"><?php
						/* translators: %s: list of countries. */
						echo esc_html( sprintf( __( 'Countries checked: %s. If the register does not answer, the number is accepted as long as its format is valid.', 'wc-apg-nifcifnie-field' ), implode( ', ', $apg_nif_paises_registro ) ) );
					?></p></td>
            </tr>
            <?php if ( class_exists( 'SoapClient' ) ) : ?>
            <tr valign="top" id="vies">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[validacion_vies]">
                        <?php esc_html_e( 'Allow VIES VAT number?', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Check if you want to allow and validate the VIES VAT number.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input class="muestra_vies" id="apg_nif_settings[validacion_vies]"
                        name="apg_nif_settings[validacion_vies]" type="checkbox" value="1"
                        <?php checked( isset( $apg_nif_settings['validacion_vies'] ) ? $apg_nif_settings['validacion_vies'] : '', 1 ); ?>
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>" /></td>
            </tr>
            <tr valign="top" class="vies campo_vies">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[etiqueta_vies]">
                        <?php esc_html_e( 'VIES VAT number field label', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Type your own VIES VAT number field label.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[etiqueta_vies]" name="apg_nif_settings[etiqueta_vies]"
                        type="text"
                        value="<?php echo ( isset( $apg_nif_settings['etiqueta_vies'] ) && ! empty( $apg_nif_settings['etiqueta_vies'] ) ? esc_attr( $apg_nif_settings['etiqueta_vies'] ) : 'NIF/CIF/NIE/VAT number' ); ?>"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>"
                        placeholder="<?php esc_attr_e( 'NIF/CIF/NIE/VAT number', 'wc-apg-nifcifnie-field' ); ?>" /></td>
            </tr>
            <tr valign="top" class="vies campo_vies">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[placeholder_vies]">
                        <?php esc_html_e( 'VIES VAT number field placeholder', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Type your own VIES VAT number field placeholder.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[placeholder_vies]"
                        name="apg_nif_settings[placeholder_vies]" type="text"
                        value="<?php echo ( isset( $apg_nif_settings['placeholder_vies'] ) && ! empty( $apg_nif_settings['placeholder_vies'] ) ? esc_attr( $apg_nif_settings['placeholder_vies'] ) : esc_attr__( 'NIF/CIF/NIE/VAT number', 'wc-apg-nifcifnie-field' ) ); ?>"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>"
                        placeholder="<?php esc_attr_e( 'NIF/CIF/NIE/VAT number', 'wc-apg-nifcifnie-field' ); ?>" /></td>
            </tr>
            <tr valign="top" class="vies">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[error_vies]">
                        <?php esc_html_e( 'VIES VAT number error message', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Type your own VIES VAT number error message.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[error_vies]" name="apg_nif_settings[error_vies]"
                        type="text"
                        value="<?php echo ( isset( $apg_nif_settings['error_vies'] ) && ! empty( $apg_nif_settings['error_vies'] ) ? esc_attr( $apg_nif_settings['error_vies'] ) : esc_attr__( 'Please enter a valid VIES VAT number.', 'wc-apg-nifcifnie-field' ) ); ?>"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>"
                        placeholder="<?php esc_attr_e( 'Please enter a valid VIES VAT number.', 'wc-apg-nifcifnie-field' ); ?>" />
                </td>
            </tr>
            <tr valign="top" class="vies">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[error_vies_max]">
                        <?php esc_html_e( 'VIES VAT number request error message', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Type your own VIES VAT number request error message.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[error_vies_max]" name="apg_nif_settings[error_vies_max]"
                        type="text"
                        value="<?php echo ( isset( $apg_nif_settings['error_vies_max'] ) && ! empty( $apg_nif_settings['error_vies_max'] ) ? esc_attr( $apg_nif_settings['error_vies_max'] ) : esc_attr__( 'Error: maximum number of concurrent requests exceeded.', 'wc-apg-nifcifnie-field' ) ); ?>"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>"
                        placeholder="<?php esc_attr_e( 'Please enter a valid VIES VAT number.', 'wc-apg-nifcifnie-field' ); ?>" />
                </td>
            </tr>
            <?php
			// Cómo calcula WooCommerce los impuestos, para que se vea al elegir.
			$apg_nif_calculo_wc = array(
				'shipping' => __( 'Customer shipping address', 'wc-apg-nifcifnie-field' ),
				'billing'  => __( 'Customer billing address', 'wc-apg-nifcifnie-field' ),
				'base'     => __( 'Shop base address', 'wc-apg-nifcifnie-field' ),
			);
			$apg_nif_calculo_actual = get_option( 'woocommerce_tax_based_on', 'shipping' );
			$apg_nif_exencion_pais  = isset( $apg_nif_settings['exencion_pais'] ) ? $apg_nif_settings['exencion_pais'] : 'facturacion';
			?>
            <tr valign="top" class="vies">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[exencion_pais]">
                        <?php esc_html_e( 'Country that decides the VAT exemption', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Which address tells whether the sale goes to another country of the European Union. Keep the billing address unless your advisor tells you otherwise: it is how the plugin has always worked.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp">
                    <select id="apg_nif_settings[exencion_pais]" name="apg_nif_settings[exencion_pais]" class="wc-enhanced-select"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>">
                        <option value="facturacion" <?php selected( $apg_nif_exencion_pais, 'facturacion' ); ?>><?php esc_html_e( 'Billing address (default)', 'wc-apg-nifcifnie-field' ); ?></option>
                        <option value="woocommerce" <?php selected( $apg_nif_exencion_pais, 'woocommerce' ); ?>><?php esc_html_e( 'The address WooCommerce uses to calculate taxes', 'wc-apg-nifcifnie-field' ); ?></option>
                    </select>
                    <p class="description"><?php
						printf(
							/* translators: 1: current value of WooCommerce "Calculate tax based on" setting, 2: opening link tag, 3: closing link tag */
							esc_html__( 'WooCommerce now calculates taxes based on: %1$s (%2$schange it in the tax settings%3$s). In both cases, a VAT number shipped to your own country never gets the exemption.', 'wc-apg-nifcifnie-field' ),
							'<strong>' . esc_html( isset( $apg_nif_calculo_wc[ $apg_nif_calculo_actual ] ) ? $apg_nif_calculo_wc[ $apg_nif_calculo_actual ] : $apg_nif_calculo_actual ) . '</strong>',
							'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=tax' ) ) . '">',
							'</a>'
						);
					?></p>
                </td>
            </tr>
			<?php $apg_nif_vies_provisional = isset( $apg_nif_settings['vies_provisional'] ) ? $apg_nif_settings['vies_provisional'] : '0'; ?>
            <tr valign="top" class="vies">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[vies_provisional]">
                        <?php esc_html_e( 'If VIES does not answer', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'What to do when the VIES service of the customer\'s country is down or busy at the moment of the purchase.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp">
                    <select id="apg_nif_settings[vies_provisional]" name="apg_nif_settings[vies_provisional]" class="wc-enhanced-select"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>">
                        <option value="0" <?php selected( $apg_nif_vies_provisional, '0' ); ?>><?php esc_html_e( 'Charge VAT (default)', 'wc-apg-nifcifnie-field' ); ?></option>
                        <option value="1" <?php selected( $apg_nif_vies_provisional, '1' ); ?>><?php esc_html_e( 'Apply the exemption and check the number later', 'wc-apg-nifcifnie-field' ); ?></option>
                    </select>
                    <p class="description"><?php esc_html_e( 'With the second option, the order is placed without VAT and the number is checked again every hour for up to 7 days. Each check is written in the order notes, and you get an email if the number turns out not to be valid or VIES never answers. You take the risk of having to charge that VAT afterwards.', 'wc-apg-nifcifnie-field' ); ?></p>
                </td>
            </tr>
            <tr valign="top" id="eori">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[validacion_eori]">
                        <?php esc_html_e( 'Allow EORI number?', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Check if you want to allow and validate the EORI number.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input class="muestra_eori" id="apg_nif_settings[validacion_eori]"
                        name="apg_nif_settings[validacion_eori]" type="checkbox" value="1"
                        <?php checked( isset( $apg_nif_settings['validacion_eori'] ) ? $apg_nif_settings['validacion_eori'] : '', 1 ); ?>
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>" /></td>
            </tr>
            <?php
			if ( ! function_exists( 'apg_nif_amplia_paises' ) ) {
				/**
				 * Amplía el listado de países de la UE aceptados por WooCommerce.
				 *
				 * Añade Reino Unido (GB), Noruega (NO), Suiza (CH) y Tailandia (TH)
				 * al array que devuelve el filtro `woocommerce_european_union_countries`.
				 *
				 * @param array<int,string> $countries Códigos de país de la UE.
				 * @param string            $type      Contexto del filtro (no usado).
				 * @return array<int,string> Lista extendida de códigos de país.
				 */
				function apg_nif_amplia_paises( $countries, $type ) {
					array_push( $countries, 'GB', 'NO', 'CH', 'TH' );

					return $countries;
				}
			}
			add_filter( 'woocommerce_european_union_countries', 'apg_nif_amplia_paises', 10, 2 );

			// Variables para el multiselect de países (EORI).
			/** @var array<int,string> $seleccion Países previamente seleccionados. */
			$seleccion = isset( $apg_nif_settings['eori_paises'] ) ? (array) $apg_nif_settings['eori_paises'] : array();

			/** @var \WC_Countries $countries Objeto de países. */
			$countries = new WC_Countries();

			/** @var array<int,string> $europa Códigos de países de la UE. */
			$europa = $countries->get_european_union_countries();

			/** @var array<string,string> $countries Listado completo de países (código => nombre). */
			$countries = WC()->countries->countries;

			asort( $countries );
			?>
            <tr valign="top" class="eori">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[eori_paises]">
                        <?php esc_html_e( 'Countries to validate EORI number', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Select the list of countries where the EORI number must be validated.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp">
                    <select multiple="multiple" name="apg_nif_settings[eori_paises][]" style="width:350px"
                        data-placeholder="<?php esc_attr_e( 'Choose countries / regions&hellip;', 'wc-apg-nifcifnie-field' ); ?>"
                        aria-label="<?php esc_attr_e( 'Country / Region', 'wc-apg-nifcifnie-field' ); ?>"
                        class="wc-enhanced-select">
                        <?php
						if ( ! empty( $countries ) ) {
							foreach ( $countries as $key => $val ) {
								if ( in_array( $key, $europa, true ) ) {
									echo '<option value="' . esc_attr( $key ) . '" ' . esc_attr( wc_selected( $key, $seleccion ) ) . '>' . esc_html( $val ) . '</option>';
								}
							}
						}
						?>
                    </select>
                </td>
            </tr>
            <tr valign="top" class="eori">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[etiqueta_eori]">
                        <?php esc_html_e( 'EORI number field label', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Type your own EORI number field label.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[etiqueta_eori]" name="apg_nif_settings[etiqueta_eori]"
                        type="text"
                        value="<?php echo ( isset( $apg_nif_settings['etiqueta_eori'] ) && ! empty( $apg_nif_settings['etiqueta_eori'] ) ? esc_attr( $apg_nif_settings['etiqueta_eori'] ) : 'NIF/CIF/NIE/EORI number' ); ?>"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>"
                        placeholder="<?php esc_attr_e( 'NIF/CIF/NIE/EORI number', 'wc-apg-nifcifnie-field' ); ?>" />
                </td>
            </tr>
            <tr valign="top" class="eori">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[placeholder_eori]">
                        <?php esc_html_e( 'EORI number field placeholder', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Type your own EORI number field placeholder.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[placeholder_eori]"
                        name="apg_nif_settings[placeholder_eori]" type="text"
                        value="<?php echo ( isset( $apg_nif_settings['placeholder_eori'] ) && ! empty( $apg_nif_settings['placeholder_eori'] ) ? esc_attr( $apg_nif_settings['placeholder_eori'] ) : esc_attr__( 'NIF/CIF/NIE/EORI number', 'wc-apg-nifcifnie-field' ) ); ?>"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>"
                        placeholder="<?php esc_attr_e( 'NIF/CIF/NIE/EORI number', 'wc-apg-nifcifnie-field' ); ?>" />
                </td>
            </tr>
            <tr valign="top" class="eori">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_settings[error_eori]">
                        <?php esc_html_e( 'EORI number error message', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Type your own EORI number error message.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp"><input id="apg_nif_settings[error_eori]" name="apg_nif_settings[error_eori]"
                        type="text"
                        value="<?php echo ( isset( $apg_nif_settings['error_eori'] ) && ! empty( $apg_nif_settings['error_eori'] ) ? esc_attr( $apg_nif_settings['error_eori'] ) : esc_attr__( 'Please enter a valid EORI number.', 'wc-apg-nifcifnie-field' ) ); ?>"
                        tabindex="<?php echo esc_html( $tab ); $tab++; ?>"
                        placeholder="<?php esc_attr_e( 'Please enter a valid EORI number.', 'wc-apg-nifcifnie-field' ); ?>" />
                </td>
            </tr>
            <?php endif; ?>
        </table>
        <?php submit_button(); ?>
    </form>
    <?php
	$resultado_limpieza = get_transient( 'apg_nif_limpieza_resultado_' . get_current_user_id() );
	if ( false !== $resultado_limpieza ) {
		delete_transient( 'apg_nif_limpieza_resultado_' . get_current_user_id() );
		?>
    <div class="notice notice-success is-dismissible">
        <p><?php
				printf(
					/* translators: 1: number of orders fixed, 2: number of meta entries normalized */
					esc_html__( 'Cleanup completed. Orders fixed: %1$d (%2$d NIF meta entries normalized).', 'wc-apg-nifcifnie-field' ),
					(int) $resultado_limpieza['pedidos'],
					isset( $resultado_limpieza['filas'] ) ? (int) $resultado_limpieza['filas'] : 0
				);
			?></p>
    </div>
    <?php
	}
	?>
    <?php if ( function_exists( 'apg_nif_hay_meta_duplicados' ) && apg_nif_hay_meta_duplicados() ) : ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="apg_nif_limpieza_duplicados" />
        <?php wp_nonce_field( 'apg_nif_limpieza_duplicados' ); ?>
        <table class="form-table apg-table">
            <tr valign="top">
                <th scope="row" class="titledesc">
                    <label for="apg_nif_limpieza">
                        <?php esc_html_e( 'Fix duplicate NIF metadata', 'wc-apg-nifcifnie-field' ); ?>
                        <span class="woocommerce-help-tip"
                            data-tip="<?php esc_attr_e( 'Removes duplicate billing_nif / shipping_nif rows that may have been created when using Checkout Blocks with an older version of this plugin.', 'wc-apg-nifcifnie-field' ); ?>"></span>
                    </label>
                </th>
                <td class="forminp">
                    <?php submit_button( esc_attr__( 'Run cleanup', 'wc-apg-nifcifnie-field' ), 'secondary', 'apg_nif_limpieza', false ); ?>
                    <p class="description">
                        <?php esc_html_e( 'Only needed for shops that placed orders via Checkout Blocks before updating the plugin. May take a while on large stores.', 'wc-apg-nifcifnie-field' ); ?>
                    </p>
                </td>
            </tr>
        </table>
    </form>
    <?php endif; ?>
</div>
<style>
/* Oculta los campos */
.vies,
.eori {
    display: none;
}
</style>
<script>
jQuery(document).ready(function($) {
    // Muestra u oculta los campos VIES/EORI según los checkboxes.
    (function($) {
        $.fn.comprueba_campos = function() {
            // Muestra u oculta los campos nativos.
            if ($(".muestra_vies").is(":checked") || $(".muestra_eori").is(":checked")) {
                $(".campo").hide();
            } else {
                $(".campo").show();
            }

            // Muestra u oculta los campos VIES.
            if ($(".muestra_eori").is(":checked")) {
                $(".campo_vies").hide();
            } else if ($(".muestra_vies").is(":checked")) {
                $(".campo_vies").show();
            }
        };
    })(jQuery);

    /* VIES */
    if ($(".muestra_vies").is(":checked")) { // Muestra los campos.
        $('.vies').toggle().comprueba_campos();
    }
    $(".muestra_vies").change(function() { // Cambia la visualización según valor.
        $('.vies').toggle().comprueba_campos();
    });
    /* EORI */
    if ($(".muestra_eori").is(":checked")) { // Muestra los campos.
        $('.eori').toggle().comprueba_campos();
    }
    $(".muestra_eori").change(function() { // Cambia la visualización según valor.
        $('.eori').toggle().comprueba_campos();
    });
});
</script>