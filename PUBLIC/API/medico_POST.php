<?php

// Incluimos el archivo que contiene las funciones relacionadas
// con las sesiones de los usuarios (comprobar sesión, permisos, etc.).

require_once __DIR__ . '/../../APP/sesiones.php';

// Incluimos el archivo que contiene las funciones para gestionar
// los datos de los médicos y sus consultas en la base de datos.

require_once __DIR__ . '/../../APP/medicosCRUD.php';


// Comprobamos que la petición recibida utiliza el método POST.
// Si se utiliza otro método (GET, PUT, DELETE...), se rechazará.

comprobarMetodo(['POST']);


// Comprobamos que el usuario tiene una sesión iniciada
// y que su rol corresponde a un médico.
// Si no cumple estas condiciones, no podrá continuar.

$usuario = requerirSesion('medico');


// Guardamos el identificador del médico que ha iniciado sesión.
// Así podremos consultar únicamente sus propios datos.

$idMedico = $usuario['id'];


// Obtenemos la conexión con la base de datos mediante PDO.

$pdo = obtenerConexion();


// Recogemos los datos enviados en la petición POST.
// Estos datos pueden incluir la acción que queremos ejecutar.

$datos = obtenerDatosPost();


// Utilizamos un switch para decidir qué operación realizar
// dependiendo del valor recibido en el campo 'accion'.

switch ($datos['accion'] ?? '') {

    // Se ejecuta cuando la petición POST contiene:
    // accion = 'panel'

    case 'panel':

        // Devolvemos una respuesta de éxito con los datos
        // necesarios para mostrar el panel principal del médico.

        responderExito('Datos del médico', [

            // Obtenemos la información personal del médico.

            'medico' => obtenerDatosMedico($pdo, $idMedico),

            // Contamos las consultas que tiene previstas
            // durante los próximos 7 días.

            'consultasSemana' => contarConsultasProximos7Dias($pdo, $idMedico),

            // Obtenemos las consultas correspondientes al día de hoy.

            'consultasHoy' => obtenerConsultasHoy($pdo, $idMedico),
        ]);


    // Se ejecuta cuando la petición POST contiene:
    // accion = 'otros_medicos'

    case 'otros_medicos':

        // Devolvemos una respuesta de éxito con la información
        // de los demás médicos, excluyendo al médico actual.

        responderExito('Otros medicos', obtenerOtrosMedicos($pdo, $idMedico));

    // Si la acción recibida no coincide con ninguna de las
    // anteriores, devolvemos un error con código HTTP 400.
    
    default:

        responderError('Acción no reconocida', 400);
}