<?php
/**
 * Generador de PDF sin dependencias: un presupuesto en A4 con la marca del producto.
 *
 * Se escribe a mano porque un plugin de wordpress.org no puede traer Composer ni una librería
 * de 3 MB para pintar una tabla: fuente Helvetica (estándar 14), texto, líneas y rectángulos.
 *
 * @package EncadenaCRM
 */

defined( 'ABSPATH' ) || exit;

/**
 * PDF mínimo, en memoria.
 */
class Encadena_CRM_PDF {

	const ANCHO = 595.28; // A4 en puntos.
	const ALTO  = 841.89;
	const MARGEN = 46.0;

	/**
	 * Operaciones de la página en curso.
	 *
	 * @var string
	 */
	private $flujo = '';

	/**
	 * Flujos de las páginas ya cerradas.
	 *
	 * @var string[]
	 */
	private $paginas = array();

	/**
	 * Anchos de Helvetica para las posiciones ASCII 32..126 (milésimas de em).
	 *
	 * @var int[]
	 */
	private static $anchos = array(
		278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
		556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
		1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
		667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
		333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
		556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
	);

	/**
	 * Arranca un documento.
	 */
	public function __construct() {
		$this->paginas = array();
		$this->flujo   = '';
	}

	/**
	 * Convierte UTF-8 a WinAnsi (Latin-1) y escapa para una cadena PDF.
	 *
	 * @param string $texto Texto.
	 * @return string
	 */
	private function cadena( $texto ) {
		$texto = (string) $texto;
		$conv  = @iconv( 'UTF-8', 'ISO-8859-15//TRANSLIT', $texto );
		if ( false === $conv ) {
			$conv = preg_replace( '/[^\x20-\x7E]/', '?', $texto );
		}
		// WinAnsiEncoding pone el euro en 0x80, pero ISO-8859-15 lo deja en 0xA4.
		$conv = str_replace( "\xA4", "\x80", $conv );
		$conv = str_replace( array( '\\', '(', ')', "\r", "\n" ), array( '\\\\', '\\(', '\\)', ' ', ' ' ), $conv );
		return $conv;
	}

	/**
	 * Anchura real de un texto.
	 *
	 * @param string $texto    Texto.
	 * @param float  $tam      Tamaño en puntos.
	 * @param bool   $negrita  Negrita.
	 * @return float
	 */
	public function ancho( $texto, $tam = 10, $negrita = false ) {
		$total = 0.0;
		$largo = strlen( $texto );
		for ( $i = 0; $i < $largo; $i++ ) {
			$c = ord( $texto[ $i ] );
			$w = ( $c >= 32 && $c <= 126 ) ? self::$anchos[ $c - 32 ] : 556;
			$total += $w;
		}
		$total = $total / 1000 * $tam;
		return $negrita ? $total * 1.05 : $total;
	}

	/**
	 * Corta un texto en líneas que caben en un ancho.
	 *
	 * @param string $texto Texto.
	 * @param float  $max   Ancho máximo en puntos.
	 * @param float  $tam   Tamaño.
	 * @param bool   $neg   Negrita.
	 * @param int    $lineas Máximo de líneas (0 = sin límite).
	 * @return string[]
	 */
	public function partir( $texto, $max, $tam = 10, $neg = false, $lineas = 0 ) {
		$palabras = preg_split( '/\s+/u', trim( (string) $texto ) );
		$salida   = array();
		$actual   = '';
		foreach ( (array) $palabras as $palabra ) {
			$prueba = '' === $actual ? $palabra : $actual . ' ' . $palabra;
			if ( $this->ancho( $prueba, $tam, $neg ) <= $max || '' === $actual ) {
				$actual = $prueba;
			} else {
				$salida[] = $actual;
				$actual   = $palabra;
				if ( $lineas && count( $salida ) >= $lineas ) {
					break;
				}
			}
		}
		if ( '' !== $actual && ( ! $lineas || count( $salida ) < $lineas ) ) {
			$salida[] = $actual;
		}
		return $salida;
	}

