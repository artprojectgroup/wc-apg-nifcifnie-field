<?php
/**
 * Reglas fiscales sin dependencias de WordPress: qué país decide la exención de IVA y cómo
 * se buscan huecos y duplicados en una numeración de facturas.
 *
 * Van aparte para poder probarlas en PHP plano (tests/fiscal-test.php).
 *
 * @package WC_APG_NIFCIFNIE_Field
 */

// Igual no deberías poder abrirme.
defined( 'ABSPATH' ) || exit;

/**
 * Devuelve el país de destino con el que se decide la exención de IVA.
 *
 * - Modo `facturacion` (el predeterminado, y lo que el plugin ha hecho siempre): manda el
 *   país de facturación. La regla de que un envío al país de la tienda anula la exención se
 *   aplica después, en los dos modos.
 * - Modo `woocommerce`: el mismo país que usa WooCommerce para calcular los impuestos, según
 *   Ajustes > Impuestos > «Calcular impuestos según». Con «dirección de envío» manda el país
 *   de envío (si el carrito no tiene envío, el de facturación, como hace WooCommerce); con la
 *   recogida local manda el país de la tienda, porque WooCommerce cobra entonces el impuesto
 *   de la tienda; con «dirección de facturación» o «dirección base de la tienda» no cambia
 *   nada respecto al modo `facturacion`.
 *
 * Los bienes digitales no necesitan regla propia: un carrito sin envío no tiene país de
 * envío, y entonces manda el de facturación, que es donde está establecido el cliente.
 *
 * @param string $modo           `facturacion` o `woocommerce`.
 * @param string $calculo_wc     Valor de `woocommerce_tax_based_on`: shipping, billing o base.
 * @param string $pais_factura   ISO2 de facturación.
 * @param string $pais_envio     ISO2 de envío ('' si no hay).
 * @param string $pais_base      ISO2 de la tienda.
 * @param bool   $recogida_local Si el método de envío elegido es una recogida local que
 *                               WooCommerce grava con el impuesto de la tienda.
 * @return string ISO2 en mayúsculas.
 */
function apg_nif_pais_destino_exencion( string $modo, string $calculo_wc, string $pais_factura, string $pais_envio, string $pais_base, bool $recogida_local = false ): string {
	$pais_factura = strtoupper( $pais_factura );
	$pais_envio   = strtoupper( $pais_envio );

	if ( 'woocommerce' !== $modo || 'shipping' !== $calculo_wc ) {
		return $pais_factura;
	}

	if ( $recogida_local ) {
		return strtoupper( $pais_base );
	}

	return '' !== $pais_envio ? $pais_envio : $pais_factura;
}

/**
 * Agrupa números de factura por serie y localiza huecos y duplicados.
 *
 * La serie es lo que rodea a la última tanda de cifras (prefijo y sufijo; si esa tanda es un
 * año que va detrás del número, la anterior) más el año de la factura: muchas tiendas
 * reinician la numeración cada año y, sin el año, un 1 de enero parecería un duplicado. Si la tienda no reinicia, separar por años sólo deja sin revisar
 * el salto de un año al siguiente; nunca inventa un hueco.
 *
 * Sólo se revisa entre el número más bajo y el más alto que aparecen: lo que quede fuera del
 * periodo elegido no se ve y no se da por perdido.
 *
 * @param array<int,array{numero:string,anio:int,pedido:int}> $facturas Facturas del periodo.
 * @return array<string,array{serie:string,anio:int,desde:int,hasta:int,total:int,faltan:int[],duplicados:array<int,int[]>}>
 */
function apg_nif_revisa_numeracion( array $facturas ): array {
	$series = array();

	foreach ( $facturas as $factura ) {
		$numero = trim( (string) $factura['numero'] );
		// Si la última tanda es un año detrás de otra tanda («15/2026», «F-0001-2026»), el
		// número es la tanda anterior: si no, cada factura sería una serie distinta. Salvo
		// que la anterior también parezca un año («2026-2015» es la factura 2015 de 2026).
		$con_anio = preg_match( '/^(.*?)(\d+)(\D+(?:19|20)\d{2}\D*)$/', $numero, $partes )
			&& ! preg_match( '/^(?:19|20)\d{2}$/', $partes[2] );
		if ( ! $con_anio && ! preg_match( '/^(.*?)(\d+)(\D*)$/', $numero, $partes ) ) {
			continue;
		}

		$serie = $partes[1] . '#' . $partes[3];
		$clave = $serie . '|' . (int) $factura['anio'];

		if ( ! isset( $series[ $clave ] ) ) {
			$series[ $clave ] = array(
				'serie'   => $serie,
				'anio'    => (int) $factura['anio'],
				'numeros' => array(),
			);
		}

		$series[ $clave ]['numeros'][ (int) $partes[2] ][] = (int) $factura['pedido'];
	}

	$resultado = array();

	foreach ( $series as $clave => $datos ) {
		$numeros = $datos['numeros'];
		ksort( $numeros );

		$desde      = (int) array_key_first( $numeros );
		$hasta      = (int) array_key_last( $numeros );
		$faltan     = array();
		$duplicados = array();

		// Un hueco enorme (una serie mal detectada, un salto de numeración deliberado) no se
		// recorre número a número: se informa del tramo como dos extremos.
		if ( $hasta - $desde <= 100000 ) {
			for ( $n = $desde; $n <= $hasta; $n++ ) {
				if ( ! isset( $numeros[ $n ] ) ) {
					$faltan[] = $n;
				}
			}
		}

		foreach ( $numeros as $n => $pedidos ) {
			if ( count( $pedidos ) > 1 ) {
				$duplicados[ $n ] = $pedidos;
			}
		}

		$resultado[ $clave ] = array(
			'serie'      => $datos['serie'],
			'anio'       => $datos['anio'],
			'desde'      => $desde,
			'hasta'      => $hasta,
			'total'      => count( $numeros ),
			'faltan'     => $faltan,
			'duplicados' => $duplicados,
		);
	}

	return $resultado;
}

