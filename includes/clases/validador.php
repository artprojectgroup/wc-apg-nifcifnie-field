<?php
/**
 * Validaciones específicas de identificadores fiscales por país.
 *
 * Proporciona funciones para validar NIF/VAT/CUIT/RUT, usadas por el
 * flujo de checkout del plugin (archivo `pedido.php`). Algunas validaciones
 * implementan algoritmos oficiales con dígitos de control; otras solo
 * verifican el patrón mediante expresiones regulares.
 *
 * @package WC_APG_NIFCIFNIE_Field
 */

// Igual no deberías poder abrirme.
defined( 'ABSPATH' ) || exit;

/**
 * Calcula el resto del ISO 7064 MOD 11,10 (Serbia, Montenegro y afines).
 *
 * @param string $digitos Dígitos, incluido el de control.
 * @return int            Resto: 1 si el número es correcto.
 */
function apg_nif_mod_11_10( string $digitos ): int {
    $control = 5;
    for ( $i = 0, $total = strlen( $digitos ); $i < $total; $i++ ) {
        $control = ( ( ( 0 === $control ? 10 : $control ) * 2 ) % 11 + (int) $digitos[ $i ] ) % 10;
    }

    return $control;
}

/**
 * Calcula el resto módulo 97 de una cadena alfanumérica (A=10...Z=35, +=36, *=37).
 *
 * Se trocea para no desbordar el entero, como en el IBAN.
 *
 * @param string $cadena Cadena a convertir.
 * @return int           Resto de dividir entre 97.
 */
function apg_nif_mod_97( string $cadena ): int {
    $numerico = '';
    for ( $i = 0, $total = strlen( $cadena ); $i < $total; $i++ ) {
        $caracter = $cadena[ $i ];
        if ( ctype_digit( $caracter ) ) {
            $numerico .= $caracter;
        } elseif ( '+' === $caracter ) {
            $numerico .= '36';
        } elseif ( '*' === $caracter ) {
            $numerico .= '37';
        } else {
            $numerico .= (string) ( ord( $caracter ) - 55 );
        }
    }

    $resto = 0;
    foreach ( str_split( $numerico, 7 ) as $tramo ) {
        $resto = (int) ( ( $resto . $tramo ) % 97 );
    }

    return $resto;
}

/**
 * Comprueba si un CUIT argentino es válido (11 dígitos con dígito verificador).
 *
 * Limpia no dígitos, verifica longitud y calcula el dígito de control
 * con los multiplicadores oficiales.
 *
 * @param string $vat CUIT a validar (con o sin separadores).
 * @return bool      true si es válido; false en caso contrario.
 *
 * @see https://github.com/maurozadu/CUIT-Validator/blob/master/libs/cuit_validator.php
 */
function apg_nif_valida_ar( string $vat ): bool {
    // Limpia guiones, espacios y puntos.
    $vat    = preg_replace( '/[^\d]/', '', $vat );
    $len    = strlen( $vat );

    // 1) DNI: 7 u 8 dígitos numéricos (sin checksum)
    if ( $len >= 7 && $len <= 8 && ctype_digit( $vat ) ) {
        return true;
    }

    // 2) CUIT: exactamente 11 dígitos con dígito verificador
    if ( $len !== 11 || ! ctype_digit( $vat ) ) {
        return false;
    }

    // Extrae dígitos y calcula verificador.
    $mult   = array( 5, 4, 3, 2, 7, 6, 5, 4, 3, 2 );
    $suma   = 0;
    for ( $i = 0; $i < 10; $i++ ) {
    $suma   += (int) $vat[ $i ] * $mult[ $i ];
    }
    $resto          = $suma % 11;
    $verificador    = 11 - $resto;
    if ( 11 === $verificador ) {
        $verificador = 0;
    }
    if ( 10 === $verificador ) {
        $verificador = 9;
    }

    return (int) substr( $vat, -1 ) === $verificador;
}

/**
 * Valida un UID/VAT de Austria (ATU-XXXXXXX con checksum).
 *
 * Acepta y limpia el prefijo `ATU`, verifica longitud y calcula el
 * dígito de control con los ponderadores definidos.
 *
 * @param string $vat VAT austríaco (con o sin ATU).
 * @return bool       true si el checksum coincide; false en caso contrario.
 */
function apg_nif_valida_at( string $vat ): bool {
    $vat = strtoupper( preg_replace( '/[^0-9A-Z]/', '', $vat ) );

    // Permitir variantes comunes de entrada: ATUxxxxxxxx, ATxxxxxxxx, Uxxxxxxxx o solo 8 dígitos
    // 1) Elimina prefijo ATU o AT al principio si existe
    $vat = preg_replace( '/^ATU?/', '', $vat );
    // 2) Si aún queda una U inicial (p. ej. "U12345678"), elimínala
    $vat = preg_replace( '/^U/', '', $vat );

    // Deben quedar EXACTAMENTE 8 dígitos
    if ( strlen( $vat ) !== 8 || ! ctype_digit( $vat ) ) {
        return false;
    }

    $check_digit = (int) substr( $vat, -1 );
    $vat_number = substr( $vat, 0, 7 ); // Changed variable name for clarity.

    $multipliers = array( 1, 2, 1, 2, 1, 2, 1 );
    $sum = 0;

    for ( $i = 0; $i < 7; $i++ ) {
        $product = ( int )$vat_number[ $i ] * $multipliers[ $i ];
        if ( $product > 9 ) {
            $product = intdiv( $product, 10 ) + ( $product % 10 );
        }
        $sum += $product;
    }

    $check = ( 10 - ( ( $sum + 4 ) % 10 ) ) % 10;

    return $check === $check_digit;
}

/**
 * Valida un VAT de Bélgica (10 dígitos; permite 0 inicial).
 *
 * Admite entrada de 9 dígitos anteponiendo 0. Comprueba dígito de
 * control con módulo 97.
 *
 * @param string $vat VAT belga.
 * @return bool       true si pasa el control; false si no.
 */
function apg_nif_valida_be( string $vat ): bool {
    $vat    = preg_replace( '/[^0-9]/', '', $vat );
    if ( strlen( $vat ) === 9 ) {
        $vat    = '0' . $vat;
    }
    if ( strlen( $vat ) !== 10 ) {
        return false;
    }

    $num    = (int)substr( $vat, 0, 8 );
    $check  = (int)substr( $vat, 8, 2 );
    return (97 - ($num % 97)) === $check;
}

/**
 * Valida un VAT de Bulgaria.
 *
 * - 9 dígitos (persona jurídica): doble cálculo de módulo 11.
 * - 10 dígitos: EGN, LNCh de extranjero o el resto de sujetos, cada uno con su control.
 *
 * @param string $vat VAT búlgaro.
 * @return bool       true si es válido; false si no.
 */
function apg_nif_valida_bg( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', $vat );

    if ( strlen( $vat ) === 9 ) {
        // Persona jurídica.
        $sum = 0;
        for ( $i = 0; $i < 8; $i++ ) {
            $sum += (int) $vat[ $i ] * ( $i + 1 );
        }
        $check = $sum % 11;
        if ( $check === 10 ) {
            $sum = 0;
            for ( $i = 0; $i < 8; $i++ ) {
                $sum += (int) $vat[ $i ] * ( $i + 3 );
            }
            $check = $sum % 11;
            if ( 10 === $check ) {
                $check = 0;
            }
        }
        return (int) substr( $vat, -1 ) === $check;
    }

    if ( strlen( $vat ) === 10 ) {
        // Con diez cifras hay tres series y basta con que el número cumpla una, como en
        // la especificación de VIES: EGN (búlgaros), LNCh (extranjeros residentes) y el
        // resto de sujetos registrados.
        return apg_nif_valida_bg_egn( $vat ) || apg_nif_valida_bg_lnch( $vat ) || apg_nif_valida_bg_otros( $vat );
    }

    return false;
}

/**
 * Valida un EGN búlgaro: fecha de nacimiento en las seis primeras cifras y módulo 11.
 *
 * El mes lleva sumado 20 para los nacidos en el siglo XIX y 40 para los del XXI.
 *
 * @param string $vat Diez cifras.
 * @return bool       true si la fecha existe y el control cuadra.
 */
function apg_nif_valida_bg_egn( string $vat ): bool {
    $anio = 1900 + (int) substr( $vat, 0, 2 );
    $mes  = (int) substr( $vat, 2, 2 );
    $dia  = (int) substr( $vat, 4, 2 );

    if ( $mes > 40 ) {
        $anio += 100;
        $mes  -= 40;
    } elseif ( $mes > 20 ) {
        $anio -= 100;
        $mes  -= 20;
    }

    if ( ! checkdate( $mes, $dia, $anio ) ) {
        return false;
    }

    $mult = array( 2, 4, 8, 5, 10, 9, 7, 3, 6 );
    $suma = 0;
    for ( $i = 0; $i < 9; $i++ ) {
        $suma += (int) $vat[ $i ] * $mult[ $i ];
    }

    return (int) $vat[9] === $suma % 11 % 10;
}

/**
 * Valida un LNCh búlgaro (número personal de extranjero): módulo 10 ponderado.
 *
 * @param string $vat Diez cifras.
 * @return bool       true si el control cuadra.
 */
function apg_nif_valida_bg_lnch( string $vat ): bool {
    $mult = array( 21, 19, 17, 13, 11, 9, 7, 3, 1 );
    $suma = 0;
    for ( $i = 0; $i < 9; $i++ ) {
        $suma += (int) $vat[ $i ] * $mult[ $i ];
    }

    return (int) $vat[9] === $suma % 10;
}

/**
 * Valida el resto de números búlgaros de diez cifras: módulo 11, sin control 10.
 *
 * @param string $vat Diez cifras.
 * @return bool       true si el control cuadra.
 */
function apg_nif_valida_bg_otros( string $vat ): bool {
    $mult = array( 4, 3, 2, 7, 6, 5, 4, 3, 2 );
    $suma = 0;
    for ( $i = 0; $i < 9; $i++ ) {
        $suma += (int) $vat[ $i ] * $mult[ $i ];
    }

    $control = ( 11 - $suma % 11 ) % 11;

    return 10 !== $control && (int) $vat[9] === $control;
}

/**
 * Valida un UID suizo (CHE123456789) con algoritmo mod 11.
 *
 * @param string $vat VAT suizo.
 * @return bool       true si el dígito de control es correcto; false si no.
 */
function apg_nif_valida_ch( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', $vat );
    if ( strlen( $vat ) !== 9 ) {
        return false;
    }

    $mult   = array( 5, 4, 3, 2, 7, 6, 5, 4 );
    $suma   = 0;
    for ( $i = 0; $i < 8; $i++ ) {
        $suma += (int) $vat[ $i ] * $mult[ $i ];
    }

    $resto = $suma % 11;
    $digito = ( 11 - $resto ) % 11;
    if ( 10 === $digito ) {
        return false; // Dígito 10 no permitido.
    }

    return (int) substr( $vat, -1 ) === $digito;
}

/**
 * Valida un RUT chileno (NNNNNNNN-DV).
 *
 * Limpia separadores, separa dígito verificador y calcula DV con
 * ponderadores 2..7 cíclicos (módulo 11, K=10, 0=11).
 *
 * @param string $vat RUT chileno.
 * @return bool       true si DV coincide; false si no.
 *
 * @see https://gist.github.com/punchi/3a5c44e7aa7ac0609ce9e53365572541
 */
function apg_nif_valida_cl( string $vat ): bool {
    // Eliminar puntos y guión.
    $vat    = strtoupper( preg_replace( '/[^0-9K]/', '', $vat ) );
    if ( strlen( $vat ) < 2 ) {
        return false;
    }

    // Separar número y dígito verificador.
    $dv     = substr( $vat, -1 );
    $numero = substr( $vat, 0, -1 );

    // Validar que solo haya números.
    if ( ! ctype_digit( $numero ) ) {
        return false;
    }

    // Cálculo del dígito verificador.
    $suma   = 0;
    $factor = 2;
    for ( $i = strlen( $numero ) - 1; $i >= 0; $i-- ) {
        $suma   += intval( $numero[$i] ) * $factor;
        $factor = $factor == 7 ? 2 : $factor + 1;
    }

    $resto  = $suma % 11;
    $dvr    = 11 - $resto;

    if ( $dvr == 11 ) {
        $dvr    = '0';
    } elseif ( $dvr == 10 ) {
        $dvr    = 'K';
    } else {
        $dvr    = strval( $dvr );
    }

    return $dvr === $dv;
}

/**
 * Valida VAT chipriota (ocho dígitos y letra de control).
 *
 * Los dígitos de las posiciones pares se traducen por una tabla oficial antes de sumar;
 * el resto módulo 26 da la letra de control.
 *
 * @param string $vat VAT chipriota.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_cy( string $vat ): bool {
    $vat = strtoupper( preg_replace( '/[^0-9A-Z]/', '', $vat ) );
    $vat = preg_replace( '/^CY/', '', $vat );
    if ( strlen( $vat ) !== 9 ) {
        return false;
    }

    $numero = substr( $vat, 0, 8 );
    if ( ! ctype_digit( $numero ) ) {
        return false;
    }

    // Los números que empiezan por 12 no se asignan.
    if ( '12' === substr( $numero, 0, 2 ) ) {
        return false;
    }

    $traduccion = array( 1, 0, 5, 7, 9, 13, 15, 17, 19, 21 );
    $suma       = 0;
    for ( $i = 0; $i < 8; $i++ ) {
        $digito = (int) $numero[ $i ];
        $suma  += ( 0 === $i % 2 ) ? $traduccion[ $digito ] : $digito;
    }

    return substr( $vat, -1 ) === chr( ( $suma % 26 ) + 65 );
}

/**
 * Valida un DIČ/VAT de República Checa.
 *
 * Reglas:
 * - 8 dígitos: checksum con ponderadores decrecientes.
 * - 9 o 10 dígitos: debe ser totalmente numérico.
 *
 * @param string $vat VAT checo.
 * @return bool       true si cumple reglas; false si no.
 */
function apg_nif_valida_cz( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', $vat );
    $length = strlen( $vat );

    if ( $length !== 8 && $length !== 9 && $length !== 10 ) {
        return false;
    }

    if ( $length === 8 ) {
        $sum = 0;
        for ( $i = 0; $i < 7; $i++ ) {
            $sum += (int) $vat[ $i ] * ( 8 - $i );
        }
        $check = 11 - ( $sum % 11 );
        if ( 10 === $check ) {
            $check = 0;
        }
        if ( 11 === $check ) {
            $check = 1;
        }
        return (int) substr( $vat, -1 ) === $check;
    }

    if ( $length === 9 || $length === 10 ) {
        return ctype_digit( $vat );
    }

    return false;
}

