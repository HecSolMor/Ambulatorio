
<?php
// PUBLIC/API/consulta_POST.php
// Gestiona las consultas médicas.

require_once __DIR__ . '/../../APP/sesiones.php';

// Comprobar el método HTTP.
$metodo = comprobarMetodo(['GET', 'POST']);

// Comprobar que hay un médico con sesión iniciada.
$usuario = requerirSesion('medico');

// Obtener la conexión con la base de datos.
$pdo = obtenerConexion();


// ==========================================
// GET: CONSULTAR LAS CITAS DEL MÉDICO
// ==========================================

if ($metodo === 'GET') {

    // Comprobar si se ha solicitado una consulta concreta.
    $idConsulta = validarEntero($_GET['id'] ?? null);

    if (isset($_GET['id']) && $idConsulta === null) {
        responderError('El ID de la consulta no es válido', 400);
    }

    // Si existe un ID, obtener el detalle de esa consulta.
    if ($idConsulta !== null) {

        $sql = "SELECT
                    c.id,
                    c.fecha,
                    c.sintomatologia,
                    c.diagnostico,
                    c.estado,
                    p.nombre_apellido AS paciente,
                    m.nombre_apellido AS medico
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

        if (!$consulta) {
            responderError('Consulta no encontrada', 404);
        }

        responderExito(
            'Consulta encontrada correctamente',
            $consulta
        );
    }

    // Si no hay ID, mostrar las consultas pendientes del médico.
    $sql = "SELECT
                c.id,
                c.fecha,
                c.sintomatologia,
                c.estado,
                p.nombre_apellido AS paciente
            FROM consulta c
            INNER JOIN paciente p
                ON p.id = c.id_paciente
            WHERE c.id_medico = :medico
            AND c.estado = 'pendiente'
            ORDER BY c.fecha ASC";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'medico' => $usuario['id']
    ]);

    responderExito(
        'Consultas pendientes obtenidas correctamente',
        $stmt->fetchAll()
    );
}


// ==========================================
// POST: FINALIZAR UNA CONSULTA
// ==========================================

// Obtener los datos enviados por JavaScript.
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

// Recoger los posibles errores.
$errores = [];

if ($idConsulta === null) {
    $errores['idConsulta'] = 'El ID de la consulta no es válido';
}

if ($diagnostico === null) {
    $errores['decision'] = 'El diagnóstico es obligatorio';
}

// Si hay errores, devolverlos.
if (!empty($errores)) {
    responderError(
        'Hay errores en los datos enviados',
        400,
        $errores
    );
}


// Comprobar que la consulta existe,
// pertenece al médico y está pendiente.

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


// Actualizar el diagnóstico y el estado.

$sql = "UPDATE consulta
        SET diagnostico = :diagnostico,
            estado = 'realizada'
        WHERE id = :id
        AND id_medico = :medico
        AND estado = 'pendiente'";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    'diagnostico' => $diagnostico,
    'id' => $idConsulta,
    'medico' => $usuario['id']
]);

if ($stmt->rowCount() !== 1) {
    responderError(
        'No se ha podido finalizar la consulta',
        409
    );
}


// Devolver respuesta correcta.
responderExito(
    'Consulta finalizada correctamente',
    [
        'idConsulta' => $idConsulta,
        'estado' => 'realizada'
    ]
);