	/**
	 * Nueva página y reinicia el flujo.
	 */
	public function nueva_pagina() {
		if ( '' !== trim( $this->flujo ) ) {
			$this->paginas[] = $this->flujo;
		}
		$this->flujo = '';
	}

	/**
	 * Texto.
	 *
	 * @param float  $x       X desde la izquierda.
	 * @param float  $y       Y desde abajo.
	 * @param string $texto   Texto.
	 * @param float  $tam     Tamaño.
	 * @param bool   $negrita Negrita.
	 * @param array  $rgb     [r,g,b] 0..1.
	 */
	public function texto( $x, $y, $texto, $tam = 10, $negrita = false, $rgb = array( 0.16, 0.20, 0.25 ) ) {
		if ( '' === (string) $texto ) {
			return;
		}
		$fuente = $negrita ? 'F2' : 'F1';
		$this->flujo .= sprintf(
			"BT /%s %.2F Tf %.3F %.3F %.3F rg 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\n",
			$fuente,
			$tam,
			$rgb[0],
			$rgb[1],
			$rgb[2],
			$x,
			self::ALTO - $y,
			$this->cadena( $texto )
		);
	}

	/**
	 * Texto alineado a la derecha.
	 *
	 * @param float  $derecha X del borde derecho.
	 * @param float  $y       Y desde arriba.
	 * @param string $texto   Texto.
	 * @param float  $tam     Tamaño.
	 * @param bool   $negrita Negrita.
	 * @param array  $rgb     Color.
	 */
	public function texto_derecha( $derecha, $y, $texto, $tam = 10, $negrita = false, $rgb = array( 0.16, 0.20, 0.25 ) ) {
		$this->texto( $derecha - $this->ancho( $texto, $tam, $negrita ), $y, $texto, $tam, $negrita, $rgb );
	}

	/**
	 * Rectángulo relleno.
	 *
	 * @param float $x       X.
	 * @param float $y       Y desde arriba.
	 * @param float $ancho   Ancho.
	 * @param float $alto    Alto.
	 * @param array $rgb     Color.
	 */
	public function rect( $x, $y, $ancho, $alto, $rgb = array( 0.06, 0.11, 0.18 ) ) {
		$this->flujo .= sprintf(
			"%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n",
			$rgb[0],
			$rgb[1],
			$rgb[2],
			$x,
			self::ALTO - $y - $alto,
			$ancho,
			$alto
		);
	}

	/**
	 * Línea horizontal.
	 *
	 * @param float $x1  X inicial.
	 * @param float $y   Y desde arriba.
	 * @param float $x2  X final.
	 * @param array $rgb Color.
	 */
	public function linea( $x1, $y, $x2, $rgb = array( 0.89, 0.91, 0.93 ) ) {
		$this->flujo .= sprintf(
			"%.3F %.3F %.3F RG 0.6 w %.2F %.2F m %.2F %.2F l S\n",
			$rgb[0],
			$rgb[1],
			$rgb[2],
			$x1,
			self::ALTO - $y,
			$x2,
			self::ALTO - $y
		);
	}

