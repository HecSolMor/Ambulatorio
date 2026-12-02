<?php
// PUBLIC/API/logout.php

// Punto de entrada para el cierre de sesión.
//
// POST -> Cierra la sesión del usuario y comunica el resultado.
//         Se usa POST (y no GET) porque modifica el estado del servidor.

// sesiones.php incluye a su vez conexion.php y respuestas.php.
require_once __DIR__ . '/../../APP/sesiones.php';

comprobarMetodo(['POST']);

// Se comprueba antes de cerrar si había sesión, solo para informar al cliente.
$habiaSesion = obtenerUsuarioSesion() !== null;

cerrarSesion();

if ($habiaSesion) {
    responderExito('Sesión cerrada correctamente');
}

responderExito('No había ninguna sesión activa');