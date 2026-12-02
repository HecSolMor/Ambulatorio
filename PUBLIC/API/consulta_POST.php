
<?php
// PUBLIC/API/consulta_POST.php
// Gestiona las consultas médicas.

// Incluir los archivos necesarios.
require_once __DIR__ . '/../../APP/sesiones.php';
require_once __DIR__ . '/../../APP/consultasCRUD.php';

// Comprobar los métodos HTTP permitidos.
$metodo = comprobarMetodo(['GET', 'POST']);

// Comprobar que el usuario tiene una sesión de médico.
$usuario = requerirSesion('medico');

// Obtener la conexión con la base de datos.
$pdo = obtenerConexion();


// ==========================================
// GET: OBTENER EL DETALLE DE UNA CONSULTA
// ==========================================

if ($metodo === 'GET') {

    // Validar el identificador de la consulta.
    $idConsulta = validarEntero($_GET['id'] ?? null);

    if ($idConsulta === null) {
        responderError(
            'El identificador de la consulta no es válido',
            400
        );
    }

    // Obtener la consulta del médico conectado.
    $sql = "SELECT
                c.id,
                c.fecha,
                c.sintomatologia,
                c.diagnostico,
                c.estado,
                p.nombre_apellido AS paciente,
                m.nombre_apellido AS medico,
                m.especialidad
            FROM consulta c
            INNER JOIN paciente p
                ON p.id = c.id_paciente
            INNER JOIN medico m
                ON m.id = c.id_medico
            WHERE c.id = :id
            AND c.id_medico = :medico";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'id' => $idConsulta,
        'medico' => $usuario['id']
    ]);

    $consulta = $stmt->fetch();

    // Comprobar que la consulta existe.
    if (!$consulta) {
        responderError('Consulta no encontrada', 404);
    }

    // Devolver los datos en formato JSON.
    responderExito(
        'Consulta obtenida correctamente',
        $consulta
    );
}


// ==========================================
// POST: REGISTRAR EL DIAGNÓSTICO
// ==========================================

// Obtener los datos enviados por el cliente.
$datos = obtenerDatosPost();

// Validar el identificador.
$idConsulta = validarEntero(
    $datos['idConsulta'] ?? null
);

// Validar el diagnóstico.
$diagnostico = validarTexto(
    $datos['decision'] ?? null,
    2000
);

// Comprobar los posibles errores.
$errores = [];

if ($idConsulta === null) {
    $errores['idConsulta'] = 'El identificador no es válido';
}

if ($diagnostico === null) {
    $errores['decision'] = 'El diagnóstico es obligatorio';
}

// Devolver los errores si existen.
if (!empty($errores)) {
    responderError(
        'Hay errores en los datos enviados',
        400,
        $errores
    );
}


// ==========================================
// COMPROBAR LA CONSULTA
// ==========================================

$sql = "SELECT id
        FROM consulta
        WHERE id = :id
        AND id_medico = :medico
        AND estado = 'pendiente'";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    'id' => $idConsulta,
    'medico' => $usuario['id']
]);

if (!$stmt->fetch()) {
    responderError(
        'Consulta no encontrada o ya realizada',
        404
    );
}


// ==========================================
// ACTUALIZAR LA CONSULTA
// ==========================================

// Utilizar la función del archivo consultasCRUD.php.
$actualizada = actualizarConsulta(
    $pdo,
    $idConsulta,
    $usuario['id'],
    $diagnostico,
    'realizada'
);

// Comprobar que se ha actualizado correctamente.
if (!$actualizada) {
    responderError(
        'No se ha podido actualizar la consulta',
        409
    );
}


// ==========================================
// RESPUESTA FINAL
// ==========================================

responderExito(
    'Consulta registrada correctamente',
    [
        'idConsulta' => $idConsulta,
        'estado' => 'realizada'
    ]
);

