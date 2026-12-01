/* ==========================================================================
   DigiSports Natación — comportamiento de las pantallas
   --------------------------------------------------------------------------
   1. Formularios .FormNatacion: envío por fetch con el botón deshabilitado
      mientras se procesa (un doble toque no cobra dos veces), confirmación
      (data-confirmar) y motivo obligatorio (data-motivo).
   2. Filtro de listados sin recargar (data-filtrar, data-chip).
   3. Editor de horarios del curso.
   4. Ficha del nadador: representante obligatorio si es menor y búsqueda
      por cédula (Natación y Fútbol).
   5. Taquilla (Cobrar).

   El testigo CSRF lo añade csrf.js a todo fetch del mismo origen. Las
   validaciones de aquí son ayudas: las que cuentan están en el servidor.
   ========================================================================== */

(function () {
    'use strict';

    var AJAX = (document.querySelector('meta[name="nt-ajax"]') || {}).content || '';

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function plano(s) {
        return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    }
    function dinero(v) {
        return '$' + (Math.round((Number(v) || 0) * 100) / 100).toFixed(2);
    }
    function num(v) {
        var n = parseFloat(String(v || '').replace(',', '.'));
        return isNaN(n) ? 0 : n;
    }

    /* ------------------------------------------------------------------
       1. Formularios
       ------------------------------------------------------------------ */
    function mostrar(alerta) {
        var base = { icon: alerta.icono || 'info', title: alerta.titulo || '', text: alerta.texto || '',
                     confirmButtonText: 'Aceptar', confirmButtonColor: '#0369a1' };
        if (alerta.tipo === 'redireccionar') {
            return Swal.fire(base).then(function () { window.location.href = alerta.url; });
        }
        if (alerta.tipo === 'recargar') {
            return Swal.fire(base).then(function () { window.location.reload(); });
        }
        return Swal.fire(base);
    }

    function post(datos) {
        return fetch(AJAX, { method: 'POST', body: datos, cache: 'no-cache', credentials: 'same-origin' })
            .then(function (r) { return r.text(); })
            .then(function (t) {
                try { return JSON.parse(t); }
                catch (e) {
                    console.error('Respuesta no-JSON:', t);
                    return { tipo: 'simple', icono: 'error', titulo: 'Respuesta inesperada', texto: 'El servidor no respondió como se esperaba. Recargue e inténtelo de nuevo.' };
                }
            });
    }

    function enviar(form, extra) {
        var botones = form.querySelectorAll('button[type="submit"], button:not([type])');
        botones.forEach(function (b) { b.disabled = true; b.dataset.texto = b.innerHTML; b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Procesando…'; });
        var datos = new FormData(form);
        Object.keys(extra || {}).forEach(function (k) { datos.append(k, extra[k]); });
        post(datos)
            .then(function (a) {
                var fin = a.tipo === 'redireccionar' || a.tipo === 'recargar';
                if (!fin) botones.forEach(function (b) { b.disabled = false; b.innerHTML = b.dataset.texto; });
                mostrar(a);
            })
            .catch(function () {
                botones.forEach(function (b) { b.disabled = false; b.innerHTML = b.dataset.texto; });
                Swal.fire({ icon: 'error', title: 'Sin conexión', text: 'No fue posible comunicarse con el servidor. No se guardó nada.' });
            });
    }

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.classList || !form.classList.contains('FormNatacion')) return;
        e.preventDefault();
        if (form.dataset.enviando === '1') return;

        if (typeof form.reportValidity === 'function' && !form.reportValidity()) return;

        var motivo = form.getAttribute('data-motivo');
        var confirmar = form.getAttribute('data-confirmar');

        if (motivo !== null) {
            Swal.fire({
                title: '¿Está seguro?', text: motivo, icon: 'warning', input: 'textarea',
                inputLabel: 'Motivo (obligatorio)', inputPlaceholder: 'Explique por qué…',
                inputAttributes: { maxlength: 250 }, showCancelButton: true,
                confirmButtonColor: '#b91c1c', confirmButtonText: 'Sí, anular', cancelButtonText: 'Cancelar',
                inputValidator: function (v) { if (!v || v.trim().length < 10) return 'Escriba al menos 10 caracteres.'; }
            }).then(function (r) { if (r.isConfirmed) enviar(form, { motivo: r.value.trim() }); });
            return;
        }
        if (confirmar !== null) {
            Swal.fire({
                title: '¿Está seguro?', text: confirmar || '¿Desea continuar?', icon: 'question', showCancelButton: true,
                confirmButtonColor: '#0369a1', confirmButtonText: 'Sí, continuar', cancelButtonText: 'Cancelar'
            }).then(function (r) { if (r.isConfirmed) enviar(form); });
            return;
        }
        enviar(form);
    });

    /* ------------------------------------------------------------------
       2. Filtro de listados
       ------------------------------------------------------------------ */
    document.querySelectorAll('[data-filtrar]').forEach(function (input) {
        var tabla = document.querySelector(input.getAttribute('data-filtrar'));
        if (!tabla) return;
        var filas = Array.prototype.slice.call(tabla.querySelectorAll('tbody tr[data-buscar]'));
        var contador = document.querySelector(input.getAttribute('data-contador') || '#_');
        var vacio = tabla.querySelector('tr.nt-sin-resultados');
        var chips = document.querySelectorAll('[data-chip][data-para="' + input.getAttribute('data-filtrar') + '"]');
        var inicial = Array.prototype.filter.call(chips, function (b) { return b.classList.contains('is-activo'); })[0];
        var chip = inicial ? inicial.getAttribute('data-chip') : '';
        var nombre = input.getAttribute('data-nombre') || 'registros';

        function aplicar() {
            var palabras = plano(input.value).split(/\s+/).filter(Boolean);
            var vistos = 0;
            filas.forEach(function (f) {
                var texto = plano(f.getAttribute('data-buscar'));
                var ok = palabras.every(function (p) { return texto.indexOf(p) !== -1; });
                if (ok && chip) ok = (f.getAttribute('data-grupo') || '').split(' ').indexOf(chip) !== -1;
                f.hidden = !ok;
                if (ok) vistos++;
            });
            if (contador) contador.textContent = vistos === filas.length ? filas.length + ' ' + nombre : vistos + ' de ' + filas.length + ' ' + nombre;
            if (vacio) vacio.hidden = vistos !== 0 || filas.length === 0;
        }
        input.addEventListener('input', aplicar);
        chips.forEach(function (b) {
            b.addEventListener('click', function () {
                chip = b.getAttribute('data-chip');
                chips.forEach(function (o) { o.classList.toggle('is-activo', o === b); o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
                aplicar();
            });
        });
        aplicar();
    });

    /* ------------------------------------------------------------------
       3. Horario del curso
       ------------------------------------------------------------------ */
    var horario = document.getElementById('ntHorario');
    if (horario) {
        var plantilla = document.getElementById('ntHorarioFila');
        document.getElementById('ntHorarioAgregar').addEventListener('click', function () {
            horario.appendChild(plantilla.content.cloneNode(true));
        });
        horario.addEventListener('click', function (e) {
            var b = e.target.closest('[data-quitar-franja]');
            if (b) b.closest('.nt-horario-fila').remove();
        });
    }

    /* ------------------------------------------------------------------
       4. Nadador: representante
       ------------------------------------------------------------------ */
    var fnac = document.getElementById('nadador_fechanacimiento');
    var repCaja = document.getElementById('ntRepresentante');
    if (fnac && repCaja) {
        var aviso = document.getElementById('ntRepAviso');
        var mayoria = parseInt(repCaja.getAttribute('data-mayoria'), 10) || 18;
        var obligatorios = repCaja.querySelectorAll('[data-rep-obligatorio]');

        var edadDe = function (f) {
            if (!f) return null;
            var n = new Date(f + 'T00:00:00'), h = new Date();
            var e = h.getFullYear() - n.getFullYear();
            if (h.getMonth() < n.getMonth() || (h.getMonth() === n.getMonth() && h.getDate() < n.getDate())) e--;
            return isNaN(e) ? null : e;
        };
        var revisar = function () {
            var edad = edadDe(fnac.value);
            var menor = edad !== null && edad < mayoria;
            obligatorios.forEach(function (i) { i.required = menor; });
            repCaja.querySelectorAll('.nt-rep-etiqueta').forEach(function (l) { l.classList.toggle('nt-requerido', menor); });
            if (aviso) {
                aviso.textContent = edad === null ? 'Indique la fecha de nacimiento.'
                    : (menor ? 'Tiene ' + edad + ' años: el representante es obligatorio.' : 'Tiene ' + edad + ' años: el representante es opcional.');
            }
        };
        fnac.addEventListener('change', revisar);
        revisar();

        var repId = document.getElementById('rep_identificacion');
        var repMsg = document.getElementById('ntRepBusqueda');
        var ultima = '';
        var buscar = function () {
            var v = repId.value.trim().toUpperCase();
            if (v.length < 5 || v === ultima) return;
            ultima = v;
            var d = new FormData();
            d.append('modulo_natacion', 'consultarRepresentante');
            d.append('identificacion', v);
            repMsg.textContent = 'Buscando…';
            post(d).then(function (r) {
                if (!r.ok || !r.origen) { repMsg.textContent = 'No está registrado: complete sus datos.'; return; }
                var x = r.datos;
                ['nombres', 'apellidos', 'parentesco', 'celular', 'correo', 'direccion'].forEach(function (k) {
                    var campo = document.getElementById('rep_' + k);
                    if (campo && x[k]) campo.value = x[k];
                });
                var tipo = document.getElementById('rep_tipoidentificacion');
                if (tipo && x.tipo) tipo.value = x.tipo;
                repMsg.textContent = r.origen === 'natacion'
                    ? 'Representante ya registrado en Natación: se vinculará.'
                    : 'Encontrado en Fútbol: se copiaron sus datos. Revíselos.';
            }).catch(function () { repMsg.textContent = ''; });
        };
        repId.addEventListener('change', buscar);
        repId.addEventListener('blur', buscar);
    }

    /* ------------------------------------------------------------------
       5. Taquilla
       ------------------------------------------------------------------ */
    var cobro = document.getElementById('ntCobro');
    if (!cobro) return;

    var datos = JSON.parse(document.getElementById('ntCobroDatos').textContent);
    var selPiscina = document.getElementById('cobroPiscina');
    var inNadador = document.getElementById('cobroNadador');
    var buscador = document.getElementById('cobroBuscar');
    var lista = document.getElementById('cobroResultados');
    var elegido = document.getElementById('cobroElegido');
    var cajaMeses = document.getElementById('cobroMeses');
    var cajaAdelantos = document.getElementById('cobroAdelantos');
    var bloqueNadador = document.querySelectorAll('[data-solo-nadador]');
    var bloqueVisitante = document.querySelectorAll('[data-solo-visitante]');
    var entradas = document.getElementById('cobroEntradas');
    var selIns = document.getElementById('cobroInscripcion');
    var refCaja = document.getElementById('cobroReferenciaCaja');
    var refInput = document.getElementById('cobroReferencia');
    var modo = 'nadador';

    function tarifas(tipo) {
        return (datos.tarifas[selPiscina.value] || []).filter(function (t) { return t.tipo === tipo; });
    }

    function opcionesTarifa(sel, tipo, vacia) {
        var actual = sel.value;
        sel.innerHTML = (vacia ? '<option value="">' + esc(vacia) + '</option>' : '') + tarifas(tipo).map(function (t) {
            return '<option value="' + t.id + '" data-valor="' + t.valor + '">' + esc(t.nombre) + ' · ' + dinero(t.valor) + '</option>';
        }).join('');
        if (actual && sel.querySelector('option[value="' + actual + '"]')) sel.value = actual;
    }

    function filaEntrada() {
        var div = document.createElement('div');
        div.className = 'nt-entrada';
        div.innerHTML = '<select class="form-select" name="ent_tarifa[]" aria-label="Tarifa de entrada"></select>'
            + '<div class="nt-cantidad"><button type="button" class="btn btn-outline-secondary" data-menos aria-label="Una menos">−</button>'
            + '<input type="number" class="form-control" name="ent_cantidad[]" value="1" min="1" max="100" inputmode="numeric" aria-label="Cantidad">'
            + '<button type="button" class="btn btn-outline-secondary" data-mas aria-label="Una más">+</button></div>'
            + '<button type="button" class="btn btn-outline-danger" data-quitar aria-label="Quitar"><i class="fas fa-times"></i></button>';
        opcionesTarifa(div.querySelector('select'), 'ENT', '');
        entradas.appendChild(div);
        total();
    }

    function sinTarifas() {
        var hay = tarifas('ENT').length > 0;
        document.getElementById('cobroEntradaAgregar').disabled = !hay;
        document.getElementById('cobroSinEntradas').hidden = hay;
    }

    function total() {
        var t = 0;
        cobro.querySelectorAll('.nt-mes input[type="checkbox"]:checked').forEach(function (c) {
            t += num(c.closest('.nt-mes').querySelector('input[name="mes_monto[]"]').value);
        });
        entradas.querySelectorAll('.nt-entrada').forEach(function (f) {
            var o = f.querySelector('select').selectedOptions[0];
            t += (o ? num(o.getAttribute('data-valor')) : 0) * Math.max(0, parseInt(f.querySelector('input').value, 10) || 0);
        });
        if (modo === 'nadador' && selIns.value) {
            var oi = selIns.selectedOptions[0];
            t += oi ? num(oi.getAttribute('data-valor')) : 0;
        }
        cobro.querySelectorAll('[data-total]').forEach(function (e) { e.textContent = dinero(t); });
        cobro.querySelectorAll('[data-enviar]').forEach(function (b) { b.disabled = t <= 0; });
    }

    function filaMes(item) {
        var id = 'm_' + item.clave.replace(/[^a-z0-9]/gi, '_');
        return '<div class="nt-mes' + (item.vencido ? ' is-vencido' : '') + '">'
            + '<input class="form-check-input" type="checkbox" id="' + id + '" data-clave="' + esc(item.clave) + '">'
            + '<label for="' + id + '" class="mb-0"><span class="nt-mes__mes">' + esc(item.mes) + '</span>'
            + '<span class="nt-sub">' + (item.tipo === 'CUR' ? 'Curso ' : 'Uso · ') + esc(item.concepto)
            + (item.pagado > 0 ? ' · abonado ' + dinero(item.pagado) + ' de ' + dinero(item.valor) : '') + '</span></label>'
            + '<input type="hidden" name="mes_clave[]" value="' + esc(item.clave) + '" disabled>'
            + '<input type="text" inputmode="decimal" class="form-control" name="mes_monto[]" value="' + item.saldo.toFixed(2) + '" data-saldo="' + item.saldo + '" disabled aria-label="Valor a cobrar de ' + esc(item.mes) + '">'
            + '</div>';
    }

    function cargarCuenta(id) {
        cajaMeses.innerHTML = '<div class="text-muted py-2"><span class="spinner-border spinner-border-sm me-1"></span> Consultando…</div>';
        cajaAdelantos.innerHTML = '';
        var d = new FormData();
        d.append('modulo_natacion', 'consultarCuenta');
        d.append('nadador_id', id);
        post(d).then(function (r) {
            if (!r.ok) { cajaMeses.innerHTML = '<div class="text-danger">' + esc(r.texto || 'No se pudo consultar.') + '</div>'; return; }
            if (String(r.nadador.piscina) !== selPiscina.value) {
                selPiscina.value = String(r.nadador.piscina);
                refrescarTarifas();
            }
            cajaMeses.innerHTML = r.pendientes.length
                ? r.pendientes.map(filaMes).join('')
                : '<div class="text-success py-2"><i class="fas fa-check-circle me-1"></i> Está al día.</div>';
            cajaAdelantos.innerHTML = r.adelantos.map(filaMes).join('');
            document.getElementById('cobroAdelantosCaja').hidden = r.adelantos.length === 0;
            total();
        }).catch(function () { cajaMeses.innerHTML = '<div class="text-danger">Sin conexión.</div>'; });
    }

    function elegir(n) {
        inNadador.value = n.id;
        buscador.value = '';
        lista.innerHTML = '';
        buscador.closest('.nt-buscador').hidden = true;
        elegido.hidden = false;
        elegido.querySelector('[data-nombre]').textContent = n.nombre;
        elegido.querySelector('[data-ident]').textContent = n.ident;
        cargarCuenta(n.id);
    }

    /* Quita al nadador elegido y sus mensualidades: nada suyo viaja ya. */
    function soltar(enfocar) {
        inNadador.value = '';
        elegido.hidden = true;
        buscador.closest('.nt-buscador').hidden = false;
        cajaMeses.innerHTML = '<div class="text-muted py-2">Busque al nadador para ver sus mensualidades.</div>';
        cajaAdelantos.innerHTML = '';
        document.getElementById('cobroAdelantosCaja').hidden = true;
        total();
        if (enfocar !== false) buscador.focus();
    }

    function ponerModo(m) {
        modo = m;
        bloqueNadador.forEach(function (b) { b.hidden = m !== 'nadador'; });
        bloqueVisitante.forEach(function (b) { b.hidden = m !== 'visitante'; });
        selIns.disabled = m !== 'nadador';
        if (m === 'visitante') {
            soltar(false);
            selIns.value = '';
            if (!entradas.children.length && tarifas('ENT').length) filaEntrada();
        } else if (!inNadador.value) {
            soltar(false);
        }
        total();
    }

    function refrescarTarifas() {
        entradas.querySelectorAll('select').forEach(function (s) { opcionesTarifa(s, 'ENT', ''); });
        opcionesTarifa(selIns, 'INS', 'Sin inscripción');
        sinTarifas();
        total();
    }

    buscador.addEventListener('input', function () {
        var palabras = plano(buscador.value).split(/\s+/).filter(Boolean);
        if (!palabras.length) { lista.innerHTML = ''; return; }
        var r = datos.nadadores.filter(function (n) {
            var t = plano(n.nombre + ' ' + n.ident);
            return palabras.every(function (p) { return t.indexOf(p) !== -1; });
        }).slice(0, 12);
        lista.innerHTML = r.length
            ? r.map(function (n) { return '<li><button type="button" data-id="' + n.id + '"><strong>' + esc(n.nombre) + '</strong><span class="nt-sub">' + esc(n.ident) + ' · ' + esc(n.piscinaNombre) + '</span></button></li>'; }).join('')
            : '<li><span class="d-block p-2 text-muted">Sin coincidencias.</span></li>';
    });
    lista.addEventListener('click', function (e) {
        var b = e.target.closest('button[data-id]');
        if (!b) return;
        var n = datos.nadadores.filter(function (x) { return String(x.id) === b.getAttribute('data-id'); })[0];
        if (n) elegir(n);
    });
    elegido.querySelector('[data-cambiar]').addEventListener('click', function () { soltar(true); });

    cobro.addEventListener('change', function (e) {
        var c = e.target;
        if (c.matches('.nt-mes input[type="checkbox"]')) {
            var fila = c.closest('.nt-mes');
            fila.querySelectorAll('input[name="mes_clave[]"], input[name="mes_monto[]"]').forEach(function (i) { i.disabled = !c.checked; });
        }
        if (c.name === 'modo') ponerModo(c.value);
        if (c === selPiscina) {
            if (inNadador.value) soltar(true);
            refrescarTarifas();
        }
        if (c.name === 'forma') {
            refCaja.hidden = c.value === 'EFE';
            refInput.required = c.value !== 'EFE';
        }
        total();
    });
    cobro.addEventListener('input', function (e) {
        var i = e.target;
        if (i.name === 'mes_monto[]') {
            var s = num(i.getAttribute('data-saldo'));
            i.classList.toggle('is-invalid', num(i.value) <= 0 || num(i.value) > s + 0.001);
        }
        total();
    });
    entradas.addEventListener('click', function (e) {
        var f = e.target.closest('.nt-entrada');
        if (!f) return;
        var cant = f.querySelector('input');
        if (e.target.closest('[data-mas]')) cant.value = Math.min(100, (parseInt(cant.value, 10) || 0) + 1);
        if (e.target.closest('[data-menos]')) cant.value = Math.max(1, (parseInt(cant.value, 10) || 1) - 1);
        if (e.target.closest('[data-quitar]')) f.remove();
        total();
    });
    document.getElementById('cobroEntradaAgregar').addEventListener('click', filaEntrada);

    /* Antes de enviar: los montos no pueden pasar del saldo. */
    cobro.addEventListener('submit', function (e) {
        var mal = cobro.querySelector('.nt-mes input.is-invalid:not(:disabled)');
        if (mal) {
            e.stopImmediatePropagation();
            e.preventDefault();
            Swal.fire({ icon: 'warning', title: 'Revise los valores', text: 'Cada mensualidad debe ser mayor que cero y no pasar de su saldo.' });
            mal.focus();
        }
    }, true);

    refrescarTarifas();
    ponerModo('nadador');
    if (datos.nadadorInicial) {
        var ini = datos.nadadores.filter(function (x) { return x.id === datos.nadadorInicial; })[0];
        if (ini) { selPiscina.value = String(ini.piscina); refrescarTarifas(); elegir(ini); }
    }
})();
