
<?php
// PUBLIC/API/consulta_POST.php
// Gestiona las consultas médicas.

require_once __DIR__ . '/../../APP/sesiones.php';
require_once __DIR__ . '/../../APP/consultasCRUD.php';
require_once __DIR__ . '/../../APP/medicamentosCRUD.php';

// Comprobar los métodos HTTP permitidos.
$metodo = comprobarMetodo(['GET', 'POST']);

// Solo pueden acceder los médicos.
$usuario = requerirSesion('medico');

// Obtener conexión.
$pdo = obtenerConexion();


// ==========================================
// GET: OBTENER EL DETALLE DE UNA CONSULTA
// ==========================================

if ($metodo === 'GET') {

    $idConsulta = validarEntero($_GET['id'] ?? null);

    if ($idConsulta === null) {
        responderError('El identificador no es válido', 400);
    }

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

    // Obtener las recetas de la consulta.
    $consulta['medicamentos'] =
        obtenerRecetasConsulta($pdo, $idConsulta);

    responderExito(
        'Consulta obtenida correctamente',
        $consulta
    );
}


// ==========================================
// POST: FINALIZAR UNA CONSULTA
// ==========================================

$datos = obtenerDatosPost();

$idConsulta = validarEntero($datos['idConsulta'] ?? null);

$sintomatologia = validarTexto(
    $datos['sintomatologia'] ?? null,
    5000
);

$diagnostico = validarTexto(
    $datos['decision'] ?? $datos['diagnostico'] ?? null,
    2000
);

$medicamentos = $datos['medicamentos'] ?? [];

$errores = [];

if ($idConsulta === null) {
    $errores['idConsulta'] = 'El identificador no es válido';
}

if ($sintomatologia === null) {
    $errores['sintomatologia'] = 'Los síntomas son obligatorios';
}

if ($diagnostico === null) {
    $errores['diagnostico'] = 'El diagnóstico es obligatorio';
}

if (!is_array($medicamentos)) {
    $errores['medicamentos'] = 'La lista de medicamentos no es válida';
}

if (!empty($errores)) {
    responderError('Hay errores en los datos enviados', 400, $errores);
}


// ==========================================
// VALIDAR LOS MEDICAMENTOS
// ==========================================

$recetasValidadas = [];

foreach ($medicamentos as $indice => $medicamento) {

    if (!is_array($medicamento)) {
        $errores["medicamentos.$indice"] = 'Datos no válidos';
        continue;
    }

    $nombre = trim($medicamento['nombre_medicamento'] ?? '');
    $cantidad = trim($medicamento['cantidad'] ?? '');
    $frecuencia = trim($medicamento['frecuencia'] ?? '');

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
            'Los días deben ser positivos';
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
        'Hay errores en los medicamentos',
        400,
        $errores
    );
}


// ==========================================
// REGISTRAR LA CONSULTA Y LAS RECETAS
// ==========================================

try {

    $pdo->beginTransaction();

    // Comprobar y bloquear la consulta.
    $sql = "SELECT id, fecha, estado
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

    if (!$consulta) {
        $pdo->rollBack();
        responderError('Consulta no encontrada', 404);
    }

    if ($consulta['estado'] !== 'pendiente') {
        $pdo->rollBack();
        responderError('La consulta ya está realizada', 409);
    }

    if ($consulta['fecha'] !== date('Y-m-d')) {
        $pdo->rollBack();
        responderError('Solo se pueden finalizar consultas de hoy', 400);
    }

    // Actualizar síntomas, diagnóstico y estado.
    $sql = "UPDATE consulta
            SET sintomatologia = :sintomatologia,
                diagnostico = :diagnostico,
                estado = 'realizada'
            WHERE id = :id
            AND id_medico = :medico
            AND estado = 'pendiente'";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'sintomatologia' => $sintomatologia,
        'diagnostico' => $diagnostico,
        'id' => $idConsulta,
        'medico' => $usuario['id']
    ]);

    // Registrar las recetas.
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
        'Consulta registrada correctamente',
        [
            'idConsulta' => $idConsulta,
            'estado' => 'realizada',
            'medicamentosRegistrados' => count($recetasValidadas)
        ]
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    responderError(
        'No se ha podido registrar la consulta',
        500
    );
}