/**
 * Valida un USt-IdNr. de Alemania (9 dígitos con algoritmo oficial).
 *
 * Aplica el método de producto/suma iterativo y compara el dígito de control.
 *
 * @param string $vat VAT alemán.
 * @return bool       true si el checksum es correcto; false si no.
 */

function apg_nif_valida_de( string $vat ): bool {
	$vat = preg_replace( '/[^0-9]/', '', $vat );
	if ( strlen( $vat ) !== 9 ) {
		return false;
	}

	$product = 10;
	for ( $i = 0; $i < 8; $i++ ) {
		// Convertir el carácter a un entero restando el valor ASCII de '0'.
		$digit = (int) $vat[ $i ];
		$sum   = ( $digit + $product ) % 10;
		if ( 0 === $sum ) {
			$sum = 10;
		}
		$product = ( 2 * $sum ) % 11;
	}
	$check = 11 - $product;
	if ( 10 === $check ) {
		$check = 0;
	} elseif ( 11 === $check ) {
		$check = 1;
	}

	return (int) substr( $vat, -1 ) === $check;
}

/**
 * Valida un CVR danés (8 dígitos, módulo 11).
 *
 * @param string $vat VAT danés.
 * @return bool       true si cumple módulo 11; false si no.
 */
function apg_nif_valida_dk( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', $vat );
    if ( strlen( $vat ) !== 8 ) {
        return false;
    }

    $mult = array(2, 7, 6, 5, 4, 3, 2, 1);
    $sum = 0;

    for ( $i = 0; $i < 8; $i++ ) {
        $sum += intval( $vat[$i] ) * $mult[$i];
    }

    return ( $sum % 11 ) === 0;
}

/**
 * Valida un KMKR estonio (9 dígitos).
 *
 * Cálculo en dos fases con módulo 11; si el resto es 10 se recalcula.
 *
 * @param string $vat VAT estonio.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_ee( string $vat ): bool {
    // Normaliza: quita separadores, mayúsculas y prefijo EE.
    $vat = strtoupper( $vat );
    $vat = preg_replace( '/[^A-Z0-9]/', '', $vat ?? '' );
    $vat = preg_replace( '/^EE/', '', $vat );

    // Deben quedar exactamente 9 dígitos
    if ( ! preg_match( '/^\d{9}$/', $vat ) ) {
        return false;
    }

    $digits  = array_map( 'intval', str_split( $vat ) );
    $weights = array( 3, 7, 1, 3, 7, 1, 3, 7 );

    $sum = 0;
    for ( $i = 0; $i < 8; $i++ ) {
        $sum += $digits[ $i ] * $weights[ $i ];
    }

    $check = ( 10 - ( $sum % 10 ) ) % 10;
    return $check === $digits[8];
}

/**
 * Valida NIF/CIF/NIE de España.
 *
 * Soporta:
 * - NIF (8 dígitos + letra).
 * - CIF (letra inicial + 7 dígitos + dígito/letra).
 * - NIE (X/Y/Z/T + 7/8 dígitos + letra).
 *
 * @param string $vat Identificador español (con o sin 'ES').
 * @return bool       true si pasa las reglas/dígitos; false si no.
 */
function apg_nif_valida_es( string $vat ): bool {
    $vat_valido = false;
    $vat        = preg_replace( '/[ -,.]/', '', $vat );
    $vat        = str_replace( 'ES', '', $vat );

    $numero = array();
    for ( $i = 0; $i < 9; $i++ ) {
        $numero[ $i ] = substr( $vat, $i, 1 );
    }

    if ( ! preg_match( '/((^[A-Z]{1}[0-9]{7}[A-Z0-9]{1}$|^[T]{1}[A-Z0-9]{8}$)|^[0-9]{8}[A-Z]{1}$)/', $vat ) ) { // No tiene formato válido.
        return false;
    }

    if ( preg_match( '/(^[0-9]{8}[A-Z]{1}$)/', $vat ) ) {
        if ( $numero[8] == substr( 'TRWAGMYFPDXBNJZSQVHLCKE', substr( $vat, 0, 8 ) % 23, 1 ) ) { // NIF válido.
            $vat_valido = true;
        }
    }

    $suma = intval( $numero[2] ) + intval( $numero[4] ) + intval( $numero[6] );
    for ( $i = 1; $i < 8; $i += 2 ) {
        $dig = intval( $numero[ $i ] );
        if ( 2 * $dig >= 10 ) {
            $doble = (string) ( 2 * $dig );
            $suma += intval( substr( $doble, 0, 1 ) ) + intval( substr( $doble, 1, 1 ) );
        } else {
            $suma += 2 * $dig;
        }
    }
    $suma_numero = 10 - ( $suma % 10 );
    if ( 10 === $suma_numero ) {
        $suma_numero = 0;
    }

    if ( preg_match( '/^[KLM]{1}/', $vat ) ) { // NIF de persona física (K, L, M).
        // La letra sale de los siete dígitos, con la tabla del DNI.
        if ( $numero[8] === substr( 'TRWAGMYFPDXBNJZSQVHLCKE', intval( substr( $vat, 1, 7 ) ) % 23, 1 ) ) {
            $vat_valido = true;
        }
    }

    if ( preg_match( '/^[ABCDEFGHJNPQRSUVW]{1}/', $vat ) && isset( $numero[8] ) ) {
        // Control en letra: tabla oficial JABCDEFGHI, en la que el 0 es la J (no el
        // carácter anterior a la A, que es lo que daría chr( 64 + 0 )).
        if ( $numero[8] === substr( 'JABCDEFGHI', $suma_numero, 1 ) || $numero[8] === (string) $suma_numero ) { // CIF válido.
            $vat_valido = true;
        }
    }

    if ( preg_match( '/^[T]{1}[A-Z0-9]{8}$/', $vat ) ) { // NIE válido (T).
        $vat_valido = true;
    }

    if ( preg_match( '/^[XYZ]{1}/', $vat ) ) { // NIE válido (XYZ).
        if ( $numero[8] == substr( 'TRWAGMYFPDXBNJZSQVHLCKE', substr( str_replace( array( 'X', 'Y', 'Z' ), array( '0', '1', '2' ), $vat ), 0, 8 ) % 23, 1 ) ) {
            $vat_valido = true;
        }
    }

    return $vat_valido;
}

/**
 * Valida un VAT británico (número estándar o branch).
 *
 * @param string $vat VAT del Reino Unido.
 * @return bool       true si el checksum coincide; false si no.
 */
function apg_nif_valida_gb( string $vat ): bool {
    $vat = preg_replace( '/[^0-9A-Z]/', '', strtoupper( $vat ) );
    $vat = preg_replace( '/^GB/', '', $vat );

    // Organismos públicos: GD000-GD499 (departamentos) y HA500-HA999 (autoridades sanitarias).
    if ( preg_match( '/^(GD|HA)\d{3}$/', $vat ) ) {
        return true;
    }

    // Nueve dígitos, o doce cuando el número identifica una sucursal.
    if ( ! preg_match( '/^\d{9}(\d{3})?$/', $vat ) ) {
        return false;
    }

    $base = substr( $vat, 0, 9 );

    // El bloque de siete dígitos no puede ser cero.
    if ( 0 === (int) substr( $base, 0, 7 ) ) {
        return false;
    }

    // Suma ponderada de los siete primeros dígitos.
    $pesos = array( 8, 7, 6, 5, 4, 3, 2 );
    $total = 0;
    for ( $i = 0; $i < 7; $i++ ) {
        $total += (int) $base[ $i ] * $pesos[ $i ];
    }

    $control = (int) substr( $base, 7, 2 );

    // HMRC usa dos algoritmos y el número es válido si cumple cualquiera de los dos: el
    // clásico (módulo 97) y el posterior a 2001, que añade 55 antes de la comprobación.
    return ( 0 === ( $total + $control ) % 97 ) || ( 0 === ( $total + $control + 55 ) % 97 );
}

/**
 * Valida un AFM griego (9 dígitos, módulo 11 con potencias de 2).
 *
 * @param string $vat VAT griego.
 * @return bool       true si el dígito final cuadra; false si no.
 */
function apg_nif_valida_gr( string $vat ): bool {
	$vat = preg_replace( '/[^0-9]/', '', $vat );
	if ( strlen( $vat ) !== 9 ) {
		return false;
	}
    
	$suma = 0;
	for ( $i = 0; $i < 8; $i++ ) {
		$suma += intval( $vat[ $i ] ) * pow( 2, 8 - $i );
	}
    
	return intval( substr( $vat, -1 ) ) === ( $suma % 11 ) % 10;
}

/**
 * Valida un ALV/Arvonlisävero finlandés (8 dígitos, módulo 11).
 *
 * @param string $vat VAT finlandés.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_fi( string $vat ): bool {
    $vat    = preg_replace( '/[^0-9]/', '', $vat );
    if ( strlen( $vat ) !== 8 ) {
        return false;
    }

    $mult = array( 7, 9, 10, 5, 8, 4, 2 );
    $suma = 0;
    for ( $i = 0; $i < 7; $i++ ) {
        $suma += intval( $vat[ $i ] ) * $mult[ $i ];
    }
    $resto = $suma % 11;
	if ( 0 === $resto ) {
		$control = 0;
	} elseif ( 1 === $resto ) {
		return false;
	} else {
		$control = 11 - $resto;
	}
    
	return $control === intval( substr( $vat, -1 ) );
}

/**
 * Valida TVA francés (once caracteres: clave de control y SIREN).
 *
 * La clave numérica cumple el módulo 97 clásico; los números asignados desde 2001 llevan
 * clave alfanumérica, sin la I ni la O, con su propia comprobación módulo 11.
 *
 * @param string $vat TVA francés.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_fr( string $vat ): bool {
    $vat = strtoupper( preg_replace( '/[^A-Z0-9]/', '', $vat ) );
    $vat = preg_replace( '/^FR/', '', $vat );

    if ( 11 !== strlen( $vat ) ) {
        return false;
    }

    $alfabeto = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $primero  = strpos( $alfabeto, $vat[0] );
    $segundo  = strpos( $alfabeto, $vat[1] );
    $siren    = substr( $vat, 2 );
    if ( false === $primero || false === $segundo || ! ctype_digit( $siren ) ) {
        return false;
    }

    // Clave numérica: los dos primeros dígitos son (SIREN * 100 + 12) módulo 97.
    if ( ctype_digit( substr( $vat, 0, 2 ) ) ) {
        return (int) substr( $vat, 0, 2 ) === ( 12 + 3 * ( (int) $siren % 97 ) ) % 97;
    }

    // Clave alfanumérica.
    $clave = ctype_digit( $vat[0] ) ? ( $primero * 24 + $segundo - 10 ) : ( $primero * 34 + $segundo - 100 );

    return ( ( (int) $siren + 1 + intdiv( $clave, 11 ) ) % 11 ) === ( $clave % 11 );
}

/**
 * Valida un OIB croata (11 dígitos; algoritmo ISO 7064 mod 11,10).
 *
 * @param string $vat VAT croata.
 * @return bool       true si el dígito verificador coincide; false si no.
 */
function apg_nif_valida_hr( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', $vat );
    if ( strlen( $vat ) !== 11 ) {
        return false;
    }

    $product = 10;
    for ( $i = 0; $i < 10; $i++ ) {
        $sum = ( ( int )$vat[ $i ] + $product ) % 10;
        $sum = ( $sum === 0 ) ? 10 : $sum;
        $product = ( 2 * $sum ) % 11;
    }
    $check = ( 11 - $product ) % 10;

    return (int) substr( $vat, -1 ) === $check;
}

/**
 * Valida un adószám húngaro (8 dígitos, pesos {9,7,3,1,9,7,3}).
 *
 * @param string $vat VAT húngaro.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_hu( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', $vat );
    $len = strlen( $vat );

    // VIES: 8 dígitos (7 base + dígito de control)
    if ( 8 === $len ) {
        $weights = array( 9, 7, 3, 1, 9, 7, 3 );
        $sum = 0;
        for ( $i = 0; $i < 7; $i++ ) {
            $sum += intval( $vat[ $i ] ) * $weights[ $i ];
        }
        $check = ( 10 - ( $sum % 10 ) ) % 10;
        return intval( substr( $vat, -1 ) ) === $check;
    }

    // Adószám completo: 11 dígitos (8 base + check + 2 sufijos territorio/tipo)
    if ( 11 === $len ) {
        $weights = array( 9, 7, 3, 1, 9, 7, 3, 1 );
        $sum = 0;
        for ( $i = 0; $i < 8; $i++ ) {
            $sum += intval( $vat[ $i ] ) * $weights[ $i ];
        }
        $check = $sum % 10;
        if ( intval( $vat[7] ) !== $check ) {
            return false;
        }
        // No comprobamos los 2 últimos (códigos internos), estructura ya es válida
        return true;
    }

    return false; // 9 dígitos (u otros) no válidos
}

/**
 * Valida VAT irlandés (ocho o nueve caracteres con letra de control módulo 23).
 *
 * Hay dos formas: la moderna, con siete dígitos y una o dos letras al final, y la antigua,
 * con una letra o los signos + y * en segunda posición.
 *
 * @param string $vat VAT irlandés.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_ie( string $vat ): bool {
    $vat = strtoupper( preg_replace( '/[^A-Z0-9+*]/', '', $vat ) );
    $vat = preg_replace( '/^IE/', '', $vat );

    $largo = strlen( $vat );
    if ( 8 !== $largo && 9 !== $largo ) {
        return false;
    }

    // Primer carácter y posiciones tercera a séptima, dígitos.
    if ( ! ctype_digit( $vat[0] ) || ! ctype_digit( substr( $vat, 2, 5 ) ) ) {
        return false;
    }

    // Las letras finales deben pertenecer al alfabeto de control.
    $alfabeto = 'WABCDEFGHIJKLMNOPQRSTUV';
    for ( $i = 7; $i < $largo; $i++ ) {
        if ( false === strpos( $alfabeto, $vat[ $i ] ) ) {
            return false;
        }
    }

    if ( ctype_digit( substr( $vat, 0, 7 ) ) ) {
        // Forma moderna: la segunda letra, si está, entra en el cálculo.
        $base  = substr( $vat, 0, 7 );
        $extra = substr( $vat, 8 );
    } elseif ( preg_match( '/^[A-Z+*]$/', $vat[1] ) ) {
        // Forma antigua: el primer dígito pasa al final y la segunda posición se ignora.
        $base  = substr( $vat, 2, 5 ) . $vat[0];
        $extra = '';
    } else {
        return false;
    }

    $base = str_pad( $base, 7, '0', STR_PAD_LEFT );
    $suma = 0;
    for ( $i = 0; $i < 7; $i++ ) {
        $suma += ( 8 - $i ) * (int) $base[ $i ];
    }
    if ( '' !== $extra ) {
        $suma += 9 * strpos( $alfabeto, $extra );
    }

    return $vat[7] === $alfabeto[ $suma % 23 ];
}

/**
 * Valida un Codice Fiscale italiano (16 caracteres) con letra de control.
 *
 * @param string $vat Identificador italiano sin separadores.
 * @return bool       true si el formato básico y la letra de control coinciden.
 */
