
<?php
// APP/medicamentosCRUD.php
// Funciones para gestionar los medicamentos y las recetas médicas.

require_once __DIR__ . '/conexion.php';

/**
 * Obtener todos los medicamentos disponibles.
 */
function obtenerMedicamentos(PDO $pdo): array
{
    $sql = "SELECT nombre
            FROM medicamento
            ORDER BY nombre ASC";

    $stmt = $pdo->query($sql);

    return $stmt->fetchAll();
}

/**
 * Obtener las recetas asociadas a una consulta.
 */
function obtenerRecetasConsulta(PDO $pdo, int $idConsulta): array
{
    $sql = "SELECT
                id_consulta,
                nombre_medicamento,
                cantidad,
                frecuencia,
                dias,
                cronica,
                fecha_inicio,
                fecha_fin
            FROM receta
            WHERE id_consulta = :idConsulta
            ORDER BY nombre_medicamento ASC";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'idConsulta' => $idConsulta
    ]);

    return $stmt->fetchAll();
}

/**
 * Comprobar si existe un medicamento en el catálogo.
 */
function existeMedicamento(PDO $pdo, string $nombre): bool
{
    $sql = "SELECT 1
            FROM medicamento
            WHERE nombre = :nombre
            LIMIT 1";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'nombre' => $nombre
    ]);

    return $stmt->fetchColumn() !== false;
}

/**
 * Registrar o actualizar una receta médica.
 */
function registrarReceta(
    PDO $pdo,
    int $idConsulta,
    string $nombreMedicamento,
    string $cantidad,
    string $frecuencia,
    int $dias,
    bool $cronica,
    string $fechaInicio,
    string $fechaFin
): void {

    $sql = "INSERT INTO receta (
                id_consulta,
                nombre_medicamento,
                cantidad,
                frecuencia,
                dias,
                cronica,
                fecha_inicio,
                fecha_fin
            )
            VALUES (
                :idConsulta,
                :nombreMedicamento,
                :cantidad,
                :frecuencia,
                :dias,
                :cronica,
                :fechaInicio,
                :fechaFin
            )
            ON DUPLICATE KEY UPDATE
                cantidad = VALUES(cantidad),
                frecuencia = VALUES(frecuencia),
                dias = VALUES(dias),
                cronica = VALUES(cronica),
                fecha_inicio = VALUES(fecha_inicio),
                fecha_fin = VALUES(fecha_fin)";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'idConsulta' => $idConsulta,
        'nombreMedicamento' => $nombreMedicamento,
        'cantidad' => $cantidad,
        'frecuencia' => $frecuencia,
        'dias' => $dias,
        'cronica' => $cronica ? 1 : 0,
        'fechaInicio' => $fechaInicio,
        'fechaFin' => $fechaFin
    ]);
}

/**
 * Eliminar una receta de una consulta.
 */
function eliminarReceta(
    PDO $pdo,
    int $idConsulta,
    string $nombreMedicamento
): bool {

    $sql = "DELETE FROM receta
            WHERE id_consulta = :idConsulta
            AND nombre_medicamento = :nombreMedicamento";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'idConsulta' => $idConsulta,
        'nombreMedicamento' => $nombreMedicamento
    ]);

    return $stmt->rowCount() > 0;
}

