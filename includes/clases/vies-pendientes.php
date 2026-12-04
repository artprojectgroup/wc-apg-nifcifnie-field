<?php
/**
 * Exenciones de IVA provisionales: pedidos que se hicieron sin IVA mientras VIES no
 * respondía y que hay que comprobar después.
 *
 * Sólo trabaja con el ajuste «Si VIES no responde» en «aplicar la exención y revisarla».
 * Los pedidos pendientes se guardan en una opción con sus ID (y no se buscan por
 * metadato), porque `wc_get_orders()` ignora `meta_query` en las tiendas que siguen con
 * el almacén clásico de pedidos y devolvería todos.
 *
 * Estado en el pedido (metadato `_apg_nif_vies`):
 * - `pendiente`: exención aplicada sin respuesta de VIES; se revisa cada hora.
 * - `confirmado`: VIES ha dado el número por válido; la exención era correcta.
 * - `no_valido`: VIES lo ha dado por no válido; la venta debía llevar IVA.
 * - `sin_verificar`: VIES no ha contestado en todo el plazo; hay que comprobarlo a mano.
 *
 * @package WC_APG_NIFCIFNIE_Field
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lista y revisión de exenciones provisionales.
 */
class APG_NIF_VIES_Pendientes {
	/** Opción con los ID de los pedidos pendientes. */
	const OPCION = 'apg_nif_vies_pendientes';

	/** Evento de WP-Cron que los revisa. */
	const EVENTO = 'apg_nif_revisa_vies';

	/** Metadato del pedido con el estado de la comprobación. */
	const META = '_apg_nif_vies';

	/** Metadato del pedido con el momento en que quedó pendiente. */
	const META_DESDE = '_apg_nif_vies_desde';

	/** Pedidos revisados como mucho en cada pasada, para no alargar la petición del cron. */
	const POR_PASADA = 20;

