<?php
  
  require_once __DIR__ . '/conexion.php';

/**
 * Nombre y especialidad del medico , o null si no existe.
 */
function obtenerDatosMedico(PDO $pdo, int $idMedico): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, nombre_apellido AS nombre, especialidad
         FROM medico
         WHERE id = :id'
    );
    $stmt->execute(['id' => $idMedico]);

    return $stmt->fetch() ?: null;
}

/**
 * Número de consultas pendientes del medico en los proximos 7 días
 */
function contarConsultasProximos7Dias(PDO $pdo, int $idMedico): int
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM consulta
         WHERE id_medico = :id
           AND estado = 'pendiente'
           AND fecha >= CURDATE()
           AND fecha <  DATE_ADD(CURDATE(), INTERVAL 7 DAY)"
    );
    $stmt->execute(['id' => $idMedico]);

    return (int) $stmt->fetchColumn();
}

/**
 * Consultas pendientes de hoy: id, paciente y un extracto de la sintomatología. LEFT cuenta caracteres, no bytes, así que
 * no corta una tilde por la mitad. El extracto sale '' si no hay síntomas.
 */
function obtenerConsultasHoy(PDO $pdo, int $idMedico): array
{
    $stmt = $pdo->prepare(
        "SELECT c.id, p.nombre_apellido AS paciente,
                LEFT(c.sintomatologia, 100) AS sintomatologia
         FROM consulta c
         JOIN paciente p ON p.id = c.id_paciente
         WHERE c.id_medico = :id
           AND c.fecha = CURDATE()
           AND c.estado = 'pendiente'
         ORDER BY c.id"
    );
    $stmt->execute(['id' => $idMedico]);

    return $stmt->fetchAll();
}

/**
 * Detalle de una consulta DEL MÉDICO. La condición id_medico comprueba la
 * pertenencia: si es de otro medico devuelve null, igual que si no existe
 */
function obtenerConsultaMedico(PDO $pdo, int $idConsulta, int $idMedico): ?array
{
    $stmt = $pdo->prepare(
        'SELECT c.id, c.id_paciente, c.fecha, c.estado, c.sintomatologia, c.diagnostico,
                m.nombre_apellido AS medico, p.nombre_apellido AS paciente
         FROM consulta c
         JOIN medico m   ON m.id = c.id_medico
         JOIN paciente p ON p.id = c.id_paciente
         WHERE c.id = :consulta AND c.id_medico = :medico'
    );
    $stmt->execute(['consulta' => $idConsulta, 'medico' => $idMedico]);

    return $stmt->fetch() ?: null;
}

/**
 * Resto de medicos 
 */
function obtenerOtrosMedicos(PDO $pdo, int $idMedico): array
{
    $stmt = $pdo->prepare(
        'SELECT id, nombre_apellido AS nombre, especialidad
         FROM medico
         WHERE id <> :id
         ORDER BY nombre_apellido'
    );
    $stmt->execute(['id' => $idMedico]);

    return $stmt->fetchAll();
}

/**
 * Comprueba que existe un médico con ese id.
 */
function existeMedico(PDO $pdo, int $idMedico): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM medico WHERE id = :id');
    $stmt->execute(['id' => $idMedico]);

    return $stmt->fetchColumn() !== false;
}