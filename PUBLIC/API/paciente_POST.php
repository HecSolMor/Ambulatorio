<?php

// Incluimos el archivo que contiene las funciones relacionadas
// con la gestión y comprobación de las sesiones de los usuarios.
require_once __DIR__ . '/../../APP/sesiones.php';

// Incluimos las funciones para consultar y gestionar
// la información de los pacientes.
require_once __DIR__ . '/../../APP/pacientesCRUD.php';

// Incluimos las funciones relacionadas con los medicamentos
// y la medicación actual del paciente.
require_once __DIR__ . '/../../APP/medicamentosCRUD.php';

// Incluimos las funciones para consultar y gestionar
// las citas y consultas médicas.
require_once __DIR__ . '/../../APP/consultasCRUD.php';


// Se aceptan POST (todas las acciones) y GET (solo para abrir el PDF desde un enlace).
$metodo = comprobarMetodo(['GET', 'POST']);


// Comprobamos que el usuario tiene una sesión iniciada
// y que su rol corresponde a un paciente.
$usuario = requerirSesion('paciente');

// Guardamos el identificador del paciente que ha iniciado sesión.
$idPaciente = $usuario['id'];


// Obtenemos la conexión con la base de datos mediante PDO.
$pdo = obtenerConexion();

// Recogemos los datos de la petición (de la URL si es GET).
$datos = $metodo === 'GET' ? $_GET : obtenerDatosPost();

// Por GET solo se puede descargar el PDF: el resto de acciones (como pedir cita) van por POST.
if ($metodo === 'GET' && ($datos['accion'] ?? '') !== 'pdf') {
    header('Allow: POST');
    responderError('Método HTTP no permitido. Use: POST', 405);
}


// Utilizamos un switch para decidir qué operación realizar
// dependiendo de la acción recibida.
switch ($datos['accion'] ?? '') {

    // Se ejecuta cuando la acción recibida es 'panel'.
    case 'panel':

        // Devolvemos todos los datos necesarios para mostrar
        // el panel principal del paciente.
        responderExito('Datos del paciente', [

            // Obtenemos los datos personales del paciente.
            'paciente' => obtenerDatosPaciente($pdo, $idPaciente),

            // Obtenemos las próximas citas médicas del paciente.
            'proximas' => obtenerProximasCitas($pdo, $idPaciente),

            // Obtenemos la medicación que tiene actualmente.
            'medicacion' => obtenerMedicacionActivaPaciente($pdo, $idPaciente),

            // Obtenemos el historial de consultas anteriores.
            'pasadas' => obtenerConsultasPasadas($pdo, $idPaciente),

            // Obtenemos los médicos que atienden al paciente.
            'medicos' => obtenerMedicosPaciente($pdo, $idPaciente),
        ]);

    // Ambas acciones necesitan identificar una consulta concreta.
    case 'consulta':
    case 'pdf':

        // Validamos que el identificador de la consulta
        // sea un número entero válido.
        // Si no existe o no es válido, devuelve null.
        $idConsulta = validarEntero($datos['id'] ?? null);

        // Buscamos la consulta en la base de datos.
        // También comprobamos que pertenece al paciente
        // que ha iniciado sesión.
        $consulta = $idConsulta === null
            ? null
            : obtenerConsultaPaciente($pdo, $idConsulta, $idPaciente);

        // Si la consulta no existe o no pertenece al paciente,
        // devolvemos un error HTTP 404 (no encontrada).
        if ($consulta === null) {
            responderError('Consulta no encontrada', 404);
        }

        // Comprobamos si la acción solicitada es descargar el PDF.
        if ($datos['accion'] === 'pdf') {

            // Enviamos el archivo PDF correspondiente a la consulta.
            enviarPdfConsulta($idConsulta);
        }

        // Obtenemos las recetas asociadas a esa consulta.
        $consulta['recetas'] = obtenerRecetasConsulta($pdo, $idConsulta);

        // Comprobamos si existe un archivo PDF para esa consulta.
        // Guardamos el resultado (true o false) en tiene_pdf.
        $consulta['tiene_pdf'] = existePdfConsulta($idConsulta);

        // Devolvemos toda la información de la consulta,
        // incluyendo sus recetas y si dispone de un PDF.
        responderExito('Detalle de la consulta', $consulta);



    // Se ejecuta cuando el paciente quiere solicitar una nueva cita.
    case 'pedir_cita':

        // Creamos un array vacío donde guardaremos
        // los posibles errores de validación del formulario.
        $errores = [];


        // Obtenemos y validamos el identificador del médico.
        $idMedico = validarEntero($datos['medico'] ?? null);

        // Comprobamos que el identificador sea válido
        // y que ese médico atienda al paciente actual.
        if ($idMedico === null || !medicoTrataPaciente($pdo, $idMedico, $idPaciente)) {

            // Si no se cumplen las condiciones, guardamos
            // un mensaje de error asociado al campo médico.
            $errores['medico'] = 'Seleccione uno de sus médicos';
        }


        /**
         * Validamos la fecha de la cita.
         * El parámetro '+30 days' indica el límite temporal
         * que utiliza la función para validar la fecha.
         */

         $errorFecha = validarFechaCita($datos['fecha'] ?? null, '+30 days');
        

        // Si la fecha no es válida, guardamos el error correspondiente.

        if ($errorFecha !== null) {
            $errores['fecha'] = $errorFecha;
        }


        // Validamos el texto de los síntomas.
        // Se permite un máximo de 2000 caracteres.
        // El último parámetro false indica una opción de validación
        // definida por la propia función validarTexto().

        $sintomas = validarTexto($datos['sintomas'] ?? '', 2000, false);

        // Si la validación devuelve null, significa que el texto
        // no cumple las condiciones establecidas.

        if ($sintomas === null) {
            $errores['sintomas'] = 'La sintomatología no puede superar los 2000 caracteres';
        }


        /**
         * Comprobamos si se ha encontrado algún error.
         * Si el array contiene errores, devolvemos una respuesta 400
         *con los mensajes asociados a cada campo del formulario.
         */

        if ($errores) {
            responderError('Revise los datos del formulario', 400, $errores);
        }


        /**
         * Si todas las validaciones son correctas,
         * registramos la nueva cita en la base de datos.
         * Se envían el paciente, el médico, la fecha y los síntomas.
        */
        $idCita = registrarCita(
            $pdo,
            $idPaciente,
            $idMedico,
            $datos['fecha'],
            $sintomas
        );

        // Devolvemos una respuesta de éxito con el id de la cita y el código HTTP 201.
        responderExito('Cita registrada correctamente', ['id' => $idCita], 201);

    // Si la acción recibida no coincide con ninguna de las anteriores,
    // devolvemos un error HTTP 400 indicando que no se reconoce.
    default:
        responderError('Acción no reconocida', 400);
}