function apg_nif_valida_it_codice_fiscale( string $vat ): bool {
    $vat = strtoupper( preg_replace( '/[^A-Z0-9]/', '', $vat ) );
    if ( ! preg_match( '/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/', $vat ) ) {
        return false;
    }

    $impares = array(
        '0' => 1,  '1' => 0,  '2' => 5,  '3' => 7,  '4' => 9,  '5' => 13, '6' => 15, '7' => 17, '8' => 19, '9' => 21,
        'A' => 1,  'B' => 0,  'C' => 5,  'D' => 7,  'E' => 9,  'F' => 13, 'G' => 15, 'H' => 17, 'I' => 19, 'J' => 21,
        'K' => 2,  'L' => 4,  'M' => 18, 'N' => 20, 'O' => 11, 'P' => 3,  'Q' => 6,  'R' => 8,  'S' => 12, 'T' => 14,
        'U' => 16, 'V' => 10, 'W' => 22, 'X' => 25, 'Y' => 24, 'Z' => 23,
    );
    $pares = array(
        '0' => 0,  '1' => 1,  '2' => 2,  '3' => 3,  '4' => 4,  '5' => 5,  '6' => 6,  '7' => 7,  '8' => 8,  '9' => 9,
        'A' => 0,  'B' => 1,  'C' => 2,  'D' => 3,  'E' => 4,  'F' => 5,  'G' => 6,  'H' => 7,  'I' => 8,  'J' => 9,
        'K' => 10, 'L' => 11, 'M' => 12, 'N' => 13, 'O' => 14, 'P' => 15, 'Q' => 16, 'R' => 17, 'S' => 18, 'T' => 19,
        'U' => 20, 'V' => 21, 'W' => 22, 'X' => 23, 'Y' => 24, 'Z' => 25,
    );

    $suma = 0;
    for ( $i = 0; $i < 15; $i++ ) {
        $caracter = $vat[ $i ];
        $suma += ( 0 === $i % 2 ) ? $impares[ $caracter ] : $pares[ $caracter ];
    }

    $control = chr( 65 + ( $suma % 26 ) );
    return substr( $vat, -1 ) === $control;
}

/**
 * Valida un identificador italiano:
 * - Partita IVA (11 dígitos, algoritmo tipo Luhn).
 * - Codice Fiscale (16 caracteres con letra de control).
 *
 * @param string $vat Identificador italiano.
 * @return bool       true si coincide alguno de los formatos soportados.
 */
function apg_nif_valida_it( string $vat ): bool {
    $vat_alnum = strtoupper( preg_replace( '/[^A-Z0-9]/', '', $vat ) );
    $vat_alnum = preg_replace( '/^IT/', '', $vat_alnum );
    if ( strlen( $vat_alnum ) === 16 ) {
        return apg_nif_valida_it_codice_fiscale( $vat_alnum );
    }

    $vat = preg_replace( '/[^0-9]/', '', $vat_alnum );
	if ( strlen( $vat ) !== 11 ) {
		return false;
	}

	$suma = 0;
	for ( $i = 0; $i < 10; $i++ ) {
		$n = (int) $vat[ $i ];
		if ( $i % 2 === 0 ) {
			$suma += $n;
		} else {
			$n *= 2;
			if ( $n > 9 ) {
				$n -= 9;
			}
			$suma += $n;
		}
	}
	$check = ( 10 - ( $suma % 10 ) ) % 10;

    return (int) substr( $vat, -1 ) === $check;
}

/**
 * Valida PVM lituano (nueve o doce dígitos, módulo 11 con dos juegos de ponderadores).
 *
 * @param string $vat PVM.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_lt( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', $vat );
    $largo = strlen( $vat );

    if ( 9 !== $largo && 12 !== $largo ) {
        return false;
    }

    // En los números de doce dígitos la posición once siempre es un 1.
    if ( 12 === $largo && '1' !== $vat[10] ) {
        return false;
    }

    $digitos = $largo - 1;
    $suma    = 0;
    for ( $i = 0; $i < $digitos; $i++ ) {
        $suma += ( 1 + $i % 9 ) * intval( $vat[ $i ] );
    }

    $check = $suma % 11;
    if ( 10 === $check ) {
        $suma = 0;
        for ( $i = 0; $i < $digitos; $i++ ) {
            $suma += ( 1 + ( $i + 2 ) % 9 ) * intval( $vat[ $i ] );
        }
        $check = $suma % 11 % 10;
    }

    return intval( substr( $vat, -1 ) ) === $check;
}

/**
 * Valida VAT de Luxemburgo (8 dígitos; módulo 89).
 *
 * @param string $vat VAT luxemburgués.
 * @return bool       true si (num % 89) coincide; false si no.
 */
function apg_nif_valida_lu( string $vat ): bool {
	$vat = preg_replace( '/[^0-9]/', '', $vat );
	if ( strlen( $vat ) !== 8 ) {
		return false;
	}
    
	$num = intval( substr( $vat, 0, 6 ) );
	$check = intval( substr( $vat, -2 ) );
    
	return ( $num % 89 ) === $check;
}

/**
 * Valida PVN letón (once dígitos).
 *
 * Las personas jurídicas empiezan por un dígito mayor que 3 y se comprueban con una suma
 * ponderada; las físicas usan su código personal, con fecha de nacimiento y dígito de control.
 *
 * @param string $vat PVN.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_lv( string $vat ): bool {
	$vat = preg_replace( '/[^0-9]/', '', $vat );
	if ( strlen( $vat ) !== 11 ) {
		return false;
	}

	// Personas jurídicas.
	if ( $vat[0] > '3' ) {
		$mult = array( 9, 1, 4, 8, 3, 10, 2, 5, 7, 6, 1 );
		$suma = 0;
		for ( $i = 0; $i < 11; $i++ ) {
			$suma += $mult[ $i ] * intval( $vat[ $i ] );
		}

		return 3 === $suma % 11;
	}

	// Personas físicas: los códigos que empiezan por 32 no llevan fecha.
	if ( '32' !== substr( $vat, 0, 2 ) ) {
		$dia  = (int) substr( $vat, 0, 2 );
		$mes  = (int) substr( $vat, 2, 2 );
		$anio = 1800 + ( (int) $vat[6] ) * 100 + (int) substr( $vat, 4, 2 );
		if ( ! checkdate( $mes, $dia, $anio ) ) {
			return false;
		}
	}

	$mult = array( 10, 5, 8, 4, 2, 1, 6, 3, 7, 9 );
	$suma = 1;
	for ( $i = 0; $i < 10; $i++ ) {
		$suma += $mult[ $i ] * intval( $vat[ $i ] );
	}

	return intval( $vat[10] ) === $suma % 11 % 10;
}

/**
 * Valida VAT maltés (ocho dígitos, módulo 37).
 *
 * @param string $vat VAT maltés.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_mt( string $vat ): bool {
	$vat = preg_replace( '/[^0-9]/', '', preg_replace( '/^MT/', '', strtoupper( $vat ) ) );
	if ( strlen( $vat ) !== 8 || '0' === $vat[0] ) {
		return false;
	}

	// La suma ponderada de los ocho dígitos, el último incluido, es múltiplo de 37.
	$mult = array( 3, 4, 6, 7, 8, 9, 10, 1 );
	$suma = 0;
	for ( $i = 0; $i < 8; $i++ ) {
		$suma += intval( $vat[ $i ] ) * $mult[ $i ];
	}

	return 0 === $suma % 37;
}

/**
 * Valida VAT de Países Bajos (nueve caracteres, la letra B y el subnúmero).
 *
 * Hay dos juegos de números en circulación y basta con que el número cumpla uno:
 * los antiguos derivan del número de identificación personal y cumplen el módulo 11
 * («elfproef»); los asignados desde 2020 se generan sin esa relación, pueden llevar letras
 * y los signos + y *, y se comprueban con un módulo 97 sobre el número con el prefijo NL.
 *
 * @param string $vat VAT neerlandés (con sufijo Bxx).
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_nl( string $vat ): bool {
    $vat = strtoupper( preg_replace( '/[^A-Z0-9+*]/', '', $vat ) );
    $vat = preg_replace( '/^NL/', '', $vat );

    if ( ! preg_match( '/^[A-Z0-9+*]{9}B\d{2}$/', $vat ) ) {
        return false;
    }

    // El subnúmero que sigue a la B empieza en 01.
    if ( '00' === substr( $vat, -2 ) ) {
        return false;
    }

    $bloque = substr( $vat, 0, 9 );

    // Números antiguos: módulo 11 sobre los nueve dígitos.
    if ( ctype_digit( $bloque ) ) {
        if ( '000000000' === $bloque ) {
            return false;
        }

        $suma = 0;
        for ( $i = 0; $i < 8; $i++ ) {
            $suma += ( 9 - $i ) * (int) $bloque[ $i ];
        }

        $resto = $suma % 11;
        if ( 10 !== $resto && (int) $bloque[8] === $resto ) {
            return true;
        }
    }

    // btw-id asignado desde 2020: módulo 97, como el IBAN.
    return 1 === apg_nif_mod_97( 'NL' . $vat );
}

/**
 * Valida MVA noruego (9 dígitos, mod 11; puede llevar sufijo MVA).
 *
 * @param string $vat VAT noruego.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_no( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', $vat );
    if ( strlen( $vat ) !== 9 ) {
        return false;
    }

    $weights = array( 3, 2, 7, 6, 5, 4, 3, 2 );
    $sum = 0;
    for ( $i = 0; $i < 8; $i++ ) {
        $sum += (int) $vat[ $i ] * $weights[ $i ];
    }

    $check = 11 - ( $sum % 11 );
    if ( 11 === $check ) {
        $check = 0;
    }
    if ( 10 === $check ) {
        return false; // 10 no es un dígito de control válido.
    }

    return (int) substr( $vat, -1 ) === $check;
}

/**
 * Valida NIP polaco (10 dígitos; pesos y módulo 11).
 *
 * @param string $vat VAT polaco.
 * @return bool       true si el dígito de control coincide; false si no.
 */
function apg_nif_valida_pl( string $vat ): bool {
	$vat = preg_replace( '/[^0-9]/', '', $vat );
	if ( strlen( $vat ) !== 10 ) {
		return false;
	}

	$mult = array(6, 5, 7, 2, 3, 4, 5, 6, 7);
	$suma = 0;
	for ( $i = 0; $i < 9; $i++ ) {
		$suma += intval( $vat[$i] ) * $mult[$i];
	}

	$check = $suma % 11;
	if ( $check === 10 ) {
		return false;
	}

	return intval( substr( $vat, -1 ) ) === $check;
}

/**
 * Valida NIF portugués (nueve dígitos, módulo 11).
 *
 * @param string $vat NIF portugués.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_pt( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', preg_replace( '/^PT/', '', strtoupper( $vat ) ) );

    // Cualquier inicial de 1 a 9: las series en uso incluyen la 4 y la 7.
    if ( ! preg_match( '/^[1-9][0-9]{8}$/', $vat ) ) {
        return false;
    }

    $suma = 0;
    for ( $i = 0; $i < 8; $i++ ) {
        $suma += intval( $vat[ $i ] ) * ( 9 - $i );
    }

    $resto  = $suma % 11;
    $digito = ( $resto < 2 ) ? 0 : 11 - $resto;

    return intval( substr( $vat, -1 ) ) === $digito;
}

/**
 * Valida CF rumano: CUI de empresa (2-10 dígitos) o CNP de particular (13 dígitos).
 *
 * @param string $vat CF rumano.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_ro( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', $vat );
    $length = strlen( $vat );

    // CNP de persona física.
    if ( 13 === $length ) {
        if ( '0' === $vat[0] ) {
            return false;
        }

        $mes = (int) substr( $vat, 3, 2 );
        $dia = (int) substr( $vat, 5, 2 );
        if ( $mes < 1 || $mes > 12 || $dia < 1 || $dia > 31 ) {
            return false;
        }

        $mult = array( 2, 7, 9, 1, 4, 6, 3, 5, 8, 2, 7, 9 );
        $sum  = 0;
        for ( $i = 0; $i < 12; $i++ ) {
            $sum += (int) $vat[ $i ] * $mult[ $i ];
        }

        $check = $sum % 11;
        if ( 10 === $check ) {
            $check = 1;
        }

        return (int) $vat[12] === $check;
    }

    if ( $length < 2 || $length > 10 ) {
        return false;
    }

    $vat = str_pad( $vat, 10, '0', STR_PAD_LEFT );
    $mult = array( 7, 5, 3, 2, 1, 7, 5, 3, 2 );
    $sum = 0;

    for ( $i = 0; $i < 9; $i++ ) {
        $sum += ( int )$vat[ $i ] * $mult[ $i ];
    }

    $check = ( $sum * 10 ) % 11;
    if ( 10 === $check ) {
        $check = 0;
    }

    return (int) substr( $vat, -1 ) === $check;
}

/**
 * Valida PIB serbio (nueve dígitos, ISO 7064 MOD 11,10).
 *
 * @param string $vat PIB.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_rs( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', preg_replace( '/^RS/', '', strtoupper( $vat ) ) );
    if ( strlen( $vat ) !== 9 ) {
        return false;
    }

    return 1 === apg_nif_mod_11_10( $vat );
}

/**
 * Valida VAT sueco (doce dígitos: número de organización y sufijo de registro).
 *
 * @param string $vat VAT sueco.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_se( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', $vat );
	if ( strlen( $vat ) !== 12 ) {
		return false;
	}

	// El sufijo numera cada registro de IVA del titular: del 01 al 94.
	$sufijo = (int) substr( $vat, -2 );
	if ( $sufijo < 1 || $sufijo > 94 ) {
		return false;
	}

	$num = substr( $vat, 0, 10 );
	$suma = 0;
	for ( $i = 0; $i < 10; $i++ ) {
		$tmp = intval( $num[ $i ] ) * ( ( $i % 2 ) ? 1 : 2 );
		if ( $tmp > 9 ) {
			$tmp -= 9;
		}
		$suma += $tmp;
	}
    
    return ( $suma % 10 ) === 0;
}

/**
 * Valida VAT eslovaco (ocho dígitos, módulo 11).
 *
 * @param string $vat VAT eslovaco.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_si( string $vat ): bool {
	$vat = preg_replace( '/[^0-9]/', '', preg_replace( '/^SI/', '', strtoupper( $vat ) ) );
	if ( strlen( $vat ) !== 8 || '0' === $vat[0] ) {
		return false;
	}

	$mult = array(8, 7, 6, 5, 4, 3, 2);
	$suma = 0;
	for ( $i = 0; $i < 7; $i++ ) {
		$suma += intval( $vat[$i] ) * $mult[$i];
	}

	// Resto 1 da control 10, que se escribe como 0; resto 0 daría 11, que no se asigna.
	$check = 11 - ( $suma % 11 );
	if ( 10 === $check ) {
		$check = 0;
	} elseif ( 11 === $check ) {
		return false;
	}

	return intval( substr( $vat, -1 ) ) === $check;
}

/**
 * Valida VAT eslovaco (10 dígitos; divisible por 11).
 *
 * @param string $vat VAT eslovaco.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_sk( string $vat ): bool {
	$vat = preg_replace( '/[^0-9]/', '', $vat );
	if ( strlen( $vat ) !== 10 ) {
		return false;
	}

	return intval( $vat ) % 11 === 0;
}

/**
 * Valida un identificador fiscal de Islandia.
 *
 * Acepta dos formatos:
 * - VSK (número de IVA): 5 o 6 dígitos, sin dígito de control.
 * - Kennitala (número de identidad): 10 dígitos, con dígito de control en la novena
 *   posición (módulo 11 con los ponderadores 3, 2, 7, 6, 5, 4, 3, 2).
 *
 * @param string $vat Identificador islandés.
 * @return bool       true si es válido; false en caso contrario.
 */
