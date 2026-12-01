<?php

namespace natacion\controllers;

/**
 * Regla de negocio incumplida dentro de una transacción: se deshace lo
 * hecho y el mensaje llega tal cual al usuario (no es un fallo técnico).
 */
class ErrorNegocio extends \RuntimeException
{
    public string $titulo;
    public string $icono;

    public function __construct(string $titulo, string $mensaje, string $icono = 'error')
    {
        parent::__construct($mensaje);
        $this->titulo = $titulo;
        $this->icono  = $icono;
    }
}