	/**
	 * Engancha la revisión y la programa sólo cuando hay algo que revisar.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::EVENTO, array( __CLASS__, 'revisa' ) );
		add_action( 'init', array( __CLASS__, 'programa' ) );
	}

	/**
	 * Programa la revisión cada hora si hay pedidos pendientes, y la quita si no.
	 *
	 * @return void
	 */
	public static function programa() {
		$programado = wp_next_scheduled( self::EVENTO );

		if ( ! empty( self::lista() ) ) {
			if ( ! $programado ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::EVENTO );
			}
		} elseif ( $programado ) {
			wp_clear_scheduled_hook( self::EVENTO );
		}
	}

	/**
	 * Indica si la tienda ha elegido aplicar la exención cuando VIES no responde.
	 *
	 * @return bool
	 */
	public static function activo(): bool {
		global $apg_nif_settings;

		return isset( $apg_nif_settings['vies_provisional'] ) && '1' === $apg_nif_settings['vies_provisional'];
	}

	/**
	 * Plazo durante el que se reintenta antes de darlo por no verificable.
	 *
	 * Hook: `apg_nif_vies_plazo_revision` (segundos; 7 días por defecto).
	 *
	 * @return int
	 */
	public static function plazo(): int {
		return max( HOUR_IN_SECONDS, (int) apply_filters( 'apg_nif_vies_plazo_revision', 7 * DAY_IN_SECONDS ) );
	}

	/**
	 * ID de los pedidos pendientes.
	 *
	 * @return int[]
	 */
	public static function lista( bool $fresca = false ): array {
		if ( $fresca ) {
			// Sin caché de objetos persistente, get_option() devolvería la copia de esta petición.
			wp_cache_delete( self::OPCION, 'options' );
		}

		return array_values( array_unique( array_map( 'absint', (array) get_option( self::OPCION, array() ) ) ) );
	}

	/**
	 * Guarda la lista de pendientes.
	 *
	 * @param int[] $ids ID de pedidos.
	 * @return void
	 */
	private static function guarda( array $ids ) {
		$ids = array_values( array_filter( array_unique( array_map( 'absint', $ids ) ) ) );

		if ( empty( $ids ) ) {
			delete_option( self::OPCION );
		} else {
			update_option( self::OPCION, $ids, false );
		}
	}

	/**
	 * Deja un pedido como exención provisional pendiente de VIES.
	 *
	 * @param WC_Order $pedido Pedido recién creado sin IVA.
	 * @return void
	 */
	public static function marca( $pedido ) {
		if ( ! $pedido instanceof WC_Order || 'pendiente' === $pedido->get_meta( self::META, true ) ) {
			return;
		}

		$pedido->update_meta_data( self::META, 'pendiente' );
		$pedido->update_meta_data( self::META_DESDE, time() );
		$pedido->add_order_note( __( 'VAT exemption applied without confirmation: VIES did not answer when the order was placed. The VAT number will be checked again every hour.', 'wc-apg-nifcifnie-field' ) );
		$pedido->save();

		$ids   = self::lista( true );
		$ids[] = $pedido->get_id();
		self::guarda( $ids );

		if ( ! wp_next_scheduled( self::EVENTO ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::EVENTO );
		}
	}

	/**
	 * NIF del pedido con el prefijo de país que espera VIES.
	 *
	 * @param WC_Order $pedido Pedido.
	 * @return array{0:string,1:string} [ NIF con prefijo, país de facturación ].
	 */
	private static function nif( $pedido ): array {
		$pais = strtoupper( (string) $pedido->get_billing_country() );
		$nif  = (string) $pedido->get_meta( '_billing_nif', true );

		if ( '' === trim( $nif ) ) {
			$nif = (string) $pedido->get_meta( '_shipping_nif', true );
		}

		$nif     = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $nif ) );
		$prefijo = substr( $nif, 0, 2 );

		// Grecia va en VIES como EL; el resto, con su código ISO.
		$paises_ue = array_merge( WC()->countries->get_european_union_countries(), array( 'EL', 'XI' ) );
		if ( '' !== $nif && ! in_array( $prefijo, $paises_ue, true ) ) {
			$nif = ( 'GR' === $pais ? 'EL' : $pais ) . $nif;
		}

		return array( $nif, $pais );
	}

	/**
	 * Revisa los pedidos pendientes contra VIES.
	 *
	 * Hook: `apg_nif_revisa_vies` (WP-Cron, cada hora mientras haya pendientes).
	 *
	 * @return void
	 */
	public static function revisa() {
		if ( ! isset( $GLOBALS['apg_nif_pedido'] ) || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$validador = $GLOBALS['apg_nif_pedido'];
		$ids       = self::lista();
		$quedan    = array();
		$avisos    = array();
		$revisados = 0;

		foreach ( $ids as $id ) {
			if ( $revisados >= self::POR_PASADA ) {
				$quedan[] = $id;
				continue;
			}

			$pedido = wc_get_order( $id );

			// Borrado, en la papelera o ya resuelto (por ejemplo, a mano): se deja de revisar.
			if ( ! $pedido || 'trash' === $pedido->get_status() || 'pendiente' !== $pedido->get_meta( self::META, true ) ) {
				continue;
			}

			++$revisados;
			list( $nif, $pais ) = self::nif( $pedido );
			$resultado          = '' === $nif ? false : $validador->apg_nif_comprobacion_vies( $nif, $pais );

			if ( true === $resultado ) {
				$pedido->update_meta_data( self::META, 'confirmado' );
				/* translators: %s: VAT number. */
				$pedido->add_order_note( sprintf( __( 'VIES has confirmed the VAT number %s: the VAT exemption of this order is correct.', 'wc-apg-nifcifnie-field' ), $nif ) );
				$pedido->save();
				continue;
			}

			if ( false === $resultado ) {
				$pedido->update_meta_data( self::META, 'no_valido' );
				/* translators: %s: VAT number. */
				$pedido->add_order_note( sprintf( __( 'VIES says the VAT number %s is not valid: this order should have been charged VAT.', 'wc-apg-nifcifnie-field' ), $nif ) );
				$pedido->save();
				$avisos[] = array( $pedido, 'no_valido' );
				continue;
			}

			// Sigue sin respuesta: se reintenta en la próxima pasada, hasta que se acabe el plazo.
			$desde = (int) $pedido->get_meta( self::META_DESDE, true );
			if ( $desde > 0 && time() - $desde >= self::plazo() ) {
				$pedido->update_meta_data( self::META, 'sin_verificar' );
				$pedido->add_order_note( __( 'VIES has not answered within the review period: check the VAT number by hand to confirm the VAT exemption.', 'wc-apg-nifcifnie-field' ) );
				$pedido->save();
				$avisos[] = array( $pedido, 'sin_verificar' );
				continue;
			}

			$quedan[] = $id;
		}

		// Las consultas a VIES pueden tardar: entretanto un pedido nuevo ha podido entrar en la
		// lista. Se vuelve a leer y se conserva lo añadido, para no perderlo al guardar.
		$nuevos = array_diff( self::lista( true ), $ids );
		$quedan = array_merge( $quedan, $nuevos );

		self::guarda( $quedan );
		self::avisa( $avisos );

		if ( empty( $quedan ) ) {
			wp_clear_scheduled_hook( self::EVENTO );
		}
	}

	/**
	 * Avisa a la tienda, en un solo correo, de los pedidos que necesitan su atención.
	 *
	 * Hook: `apg_nif_vies_destinatario_aviso` (correo; por defecto, el del administrador).
	 *
	 * @param array<int,array{0:WC_Order,1:string}> $avisos Pedido y estado.
	 * @return void
	 */
	private static function avisa( array $avisos ) {
		if ( empty( $avisos ) ) {
			return;
		}

		$lineas = array();
		foreach ( $avisos as $aviso ) {
			list( $pedido, $estado ) = $aviso;

			$motivo = 'no_valido' === $estado
				? __( 'VIES says the VAT number is not valid: the order should have been charged VAT.', 'wc-apg-nifcifnie-field' )
				: __( 'VIES has not answered for days: check the VAT number by hand.', 'wc-apg-nifcifnie-field' );

			$lineas[] = sprintf(
				'<li><a href="%1$s">%2$s</a> — %3$s</li>',
				esc_url( $pedido->get_edit_order_url() ),
				/* translators: %s: order number. */
				esc_html( sprintf( __( 'Order #%s', 'wc-apg-nifcifnie-field' ), $pedido->get_order_number() ) ),
				esc_html( $motivo )
			);
		}

		$titulo  = __( 'VAT exemptions to review', 'wc-apg-nifcifnie-field' );
		$cuerpo  = '<p>' . esc_html__( 'These orders were placed without VAT while VIES was not answering, and could not be confirmed afterwards:', 'wc-apg-nifcifnie-field' ) . '</p><ul>' . implode( '', $lineas ) . '</ul>';
		$para    = (string) apply_filters( 'apg_nif_vies_destinatario_aviso', get_option( 'admin_email' ) );
		$correos = WC()->mailer();

		/* translators: %s: site name. */
		$correos->send( $para, sprintf( __( '[%s] VAT exemptions to review', 'wc-apg-nifcifnie-field' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ), $correos->wrap_message( $titulo, $cuerpo ) );
	}
}

APG_NIF_VIES_Pendientes::init();
