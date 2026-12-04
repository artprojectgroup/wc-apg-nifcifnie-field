/**
 * Validates customer identification numbers in WooCommerce checkout blocks.
 */
jQuery(document).ready(function ($) {
    const SELECTOR_NIF = "#billing-apg-nif, #shipping-apg-nif";
    /**
     * Escapes a value for any HTML context, attributes included: a helper built on
     * textContent/innerHTML leaves quotes untouched and is unsafe inside an attribute.
     */
    const escHtml = (valor) => {
        if (valor === null || typeof valor === "undefined") {
            return "";
        }

        return String(valor)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    };
    const getBlocksCheckout = () => (window.wc && window.wc.blocksCheckout ? window.wc.blocksCheckout : null);
    const getValidationApi = () => getBlocksCheckout()?.validation;
    const getExtensionCartUpdate = () => getBlocksCheckout()?.extensionCartUpdate;
    const shouldBlockCheckout = () => toBool(apg_nif_ajax?.bloquear_envio, false);
    const toBool = (value, fallback = false) => {
        if (value === undefined || value === null) return fallback;
        if (typeof value === "boolean") return value;
        if (typeof value === "number") return value !== 0;
        if (typeof value === "string") {
            const v = value.trim().toLowerCase();
            if (v === "" && fallback !== undefined) return fallback;
            return v === "1" || v === "true" || v === "yes" || v === "on";
        }
        return !!value;
    };

    function syncShippingVisibility() {
        const mostrarEnvio = toBool(apg_nif_ajax?.mostrar_envio, true);
        const $shippingWrap = $("#shipping .wc-block-components-address-form__apg-nif");
        const $shippingInput = $shippingWrap.find("input");

        if (!mostrarEnvio) {
            $shippingWrap.hide();
            $shippingInput.removeAttr("required").attr("aria-required", "false");
            getValidationApi()?.removeError?.("shipping-apg-nif");
            $("#error_nif_shipping, #validate-error-shipping_apg\\/nif").remove();
        } else {
            $shippingWrap.show();
        }
    }

    // La etiqueta y el estado obligatorio del campo los mantiene campo-obligatorio-nif.js,
    // que consulta al servidor y cubre también la obligatoriedad por importe del pedido.

    // Helper: establece el valor usando el setter nativo (React-friendly)
    function setNativeValue(el, value) {
        const proto = Object.getPrototypeOf(el);
        const desc = Object.getOwnPropertyDescriptor(proto, 'value');
        if (desc && desc.set) {
            desc.set.call(el, value);
        } else {
            el.value = value;
        }
    }
    const sanitizeNif = (valor = "") => (
        (valor || "")
            // cifras árabes y persas a latinas, como hace el servidor (NFKD no las convierte)
            .replace(/[\u0660-\u0669]/g, (c) => String(c.charCodeAt(0) - 0x0660))
            .replace(/[\u06F0-\u06F9]/g, (c) => String(c.charCodeAt(0) - 0x06F0))
            .normalize("NFKD")
            // quita zero-width, NBSP y similares
            .replace(/[\u200B-\u200D\uFEFF\u00A0]/g, "")
            // normaliza guiones raros a guion ASCII
            .replace(/[\u2010-\u2015\u2212\u2043\u00AD\u2011]/g, "-")
            // deja solo A-Z, 0-9, guion ASCII y los signos + y *, que forman parte de los
            // números irlandeses antiguos y de los neerlandeses asignados desde 2020
            .replace(/[^a-zA-Z0-9+*-]/g, "")
            .toUpperCase()
    );

    const EU_VIES_COUNTRIES = ['AT','BE','BG','HR','CY','CZ','DE','DK','EE','ES','FI','FR','GR','HU','IE','IT','LT','LU','LV','MT','NL','PL','PT','RO','SE','SI','SK','XI']; // 'XI' = Irlanda del Norte
    const esUE = (c) => EU_VIES_COUNTRIES.includes((c || '').toUpperCase());
    const rememberedValues = { billing: "", shipping: "" };
    const restoringValue = { billing: false, shipping: false };

    function getFormFromFieldId(id = "") {
        return id.indexOf("shipping-") === 0 ? "shipping" : "billing";
    }

    function rememberValue(formulario, value) {
        rememberedValues[formulario] = sanitizeNif(value || "");
    }

    function restoreRememberedValue(formulario) {
        const remembered = rememberedValues[formulario] || "";
        const field = document.getElementById(formulario + "-apg-nif");

        if (!remembered || !field || restoringValue[formulario]) {
            return;
        }

        if (sanitizeNif(field.value || "") === remembered) {
            return;
        }

        restoringValue[formulario] = true;
        setNativeValue(field, remembered);
        try {
            field.dispatchEvent(new Event('input', { bubbles: true }));
            field.dispatchEvent(new Event('change', { bubbles: true }));
        } catch (e) {}
        requestAnimationFrame(() => {
            restoringValue[formulario] = false;
        });
    }

    // Normaliza los valores iniciales sin disparar validación
    $(SELECTOR_NIF).each(function () {
        const limpio = sanitizeNif($(this).val());
        rememberValue(getFormFromFieldId(this.id), limpio);
        // Solo toca el valor y notifica a React si realmente ha cambiado
        if (limpio !== ($(this).val() || "")) {
            setNativeValue(this, limpio);
            try {
                this.dispatchEvent(new Event('input', { bubbles: true }));
                this.dispatchEvent(new Event('change', { bubbles: true }));
            } catch (e) {}
        }
    });
    syncShippingVisibility();

    // Forzar sólo letras y números (mayúsculas) en escritura
    $(document).on("input", SELECTOR_NIF, function () {
        const formulario = getFormFromFieldId(this.id);
        if (restoringValue[formulario]) {
            return;
        }
        const original = $(this).val() || "";
        const limpio = sanitizeNif(original);
        rememberValue(formulario, limpio);
        if (limpio !== original) {
            setNativeValue(this, limpio);
            // Avisar a React/WC Blocks de que el valor cambió por saneado
            try {
                this.dispatchEvent(new Event('input', { bubbles: true }));
                this.dispatchEvent(new Event('change', { bubbles: true }));
            } catch (e) {}
            $(this).trigger("input");
            $(this).trigger("change");
        }
    });

    // Forzar sólo letras y números (mayúsculas) al pegar (manejo manual del portapapeles)
    $(document).on("paste", SELECTOR_NIF, function (e) {
        const ev = e.originalEvent || e;
        const campo = this;
        const clip = ev.clipboardData || window.clipboardData;
        const pasted = clip ? (clip.getData('text') || '') : '';
        e.preventDefault();

        const valActual = $(campo).val() || '';
        const start = typeof campo.selectionStart === 'number' ? campo.selectionStart : valActual.length;
        const end   = typeof campo.selectionEnd === 'number'   ? campo.selectionEnd   : start;

        const antes = valActual.slice(0, start);
        const despues = valActual.slice(end);
        const nuevoValor = sanitizeNif(antes + pasted + despues);
        rememberValue(getFormFromFieldId(campo.id), nuevoValor);
        setNativeValue(campo, nuevoValor);

        // Avisar a React/WC Blocks y demás listeners
        try {
            campo.dispatchEvent(new Event('input', { bubbles: true }));
            campo.dispatchEvent(new Event('change', { bubbles: true }));
        } catch (err) {}
        $(campo).trigger('input');
        $(campo).trigger('change');

        // Reposiciona el caret al final del segmento pegado ya saneado
        requestAnimationFrame(() => {
            try {
                const pos = sanitizeNif(antes + pasted).length; // longitud tras saneado
                campo.setSelectionRange(pos, pos);
            } catch (_) {}
        });
    });

    // Sanea también en blur (por si algún re-render externo intenta restaurar el valor previo)
    $(document).on('blur', SELECTOR_NIF, function(){
        const original = $(this).val() || '';
        const limpio = sanitizeNif(original);
        rememberValue(getFormFromFieldId(this.id), limpio);
        if (limpio !== original) {
            setNativeValue(this, limpio);
            try {
                this.dispatchEvent(new Event('input', { bubbles: true }));
                this.dispatchEvent(new Event('change', { bubbles: true }));
            } catch (e) {}
            $(this).trigger('input');
            $(this).trigger('change');
        }
    });

    // Envía al servidor la dirección que el Bloque todavía tiene pendiente de enviar.
    function enviaDireccionPendiente() {
        try {
            const datos = window.wp?.data;
            const cliente = datos?.select("wc/store/cart")?.getCustomerData?.();
            const actualiza = datos?.dispatch("wc/store/cart")?.updateCustomerData;
            if (!cliente || typeof actualiza !== "function") {
                return Promise.resolve();
            }
            return Promise.resolve(actualiza({
                billing_address: cliente.billingAddress,
                shipping_address: cliente.shippingAddress,
            }, true)).catch(() => {});
        } catch (e) {
            return Promise.resolve();
        }
    }

    // Pide al servidor que recalcule la exención de IVA. Nunca se le indica el resultado:
    // el servidor revalida el NIF/VAT por su cuenta y decide si aplica la exención.
    function actualizaExencionIva(datos) {
        const cuerpo = new URLSearchParams({
            nonce: apg_nif_ajax?.nonce || "",
            billing_nif: datos?.nif || "",
            billing_country: datos?.country || "",
            shipping_country: datos?.shipCountry || "",
        });

        return fetch('/?wc-ajax=apg_nif_quita_iva_bloques', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: cuerpo.toString(),
        }).then(r => r.json());
    }

    // Estado de validación para evitar bucles/reentradas
    const estado = {
        billing: { inFlight: false, last: null },
        shipping: { inFlight: false, last: null },
    };

    // Compara si los datos a validar son iguales a los últimos validados
    function iguales(a, b) {
        if (!a || !b) return false;
        return a.nif === b.nif && a.country === b.country && a.shipCountry === b.shipCountry && a.action === b.action;
    }

    // Debounce + helpers
    const timers = { billing: null, shipping: null };
    function getPayload(formulario) {
        const campoNIF = $("#" + formulario + "-apg-nif");
        const campoPais = $("#" + formulario + "-country");
        const campoEnvio = $("#shipping-country");
        let action = "apg_nif_valida_VAT";
        switch (apg_nif_ajax.validacion) {
            case "eori": action = "apg_nif_valida_EORI"; break;
            case "vies": action = "apg_nif_valida_VIES"; break;
        }
        return {
            nif: (campoNIF.val() || "").trim(),
            country: (campoPais.val() || "").trim(),
            shipCountry: (campoEnvio.val() || "").trim(),
            action
        };
    }
    function scheduleValidate(formulario) {
        if (timers[formulario]) clearTimeout(timers[formulario]);
        timers[formulario] = setTimeout(function(){ validarNIFyMostrarErrores(formulario); }, 200);
    }
    // Mutea el observer de billing mientras tocamos el DOM del wrapper
    let muteBillingObserver = 0;

    function validarNIFyMostrarErrores(formulario) {
        syncShippingVisibility();
        if (formulario === "shipping" && !toBool(apg_nif_ajax?.mostrar_envio, true)) {
            return;
        }
        const campoNIF = $("#" + formulario + "-apg-nif");
        const campoPais = $("#" + formulario + "-country");
        if (!campoNIF.length || !campoPais.length) return;
        const wrapper = $("#" + formulario + " .wc-block-components-address-form__apg-nif");
        const input   = wrapper.find('input');
        const wrapperRow = wrapper.closest(".wc-block-components-text-input").length
            ? wrapper.closest(".wc-block-components-text-input")
            : wrapper;
        const errorDivId = `error_nif_${formulario}`;
        const errorDivSelector = "#" + errorDivId.replace(/(:|\.|\[|\]|,|=|@|\/)/g, "\\$1");
        const errorPId   = `validate-error-${formulario}_apg/nif`;
        const errorPSelector = "#" + errorPId.replace(/(:|\.|\[|\]|,|=|@|\/)/g, "\\$1");
        const infoDivId = `info_nif_${formulario}`;
        const infoDivSelector = "#" + infoDivId.replace(/(:|\.|\[|\]|,|=|@|\/)/g, "\\$1");

        const payload = getPayload(formulario);
        rememberValue(formulario, payload.nif);

        // Si el campo está vacío, no validar ni mostrar errores (aunque sea requerido,
        // dejamos que sea WooCommerce Blocks quien gestione el "campo obligatorio")
        if (!payload.nif) {
            rememberValue(formulario, "");
            // Quitar error visual y de la API de validación
            if (formulario === 'billing') muteBillingObserver++;
            try {
                $(errorDivSelector).remove();
                $(errorPSelector).remove();
                $(infoDivSelector).remove();
                input.attr("aria-invalid", "false").removeAttr("aria-errormessage");
                wrapper.closest(".wc-block-components-text-input").removeClass("has-error");
                getValidationApi()?.removeError?.(formulario + "-apg-nif");
            } finally {
                if (formulario === 'billing') muteBillingObserver--;
            }

            // Asegurar que no quede exención de IVA aplicada si el usuario borró el número
            actualizaExencionIva()
            .then(() => {
                if (window.wp?.data) {
                    window.wp.data.dispatch("wc/store/cart").invalidateResolution("getCartTotals");
                    window.wp.data.dispatch("wc/store/cart").invalidateResolution("getShippingRates");
                }
            })
            .catch(() => {})
            .finally(() => {
                estado[formulario].inFlight = false;
                $(".wp-block-woocommerce-checkout-totals-block").unblock();
            });
            return; // No continuamos con la petición AJAX
        }

        // Evitar reentrada y duplicados (misma data)
        if (estado[formulario].inFlight) return;
        if (iguales(payload, estado[formulario].last)) return;

        estado[formulario].inFlight = true;
        estado[formulario].last = payload;

        const datos = {
            action: payload.action,
            billing_nif: payload.nif,
            billing_country: payload.country,
            shipping_country: payload.shipCountry,
            nonce: apg_nif_ajax.nonce,
        };

        $(".wp-block-woocommerce-checkout-totals-block").block({ message: null, overlayCSS: { background: "#fff", opacity: 0.6 } });

        $.ajax({
            type: "POST",
            url: apg_nif_ajax.url,
            data: datos,
            success: function (response) {
                estado[formulario].inFlight = false;
                const wrapper = $("#" + formulario + " .wc-block-components-address-form__apg-nif");
                const input   = wrapper.find('input');
                const errorDivId = `error_nif_${formulario}`;
                const errorDivSelector = "#" + errorDivId.replace(/(:|\.|\[|\]|,|=|@|\/)/g, "\\$1");
                const errorPId   = `validate-error-${formulario}_apg/nif`;
                if (window.debug) {
                    console.log("WC - APG NIF/CIF/NIE Field (" + formulario + "):");
                    console.log(response);
                }

                if (formulario === 'billing') muteBillingObserver++;
                try {
                    $(errorDivSelector).remove();
                    $(errorPSelector).remove();
                    $(infoDivSelector).remove();
                    input.attr("aria-invalid", "false").removeAttr("aria-errormessage");
                    wrapper.closest(".wc-block-components-text-input").removeClass("has-error");
                } finally {
                    if (formulario === 'billing') muteBillingObserver--;
                }

                if (datos.action === "apg_nif_valida_VAT") {
                    if (!response.data?.vat_valido) {
                        if (formulario === 'billing') muteBillingObserver++;
                        try {
                            $(errorDivSelector).remove();
                            $(errorPSelector).remove();
                            wrapper.find('label').after(
                                `<div id="${escHtml(errorDivId)}" class="wc-block-components-validation-error" role="alert">
                                     <p id="${escHtml(errorPId)}">
                                         <svg xmlns="http://www.w3.org/2000/svg" viewBox="-2 -2 24 24" width="24" height="24" aria-hidden="true" focusable="false">
                                             <path d="M10 2c4.42 0 8 3.58 8 8s-3.58 8-8 8-8-3.58-8-8 3.58-8 8-8zm1.13 9.38l.35-6.46H8.52l.35 6.46h2.26zm-.09 3.36c.24-.23.37-.55.37-.96 0-.42-.12-.74-.36-.97s-.59-.35-1.06-.35-.82.12-1.07.35-.37.55-.37.97c0 .41.13.73.38.96.26.23.61.34 1.06.34s.8-.11 1.05-.34z"></path>
                                         </svg>
                                         <span>${escHtml(apg_nif_ajax.vat_error)}</span>
                                     </p>
                                 </div>`
                            );
                            input.attr("aria-invalid", "true").attr("aria-errormessage", errorPId);
                            wrapper.closest(".wc-block-components-text-input").addClass("has-error");
                        } finally {
                            if (formulario === 'billing') muteBillingObserver--;
                        }
                        getValidationApi()?.addError?.({ field: formulario + "-apg-nif", message: apg_nif_ajax.vat_error });
                    } else {
                        getValidationApi()?.removeError?.(formulario + "-apg-nif");
                    }

                    $(".wp-block-woocommerce-checkout-totals-block").unblock();
                    return;
                }

                if (response.success) {
                    const campoPais = $("#" + formulario + "-country");
                    const paisCliente = campoPais.val().toUpperCase();
                    const paisTienda = apg_nif_ajax.pais_base.toUpperCase();
                    const requiereVIES = esUE(paisCliente) && esUE(paisTienda) && paisCliente !== paisTienda;
                    const res = response.data || {};
                    let texto = "";
                    let hay_error = false;

                    if (res.usar_eori && res.valido_eori === false && paisCliente !== paisTienda) {
                        texto = apg_nif_ajax.eori_error;
                        hay_error = true;
                    } else if (!res.vat_valido) {
                        texto = apg_nif_ajax.vat_error;
                        hay_error = true;
                    } else if (requiereVIES && res.valido_vies === 44) {
                        wrapperRow.after(
                            `<div id="${escHtml(infoDivId)}" class="apg-nif-info-message" aria-live="polite" style="display:block;width:100%;clear:both;box-sizing:border-box;padding:8px 0 0;font-size:var(--wp--preset--font-size--small,14px);line-height:1.4;">
                                 <p style="align-items:center;display:flex;gap:2px;line-height:1;margin:0;padding:0;">
                                     <svg xmlns="http://www.w3.org/2000/svg" viewBox="-2 -2 24 24" width="24" height="24" aria-hidden="true" focusable="false">
                                         <path d="M10 2c4.42 0 8 3.58 8 8s-3.58 8-8 8-8-3.58-8-8 3.58-8 8-8zm1.13 9.38l.35-6.46H8.52l.35 6.46h2.26zm-.09 3.36c.24-.23.37-.55.37-.96 0-.42-.12-.74-.36-.97s-.59-.35-1.06-.35-.82.12-1.07.35-.37.55-.37.97c0 .41.13.73.38.96.26.23.61.34 1.06.34s.8-.11 1.05-.34z"></path>
                                     </svg>
                                     <span>${escHtml(res.provisional ? apg_nif_ajax.vies_info_provisional : apg_nif_ajax.vies_info)}</span>
                                 </p>
                             </div>`
                        );
                    }

                    if (hay_error && !shouldBlockCheckout()) {
                        texto = "";
                        hay_error = false;
                    }

                    if (hay_error) {
                        if (formulario === 'billing') muteBillingObserver++;
                        try {
                            $(errorDivSelector).remove();
                            $(errorPSelector).remove();
                            $(infoDivSelector).remove();
                            // Dentro del propio campo, como pinta WooCommerce sus errores: fuera de él,
                            // el aviso entra en la rejilla del formulario y se coloca al lado del campo.
                            wrapper.find('label').after(
                                `<div id="${escHtml(errorDivId)}" class="wc-block-components-validation-error" role="alert">
                                     <p id="${escHtml(errorPId)}">
                                         <svg xmlns="http://www.w3.org/2000/svg" viewBox="-2 -2 24 24" width="24" height="24" aria-hidden="true" focusable="false">
                                             <path d="M10 2c4.42 0 8 3.58 8 8s-3.58 8-8 8-8-3.58-8-8 3.58-8 8-8zm1.13 9.38l.35-6.46H8.52l.35 6.46h2.26zm-.09 3.36c.24-.23.37-.55.37-.96 0-.42-.12-.74-.36-.97s-.59-.35-1.06-.35-.82.12-1.07.35-.37.55-.37.97c0 .41.13.73.38.96.26.23.61.34 1.06.34s.8-.11 1.05-.34z"></path>
                                         </svg>
                                         <span>${escHtml(texto)}</span>
                                     </p>
                                 </div>`
                            );
                            input.attr("aria-invalid", "true").attr("aria-errormessage", errorPId);
                            wrapper.closest(".wc-block-components-text-input").addClass("has-error");
                            getValidationApi()?.addError?.({ field: formulario + "-apg-nif", message: texto });
                        } finally {
                            if (formulario === 'billing') muteBillingObserver--;
                        }
                    } else {
                        if (formulario === 'billing') muteBillingObserver++;
                        try {
                            $(errorDivSelector).remove();
                            $(errorPSelector).remove();
                            $(infoDivSelector).remove();
                            input.attr("aria-invalid", "false").removeAttr("aria-errormessage");
                            wrapper.closest(".wc-block-components-text-input").removeClass("has-error");
                            getValidationApi()?.removeError?.(formulario + "-apg-nif");

                            if (requiereVIES && res.valido_vies === 44) {
                                wrapperRow.after(
                                    `<div id="${escHtml(infoDivId)}" class="apg-nif-info-message" aria-live="polite" style="display:block;width:100%;clear:both;box-sizing:border-box;padding:8px 0 0;font-size:var(--wp--preset--font-size--small,14px);line-height:1.4;">
                                         <p style="align-items:center;display:flex;gap:2px;line-height:1;margin:0;padding:0;">
                                             <svg xmlns="http://www.w3.org/2000/svg" viewBox="-2 -2 24 24" width="24" height="24" aria-hidden="true" focusable="false">
                                                 <path d="M10 2c4.42 0 8 3.58 8 8s-3.58 8-8 8-8-3.58-8-8 3.58-8 8-8zm1.13 9.38l.35-6.46H8.52l.35 6.46h2.26zm-.09 3.36c.24-.23.37-.55.37-.96 0-.42-.12-.74-.36-.97s-.59-.35-1.06-.35-.82.12-1.07.35-.37.55-.37.97c0 .41.13.73.38.96.26.23.61.34 1.06.34s.8-.11 1.05-.34z"></path>
                                             </svg>
                                             <span>${escHtml(res.provisional ? apg_nif_ajax.vies_info_provisional : apg_nif_ajax.vies_info)}</span>
                                         </p>
                                     </div>`
                                );
                            }

                            const event = new CustomEvent('checkout-blocks-validation-reset', {
                                detail: { field: formulario + "-apg-nif" }
                            });
                            document.dispatchEvent(event);
                            document.querySelector('.wc-block-components-notice-banner__dismiss')?.click();
                        } finally {
                            if (formulario === 'billing') muteBillingObserver--;
                        }
                    }

                    actualizaExencionIva(payload)
                    .then(data => {
                        if (window.debug) {
                            console.log('VAT exception:', data);
                        }

                        // Solo actualiza totales si la petición ha tenido éxito
                        if (data.success) {
                            const extensionCartUpdate = getExtensionCartUpdate();
                            // extensionCartUpdate() sustituye el carrito del navegador por el del
                            // servidor. El Bloque envía la dirección con un retardo de 1,5 s: si el
                            // cliente escribe el NIF justo después, la dirección aún no ha llegado y
                            // el refresco la borra del formulario. Se envía antes, con la API pública.
                            const p = enviaDireccionPendiente().then(() => extensionCartUpdate ? extensionCartUpdate({ namespace: "apg_nif_valida_vies" }) : undefined);
                            p.finally(() => {
                                restoreRememberedValue(formulario);
                                if (window.wp?.data) {
                                    window.wp.data.dispatch("wc/store/cart").invalidateResolution("getCartTotals");
                                    window.wp.data.dispatch("wc/store/cart").invalidateResolution("getShippingRates");
                                }
                                $(".wp-block-woocommerce-checkout-totals-block").unblock();
                            });
                        } else {
                            $(".wp-block-woocommerce-checkout-totals-block").unblock();
                        }
                    })
                    .catch(() => {
                        // En caso de error de red/JSON, desbloqueamos para no dejar el checkout bloqueado
                        $(".wp-block-woocommerce-checkout-totals-block").unblock();
                    });
                } else {
                    // Si la respuesta no es success, desbloquear igualmente
                    $(".wp-block-woocommerce-checkout-totals-block").unblock();
                }
            },
            error: function () {
                estado[formulario].inFlight = false;
                // Si falla la petición AJAX, desbloqueamos el checkout
                $(".wp-block-woocommerce-checkout-totals-block").unblock();
            },
            complete: function () {
                estado[formulario].inFlight = false;
                // Fallback por si algún flujo no hizo unblock
                $(".wp-block-woocommerce-checkout-totals-block").unblock();
            }
        });
    }

    // Eventos para detectar cambio en campos de billing y shipping
    $(document).on("change", "#billing-apg-nif, #billing-country", function () {
        const valor = ($("#billing-apg-nif").val() || "").trim();
        rememberValue("billing", valor);
        if (!valor) {
            // Si se borra el NIF, limpiamos errores y exención sin llamar al validador
            validarNIFyMostrarErrores("billing");
            return;
        }        
        scheduleValidate("billing");
    });

    $(document).on("change", "#shipping-apg-nif, #shipping-country", function () {
        const valor = ($("#shipping-apg-nif").val() || "").trim();
        rememberValue("shipping", valor);
        if (!valor) {
            // Si se borra el NIF, limpiamos errores y exención sin llamar al validador
            validarNIFyMostrarErrores("shipping");
            return;
        }        
        scheduleValidate("shipping");
    });

    // Valida al hacer clic en editar dirección
    $(document).on("click", ".wc-block-components-address-card__edit", function () {
        const form = $(this).attr("aria-controls");
        scheduleValidate(form);
    });

    // Valida cuando se inserten/modifiquen nodos dentro de #billing-fields (MutationObserver en lugar de DOMNodeInserted)
    (function () {
        const billingFields = document.getElementById("billing-fields");
        if (!billingFields || !window.MutationObserver) return;

        const onMutate = () => {
            restoreRememberedValue("billing");
            // Solo valida si ya hay un NIF informado; evita validar automáticamente al primer render vacío
            const valor = $("#billing-apg-nif").val() || '';
            if (!valor) return;
            scheduleValidate("billing");
        };

        const observer = new MutationObserver(function (mutations) {
            if (muteBillingObserver > 0) return;
            // Evitar ráfagas: si hay muchos cambios en un mismo tick, consolidamos con rAF
            let scheduled = false;
            for (const m of mutations) {
                if (!scheduled && (m.addedNodes.length || m.type === 'childList')) {
                    scheduled = true;
                    requestAnimationFrame(onMutate);
                }
            }
        });

        observer.observe(billingFields, { childList: true, subtree: true });
    })();

    (function () {
        const shippingFields = document.getElementById("shipping-fields");
        if (!shippingFields || !window.MutationObserver) return;

        const onMutate = () => {
            restoreRememberedValue("shipping");
            // Igual que en el formulario de facturación: si el campo ya trae un valor
            // (dirección guardada del cliente), se valida sin esperar a que lo toque, para
            // que la exención se aplique ya en la primera carga del checkout. Con "usar la
            // misma dirección para facturación" este es el único formulario que se muestra,
            // así que sin esto no se comprobaba nada hasta tocar el campo.
            const valor = $("#shipping-apg-nif").val() || '';
            if (!valor) return;
            scheduleValidate("shipping");
        };

        const observer = new MutationObserver(function (mutations) {
            let scheduled = false;
            for (const m of mutations) {
                if (!scheduled && (m.addedNodes.length || m.type === 'childList')) {
                    scheduled = true;
                    requestAnimationFrame(onMutate);
                }
            }
        });

        observer.observe(shippingFields, { childList: true, subtree: true });
    })();

    // Espera a que aparezca el checkbox de "usar misma dirección", pero sin forzar validación automáticamente
    let checkInterval = setInterval(function () {
        const $checkbox = $(".wc-block-checkout__use-address-for-billing .wc-block-components-checkbox__input");
        if ($checkbox && $checkbox.length) {
            //scheduleValidate("shipping");
            clearInterval(checkInterval);
        }
    }, 500);

    // Valida al cambiar el checkbox de "usar misma dirección" sólo si hay contenido
    $(document).on("change", ".wc-block-checkout__use-address-for-billing .wc-block-components-checkbox__input", function () {
        const billingNif  = ($("#billing-apg-nif").val() || "").trim();
        const shippingNif = ($("#shipping-apg-nif").val() || "").trim();

        if (billingNif) {
            scheduleValidate("billing");
        } else {
            // Si se ha quedado vacío, asegúrate de limpiar errores/IVA
            validarNIFyMostrarErrores("billing");
        }

        if (shippingNif) {
            scheduleValidate("shipping");
        } else {
            validarNIFyMostrarErrores("shipping");
        }
    });
});
