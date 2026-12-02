/**
 * Formulario público de inscripción de NATACIÓN (ds_form/natacion.php, migración 110).
 *
 * Archivo propio: form.js y adulto.js (Fútbol) no se tocan. Todas estas
 * validaciones se repiten en el servidor (registroNatacionController); aquí
 * sólo evitan descubrir los errores al final. Cuatro pasos: no se avanza
 * sin completar el anterior. Con la fecha de nacimiento se decide si se
 * pide al representante (menor) o el contacto propio (adulto).
 */
document.addEventListener("DOMContentLoaded", function () {
    "use strict";

    var COLOR = "#06102a";
    var MAYORIA = typeof MAYORIA_EDAD === "number" ? MAYORIA_EDAD : 18;
    var $ = function (id) { return document.getElementById(id); };
    var form = $("formNatacion");
    if (!form) return;

    function cedulaValida(c) {
        c = (c || "").replace(/\D/g, "");
        if (c.length !== 10 || /^(.)\1{9}$/.test(c)) return false;
        var prov = parseInt(c.substring(0, 2), 10);
        if ((prov < 1 || prov > 24) && prov !== 30) return false;   /* la misma regla que sri_cedula_valida */
        var suma = 0;
        for (var i = 0; i < 9; i++) { var d = parseInt(c[i], 10) * (i % 2 === 0 ? 2 : 1); if (d > 9) d -= 9; suma += d; }
        return (10 - suma % 10) % 10 === parseInt(c[9], 10);
    }
    function identValida(tipo, v) {
        v = (v || "").trim().toUpperCase();
        return tipo === "CED" ? cedulaValida(v) : /^[A-Z0-9-]{5,20}$/.test(v);
    }
    function edadDe(valor) {
        var p = (valor || "").split("-");
        if (p.length !== 3) return NaN;
        var n = new Date(+p[0], +p[1] - 1, +p[2]), hoy = new Date();
        if (n > hoy) return NaN;
        return hoy.getFullYear() - n.getFullYear()
             - ((hoy.getMonth() < n.getMonth() || (hoy.getMonth() === n.getMonth() && hoy.getDate() < n.getDate())) ? 1 : 0);
    }
    function tipoDe(nombre) { var r = form.querySelector('input[name="' + nombre + '"]:checked'); return r ? r.value : "CED"; }
    function marcar(input, bien, msg) {
        var fb = input.parentElement.querySelector(".invalid-feedback");
        input.classList.toggle("is-invalid", !bien);
        input.classList.toggle("is-valid", bien && input.value.trim() !== "");
        if (!bien && fb && msg) fb.textContent = msg;
        return bien;
    }
    var nombreRe = /^[\p{L} '.-]{2,50}$/u;

    /* Sólo dígitos en cédulas y teléfonos. */
    ["nadador_identificacion", "rep_identificacion"].forEach(function (id) {
        $(id).addEventListener("input", function () {
            var tipo = tipoDe(id === "rep_identificacion" ? "rep_tipoidentificacion" : "nadador_tipoidentificacion");
            if (tipo === "CED") this.value = this.value.replace(/\D/g, "").slice(0, 10);
            this.classList.remove("is-invalid");
        });
    });
    ["rep_celular", "nadador_celular", "nadador_emergencia_telefono"].forEach(function (id) {
        $(id).addEventListener("input", function () { this.value = this.value.replace(/\D/g, "").slice(0, id === "nadador_emergencia_telefono" ? 15 : 10); });
    });
    [["nadador_tipoidentificacion", "nadador_identificacion"], ["rep_tipoidentificacion", "rep_identificacion"]].forEach(function (par) {
        form.querySelectorAll('input[name="' + par[0] + '"]').forEach(function (r) {
            r.addEventListener("change", function () {
                var i = $(par[1]);
                i.placeholder = r.value === "CED" ? "10 dígitos" : "Número de pasaporte";
                i.inputMode = r.value === "CED" ? "numeric" : "text";
                i.classList.remove("is-invalid", "is-valid");
            });
        });
    });

    /* Menor o adulto, según la fecha de nacimiento. */
    var fnac = $("nadador_fechanacimiento"), edadCaja = $("nt_edad");
    function esMenor() { var e = edadDe(fnac.value); return !isNaN(e) && e < MAYORIA; }
    function aplicarEdad() {
        var e = edadDe(fnac.value);
        edadCaja.className = "nt-edad";
        if (isNaN(e)) { edadCaja.textContent = ""; return; }
        var menor = e < MAYORIA;
        edadCaja.classList.add(menor ? "is-menor" : "is-adulto");
        edadCaja.innerHTML = '<i class="fas ' + (menor ? "fa-child" : "fa-user") + ' mt-1" aria-hidden="true"></i><span>'
            + e + (e === 1 ? " año" : " años") + (menor ? ": es menor de edad, se pedirán los datos de su representante." : ": es mayor de edad, será su propio contacto.") + "</span>";
        $("bloque_representante").hidden = !menor;
        $("bloque_adulto").hidden = menor;
        $("usar_rep_caja").hidden = !menor;
    }
    fnac.addEventListener("input", aplicarEdad);
    fnac.addEventListener("change", aplicarEdad);
    aplicarEdad();

    /* Validación por paso. */
    function validarNadador() {
        var ok = true;
        ok = marcar($("nadador_identificacion"), identValida(tipoDe("nadador_tipoidentificacion"), $("nadador_identificacion").value),
                    tipoDe("nadador_tipoidentificacion") === "CED" ? "La cédula no es válida" : "Entre 5 y 20 letras o números") && ok;
        var e = edadDe(fnac.value);
        ok = marcar(fnac, !isNaN(e) && e <= 100, "Indique una fecha de nacimiento válida") && ok;
        ok = marcar($("nadador_primernombre"), nombreRe.test($("nadador_primernombre").value.trim()), "Sólo letras") && ok;
        ok = marcar($("nadador_apellidopaterno"), nombreRe.test($("nadador_apellidopaterno").value.trim()), "Sólo letras") && ok;
        var g = !!form.querySelector('input[name="nadador_genero"]:checked');
        $("aviso_genero").style.display = g ? "none" : "block";
        return ok && g;
    }
    function validarContacto() {
        var ok = true;
        if (esMenor()) {
            var ri = $("rep_identificacion");
            ok = marcar(ri, identValida(tipoDe("rep_tipoidentificacion"), ri.value), tipoDe("rep_tipoidentificacion") === "CED" ? "La cédula no es válida" : "Entre 5 y 20 letras o números") && ok;
            if (ok && ri.value.trim().toUpperCase() === $("nadador_identificacion").value.trim().toUpperCase()) ok = marcar(ri, false, "No puede ser la del nadador");
            ok = marcar($("rep_parentesco"), $("rep_parentesco").value !== "", "Elija el parentesco") && ok;
            ok = marcar($("rep_nombres"), /^[\p{L} '.-]{2,100}$/u.test($("rep_nombres").value.trim()), "Sólo letras") && ok;
            ok = marcar($("rep_apellidos"), /^[\p{L} '.-]{2,100}$/u.test($("rep_apellidos").value.trim()), "Sólo letras") && ok;
            ok = marcar($("rep_celular"), /^09\d{8}$/.test($("rep_celular").value), "10 dígitos que empiezan con 09") && ok;
            ok = marcar($("rep_correo"), /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test($("rep_correo").value.trim()), "Escriba un correo válido") && ok;
        } else {
            ok = marcar($("nadador_celular"), /^09\d{8}$/.test($("nadador_celular").value), "10 dígitos que empiezan con 09") && ok;
            ok = marcar($("nadador_correo"), /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test($("nadador_correo").value.trim()), "Escriba un correo válido") && ok;
        }
        return ok;
    }
    function validarSalud() {
        var t = $("nadador_emergencia_telefono");
        return marcar(t, t.value === "" || /^\d{7,15}$/.test(t.value), "Entre 7 y 15 dígitos");
    }
    var PASOS = ["nadador", "contacto", "salud", "autorizacion"];
    var VALIDA = { nadador: validarNadador, contacto: validarContacto, salud: validarSalud };

    function mostrar(paso) {
        var tab = $("tab-" + paso);
        tab.disabled = false;
        new bootstrap.Tab(tab).show();
        window.scrollTo({ top: 0, behavior: "smooth" });
    }
    form.querySelectorAll("[data-ir]").forEach(function (b) {
        b.addEventListener("click", function () {
            var destino = b.getAttribute("data-ir"), actual = PASOS[PASOS.indexOf(destino) - 1];
            var avanza = PASOS.indexOf(destino) > PASOS.indexOf(form.querySelector(".tab-pane.active").id.replace("seccion-", ""));
            if (avanza && VALIDA[actual] && !VALIDA[actual]()) {
                var malo = form.querySelector("#seccion-" + actual + " .is-invalid");
                if (malo) malo.focus();
                return;
            }
            if (avanza) $("tab-" + actual).classList.add("cz-hecho");
            mostrar(destino);
        });
    });

    /* «Usar al representante» como contacto de emergencia. */
    $("usar_rep").addEventListener("click", function () {
        $("nadador_emergencia_nombre").value = ($("rep_nombres").value + " " + $("rep_apellidos").value).trim();
        $("nadador_emergencia_telefono").value = $("rep_celular").value;
        $("nadador_emergencia_parentesco").value = $("rep_parentesco").value;
    });

    /* Autorizaciones: el botón se habilita con las obligatorias. */
    var btn = $("btn_submit"), cargando = $("btn_loading"), aviso = $("aviso_consentimientos");
    var obligatorias = form.querySelectorAll(".consentimiento-obligatorio");
    function revisar() {
        var faltan = 0;
        obligatorias.forEach(function (c) { if (!c.checked) faltan++; });
        btn.disabled = faltan > 0;
        aviso.classList.toggle("alert-warning", faltan > 0);
        aviso.classList.toggle("alert-success", faltan === 0);
        aviso.querySelector("i").className = (faltan > 0 ? "fas fa-triangle-exclamation" : "fas fa-circle-check") + " mt-1";
        aviso.querySelector("div").innerHTML = faltan > 0
            ? "Acepte las autorizaciones <strong>obligatorias</strong> para completar la inscripción."
            : "Listo. Ya puede inscribir al nadador.";
    }
    obligatorias.forEach(function (c) { c.addEventListener("change", revisar); });
    revisar();

    form.addEventListener("submit", function (e) {
        e.preventDefault();
        for (var i = 0; i < 3; i++) {
            if (!VALIDA[PASOS[i]]()) { mostrar(PASOS[i]); return; }
        }
        /* Lo que no corresponde (contacto propio de un menor, representante de un adulto) no viaja. */
        var datos = new FormData(form);
        if (esMenor()) { ["nadador_celular", "nadador_correo"].forEach(function (k) { datos.delete(k); }); }
        else { ["rep_identificacion", "rep_nombres", "rep_apellidos", "rep_parentesco", "rep_celular", "rep_correo", "rep_direccion", "rep_tipoidentificacion"].forEach(function (k) { datos.delete(k); }); }

        btn.style.display = "none";
        cargando.classList.add("active");
        fetch(form.action, { method: "POST", body: datos, credentials: "same-origin" })
            .then(function (r) { return r.json().catch(function () { throw new Error("HTTP " + r.status); }); })
            .then(function (data) {
                btn.style.display = "";
                cargando.classList.remove("active");
                if (data.tipo !== "exito") {
                    Swal.fire({ title: data.titulo, text: data.texto, icon: data.icono, confirmButtonColor: COLOR });
                    return;
                }
                if (data.csrf) $("csrf_token").value = data.csrf;
                $("exito_nombre").textContent = data.nombre;
                $("btn_otro").hidden = !data.menor;
                $("formContainer").style.display = "none";
                $("successContainer").style.display = "block";
                window.scrollTo(0, 0);
            })
            .catch(function () {
                btn.style.display = "";
                cargando.classList.remove("active");
                Swal.fire({ title: "Error de conexión", text: "No se pudo enviar el formulario. Verifique su conexión a internet.", icon: "error", confirmButtonColor: COLOR });
            });
    });

    /* Otro hijo o hija: se conserva el representante y las autorizaciones se vuelven a pedir. */
    $("btn_otro").addEventListener("click", function () {
        ["nadador_identificacion", "nadador_primernombre", "nadador_segundonombre", "nadador_apellidopaterno", "nadador_apellidomaterno",
         "nadador_fechanacimiento", "nadador_condicion_medica"].forEach(function (id) { $(id).value = ""; $(id).classList.remove("is-valid", "is-invalid"); });
        form.querySelectorAll('input[name="nadador_genero"]').forEach(function (r) { r.checked = false; });
        form.querySelectorAll('input[type="checkbox"]').forEach(function (c) { c.checked = false; });
        revisar(); aplicarEdad();
        PASOS.forEach(function (p, i) { var t = $("tab-" + p); t.classList.remove("cz-hecho"); t.disabled = i > 0; });
        $("successContainer").style.display = "none";
        $("formContainer").style.display = "block";
        new bootstrap.Tab($("tab-nadador")).show();
        window.scrollTo(0, 0);
        $("nadador_identificacion").focus();
    });

    /* Reloj del enlace. */
    var reloj = $("cz_timer");
    if (reloj && typeof TOKEN_EXPIRY_TIMESTAMP !== "undefined") {
        var intervalo = null;
        var tic = function () {
            var resta = TOKEN_EXPIRY_TIMESTAMP - Math.floor(Date.now() / 1000);
            if (resta <= 0) {
                reloj.className = "cz-timer cz-timer--fin";
                reloj.innerHTML = '<i class="fas fa-clock" aria-hidden="true"></i> Enlace expirado';
                clearInterval(intervalo);
                form.querySelectorAll("input, select, textarea, button").forEach(function (el) { el.disabled = true; });
                Swal.fire({ title: "Enlace expirado", icon: "warning", allowOutsideClick: false, confirmButtonColor: COLOR,
                            text: "El tiempo para completar el formulario terminó. Pida un nuevo enlace a la escuela." });
                return;
            }
            reloj.className = "cz-timer" + (resta < 900 ? " cz-timer--pronto" : "");
            var d = Math.floor(resta / 86400), h = Math.floor(resta % 86400 / 3600), m = Math.floor(resta % 3600 / 60), s = resta % 60;
            reloj.innerHTML = '<i class="fas fa-clock" aria-hidden="true"></i> ' + (d > 0 ? d + "d " : "")
                + String(h).padStart(2, "0") + ":" + String(m).padStart(2, "0") + ":" + String(s).padStart(2, "0")
                + '<span class="visually-hidden"> restantes para completar el formulario</span>';
        };
        tic();
        intervalo = setInterval(tic, 1000);
    }
});
