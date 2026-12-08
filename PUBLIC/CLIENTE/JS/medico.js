// PUBLIC/CLIENTE/JS/medico.js
// Página principal del médico (medico.html):
//   1. Pide a medico_POST.php (POST, accion "panel") los datos del médico con sesión iniciada.
//   2. Muestra su nombre, su especialidad, el número de consultas de los
//      próximos 7 días y la tabla con las consultas de hoy.
//   3. Al elegir una fila, enseña el detalle y el botón para pasar consulta,
//      que abre konsulta.html?id=<id de la consulta>.
//
// Respuesta que espera de medico_POST.php (POST, accion "panel"), dentro de "datos":
//   {
//     "medico":          { "nombre": "...", "especialidad": "..." },
//     "consultasSemana": 3,
//     "consultasHoy":    [ { "id": 1, "paciente": "...", "sintomatologia": "..." } ]
//   }
// "sintomatologia" llega ya recortada a 100 caracteres por el servidor.

// Ruta de la API relativa a este HTML (PUBLIC/CLIENTE/HTML -> PUBLIC/API).
const URL_MEDICO = '../../API/medico_POST.php';

// Elementos de la página.
const cuerpoTabla = document.getElementById('cuerpoTabla');
const pestaniaConsulta = document.getElementById('pestaniaConsulta');
const btnPasarConsulta = document.getElementById('btnPasarConsulta');

// Id de la consulta elegida en la tabla (se usa al pulsar "Pasar consulta").
let idConsultaSeleccionada = null;

// El detalle empieza escondido hasta que se elige una consulta.
pestaniaConsulta.hidden = true;

/**
 * Sustituye el contenido de la tabla por una única fila con un mensaje
 * (no hay consultas, error al cargar...).
 */
function pintarMensaje(texto) {
    const fila = document.createElement('tr');
    const celda = document.createElement('td');
    celda.colSpan = 3;
    celda.textContent = texto;
    fila.appendChild(celda);
    cuerpoTabla.replaceChildren(fila);
}

/**
 * Rellena y enseña el bloque de detalle con la consulta elegida.
 */
function mostrarDetalle(consulta) {
    idConsultaSeleccionada = consulta.id;
    document.getElementById('idConsulta').textContent = consulta.id;
    document.getElementById('nombrePaciente').textContent = consulta.paciente;
    document.getElementById('sintomatologia').textContent = consulta.sintomatologia || 'Sin sintomatología';
    pestaniaConsulta.hidden = false;
}

/**
 * Crea la fila de la tabla para una consulta.
 */
function crearFila(consulta) {
    const fila = document.createElement('tr');

    // Se usa textContent y no innerHTML: los síntomas los escribe el paciente
    // y podrían contener HTML o scripts.
    for (const valor of [consulta.id, consulta.paciente, consulta.sintomatologia || '—']) {
        const celda = document.createElement('td');
        celda.textContent = valor;
        fila.appendChild(celda);
    }

    // Con tabindex la fila se puede elegir también con el teclado (Tab + Enter).
    fila.tabIndex = 0;
    fila.addEventListener('click', () => mostrarDetalle(consulta));
    fila.addEventListener('keydown', (evento) => {
        if (evento.key === 'Enter') {
            mostrarDetalle(consulta);
        }
    });

    return fila;
}

/**
 * Pinta en la tabla las consultas de hoy.
 */
function pintarConsultasHoy(consultas) {
    if (consultas.length === 0) {
        pintarMensaje('No tiene consultas para hoy');
        return;
    }

    cuerpoTabla.replaceChildren(...consultas.map(crearFila));
}

/**
 * Pide al servidor los datos del médico y los muestra en la página.
 */
async function cargarDatosMedico() {
    try {
        const respuesta = await fetch(URL_MEDICO, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ accion: 'panel' }),
        });

        // 401: no hay sesión. 403: la sesión es de un paciente. En los dos
        // casos el usuario tiene que identificarse como médico.
        if (respuesta.status === 401 || respuesta.status === 403) {
            location.href = 'index.html';
            return;
        }

        const json = await respuesta.json();

        if (!json.ok) {
            pintarMensaje(json.mensaje);
            return;
        }

        const datos = json.datos;
        document.getElementById('nombreMedico').textContent = datos.medico.nombre;
        document.getElementById('especialidadMedico').textContent = datos.medico.especialidad;
        document.getElementById('numeroConsultas').textContent = datos.consultasSemana;
        pintarConsultasHoy(datos.consultasHoy);
    } catch (error) {
        // Fallo de red o respuesta que no es JSON (p. ej., un error de PHP).
        console.error(error);
        pintarMensaje('No se han podido cargar los datos. Recargue la página.');
    }
}

// "Pasar consulta" abre la página de la consulta elegida.
// konsulta.html leerá el id de la URL y lo enviará a consulta_POST.php (?id=).
btnPasarConsulta.addEventListener('click', () => {
    location.href = 'konsulta.html?id=' + encodeURIComponent(idConsultaSeleccionada);
});

cargarDatosMedico();
