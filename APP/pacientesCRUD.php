<?php
// APP/pacientes.php
// Funciones de acceso a datos del paciente: información personal, médicos
// que le tratan, próximas citas, consultas pasadas y registro de nuevas citas.
//
// Este fichero NO recibe peticiones HTTP: se incluye con require_once.
// Todas las funciones reciben el PDO y el id del paciente de la sesión, así
// un paciente solo puede leer o crear datos suyos.
//
// Tablas y columnas que utiliza (deben coincidir con basedatos.sql):
//   paciente        (id, dni, nombre_apellido, fecha_nacimiento, sexo, contrasena)
//   medico          (id, nombre_apellido, especialidad, contrasena)
//   paciente_medico (id_paciente, id_medico)
//   consulta        (id, id_paciente, id_medico, fecha DATE, sintomatologia,
//                    diagnostico, estado 'pendiente' | 'realizada')
//
// La medicación actual y las recetas de una consulta están en medicamentos.php.

require_once __DIR__ . '/conexion.php';

// Especialidades que identifican al médico de cabecera.
const ESPECIALIDADES_CABECERA = ['CABECERA', 'FAMILIA'];

/**
 * Devuelve el nombre y la información personal del paciente (sin la
 * contraseña), o null si no existe.
 */
function obtenerDatosPaciente(PDO $pdo, int $idPaciente): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, nombre_apellido, dni, fecha_nacimiento, sexo
         FROM paciente
         WHERE id = :id'
    );
    $stmt->execute(['id' => $idPaciente]);

    return $stmt->fetch() ?: null;
}

/**
 * Devuelve los médicos que tratan al paciente: id, nombre, especialidad y
 * "cabecera" (true si es su médico de cabecera). El de cabecera sale primero.
 */
function obtenerMedicosPaciente(PDO $pdo, int $idPaciente): array
{
    $stmt = $pdo->prepare(
        'SELECT m.id, m.nombre_apellido AS nombre, m.especialidad
         FROM medico m
         JOIN paciente_medico pm ON pm.id_medico = m.id
         WHERE pm.id_paciente = :id
         ORDER BY m.nombre_apellido'
    );
    $stmt->execute(['id' => $idPaciente]);
    $medicos = $stmt->fetchAll();

    foreach ($medicos as &$medico) {
        $medico['cabecera'] = in_array(strtoupper($medico['especialidad']), ESPECIALIDADES_CABECERA, true);
    }
    unset($medico); // rompe la referencia del foreach

    // usort es estable: entre los que no son de cabecera se mantiene el orden por nombre.
    usort($medicos, fn($a, $b) => $b['cabecera'] <=> $a['cabecera']);

    return $medicos;
}

/**
 * Comprueba si el médico trata al paciente (está en paciente_medico).
 * Se usa antes de registrar una cita.
 */
function medicoTrataPaciente(PDO $pdo, int $idMedico, int $idPaciente): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1
         FROM paciente_medico
         WHERE id_medico = :medico AND id_paciente = :paciente'
    );
    $stmt->execute(['medico' => $idMedico, 'paciente' => $idPaciente]);

    return $stmt->fetchColumn() !== false;
}

/**
 * Próximas citas del paciente: las pendientes desde hoy en adelante.
 * Devuelve id, médico y fecha, de la más cercana a la más lejana.
 */
function obtenerProximasCitas(PDO $pdo, int $idPaciente): array
{
    $stmt = $pdo->prepare(
        "SELECT c.id, m.nombre_apellido AS medico, c.fecha
         FROM consulta c
         JOIN medico m ON m.id = c.id_medico
         WHERE c.id_paciente = :id
           AND c.estado = 'pendiente'
           AND c.fecha >= CURDATE()
         ORDER BY c.fecha"
    );
    $stmt->execute(['id' => $idPaciente]);

    return $stmt->fetchAll();
}

/**
 * Consultas pasadas del paciente: todas las que no son próximas citas
 * (ya realizadas o con fecha anterior a hoy). Devuelve id y fecha, de la
 * más reciente a la más antigua.
 */
function obtenerConsultasPasadas(PDO $pdo, int $idPaciente): array
{
    $stmt = $pdo->prepare(
        "SELECT id, fecha
         FROM consulta
         WHERE id_paciente = :id
           AND (estado = 'realizada' OR fecha < CURDATE())
         ORDER BY fecha DESC"
    );
    $stmt->execute(['id' => $idPaciente]);

    return $stmt->fetchAll();
}

/**
 * Detalle de una consulta del paciente: fecha, estado, médico, especialidad,
 * sintomatología y diagnóstico.
 * La condición id_paciente comprueba la pertenencia: si la consulta es de
 * otro paciente devuelve null, igual que si no existe (la API responde 404).
 * Las recetas se añaden con la función de medicamentos.php.
 */
function obtenerConsultaPaciente(PDO $pdo, int $idConsulta, int $idPaciente): ?array
{
    $stmt = $pdo->prepare(
        'SELECT c.id, c.fecha, c.estado, m.nombre_apellido AS medico, m.especialidad,
                c.sintomatologia, c.diagnostico
         FROM consulta c
         JOIN medico m ON m.id = c.id_medico
         WHERE c.id = :consulta AND c.id_paciente = :paciente'
    );
    $stmt->execute(['consulta' => $idConsulta, 'paciente' => $idPaciente]);

    return $stmt->fetch() ?: null;
}

/**
 * Registra una cita pendiente y devuelve su id.
 * Los datos deben llegar ya validados por la API (médico que trata al
 * paciente y fecha correcta con validarFechaCita). La sintomatología es
 * opcional: si llega vacía se guarda '' (la columna es NOT NULL).
 */
function registrarCita(PDO $pdo, int $idPaciente, int $idMedico, string $fecha, string $sintomatologia = ''): int
{
    $stmt = $pdo->prepare(
        "INSERT INTO consulta (id_paciente, id_medico, fecha, sintomatologia, estado)
         VALUES (:paciente, :medico, :fecha, :sintomatologia, 'pendiente')"
    );
    $stmt->execute([
        'paciente'       => $idPaciente,
        'medico'         => $idMedico,
        'fecha'          => $fecha,
        'sintomatologia' => $sintomatologia,
    ]);

    return (int) $pdo->lastInsertId();
}