function apg_nif_valida_is( string $vat ): bool {
	$vat = preg_replace( '/[^0-9]/', '', preg_replace( '/^IS/', '', strtoupper( $vat ) ) );

	// Número de IVA: sin dígito de control que comprobar.
	if ( preg_match( '/^\d{5,6}$/', $vat ) ) {
		return true;
	}

	if ( ! preg_match( '/^\d{10}$/', $vat ) ) {
		return false;
	}

	$ponderadores = array( 3, 2, 7, 6, 5, 4, 3, 2 );
	$suma         = 0;
	for ( $i = 0; $i < 8; $i++ ) {
		$suma += (int) $vat[ $i ] * $ponderadores[ $i ];
	}

	$resto   = $suma % 11;
	$control = ( 0 === $resto ) ? 0 : 11 - $resto;

	// El 10 no puede representarse en una sola posición.
	if ( 10 === $control ) {
		return false;
	}

	return $control === (int) $vat[8];
}

/**
 * Valida CNPJ (empresa) o CPF (particular) brasileños, módulo 11.
 *
 * El CNPJ admite letras desde 2026: cada carácter vale su código ASCII menos 48.
 *
 * @param string $vat CNPJ o CPF.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_br( string $vat ): bool {
	$vat = preg_replace( '/[^0-9A-Z]/', '', preg_replace( '/^BR/', '', strtoupper( $vat ) ) );

	if ( preg_match( '/^(.)\1+$/', $vat ) ) {
		return false;
	}

	/**
	 * Calcula un dígito verificador por módulo 11.
	 *
	 * @param string            $base          Caracteres sobre los que se calcula.
	 * @param array<int,int>    $ponderadores  Ponderadores en el mismo orden.
	 * @return int                             Dígito verificador.
	 */
	$digito = function ( string $base, array $ponderadores ): int {
		$suma = 0;
		for ( $i = 0, $total = strlen( $base ); $i < $total; $i++ ) {
			$suma += ( ord( $base[ $i ] ) - 48 ) * $ponderadores[ $i ];
		}
		$resto = $suma % 11;

		return ( $resto < 2 ) ? 0 : 11 - $resto;
	};

	// CNPJ: doce caracteres alfanuméricos y dos dígitos de control.
	if ( preg_match( '/^[0-9A-Z]{12}\d{2}$/', $vat ) ) {
		$primero  = $digito( substr( $vat, 0, 12 ), array( 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2 ) );
		$segundo  = $digito( substr( $vat, 0, 13 ), array( 6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2 ) );

		return $primero === (int) $vat[12] && $segundo === (int) $vat[13];
	}

	// CPF: once dígitos.
	if ( preg_match( '/^\d{11}$/', $vat ) ) {
		$primero = $digito( substr( $vat, 0, 9 ), array( 10, 9, 8, 7, 6, 5, 4, 3, 2 ) );
		$segundo = $digito( substr( $vat, 0, 10 ), array( 11, 10, 9, 8, 7, 6, 5, 4, 3, 2 ) );

		return $primero === (int) $vat[9] && $segundo === (int) $vat[10];
	}

	return false;
}

/**
 * Valida un RUC de Perú (11 dígitos, módulo 11).
 *
 * @param string $vat RUC peruano.
 * @return bool       true si el dígito verificador cuadra.
 */
function apg_nif_valida_pe( string $vat ): bool {
	$vat = preg_replace( '/[^0-9]/', '', preg_replace( '/^PE/', '', strtoupper( $vat ) ) );

	if ( ! preg_match( '/^\d{11}$/', $vat ) ) {
		return false;
	}

	$ponderadores = array( 5, 4, 3, 2, 7, 6, 5, 4, 3, 2 );
	$suma         = 0;
	for ( $i = 0; $i < 10; $i++ ) {
		$suma += (int) $vat[ $i ] * $ponderadores[ $i ];
	}

	$control = 11 - ( $suma % 11 );
	if ( $control >= 10 ) {
		$control -= 10;
	}

	return $control === (int) $vat[10];
}

/**
 * Valida un NIT de Colombia (módulo 11 con ponderadores primos).
 *
 * @param string $vat NIT con su dígito de verificación al final.
 * @return bool       true si el dígito de verificación cuadra.
 */
function apg_nif_valida_co( string $vat ): bool {
	$vat = preg_replace( '/[^0-9]/', '', preg_replace( '/^CO/', '', strtoupper( $vat ) ) );

	if ( ! preg_match( '/^\d{9,16}$/', $vat ) ) {
		return false;
	}

	$primos   = array( 3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71 );
	$base     = strrev( substr( $vat, 0, -1 ) );
	$esperado = (int) substr( $vat, -1 );
	$suma     = 0;

	for ( $i = 0, $total = strlen( $base ); $i < $total; $i++ ) {
		$suma += (int) $base[ $i ] * $primos[ $i ];
	}

	$resto = $suma % 11;

	return ( ( $resto < 2 ) ? $resto : 11 - $resto ) === $esperado;
}

/**
 * Valida un RUT de Uruguay (12 dígitos, módulo 11).
 *
 * @param string $vat RUT uruguayo.
 * @return bool       true si el dígito verificador cuadra.
 */
function apg_nif_valida_uy( string $vat ): bool {
	$vat = preg_replace( '/[^0-9]/', '', preg_replace( '/^UY/', '', strtoupper( $vat ) ) );

	if ( ! preg_match( '/^\d{12}$/', $vat ) ) {
		return false;
	}

	$ponderadores = array( 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2 );
	$suma         = 0;
	for ( $i = 0; $i < 11; $i++ ) {
		$suma += (int) $vat[ $i ] * $ponderadores[ $i ];
	}

	$resto   = $suma % 11;
	$control = ( 0 === $resto ) ? 0 : 11 - $resto;

	if ( 10 === $control ) {
		return false;
	}

	return $control === (int) $vat[11];
}

/**
 * Valida la estructura de un RFC de México.
 *
 * Comprueba el patrón (3 letras para empresas o 4 para personas físicas, la fecha de
 * constitución o nacimiento y la homoclave) y que la fecha sea real. No se comprueba el
 * dígito verificador: su cálculo depende de tablas de conversión con casos especiales y
 * un error ahí rechazaría RFC válidos, que es peor que no comprobarlo.
 *
 * @param string $vat RFC mexicano.
 * @return bool       true si la estructura y la fecha son correctas.
 */
function apg_nif_valida_mx( string $vat ): bool {
	$vat = strtoupper( preg_replace( '/[^A-Z0-9&Ñ]/i', '', $vat ) );

	if ( ! preg_match( '/^([A-ZÑ&]{3,4})(\d{6})([A-Z0-9]{3})$/', $vat, $partes ) ) {
		return false;
	}

	$fecha = $partes[2];
	$anio  = (int) substr( $fecha, 0, 2 );
	$mes   = (int) substr( $fecha, 2, 2 );
	$dia   = (int) substr( $fecha, 4, 2 );

	if ( $mes < 1 || $mes > 12 ) {
		return false;
	}

	// Se prueban los dos siglos posibles, porque el año va con dos cifras.
	return checkdate( $mes, $dia, 1900 + $anio ) || checkdate( $mes, $dia, 2000 + $anio );
}

/**
 * Valida NIPT albanés (letra A-M, ocho dígitos y letra).
 *
 * No tiene dígito de control.
 *
 * @param string $vat NIPT.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_al( string $vat ): bool {
    $vat = strtoupper( preg_replace( '/[^A-Z0-9]/', '', $vat ) );
    $vat = preg_replace( '/^AL/', '', $vat );

    return (bool) preg_match( '/^[A-M]\d{8}[A-Z]$/', $vat );
}

/**
 * Valida NRT andorrano (letra, seis dígitos y letra).
 *
 * La letra inicial indica el tipo de obligado tributario; no hay dígito de control.
 *
 * @param string $vat NRT.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_ad( string $vat ): bool {
    $vat = strtoupper( preg_replace( '/[^A-Z0-9]/', '', $vat ) );
    $vat = preg_replace( '/^AD/', '', $vat );

    return (bool) preg_match( '/^[ACDEFGLOPU]\d{6}[A-Z]$/', $vat );
}

/**
 * Valida UNP bielorruso (nueve caracteres con dígito de control módulo 11).
 *
 * Los dos primeros caracteres pueden ser letras de la región; el resto, dígitos.
 *
 * @param string $vat UNP.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_by( string $vat ): bool {
    $vat = strtoupper( preg_replace( '/[^A-Z0-9]/', '', $vat ) );
    $vat = preg_replace( '/^(BY|UNP)/', '', $vat );

    if ( 9 !== strlen( $vat ) || ! ctype_digit( substr( $vat, 2 ) ) ) {
        return false;
    }

    $regiones = 'ABCEHKMOPT';
    if ( false === strpos( '1234567ABCEHKM', $vat[0] ) ) {
        return false;
    }

    // El segundo carácter, si es letra, se convierte en su posición dentro de las regiones.
    $base = $vat;
    if ( ! ctype_digit( substr( $vat, 0, 2 ) ) ) {
        $posicion = strpos( $regiones, $vat[1] );
        if ( false === $posicion ) {
            return false;
        }
        $base = $vat[0] . $posicion . substr( $vat, 2 );
    }

    $alfabeto = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $mult     = array( 29, 23, 19, 17, 13, 7, 5, 3 );
    $suma     = 0;
    for ( $i = 0; $i < 8; $i++ ) {
        $valor = strpos( $alfabeto, $base[ $i ] );
        if ( false === $valor ) {
            return false;
        }
        $suma += $mult[ $i ] * $valor;
    }

    $control = $suma % 11;

    return $control < 10 && (int) $vat[8] === $control;
}

/**
 * Valida IDNO moldavo (trece dígitos con dígito de control).
 *
 * @param string $vat IDNO.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_md( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', preg_replace( '/^MD/', '', strtoupper( $vat ) ) );
    if ( 13 !== strlen( $vat ) ) {
        return false;
    }

    $mult = array( 7, 3, 1, 7, 3, 1, 7, 3, 1, 7, 3, 1 );
    $suma = 0;
    for ( $i = 0; $i < 12; $i++ ) {
        $suma += $mult[ $i ] * (int) $vat[ $i ];
    }

    return (int) $vat[12] === $suma % 10;
}

/**
 * Valida PIB montenegrino (ocho dígitos, módulo 11).
 *
 * @param string $vat PIB.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_me( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', preg_replace( '/^ME/', '', strtoupper( $vat ) ) );
    if ( 8 !== strlen( $vat ) ) {
        return false;
    }

    $mult = array( 8, 7, 6, 5, 4, 3, 2 );
    $suma = 0;
    for ( $i = 0; $i < 7; $i++ ) {
        $suma += $mult[ $i ] * (int) $vat[ $i ];
    }

    $control = ( ( ( -$suma % 11 ) + 11 ) % 11 ) % 10;

    return (int) $vat[7] === $control;
}

/**
 * Valida EDB macedonio (trece dígitos, módulo 11).
 *
 * @param string $vat EDB.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_mk( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', preg_replace( '/^MK/', '', strtoupper( $vat ) ) );
    if ( 13 !== strlen( $vat ) ) {
        return false;
    }

    $mult = array( 7, 6, 5, 4, 3, 2, 7, 6, 5, 4, 3, 2 );
    $suma = 0;
    for ( $i = 0; $i < 12; $i++ ) {
        $suma += $mult[ $i ] * (int) $vat[ $i ];
    }

    $control = ( ( ( -$suma % 11 ) + 11 ) % 11 ) % 10;

    return (int) $vat[12] === $control;
}

/**
 * Valida EDRPOU ucraniano (ocho dígitos, módulo 11 con dos juegos de ponderadores).
 *
 * @param string $vat EDRPOU.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_ua( string $vat ): bool {
    $vat = preg_replace( '/[^0-9]/', '', preg_replace( '/^UA/', '', strtoupper( $vat ) ) );
    if ( 8 !== strlen( $vat ) ) {
        return false;
    }

    $mult = ( false !== strpos( '345', $vat[0] ) ) ? array( 7, 1, 2, 3, 4, 5, 6 ) : array( 1, 2, 3, 4, 5, 6, 7 );
    $suma = 0;
    for ( $i = 0; $i < 7; $i++ ) {
        $suma += $mult[ $i ] * (int) $vat[ $i ];
    }

    $control = $suma % 11;
    if ( $control > 9 ) {
        // Segunda pasada con los ponderadores aumentados en dos.
        $suma = 0;
        for ( $i = 0; $i < 7; $i++ ) {
            $suma += ( $mult[ $i ] + 2 ) * (int) $vat[ $i ];
        }
        $control = $suma % 11 % 10;
    }

    return (int) $vat[7] === $control;
}

/**
 * Valida COE sanmarinense (hasta cinco dígitos, sin dígito de control).
 *
 * @param string $vat COE.
 * @return bool       true si válido; false si no.
 */
