// Espera a que se cargue completamente la ventana y el DOM antes de ejecutar la lógica inicial.
window.onload = function () {
    // Solicita al servidor los datos iniciales del panel del paciente.
    cargarPanelPaciente();

    // Busca el formulario para pedir cita y asocia la validación y envío al evento submit.
    const formularioCita = document.getElementById("formPedirCita");
    if (formularioCita) {
        formularioCita.addEventListener("submit", function (event) {
            // Evita el envío tradicional del formulario para gestionarlo mediante fetch.
            event.preventDefault();
            enviarCitaPaciente();
        });
    }
};

// Realiza una petición POST con acción "panel" para obtener los datos del paciente y rellenar la vista.
function cargarPanelPaciente() {
    fetch("/PUBLIC/API/paciente_POST.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({ accion: "panel" })
    })
        .then(function (respuesta) {
            // Convierte el cuerpo de la respuesta JSON en un objeto JavaScript.
            return respuesta.json();
        })
        .then(function (datos) {
            // Si el servidor indica error, lo muestra mediante alert y detiene el proceso.
            if (!datos.ok && datos.error) {
                alert(datos.error);
                return;
            }

            // Extrae el objeto de datos según venga envuelto en data o directamente en datos.
            const payload = datos.data ? datos.data : datos;

            // Pinta cada sección disponible de la página del paciente.
            if (payload.paciente) {
                mostrarPaciente(payload.paciente);
            }
            if (payload.proximas) {
                mostrarProximasCitas(payload.proximas);
            }
            if (payload.medicacion) {
                mostrarMedicacion(payload.medicacion);
            }
            if (payload.pasadas) {
                mostrarConsultasPasadas(payload.pasadas);
            }
            if (payload.medicos) {
                rellenarMedicos(payload.medicos);
            }
        })
        .catch(function (error) {
            // Registra en consola si ocurre un fallo de red o de comunicación.
            console.log(error);
        });
}

// Muestra el nombre completo del paciente en su contenedor correspondiente.
function mostrarPaciente(paciente) {
    const contenedorNombre = document.getElementById("nombrePaciente");
    if (contenedorNombre) {
        const nombreCompleto = paciente.nombre_apellido
            ? paciente.nombre_apellido
            : (paciente.nombre + " " + paciente.apellidos).trim();
        contenedorNombre.innerText = nombreCompleto;
    }
}

// Muestra la próxima cita (ID, médico y fecha) o un aviso si no hay citas pendientes.
function mostrarProximasCitas(proximas) {
    const divIdCita = document.getElementById("idCita");
    const divMedico = document.getElementById("medico");
    const divFechaCita = document.getElementById("fechaCita");

    if (!proximas || proximas.length === 0) {
        if (divIdCita) divIdCita.innerText = "Sin citas próximas";
        if (divMedico) divMedico.innerText = "-";
        if (divFechaCita) divFechaCita.innerText = "-";
        return;
    }

    const cita = proximas[0];
    if (divIdCita) divIdCita.innerText = cita.id;
    if (divMedico) divMedico.innerText = cita.medico;
    if (divFechaCita) divFechaCita.innerText = cita.fecha;
}

// Muestra la medicación activa del paciente junto con su posología y fecha de fin.
function mostrarMedicacion(medicacion) {
    const divFinConsumo = document.getElementById("finConsumo");
    if (!divFinConsumo) return;

    if (!medicacion || medicacion.length === 0) {
        divFinConsumo.innerText = "Sin medicación activa";
        return;
    }

    // Construye una cadena con todos los medicamentos activos separados por " | ".
    let texto = "";
    for (let i = 0; i < medicacion.length; i++) {
        const item = medicacion[i];
        const nombreMed = item.nombre_medicamento || item.medicamento || "Medicación";
        const posologia = item.posologia || ((item.cantidad || "") + " " + (item.frecuencia || "")).trim();
        const fin = item.fecha_fin || item.fin_consumo || "";
        texto += nombreMed + " (" + posologia + ") - Fin: " + fin;
        if (i < medicacion.length - 1) {
            texto += " | ";
        }
    }
    divFinConsumo.innerText = texto;
}

