<?php

/**
 * Formulario público de inscripción de NATACIÓN (migración 110).
 *
 * Llega por el enlace que genera Natación › Inscripción online › Generar
 * enlace. Un solo formulario para todos: con la fecha de nacimiento se sabe
 * si es menor (pide al representante) o adulto (es su propio contacto),
 * la misma regla que la ficha del nadador del panel.
 *
 * Punto de entrada aparte de index.php y adulto.php (Fútbol), que no
 * cambian: token con su propia llave (TokenHelper::validarNatacion), claves
 * de sesión propias (natacion_*) y su propio endpoint
 * (app/ajax/registroNatacionAjax.php). La piscina la fija el enlace.
 * Sin foto: Natación no la usa (minimización de datos, LOPDP).
 */

    require_once __DIR__ . "/../ds_core/inc/errores.php";
    require_once "./config/app.php";
    require_once "./autoload.php";

    use app\models\TokenHelper;
    use app\controllers\registroNatacionController;

    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    require_once "./app/views/inc/session_start.php";

    header("X-Content-Type-Options: nosniff");
    header("X-Frame-Options: DENY");
    header("Referrer-Policy: same-origin");
    header("Cache-Control: private, no-store");
    header("Content-Security-Policy: default-src 'self'; "
         . "script-src 'self' 'unsafe-inline'; "
         . "style-src 'self' 'unsafe-inline'; "
         . "font-src 'self' data:; "
         . "img-src 'self' data:; "
         . "connect-src 'self'; "
         . "object-src 'none'; base-uri 'self'; "
         . "form-action 'self'; frame-ancestors 'none'");

    /*----------  Token del enlace de Natación  ----------*/
    $token   = (string)($_GET['t'] ?? '');
    $estado  = 'invalido';   // invalido | expirado | sede_inactiva | valido
    $payload = $token !== '' ? TokenHelper::validarNatacion($token) : null;
    if ($payload) {
        $estado = $payload['expirado'] ? 'expirado' : 'valido';
    }

    $insRegistro = new registroNatacionController();
    $piscina     = null;
    if ($estado === 'valido') {
        $piscina = $insRegistro->piscinaAbierta($payload['piscina_id']);
        if ($piscina === null) {
            $estado = 'sede_inactiva';
        }
    }

    if ($estado !== 'valido') {
        unset($_SESSION['natacion_piscinaid'], $_SESSION['natacion_exp'], $_SESSION['natacion_valida']);
        http_response_code($estado === 'invalido' ? 403 : 410);
        require_once "./app/views/content/enlaceInvalido-view.php";
        exit();
    }

    /* Un enlace nuevo (otra piscina) reinicia el conteo de inscritos. */
    if ((int)($_SESSION['natacion_piscinaid'] ?? 0) !== $payload['piscina_id'] || (int)($_SESSION['natacion_exp'] ?? 0) !== $payload['exp']) {
        $_SESSION['natacion_registros'] = 0;
    }
    $_SESSION['natacion_piscinaid'] = $payload['piscina_id'];
    $_SESSION['natacion_exp']       = $payload['exp'];
    $_SESSION['natacion_valida']    = true;

    $expTimestamp    = $payload['exp'];
    $consentimientos = $insRegistro->textosConsentimiento();
    $parentescos     = registroNatacionController::PARENTESCOS;

    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    $csrfToken = $_SESSION['csrf_token'];

    $h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

    $logoOrg = trim((string) ds_organizacion()['escuela_logo']);
    $logoUrl = ($logoOrg !== '' && is_file(DS_HUB_PATH . 'ds_core/assets/img/marca/' . basename($logoOrg)))
        ? DS_HUB_URL . 'ds_core/assets/img/marca/' . rawurlencode(basename($logoOrg))
        : DS_HUB_URL . 'ds_core/assets/img/icon_cz98px.png';

    $restan = max(0, $expTimestamp - time());
    $reloj  = ($restan >= 86400 ? intdiv($restan, 86400) . 'd ' : '')
            . sprintf('%02d:%02d:%02d', intdiv($restan % 86400, 3600), intdiv($restan % 3600, 60), $restan % 60);
    $req = '<span class="cz-req" title="Campo obligatorio">*</span>';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo $h(ESCUELA_NOMBRE); ?> | Inscripción a Natación</title>

    <link rel="icon" type="image/png" href="<?php echo DS_HUB_URL; ?>ds_core/assets/img/icon_cz98px.png">
    <link href="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/bootstrap5/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/fontawesome6/css/all.min.css" rel="stylesheet">
    <link href="<?php echo DS_HUB_URL; ?>ds_core/assets/css/fuentes.css" rel="stylesheet">
    <link href="<?php echo DS_FUTBOL_URL; ?>app/views/dist/css/sweetalert2.min.css" rel="stylesheet">
    <link href="<?php echo APP_URL; ?>assets/css/style.css?v=<?php echo @filemtime(__DIR__ . '/assets/css/style.css') ?: time(); ?>" rel="stylesheet">
    <style>
        .cz-form .form-control, .cz-form .form-select { min-height: 2.9rem; font-size: 1rem; }
        .nt-opciones { display: flex; flex-wrap: wrap; gap: .4rem; }
        .nt-opcion { border-radius: 2rem; border: 1px solid #ced4da; min-height: 44px; display: inline-flex; align-items: center; padding-inline: 1rem; background: #fff; color: #212529; }
        .btn-check:checked + .nt-opcion { background: var(--cz-azul); border-color: var(--cz-azul); color: #fff; }
        .nt-edad { display: none; margin-top: .5rem; padding: .6rem .8rem; border-radius: .5rem; font-size: .92rem; }
        .nt-edad.is-menor { display: flex; gap: .5rem; background: #fff7e6; color: #7a4b00; border: 1px solid #ffd58a; }
        .nt-edad.is-adulto { display: flex; gap: .5rem; background: #e8f5e9; color: #14532d; border: 1px solid #b7e1bd; }
        .nt-consent { border: 1px solid #dee2e6; border-left: 4px solid var(--cz-azul); border-radius: .5rem; padding: 1rem; margin-bottom: 1rem; }
        .nt-consent.is-opcional { border-left-color: #6c757d; }
        .nt-consent__texto { background: #f8f9fa; padding: .75rem; border-radius: .4rem; max-height: 180px; overflow-y: auto; font-size: .875rem; line-height: 1.55; margin-bottom: .75rem; }
        .nt-consent .form-check-input { width: 1.4rem; height: 1.4rem; margin-top: .1rem; }
        .nt-consent .form-check-label { padding-left: .35rem; }
        /* .cz-exito agranda su <i> (el visto grande): no el del botón. */
        .cz-exito .btn i { font-size: 1rem; color: inherit; margin: 0 .35rem 0 0; display: inline; }
        .cz-exito .btn { min-height: 48px; }
        .nt-pie-pasos { display: flex; justify-content: space-between; gap: .5rem; margin-top: 1.5rem; }
        .nt-pie-pasos .btn { min-height: 48px; }
        @media (max-width: 575.98px) {
            .nt-pie-pasos { position: sticky; bottom: 0; background: #fff; padding: .75rem 0 calc(.75rem + env(safe-area-inset-bottom)); margin-bottom: -1rem; border-top: 1px solid #eee; z-index: 5; }
            .nt-pie-pasos .btn-cz, .nt-pie-pasos > div { flex: 1 1 auto; }
            .nt-pie-pasos .btn-cz { width: 100%; }
            .cz-pasos .cz-paso-texto { font-size: .72rem; }
        }
    </style>
</head>
<body>

<header class="cz-header">
    <div class="container">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <img src="<?php echo $h($logoUrl); ?>" alt="" height="52" class="cz-logo">
                <div>
                    <h1><?php echo $h(ESCUELA_NOMBRE); ?></h1>
                    <span class="cz-sede"><i class="fas fa-person-swimming" aria-hidden="true"></i> Natación · <?php echo $h($piscina['piscina_nombre']); ?></span>
                </div>
            </div>
            <div class="cz-timer<?php echo $restan < 900 ? ' cz-timer--pronto' : ''; ?>" id="cz_timer" role="status" aria-live="off">
                <i class="fas fa-clock" aria-hidden="true"></i>
                <?php echo $h($reloj); ?>
                <span class="visually-hidden"> restantes para completar el formulario</span>
            </div>
        </div>
    </div>
</header>

<main class="container py-4">
    <div id="formContainer">
        <form id="formNatacion" class="cz-form" action="<?php echo APP_URL; ?>app/ajax/registroNatacionAjax.php" method="POST" autocomplete="off" novalidate>
            <input type="hidden" name="csrf_token" id="csrf_token" value="<?php echo $h($csrfToken); ?>">

            <ul class="nav cz-pasos" id="formTabs" role="tablist">
                <?php foreach ([['nadador', 'Nadador'], ['contacto', 'Contacto'], ['salud', 'Salud'], ['autorizacion', 'Autorización']] as $i => [$id, $txt]): ?>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link<?php echo $i === 0 ? ' active' : ''; ?>" id="tab-<?php echo $id; ?>" data-bs-toggle="pill"
                                data-bs-target="#seccion-<?php echo $id; ?>" type="button" role="tab" <?php echo $i > 0 ? 'disabled' : ''; ?>>
                            <span class="cz-num" aria-hidden="true"><?php echo $i + 1; ?></span>
                            <span class="cz-paso-texto"><?php echo $txt; ?></span>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>

            <p class="cz-leyenda">Inscripción a <strong>Natación</strong> en <strong><?php echo $h($piscina['piscina_nombre']); ?></strong>.
                Los campos con <span class="cz-req">*</span> son obligatorios.</p>

            <div class="tab-content">

                <!-- ═══ 1. NADADOR ═══ -->
                <div class="tab-pane fade show active" id="seccion-nadador" role="tabpanel">
                    <div class="cz-card card mb-4">
                        <div class="card-header"><i class="fas fa-person-swimming"></i> Datos del nadador</div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-12">
                                    <span class="form-label d-block">Tipo de identificación <?php echo $req; ?></span>
                                    <div class="nt-opciones" role="radiogroup" aria-label="Tipo de identificación del nadador">
                                        <input type="radio" class="btn-check" name="nadador_tipoidentificacion" id="nad_ced" value="CED" checked>
                                        <label class="nt-opcion" for="nad_ced">Cédula</label>
                                        <input type="radio" class="btn-check" name="nadador_tipoidentificacion" id="nad_pas" value="PAS">
                                        <label class="nt-opcion" for="nad_pas">Pasaporte</label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label for="nadador_identificacion" class="form-label">Identificación <?php echo $req; ?></label>
                                    <input type="text" class="form-control" id="nadador_identificacion" name="nadador_identificacion" maxlength="20" inputmode="numeric" placeholder="10 dígitos" required>
                                    <div class="invalid-feedback">La cédula no es válida</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="nadador_fechanacimiento" class="form-label">Fecha de nacimiento <?php echo $req; ?></label>
                                    <input type="date" class="form-control" id="nadador_fechanacimiento" name="nadador_fechanacimiento" max="<?php echo date('Y-m-d'); ?>" required>
                                    <div class="invalid-feedback">Indique la fecha de nacimiento</div>
                                    <div class="nt-edad" id="nt_edad" aria-live="polite"></div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="nadador_primernombre" class="form-label">Primer nombre <?php echo $req; ?></label>
                                    <input type="text" class="form-control" id="nadador_primernombre" name="nadador_primernombre" maxlength="50" required>
                                    <div class="invalid-feedback">Obligatorio</div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="nadador_segundonombre" class="form-label">Segundo nombre</label>
                                    <input type="text" class="form-control" id="nadador_segundonombre" name="nadador_segundonombre" maxlength="50">
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="nadador_apellidopaterno" class="form-label">Primer apellido <?php echo $req; ?></label>
                                    <input type="text" class="form-control" id="nadador_apellidopaterno" name="nadador_apellidopaterno" maxlength="50" required>
                                    <div class="invalid-feedback">Obligatorio</div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="nadador_apellidomaterno" class="form-label">Segundo apellido</label>
                                    <input type="text" class="form-control" id="nadador_apellidomaterno" name="nadador_apellidomaterno" maxlength="50">
                                </div>
                                <div class="col-12">
                                    <span class="form-label d-block">Sexo <?php echo $req; ?></span>
                                    <div class="nt-opciones" role="radiogroup" aria-label="Sexo del nadador">
                                        <input type="radio" class="btn-check" name="nadador_genero" id="gen_m" value="M">
                                        <label class="nt-opcion" for="gen_m">Masculino</label>
                                        <input type="radio" class="btn-check" name="nadador_genero" id="gen_f" value="F">
                                        <label class="nt-opcion" for="gen_f">Femenino</label>
                                    </div>
                                    <small class="text-danger" id="aviso_genero" style="display:none;">Seleccione una opción</small>
                                </div>
                            </div>
                            <div class="nt-pie-pasos justify-content-end">
                                <button type="button" class="btn btn-cz" data-ir="contacto">Siguiente <i class="fas fa-arrow-right"></i></button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ═══ 2. CONTACTO ═══ -->
                <div class="tab-pane fade" id="seccion-contacto" role="tabpanel">
                    <!-- Menor: el representante -->
                    <div class="cz-card card mb-4" id="bloque_representante">
                        <div class="card-header"><i class="fas fa-user-shield"></i> Representante del nadador</div>
                        <div class="card-body">
                            <p class="small text-muted">El nadador es menor de edad: registre a su padre, madre o representante legal. Es quien recibe los recibos y los avisos.</p>
                            <div class="row g-3">
                                <div class="col-12">
                                    <div class="nt-opciones" role="radiogroup" aria-label="Tipo de identificación del representante">
                                        <input type="radio" class="btn-check" name="rep_tipoidentificacion" id="rep_ced" value="CED" checked>
                                        <label class="nt-opcion" for="rep_ced">Cédula</label>
                                        <input type="radio" class="btn-check" name="rep_tipoidentificacion" id="rep_pas" value="PAS">
                                        <label class="nt-opcion" for="rep_pas">Pasaporte</label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label for="rep_identificacion" class="form-label">Identificación del representante <?php echo $req; ?></label>
                                    <input type="text" class="form-control" id="rep_identificacion" name="rep_identificacion" maxlength="20" inputmode="numeric" placeholder="10 dígitos">
                                    <div class="invalid-feedback">La cédula no es válida</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="rep_parentesco" class="form-label">Parentesco <?php echo $req; ?></label>
                                    <select class="form-select" id="rep_parentesco" name="rep_parentesco">
                                        <option value="">Seleccione…</option>
                                        <?php foreach ($parentescos as $p): ?><option value="<?php echo $h($p); ?>"><?php echo $h($p); ?></option><?php endforeach; ?>
                                    </select>
                                    <div class="invalid-feedback">Elija el parentesco</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="rep_nombres" class="form-label">Nombres <?php echo $req; ?></label>
                                    <input type="text" class="form-control" id="rep_nombres" name="rep_nombres" maxlength="100" autocomplete="given-name">
                                    <div class="invalid-feedback">Obligatorio</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="rep_apellidos" class="form-label">Apellidos <?php echo $req; ?></label>
                                    <input type="text" class="form-control" id="rep_apellidos" name="rep_apellidos" maxlength="100" autocomplete="family-name">
                                    <div class="invalid-feedback">Obligatorio</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="rep_celular" class="form-label">Celular <?php echo $req; ?></label>
                                    <input type="tel" class="form-control" id="rep_celular" name="rep_celular" maxlength="10" inputmode="numeric" placeholder="09XXXXXXXX" autocomplete="tel">
                                    <div class="invalid-feedback">10 dígitos que empiezan con 09</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="rep_correo" class="form-label">Correo <?php echo $req; ?></label>
                                    <input type="email" class="form-control" id="rep_correo" name="rep_correo" maxlength="120" placeholder="correo@ejemplo.com" autocomplete="email">
                                    <div class="invalid-feedback">Escriba un correo válido</div>
                                </div>
                                <div class="col-12">
                                    <label for="rep_direccion" class="form-label">Dirección</label>
                                    <input type="text" class="form-control" id="rep_direccion" name="rep_direccion" maxlength="200" placeholder="Barrio, calle principal y número" autocomplete="street-address">
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Adulto: su propio contacto -->
                    <div class="cz-card card mb-4" id="bloque_adulto" hidden>
                        <div class="card-header"><i class="fas fa-address-card"></i> Datos de contacto</div>
                        <div class="card-body">
                            <p class="small text-muted">Es mayor de edad: los recibos y los avisos le llegarán a usted.</p>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="nadador_celular" class="form-label">Celular <?php echo $req; ?></label>
                                    <input type="tel" class="form-control" id="nadador_celular" name="nadador_celular" maxlength="10" inputmode="numeric" placeholder="09XXXXXXXX" autocomplete="tel">
                                    <div class="invalid-feedback">10 dígitos que empiezan con 09</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="nadador_correo" class="form-label">Correo <?php echo $req; ?></label>
                                    <input type="email" class="form-control" id="nadador_correo" name="nadador_correo" maxlength="120" placeholder="correo@ejemplo.com" autocomplete="email">
                                    <div class="invalid-feedback">Escriba un correo válido</div>
                                </div>
                                <div class="col-12">
                                    <label for="nadador_direccion" class="form-label">Dirección</label>
                                    <input type="text" class="form-control" id="nadador_direccion" name="nadador_direccion" maxlength="200" placeholder="Barrio, calle principal y número" autocomplete="street-address">
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="nt-pie-pasos">
                        <button type="button" class="btn btn-outline-secondary" data-ir="nadador"><i class="fas fa-arrow-left"></i> Volver</button>
                        <button type="button" class="btn btn-cz" data-ir="salud">Siguiente <i class="fas fa-arrow-right"></i></button>
                    </div>
                </div>

                <!-- ═══ 3. SALUD ═══ -->
                <div class="tab-pane fade" id="seccion-salud" role="tabpanel">
                    <div class="cz-card card mb-4">
                        <div class="card-header"><i class="fas fa-heart-pulse"></i> Salud y emergencia</div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="nadador_condicion_medica" class="form-label">¿Alguna condición médica que el instructor deba conocer?</label>
                                    <textarea class="form-control" id="nadador_condicion_medica" name="nadador_condicion_medica" rows="3" maxlength="500"
                                              placeholder="Asma, epilepsia, alergias, otitis frecuente… Déjelo vacío si no hay nada que advertir."></textarea>
                                    <small class="text-muted"><i class="fas fa-lock me-1" aria-hidden="true"></i>Dato de salud: sólo lo verá el personal de Natación, para la seguridad del nadador en el agua.</small>
                                </div>
                                <div class="col-md-5">
                                    <label for="nadador_emergencia_nombre" class="form-label">Contacto de emergencia</label>
                                    <input type="text" class="form-control" id="nadador_emergencia_nombre" name="nadador_emergencia_nombre" maxlength="100">
                                </div>
                                <div class="col-7 col-md-4">
                                    <label for="nadador_emergencia_telefono" class="form-label">Teléfono</label>
                                    <input type="tel" class="form-control" id="nadador_emergencia_telefono" name="nadador_emergencia_telefono" maxlength="15" inputmode="numeric">
                                    <div class="invalid-feedback">Entre 7 y 15 dígitos</div>
                                </div>
                                <div class="col-5 col-md-3">
                                    <label for="nadador_emergencia_parentesco" class="form-label">Parentesco</label>
                                    <input type="text" class="form-control" id="nadador_emergencia_parentesco" name="nadador_emergencia_parentesco" maxlength="40">
                                </div>
                                <div class="col-12" id="usar_rep_caja">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="usar_rep"><i class="fas fa-user-shield me-1" aria-hidden="true"></i>Usar al representante</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="nt-pie-pasos">
                        <button type="button" class="btn btn-outline-secondary" data-ir="contacto"><i class="fas fa-arrow-left"></i> Volver</button>
                        <button type="button" class="btn btn-cz" data-ir="autorizacion">Siguiente <i class="fas fa-arrow-right"></i></button>
                    </div>
                </div>

                <!-- ═══ 4. AUTORIZACIÓN ═══ -->
                <div class="tab-pane fade" id="seccion-autorizacion" role="tabpanel">
                    <div class="cz-card card mb-4">
                        <div class="card-header"><i class="fas fa-shield-halved"></i> Autorizaciones (LOPDP)</div>
                        <div class="card-body">
                            <?php foreach ($consentimientos as $tipo => $b): $k = strtolower($tipo); ?>
                                <div class="nt-consent<?php echo $b['obligatoria'] ? '' : ' is-opcional'; ?>">
                                    <h2 class="h6 fw-bold mb-2"><?php echo $h($b['titulo']); ?></h2>
                                    <div class="nt-consent__texto"><?php echo $b['texto']; ?></div>
                                    <div class="form-check">
                                        <input class="form-check-input<?php echo $b['obligatoria'] ? ' consentimiento-obligatorio' : ''; ?>" type="checkbox"
                                               id="acepta_<?php echo $k; ?>" name="acepta_<?php echo $k; ?>" value="S">
                                        <label class="form-check-label fw-semibold" for="acepta_<?php echo $k; ?>">
                                            <?php echo $h($b['casilla']); ?><?php echo $b['obligatoria'] ? ' ' . $req : ' <span class="text-muted fw-normal">(opcional)</span>'; ?>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <div class="alert alert-warning d-flex align-items-start gap-2 py-2" id="aviso_consentimientos" role="status">
                                <i class="fas fa-triangle-exclamation mt-1" aria-hidden="true"></i>
                                <div style="font-size: .9rem;">Acepte las autorizaciones <strong>obligatorias</strong> para completar la inscripción.</div>
                            </div>
                            <p class="small text-muted mb-0">Al enviar declaro que la información es verídica y, si el nadador es menor de edad, que soy su representante legal.</p>
                        </div>
                    </div>
                    <div class="nt-pie-pasos">
                        <button type="button" class="btn btn-outline-secondary" data-ir="salud"><i class="fas fa-arrow-left"></i> Volver</button>
                        <div>
                            <button type="submit" class="btn btn-cz btn-cz-enviar w-100" id="btn_submit" disabled><i class="fas fa-circle-check"></i> Inscribir</button>
                            <div class="cz-cargando" id="btn_loading">
                                <div class="spinner-border spinner-border-sm" role="status" style="color: var(--cz-azul);"></div>
                                <span class="fw-semibold" style="color: var(--cz-azul);">Registrando…</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <div id="successContainer" style="display:none;">
        <div class="cz-card card">
            <div class="card-body cz-exito">
                <i class="fas fa-circle-check"></i>
                <h2>Inscripción registrada</h2>
                <p class="text-muted mb-3"><strong id="exito_nombre"></strong> quedó inscrito en Natación · <?php echo $h($piscina['piscina_nombre']); ?>.</p>
                <p class="text-muted">La escuela se pondrá en contacto para asignarle su curso y horario.</p>
                <button type="button" class="btn btn-cz mt-2" id="btn_otro" hidden><i class="fas fa-user-plus me-1"></i> Inscribir a otro hijo o hija</button>
            </div>
        </div>
    </div>
</main>

<footer class="cz-footer">
    <div class="container">&copy; <?php echo date('Y'); ?> <?php echo $h(ESCUELA_NOMBRE); ?> &mdash; Todos los derechos reservados</div>
</footer>

<script>var TOKEN_EXPIRY_TIMESTAMP = <?php echo (int)$expTimestamp; ?>, MAYORIA_EDAD = <?php echo registroNatacionController::MAYORIA_EDAD; ?>;</script>
<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/bootstrap5/js/bootstrap.bundle.min.js"></script>
<script src="<?php echo DS_FUTBOL_URL; ?>app/views/dist/js/sweetalert2.all.min.js"></script>
<script src="<?php echo APP_URL; ?>assets/js/natacion.js?v=<?php echo @filemtime(__DIR__ . '/assets/js/natacion.js') ?: time(); ?>"></script>
</body>
</html>