function apg_nif_valida_sm( string $vat ): bool {
    $vat = strtoupper( preg_replace( '/[^A-Z0-9]/', '', $vat ) );
    $vat = ltrim( preg_replace( '/^SM/', '', $vat ), '0' );

    return (bool) preg_match( '/^\d{1,5}$/', $vat );
}

/**
 * Valida número VAT por estructura (regex) según país.
 *
 * No realiza checksum ni validaciones de contenido; solo comprueba el patrón
 * esperado por país (ISO2). Útil como fallback para países sin algoritmo
 * implementado o como pre-validación.
 *
 * Basado en:
 * - John Gardner (validator JS): http://www.braemoor.co.uk/software/vat.shtml
 * - Contribuciones: https://github.com/mnestorov/regex-patterns
 *
 * @param string $pais       Código ISO2 del país (p. ej., ES, DE, FR).
 * @param string $vat_number Número VAT ya normalizado (sin separadores).
 * @return bool              true si coincide con el patrón; false si no.
 */
function apg_nif_valida_regex( string $pais, string $vat_number ): bool {
    switch ( $pais ) {
        case 'AL': // Albania.
            return ( bool ) preg_match( '/^(AL)?([A-M]\d{8}[A-Z])$/', $vat_number );
        case 'AD': // Andorra.
            return ( bool ) preg_match( '/^(AD)?([ACDEFGLOPU]\d{6}[A-Z])$/', $vat_number );
        case 'AT': // Austria. 
            return ( bool ) preg_match( '/^(AT)?U(\d{8})$/', $vat_number );
        case 'AX': // Islas de Åland.
            return ( bool ) preg_match( '/^((FI|AX)?\d{8})$/', $vat_number );
        case 'BE': // Bélgica. 
            return ( bool ) preg_match( '/^(BE)?(0?\d{9})$/', $vat_number );
        case 'BG': // Bulgaria.
            return ( bool ) preg_match( '/^(BG)?(\d{9,10})$/', $vat_number );
        case 'BR': // Brasil.
            return ( bool ) preg_match( '/^(BR)?(\d{11}|\d{14})$/', $vat_number );
        case 'BY': // Bielorrusia. 
            return ( bool ) preg_match( '/^(BY)?([0-9A-Z]{2}\d{7})$/', $vat_number );
        case 'CO': // Colombia.
            return ( bool ) preg_match( '/^(CO)?(\d{9,16})$/', $vat_number );
        case 'PE': // Perú.
            return ( bool ) preg_match( '/^(PE)?(\d{11})$/', $vat_number );
        case 'UY': // Uruguay.
            return ( bool ) preg_match( '/^(UY)?(\d{12})$/', $vat_number );
        case 'CH': // Suiza. 
            return ( bool ) preg_match( '/^(?:CHE)?\d{9}(?:MWST|TVA|IVA)?$/', $vat_number );
        case 'CY': // Chipre. 
            return ( bool ) preg_match( '/^(CY)?([0-5|9]\d{7}[A-Z])$/', $vat_number );
        case 'CZ': // República Checa.
            return ( bool ) preg_match( '/^(CZ)?(\d{8,10})(\d{3})?$/', $vat_number );
        case 'DE': // Alemania. 
            return ( bool ) preg_match( '/^(DE)?([1-9]\d{8})$/', $vat_number );
        case 'DK': // Dinamarca. 
            return ( bool ) preg_match( '/^(DK)?(\d{8})$/', $vat_number );
        case 'EE': // Estonia.
            return ( bool ) preg_match( '/^(EE)?(\d{9})$/', $vat_number );
        case 'ES': // España. 
            return ( bool ) preg_match( '/^(ES)?([A-Z]\d{8})$/', $vat_number ) ||
                preg_match( '/^(ES)?([A-H|N-S|W]\d{7}[A-J])$/', $vat_number ) ||
                preg_match( '/^(ES)?([0-9|Y|Z]\d{7}[A-Z])$/', $vat_number ) ||
                preg_match( '/^(ES)?([K|L|M|X]\d{7}[A-Z])$/', $vat_number );
        case 'EU': // Unión Europea. 
            return ( bool ) preg_match( '/^(EU)?(\d{9})$/', $vat_number );
        case 'FI': // Finlandia. 
            return ( bool ) preg_match( '/^(FI)?(\d{8})$/', $vat_number );
        case 'FO': // Islas Feroe.
            return ( bool ) preg_match( '/^(FO)?(\d{6})$/', $vat_number );
        case 'FR': // Francia. 
            return ( bool ) preg_match( '/^(FR)?([0-9A-HJ-NP-Z]{2}\d{9})$/', $vat_number );
        case 'GB': // Gran Bretaña. 
            return ( bool ) preg_match( '/^(GB)?(\d{9})$/', $vat_number ) ||
                preg_match( '/^(GB)?(\d{12})$/', $vat_number ) ||
                preg_match( '/^(GB)?(GD\d{3})$/', $vat_number ) ||
                preg_match( '/^(GB)?(HA\d{3})$/', $vat_number );
        case 'GR': // Grecia.
            return ( bool ) preg_match( '/^(GR)?(\d{8,9})$/', $vat_number ) ||
                preg_match( '/^(EL)?(\d{9})$/', $vat_number );
        case 'HR': // Croacia. 
            return ( bool ) preg_match( '/^(HR)?(\d{11})$/', $vat_number );
        case 'HU': // Hungría. 
            return ( bool ) preg_match( '/^(HU)?(\d{8})$/', $vat_number );
        case 'IE': // Irlanda. 
            return ( bool ) preg_match( '/^(IE)?(\d{7}[A-W])$/', $vat_number ) ||
                preg_match( '/^(IE)?(\d[A-Z\*\+]\d{5}[A-W])$/', $vat_number ) ||
                preg_match( '/^(IE)?(\d{7}[A-W][A-W])$/', $vat_number );
        case 'IS': // Islandia. 
            return ( bool ) preg_match( '/^(IS)?(\d{5,6})$/', $vat_number );
        case 'IT': // Italia.
            return ( bool ) preg_match( '/^(IT)?(\d{11}|[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z])$/', $vat_number );
        case 'LI': // Liechtenstein. 
            return ( bool ) preg_match( '/^(LI)?(\d{5})$/', $vat_number );
        case 'LT': // Lituania. 
            return ( bool ) preg_match( '/^(LT)?(\d{9}|\d{12})$/', $vat_number );
        case 'LU': // Luxemburgo. 
            return ( bool ) preg_match( '/^(LU)?(\d{8})$/', $vat_number );
        case 'LV': // Letonia. 
            return ( bool ) preg_match( '/^(LV)?(\d{11})$/', $vat_number );
        case 'MC': // Mónaco. 
            return ( bool ) preg_match( '/^(FR)?(\d[A-HJ-NP-Z]\d{9})$/', $vat_number ) ||
                preg_match( '/^(FR)?([A-HJ-NP-Z]{2}\d{9})$/', $vat_number );            
        case 'MD': // Moldavia. 
            return ( bool ) preg_match( '/^(MD)?(\d{13})$/', $vat_number );
        case 'ME': // Montenegro. 
            return ( bool ) preg_match( '/^(ME)?(\d{8})$/', $vat_number );
        case 'MK': // Macedonia del Norte. 
            return ( bool ) preg_match( '/^(MK)?(\d{13})$/', $vat_number );
        case 'MT': // Malta.
            return ( bool ) preg_match( '/^(MT)?([1-9]\d{7})$/', $vat_number );
        case 'MX': // México.
            return ( bool ) preg_match( '/^(MX)?([A-Z&]{3,4}\d{6}[A-Z0-9]{3})$/', $vat_number );
        case 'NL': // Países Bajos.
            // Sólo la forma: el dígito de control (módulo 11 en los números antiguos y
            // módulo 97 en los asignados desde 2020) lo comprueba apg_nif_valida_nl().
            return ( bool ) preg_match( '/^(NL)?[A-Z0-9+*]{9}B\d{2}$/', $vat_number );
        case 'NO': // Noruega. 
            return ( bool ) preg_match( '/^(NO)?(\d{9})(MVA)?$/', $vat_number );
        case 'PL': // Polonia. 
            return ( bool ) preg_match( '/^(PL)?(\d{10})$/', $vat_number );
        case 'PT': // Portugal. 
            return ( bool ) preg_match( '/^(PT)?([1-9]\d{8})$/', $vat_number );
        case 'RO': // Rumanía. 
            return ( bool ) preg_match( '/^(RO)?([1-9]\d{1,9})$/', $vat_number );
        case 'RS': // Serbia. 
            return ( bool ) preg_match( '/^(RS)?(\d{9})$/', $vat_number );
        case 'SE': // Suecia. 
            return ( bool ) preg_match( '/^(SE)?(\d{10}\d{2})$/', $vat_number );
        case 'SI': // Eslovenia. 
            return ( bool ) preg_match( '/^(SI)?([1-9]\d{7,8})$/', $vat_number );
        case 'SK': // República Eslovaca.
            return ( bool ) preg_match( '/^(SK)?([1-9]\d{9})$/', $vat_number );
        case 'XI': // Irlanda del Norte: sus números se emiten dentro del sistema británico.
            return ( bool ) preg_match( '/^(XI)?(\d{9})$/', $vat_number ) ||
                preg_match( '/^(XI)?(\d{12})$/', $vat_number ) ||
                preg_match( '/^(XI)?(GD\d{3})$/', $vat_number ) ||
                preg_match( '/^(XI)?(HA\d{3})$/', $vat_number );
        case 'SM': // San Marino.
            return ( bool ) preg_match( '/^(SM)?(\d{5})$/', $vat_number );
        case 'UA': // Ucrania.
            return ( bool ) preg_match( '/^(UA)?(\d{8})$/', $vat_number );
        default:
            return false;
    }
}

/*
 * Australia, Nueva Zelanda, Canadá, India y Singapur.
 *
 * Algoritmos portados de python-stdnum 2.2 y contrastados con él en decenas de miles de
 * números por módulo. Donde un tipo de número real no tiene algoritmo público (o stdnum
 * no lo cubre) se acepta por su forma, para no rechazar nunca un número legítimo.
 */

/**
 * Comprueba el algoritmo de Luhn sobre un alfabeto (por defecto, las diez cifras).
 *
 * Con un alfabeto de N símbolos, cada carácter vale su posición; desde la derecha, los
 * de posición impar se doblan y se suman las «cifras» en base N (cociente + resto).
 *
 * @param string $numero   Número completo, con su carácter de control.
 * @param string $alfabeto Símbolos admitidos, en orden de valor.
 * @return bool            true si la suma es múltiplo de N; false si no o si hay símbolos ajenos.
 */
function apg_nif_luhn( string $numero, string $alfabeto = '0123456789' ): bool {
	$base  = strlen( $alfabeto );
	$total = strlen( $numero );
	if ( 0 === $total ) {
		return false;
	}

	$suma = 0;
	for ( $i = 0; $i < $total; $i++ ) {
		$valor = strpos( $alfabeto, $numero[ $total - 1 - $i ] );
		if ( false === $valor ) {
			return false;
		}
		if ( 1 === $i % 2 ) {
			$valor *= 2;
			$valor  = intdiv( $valor, $base ) + $valor % $base;
		}
		$suma += $valor;
	}

	return 0 === $suma % $base;
}

/**
 * Comprueba el algoritmo de Verhoeff (Aadhaar de la India).
 *
 * @param string $numero Cifras, incluida la de control.
 * @return bool          true si el control cuadra.
 */
function apg_nif_verhoeff( string $numero ): bool {
	$multiplicacion = array(
		array( 0, 1, 2, 3, 4, 5, 6, 7, 8, 9 ),
		array( 1, 2, 3, 4, 0, 6, 7, 8, 9, 5 ),
		array( 2, 3, 4, 0, 1, 7, 8, 9, 5, 6 ),
		array( 3, 4, 0, 1, 2, 8, 9, 5, 6, 7 ),
		array( 4, 0, 1, 2, 3, 9, 5, 6, 7, 8 ),
		array( 5, 9, 8, 7, 6, 0, 4, 3, 2, 1 ),
		array( 6, 5, 9, 8, 7, 1, 0, 4, 3, 2 ),
		array( 7, 6, 5, 9, 8, 2, 1, 0, 4, 3 ),
		array( 8, 7, 6, 5, 9, 3, 2, 1, 0, 4 ),
		array( 9, 8, 7, 6, 5, 4, 3, 2, 1, 0 ),
	);
	$permutacion    = array(
		array( 0, 1, 2, 3, 4, 5, 6, 7, 8, 9 ),
		array( 1, 5, 7, 6, 2, 8, 3, 0, 9, 4 ),
		array( 5, 8, 0, 3, 7, 9, 6, 1, 4, 2 ),
		array( 8, 9, 1, 6, 0, 4, 3, 5, 2, 7 ),
		array( 9, 4, 5, 3, 1, 2, 6, 8, 7, 0 ),
		array( 4, 2, 8, 6, 5, 7, 3, 9, 0, 1 ),
		array( 2, 7, 9, 3, 8, 0, 6, 4, 1, 5 ),
		array( 7, 0, 4, 6, 9, 1, 3, 2, 5, 8 ),
	);

	if ( ! preg_match( '/^\d+$/', $numero ) ) {
		return false;
	}

	$control = 0;
	$cifras  = strrev( $numero );
	for ( $i = 0, $total = strlen( $cifras ); $i < $total; $i++ ) {
		$control = $multiplicacion[ $control ][ $permutacion[ $i % 8 ][ (int) $cifras[ $i ] ] ];
	}

	return 0 === $control;
}

/**
 * Valida un número fiscal de Australia: ABN, ACN o TFN.
 *
 * - ABN (11 cifras): las dos primeras son el control, módulo 89 ponderado.
 * - ACN (9 cifras): módulo 10 ponderado; la última es el control.
 * - TFN (8 o 9 cifras): suma ponderada múltiplo de 11.
 *
 * @param string $vat Número australiano.
 * @return bool       true si es válido como cualquiera de los tres.
 */
function apg_nif_valida_au( string $vat ): bool {
	$vat = preg_replace( '/^AU/', '', $vat );

	if ( ! preg_match( '/^\d{8,11}$/', $vat ) ) {
		return false;
	}

	return apg_nif_valida_au_abn( $vat ) || apg_nif_valida_au_acn( $vat ) || apg_nif_valida_au_tfn( $vat );
}

