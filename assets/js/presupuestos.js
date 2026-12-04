/**
 * Líneas del presupuesto: añadir, quitar y totales en vivo.
 * El servidor vuelve a calcular los totales al guardar; esto es solo para verlos mientras se escribe.
 */
(() => {
	'use strict';

	const tabla = document.getElementById( 'ecrm-lineas' );
	if ( ! tabla ) {
		return;
	}
	const cuerpo = tabla.querySelector( 'tbody' );
	const ivaDef = document.getElementById( 'ecrm-iva-def' );

	const numero = ( valor ) => {
		const n = parseFloat( String( valor || '0' ).replace( ',', '.' ) );
		return Number.isFinite( n ) ? n : 0;
	};

	const euros = ( n ) =>
		n.toLocaleString( 'es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 } ) + ' €';

	const recalcular = () => {
		let base = 0;
		let cuota = 0;
		cuerpo.querySelectorAll( '.ecrm-linea' ).forEach( ( fila ) => {
			const cant = numero( fila.querySelector( '.ecrm-cant' ).value );
			const precio = numero( fila.querySelector( '.ecrm-precio' ).value );
			const iva = numero( fila.querySelector( '.ecrm-iva' ).value );
			const importe = cant * precio;
			base += importe;
			cuota += ( importe * iva ) / 100;
			fila.querySelector( '.ecrm-importe' ).textContent = euros( importe );
		} );
		document.getElementById( 'ecrm-base' ).textContent = euros( base );
		document.getElementById( 'ecrm-cuota' ).textContent = euros( cuota );
		document.getElementById( 'ecrm-total' ).textContent = euros( base + cuota );
	};

	const escuchar = ( fila ) => {
		fila.querySelectorAll( 'input' ).forEach( ( input ) => input.addEventListener( 'input', recalcular ) );
	};

	const nuevaFila = () => {
		const fila = cuerpo.querySelector( '.ecrm-linea' ).cloneNode( true );
		fila.querySelectorAll( 'input' ).forEach( ( input ) => {
			if ( input.classList.contains( 'ecrm-iva' ) ) {
				input.value = ivaDef && ivaDef.value !== '' ? ivaDef.value : '21';
			} else if ( input.classList.contains( 'ecrm-cant' ) ) {
				input.value = '1';
			} else {
				input.value = '';
			}
		} );
		return fila;
	};

	document.getElementById( 'ecrm-anadir-linea' ).addEventListener( 'click', () => {
		const fila = nuevaFila();
		cuerpo.appendChild( fila );
		escuchar( fila );
		fila.querySelector( 'input' ).focus();
		recalcular();
	} );

	cuerpo.addEventListener( 'click', ( evento ) => {
		if ( ! evento.target.classList.contains( 'ecrm-quitar' ) ) {
			return;
		}
		const filas = cuerpo.querySelectorAll( '.ecrm-linea' );
		if ( filas.length === 1 ) {
			// No se deja el formulario sin líneas: se vacía la que queda.
			filas[ 0 ].querySelectorAll( 'input' ).forEach( ( i ) => {
				if ( ! i.classList.contains( 'ecrm-iva' ) && ! i.classList.contains( 'ecrm-cant' ) ) {
					i.value = '';
				}
			} );
		} else {
			evento.target.closest( '.ecrm-linea' ).remove();
		}
		recalcular();
	} );

	cuerpo.querySelectorAll( '.ecrm-linea' ).forEach( escuchar );
	recalcular();
})();
