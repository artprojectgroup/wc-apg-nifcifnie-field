/**
 * Validates customer identification numbers during classic checkout.
 */
jQuery(function ($) {
    /**
     * Escapes a value for any HTML context, attributes included: a helper built on
     * textContent/innerHTML leaves quotes untouched and is unsafe inside an attribute.
     */
    const escHtml = (valor) => {
        if (valor === null || typeof valor === 'undefined') {
            return '';
        }

        return String(valor)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    };

    const EU_VIES_COUNTRIES = ['AT','BE','BG','HR','CY','CZ','DE','DK','EE','ES','FI','FR','GR','HU','IE','IT','LT','LU','LV','MT','NL','PL','PT','RO','SE','SI','SK','XI'];
    const esUE = (c) => EU_VIES_COUNTRIES.includes((c || '').toUpperCase());
    const shouldBlockCheckout = () => {
        const value = apg_nif_ajax?.bloquear_envio;
        return value === true || value === 1 || value === '1' || value === 'true';
    };

    $('#billing_nif, #billing_country, #shipping_nif, #shipping_country').on('change', function () {
        validarTodo('billing');
        validarTodo('shipping');
    });

    $('#ship-to-different-address-checkbox').on('change', function () {
        if (!$(this).is(':checked')) {
            $('#shipping_country').val('');
        } else {
            const campoEnvio = $('#shipping_country');
            if (!campoEnvio.val()) {
                campoEnvio.val(apg_nif_ajax.pais_base).trigger('change');
            }
        }
        $('body').trigger('update_checkout');
    });

    function validarTodo(tipo) {
        const campoNIF = $(`#${tipo}_nif`);
        const campoPais = $(`#${tipo}_country`);
        const campoEnvio = $(`#shipping_country`);
        const wrapper = $(`#${tipo}_nif_field`);
        const infoID = `info_vies_${tipo}`;

        if (!campoNIF.length || !campoPais.length) return;

        // Limpia errores previos
        $(`#error_vies_${tipo}, #error_eori_${tipo}, #error_vat_${tipo}`).remove();
        $(`#${infoID}`).remove();

        let action = "apg_nif_valida_VAT";
        switch (apg_nif_ajax.validacion) {
            case "eori":
                action = "apg_nif_valida_EORI";
                break;
            case "vies":
                action = "apg_nif_valida_VIES";
                break;
        }

        // Se conservan + y *: forman parte de los números irlandeses antiguos y de los
        // neerlandeses asignados desde 2020.
        // Antes se pasan a latinas las cifras árabes, persas y de ancho completo, y las
        // letras de ancho completo, como hace el servidor: si no, se borrarían aquí.
        const nif = String(campoNIF.val() || '')
            .replace(/[\u0660-\u0669]/g, (c) => String(c.charCodeAt(0) - 0x0660))
            .replace(/[\u06F0-\u06F9]/g, (c) => String(c.charCodeAt(0) - 0x06F0))
            .replace(/[\uFF10-\uFF19\uFF21-\uFF3A\uFF41-\uFF5A]/g, (c) => String.fromCharCode(c.charCodeAt(0) - 0xFEE0))
            .toUpperCase().replace(/[^A-Z0-9+*-]/g, '');
        campoNIF.val(nif);
        // Si el campo está vacío, no validar ni mostrar errores. Dejamos que WooCommerce
        // se encargue de mostrar el mensaje de "campo obligatorio" si procede.
        if (!nif) {
            $(`#error_vies_${tipo}, #error_eori_${tipo}, #error_vat_${tipo}`).remove();
            $('body').trigger('update_checkout');
            return;
        }
        
        const datos = {
            action: action,
            billing_nif: nif,
            billing_country: campoPais.val(),
            // Sin «¿Enviar a una dirección diferente?» marcada, el país de envío oculto conserva
            // el de la tienda y anularía la exención: WooCommerce envía entonces a la dirección
            // de facturación.
            shipping_country: ($('#ship-to-different-address-checkbox').length && !$('#ship-to-different-address-checkbox').is(':checked')) ? campoPais.val() : campoEnvio.val(),
            nonce: apg_nif_ajax.nonce,
        };

        $.ajax({
            type: 'POST',
            url: apg_nif_ajax.url,
            data: datos,
            success: function (response) {
                if (window.debug) {
                    console.log(`WC - APG NIF/CIF/NIE Field (${tipo}):`);
                    console.log(response);
                }

                let texto = '';
                let errorID = '';

                if (response.success) {
                    const paisCliente = campoPais.val().toUpperCase();
                    const paisTienda = apg_nif_ajax.pais_base.toUpperCase();
                    const requiereVIES = esUE(paisCliente) && esUE(paisTienda) && paisCliente !== paisTienda;
                    const res = response.data || {};

                    if (action === "apg_nif_valida_VAT") {
                        if (!res.vat_valido) {
                            texto   = apg_nif_ajax.vat_error;
                            errorID = `error_vat_${tipo}`;
                        }
                    } else {
                        if (res.usar_eori && res.valido_eori === false && paisCliente !== paisTienda) {
                            texto   = apg_nif_ajax.eori_error;
                            errorID = `error_eori_${tipo}`;
                        } else if (!res.vat_valido) {
                            texto   = apg_nif_ajax.vat_error;
                            errorID = `error_vat_${tipo}`;
                        } else if (requiereVIES && res.valido_vies === 44) {
                            wrapper.append(
                                '<p id="' + escHtml(infoID) + '" class="checkout-inline-info-message" aria-live="polite" style="display:block;width:100%;margin:8px 0 0;clear:both;box-sizing:border-box;font-size:.875em;line-height:1.4;color:#666;">' +
                                    escHtml(res.provisional ? apg_nif_ajax.vies_info_provisional : apg_nif_ajax.vies_info) +
                                '</p>'
                            );
                        }
                    }

                    if (texto && errorID && !shouldBlockCheckout()) {
                        texto = '';
                        errorID = '';
                    }

                    if (texto && errorID) {
                        wrapper.removeClass('woocommerce-validated')
                               .addClass('woocommerce-invalid woocommerce-invalid-required-field');

                        if (!$('#' + errorID).length) {
                            wrapper.append(
                                '<p id="' + escHtml(errorID) + '" class="checkout-inline-error-message">' +
                                    escHtml(texto) +
                                '</p>'
                            );
                        }
                    }
                }

                if (response.success && (!texto || !errorID)) {
                    wrapper.removeClass('woocommerce-invalid woocommerce-invalid-required-field')
                           .addClass('woocommerce-validated');
                }

                $('body').trigger('update_checkout');
            }
        });
    }
    // Cuando WooCommerce muestra errores al enviar el pedido, vuelve a pintar el mensaje
    // debajo del campo NIF, ya que antes elimina todos los .checkout-inline-error-message.
    $(document.body).on('checkout_error', function () {
        const billingNif  = ($('#billing_nif').val() || '').trim();
        const shippingNif = ($('#shipping_nif').val() || '').trim();

        if (billingNif) {
            validarTodo('billing');
        }
        if (shippingNif) {
            validarTodo('shipping');
        }
    });
});