/**
 * Valida un ABN (Australian Business Number).
 *
 * @param string $vat Cifras.
 * @return bool       true si tiene 11 cifras y las dos de control cuadran.
 */
function apg_nif_valida_au_abn( string $vat ): bool {
	if ( ! preg_match( '/^\d{11}$/', $vat ) ) {
		return false;
	}

	$pesos = array( 3, 5, 7, 9, 11, 13, 15, 17, 19 );
	$suma  = 0;
	for ( $i = 0; $i < 9; $i++ ) {
		$suma -= $pesos[ $i ] * (int) $vat[ $i + 2 ];
	}

	// Módulo siempre positivo, como en Python.
	$control = 11 + ( ( ( $suma - 1 ) % 89 ) + 89 ) % 89;

	return (string) $control === substr( $vat, 0, 2 );
}

/**
 * Valida un ACN (Australian Company Number).
 *
 * @param string $vat Cifras.
 * @return bool       true si tiene 9 cifras y la de control cuadra.
 */
function apg_nif_valida_au_acn( string $vat ): bool {
	if ( ! preg_match( '/^\d{9}$/', $vat ) ) {
		return false;
	}

	// Pesos -8...0: la cifra de control pesa 0.
	$suma = 0;
	for ( $i = 0; $i < 9; $i++ ) {
		$suma += (int) $vat[ $i ] * ( $i - 8 );
	}

	return ( ( $suma % 10 ) + 10 ) % 10 === (int) $vat[8];
}

/**
 * Valida un TFN (Tax File Number) de Australia.
 *
 * @param string $vat Cifras.
 * @return bool       true si tiene 8 o 9 cifras y la suma ponderada es múltiplo de 11.
 */
function apg_nif_valida_au_tfn( string $vat ): bool {
	if ( ! preg_match( '/^\d{8,9}$/', $vat ) ) {
		return false;
	}

	$pesos = array( 1, 4, 3, 7, 5, 8, 6, 9, 10 );
	$suma  = 0;
	for ( $i = 0, $total = strlen( $vat ); $i < $total; $i++ ) {
		$suma += $pesos[ $i ] * (int) $vat[ $i ];
	}

	return 0 === $suma % 11;
}

/**
 * Valida un IRD de Nueva Zelanda (8 o 9 cifras, módulo 11 con pesos de reserva).
 *
 * Solo se admiten los números entre 10.000.001 y 149.999.999. Si el primer cálculo da 10,
 * se repite con los pesos secundarios, y si vuelve a dar 10 el número no es válido.
 *
 * @param string $vat IRD neozelandés.
 * @return bool       true si el dígito de control cuadra.
 */
function apg_nif_valida_nz( string $vat ): bool {
	$vat = preg_replace( '/^NZ/', '', $vat );

	if ( ! preg_match( '/^\d{8,9}$/', $vat ) ) {
		return false;
	}

	$numero = (int) $vat;
	if ( $numero <= 10000000 || $numero >= 150000000 ) {
		return false;
	}

	$base = str_pad( substr( $vat, 0, -1 ), 8, '0', STR_PAD_LEFT );
	foreach ( array( array( 3, 2, 7, 6, 5, 4, 3, 2 ), array( 7, 4, 3, 2, 5, 2, 7, 6 ) ) as $pesos ) {
		$suma = 0;
		for ( $i = 0; $i < 8; $i++ ) {
			$suma += $pesos[ $i ] * (int) $base[ $i ];
		}
		$control = ( 11 - $suma % 11 ) % 11;
		if ( 10 !== $control ) {
			break;
		}
	}

	return 10 !== $control && (int) substr( $vat, -1 ) === $control;
}

/**
 * Valida un número fiscal de Canadá: BN/BN15 de empresa o SIN personal.
 *
 * - BN: 9 cifras con Luhn. BN15: las 9 cifras, el programa (RC, RM, RP o RT) y 4 cifras de cuenta.
 * - SIN: 9 cifras con Luhn que no empiezan por 0 ni por 8.
 *
 * Como el SIN es un caso particular del BN de 9 cifras, basta con comprobar el BN.
 *
 * @param string $vat Número canadiense.
 * @return bool       true si es un BN, BN15 o SIN válido.
 */
function apg_nif_valida_ca( string $vat ): bool {
	$vat = preg_replace( '/^CA/', '', $vat );

	if ( ! preg_match( '/^(\d{9})((RC|RM|RP|RT)\d{4})?$/', $vat, $partes ) ) {
		return false;
	}

	return apg_nif_luhn( $partes[1] );
}

/**
 * Valida un número fiscal de la India: GSTIN, PAN o Aadhaar.
 *
 * - GSTIN (15): estado 01-37, PAN, número de registro, «Z» y Luhn en base 36.
 * - PAN (10): solo formato (cinco letras, cuatro cifras y una letra), sin control.
 * - Aadhaar (12): Verhoeff, empieza por 2-9 y no es capicúa.
 *
 * Como un PAN puede empezar por «IN», se prueba primero el número tal cual y, si no vale,
 * sin el prefijo del país.
 *
 * @param string $vat Número indio.
 * @return bool       true si es válido como cualquiera de los tres.
 */
function apg_nif_valida_in( string $vat ): bool {
	if ( apg_nif_valida_in_numero( $vat ) ) {
		return true;
	}

	return 0 === strpos( $vat, 'IN' ) && apg_nif_valida_in_numero( substr( $vat, 2 ) );
}

/**
 * Valida un número indio ya sin prefijo (GSTIN, PAN o Aadhaar).
 *
 * @param string $vat Número sin prefijo.
 * @return bool       true si es válido como cualquiera de los tres.
 */
function apg_nif_valida_in_numero( string $vat ): bool {
	return apg_nif_valida_in_gstin( $vat ) || apg_nif_valida_in_pan( $vat ) || apg_nif_valida_in_aadhaar( $vat );
}

/**
 * Valida un PAN (Permanent Account Number) de la India. Solo formato: no lleva control.
 *
 * La cuarta letra es el tipo de titular (A, B, C, F, G, H, J, K, L, P o T) y las cuatro
 * cifras no pueden ser 0000.
 *
 * @param string $vat Diez caracteres.
 * @return bool       true si el formato es correcto.
 */
function apg_nif_valida_in_pan( string $vat ): bool {
	return (bool) preg_match( '/^[A-Z]{3}[ABCFGHJKLPT][A-Z](?!0000)\d{4}[A-Z]$/', $vat );
}

/**
 * Valida un GSTIN de la India.
 *
 * Admite los códigos de estado 01 a 38 (38 es Ladakh), 97 (Other Territory) y 99 (Centre
 * Jurisdiction): python-stdnum 2.2 sólo llega al 37 y rechazaría GSTIN reales.
 *
 * @param string $vat Quince caracteres.
 * @return bool       true si el formato, el PAN incluido y el Luhn en base 36 cuadran.
 */
function apg_nif_valida_in_gstin( string $vat ): bool {
	if ( ! preg_match( '/^(0[1-9]|[12]\d|3[0-8]|97|99)([A-Z]{5}\d{4}[A-Z])[1-9A-Z]Z[0-9A-Z]$/', $vat, $partes ) ) {
		return false;
	}

	return apg_nif_valida_in_pan( $partes[2] ) && apg_nif_luhn( $vat, '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ' );
}

/**
 * Valida un Aadhaar de la India (12 cifras, Verhoeff).
 *
 * @param string $vat Doce cifras.
 * @return bool       true si empieza por 2-9, no es capicúa y el control cuadra.
 */
function apg_nif_valida_in_aadhaar( string $vat ): bool {
	if ( ! preg_match( '/^[2-9]\d{11}$/', $vat ) || strrev( $vat ) === $vat ) {
		return false;
	}

	return apg_nif_verhoeff( $vat );
}

/**
 * Valida un número de Singapur: UEN de entidad o, solo por formato, NRIC/FIN personal.
 *
 * - UEN de empresa individual (ROB, 9): 8 cifras y letra de control.
 * - UEN de sociedad local (ROC, 10): año de registro, 5 cifras y letra de control.
 * - Resto de entidades (10): R/S/T, año, tipo de entidad, 4 cifras y control.
 * - NRIC/FIN (9): S, T, F, G o M, 7 cifras y una letra; solo formato.
 *
 * @param string $vat Número singapurense.
 * @return bool       true si es válido como UEN o tiene forma de NRIC/FIN.
 */
function apg_nif_valida_sg( string $vat ): bool {
	$vat = preg_replace( '/^SG/', '', $vat );

	// NRIC/FIN: python-stdnum no tiene módulo, así que solo se comprueba la forma.
	if ( preg_match( '/^[STFGM]\d{7}[A-Z]$/', $vat ) ) {
		return true;
	}

	return apg_nif_valida_sg_uen( $vat );
}

/**
 * Valida un UEN (Unique Entity Number) de Singapur.
 *
 * No se comprueba ni el año de registro ni que el tipo de entidad esté en la lista de hoy
 * (python-stdnum sí lo hace): las dos cosas cambian con el tiempo, y la letra de control
 * basta para descartar números mal escritos.
 *
 * @param string $vat UEN sin prefijo.
 * @return bool       true si el formato y la letra de control cuadran.
 */
function apg_nif_valida_sg_uen( string $vat ): bool {
	// Empresa individual (ROB): 8 cifras y letra.
	if ( preg_match( '/^\d{8}[A-Z]$/', $vat ) ) {
		$pesos = array( 10, 4, 9, 3, 8, 2, 7, 1 );
		$suma  = 0;
		for ( $i = 0; $i < 8; $i++ ) {
			$suma += (int) $vat[ $i ] * $pesos[ $i ];
		}

		return 'XMKECAWLJDB'[ $suma % 11 ] === $vat[8];
	}

	if ( strlen( $vat ) !== 10 ) {
		return false;
	}

	// Sociedad local (ROC): año, 5 cifras y letra.
	if ( ctype_digit( $vat[0] ) ) {
		if ( ! preg_match( '/^\d{9}/', $vat ) ) {
			return false;
		}
		$pesos = array( 10, 8, 6, 4, 9, 7, 5, 3, 1 );
		$suma  = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$suma += (int) $vat[ $i ] * $pesos[ $i ];
		}

		return 'ZKCMDNERGWH'[ $suma % 11 ] === $vat[9];
	}

	// Resto de entidades: R (s. XIX), S (s. XX) o T (s. XXI), año, tipo y 4 cifras.
	if ( ! preg_match( '/^[RST]\d{2}[A-HJ-NP-X]{2}\d{4}/', $vat ) ) {
		return false;
	}

	$alfabeto = 'ABCDEFGHJKLMNPQRSTUVWX0123456789';
	$pesos    = array( 4, 3, 5, 3, 10, 2, 2, 5, 7 );
	$suma     = 0;
	for ( $i = 0; $i < 9; $i++ ) {
		$suma += strpos( $alfabeto, $vat[ $i ] ) * $pesos[ $i ];
	}

	return $alfabeto[ ( ( ( $suma - 5 ) % 11 ) + 11 ) % 11 ] === $vat[9];
}

/*
 * Turquía, Israel, Tailandia, Japón, Corea del Sur, Taiwán, China y Vietnam.
 *
 * Algoritmos portados de python-stdnum 2.2 y contrastados con él en decenas de miles de
 * números por módulo. Donde un tipo de número real no tiene algoritmo público (o stdnum
 * no lo cubre) se acepta por su forma, para no rechazar nunca un número legítimo.
 */

/**
 * Resto siempre positivo, como el operador % de Python.
 *
 * @param int $dividendo Dividendo (puede ser negativo).
 * @param int $divisor   Divisor positivo.
 * @return int           Resto entre 0 y $divisor - 1.
 */
function apg_nif_resto_positivo( int $dividendo, int $divisor ): int {
	return ( ( $dividendo % $divisor ) + $divisor ) % $divisor;
}


/**
 * Valida un número fiscal de Turquía: VKN (empresas, 10 cifras) o T.C. Kimlik (personas, 11 cifras).
 *
 * @param string $vat Número turco.
 * @return bool       true si cuadra como VKN o como T.C. Kimlik.
 */
function apg_nif_valida_tr( string $vat ): bool {
	$vat = preg_replace( '/^TR/', '', $vat );

	return apg_nif_valida_tr_vkn( $vat ) || apg_nif_valida_tr_tckimlik( $vat );
}

/**
 * Valida un VKN turco (Vergi Kimlik Numarası): 10 cifras, la última de control.
 *
 * @param string $vat Número sin prefijo.
 * @return bool       true si el dígito de control cuadra.
 */
function apg_nif_valida_tr_vkn( string $vat ): bool {
	if ( ! preg_match( '/^\d{10}$/', $vat ) ) {
		return false;
	}

	// Se recorren las nueve primeras cifras de derecha a izquierda, con la posición desde 1.
	$suma = 0;
	for ( $i = 1; $i <= 9; $i++ ) {
		$c1 = ( (int) $vat[ 9 - $i ] + $i ) % 10;
		if ( $c1 ) {
			$c2    = ( $c1 * ( 2 ** $i ) ) % 9;
			$suma += $c2 ? $c2 : 9;
		}
	}

	return apg_nif_resto_positivo( 10 - $suma, 10 ) === (int) $vat[9];
}

/**
 * Valida un T.C. Kimlik turco: 11 cifras, la primera distinta de 0 y las dos últimas de control.
 *
 * @param string $vat Número sin prefijo.
 * @return bool       true si los dos dígitos de control cuadran.
 */
function apg_nif_valida_tr_tckimlik( string $vat ): bool {
	if ( ! preg_match( '/^[1-9]\d{10}$/', $vat ) ) {
		return false;
	}

	$ponderada = 0;
	$simple    = 0;
	for ( $i = 0; $i < 9; $i++ ) {
		$ponderada += ( 0 === $i % 2 ? 3 : 1 ) * (int) $vat[ $i ];
		$simple    += (int) $vat[ $i ];
	}
	$control1 = apg_nif_resto_positivo( 10 - $ponderada, 10 );
	$control2 = ( $control1 + $simple ) % 10;

	return $control1 . $control2 === substr( $vat, -2 );
}

/**
 * Valida un número de Israel: número de empresa (9 cifras empezando por 5) o Teudat Zehut (hasta 9 cifras).
 *
 * El Teudat Zehut admite menos de nueve cifras porque se completa con ceros a la izquierda,
 * así que también cubre todos los números de empresa; se comprueban ambos por claridad.
 *
 * @param string $vat Número israelí.
 * @return bool       true si cuadra con alguno de los dos.
 */
