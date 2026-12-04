<?php
/**
 * Consultas a los registros oficiales de empresas de países fuera de VIES.
 *
 * Cada consulta contesta si el número existe en el registro público del país:
 * - `true`: el registro lo encuentra.
 * - `false`: el registro dice que no existe.
 * - `null`: no se sabe (país sin registro consultable, servicio caído, respuesta rara, o
 *   un número que no tiene forma de número de empresa).
 *
 * Sólo se pregunta por números con forma de número de empresa: el de un particular (su
 * documento de identidad, que en muchos países es también su número fiscal) no está en
 * estos registros, y darlo por inexistente bloquearía su compra. El formato ya lo ha
 * comprobado el validador de cada país.
 *
 * Sólo se usan servicios públicos de la propia administración, gratuitos y sin clave.
 * Las respuestas concluyentes se guardan en caché: 30 días las que existen y 1 día las
 * que no, porque una empresa puede darse de alta en cualquier momento.
 *
 * @package WC_APG_NIFCIFNIE_Field
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registros oficiales consultables.
 */
class APG_NIF_Registros {
	/** Prefijo de la caché. */
	const CACHE = 'apg_reg_';

	/**
	 * Países con registro consultable y el método que lo consulta.
	 *
	 * Hook: `apg_nif_registros` (país ISO2 => callable que recibe el número sin prefijo
	 * y devuelve true/false/null), para añadir o quitar registros.
	 *
	 * @return array<string,callable>
	 */
	public static function registros(): array {
		return (array) apply_filters(
			'apg_nif_registros',
			array(
				'NO' => array( __CLASS__, 'noruega' ),
				'CH' => array( __CLASS__, 'suiza' ),
				'TH' => array( __CLASS__, 'tailandia' ),
				'SG' => array( __CLASS__, 'singapur' ),
				'IL' => array( __CLASS__, 'israel' ),
				'CO' => array( __CLASS__, 'colombia' ),
				'CZ' => array( __CLASS__, 'chequia' ),
				'FI' => array( __CLASS__, 'finlandia' ),
				'FR' => array( __CLASS__, 'francia' ),
			)
		);
	}

	/**
	 * Indica si hay registro consultable para un país.
	 *
	 * @param string $pais ISO2.
	 * @return bool
	 */
	public static function soporta( string $pais ): bool {
		$registros = self::registros();

		return isset( $registros[ strtoupper( $pais ) ] ) && is_callable( $registros[ strtoupper( $pais ) ] );
	}