	/**
	 * Cierra el documento y devuelve los bytes.
	 *
	 * @return string
	 */
	public function salida() {
		$flujos = $this->paginas;
		if ( '' !== trim( $this->flujo ) ) {
			$flujos[] = $this->flujo;
		}
		if ( ! $flujos ) {
			$flujos[] = '';
		}

		$objetos = array(
			1 => '<< /Type /Catalog /Pages 2 0 R >>',
			3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
			4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
		);

		$kids = array();
		$n    = 5;
		foreach ( $flujos as $flujo ) {
			$pagina          = $n;
			$contenido       = $n + 1;
			$kids[]          = $pagina . ' 0 R';
			$objetos[ $pagina ] = sprintf(
				'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
				self::ANCHO,
				self::ALTO,
				$contenido
			);
			$objetos[ $contenido ] = sprintf( "<< /Length %d >>\nstream\n%sendstream", strlen( $flujo ), $flujo );
			$n += 2;
		}
		$objetos[2] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . count( $kids ) . ' >>';
		ksort( $objetos );

		$pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$pos = array();
		foreach ( $objetos as $num => $cuerpo ) {
			$pos[ $num ] = strlen( $pdf );
			$pdf        .= $num . " 0 obj\n" . $cuerpo . "\nendobj\n";
		}
		$inicio_xref = strlen( $pdf );
		$pdf        .= 'xref' . "\n0 " . ( count( $objetos ) + 1 ) . "\n";
		$pdf        .= "0000000000 65535 f \n";
		foreach ( $objetos as $num => $cuerpo ) {
			$pdf .= sprintf( "%010d 00000 n \n", $pos[ $num ] );
		}
		$pdf .= 'trailer' . "\n<< /Size " . ( count( $objetos ) + 1 ) . " /Root 1 0 R >>\n";
		$pdf .= "startxref\n" . $inicio_xref . "\n%%EOF\n";
		return $pdf;
	}

	/* ── Documento concreto: presupuesto ───────────────────────────────── */