function apg_nif_valida_il( string $vat ): bool {
	$vat = preg_replace( '/^IL/', '', $vat );

	// Número de empresa (H.P.): 9 cifras, la primera 5, y Luhn.
	if ( preg_match( '/^5\d{8}$/', $vat ) && apg_nif_luhn( $vat ) ) {
		return true;
	}

	// Teudat Zehut: hasta 9 cifras, se rellena con ceros, no puede ser cero y Luhn.
	if ( ! preg_match( '/^\d{1,9}$/', $vat ) ) {
		return false;
	}
	$vat = str_pad( $vat, 9, '0', STR_PAD_LEFT );

	return '000000000' !== $vat && apg_nif_luhn( $vat );
}

/**
 * Valida un TIN de Tailandia: PIN (personas) o número de MOA (empresas), 13 cifras.
 *
 * Ambos comparten el dígito de control; el PIN no empieza por 0 ni 9 y el MOA empieza por 0,
 * así que sólo se rechaza la primera cifra 9.
 *
 * @param string $vat TIN tailandés.
 * @return bool       true si el dígito de control cuadra.
 */
function apg_nif_valida_th( string $vat ): bool {
	$vat = preg_replace( '/^TH/', '', $vat );

	if ( ! preg_match( '/^[0-8]\d{12}$/', $vat ) ) {
		return false;
	}

	// Pesos 2, 1, 0, -1... -9 (equivalentes a 13...2 en módulo 11).
	$suma = 0;
	for ( $i = 0; $i < 12; $i++ ) {
		$suma += ( 2 - $i ) * (int) $vat[ $i ];
	}
	$control = apg_nif_resto_positivo( 1 - apg_nif_resto_positivo( $suma, 11 ), 10 );

	return $control === (int) $vat[12];
}

/**
 * Valida un número de Japón: Corporate Number (13 cifras) o My Number individual (12 cifras).
 *
 * @param string $vat Número japonés.
 * @return bool       true si cuadra con alguno de los dos.
 */
function apg_nif_valida_jp( string $vat ): bool {
	// El número de registro de facturas es una «T» seguida del número de empresa.
	$vat = preg_replace( '/^T(?=\d{13}$)/', '', preg_replace( '/^JP/', '', $vat ) );

	if ( preg_match( '/^\d{13}$/', $vat ) ) {
		// Corporate Number: el control va DELANTE; pesos 1, 2 alternos desde la derecha.
		$cuerpo = strrev( substr( $vat, 1 ) );
		$suma   = 0;
		for ( $i = 0; $i < 12; $i++ ) {
			$suma += ( 0 === $i % 2 ? 1 : 2 ) * (int) $cuerpo[ $i ];
		}

		return 9 - $suma % 9 === (int) $vat[0];
	}

	if ( preg_match( '/^\d{12}$/', $vat ) ) {
		// My Number (individual): módulo 11 con pesos 6, 5, 4, 3, 2, 7, 6, 5, 4, 3, 2.
		$pesos = array( 6, 5, 4, 3, 2, 7, 6, 5, 4, 3, 2 );
		$suma  = 0;
		for ( $i = 0; $i < 11; $i++ ) {
			$suma += $pesos[ $i ] * (int) $vat[ $i ];
		}

		return apg_nif_resto_positivo( -$suma, 11 ) % 10 === (int) $vat[11];
	}

	return false;
}

/**
 * Valida un número de Corea del Sur: BRN (empresas, 10 cifras) o RRN (personas, 13 cifras).
 *
 * El BRN sólo se comprueba en formato (python-stdnum no aplica dígito de control).
 *
 * @param string $vat Número coreano.
 * @return bool       true si cuadra con alguno de los dos.
 */
function apg_nif_valida_kr( string $vat ): bool {
	$vat = preg_replace( '/^KR/', '', $vat );

	// BRN: oficina 101 o superior, tipo distinto de 00 y serie distinta de 0000.
	if ( preg_match( '/^\d{10}$/', $vat ) ) {
		return strcmp( substr( $vat, 0, 3 ), '101' ) >= 0 && '00' !== substr( $vat, 3, 2 ) && '0000' !== substr( $vat, 5, 4 );
	}

	if ( preg_match( '/^\d{13}$/', $vat ) ) {
		return apg_nif_valida_kr_rrn( $vat );
	}

	return false;
}

/**
 * Valida un RRN coreano: fecha de nacimiento real, lugar de registro hasta 96 y dígito de control.
 *
 * La séptima cifra da el siglo: 1, 2, 5, 6 → 1900; 3, 4, 7, 8 → 2000; 0, 9 → 1800.
 * No se rechazan fechas futuras.
 *
 * @param string $vat Trece cifras.
 * @return bool       true si la fecha existe y el control cuadra.
 */
function apg_nif_valida_kr_rrn( string $vat ): bool {
	$anio = (int) substr( $vat, 0, 2 );
	if ( false !== strpos( '1256', $vat[6] ) ) {
		$anio += 1900;
	} elseif ( false !== strpos( '3478', $vat[6] ) ) {
		$anio += 2000;
	} else {
		$anio += 1800;
	}

	if ( ! checkdate( (int) substr( $vat, 2, 2 ), (int) substr( $vat, 4, 2 ), $anio ) ) {
		return false;
	}

	if ( (int) substr( $vat, 7, 2 ) > 96 ) {
		return false;
	}

	$pesos = array( 2, 3, 4, 5, 6, 7, 8, 9, 2, 3, 4, 5 );
	$suma  = 0;
	for ( $i = 0; $i < 12; $i++ ) {
		$suma += $pesos[ $i ] * (int) $vat[ $i ];
	}

	return ( 11 - $suma % 11 ) % 10 === (int) $vat[12];
}

/**
 * Valida un UBN de Taiwán (統一編號): 8 cifras con pesos 1, 2, 1, 2, 1, 2, 4, 1.
 *
 * Se suman las cifras de cada producto; vale si el total es múltiplo de 10, o si deja
 * resto 9 y la séptima cifra es 7. Es la regla de python-stdnum 2.2 (la de múltiplo de 10).
 *
 * @param string $vat UBN taiwanés.
 * @return bool       true si la suma de control cuadra.
 */
function apg_nif_valida_tw( string $vat ): bool {
	$vat = preg_replace( '/^TW/', '', $vat );

	// Documento de identidad de las personas (letra y 9 cifras): sólo forma.
	if ( preg_match( '/^[A-Z]\d{9}$/', $vat ) ) {
		return true;
	}

	if ( ! preg_match( '/^\d{8}$/', $vat ) ) {
		return false;
	}

	$pesos = array( 1, 2, 1, 2, 1, 2, 4, 1 );
	$suma  = 0;
	for ( $i = 0; $i < 8; $i++ ) {
		$producto = $pesos[ $i ] * (int) $vat[ $i ];
		$suma    += intdiv( $producto, 10 ) + $producto % 10;
	}
	// Regla ampliada que Taiwán aplicará al agotar los números actuales (múltiplo de 5 en
	// vez de 10): acepta todos los de hoy y también los nuevos.
	$suma %= 5;

	return 0 === $suma || ( 4 === $suma && '7' === $vat[6] );
}

/**
 * Valida un número de China: USCC (empresas) o RIC (documento de identidad), ambos de 18 caracteres.
 *
 * @param string $vat Número chino.
 * @return bool       true si cuadra con alguno de los dos.
 */
function apg_nif_valida_cn( string $vat ): bool {
	// Ninguno de los dos puede empezar por letra, así que quitar «CN» nunca estropea un número.
	$vat = preg_replace( '/^CN/', '', $vat );

	// Formatos antiguos que siguen apareciendo: documento de identidad de 15 cifras y
	// código de organización de 9 caracteres. Sólo forma.
	if ( preg_match( '/^(\d{15}|[0-9A-Z]{8}[0-9X])$/', $vat ) ) {
		return true;
	}

	return apg_nif_valida_cn_uscc( $vat ) || apg_nif_valida_cn_ric( $vat );
}

/**
 * Valida un USCC chino (código de crédito social unificado): 8 cifras, 10 caracteres
 * del alfabeto sin I, O, S, V ni Z, y control en módulo 31.
 *
 * @param string $vat Número sin prefijo.
 * @return bool       true si el carácter de control cuadra.
 */
function apg_nif_valida_cn_uscc( string $vat ): bool {
	if ( ! preg_match( '/^\d{8}[0-9A-HJ-NPQRTUWXY]{10}$/', $vat ) ) {
		return false;
	}

	$alfabeto = '0123456789ABCDEFGHJKLMNPQRTUWXY';
	$pesos    = array( 1, 3, 9, 27, 19, 26, 16, 17, 20, 29, 25, 13, 8, 24, 10, 30, 28 );
	$suma     = 0;
	for ( $i = 0; $i < 17; $i++ ) {
		$suma += strpos( $alfabeto, $vat[ $i ] ) * $pesos[ $i ];
	}

	return $alfabeto[ apg_nif_resto_positivo( 31 - $suma, 31 ) ] === $vat[17];
}

/**
 * Valida un RIC chino (居民身份证): 17 cifras y control ISO 7064 MOD 11-2 (0-9 o X),
 * con fecha de nacimiento real en las posiciones 7 a 14.
 *
 * python-stdnum además busca el código de región (6 primeras cifras) en su tabla de
 * divisiones administrativas; aquí no se hace a propósito, porque esa tabla cambia con
 * el tiempo y rechazaría números reales de regiones nuevas o renombradas. Así sólo se
 * puede aceptar de más, nunca rechazar algo que python-stdnum acepte.
 *
 * @param string $vat Número sin prefijo.
 * @return bool       true si el control cuadra y la fecha existe.
 */
function apg_nif_valida_cn_ric( string $vat ): bool {
	if ( ! preg_match( '/^\d{17}[0-9X]$/', $vat ) ) {
		return false;
	}

	// Pesos 2^(17-i) módulo 11 (python-stdnum lo calcula interpretando las cifras en base 13).
	$suma = 0;
	$peso = 1;
	for ( $i = 16; $i >= 0; $i-- ) {
		$peso  = ( $peso * 2 ) % 11;
		$suma += (int) $vat[ $i ] * $peso;
	}
	$control = apg_nif_resto_positivo( 1 - $suma, 11 );
	if ( ( 10 === $control ? 'X' : (string) $control ) !== $vat[17] ) {
		return false;
	}

	return checkdate( (int) substr( $vat, 10, 2 ), (int) substr( $vat, 12, 2 ), (int) substr( $vat, 6, 4 ) );
}

/**
 * Valida un MST de Vietnam: 10 cifras (sede) o 13 (sede + sucursal), con control en la décima.
 *
 * @param string $vat MST vietnamita.
 * @return bool       true si el dígito de control cuadra.
 */
function apg_nif_valida_vn( string $vat ): bool {
	$vat = preg_replace( '/^VN/', '', $vat );

	// Desde el 1 de julio de 2025, el código fiscal de las personas es su documento de
	// identidad de 12 cifras: sólo forma.
	if ( preg_match( '/^\d{12}$/', $vat ) ) {
		return true;
	}

	if ( ! preg_match( '/^\d{10}(\d{3})?$/', $vat ) ) {
		return false;
	}

	if ( '0000000' === substr( $vat, 2, 7 ) || ( 13 === strlen( $vat ) && '000' === substr( $vat, -3 ) ) ) {
		return false;
	}

	$pesos = array( 31, 29, 23, 19, 17, 13, 7, 5, 3 );
	$suma  = 0;
	for ( $i = 0; $i < 9; $i++ ) {
		$suma += $pesos[ $i ] * (int) $vat[ $i ];
	}

	// Si el resto es 0 el control sería «10», que nunca coincide con una cifra.
	return (string) ( 10 - $suma % 11 ) === $vat[9];
}

/*
 * Sudáfrica, Ecuador, Venezuela, Guatemala, El Salvador, Paraguay, Marruecos, Túnez, Rusia, Egipto, Azerbaiyán, Kenia, Ghana y Pakistán.
 *
 * Algoritmos portados de python-stdnum 2.2 y contrastados con él en decenas de miles de
 * números por módulo. Donde un tipo de número real no tiene algoritmo público (o stdnum
 * no lo cubre) se acepta por su forma, para no rechazar nunca un número legítimo.
 */

/**
 * Calcula la suma de Luhn de una cadena de dígitos.
 *
 * @param string $digitos Dígitos, incluido el de control.
 * @return int            Resto módulo 10: 0 si el número es correcto.
 */
function apg_nif_luhn_resto( string $digitos ): int {
	$suma  = 0;
	$total = strlen( $digitos );
	for ( $i = 0; $i < $total; $i++ ) {
		$cifra = (int) $digitos[ $total - 1 - $i ];
		if ( 1 === $i % 2 ) {
			$cifra *= 2;
			if ( $cifra > 9 ) {
				$cifra -= 9;
			}
		}
		$suma += $cifra;
	}

	return $suma % 10;
}

/**
 * Suma ponderada de las primeras cifras de una cadena.
 *
 * @param string $digitos   Cifras.
 * @param array  $pesos     Pesos, uno por cifra desde la izquierda.
 * @return int              Suma de cada cifra por su peso.
 */
function apg_nif_suma_ponderada( string $digitos, array $pesos ): int {
	$suma = 0;
	foreach ( $pesos as $i => $peso ) {
		$suma += (int) $digitos[ $i ] * $peso;
	}

	return $suma;
}

/**
 * Valida un número fiscal de Sudáfrica: TIN de SARS o número de identidad (ID).
 *
 * - TIN: 10 cifras, la primera 0, 1, 2, 3 o 9, con control de Luhn.
 * - ID: 13 cifras con fecha de nacimiento AAMMDD, ciudadanía 0 o 1 en la cifra 11 y Luhn.
 *
 * @param string $vat Número sudafricano.
 * @return bool       true si es válido como TIN o como ID.
 */
function apg_nif_valida_za( string $vat ): bool {
	$vat = preg_replace( '/^ZA/', '', $vat );

	// Número de IVA (VAT): 10 cifras que empiezan por 4. Sin algoritmo público: sólo forma.
	if ( preg_match( '/^4\d{9}$/', $vat ) ) {
		return true;
	}

	if ( ! preg_match( '/^\d+$/', $vat ) ) {
		return false;
	}

	if ( 10 === strlen( $vat ) ) {
		return false !== strpos( '01239', $vat[0] ) && 0 === apg_nif_luhn_resto( $vat );
	}

	if ( 13 === strlen( $vat ) ) {
		// Siglo como en stdnum: el más reciente que no deje la fecha en un año futuro.
		$actual = (int) gmdate( 'Y' );
		$anio   = (int) substr( $vat, 0, 2 ) + 100 * intdiv( $actual, 100 );
		if ( $anio > $actual ) {
			$anio -= 100;
		}
		if ( ! checkdate( (int) substr( $vat, 2, 2 ), (int) substr( $vat, 4, 2 ), $anio ) ) {
			return false;
		}
		// Ciudadanía: 0 nacional, 1 residente.
		if ( '0' !== $vat[10] && '1' !== $vat[10] ) {
			return false;
		}

		return 0 === apg_nif_luhn_resto( $vat );
	}

	return false;
}

