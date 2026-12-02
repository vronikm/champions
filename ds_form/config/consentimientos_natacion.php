<?php

/**
 * Textos de las autorizaciones LOPDP de la inscripción online de NATACIÓN
 * (ds_form/natacion.php, migración 110).
 *
 * Los acepta el propio nadador si es mayor de edad, o su representante si
 * es menor: los textos hablan del «titular de los datos o su representante
 * legal». Se guardan en dsn_consentimiento con el SHA-256 de ESTE texto
 * (consent_textohash): cada aceptación queda ligada a la redacción que se
 * mostró. Editar un texto cambia su hash, y es deliberado.
 *
 *   DATOS   obligatoria
 *   SALUD   obligatoria: el formulario pide la condición médica, que es un
 *           dato de salud (dato sensible, art. 26 LOPDP)
 *   IMAGEN  opcional: se puede inscribir sin otorgarla (el consentimiento
 *           debe ser libre); se guarda también la negativa
 *
 * Marcador: {ESCUELA}.
 */

return [

    'DATOS' => [
        'titulo'      => 'Tratamiento de datos personales',
        'obligatoria' => true,
        'texto'       => <<<HTML
<p>De conformidad con la <strong>Ley Orgánica de Protección de Datos Personales del Ecuador (LOPDP)</strong>
y su Reglamento, como titular de los datos o como representante legal del nadador menor de edad, declaro que:</p>

<p><strong>1. Información recopilada:</strong> Autorizo a <em>{ESCUELA}</em> a recopilar, almacenar y tratar los
datos que proporciono en este formulario: nombres, apellidos, número de cédula o pasaporte, fecha de nacimiento,
sexo, dirección, correo electrónico, número de celular y los datos del contacto de emergencia.</p>

<p><strong>2. Finalidad:</strong> Los datos se usarán exclusivamente para:</p>
<ul>
    <li>Gestionar la inscripción en Natación (cursos, planes de uso de la piscina y su horario).</li>
    <li>Emitir los recibos de pago.</li>
    <li>Comunicarnos con el nadador o su representante sobre clases, pagos y avisos.</li>
    <li>Cumplir las obligaciones legales y tributarias aplicables.</li>
</ul>

<p><strong>3. Derechos:</strong> Conforme a los artículos 17 al 24 de la LOPDP, puedo acceder, rectificar,
actualizar, eliminar y oponerme al tratamiento de los datos, así como solicitar su portabilidad, comunicándome
con la escuela.</p>

<p><strong>4. Conservación:</strong> Los datos se conservarán mientras el nadador esté inscrito y hasta dos años
después de su retiro, salvo que una obligación legal exija un plazo mayor.</p>

<p><strong>5. Seguridad:</strong> La escuela aplica medidas técnicas y organizativas para proteger los datos
contra el acceso no autorizado, la pérdida o la alteración.</p>
HTML,
        'casilla'     => 'He leído y acepto el tratamiento de los datos personales conforme a la LOPDP.',
    ],

    'SALUD' => [
        'titulo'      => 'Tratamiento de datos de salud',
        'obligatoria' => true,
        'texto'       => <<<HTML
<p>La condición médica que se informe en este formulario (por ejemplo asma, epilepsia, alergias u otitis
frecuente) es un <strong>dato de salud</strong>, que la LOPDP considera <strong>dato sensible</strong>
(art. 26).</p>

<p>Autorizo a <em>{ESCUELA}</em> a tratarlo con el único fin de <strong>proteger la seguridad del nadador
en el agua</strong>: lo conocerán el instructor y el personal del módulo de Natación, y no se usará para
ningún otro fin ni se compartirá con terceros, salvo en una emergencia médica.</p>

<p>Si el nadador no tiene ninguna condición que advertir, el campo puede quedar vacío. Puedo pedir que se
actualice o se elimine este dato en cualquier momento.</p>
HTML,
        'casilla'     => 'Autorizo el tratamiento de los datos de salud del nadador para su seguridad en el agua.',
    ],

    'IMAGEN' => [
        'titulo'      => 'Uso de la imagen (opcional)',
        'obligatoria' => false,
        'texto'       => <<<HTML
<p>Autorizo a <em>{ESCUELA}</em> a tomar y usar fotografías y videos del nadador durante las clases, las
competencias y las actividades de la escuela, para su difusión en sus redes sociales, su sitio web y su
material informativo, sin fines comerciales de terceros.</p>

<p>Esta autorización es <strong>voluntaria</strong>: <strong>no marcarla no impide la inscripción</strong>.
Se puede retirar en cualquier momento comunicándose con la escuela.</p>
HTML,
        'casilla'     => 'Autorizo el uso de la imagen del nadador.',
    ],
];
