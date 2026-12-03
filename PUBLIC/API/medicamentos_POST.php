<?php
// PUBLIC/API/medicamentos_POST.php
// Gestiona los medicamentos y las recetas médicas.

require_once __DIR__ . '/../../APP/sesiones.php';
require_once __DIR__ . '/../../APP/medicamentosCRUD.php';

// Comprobar el método HTTP.
$metodo = comprobarMetodo(['GET', 'POST']);

// Obtener la conexión.
$pdo = obtenerConexion();


// ==========================================
// GET: CONSULTAR MEDICAMENTOS Y RECETAS
// ==========================================

// Solo los médicos pueden consultar este catálogo
// y las recetas asociadas a sus consultas.
if ($metodo === 'GET') {

    $usuario = requerirSesion('medico');

    // Si se solicita el catálogo de medicamentos.
    if (isset($_GET['catalogo'])) {

        responderExito(
            'Medicamentos obtenidos correctamente',
            obtenerMedicamentos($pdo)
        );
    }

    // Si se solicita la medicación de un paciente.
    if (isset($_GET['idPaciente'])) {

        $idPaciente = validarEntero($_GET['idPaciente']);

        if ($idPaciente === null) {
            responderError('El ID del paciente no es válido', 400);
        }

        // Comprobar que el médico tiene autorización
        // para acceder a ese paciente.
        $sql = "SELECT 1
                FROM paciente_medico
                WHERE id_paciente = :paciente
                AND id_medico = :medico
                LIMIT 1";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            'paciente' => $idPaciente,
            'medico' => $usuario['id']
        ]);

        if (!$stmt->fetchColumn()) {
            responderError('No tienes permiso para acceder a este paciente', 403);
        }

        responderExito(
            'Medicación activa obtenida correctamente',
            obtenerMedicacionActivaPaciente($pdo, $idPaciente)
        );
    }

    // Si se solicita la receta de una consulta.
    $idConsulta = validarEntero($_GET['idConsulta'] ?? null);

    if ($idConsulta === null) {
        responderError('Debes indicar un ID de consulta válido', 400);
    }

    // Comprobar que la consulta pertenece al médico.
    $sql = "SELECT 1
            FROM consulta
            WHERE id = :id
            AND id_medico = :medico
            LIMIT 1";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'id' => $idConsulta,
        'medico' => $usuario['id']
    ]);

    if (!$stmt->fetchColumn()) {
        responderError('Consulta no encontrada', 404);
    }

    responderExito(
        'Recetas obtenidas correctamente',
        obtenerRecetasConsulta($pdo, $idConsulta)
    );
}


// ==========================================
// POST: REGISTRAR O ACTUALIZAR RECETAS
// ==========================================

// Solo los médicos pueden registrar recetas.
$usuario = requerirSesion('medico');

// Obtener los datos enviados.
$datos = obtenerDatosPost();

// Validar el ID de la consulta.
$idConsulta = validarEntero(
    $datos['idConsulta'] ?? null
);

// Obtener la lista de medicamentos.
$medicamentos = $datos['medicamentos'] ?? [];

$errores = [];

if ($idConsulta === null) {
    $errores['idConsulta'] = 'El ID de la consulta no es válido';
}

if (!is_array($medicamentos)) {
    $errores['medicamentos'] = 'La lista de medicamentos no es válida';
}

if (!empty($errores)) {
    responderError('Hay errores en los datos enviados', 400, $errores);
}


// ==========================================
// COMPROBAR LA CONSULTA
// ==========================================

$sql = "SELECT id, estado
        FROM consulta
        WHERE id = :id
        AND id_medico = :medico";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    'id' => $idConsulta,
    'medico' => $usuario['id']
]);

$consulta = $stmt->fetch();

if (!$consulta) {
    responderError('Consulta no encontrada', 404);
}

if ($consulta['estado'] !== 'pendiente') {
    responderError('La consulta ya está realizada', 409);
}


// ==========================================
// VALIDAR LOS MEDICAMENTOS
// ==========================================

$recetasValidadas = [];

foreach ($medicamentos as $indice => $medicamento) {

    if (!is_array($medicamento)) {
        $errores["medicamentos.$indice"] = 'Datos incorrectos';
        continue;
    }

    $nombre = validarTexto($medicamento['nombre_medicamento'] ?? null, 150) ?? '';
    $cantidad = validarTexto($medicamento['cantidad'] ?? null, 99) ?? '';
    $frecuencia = validarTexto($medicamento['frecuencia'] ?? null, 99) ?? '';

    $cronica = filter_var(
        $medicamento['cronica'] ?? false,
        FILTER_VALIDATE_BOOLEAN
    );

    $dias = validarEntero($medicamento['dias'] ?? null);

    if ($nombre === '' || !existeMedicamento($pdo, $nombre)) {
        $errores["medicamentos.$indice.nombre"] =
            'El medicamento no existe';
    }

    if ($cantidad === '' || mb_strlen($cantidad) >= 100) {
        $errores["medicamentos.$indice.cantidad"] =
            'La cantidad es obligatoria y debe tener menos de 100 caracteres';
    }

    if ($frecuencia === '' || mb_strlen($frecuencia) >= 100) {
        $errores["medicamentos.$indice.frecuencia"] =
            'La frecuencia es obligatoria y debe tener menos de 100 caracteres';
    }

    if ($cronica) {
        $dias = 365;
    } elseif ($dias === null || $dias <= 0) {
        $errores["medicamentos.$indice.dias"] =
            'Los días deben ser un número entero positivo';
    }

    if (
        $nombre !== '' &&
        existeMedicamento($pdo, $nombre) &&
        $cantidad !== '' &&
        mb_strlen($cantidad) < 100 &&
        $frecuencia !== '' &&
        mb_strlen($frecuencia) < 100 &&
        $dias !== null &&
        $dias > 0
    ) {
        $recetasValidadas[] = [
            'nombre' => $nombre,
            'cantidad' => $cantidad,
            'frecuencia' => $frecuencia,
            'dias' => $dias,
            'cronica' => $cronica
        ];
    }
}

if (!empty($errores)) {
    responderError(
        'Hay errores en los medicamentos enviados',
        400,
        $errores
    );
}


// ==========================================
// GUARDAR LAS RECETAS
// ==========================================

try {

    $pdo->beginTransaction();

    // Volver a comprobar y bloquear la consulta.
    $sql = "SELECT id, estado
            FROM consulta
            WHERE id = :id
            AND id_medico = :medico
            FOR UPDATE";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'id' => $idConsulta,
        'medico' => $usuario['id']
    ]);

    $consulta = $stmt->fetch();

    if (!$consulta || $consulta['estado'] !== 'pendiente') {
        $pdo->rollBack();
        responderError('La consulta no existe o ya está realizada', 409);
    }

    $fechaInicio = date('Y-m-d');

    foreach ($recetasValidadas as $receta) {

        $fechaFin = date(
            'Y-m-d',
            strtotime(
                $fechaInicio . ' +' . ($receta['dias'] - 1) . ' days'
            )
        );

        registrarReceta(
            $pdo,
            $idConsulta,
            $receta['nombre'],
            $receta['cantidad'],
            $receta['frecuencia'],
            $receta['dias'],
            $receta['cronica'],
            $fechaInicio,
            $fechaFin
        );
    }

    $pdo->commit();

    responderExito(
        'Medicamentos registrados correctamente',
        [
            'idConsulta' => $idConsulta,
            'totalMedicamentos' => count($recetasValidadas)
        ]
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log((string) $e);
    responderError(
        'No se han podido registrar los medicamentos',
        500
    );
}


