<?php
// APP/consultasCRUD.php
// Funciones para gestionar las consultas médicas.

require_once __DIR__ . '/conexion.php';

// Carpeta de los PDF de las consultas. Tiene un .htaccess que impide abrirlos
// directamente por URL: solo se entregan con enviarPdfConsulta() tras comprobar la sesión.
const CARPETA_PDF = __DIR__ . '/../PDF';

/**
 * Ruta del PDF de una consulta (uno por consulta: PDF/consulta_<id>.pdf).
 */
function rutaPdfConsulta(int $idConsulta): string
{
    return CARPETA_PDF . '/consulta_' . $idConsulta . '.pdf';
}

/**
 * Indica si la consulta tiene un PDF guardado.
 */
function existePdfConsulta(int $idConsulta): bool
{
    return is_file(rutaPdfConsulta($idConsulta));
}

/**
 * Envía al navegador el PDF de la consulta y termina el script.
 * La API debe comprobar antes que la consulta pertenece al usuario.
 */
function enviarPdfConsulta(int $idConsulta): never
{
    $ruta = rutaPdfConsulta($idConsulta);

    if (!is_file($ruta)) {
        responderError('Esta consulta no tiene PDF', 404);
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="consulta_' . $idConsulta . '.pdf"');
    header('Content-Length: ' . filesize($ruta));
    readfile($ruta);
    exit;
}

/**
 * Obtener todas las consultas de un paciente.
 */
function obtenerConsultas(PDO $pdo, int $idPaciente): array
{
    $sql = "SELECT
                c.id,
                c.fecha,
                c.sintomatologia,
                c.diagnostico,
                c.estado,
                m.nombre_apellido AS medico,
                m.especialidad
            FROM consulta c
            INNER JOIN medico m
                ON c.id_medico = m.id
            WHERE c.id_paciente = :idPaciente
            ORDER BY c.fecha DESC";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'idPaciente' => $idPaciente
    ]);

    return $stmt->fetchAll();
}

/**
 * Obtener los detalles de una consulta concreta de un paciente.
 */
function obtenerDetalleConsulta(
    PDO $pdo,
    int $idConsulta,
    int $idPaciente
): ?array {

    $sql = "SELECT
                c.id,
                c.fecha,
                c.sintomatologia,
                c.diagnostico,
                c.estado,
                m.nombre_apellido AS medico,
                m.especialidad
            FROM consulta c
            INNER JOIN medico m
                ON c.id_medico = m.id
            WHERE c.id = :idConsulta
            AND c.id_paciente = :idPaciente";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'idConsulta' => $idConsulta,
        'idPaciente' => $idPaciente
    ]);

    return $stmt->fetch() ?: null;
}

/**
 * Comprobar si un médico está autorizado para atender
 * a un paciente.
 */
function medicoAutorizadoPaciente(
    PDO $pdo,
    int $idPaciente,
    int $idMedico
): bool {

    $sql = "SELECT 1
            FROM paciente_medico
            WHERE id_paciente = :idPaciente
            AND id_medico = :idMedico
            LIMIT 1";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'idPaciente' => $idPaciente,
        'idMedico' => $idMedico
    ]);

    return $stmt->fetchColumn() !== false;
}

/**
 * Registrar una nueva consulta médica.
 */
function registrarConsulta(
    PDO $pdo,
    int $idPaciente,
    int $idMedico,
    string $fecha,
    string $sintomatologia
): int {

    // Comprobar que el médico está autorizado.
    if (!medicoAutorizadoPaciente($pdo, $idPaciente, $idMedico)) {
        throw new InvalidArgumentException(
            'El médico no está autorizado para atender a este paciente'
        );
    }

    // Validar la fecha.
    $fechaValida = DateTime::createFromFormat('!Y-m-d', $fecha);

    if (
        !$fechaValida ||
        $fechaValida->format('Y-m-d') !== $fecha
    ) {
        throw new InvalidArgumentException(
            'La fecha de la consulta no es válida'
        );
    }

    // Validar los síntomas.
    $sintomatologia = trim($sintomatologia);

    if ($sintomatologia === '') {
        throw new InvalidArgumentException(
            'Los síntomas son obligatorios'
        );
    }

    // Registrar la consulta.
    $sql = "INSERT INTO consulta (
                id_medico,
                id_paciente,
                fecha,
                sintomatologia,
                estado
            )
            VALUES (
                :idMedico,
                :idPaciente,
                :fecha,
                :sintomatologia,
                'pendiente'
            )";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'idMedico' => $idMedico,
        'idPaciente' => $idPaciente,
        'fecha' => $fecha,
        'sintomatologia' => $sintomatologia
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Actualizar los síntomas, el diagnóstico y el estado
 * de una consulta.
 */
function actualizarConsulta(
    PDO $pdo,
    int $idConsulta,
    int $idMedico,
    string $sintomatologia,
    string $diagnostico,
    string $estado
): bool {

    // Comprobar que el estado es válido.
    if (!in_array($estado, ['pendiente', 'realizada'], true)) {
        return false;
    }

    // Comprobar que los síntomas y el diagnóstico tienen contenido.
    $sintomatologia = trim($sintomatologia);
    $diagnostico = trim($diagnostico);

    if ($sintomatologia === '' || $diagnostico === '') {
        return false;
    }

    // Actualizar únicamente consultas del médico correspondiente.
    $sql = "UPDATE consulta
            SET sintomatologia = :sintomatologia,
                diagnostico = :diagnostico,
                estado = :estado
            WHERE id = :idConsulta
            AND id_medico = :idMedico";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'sintomatologia' => $sintomatologia,
        'diagnostico' => $diagnostico,
        'estado' => $estado,
        'idConsulta' => $idConsulta,
        'idMedico' => $idMedico
    ]);

    return $stmt->rowCount() > 0;
}



