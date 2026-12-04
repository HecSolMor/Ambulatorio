<?php
// APP/respuestas.php
// Centraliza tres tareas que comparten todos los puntos de entrada:
//   1. El envío de respuestas JSON con una estructura homogénea.
//   2. La recepción de los datos de la petición (método y cuerpo).
//   3. Las validaciones comunes (enteros, textos y fechas).
//
// Este fichero NO recibe peticiones HTTP: se incluye con require_once.

// Zona horaria usada para calcular "hoy" en las validaciones de fechas.
date_default_timezone_set('Europe/Madrid');

// Los avisos de PHP no se muestran en la respuesta porque romperían el JSON.
// Se siguen guardando en el log de errores del servidor (Apache).
ini_set('display_errors', '0');

// Cualquier excepción que no se capture (por ejemplo, un error de SQL)
// termina en una respuesta JSON de error 500 en lugar de una página HTML.
// El detalle técnico va al log; al cliente solo se le da un mensaje genérico.
set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    responderError('Error interno del servidor', 500);
});


// 1. RESPUESTAS JSON

// Todas las respuestas, de éxito o de error, tienen las mismas claves:
// {
//     "ok":      true | false,        - resultado de la operación
//     "mensaje": "Texto descriptivo", - explicación para el usuario
//     "datos":   {...} | null,        - información devuelta (en el éxito)
//     "errores": {...}                - errores por campo (en la validación)
// }

/**
 * Envía una respuesta JSON con el código HTTP indicado y termina el script.
 * Es la única función que escribe la salida: el resto la utilizan.
 */
function enviarJSON(bool $ok, string $mensaje, mixed $datos, array $errores, int $codigoHttp): never
{
    http_response_code($codigoHttp);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode(
        [
            'ok'      => $ok,
            'mensaje' => $mensaje,
            'datos'   => $datos,
            // Se convierte a objeto para que en JSON sea siempre {} (nunca []).
            'errores' => (object) $errores,
        ],
        // Mantiene tildes y eñes legibles; sustituye bytes UTF-8 inválidos
        // en lugar de hacer fallar la codificación.
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

/**
 * Respuesta de éxito. Por defecto con código 200 (OK).
 * Usar 201 (Created) cuando se registra un nuevo elemento, como una cita.
 */
function responderExito(string $mensaje, mixed $datos = null, int $codigoHttp = 200): never
{
    enviarJSON(true, $mensaje, $datos, [], $codigoHttp);
}

/**
 * Respuesta de error. Códigos habituales en la aplicación:
 *   400 -> datos no válidos              401 - sin sesión / credenciales incorrectas
 *   403 -> sin permiso para el recurso   404 - recurso no encontrado
 *   405 -> método HTTP no permitido      500 - error interno del servidor
 * $errores permite indicar el error de cada campo: ['fecha' => 'No válida'].
 */
function responderError(string $mensaje, int $codigoHttp = 400, array $errores = []): never
{
    enviarJSON(false, $mensaje, null, $errores, $codigoHttp);
}


// 2. RECEPCIÓN DE DATOS


/**
 * Comprueba que la petición usa uno de los métodos HTTP permitidos.
 * Si no es así, responde con 405 (Method Not Allowed).
 * Devuelve el método usado para que la API decida qué operación realizar.
 */
function comprobarMetodo(array $permitidos): string
{
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if (!in_array($metodo, $permitidos, true)) {
        // La cabecera Allow indica al cliente qué métodos sí se aceptan.
        header('Allow: ' . implode(', ', $permitidos));
        responderError('Método HTTP no permitido. Use: ' . implode(', ', $permitidos), 405);
    }

    return $metodo;
}

/**
 * Devuelve los datos enviados en el cuerpo de una petición POST.
 * Admite los dos formatos que puede usar el cliente:
 *   - Formulario (FormData o x-www-form-urlencoded): PHP los deja en $_POST.
 *   - JSON (fetch con 'Content-Type: application/json'): se lee php://input.
 */
function obtenerDatosPost(): array
{
    $tipoContenido = $_SERVER['CONTENT_TYPE'] ?? '';

    if (stripos($tipoContenido, 'application/json') !== false) {
        // true -> json_decode devuelve un array asociativo en lugar de un objeto.
        $datos = json_decode(file_get_contents('php://input'), true);

        if (!is_array($datos)) {
            responderError('El cuerpo de la petición no es un JSON válido', 400);
        }

        return $datos;
    }

    return $_POST;
}


// 3. VALIDACIONES COMUNES

// Cada función recibe el valor tal y como llega del cliente y devuelve
// el valor ya limpio si es correcto, o null si no lo es. Así la API puede
// acumular los errores de todos los campos y devolverlos juntos.

/**
 * Valida un número entero mayor o igual que $minimo (por defecto, 1).
 * Sirve para identificadores, número de días, etc.
 */
function validarEntero(mixed $valor, int $minimo = 1): ?int
{
    $entero = filter_var($valor, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => $minimo],
    ]);

    return $entero === false ? null : $entero;
}

/**
 * Valida un texto: elimina los espacios de los extremos y comprueba que
 * no supera la longitud máxima. Si es obligatorio, no puede quedar vacío.
 * Un texto opcional vacío es válido y se devuelve como ''.
 */
function validarTexto(mixed $valor, int $longitudMaxima, bool $obligatorio = true): ?string
{
    // Arrays u otros tipos no son texto: se tratan como vacío.
    $texto = is_scalar($valor) ? trim((string) $valor) : '';

    if ($texto === '') {
        return $obligatorio ? null : '';
    }

    // mb_strlen cuenta caracteres (una "ñ" es 1), no bytes.
    return mb_strlen($texto) <= $longitudMaxima ? $texto : null;
}

/**
 * Valida una fecha con formato AAAA-MM-DD (el que envía <input type="date">).
 * Devuelve la fecha a las 00:00 para poder compararla por días.
 */
function validarFecha(mixed $valor): ?DateTimeImmutable
{
    if (!is_string($valor)) {
        return null;
    }

    $valor = trim($valor);

    // El "!" inicial pone la hora a 00:00:00.
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);

    // createFromFormat "corrige" fechas imposibles (2025-02-31 -> 2025-03-03),
    // por eso se comprueba que, al volver a formatearla, sigue siendo la misma.
    if ($fecha === false || $fecha->format('Y-m-d') !== $valor) {
        return null;
    }

    return $fecha;
}

/**
 * Validación común de la fecha de una cita. La usan la petición de cita del
 * paciente ('+30 days') y la derivación del médico ('+3 months'):
 *   - formato correcto,
 *   - no anterior a hoy,
 *   - no en fin de semana,
 *   - no posterior al plazo máximo de antelación.
 * Devuelve null si la fecha es correcta o el mensaje de error si no lo es.
 */
function validarFechaCita(mixed $valor, string $plazoMaximo): ?string
{
    $fecha = validarFecha($valor);

    if ($fecha === null) {
        return 'La fecha no es válida (formato AAAA-MM-DD)';
    }

    $hoy = new DateTimeImmutable('today');

    if ($fecha < $hoy) {
        return 'La fecha no puede ser anterior a hoy';
    }

    // format('N') devuelve el día de la semana: 1 = lunes ... 6 = sábado, 7 = domingo.
    if ((int) $fecha->format('N') >= 6) {
        return 'La fecha no puede caer en fin de semana';
    }

    if ($fecha > $hoy->modify($plazoMaximo)) {
        return 'La fecha supera la antelación máxima permitida';
    }

    return null;
}