	/**
	 * Pinta un presupuesto completo y devuelve el PDF.
	 *
	 * @param array $p        Fila del presupuesto (numero, fecha, validez_dias, estado…).
	 * @param array $lineas   Líneas (concepto, detalle, cantidad, precio, iva).
	 * @param array $cliente  [razon, nif, email, telefono, direccion].
	 * @param array $opciones [titulo, notas, condiciones, aceptado_at, aceptado_ip, empresa].
	 * @return string
	 */
	public static function presupuesto( $p, $lineas, $cliente = array(), $opciones = array() ) {
		$doc  = new self();
		$azul = array( 0.06, 0.11, 0.18 );
		$brasa = array( 0.92, 0.38, 0.16 );

		// Cabecera de marca.
		$doc->rect( 0, 0, self::ANCHO, 92, $azul );
		$doc->texto( self::MARGEN, 40, 'ENCADENA', 20, true, array( 1, 1, 1 ) );
		$doc->texto( self::MARGEN + 132, 40, '· CRM', 12, false, array( 0.69, 0.75, 0.83 ) );
		$doc->texto( self::MARGEN, 62, __( 'Quote', 'encadena-crm' ), 9, false, array( 0.69, 0.75, 0.83 ) );

		$doc->texto_derecha( self::ANCHO - self::MARGEN, 34, (string) $p['numero'], 16, true, array( 1, 1, 1 ) );
		$doc->texto_derecha( self::ANCHO - self::MARGEN, 54, self::fecha_es( $p['fecha'] ), 10, false, array( 0.69, 0.75, 0.83 ) );

		// Datos del cliente.
		$y = 126;
		$doc->texto( self::MARGEN, $y, __( 'FOR', 'encadena-crm' ), 8, true, array( 0.55, 0.60, 0.67 ) );
		$y += 18;
		$razon = ! empty( $cliente['razon'] ) ? $cliente['razon'] : __( 'Client not assigned', 'encadena-crm' );
		$doc->texto( self::MARGEN, $y, $razon, 12, true );
		$y += 15;
		foreach ( array( 'nif' => 'NIF ', 'email' => '', 'telefono' => 'Tel. ' ) as $campo => $etiqueta ) {
			if ( ! empty( $cliente[ $campo ] ) ) {
				$doc->texto( self::MARGEN, $y, $etiqueta . $cliente[ $campo ], 9, false, array( 0.44, 0.48, 0.54 ) );
				$y += 12;
			}
		}

		// Título del presupuesto y validez.
		$doc->texto( self::MARGEN + 300, 126, __( 'SUBJECT', 'encadena-crm' ), 8, true, array( 0.55, 0.60, 0.67 ) );
		$lineas_titulo = $doc->partir( (string) ( $opciones['titulo'] ?? '' ), 200, 10, false, 3 );
		$yy = 144;
		foreach ( $lineas_titulo as $t ) {
			$doc->texto( self::MARGEN + 300, $yy, $t, 10, false );
			$yy += 12;
		}
		$doc->texto( self::MARGEN + 300, $yy + 4, /* translators: %d: number of days the quote is valid. */ sprintf( __( 'Valid for %d days', 'encadena-crm' ), (int) $p['validez_dias'] ), 9, false, array( 0.44, 0.48, 0.54 ) );

		// Tabla de líneas.
		$y = 214;
		$doc->rect( self::MARGEN, $y, self::ANCHO - 2 * self::MARGEN, 22, array( 0.96, 0.97, 0.98 ) );
		$doc->texto( self::MARGEN + 8, $y + 15, __( 'ITEM', 'encadena-crm' ), 8, true, array( 0.35, 0.40, 0.47 ) );
		$doc->texto( 386, $y + 15, __( 'QTY', 'encadena-crm' ), 8, true, array( 0.35, 0.40, 0.47 ) );
		$doc->texto_derecha( 468, $y + 15, __( 'PRICE', 'encadena-crm' ), 8, true, array( 0.35, 0.40, 0.47 ) );
		$doc->texto_derecha( 508, $y + 15, __( 'VAT', 'encadena-crm' ), 8, true, array( 0.35, 0.40, 0.47 ) );
		$doc->texto_derecha( self::ANCHO - self::MARGEN - 8, $y + 15, __( 'AMOUNT', 'encadena-crm' ), 8, true, array( 0.35, 0.40, 0.47 ) );
		$y += 22;

		$subtotal = 0.0;
		$cuotas   = array();
		foreach ( (array) $lineas as $l ) {
			$cant   = (float) $l['cantidad'];
			$precio = (float) $l['precio'];
			$iva    = (float) $l['iva'];
			$base   = $cant * $precio;
			// Clave de texto: un float como clave de array se convierte a entero y
			// dos tipos distintos (21 y 21,5) acabarían sumados en el mismo cajón.
			$clave  = (string) $iva;
			$subtotal += $base;
			if ( ! isset( $cuotas[ $clave ] ) ) {
				$cuotas[ $clave ] = 0.0;
			}
			$cuotas[ $clave ] += $base * $iva / 100;

			$concepto = $doc->partir( (string) $l['concepto'], 250, 10, true, 2 );
			$alto     = 22 + ( count( $concepto ) - 1 ) * 12;
			if ( $y + $alto > self::ALTO - 190 ) {
				$doc->nueva_pagina();
				$y = 120;
			}
			$doc->texto( self::MARGEN + 8, $y + 15, $concepto[0], 10, true );
			if ( isset( $concepto[1] ) ) {
				$doc->texto( self::MARGEN + 8, $y + 27, $concepto[1], 10, true );
			}
			$doc->texto( 386, $y + 15, self::numero( $cant ), 10 );
			$doc->texto_derecha( 468, $y + 15, self::dinero( $precio ), 10 );
			$doc->texto_derecha( 508, $y + 15, self::numero( $iva ) . ' %', 10 );
			$doc->texto_derecha( self::ANCHO - self::MARGEN - 8, $y + 15, self::dinero( $base ), 10 );
			if ( ! empty( $l['detalle'] ) ) {
				$doc->texto( self::MARGEN + 8, $y + 27, mb_substr( (string) $l['detalle'], 0, 90 ), 8, false, array( 0.50, 0.54, 0.60 ) );
			}
			$y += $alto;
			$doc->linea( self::MARGEN, $y, self::ANCHO - self::MARGEN );
		}

		// Totales.
		$y += 16;
		$doc->texto_derecha( 468, $y, __( 'Tax base', 'encadena-crm' ), 9, false, array( 0.44, 0.48, 0.54 ) );
		$doc->texto_derecha( self::ANCHO - self::MARGEN - 8, $y, self::dinero( $subtotal ), 10 );
		$y += 15;
		foreach ( $cuotas as $tipo => $cuota ) {
			$doc->texto_derecha( 468, $y, __( 'VAT', 'encadena-crm' ) . ' ' . self::numero( (float) $tipo ) . ' %', 9, false, array( 0.44, 0.48, 0.54 ) );
			$doc->texto_derecha( self::ANCHO - self::MARGEN - 8, $y, self::dinero( $cuota ), 10 );
			$y += 15;
		}
		$doc->linea( 300, $y - 2, self::ANCHO - self::MARGEN );
		$y += 14;
		$doc->texto_derecha( 468, $y, __( 'TOTAL', 'encadena-crm' ), 12, true, $azul );
		$doc->texto_derecha( self::ANCHO - self::MARGEN - 8, $y, self::dinero( $subtotal + array_sum( $cuotas ) ) . ' €', 14, true, $azul );

		// Notas y condiciones.
		$y += 36;
		if ( ! empty( $opciones['notas'] ) ) {
			$doc->texto( self::MARGEN, $y, __( 'Notes', 'encadena-crm' ), 8, true, array( 0.55, 0.60, 0.67 ) );
			$y += 14;
			foreach ( $doc->partir( $opciones['notas'], 460, 9 ) as $t ) {
				$doc->texto( self::MARGEN, $y, $t, 9, false, array( 0.35, 0.40, 0.47 ) );
				$y += 12;
			}
			$y += 8;
		}
		if ( ! empty( $opciones['condiciones'] ) ) {
			$doc->texto( self::MARGEN, $y, __( 'Terms', 'encadena-crm' ), 8, true, array( 0.55, 0.60, 0.67 ) );
			$y += 14;
			foreach ( $doc->partir( $opciones['condiciones'], 460, 8 ) as $t ) {
				$doc->texto( self::MARGEN, $y, $t, 8, false, array( 0.44, 0.48, 0.54 ) );
				$y += 11;
			}
		}

		// Pie: aceptación registrada.
		$pie_y = self::ALTO - 58;
		$doc->linea( self::MARGEN, $pie_y - 12, self::ANCHO - self::MARGEN );
		if ( ! empty( $opciones['aceptado_at'] ) ) {
			$doc->texto(
				self::MARGEN,
				$pie_y,
				/* translators: 1: date, 2: IP address. */ sprintf( __( 'Accepted by the client on %1$s from %2$s.', 'encadena-crm' ), self::fecha_es( $opciones['aceptado_at'] ), ( $opciones['aceptado_ip'] ? $opciones['aceptado_ip'] : __( 'IP not recorded', 'encadena-crm' ) ) ),
				8,
				true,
				array( 0.06, 0.45, 0.32 )
			);
		} else {
			$doc->texto( self::MARGEN, $pie_y, /* translators: %s: site URL. */ sprintf( __( 'Quote issued with Encadena CRM · %s', 'encadena-crm' ), home_url() ), 8, false, array( 0.55, 0.60, 0.67 ) );
		}

		return $doc->salida();
	}

	/**
	 * Fecha MySQL a dd/mm/aaaa.
	 *
	 * @param string $mysql Fecha.
	 * @return string
	 */
	public static function fecha_es( $mysql ) {
		$ts = $mysql ? strtotime( $mysql ) : time();
		return $ts ? wp_date( 'd/m/Y', $ts ) : '—';
	}

	/**
	 * Número sin ceros de más: 2 en vez de 2,00; 2,5 en vez de 2,50.
	 *
	 * @param float $n Número.
	 * @return string
	 */
	public static function numero( $n ) {
		$texto = number_format_i18n( (float) $n, 2 );
		$sep   = false !== strpos( $texto, ',' ) ? ',' : '.';
		$pos   = strpos( $texto, $sep );
		if ( false === $pos ) {
			return $texto;
		}
		$entero = substr( $texto, 0, $pos );
		$deci   = rtrim( substr( $texto, $pos + 1 ), '0' );
		return '' === $deci ? $entero : $entero . $sep . $deci;
	}

	/**
	 * Importe con separador de miles y dos decimales.
	 *
	 * @param float $n Importe.
	 * @return string
	 */
	public static function dinero( $n ) {
		return number_format_i18n( (float) $n, 2 );
	}
}
