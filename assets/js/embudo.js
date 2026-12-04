/*
 * Encadena CRM — arrastre de tarjetas del embudo.
 *
 * No mueve nada en el navegador por su cuenta: manda la petición al servidor y, si
 * contesta bien, mueve la tarjeta. Si falla, la deja donde estaba y avisa.
 */
(function () {
	'use strict';

	if (typeof window.EncadenaCRM === 'undefined') {
		return;
	}

	var tarjeta = null;

	function columnas() {
		return document.querySelectorAll('.ecrm-col-body');
	}

	document.addEventListener('dragstart', function (evento) {
		var op = evento.target.closest('.ecrm-op');
		if (!op) {
			return;
		}
		tarjeta = op;
		op.classList.add('ecrm-op--arrastrando');
		try {
			evento.dataTransfer.setData('text/plain', op.getAttribute('data-id'));
			evento.dataTransfer.effectAllowed = 'move';
		} catch (e) {
			/* Navegadores viejos: seguimos con la referencia en memoria. */
		}
	});

	document.addEventListener('dragend', function () {
		if (tarjeta) {
			tarjeta.classList.remove('ecrm-op--arrastrando');
		}
		tarjeta = null;
		columnas().forEach(function (col) {
			col.classList.remove('ecrm-col-body--sobre');
		});
	});

	Array.prototype.forEach.call(columnas(), function (col) {
		col.addEventListener('dragover', function (evento) {
			if (!tarjeta) {
				return;
			}
			evento.preventDefault();
			evento.dataTransfer.dropEffect = 'move';
			col.classList.add('ecrm-col-body--sobre');
		});

		col.addEventListener('dragleave', function () {
			col.classList.remove('ecrm-col-body--sobre');
		});

		col.addEventListener('drop', function (evento) {
			evento.preventDefault();
			col.classList.remove('ecrm-col-body--sobre');

			if (!tarjeta) {
				return;
			}

			var destino = parseInt(col.getAttribute('data-etapa'), 10);
			var id = parseInt(tarjeta.getAttribute('data-id'), 10);
			if (!destino || !id) {
				return;
			}

			var origen = tarjeta.parentNode;

			tarjeta.classList.add('ecrm-op--guardando');
			col.appendChild(tarjeta);

			fetch(window.EncadenaCRM.raiz + 'oportunidad/' + id + '/etapa', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': window.EncadenaCRM.nonce
				},
				body: JSON.stringify({ etapa: destino })
			})
				.then(function (respuesta) {
					if (!respuesta.ok) {
						throw new Error('HTTP ' + respuesta.status);
					}
					return respuesta.json();
				})
				.then(function () {
					tarjeta.classList.remove('ecrm-op--guardando');
					tarjeta.classList.add('ecrm-op--guardada');
					window.setTimeout(function () {
						tarjeta.classList.remove('ecrm-op--guardada');
					}, 900);
					document.dispatchEvent(new CustomEvent('ecrm:movido'));
				})
				.catch(function () {
					origen.appendChild(tarjeta);
					tarjeta.classList.remove('ecrm-op--guardando');
					window.alert('No se ha podido mover la oportunidad. Se queda donde estaba.');
				});
		});
	});
})();

/*
 * Filtros del tablero: búsqueda y «solo las mías», sin recargar.
 * Se hace en el navegador porque el tablero ya trae todas las tarjetas: filtrar en servidor
 * obligaría a otra petición por cada tecla.
 */