	/**
	 * Consulta un número en el registro de su país, con caché.
	 *
	 * @param string $pais   ISO2.
	 * @param string $numero Número, con o sin prefijo de país.
	 * @return bool|null
	 */
	public static function consulta( string $pais, string $numero ): ?bool {
		$pais   = strtoupper( $pais );
		$numero = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $numero ) );

		if ( '' === $numero || ! self::soporta( $pais ) ) {
			return null;
		}

		$clave   = self::CACHE . md5( $pais . '_' . $numero );
		$guarda  = get_transient( $clave );
		if ( '1' === $guarda || '0' === $guarda ) {
			return '1' === $guarda;
		}

		$registros = self::registros();
		$resultado = call_user_func( $registros[ $pais ], $numero );

		if ( is_bool( $resultado ) ) {
			set_transient( $clave, $resultado ? '1' : '0', $resultado ? 30 * DAY_IN_SECONDS : DAY_IN_SECONDS );

			return $resultado;
		}

		return null;
	}

	/**
	 * Noruega: Enhetsregisteret de Brønnøysundregistrene (API abierta, sin clave).
	 *
	 * El número de organización tiene 9 cifras; el de IVA es el mismo con «NO» delante y
	 * «MVA» detrás. 200 si existe, 404 si no; una empresa borrada lleva `slettedato`.
	 *
	 * @param string $numero Número sin espacios.
	 * @return bool|null
	 */
	public static function noruega( string $numero ): ?bool {
		$cifras = preg_replace( '/^NO|MVA$/', '', $numero );
		if ( ! preg_match( '/^\d{9}$/', $cifras ) ) {
			return null;
		}

		$respuesta = wp_remote_get(
			'https://data.brreg.no/enhetsregisteret/api/enheter/' . $cifras,
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $respuesta ) ) {
			return null;
		}

		$codigo = (int) wp_remote_retrieve_response_code( $respuesta );
		if ( 404 === $codigo || 410 === $codigo ) {
			return false;
		}
		if ( 200 !== $codigo ) {
			return null;
		}

		$datos = json_decode( wp_remote_retrieve_body( $respuesta ) );
		if ( ! isset( $datos->organisasjonsnummer ) ) {
			return null;
		}

		return empty( $datos->slettedato );
	}

	/**
	 * Suiza: registro UID de la Oficina Federal de Estadística, servicio público SOAP sin
	 * clave (máximo 20 consultas por minuto y dirección IP).
	 *
	 * Se usa GetByUID y no ValidateVatNumber: ésta da por no válida a una empresa que
	 * existe y tributa dentro de un grupo de IVA (le pasa a Nestlé AG, por ejemplo).
	 *
	 * @param string $numero Número sin espacios: CHE123456789, con o sin MWST/TVA/IVA.
	 * @return bool|null
	 */
	public static function suiza( string $numero ): ?bool {
		$cifras = preg_replace( '/^(CHE|CH)|(MWST|TVA|IVA|HR)$/', '', $numero );
		if ( ! preg_match( '/^\d{9}$/', $cifras ) ) {
			return null;
		}

		if ( ! class_exists( 'SoapClient' ) ) {
			return null;
		}

		try {
			$soap      = new SoapClient(
				'https://www.uid-wse.admin.ch/V5.0/PublicServices.svc?wsdl',
				array(
					'connection_timeout' => 10,
					'exceptions'         => true,
				)
			);
			$respuesta = $soap->GetByUID(
				array(
					'uid' => array(
						'uidOrganisationIdCategorie' => 'CHE',
						'uidOrganisationId'          => $cifras,
					),
				)
			);
		} catch ( SoapFault $e ) {
			// Data_validation_failed: el dígito de control no cuadra. Lo demás (límite de
			// consultas, servicio caído) no dice nada del número.
			return false !== strpos( (string) $e->getMessage(), 'Data_validation_failed' ) ? false : null;
		} catch ( Throwable $e ) {
			return null;
		}

		if ( ! isset( $respuesta->GetByUIDResult ) ) {
			return null;
		}

		return ! empty( (array) $respuesta->GetByUIDResult );
	}

	/**
	 * Tailandia: servicio de consulta de contribuyentes de IVA del Revenue Department
	 * (SOAP público con el usuario y la contraseña `anonymous` que publica el propio
	 * organismo). La ruta antigua /serviceRD3/ ya no responde: se usa /jsonRD/.
	 *
	 * Devuelve la sede del contribuyente si el número de 13 cifras está dado de alta en
	 * el IVA, y «Data not found» si no.
	 *
	 * @param string $numero Número sin espacios, con o sin «TH» delante.
	 * @return bool|null
	 */
	public static function tailandia( string $numero ): ?bool {
		$cifras = preg_replace( '/^TH/', '', $numero );
		// Sólo los de personas jurídicas, que empiezan por 0: el número fiscal de un
		// particular es su documento de identidad y no está en el registro de IVA.
		if ( ! preg_match( '/^0\d{12}$/', $cifras ) ) {
			return null;
		}

		if ( ! class_exists( 'SoapClient' ) ) {
			return null;
		}

		try {
			$soap      = new SoapClient(
				'https://rdws.rd.go.th/jsonRD/vatserviceRD3.asmx?wsdl',
				array(
					'connection_timeout' => 10,
					'exceptions'         => true,
				)
			);
			$respuesta = $soap->Service(
				array(
					'username'     => 'anonymous',
					'password'     => 'anonymous',
					'TIN'          => $cifras,
					'Name'         => '',
					'ProvinceCode' => 0,
					'BranchNumber' => 0,
					'AmphurCode'   => 0,
				)
			);
		} catch ( Throwable $e ) {
			return null;
		}

		// El resultado es una cadena con JSON dentro; cada campo, un array.
		$datos = isset( $respuesta->ServiceResult ) ? json_decode( (string) $respuesta->ServiceResult ) : null;
		if ( ! is_object( $datos ) || ! isset( $datos->NID ) ) {
			return null;
		}

		if ( ! empty( $datos->NID ) ) {
			return true;
		}

		$error = isset( $datos->msgerr ) ? implode( ' ', (array) $datos->msgerr ) : '';

		return false !== stripos( $error, 'Data not found' ) ? false : null;
	}

	/**
	 * Hace una consulta GET y devuelve el JSON decodificado, o null si no hay respuesta útil.
	 *
	 * @param string $url URL completa.
	 * @return mixed|null
	 */
	private static function json( string $url ) {
		$respuesta = wp_remote_get(
			$url,
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $respuesta ) || 200 !== (int) wp_remote_retrieve_response_code( $respuesta ) ) {
			return null; // Caído, o límite de consultas superado (429): no dice nada del número.
		}

		return json_decode( wp_remote_retrieve_body( $respuesta ) );
	}

	/**
	 * Busca en un conjunto de datos CKAN (data.gov.sg, data.gov.il) si hay alguna fila con
	 * ese valor en esa columna.
	 *
	 * @param string $base     URL de `datastore_search`.
	 * @param string $recurso  Identificador del conjunto de datos.
	 * @param string $columna  Columna que se filtra.
	 * @param string        $valor    Valor buscado.
	 * @param callable|null $vigente  Opcional: recibe la fila encontrada y dice si sigue vigente.
	 * @return bool|null
	 */
	private static function ckan( string $base, string $recurso, string $columna, string $valor, ?callable $vigente = null ): ?bool {
		$datos = self::json(
			add_query_arg(
				array(
					'resource_id' => $recurso,
					'limit'       => 1,
					'filters'     => rawurlencode( wp_json_encode( array( $columna => $valor ), JSON_UNESCAPED_UNICODE ) ),
				),
				$base
			)
		);

		if ( ! isset( $datos->success, $datos->result->records ) || true !== $datos->success ) {
			return null;
		}

		if ( empty( $datos->result->records ) ) {
			return false;
		}

		return null === $vigente || (bool) call_user_func( $vigente, $datos->result->records[0] );
	}

	/**
	 * Singapur: entidades registradas en ACRA, publicadas por el Gobierno en data.gov.sg
	 * (Singapore Open Data Licence; sin clave, 4 consultas cada 10 segundos).
	 *
	 * @param string $numero UEN sin espacios, con o sin «SG» delante.
	 * @return bool|null
	 */
	public static function singapur( string $numero ): ?bool {
		$uen = preg_replace( '/^SG(?=\d)/', '', $numero );
		// Formas del UEN: negocio (8 cifras y letra), sociedad local (9 cifras y letra) y
		// otras entidades (T/S/R, 2 cifras, 2 letras, 4 cifras y letra). El documento de un
		// particular (S/T/F/G, 7 cifras y letra) no es un UEN y no se consulta.
		if ( ! preg_match( '/^(\d{8}[A-Z]|\d{9}[A-Z]|[TSR]\d{2}[A-Z]{2}\d{4}[A-Z])$/', $uen ) ) {
			return null;
		}

		// El conjunto incluye las entidades dadas de baja («Deregistered»): ésas ya no existen.
		return self::ckan(
			'https://data.gov.sg/api/action/datastore_search',
			'd_3f960c10fed6145404ca7b821f263b87',
			'uen',
			$uen,
			static function ( $fila ) {
				return ! isset( $fila->uen_status_desc ) || 'deregistered' !== strtolower( trim( (string) $fila->uen_status_desc ) );
			}
		);
	}

	/**
	 * Israel: registro de sociedades del Ministerio de Justicia en data.gov.il, actualizado
	 * a diario. El número de sociedad (9 cifras) es también su número de IVA. Sólo cubre
	 * sociedades: el número de un autónomo no está y daría «no existe», así que únicamente
	 * se consultan los que empiezan por 5, que son los de las sociedades.
	 *
	 * @param string $numero Número sin espacios, con o sin «IL» delante.
	 * @return bool|null
	 */
	public static function israel( string $numero ): ?bool {
		$cifras = preg_replace( '/^IL/', '', $numero );
		if ( ! preg_match( '/^5\d{8}$/', $cifras ) ) {
			return null;
		}

		return self::ckan( 'https://data.gov.il/api/3/action/datastore_search', 'f004176c-b85f-4542-8901-7b3176f9a054', 'מספר חברה', $cifras );
	}

	/**
	 * Colombia: Registro Único Empresarial y Social (RUES), publicado por Confecámaras en
	 * datos.gov.co (CC BY-SA 4.0), con hasta un mes de retraso. El registro guarda el NIT
	 * sin el dígito de verificación, que el validador de formato ya ha comprobado. Sólo
	 * recoge a quien está inscrito en una cámara de comercio: un NIT de una entidad pública
	 * o de una persona sin actividad mercantil puede no estar, así que su ausencia en una
	 * consulta reciente cuenta como «no existe» sólo para los NIT de empresa (empiezan por 8 o 9).
	 *
	 * @param string $numero NIT sin espacios ni guiones, con el dígito de verificación.
	 * @return bool|null
	 */
	public static function colombia( string $numero ): ?bool {
		$cifras = preg_replace( '/^CO/', '', $numero );
		if ( ! preg_match( '/^\d{9,16}$/', $cifras ) ) {
			return null;
		}

		$nit   = substr( $cifras, 0, -1 );
		$datos = self::json(
			add_query_arg(
				array(
					'nit'     => $nit,
					'$select' => 'nit',
					'$limit'  => 1,
				),
				'https://www.datos.gov.co/resource/c82u-588k.json'
			)
		);

		if ( ! is_array( $datos ) ) {
			return null;
		}
		if ( ! empty( $datos ) ) {
			return true;
		}

		// Un NIT de empresa tiene 9 cifras sin el dígito; una cédula de 8 que empiece por 8 o 9
		// (las de Bogotá, por ejemplo) es de una persona y su ausencia no dice nada.
		return 9 === strlen( $nit ) && in_array( $nit[0], array( '8', '9' ), true ) ? false : null;
	}

	/**
	 * Hace una consulta GET y devuelve el código HTTP y el JSON decodificado.
	 *
	 * @param string $url URL completa.
	 * @return array{0:int,1:mixed} [ código (0 si no hubo respuesta), datos ].
	 */
	private static function get( string $url ): array {
		$respuesta = wp_remote_get(
			$url,
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $respuesta ) ) {
			return array( 0, null );
		}

		return array( (int) wp_remote_retrieve_response_code( $respuesta ), json_decode( wp_remote_retrieve_body( $respuesta ) ) );
	}

	/**
	 * Chequia: ARES, registro de agentes económicos del Ministerio de Hacienda checo (API
	 * REST abierta). Sólo el IČO de 8 cifras, que es el número de las empresas y de los
	 * autónomos; el DIČ de 9 o 10 cifras de un particular es su número de nacimiento.
	 *
	 * @param string $numero Número sin espacios, con o sin «CZ» delante.
	 * @return bool|null
	 */
	public static function chequia( string $numero ): ?bool {
		$cifras = preg_replace( '/^CZ/', '', $numero );
		if ( ! preg_match( '/^\d{8}$/', $cifras ) ) {
			return null;
		}

		list( $codigo, $datos ) = self::get( 'https://ares.gov.cz/ekonomicke-subjekty-v-be/rest/ekonomicke-subjekty/' . $cifras );
		if ( 404 === $codigo ) {
			return false;
		}

		return 200 === $codigo && isset( $datos->ico ) ? true : null;
	}

	/**
	 * Finlandia: datos abiertos del registro mercantil (PRH/YTJ), sin clave. El número de
	 * IVA es el Y-tunnus sin el guion: 1234567-8 se escribe FI12345678.
	 *
	 * @param string $numero Número sin espacios ni guiones, con o sin «FI» delante.
	 * @return bool|null
	 */
	public static function finlandia( string $numero ): ?bool {
		$cifras = preg_replace( '/^FI/', '', $numero );
		if ( ! preg_match( '/^\d{8}$/', $cifras ) ) {
			return null;
		}

		list( $codigo, $datos ) = self::get( 'https://avoindata.prh.fi/opendata-ytj-api/v3/companies?businessId=' . substr( $cifras, 0, 7 ) . '-' . substr( $cifras, 7 ) );
		if ( 200 !== $codigo || ! isset( $datos->totalResults ) ) {
			return null;
		}

		return (int) $datos->totalResults > 0;
	}

	/**
	 * Francia: API Recherche d'entreprises de la DINUM, sobre el registro SIRENE del INSEE
	 * (incluye los autónomos, también los que piden que no se publiquen sus datos). El
	 * número de IVA francés es la clave de 2 caracteres seguida del SIREN de 9 cifras.
	 *
	 * @param string $numero SIREN, SIRET o número de IVA, con o sin «FR» delante.
	 * @return bool|null
	 */
	public static function francia( string $numero ): ?bool {
		$cifras = preg_replace( '/^FR/', '', $numero );
		if ( preg_match( '/^[0-9A-Z]{2}(\d{9})$/', $cifras, $partes ) ) {
			$siren = $partes[1];
		} elseif ( preg_match( '/^(\d{9})(\d{5})?$/', $cifras, $partes ) ) {
			$siren = $partes[1];
		} else {
			return null;
		}

		list( $codigo, $datos ) = self::get( 'https://recherche-entreprises.api.gouv.fr/search?per_page=1&q=' . $siren );
		if ( 200 !== $codigo || ! isset( $datos->results ) || ! is_array( $datos->results ) ) {
			return null;
		}

		// La búsqueda es de texto libre: sólo vale una coincidencia exacta del SIREN.
		foreach ( $datos->results as $empresa ) {
			if ( isset( $empresa->siren ) && $siren === (string) $empresa->siren ) {
				return true;
			}
		}

		return false;
	}
}
