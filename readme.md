# WC - APG NIF/CIF/NIE Field

Contributors: artprojectgroup

Donate link: https://artprojectgroup.es/tienda/donacion

Tags: nif, cif, nie, eori, vies

Requires at least: 5.0

Tested up to: 7.2
Stable tag: 5.0.2

Requires PHP: 7.4

WC requires at least: 5.6

WC tested up to: 11.3.1
License: GNU General Public License v3 or later

License URI: https://www.gnu.org/licenses/gpl-3.0.html

Añade a WooCommerce un campo NIF/CIF/NIE en todos los formularios de facturación y envío, con validación y soporte para VIES/EORI.

## Description

**WC - APG NIF/CIF/NIE Field** añade a tu tienda WooCommerce un nuevo campo NIF/CIF/NIE en todos los formularios de facturación y envío, disponible tanto para el administrador como para el cliente.

**Requisitos:** el plugin necesita WooCommerce 2.4.0 o superior y la clase PHP [SoapClient](http://php.net/manual/en/class.soapclient.php) para la validación VIES/EORI.

### Características

- Totalmente compatible con el bloque Finalizar compra del editor de bloques de WordPress.
- Puedes hacer obligatorio el campo NIF/CIF/NIE en el formulario de facturación.
- Puedes hacer obligatorio el campo NIF/CIF/NIE en el formulario de facturación solo a partir de un importe de pedido.
- Puedes hacer obligatorio el campo NIF/CIF/NIE en el formulario de envío.
- Puedes ocultar el campo NIF/CIF/NIE del formulario de envío.
- Puedes personalizar la prioridad (posición) del campo.
- Puedes validar el campo NIF/CIF/NIE.
- Puedes validar el campo VIES VAT number para excluir los impuestos.
- Puedes elegir si la exención de IVA sigue al país de facturación o a la dirección con la que WooCommerce calcula los impuestos.
- Comprobador de datos fiscales: una pestaña de los ajustes del plugin que revisa tus pedidos y dice qué le falta a cada uno para emitir una factura completa (NIF, nombre o razón social, domicilio, desglose de IVA y huecos en la numeración de facturas), sin emitir ni cambiar nada.
- Puedes validar el campo EORI para impedir la venta si no se introduce un número válido.
- Puedes seleccionar el/los país/es donde se validará el campo EORI.
- Puedes personalizar la etiqueta y el marcador de posición del campo NIF/CIF/NIE, VIES VAT number o EORI.
- Puedes personalizar el mensaje de error del campo NIF/CIF/NIE, VIES VAT number o EORI.
- Puedes personalizar el mensaje de error si se supera el máximo de consultas a la API de comprobación del campo VIES VAT number.
- Añade como requeridos los campos teléfono y correo electrónico al formulario de envío.
- Puedes quitar los campos teléfono y correo electrónico de la dirección predeterminada.
- Puedes mostrar y personalizar un mensaje de error para el formulario de facturación utilizando los filtros `apg_nif_display_error_message` y `apg_nif_error_message`.
- Puedes quitar los campos Correo electrónico y Teléfono del formulario de envío con el filtro `apg_nif_add_fields`.
- Puedes omitir la validación por país o condición externa con el filtro `apg_nif_skip_validation`.
- Puedes anular la obligatoriedad del campo en facturación o envío con el filtro `apg_nif_skip_required`.
- Puedes cambiar el importe del pedido que se compara con el mínimo configurado con el filtro `apg_nif_importe_del_pedido`.
- Puedes limitar cuántas consultas a VIES/EORI puede provocar una misma IP por minuto con el filtro `apg_nif_maximo_consultas_por_minuto` (desactivado de serie).
- Puedes añadir otros plugins de facturas al comprobador de datos fiscales con el filtro `apg_nif_claves_numero_factura`, y cambiar cuántos pedidos revisa de una vez con `apg_nif_comprobador_maximo`.
- Puedes comprobar que el número existe en el registro oficial de empresas de Noruega, Suiza, Tailandia, Singapur, Israel, Colombia, Francia, Chequia y Finlandia, y añadir otros registros con el filtro `apg_nif_registros`.
- Cuando VIES no responde, puedes elegir cobrar el IVA o aplicar la exención y volver a comprobar el número cada hora, con una nota en el pedido y un correo si resulta no válido.
- Puedes responder en lugar de VIES (otro servicio de consulta, o pruebas) con el filtro `apg_nif_vies_pre_consulta`, cambiar el plazo de revisión con `apg_nif_vies_plazo_revision` y quién recibe el correo de aviso con `apg_nif_vies_destinatario_aviso`.
- Añade un botón de descarga de clientes en WooCommerce (Clientes) que incluye el campo NIF/CIF/NIE en el CSV.
- Cada identificador se comprueba con el algoritmo oficial de su país, no sólo su forma.
- Valida documentos de:
- Albania.
- Alemania.
- Andorra.
- Argentina.
- Austria.
- Bélgica.
- Bielorrusia.
- Brasil.
- Bulgaria.
- Chile.
- Chipre.
- Colombia.
- Croacia.
- Dinamarca.
- Eslovenia.
- España.
- Estonia.
- Finlandia.
- Francia.
- Gran Bretaña.
- Grecia.
- Hungría.
- Irlanda.
- Irlanda del Norte.
- Islandia.
- Islas de Åland.
- Islas Feroe.
- Italia.
- Letonia.
- Liechtenstein.
- Lituania.
- Luxemburgo.
- Macedonia del Norte.
- Malta.
- México.
- Moldavia.
- Mónaco.
- Montenegro.
- Noruega.
- Países Bajos.
- Perú.
- Polonia.
- Portugal.
- República Checa.
- República Eslovaca.
- Rumanía.
- San Marino.
- Serbia.
- Suecia.
- Suiza.
- Ucrania.
- Unión Europea.
- Uruguay.
- Australia.
- Azerbaiyán.
- Canadá.
- China.
- Ecuador.
- Egipto.
- Ghana.
- Guatemala.
- Israel.
- India.
- Japón.
- Kenia.
- Corea del Sur.
- Marruecos.
- Nueva Zelanda.
- Pakistán.
- Paraguay.
- Rusia.
- Singapur.
- El Salvador.
- Tailandia.
- Túnez.
- Turquía.
- Taiwán.
- Venezuela.
- Vietnam.
- Sudáfrica.
- 100% compatible con [WooCommerce PDF Invoices & Packing Slips](https://es.wordpress.org/plugins/woocommerce-pdf-invoices-packing-slips/).
- 100% compatible con [WPML](https://wpml.org/?aid=80296&affiliate_key=m66Ss5ps0xoS).
- 100% compatible con [Checkout Field Editor (Checkout Manager) for WooCommerce](https://wordpress.org/plugins/woo-checkout-field-editor-pro/)
- Ayuda contextual en la página de ajustes, que explica cada opción sin salir de la pantalla.

### Traducciones

- Español ([**Art Project Group**](https://artprojectgroup.es/)).
- English ([**Art Project Group**](https://artprojectgroup.es/)).

### Más información

Puedes obtener más información sobre **WC - APG NIF/CIF/NIE Field** en nuestro [sitio web oficial](https://artprojectgroup.es/plugins-para-woocommerce/wc-apg-campo-nif-cif-nie) y seguir el desarrollo en [GitHub](https://github.com/artprojectgroup/wc-apg-nifcifnie-field).

Tienes la [documentación completa](https://artprojectgroup.es/documentacion/wc-apg-campo-nif-cif-nie), con cada ajuste explicado uno a uno.

Y puedes probarlo ya en la [demo](https://demos.artprojectgroup.es/wc-apg-nifcifnie-field/): un WordPress completo que se abre en tu propio navegador, con el plugin ya instalado y configurado.

## Instalación

1. Puedes:

- Subir la carpeta `wc-apg-nifcifnie-field` al directorio `/wp-content/plugins/` vía FTP.
- Subir el archivo ZIP completo vía _Plugins -> Añadir nuevo -> Subir_ en el Panel de Administración de tu instalación de WordPress.
- Buscar **WC - APG NIF/CIF/NIE Field** en el buscador disponible en _Plugins -> Añadir nuevo_ y pulsar el botón _Instalar ahora_.

2. Activa el plugin a través del menú _Plugins_ en el Panel de Administración de WordPress.
3. Configura el plugin en _WooCommerce -> NIF/CIF/NIE field_ o a través del enlace _Ajustes_ en la página de plugins.

## Preguntas frecuentes

### ¿Cómo se configura el plugin?

La configuración del plugin es muy simple: solo debes indicar si quieres que el campo NIF/CIF/NIE se valide o no, y configurar la validación opcional de VIES y EORI si las necesitas.

### ¿Cómo corrijo los metadatos NIF duplicados de pedidos antiguos?

Si tu tienda realizó pedidos con el Bloque de Finalizar compra (o con el checkout clásico) usando una versión anterior del plugin, es posible que algunos pedidos tengan filas de metadatos `billing_nif` / `shipping_nif` duplicadas o heredadas que impiden que el campo se actualice correctamente desde el panel de administración.

**Opción 1 – Página de ajustes (recomendado):** Ve a _WooCommerce -> NIF/CIF/NIE field_. Si se detectan duplicados, aparecerá el botón "Corregir los metadatos duplicados del NIF" al final de la página. Haz clic para ejecutar la limpieza. El botón desaparece automáticamente cuando no quedan duplicados.

**Opción 2 – WP-CLI (tiendas grandes):** Ejecuta el siguiente comando desde la raíz de tu instalación de WordPress para evitar tiempos de espera HTTP:

`wp eval-file wp-content/plugins/wc-apg-nifcifnie-field/includes/admin/limpieza-meta-duplicados.php`

### ¿Con qué plugins está probado?

Probado con WordPress 7.2, WooCommerce 11.3.1 y PHP 8.5, con compras reales en el bloque Finalizar compra y en el checkout clásico (NIF no válido, NIF válido, número de IVA válido en VIES y número de IVA con envío al país de la tienda):

- WooCommerce PDF Invoices & Packing Slips 6.0.1: el NIF sale en la factura, y el comprobador de datos fiscales lee su numeración.
- Checkout Field Editor for WooCommerce (ThemeHigh) 2.2.1: funciona desde la 5.0.0, que frena los pedidos sin NIF cuando es obligatorio.
- FunnelKit Funnel Builder 3.19.0.2 (Store Checkout, formulario clásico): funciona desde la 5.0.0.
- Redsys Gateway Light 7.1.1, en el terminal de pruebas de Redsys: el pedido llega a la pasarela con el NIF guardado y, con VIES, sin IVA.
- WooCommerce Stripe Gateway 11.2.0, pagando en modo de pruebas. Apple Pay y Google Pay sin probar.
- WooCommerce PayPal Payments 4.2.2, pagando en el sandbox de PayPal.

### ¿Dónde puedo obtener soporte?

**WC - APG NIF/CIF/NIE Field** es un plugin gratuito. **Art Project Group** no proporciona soporte técnico gratuito, pero ofrece un servicio de [soporte técnico](https://artprojectgroup.es/tienda/soporte-tecnico) de pago para instalación y configuración.

## Changelog

### 5.0.2

- La ayuda contextual muestra la etiqueta, el marcador de posición y el mensaje de error por defecto de cada campo tal como los lee el cliente, en su idioma.

### 5.0.1

- Corregido: los números de IVA neerlandeses e irlandeses con + o * perdían esos signos desde la 5.0.0 y se guardaban y comprobaban mal.
- Corregido: los números escritos con cifras árabes, persas o de ancho completo se borraban en el checkout.
- Corregido: con el EORI activado, los EORI franceses, checos y finlandeses vuelven a comprobarse en el servicio EORI de la Comisión Europea, no en el registro mercantil.
- Corregido: el NIT colombiano de una persona que empieza por 8 o 9 ya no bloquea el pedido, y las empresas de Singapur dadas de baja ya no cuentan como existentes.
- Corregido: un pedido pendiente de VIES podía salirse de la revisión horaria si entraba mientras ésta se ejecutaba.
- Corregido: en el comprobador fiscal, los números con el año detrás (15/2026) forman una sola serie, el año de la factura sigue la zona horaria de la tienda y los números repetidos muestran el número de pedido.
- Corregido: el NIF ya no se exige cuando un editor de campos del checkout lo ha quitado del formulario.
- Mejorado: ayuda contextual de los tres avisos de VIES del comprobador, de los registros oficiales (sólo bloquean el pedido con «¿Validar campo?» marcado) y de los seis ajustes que dependen del número VIES.
- Seguridad: el límite opcional de comprobaciones por minuto cuenta la IP real del visitante, no la de cabeceras que él puede falsificar.
- Compatibilidad: exención provisional de VIES en el checkout de bloques con WooCommerce anterior a la 7.2, y límite de 10 segundos para conectar con VIES y EORI.

### 5.0.0

- Nuevo: pestaña Comprobador de datos fiscales en los ajustes del plugin, que lista lo que le falta a cada pedido para emitir una factura completa y encuentra huecos y duplicados en la numeración de facturas. Sólo lee: no emite, ni firma, ni numera facturas.
- Nuevo: ajuste «País que decide la exención de IVA», para que la exención por VIES siga la dirección con la que WooCommerce calcula los impuestos. La dirección de facturación sigue siendo la predeterminada, así que nada cambia si no se elige.
- Nuevo: ajuste «Si VIES no responde», para hacer el pedido sin IVA y volver a comprobar el número cada hora durante 7 días, con notas en el pedido, un correo si no es válido y avisos propios en el comprobador de datos fiscales. Cobrar el IVA sigue siendo lo predeterminado.
- Corregido: se rechazaban los CIF españoles cuyo dígito de control en letra es la J.
- Corregido: se rechazaban los números de IVA búlgaros de residentes extranjeros y otros de diez cifras.
- Corregido: en el checkout clásico, un número VIES válido no quitaba el IVA si el cliente no marcaba «¿Enviar a una dirección diferente?».
- Corregido: en el bloque Finalizar compra, escribir el número de IVA justo después de la dirección podía vaciar los campos de la dirección.
- Corregido: con Checkout Field Editor o plugins similares, el checkout clásico aceptaba pedidos sin el campo NIF/CIF/NIE aunque fuese obligatorio.
- Corregido: con FunnelKit y otros checkouts que sólo piden la dirección de envío, el número no se validaba, no aplicaba la exención de IVA y el pedido se guardaba sin el NIF de facturación.
- Corregido: la etiqueta y los mensajes del campo ya se pueden traducir con WPML o Polylang, también en el bloque de Finalizar compra, incluidos los errores al realizar el pedido.
- Nuevo: ajuste «¿Comprobar en registros oficiales?», para comprobar además del formato que el número existe en el registro oficial de Noruega, Suiza, Tailandia, Singapur, Israel, Colombia, Francia, Chequia o Finlandia. Sólo se consultan números de empresa. Desactivado de serie.
- Nuevo: validación de los números fiscales de 27 países más, con su dígito de control cuando el algoritmo es público: Australia, Azerbaiyán, Canadá, China, Corea del Sur, Ecuador, Egipto, El Salvador, Ghana, Guatemala, India, Israel, Japón, Kenia, Marruecos, Nueva Zelanda, Pakistán, Paraguay, Rusia, Singapur, Sudáfrica, Tailandia, Taiwán, Turquía, Túnez, Venezuela y Vietnam. Los tipos de número sin algoritmo público se comprueban por su forma, así que no se rechaza ningún número real.
- Nuevo: se reconocen los números escritos con cifras arábigas o persas, o con cifras y letras de ancho completo.
- Corregido: un número cuyas primeras letras coinciden con un código de país (un PAN indio que empieza por AT, una Ghana Card que empieza por GHA) se validaba con las reglas de ese país y se rechazaba.
- Cambiado: los EORI de Noruega, Suiza, Tailandia e Irlanda del Norte se comprueban ahora con fuentes oficiales (el registro del país o la Comisión Europea) en vez de con vatapp.net, que el plugin ya no usa.
- Mejorado: si el servicio VIES de un país está saturado, el número se vuelve a consultar un segundo después antes de aplicar el IVA, así se pierden menos exenciones válidas.
- Corregido: un fallo de conexión o una respuesta confusa de VIES daban el número de IVA por no válido; ahora se trata como que VIES no responde.
- Seguridad: corregido un XSS almacenado a través del campo NIF (CVE-2026-140027); el número se limpia al guardarlo y al leerlo.
- Mejorado: refuerzo de seguridad: el checkout y «Mi cuenta» sólo leen los campos del NIF que necesitan, después de comprobar ellos mismos la petición.
- Corregido: en el bloque Finalizar compra, el error de número no válido salía al lado del campo y lo estrechaba, en vez de debajo.

### 4.18.1
- Los enlaces a la web, a la documentación, a la donación y al soporte se abren en el idioma de quien mira la pantalla.

### 4.18.0

- Ayuda contextual en la pestaña Ayuda de la página de ajustes, con un panel por cada sección y enlace a la documentación completa.

### 4.17.0

- Corregido: se rechazaban identificadores válidos de Chipre, Malta y Serbia, cuyos algoritmos de dígito de control no eran los oficiales.
- Corregido: se aceptan ya los números de IVA neerlandeses asignados desde 2020, que no derivan del número de identificación personal.
- Corregido: Irlanda, Francia, Portugal, Suecia, Eslovenia, Letonia y Rumanía rechazaban formas válidas de sus identificadores.
- Corregido: el NIF español de las series K, L y M se comprobaba con el algoritmo de empresa en vez del de persona física.
- Corregido: los signos + y *, que forman parte de algunos números irlandeses y neerlandeses, se borraban al limpiar el campo.
- Nuevo: validación con dígito de control para Albania, Andorra, Bielorrusia, Macedonia del Norte, Moldavia, Montenegro, San Marino y Ucrania.
- Nuevo: se validan los números de Irlanda del Norte (XI), que antes se rechazaban siempre, y el CNPJ brasileño con letras que se asigna desde 2026.

### 4.16.1

- Corregido: el plugin redefinía el campo Teléfono y lo dejaba siempre como opcional, ignorando lo configurado en Personalizar > WooCommerce > Finalizar compra, y volvía a mostrarlo aunque estuviera oculto. WooCommerce ya lo trae, así que el plugin deja de tocarlo.

### 4.16.0

- Seguridad: la exención de IVA se guardaba en la sesión del cliente y no se volvía a comprobar al realizar el pedido, así que se podía completar una compra sin IVA con un número que no correspondía a la dirección del pedido. Ahora se recalcula con los datos definitivos en los dos flujos de compra.
- Corregido: el algoritmo del dígito de control del Reino Unido rechazaba números de IVA válidos (el GB220430231 de Tesco o el GB333289454 de la BBC). Ahora sigue la especificación de HMRC.
- Corregido: una caída de VIES o EORI podía dejar guardado como no válido un número que sí lo era. Sólo se guardan las respuestas concluyentes: 30 días los válidos y 24 horas los que no.
- Corregido: en la primera carga del Bloque de Finalizar compra no se validaba el formulario de envío, así que un NIF/CIF/NIE que viniera de la dirección guardada del cliente no aplicaba la exención hasta tocar el campo.
- Nueva validación del dígito de control para Islandia, Brasil (CNPJ y CPF), Perú, Colombia y Uruguay. Mónaco pasa a usar el algoritmo francés y las Islas Åland el finlandés.
- Brasil, México, Colombia, Perú y Uruguay se incorporan a los países que se validan: hasta ahora sus identificadores se aceptaban sin comprobación. Del RFC de México se comprueban la estructura y que la fecha exista.
- El número EORI se comprueba de forma antes de consultar a HMRC o a la Comisión Europea.
- Seguridad: las migraciones de datos ya no se ejecutan para usuarios sin la capacidad `manage_woocommerce`, la exportación CSV de clientes neutraliza la inyección de fórmulas, los scripts del proceso de compra escapan todo lo que imprimen y cada lectura de `$_POST` verifica su propio nonce.
- Nuevo filtro `apg_nif_maximo_consultas_por_minuto` para limitar las consultas externas a VIES/EORI por dirección IP. Desactivado de serie.
- Corregido: un campo que compartiera etiqueta con el del NIF/CIF/NIE desaparecía de la administración de pedidos, el aviso de que falta SoapClient mostraba el marcado del enlace como texto plano y era posible un error fatal en el endpoint de VIES sin sesión de WooCommerce.
- Probado con WooCommerce 11.1.0. Se ha regenerado la plantilla de traducción: nueve cadenas que estaban en el plugin pero faltaban en ella ya son traducibles.


### 4.15.0

- Nueva opción «Require billing field from this amount»: el campo NIF/CIF/NIE pasa a ser obligatorio en el formulario de facturación cuando el total del pedido (impuestos incluidos) es igual o superior al importe indicado, aunque no esté marcada la opción «Require billing field?». Déjala vacía para desactivarla. Nunca afecta al formulario de envío, que se sigue comportando según lo configurado. El filtro `apg_nif_importe_del_pedido` permite comparar otro importe (por ejemplo, el subtotal sin impuestos o sin gastos de envío).
- Corregido: en el bloque de Finalizar compra, el campo de facturación no se exigía como obligatorio cuando «Show shipping field?» estaba desmarcada y ambas opciones de obligatoriedad estaban marcadas. El campo no se registraba como obligatorio de forma nativa y la comprobación propia del plugin se saltaba, así que se podía completar el pedido con el NIF/CIF/NIE vacío.
- Corregido: en el bloque de Finalizar compra, la comprobación de obligatoriedad por formulario solo se ejecutaba si había alguna validación activa (NIF/CIF/NIE, VIES o EORI). Hacer obligatorio el campo en un único formulario sin validación activa no tenía ningún efecto.
- Seguridad: el endpoint AJAX que aplica la exención de IVA en el bloque de Finalizar compra (`apg_nif_quita_iva_bloques`) se fiaba del valor enviado por el navegador y no comprobaba ningún nonce, así que cualquier visitante podía quitarse el IVA de su propio pedido sin un número de IVA válido. Ahora verifica el nonce y recalcula la exención en el servidor con el número y el país recibidos.
- La etiqueta del campo se mantiene al día con el importe del pedido en los dos checkouts: el texto «(opcional)» desaparece en cuanto el pedido alcanza el importe configurado, y vuelve si baja de él (por ejemplo, al aplicar un cupón). El estado se calcula siempre en el servidor, así que la etiqueta y la validación nunca pueden contradecirse.
- En el bloque de Finalizar compra, con «Usar la misma dirección para facturación» marcada solo se muestra el formulario de envío, y esa dirección es también la de facturación: su campo NIF/CIF/NIE ya sigue las reglas de facturación, como debe ser.
- Corregido: cuando el campo era obligatorio y se dejaba vacío con la validación activa, se mostraban dos mensajes de error (el de campo obligatorio y el de formato no válido). Ya no se valida el formato de un campo vacío.
- Corregido: al desinstalar el plugin quedaban la opción `apg_nif_meta_pedido_migrado` y los transients de caché de VIES/EORI.
- La función auxiliar `json_split_objects()` pasa a llamarse `apg_nif_json_split_objects()`. Se declaraba en el espacio global sin prefijo, lo que podía provocar un error fatal si otro plugin declaraba ese mismo nombre.
- Limpieza interna: eliminado código inalcanzable, variables globales sin usar y una consulta innecesaria de los campos de dirección en el formulario de envío.

### 4.14.1

- Corregido: la limpieza de metadatos y la migración automática (una sola vez) no llegaban a procesar la tabla de pedidos HPOS (`wc_orders_meta`); dependían de la propiedad `$wpdb->wc_orders_meta`, que WooCommerce no define, así que en tiendas con HPOS la migración de la 4.14.0 solo tocaba `postmeta` y dejaba los pedidos sin cambiar. Ahora la tabla HPOS se detecta a partir del prefijo de la base de datos, y la limpieza automática se vuelve a ejecutar al actualizar a la 4.14.1 para migrar esos pedidos a `_billing_nif` / `_shipping_nif`.

### 4.14.0

- La clave de metadatos del NIF/CIF/NIE en el pedido pasa a ser `_billing_nif` / `_shipping_nif` (con guion bajo inicial), siguiendo la convención nativa de WooCommerce para el meta de pedido (`_billing_*`), de modo que la leen las integraciones con ERP como Holded y otras que esperan la clave con guion bajo. La lectura mantiene compatibilidad con la clave heredada `billing_nif` / `shipping_nif` para pedidos de versiones anteriores.
- La herramienta de limpieza de metadatos duplicados ahora migra las claves heredadas `billing_nif` / `shipping_nif` a la canónica `_billing_nif` / `_shipping_nif` (tanto en `postmeta` como en la tabla HPOS `wc_orders_meta`). Ejecútala desde los ajustes del plugin o vía WP-CLI en tiendas grandes.
- Esta limpieza también se ejecuta automáticamente una sola vez, en el panel de administración, justo después de actualizar a esta versión, de modo que la migración ocurre sin necesidad de pulsar el botón (el botón de ajustes y el script WP-CLI siguen disponibles como alternativa para tiendas muy grandes).
- El meta de usuario/cliente no cambia: sigue siendo `billing_nif` / `shipping_nif`, ya que WooCommerce guarda los campos de cliente sin guion bajo.

### 4.13.0

- Corregido que el campo NIF/CIF/NIE no se rellenara al seleccionar un cliente al crear o editar un pedido en el panel de administración. El campo se renderiza ahora con el id que espera el script de datos de cliente de WooCommerce (`_billing_nif` / `_shipping_nif`), mientras que el valor se sigue guardando con las claves canónicas `billing_nif` / `shipping_nif`.
- Unificada la clave de metadatos del NIF en todas las vías de guardado. El checkout clásico ya no deja una copia heredada `_billing_nif` / `_shipping_nif`, y editar un pedido desde el panel de administración ya no crea un segundo metadato.
- Reescrita la detección y la herramienta de limpieza de metadatos duplicados del NIF. La detección identifica ahora también los pedidos donde `billing_nif` y `_billing_nif` (o `shipping_nif` y `_shipping_nif`) coexisten, actúa sobre `postmeta` y `wc_orders_meta` (HPOS, incluido el modo sincronización y las configuraciones en las que antes no aparecía el botón de limpieza) y cachea la consulta durante una hora para evitar problemas de rendimiento en tiendas grandes. La limpieza migra las claves heredadas solitarias a la canónica, elimina las heredadas cuando ya existe la canónica y deduplica filas repetidas, de modo que detección y limpieza siempre coinciden (corrigiendo el caso en que el botón aparecía pero indicaba "0 corregidos").
- Revisados y corregidos los textos en inglés del plugin. Corregida la redacción de la descripción de los ajustes y de las ayudas de los campos (por ejemplo "validate the field before submission", "allow and validate the VIES VAT number / the EORI number") y del cuadro de información ("Contact us", "If you enjoy this plugin and find it helpful"), y renombrada la referencia "End Purchase block" al término correcto de WooCommerce "Checkout block".

### 4.12.2

- Corregida la causa raíz del problema por el que el campo NIF no se guardaba al editar un pedido existente desde el panel de administración: faltaba un `id` explícito en la definición del campo, por lo que WooCommerce escribía el valor introducido en la administración en `_billing_nif` / `_shipping_nif` en lugar de en `billing_nif` / `shipping_nif`. Como resultado, la pantalla siempre mostraba el valor original del pedido sin cambios.
- Corregida la función de detección de metadatos duplicados para que compruebe tanto `postmeta` como `wc_orders_meta` (HPOS) independientemente del modo de almacenamiento activo. Anteriormente el botón de limpieza podía no aparecer en tiendas con HPOS en modo sincronización o con ciertas configuraciones de HPOS.

### 4.12.1

- Corregida una regresión introducida en la versión 4.12.0 que hacía que al editar el campo NIF de un pedido existente desde el panel de administración y guardar, el nuevo valor se descartara en silencio y quedara el valor anterior en la base de datos. El problema se daba en tiendas con filas duplicadas de metadatos NIF creadas por versiones anteriores del plugin. Se ha eliminado el hook de deduplicación automática; para limpiar los duplicados usa el botón en los ajustes del plugin o el script WP-CLI.

### 4.12.0

- Corregida la creación de filas duplicadas de metadatos `billing_nif` / `shipping_nif` al realizar pedidos con el Bloque de Finalizar compra, que impedía que el campo NIF se actualizara correctamente al editar un pedido desde el panel de administración.
- Añadido el botón "Corregir los metadatos duplicados del NIF" en la página de ajustes del plugin para limpiar las filas duplicadas existentes en las tiendas afectadas por versiones anteriores.

### 4.11.4

- Corregida una regresión en el Bloque de Finalizar compra introducida en la versión 4.11.3 por la que el campo NIF/CIF/NIE podía tratarse como un campo nativo de dirección durante las peticiones Store API y lanzar incorrectamente un error de campo obligatorio al finalizar la compra.

### 4.11.3

- Corregido el campo NIF/CIF/NIE en la edición de direcciones de Mi cuenta cuando la página de cuenta se muestra con el shortcode `[woocommerce_my_account]` en tiendas que usan el Bloque de Finalizar compra.

### 4.11.2

- Corregida la carga del NIF en la administración del pedido y en las direcciones formateadas para pedidos creados con el Bloque de Finalizar compra, leyendo primero `billing_nif` y `shipping_nif` y manteniendo compatibilidad con metas heredadas.

### 4.11.1

- Corregido `requerido_envio` en el checkout clásico para que el campo NIF/CIF/NIE de envío sólo sea obligatorio cuando el cliente marque "Enviar a una dirección diferente".

### 4.11.0

- Añadido el filtro `apg_nif_skip_required` para anular por hook la obligatoriedad del campo en facturación o envío.

### 4.10.0

- Añadido soporte para la validación de `Codice Fiscale` italiano.
- Corregida la detección de prefijos internacionales para no tratar letras iniciales no ISO como prefijos de país.
- Corregida la inicialización de la validación VIES en el bloque Finalizar compra en `valida-bloques-nif.js`.

### 4.9.1

- Corregida la compatibilidad con la validación del checkout personalizado de FunnelKit Builder al mostrar el campo de envío.
- Arreglos menores.

### 4.9.0

- Añadida declaración de compatibilidad con `product_instance_caching`.
- Mejorada la validación de VIES, EORI y la gestión de la exención de IVA.

### 4.8.3

- Añadida una nueva opción para ocultar el campo NIF/CIF/NIE del formulario de envío.
- Mejorado el manejo de campos requeridos en facturación y envío en el bloque Finalizar compra.
- Corregida la compatibilidad con Checkout Field Editor (Checkout Manager) for WooCommerce.
- Arreglos menores.

### 4.8.2

- Arreglos menores.

### 4.8.1

- Añadido filtro `apg_nif_skip_validation`.
- Arreglos menores.

### 4.8.0

- Corregida la validación JavaScript.

### 4.7.0.6

- Arreglos menores.

### 4.7.0.5

- Arreglos menores.

### 4.7.0.4

- Arreglos menores.

### 4.7.0.3

- Arreglos menores.

### 4.7.0.2

- Arreglos menores.

### 4.7.0.1

- Arreglos menores.

### 4.7.0

- Adición de botón de descarga de clientes en WooCommerce (Clientes) que incluye el campo NIF/CIF/NIE en el CSV.
- Arreglos menores.

### 4.6.0.1

- Arreglos menores.

### 4.6.0

- Adición de validación de documentos para nuevos países.
- Arreglos menores.

### 4.5.0.2

- Arreglos menores.

### 4.5.0.1

- Arreglos menores.

### 4.5.0

- Añadidos los phpDocs en el código.
- Corregida la compatibilidad con Checkout Field Editor (Checkout Manager) for WooCommerce.
- Arreglos menores.

### 4.4.0.1

- Arreglos menores.

### 4.4.0

- Corregida la gestión de la excepción del impuesto.
- Arreglos menores.

### 4.3.0

- Corregida la gestión de los campos requeridos en las direcciones de Mi cuenta.
- Arreglos menores.

### 4.2.0

- Corregida la validación JavaScript.
- Arreglos menores.

### 4.1.0.1

- Corrección y unificación de usermetas.

### 4.1.0

- Añadida comprobación del país de envío en la excepción del impuesto.
- Arreglos menores.

### 4.0.0.9

- Arreglos menores.

### 4.0.0.8

- Arreglos menores.

### 4.0.0.7

- Arreglos menores.

### 4.0.0.6

- Añadido el campo NIF a la dirección del bloque Finalizar compra.

### 4.0.0.5

- Arreglos menores.

### 4.0.0.4

- Añadida validación al vuelo.
- Mejora de la seguridad.
- Arreglos menores.

### 4.0.0.3

- Arreglos menores.

### 4.0.0.2

- Arreglos menores.

### 4.0.0.1

- Arreglos menores.

### 4.0.0

- Añadida compatibilidad completa de la validación VIES y EORI al Bloque de Finalizar compra.
- Mejora de rendimiento general.
- Adecuación completa del código a los estándares de seguridad marcadas por WordPress.
- Adición de validación de documentos para nuevos países.
- Arreglos menores.

### 3.2.0.1

- Arreglos menores.

### 3.2.0

- Añadido filtro `apg_nif_add_fields`.
- Mejora de la validación.

### 3.1.0.2

- Arreglos menores.

### 3.1.0.1

- Arreglos menores.

### 3.1.0

- Mejora de la seguridad.
- Mejora el proceso de validación internacional.
- Arreglos menores.

### 3.0.15

- Arreglos menores.

### 3.0.14

- Arreglos menores.

### 3.0.13

- Arreglos menores.

### 3.0.12

- Arreglos menores.

### 3.0.11

- Arreglos menores.

### 3.0.10

- Limita funcionalidades al bloque Finalizar compra.

### 3.0.9

- Arreglos menores.

### 3.0.8

- Arreglos menores.

### 3.0.7

- Arreglos menores.

### 3.0.6

- Arreglos menores.

### 3.0.5

- Arreglos menores.

### 3.0.4

- Mejora de la compatibilidad con plugins de terceros.

### 3.0.3

- Mejora de la compatibilidad con plugins de terceros.

### 3.0.2

- Arreglos menores.

### 3.0.1

- Corregido un error que afecta a versiones anteriores a WooCommerce 8.9.

### 3.0.0

- Añade soporte al bloque Finalizar compra.
- Mejora de la compatibilidad con plugins de terceros.

### 2.1.0.2

- Arreglos menores.

### 2.1.0.1

- Arreglos menores.

### 2.1.0

- Añadida compatibilidad con HPOS.

### 2.0.1

- Arreglos menores.

### 2.0.0

- Añadida opción de validación del número EORI **Actualización patrocinada por [OldWood - Ground, Oil Varnishes & Natural Colours](https://www.oldwood1700.com)**.
- Añadida opción de selección de prioridad del campo NIF/CIF/NIE.
- Añadidos dos filtros para mostrar y personalizar un mensaje de error para el formulario de facturación: `apg_nif_display_error_message` y `apg_nif_error_message`.
- Actualización de captura de pantalla.

### 1.7.4.1

- Actualización de cabecera.
- Actualización de hoja de estilo.
- Actualización de captura de pantalla.

### 1.7.4

- Valida el formulario de envío sólo si se ha activado.
- Valida el número VIES sólo para los países soportados.

### 1.7.3.1

- Indica el formulario correspondiente en la validación del campo.

### 1.7.3

- Añade el campo NIF/CIF/NIE en la búsqueda de pedidos.

### 1.7.2.6

- Arreglos menores.

### 1.7.2.5

- Arreglos menores.

### 1.7.2.4

- Arreglos menores.

### 1.7.2.3

- Añadida compatibilidad con Polylang.

### 1.7.2.2

- Arreglos menores.

### 1.7.2.1

- Arreglos menores.

### 1.7.2

- Arreglo de la validación VIES para Grecia e Irlanda.

### 1.7.1

- Ajuste para hacer compatible la nueva opción con WooCommerce PDF Invoices & Packing Slips.

### 1.7.0

- Ahora puedes quitar los campos teléfono y correo electrónico de la dirección predeterminada.

### 1.6.0

- Mensajes de error personalizables y traducibles con WPML.
- Arreglos menores.

### 1.5.1

- Adición de la exclusión de impuestos en los gastos de envío.

### 1.5.0

- Eliminación de la exclusión de impuestos en los gastos de envío.
- Añadidos los campos teléfono y correo electrónico en las direcciones internacionales.
- Arreglos menores.

### 1.4.2

- Eliminación de doble teléfono y dirección de correo electrónico en la página de Gracias.

### 1.4.1

- Nombre de campo de texto traducible con WPML.

### 1.4.0.2

- Actualización de la plantilla de cuentas de correo electrónico.
- Pequeños arreglos.

### 1.4.0.1

- Pequeños arreglos.

### 1.4.0

- Añadida personalización de la etiqueta y marcador de posición del campo.
- Actualización de captura de pantalla.

### 1.3.0.2

- Pequeños arreglos.
- Eliminados todos los cambios de orden de los campos.

### 1.3.0.1

- Pequeños arreglos.

### 1.3.0

- Añadidos los campos en WooCommerce PDF Invoices & Packing Slips para facturas con direcciones fuera de España.

### 1.2.1.3

- Pequeños arreglos.

### 1.2.1.2

- Añadido mensaje de error y desactivación cuando la clase PHP SoapClient no existe.

### 1.2.1.1

- Añadida compatibilidad con WooCommerce 3.4.

### 1.2.1

- Pequeños arreglos.

### 1.2.0.4

- Eliminación de doble teléfono y dirección de correo electrónico en el correo electrónico de pedido.
- Arreglo de la validación del número CIF.

### 1.2.0.3

- Eliminación de doble teléfono y dirección de correo electrónico en el correo electrónico de pedido.

### 1.2.0.2

- Actualización de cabecera.
- Actualización de hoja de estilo.
- Actualización de captura de pantalla.

### 1.2.0.1

- Arreglo de la validación del número CIF.

### 1.2.0

- Evita la validación del campo NIF/CIF/NIE fuera de España.
- Arreglos menores.

### 1.1.0.6

- Muestra el campo correo en los pedidos creados manualmente en WooCommerce 3.x.
- Imposibilita la validación del campo NIF/CIF/NIE junto con la validación del número VIES.

### 1.1.0.5

- Nombre de campo de texto traducible.

### 1.1.0.4

- Mejora del rendimiento.

### 1.1.0.3

- Arreglo de localización.

### 1.1.0.2

- Mejora de la validación del número VIES.

### 1.1.0.1

- Internacionalización de la validación del número VIES.

### 1.1.0

- Añadida opción de validación del número VIES.

### 1.0.1.3

- Ajuste para optimizar la compatibilidad con WooCommerce 3.0.

### 1.0.1.2

- Soporte para instalaciones multisitio.

### 1.0.1.1

- Muestra todos los campos en los clientes no registrados.

### 1.0.1

- Arreglo del formato de direcciones en los correos electrónicos.
- Arreglo de traducciones faltantes en español.

### 1.0.0

- Muestra el campo correo en los pedidos creados manualmente.
- Muestra el correo electrónico en los datos de cliente.
- Eliminadas todas las clases personalizadas de los campos para mejorar la compatibilidad universal con las plantillas.
- Estructura interna del plugin totalmente reescrita para facilitar su mantenimiento.

### 0.3.0

- Carga del valor del campo NIF/CIF/NIE en los pedidos creados manualmente.

### 0.2.0

- Añadidas nuevas opciones de configuración.
- Actualización de traducción.
- Actualización de captura de pantalla.

### 0.1.0

- Versión inicial.

## Gracias

Gracias a todos los que usáis el plugin, ayudáis a mejorarlo, hacéis donaciones o nos animáis con vuestros comentarios.

Si te resulta útil, puedes apoyar su desarrollo con una [pequeña donación](https://artprojectgroup.es/tienda/donacion).

## Servicios externos

Este plugin se conecta a los siguientes servicios externos:

1. **API de plugins de WordPress.org**: para obtener información del plugin (como la valoración). Envía el slug del plugin al solicitar los datos. Más información: https://wordpress.org/about/privacy/
2. **API de validación VIES/EORI de la Comisión Europea**: para validar números de IVA intracomunitario y EORI. Envía el país y el número de IVA (VIES) o el número EORI. Más información: https://commission.europa.eu/privacy-policy-websites-managed-european-commission_es
3. **API de validación EORI del Gobierno del Reino Unido**: para validar números EORI británicos. Envía el número EORI. Más información: https://www.gov.uk/help/privacy-notice
4. **Registros oficiales de empresas de Noruega (Brønnøysundregistrene), Suiza (registro UID de la Oficina Federal de Estadística) y Tailandia (Revenue Department)**: para comprobar los números de esos países, como EORI y, con «¿Comprobar en registros oficiales?» marcado, como número fiscal. Envía el número, sin el nombre ni la dirección del cliente. Más información: https://data.brreg.no/enhetsregisteret/api/dokumentasjon/en/index.html, https://www.uid.admin.ch/ y https://www.rd.go.th/42535.html
5. **Portales de datos abiertos de Singapur (data.gov.sg), Israel (data.gov.il) y Colombia (datos.gov.co)**: para comprobar los números de empresa de esos países con «¿Comprobar en registros oficiales?» marcado. Envía el número, sin el nombre ni la dirección del cliente. Contiene información del conjunto de entidades de ACRA obtenida de data.gov.sg con la licencia Singapore Open Data Licence 1.0 (https://data.gov.sg/open-data-licence); del Registro de Sociedades del Ministerio de Justicia de Israel publicado en data.gov.il (https://data.gov.il/); y del RUES (Confecámaras) publicado en datos.gov.co con licencia CC BY-SA 4.0 (https://www.datos.gov.co/).
6. **Registros oficiales de empresas de Francia (API Recherche d'entreprises del Gobierno francés, sobre el registro SIRENE del INSEE), Chequia (ARES, Ministerio de Hacienda) y Finlandia (datos abiertos de la Oficina de Patentes y Registros)**: para comprobar los números de empresa de esos países con «¿Comprobar en registros oficiales?» marcado. Envía el número, sin el nombre ni la dirección del cliente. Más información: https://recherche-entreprises.api.gouv.fr/, https://ares.gov.cz/ y https://avoindata.prh.fi/
