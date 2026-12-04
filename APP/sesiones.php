<?php
// APP/sesiones.php

// Autentica a los usuarios contra la base de datos, gestiona la sesión
// ($_SESSION) y comprueba los permisos antes de las operaciones protegidas.
//
// Este fichero NO recibe peticiones HTTP: se incluye con require_once.

// Incluye la conexión PDO y, a través de ella, respuestas.php.
require_once __DIR__ . '/conexion.php';

// Roles admitidos en la aplicación. Cada rol coincide con el nombre de la
// tabla donde están sus usuarios (medico y paciente). Al ser una lista
// cerrada, el nombre de la tabla nunca procede directamente del cliente.
const ROLES = ['medico', 'paciente'];

/**
 * Inicia la sesión PHP, o la reanuda si ya existe, con una cookie más segura.
 * Se puede llamar varias veces: solo actúa si la sesión aún no está iniciada.
 */
function iniciarSesion(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,        // la cookie dura hasta que se cierra el navegador
            'path'     => '/',
            'httponly' => true,     // JavaScript no puede leer la cookie de sesión
            'samesite' => 'Lax',    // no se envía en peticiones desde otros sitios
        ]);
        session_start();
    }
}

/**
 * Comprueba si el rol recibido es uno de los admitidos.
 */
function esRolValido(mixed $rol): bool
{
    return in_array($rol, ROLES, true);
}

/**
 * Comprueba las credenciales de un usuario en la base de datos.
 *
 * Busca el identificador en la tabla de su rol y compara la contraseña
 * recibida con el hash guardado (creado con password_hash) usando
 * password_verify. Devuelve los datos del usuario, sin el hash, si son
 * correctas, o null si no lo son.
 */
function autenticarUsuario(PDO $pdo, int $id, string $password, string $rol): ?array
{
    // Doble comprobación: el rol se usa como nombre de tabla en el SQL.
    if (!esRolValido($rol)) {
        return null;
    }

    // El nombre de tabla no se puede pasar como parámetro preparado, pero es
    // seguro porque viene de la lista ROLES. El identificador sí es un parámetro.
    $sql = "SELECT id, nombre_apellido, contrasena
            FROM $rol
            WHERE id = :id";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => $id]);
    $usuario = $stmt->fetch(); 

    // Tanto si el usuario no existe como si la contraseña no coincide se
    // devuelve lo mismo, para no dar pistas sobre qué dato era incorrecto.
    if ($usuario === false || !password_verify($password, $usuario['contrasena'])) {
        return null;
    }

    return [
        'id'     => (int) $usuario['id'],
        'nombre' => $usuario['nombre_apellido'],
        'rol'    => $rol,
    ];
}

/**
 * Inicia la sesión del usuario ya autenticado y guarda en $_SESSION
 * su identificador y su rol (y el nombre, para mostrarlo en el cliente).
 */
function abrirSesion(array $usuario): void
{
    iniciarSesion();

    // Se genera un identificador de sesión nuevo al autenticarse y se borra
    // el anterior. Evita la "fijación de sesión" (reutilizar un id conocido).
    session_regenerate_id(true);

    $_SESSION['id']     = $usuario['id'];
    $_SESSION['rol']    = $usuario['rol'];
    $_SESSION['nombre'] = $usuario['nombre'];
}

/**
 * Devuelve los datos del usuario con sesión iniciada, o null si no hay sesión.
 */
function obtenerUsuarioSesion(): ?array
{
    iniciarSesion();

    if (!isset($_SESSION['id'], $_SESSION['rol'])) {
        return null;
    }

    return [
        'id'     => $_SESSION['id'],
        'nombre' => $_SESSION['nombre'] ?? '',
        'rol'    => $_SESSION['rol'],
    ];
}

/**
 * Protege una operación. Se llama al principio de cada API protegida:
 *   - Sin sesión iniciada              - responde 401 (Unauthorized).
 *   - Con sesión, pero otro rol        - responde 403 (Forbidden).
 * Si todo es correcto, devuelve los datos del usuario para que la API use
 * su identificador (p. ej., para mostrar solo las citas de ese paciente).
 *
 * Ejemplo en PUBLIC/API/paciente.php:  $usuario = requerirSesion('paciente');
 */
function requerirSesion(?string $rol = null): array
{
    $usuario = obtenerUsuarioSesion();

    if ($usuario === null) {
        responderError('Debe iniciar sesión para realizar esta operación', 401);
    }

    if ($rol !== null && $usuario['rol'] !== $rol) {
        responderError('No tiene permiso para realizar esta operación', 403);
    }

    return $usuario;
}

/**
 * Cierra la sesión: vacía $_SESSION, caduca la cookie en el navegador
 * y destruye los datos de la sesión en el servidor.
 */
function cerrarSesion(): void
{
    iniciarSesion();

    // 1. Se eliminan todas las variables de sesión.
    $_SESSION = [];

    // 2. Se envía la cookie de sesión con fecha pasada para que el navegador la borre.
    //    Se usan los mismos parámetros con los que se creó.
    $parametros = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 3600,
        'path'     => $parametros['path'],
        'domain'   => $parametros['domain'],
        'secure'   => $parametros['secure'],
        'httponly' => $parametros['httponly'],
        'samesite' => $parametros['samesite'],
    ]);

    // 3. Se destruye la sesión en el servidor.
    session_destroy();
}