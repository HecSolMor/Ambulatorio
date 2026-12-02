
<?php
// PUBLIC/API/consulta_POST.php
// Gestiona las consultas médicas.

require_once __DIR__ . '/../../APP/sesiones.php';

$metodo = comprobarMetodo(['GET', 'POST']);
$usuario = requerirSesion('medico');
$pdo = obtenerConexion();

// GET: mostrar consultas pendientes del médico o el detalle de una consulta.
if ($metodo === 'GET') {

    $idConsulta = validarEntero($_GET['id'] ?? null, 1);

    if (isset($_GET['id']) && $idConsulta === null) {
        responderError('El ID de la consulta no es válido', 400);
    }

    if ($idConsulta !== null) {

        $sql = "SELECT c.id, c.fecha, c.sintomatologia,
                       c.diagnostico, c.estado,
                       p.nombre_apellido AS paciente,
                       m.nombre_apellido AS medico
                FROM consulta c
                INNER JOIN paciente p ON p.id = c.id_paciente
                INNER JOIN medico m ON m.id = c.id_medico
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

        responderExito('Consulta encontrada', $consulta);
    }

    $sql = "SELECT c.id, c.fecha, c.sintomatologia,
                   c.estado, p.nombre_apellido AS paciente
            FROM consulta c
            INNER JOIN paciente p ON p.id = c.id_paciente
            WHERE c.id_medico = :medico
            AND c.estado = 'pendiente'
            ORDER BY c.fecha ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['medico' => $usuario['id']]);

    responderExito('Consultas pendientes', $stmt->fetchAll());
}


// POST: guardar el diagnóstico y finalizar la consulta.

$datos = obtenerDatosPost();

$idConsulta = validarEntero($datos['idConsulta'] ?? null, 1);

$diagnostico = validarTexto(
    $datos['decision'] ?? null,
    2000
);

$errores = [];

if ($idConsulta === null) {
    $errores['idConsulta'] = 'El ID de la consulta no es válido';
}

if ($diagnostico === null) {
    $errores['decision'] = 'El diagnóstico es obligatorio';
}

if (!empty($errores)) {
    responderError('Revisa los datos enviados', 400, $errores);
}

// Comprobar que la consulta pertenece al médico.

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
    responderError('Consulta no encontrada o ya realizada', 404);
}

// Actualizar el diagnóstico.

$sql = "UPDATE consulta
        SET diagnostico = :diagnostico,
            estado = 'realizada'
        WHERE id = :id
        AND id_medico = :medico";

$stmt = $pdo->prepare($sql);
$stmt->execute([
    'diagnostico' => $diagnostico,
    'id' => $idConsulta,
    'medico' => $usuario['id']
]);

responderExito(
    'Consulta finalizada correctamente',
    ['idConsulta' => $idConsulta]
);
