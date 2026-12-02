<?php
// PUBLIC/API/login.php
// Punto de entrada para el inicio de sesión.
//
// GET  -> Comprueba si hay una sesión activa y devuelve sus datos.
// POST -> Recibe las credenciales, las valida, autentica al usuario
//         e inicia la sesión. Campos (formulario o JSON):
//            identificador  - id del médico o del paciente (entero > 0)
//            password       - contraseña (obligatoria)
//            rol            - "medico" o "paciente"

// sesiones.php incluye a su vez conexion.php y respuestas.php.
require_once __DIR__ . '/../../APP/sesiones.php';

// Solo se aceptan GET y POST; cualquier otro método recibe un 405.
$metodo = comprobarMetodo(['GET', 'POST']);



// GET: comprobar la sesión activa

// Permite al cliente saber, al cargar la página, si el usuario ya está
// identificado y con qué rol, sin tener que volver a pedir las credenciales.
if ($metodo === 'GET') {
    $usuario = obtenerUsuarioSesion();

    if ($usuario === null) {
        responderExito('No hay ninguna sesión activa', ['autenticado' => false]);
    }

    responderExito('Sesión activa', [
        'autenticado' => true,
        'usuario'     => $usuario,
    ]);
}



// POST: iniciar sesión

$datos = obtenerDatosPost();

// 1. Validación de los datos recibidos.
//    Se acumulan los errores de todos los campos para devolverlos juntos.
$errores = [];

$id = validarEntero($datos['identificador'] ?? null);
if ($id === null) {
    $errores['identificador'] = 'El identificador es obligatorio y debe ser un número entero positivo';
}

// La contraseña no se recorta con trim: los espacios pueden formar parte de ella.
$password = $datos['password'] ?? '';
if (!is_string($password) || $password === '' || strlen($password) > 255) {
    $errores['password'] = 'La contraseña es obligatoria y no puede superar los 255 caracteres';
}

// El rol se normaliza a minúsculas para aceptar "Medico", "PACIENTE", etc.
$rol = is_string($datos['rol'] ?? null) ? strtolower(trim($datos['rol'])) : '';
if (!esRolValido($rol)) {
    $errores['rol'] = 'El rol debe ser "medico" o "paciente"';
}

if (!empty($errores)) {
    responderError('Los datos de acceso no son válidos', 400, $errores);
}

// 2. Comprobación de las credenciales en la base de datos.
$usuario = autenticarUsuario(obtenerConexion(), $id, $password, $rol);

if ($usuario === null) {
    // Mensaje genérico: no se indica si falló el identificador o la contraseña.
    responderError('Identificador o contraseña incorrectos', 401);
}

// 3. Credenciales correctas: se guarda el usuario en la sesión y se devuelven sus datos.
abrirSesion($usuario);

responderExito('Sesión iniciada correctamente', [
    'autenticado' => true,
    'usuario'     => $usuario,
]);