// Rellena la tabla de consultas pasadas y asocia a cada fila la carga de su detalle al hacer clic.
function mostrarConsultasPasadas(pasadas) {
    const cuerpoTabla = document.getElementById("cuerpoTabla");
    if (!cuerpoTabla) return;

    // Limpia el contenido previo de la tabla antes de insertar las filas.
    cuerpoTabla.innerHTML = "";

    for (let i = 0; i < pasadas.length; i++) {
        const consulta = pasadas[i];
        const fila = document.createElement("tr");
        fila.style.cursor = "pointer";

        const celdaId = document.createElement("td");
        celdaId.innerText = consulta.id;

        const celdaFecha = document.createElement("td");
        celdaFecha.innerText = consulta.fecha;

        fila.appendChild(celdaId);
        fila.appendChild(celdaFecha);

        // Al pulsar sobre la fila, consulta el detalle de esa consulta concreta.
        fila.addEventListener("click", function () {
            cargarDetalleConsulta(consulta.id);
        });

        cuerpoTabla.appendChild(fila);
    }
}

// Solicita el detalle de una consulta pasada y muestra su información y enlace a PDF si existe.
function cargarDetalleConsulta(idConsulta) {
    fetch("/PUBLIC/API/paciente_POST.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({
            accion: "consulta",
            id: idConsulta
        })
    })
        .then(function (respuesta) {
            return respuesta.json();
        })
        .then(function (datos) {
            if (!datos.ok && datos.error) {
                alert(datos.error);
                return;
            }

            const detalle = datos.data ? datos.data : datos;
            const cajaDetalle = document.getElementById("detalleConsulta");
            const infoConsulta = document.getElementById("infoConsulta");
            const contenedorPdf = document.getElementById("pdfConsulta");

            // Hace visible el bloque de detalle de consulta.
            if (cajaDetalle) {
                cajaDetalle.style.display = "block";
            }

            if (infoConsulta) {
                infoConsulta.innerText =
                    "ID: " + detalle.id +
                    " | Fecha: " + detalle.fecha +
                    " | Médico: " + detalle.medico +
                    " (" + detalle.especialidad + ")" +
                    " | Estado: " + detalle.estado +
                    " | Síntomas: " + (detalle.sintomatologia || "-") +
                    " | Diagnóstico: " + (detalle.diagnostico || "-");
            }

            // Si la consulta dispone de PDF, crea el enlace para abrirlo en una pestaña nueva.
            if (contenedorPdf) {
                contenedorPdf.innerHTML = "";
                if (detalle.tiene_pdf) {
                    const enlacePdf = document.createElement("a");
                    enlacePdf.href = "/PUBLIC/API/paciente_POST.php?accion=pdf&id=" + detalle.id;
                    enlacePdf.target = "_blank";
                    enlacePdf.innerText = "Ver PDF de la consulta";
                    contenedorPdf.appendChild(enlacePdf);
                }
            }
        })
        .catch(function (error) {
            console.log(error);
        });
}

// Rellena el desplegable de médicos del paciente y selecciona por defecto el de cabecera si existe.
function rellenarMedicos(medicos) {
    const selectMedicos = document.getElementById("medicosSelect");
    if (!selectMedicos) return;

    selectMedicos.innerHTML = "";

    let indiceCabecera = 0;
    for (let i = 0; i < medicos.length; i++) {
        const medico = medicos[i];
        const opcion = document.createElement("option");
        opcion.value = medico.id;
        opcion.text = medico.nombre + " (" + medico.especialidad + ")";
        selectMedicos.appendChild(opcion);

        // Guarda el índice del médico marcado como cabecera para dejarlo seleccionado.
        if (medico.cabecera) {
            indiceCabecera = i;
        }
    }

    if (medicos.length > 0) {
        selectMedicos.selectedIndex = indiceCabecera;
    }
}