/**
 * Comprueba la provincia (01-24, 30 o 50) de una cédula o RUC de Ecuador.
 *
 * @param string $vat Cédula o RUC.
 * @return bool       true si los dos primeros dígitos son una provincia válida.
 */
function apg_nif_ec_provincia( string $vat ): bool {
	$provincia = (int) substr( $vat, 0, 2 );

	return ( $provincia >= 1 && $provincia <= 24 ) || 30 === $provincia || 50 === $provincia;
}

/**
 * Valida una cédula de Ecuador (10 dígitos, módulo 10 con pesos 2-1).
 *
 * @param string $vat Diez cifras.
 * @return bool       true si la provincia, el tercer dígito y el control cuadran.
 */
function apg_nif_valida_ec_ci( string $vat ): bool {
	if ( ! preg_match( '/^\d{10}$/', $vat ) || ! apg_nif_ec_provincia( $vat ) || $vat[2] > '6' ) {
		return false;
	}

	$suma = 0;
	for ( $i = 0; $i < 10; $i++ ) {
		$cifra = (int) $vat[ $i ] * ( 0 === $i % 2 ? 2 : 1 );
		$suma += $cifra > 9 ? $cifra - 9 : $cifra;
	}

	return 0 === $suma % 10;
}

/**
 * Valida un RUC de Ecuador (13 dígitos).
 *
 * - Tercer dígito 0-5: persona natural (cédula + establecimiento distinto de 000).
 * - Tercer dígito 6: sector público (módulo 11 sobre 9 cifras) o, si no cuadra, persona natural.
 * - Tercer dígito 9: sector público o, si no cuadra, persona jurídica (módulo 11 sobre 10 cifras).
 *
 * @param string $vat Trece cifras.
 * @return bool       true si es válido.
 */
function apg_nif_valida_ec_ruc( string $vat ): bool {
	if ( ! preg_match( '/^\d{13}$/', $vat ) || ! apg_nif_ec_provincia( $vat ) ) {
		return false;
	}

	$natural  = '000' !== substr( $vat, -3 ) && apg_nif_valida_ec_ci( substr( $vat, 0, 10 ) );
	$publico  = '0000' !== substr( $vat, -4 ) && 0 === apg_nif_suma_ponderada( $vat, array( 3, 2, 7, 6, 5, 4, 3, 2, 1 ) ) % 11;
	$juridico = '000' !== substr( $vat, -3 ) && 0 === apg_nif_suma_ponderada( $vat, array( 4, 3, 2, 7, 6, 5, 4, 3, 2, 1 ) ) % 11;

	if ( $vat[2] < '6' ) {
		return $natural;
	}
	if ( '6' === $vat[2] ) {
		return $publico || $natural;
	}
	if ( '9' === $vat[2] ) {
		return $publico || $juridico;
	}

	return false;
}

/**
 * Valida un número de Ecuador: cédula (10 dígitos) o RUC (13 dígitos).
 *
 * @param string $vat Cédula o RUC ecuatoriano.
 * @return bool       true si es válido.
 */
function apg_nif_valida_ec( string $vat ): bool {
	$vat = preg_replace( '/^EC/', '', $vat );

	// RUC de sociedades privadas (tercera cifra 9) y públicas (6): sólo forma y provincia,
	// porque hay RUC de sociedades recientes que no cumplen el módulo 11.
	if ( preg_match( '/^\d{2}[69]\d{10}$/', $vat ) && apg_nif_ec_provincia( $vat ) ) {
		return true;
	}

	return apg_nif_valida_ec_ci( $vat ) || apg_nif_valida_ec_ruc( $vat );
}

/**
 * Valida un RIF de Venezuela: letra (V, E, J, P o G), 8 cifras y dígito de control.
 *
 * @param string $vat RIF venezolano.
 * @return bool       true si el dígito de control cuadra.
 */
function apg_nif_valida_ve( string $vat ): bool {
	$vat = preg_replace( '/^VE/', '', $vat );

	// RIF de comunas (C), que python-stdnum no conoce: sólo forma.
	if ( preg_match( '/^C\d{9}$/', $vat ) ) {
		return true;
	}

	if ( ! preg_match( '/^[VEJPG]\d{9}$/', $vat ) ) {
		return false;
	}

	$tipos = array(
		'V' => 4,
		'E' => 8,
		'J' => 12,
		'P' => 16,
		'G' => 20,
	);
	$suma  = $tipos[ $vat[0] ] + apg_nif_suma_ponderada( substr( $vat, 1 ), array( 3, 2, 7, 6, 5, 4, 3, 2 ) );

	return '00987654321'[ $suma % 11 ] === $vat[9];
}

/**
 * Valida un NIT de Guatemala: hasta 12 caracteres, el último dígito o K (módulo 11).
 *
 * Los ceros a la izquierda no cuentan.
 *
 * @param string $vat NIT guatemalteco.
 * @return bool       true si el dígito verificador cuadra.
 */
function apg_nif_valida_gt( string $vat ): bool {
	// CUI/DPI de 13 cifras, que la SAT admite como NIT de las personas: sólo forma.
	if ( preg_match( '/^(GT)?\d{13}$/', $vat ) ) {
		return true;
	}

	$vat = ltrim( preg_replace( '/^GT/', '', $vat ), '0' );

	if ( ! preg_match( '/^\d{1,11}[0-9K]$/', $vat ) ) {
		return false;
	}

	$base = strrev( substr( $vat, 0, -1 ) );
	$suma = 0;
	for ( $i = 0, $total = strlen( $base ); $i < $total; $i++ ) {
		$suma += ( $i + 2 ) * (int) $base[ $i ];
	}
	$control = ( 11 - $suma % 11 ) % 11;

	return ( 10 === $control ? 'K' : (string) $control ) === substr( $vat, -1 );
}

/**
 * Valida un NIT de El Salvador (14 dígitos).
 *
 * Los NIT con correlativo (cifras 11 a 13) hasta 100 usan el cálculo antiguo y el resto el nuevo.
 *
 * @param string $vat NIT salvadoreño.
 * @return bool       true si el dígito verificador cuadra.
 */
function apg_nif_valida_sv( string $vat ): bool {
	$vat = preg_replace( '/^SV/', '', $vat );

	// DUI de 9 cifras, que desde 2021 vale también como NIT de las personas: sólo forma.
	if ( preg_match( '/^\d{9}$/', $vat ) ) {
		return true;
	}

	if ( ! preg_match( '/^[019]\d{13}$/', $vat ) ) {
		return false;
	}

	if ( (int) substr( $vat, 10, 3 ) <= 100 ) {
		$suma    = apg_nif_suma_ponderada( $vat, array( 14, 13, 12, 11, 10, 9, 8, 7, 6, 5, 4, 3, 2 ) );
		$control = $suma % 11 % 10;
	} else {
		$suma    = apg_nif_suma_ponderada( $vat, array( 2, 7, 6, 5, 4, 3, 2, 7, 6, 5, 4, 3, 2 ) );
		$control = ( 11 - $suma % 11 ) % 11 % 10;
	}

	return $control === (int) $vat[13];
}

/**
 * Valida un RUC de Paraguay: hasta 9 cifras, la última de control (módulo 11).
 *
 * @param string $vat RUC paraguayo.
 * @return bool       true si el dígito verificador cuadra.
 */
function apg_nif_valida_py( string $vat ): bool {
	$vat = preg_replace( '/^PY/', '', $vat );

	if ( ! preg_match( '/^\d{1,9}$/', $vat ) ) {
		return false;
	}

	$base = strrev( substr( $vat, 0, -1 ) );
	$suma = 0;
	for ( $i = 0, $total = strlen( $base ); $i < $total; $i++ ) {
		$suma += ( $i + 2 ) * (int) $base[ $i ];
	}

	return ( 11 - $suma % 11 ) % 11 % 10 === (int) substr( $vat, -1 );
}

/**
 * Valida un ICE de Marruecos: 15 cifras divisibles entre 97.
 *
 * @param string $vat ICE marroquí.
 * @return bool       true si el número es múltiplo de 97.
 */
function apg_nif_valida_ma( string $vat ): bool {
	$vat = preg_replace( '/^MA/', '', $vat );

	// Identifiant fiscal (IF), de 7 u 8 cifras y sin control público: sólo forma.
	if ( preg_match( '/^\d{7,8}$/', $vat ) ) {
		return true;
	}

	if ( ! preg_match( '/^\d{15}$/', $vat ) ) {
		return false;
	}

	$resto = 0;
	for ( $i = 0; $i < 15; $i++ ) {
		$resto = ( $resto * 10 + (int) $vat[ $i ] ) % 97;
	}

	return 0 === $resto;
}

/**
 * Valida una matrícula fiscal (MF) de Túnez. Solo formato: no lleva dígito de control.
 *
 * - Corta: 7 cifras (se completan con ceros a la izquierda) y la letra clave.
 * - Larga: además, código de IVA (A, P, B, D, N), categoría (M, P, C, N, E) y
 *   tres cifras de establecimiento, que deben ser 000 salvo en la categoría E.
 *
 * @param string $vat MF tunecina.
 * @return bool       true si el formato es correcto.
 */
function apg_nif_valida_tn( string $vat ): bool {
	$vat = preg_replace( '/^TN/', '', $vat );

	if ( preg_match( '/^(\d+)(.*)$/', $vat, $partes ) ) {
		$vat = str_pad( $partes[1], 7, '0', STR_PAD_LEFT ) . $partes[2];
	}

	if ( preg_match( '/^\d{7}[A-HJ-NP-TV-Z]$/', $vat ) ) {
		return true;
	}

	return (bool) preg_match( '/^\d{7}[A-HJ-NP-TV-Z][APBDN](?:[MPCN]000|E\d{3})$/', $vat );
}

/**
 * Valida un INN de Rusia: 10 cifras (empresas, un control) o 12 (personas, dos controles).
 *
 * @param string $vat INN ruso.
 * @return bool       true si los dígitos de control cuadran.
 */
function apg_nif_valida_ru( string $vat ): bool {
	$vat = preg_replace( '/^RU/', '', $vat );

	if ( preg_match( '/^\d{10}$/', $vat ) ) {
		return apg_nif_suma_ponderada( $vat, array( 2, 4, 10, 3, 5, 9, 4, 6, 8 ) ) % 11 % 10 === (int) $vat[9];
	}

	if ( preg_match( '/^\d{12}$/', $vat ) ) {
		$primero = apg_nif_suma_ponderada( $vat, array( 7, 2, 4, 10, 3, 5, 9, 4, 6, 8 ) ) % 11 % 10;
		// El segundo control se calcula sobre las diez cifras más el primer control calculado.
		$segundo = apg_nif_suma_ponderada( substr( $vat, 0, 10 ) . $primero, array( 3, 7, 2, 4, 10, 3, 5, 9, 4, 6, 8 ) ) % 11 % 10;

		return $primero === (int) $vat[10] && $segundo === (int) $vat[11];
	}

	return false;
}

/**
 * Valida un número de registro fiscal de Egipto. Solo formato: 9 cifras, sin control.
 *
 * @param string $vat Número egipcio.
 * @return bool       true si tiene 9 cifras.
 */
function apg_nif_valida_eg( string $vat ): bool {
	return (bool) preg_match( '/^\d{9}$/', preg_replace( '/^EG/', '', $vat ) );
}

/**
 * Valida un VÖEN de Azerbaiyán: 10 cifras (9 se completan con un cero), la novena
 * de control (módulo 11) y la décima 1 o 2.
 *
 * @param string $vat VÖEN azerí.
 * @return bool       true si es válido.
 */
function apg_nif_valida_az( string $vat ): bool {
	$vat = preg_replace( '/^AZ/', '', $vat );
	if ( 9 === strlen( $vat ) ) {
		$vat = '0' . $vat;
	}

	if ( ! preg_match( '/^\d{8}\d[12]$/', $vat ) ) {
		return false;
	}

	// Con resto 10 no hay dígito posible: el número no es válido.
	return apg_nif_suma_ponderada( $vat, array( 4, 1, 8, 6, 2, 7, 5, 3 ) ) % 11 === (int) $vat[8];
}

/**
 * Valida un PIN de Kenia. Solo formato: A o P, 9 cifras y una letra, sin control.
 *
 * @param string $vat PIN keniano.
 * @return bool       true si el formato es correcto.
 */
function apg_nif_valida_ke( string $vat ): bool {
	return (bool) preg_match( '/^[AP]\d{9}[A-Z]$/', preg_replace( '/^KE/', '', $vat ) );
}

/**
 * Valida un TIN de Ghana: P, C, G, Q o V, «00», 7 cifras y control (módulo 11, 10 = X).
 *
 * @param string $vat TIN ghanés.
 * @return bool       true si el dígito de control cuadra.
 */
function apg_nif_valida_gh( string $vat ): bool {
	// PIN de la Ghana Card (GHA-XXXXXXXXX-X), que sustituye al TIN de las personas: sólo
	// forma. Se mira antes de quitar el prefijo, porque empieza precisamente por «GH».
	if ( preg_match( '/^(GH)?GHA\d{10}$/', $vat ) ) {
		return true;
	}

	$vat = preg_replace( '/^GH/', '', $vat );

	if ( ! preg_match( '/^[PCGQV]00\d{7}[0-9X]$/', $vat ) ) {
		return false;
	}

	$suma = 0;
	for ( $i = 1; $i <= 9; $i++ ) {
		$suma += $i * (int) $vat[ $i ];
	}
	$control = $suma % 11;

	return ( 10 === $control ? 'X' : (string) $control ) === $vat[10];
}

/**
 * Valida un CNIC de Pakistán. Solo formato: 13 cifras, la primera una provincia (1-7)
 * y la última distinta de 0, sin control.
 *
 * @param string $vat CNIC paquistaní.
 * @return bool       true si el formato es correcto.
 */
function apg_nif_valida_pk( string $vat ): bool {
	$vat = preg_replace( '/^PK/', '', $vat );

	// CNIC de las personas (13 cifras) o NTN de las empresas (7 cifras y, a veces, una de
	// control): sólo forma.
	return (bool) preg_match( '/^([1-7]\d{11}[1-9]|\d{7}\d?)$/', $vat );
}
