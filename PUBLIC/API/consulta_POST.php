
<?php
// PUBLIC/API/consulta_POST.php
// Gestiona las consultas médicas.

require_once __DIR__ . '/../../APP/sesiones.php';
require_once __DIR__ . '/../../APP/pacientesCRUD.php';

$metodo = comprobarMetodo(['GET', 'POST']);

// Solo pueden acceder los médicos.
$usuario = requerirSesion('medico');

$pdo = obtenerConexion();

// GET: obtener el detalle de una consulta.
if ($metodo === 'GET') {

    $idConsulta = validarEntero($_GET['id'] ?? null);

    if ($idConsulta === null) {
        responderError('El identificador de la consulta no es válido', 400);
    }

    $stmt = $pdo->prepare(
        'SELECT c.id, c.fecha, c.sintomatologia,
                c.diagnostico, c.estado,
                p.nombre_apellido AS paciente,
                m.nombre_apellido AS medico
         FROM consulta c
         INNER JOIN paciente p ON p.id = c.id_paciente
         INNER JOIN medico m ON m.id = c.id_medico
         WHERE c.id = :id
         AND c.id_medico = :medico'
    );

    $stmt->execute([
        'id' => $idConsulta,
        'medico' => $usuario['id']
    ]);

    $consulta = $stmt->fetch();

    if (!$consulta) {
        responderError('Consulta no encontrada', 404);
    }

    responderExito('Consulta obtenida correctamente', $consulta);
}


// POST: registrar el diagnóstico y finalizar la consulta.

$datos = obtenerDatosPost();

$idConsulta = validarEntero($datos['idConsulta'] ?? null);

$diagnostico = validarTexto(
    $datos['decision'] ?? null,
    2000
);

$errores = [];

if ($idConsulta === null) {
    $errores['idConsulta'] = 'El identificador no es válido';
}

if ($diagnostico === null) {
    $errores['decision'] = 'El diagnóstico es obligatorio';
}

if (!empty($errores)) {
    responderError('Hay errores en los datos enviados', 400, $errores);
}

// Comprobar que la consulta pertenece al médico.

$stmt = $pdo->prepare(
    'SELECT id
     FROM consulta
     WHERE id = :id
     AND id_medico = :medico
     AND estado = "pendiente"'
);

$stmt->execute([
    'id' => $idConsulta,
    'medico' => $usuario['id']
]);

if (!$stmt->fetch()) {
    responderError('Consulta no encontrada o ya realizada', 404);
}

// Guardar el diagnóstico y cambiar el estado.

$stmt = $pdo->prepare(
    "UPDATE consulta
     SET diagnostico = :diagnostico,
         estado = 'realizada'
     WHERE id = :id
     AND id_medico = :medico"
);

$stmt->execute([
    'diagnostico' => $diagnostico,
    'id' => $idConsulta,
    'medico' => $usuario['id']
]);

responderExito(
    'Consulta registrada correctamente',
    ['idConsulta' => $idConsulta]
);