// Valida la selección del médico y las reglas de fecha (no pasada, laborable y hasta 30 días).
function validarCitaPaciente() {
    const errorMedico = document.getElementById("errorMedico");
    const errorFecha = document.getElementById("errorFecha");

    // Limpia mensajes de error anteriores.
    if (errorMedico) errorMedico.innerText = "";
    if (errorFecha) errorFecha.innerText = "";

    const selectMedicos = document.getElementById("medicosSelect");
    const idMedico = selectMedicos.options[selectMedicos.selectedIndex].value;

    // Comprueba que haya un médico válido seleccionado.
    if (idMedico === "" || isNaN(idMedico)) {
        if (errorMedico) errorMedico.innerText = "Seleccione uno de sus médicos.";
        return false;
    }

    // Comprueba que el campo de fecha no esté vacío ni formado solo por espacios.
    const valorFecha = document.getElementById("fecha").value;
    if (valorFecha === null || valorFecha.length === 0 || /^\s+$/.test(valorFecha)) {
        if (errorFecha) errorFecha.innerText = "Fecha no válida";
        return false;
    }

    // Divide la fecha YYYY-MM-DD para construir el objeto Date en hora local.
    const partes = valorFecha.split("-");
    if (partes.length !== 3) {
        if (errorFecha) errorFecha.innerText = "Fecha no válida";
        return false;
    }

    const anyo = parseInt(partes[0], 10);
    const mes = parseInt(partes[1], 10) - 1;
    const dia = parseInt(partes[2], 10);

    const fechaElegida = new Date(anyo, mes, dia);
    if (isNaN(fechaElegida.getTime())) {
        if (errorFecha) errorFecha.innerText = "Fecha no válida";
        return false;
    }

    // Calcula la fecha de hoy sin horas y el límite máximo de 30 días en el futuro.
    const ahora = new Date();
    const hoy = new Date(ahora.getFullYear(), ahora.getMonth(), ahora.getDate());
    const limiteMaximo = new Date(
        hoy.getFullYear(),
        hoy.getMonth(),
        hoy.getDate() + 30
    );

    // Rechaza fechas anteriores a hoy.
    if (fechaElegida < hoy) {
        if (errorFecha) errorFecha.innerText = "Fecha no válida";
        return false;
    }

    // Rechaza sábados (6) y domingos (0).
    const diaSemana = fechaElegida.getDay();
    if (diaSemana === 0 || diaSemana === 6) {
        if (errorFecha) errorFecha.innerText = "Por favor, elija un día laborable";
        return false;
    }

    // Rechaza fechas que superen los 30 días desde hoy.
    if (fechaElegida > limiteMaximo) {
        if (errorFecha) {
            errorFecha.innerText =
                "Tan malo no estarás. Pide una fecha como máximo 30 días en el futuro";
        }
        return false;
    }

    return true;
}

// Envía la nueva cita al servidor si pasa la validación y refresca el panel.
function enviarCitaPaciente() {
    if (!validarCitaPaciente()) {
        return;
    }

    const selectMedicos = document.getElementById("medicosSelect");
    const medico = selectMedicos.options[selectMedicos.selectedIndex].value;
    const fecha = document.getElementById("fecha").value;
    const sintomas = document.getElementById("sintomas").value;

    fetch("/PUBLIC/API/paciente_POST.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({
            accion: "pedir_cita",
            medico: medico,
            fecha: fecha,
            sintomas: sintomas
        })
    })
        .then(function (respuesta) {
            return respuesta.json();
        })
        .then(function (datos) {
            if (!datos.ok && datos.error) {
                alert(datos.error);
                return;
            }

            // Notifica el éxito, limpia el formulario y recarga los datos del panel.
            alert("Cita solicitada correctamente.");
            document.getElementById("formPedirCita").reset();
            cargarPanelPaciente();
        })
        .catch(function (error) {
            console.log(error);
        });
}