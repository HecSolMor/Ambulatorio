<?php
// APP/conexion.php
// Establece la conexión con MySQL/MariaDB mediante PDO.
// Este fichero NO recibe peticiones HTTP: se incluye con require_once.
// Se necesita responderError() para avisar en JSON si la conexión falla.
require_once __DIR__ . '/respuestasJSON.php';

// Datos de conexión (usuario por defecto de XAMPP: root sin contraseña).
const BD_HOST     = 'localhost';
const BD_NOMBRE   = 'ambulatorio_clase';
const BD_USUARIO  = 'root';
const BD_PASSWORD = '';

/**
 * Devuelve la conexión PDO con la base de datos.
 *
 * La conexión se crea solo la primera vez que se llama a la función y se
 * guarda en una variable estática; las siguientes llamadas reutilizan la
 * misma conexión. Así no se abren varias conexiones en una misma petición
 * y las transacciones afectan a todas las funciones que la usan.
 */
function obtenerConexion(): PDO
{
    // Una variable static conserva su valor entre llamadas a la función.
    static $pdo = null;

    if ($pdo === null) {
        // DSN (Data Source Name): driver, servidor, base de datos y codificación.
        $dsn = 'mysql:host=' . BD_HOST . ';dbname=' . BD_NOMBRE . ';charset=utf8mb4';

        try {
            $pdo = new PDO($dsn, BD_USUARIO, BD_PASSWORD, [
                // Si una consulta falla, PDO lanza una excepción (PDOException).
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                // fetch() y fetchAll() devuelven arrays asociativos por defecto.
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Consultas preparadas reales en el servidor MySQL (no emuladas por PHP).
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            
        } catch (PDOException $e) {
            // El mensaje técnico se guarda en el log del servidor. Al cliente se le
            // envía uno genérico para no revelar datos como el usuario o el host.
            error_log('Error de conexión PDO: ' . $e->getMessage());
            responderError('No se ha podido conectar con la base de datos', 500);
        }
    }

    return $pdo;
}