/**
 * Indica si un NIF español corresponde a una persona jurídica o entidad (CIF).
 *
 * Sirve para avisar de un pedido con CIF y sin razón social: una persona física factura con
 * su nombre, una sociedad no.
 *
 * @param string $nif NIF ya limpio, con o sin el prefijo ES.
 * @return bool
 */
function apg_nif_es_nif_de_entidad( string $nif ): bool {
	$nif = preg_replace( '/^ES/', '', strtoupper( $nif ) );

	return (bool) preg_match( '/^[ABCDEFGHJNPQRSUVW]\d{7}[0-9A-J]$/', $nif );
}

/**
 * Convierte a cifras latinas (0-9) las arábigas, las persas y las de ancho completo, y a
 * letras latinas las de ancho completo.
 *
 * Un cliente egipcio puede escribir su número con cifras arábigas y uno japonés o chino
 * con caracteres de ancho completo: la limpieza posterior, que sólo deja A-Z y 0-9, los
 * borraría y el número quedaría mutilado.
 *
 * @param string $texto Número tal como lo escribe el cliente.
 * @return string
 */
function apg_nif_cifras_latinas( string $texto ): string {
	$mapa     = array();
	$caracter = function ( int $codigo ): string {
		return html_entity_decode( '&#' . $codigo . ';', ENT_QUOTES, 'UTF-8' ); // Sin depender de mbstring.
	};
	for ( $i = 0; $i < 10; $i++ ) {
		$mapa[ $caracter( 0x0660 + $i ) ] = (string) $i; // Arábigo-índicas.
		$mapa[ $caracter( 0x06F0 + $i ) ] = (string) $i; // Persas.
		$mapa[ $caracter( 0xFF10 + $i ) ] = (string) $i; // Ancho completo.
	}
	for ( $i = 0; $i < 26; $i++ ) {
		$mapa[ $caracter( 0xFF21 + $i ) ] = chr( 65 + $i ); // Ａ-Ｚ.
		$mapa[ $caracter( 0xFF41 + $i ) ] = chr( 97 + $i ); // ａ-ｚ.
	}

	return strtr( $texto, $mapa );
}

/**
 * Deja un NIF/CIF/NIE/VAT/EORI sólo con los caracteres que puede tener un número fiscal.
 *
 * Conserva letras y cifras de cualquier alfabeto (pasando a latinas las arábigas, persas
 * y de ancho completo), espacios y los separadores habituales (`.`, `-`, `/` y el `&` de
 * los RFC mexicanos). Todo lo demás se quita, incluidos `<`, `>`, comillas y `;`: así ni
 * un número guardado por una versión anterior ni uno escrito a propósito con etiquetas
 * HTML puede llegar a pintarse como marcado (CVE-2026-140027: `< div …` sobrevivía a
 * `wc_clean()` y `wp_kses_post()` lo reconstruía como etiqueta en la pantalla del pedido).
 *
 * Se aplica al guardar y también al leer, porque el valor puede venir de un metadato
 * escrito antes de este arreglo.
 *
 * @param mixed $valor Número tal como llega.
 * @return string
 */
function apg_nif_limpia_numero( $valor ): string {
	if ( ! is_scalar( $valor ) ) {
		return '';
	}

	$valor  = apg_nif_cifras_latinas( wp_strip_all_tags( (string) $valor ) );
	$limpio = preg_replace( '/[^\p{L}\p{N} .\/&+*-]/u', '', $valor );

	// `null` sólo si el texto no es UTF-8 válido: entonces se queda en lo seguro.
	if ( null === $limpio ) {
		$limpio = preg_replace( '/[^A-Za-z0-9 .\/&+*-]/', '', $valor );
	}

	return trim( preg_replace( '/\s+/', ' ', (string) $limpio ) );
}