(function () {
	'use strict';

	var raiz = document.querySelector('.ecrm-emb');
	if (!raiz) {
		return;
	}

	var buscar = document.getElementById('ecrm-emb-buscar');
	var mias = document.getElementById('ecrm-emb-mias');
	var yo = raiz.getAttribute('data-yo') || '0';
	var tablero = raiz.querySelector('.ecrm-board');
	var tabla = raiz.querySelector('.ecrm-emb-tabla');

	function normaliza(texto) {
		return (texto || '')
			.toString()
			.toLowerCase()
			.normalize('NFD')
			.replace(/[\u0300-\u036f]/g, '');
	}

	function euro(valor) {
		return Number(valor || 0).toLocaleString('es-ES', {
			minimumFractionDigits: 2,
			maximumFractionDigits: 2
		}) + ' €';
	}

	function visible(nodo, consulta, soloMias) {
		var texto = normaliza(nodo.getAttribute('data-busca'));
		var dueno = nodo.getAttribute('data-propietario') || '0';
		if (consulta && texto.indexOf(consulta) === -1) {
			return false;
		}
		if (soloMias && dueno !== yo) {
			return false;
		}
		return true;
	}

	function filtrar() {
		var consulta = normaliza(buscar ? buscar.value.trim() : '');
		var soloMias = !!(mias && mias.checked);

		if (tablero) {
			var total = 0;
			var suma = 0;

			Array.prototype.forEach.call(raiz.querySelectorAll('.ecrm-col'), function (col) {
				var n = 0;
				var importe = 0;

				Array.prototype.forEach.call(col.querySelectorAll('.ecrm-op'), function (op) {
					var ok = visible(op, consulta, soloMias);
					op.style.display = ok ? '' : 'none';
					if (ok) {
						n++;
						importe += parseFloat(op.getAttribute('data-importe')) || 0;
					}
				});

				var vacio = col.querySelector('.ecrm-col-vacio');
				if (vacio) {
					vacio.style.display = n ? 'none' : '';
				}

				var contador = col.querySelector('.ecrm-emb-n');
				if (contador) {
					contador.textContent = n;
				}
				var sumaCol = col.querySelector('.ecrm-emb-suma');
				if (sumaCol) {
					sumaCol.textContent = euro(importe);
				}

				total += n;
				suma += importe;
			});

			var visibles = document.getElementById('ecrm-emb-visibles');
			if (visibles) {
				visibles.textContent = total;
			}
			var sumaVista = document.getElementById('ecrm-emb-suma');
			if (sumaVista) {
				sumaVista.textContent = euro(suma);
			}
		}

		if (tabla) {
			Array.prototype.forEach.call(tabla.querySelectorAll('tbody tr'), function (fila) {
				if (!fila.querySelector('td')) {
					return;
				}
				fila.style.display = visible(fila, consulta, soloMias) ? '' : 'none';
			});
		}
	}

	if (buscar) {
		buscar.addEventListener('input', filtrar);
	}
	if (mias) {
		mias.addEventListener('change', filtrar);
	}

	/* Atajos: «/» busca, «n» abre una oportunidad nueva, Esc limpia. */
	document.addEventListener('keydown', function (evento) {
		var etiqueta = (evento.target.tagName || '').toLowerCase();
		var escribiendo = etiqueta === 'input' || etiqueta === 'textarea' || etiqueta === 'select' || evento.target.isContentEditable;

		if (evento.key === '/' && !escribiendo && buscar) {
			evento.preventDefault();
			buscar.focus();
			return;
		}
		if (evento.key === 'Escape' && buscar && document.activeElement === buscar) {
			buscar.value = '';
			filtrar();
			return;
		}
		if ((evento.key === 'n' || evento.key === 'N') && !escribiendo && !evento.metaKey && !evento.ctrlKey && !evento.altKey) {
			var nuevo = raiz.querySelector('.ecrm-emb-barra .ecrm-btn');
			if (nuevo) {
				evento.preventDefault();
				window.location.href = nuevo.getAttribute('href');
			}
		}
	});
	/* ── Actualización sin recargar ────────────────────────────────────────
	 * El servidor devuelve el cuerpo ya pintado y una huella (revisión). Si la huella cambia,
	 * se sustituye solo el cuerpo: la barra, el buscador y el foco no se tocan.
	 */
	var caja = document.querySelector('.ecrm-emb-cuerpo');
	var ultima = raiz.getAttribute('data-revision') || '';
	var ocupado = false;

	function refrescar(forzar) {
		if (!caja || ocupado || document.querySelector('.ecrm-op--arrastrando')) {
			return;
		}
		// Con la pestaña en segundo plano no se pide nada… salvo que el movimiento venga de aquí.
		if (document.hidden && !forzar) {
			return;
		}
		ocupado = true;

		fetch(window.EncadenaCRM.raiz + 'embudo' + (document.querySelector('.ecrm-emb-tab.on') && document.querySelector('.ecrm-emb-tab.on').textContent.trim() === 'Lista' ? '?vista=lista' : ''), {
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': window.EncadenaCRM.nonce }
		})
			.then(function (respuesta) {
				if (!respuesta.ok) {
					throw new Error('HTTP ' + respuesta.status);
				}
				return respuesta.json();
			})
			.then(function (datos) {
				ocupado = false;
				if (!datos || typeof datos.revision === 'undefined') {
					return;
				}
				if (!forzar && datos.revision === ultima) {
					return;
				}
				ultima = datos.revision;
				raiz.setAttribute('data-revision', ultima);
				caja.innerHTML = datos.html;
				caja.classList.add('ecrm-emb-cuerpo--nuevo');
				window.setTimeout(function () {
					caja.classList.remove('ecrm-emb-cuerpo--nuevo');
				}, 900);
				filtrar();
			})
			.catch(function () {
				ocupado = false;
			});
	}

	document.addEventListener('ecrm:movido', function () {
		refrescar(true);
	});

	window.setInterval(function () {
		refrescar(false);
	}, 30000);

	document.addEventListener('visibilitychange', function () {
		if (!document.hidden) {
			refrescar(false);
		}
	});

})();
