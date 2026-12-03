// Almacena en memoria la lista de medicamentos añadidos durante la consulta.
let medicamentosAniadidos = [];

// Inicializa eventos, carga el catálogo de medicamentos y recupera la consulta actual.
window.onload = function () {
    cargarCatalogoMedicamentos();
    cargarMedicosDerivacion();

    const idConsulta = obtenerIdConsultaActual();
    if (idConsulta) {
        cargarConsulta(idConsulta);
    }

    // Si se marca "crónica", vacía el campo de días y lo deshabilita; si se desmarca, lo habilita.
    const checkboxCronica = document.getElementById("cronicaMedicamento");
    if (checkboxCronica) {
        checkboxCronica.addEventListener("change", function () {
            const campoDias = document.getElementById("numeroDiasMedicamento");
            if (campoDias) {
                if (this.checked) {
                    campoDias.value = "";
                    campoDias.disabled = true;
                } else {
                    campoDias.disabled = false;
                }
            }
        });
    }

    // Asocia el botón "Añadir medicacion" a la función que valida y agrega a la lista.
    const btnAniadir = document.getElementById("btnAniadirMedicacion");
    if (btnAniadir) {
        btnAniadir.addEventListener("click", function () {
            aniadirMedicacion();
        });
    }

    // Intercepta el envío del formulario para validar y registrar la consulta por fetch.
    const formularioConsulta = document.getElementById("formRegistrarMedicacion");
    if (formularioConsulta) {
        formularioConsulta.addEventListener("submit", function (event) {
            event.preventDefault();
            registrarConsultaFinal(idConsulta);
        });
    }
};

// Carga el catálogo de medicamentos desde el servidor y rellena el <select>.
function cargarCatalogoMedicamentos() {
    fetch("../../API/medicamentos_POST.php?catalogo=1", {
        method: "GET"
    })
        .then(function (respuesta) {
            return respuesta.json();
        })
        .then(function (datos) {
            if (!datos.ok) {
                alert(datos.mensaje);
                return;
            }

            const lista = datos.datos;
            const selectMed = document.getElementById("listaMedicamentos");
            if (!selectMed || !Array.isArray(lista)) return;

            for (let i = 0; i < lista.length; i++) {
                const med = lista[i];
                const nombre = typeof med === "string" ? med : med.nombre;
                if (nombre) {
                    const opcion = document.createElement("option");
                    opcion.value = nombre;
                    opcion.text = nombre;
                    selectMed.appendChild(opcion);
                }
            }
        })
        .catch(function (error) {
            console.log(error);
        });
}

// Obtiene el ID de la consulta desde la URL (?id=) y lo guarda en sessionStorage como respaldo.
function obtenerIdConsultaActual() {
    const parametros = new URLSearchParams(window.location.search);
    const idUrl = parametros.get("id");
    if (idUrl) {
        sessionStorage.setItem("idConsultaActual", idUrl);
        return idUrl;
    }
    return sessionStorage.getItem("idConsultaActual");
}

// Carga los datos de la consulta y sus recetas previas desde el servidor.
function cargarConsulta(idConsulta) {
    fetch("../../API/consulta_POST.php?id=" + encodeURIComponent(idConsulta), {
        method: "GET"
    })
        .then(function (respuesta) {
            return respuesta.json();
        })
        .then(function (datos) {
            if (!datos.ok) {
                alert(datos.mensaje);
                return;
            }

            const consulta = datos.datos;

            const divMedico = document.getElementById("nombreMedico");
            const divPaciente = document.getElementById("nombrePaciente");
            const divFecha = document.getElementById("fechaCita");
            const textareaSintomas = document.getElementById("sintomas");
            const textareaDiagnostico = document.getElementById("decision");

            // Rellena los campos informativos y los textareas editables.
            if (divMedico) divMedico.innerText = consulta.medico || "";
            if (divPaciente) divPaciente.innerText = consulta.paciente || "";
            if (divFecha) divFecha.innerText = consulta.fecha || "";
            if (textareaSintomas) textareaSintomas.value = consulta.sintomatologia || "";
            if (textareaDiagnostico) textareaDiagnostico.value = consulta.diagnostico || "";

            // Si la consulta ya tiene medicamentos guardados, los carga y muestra en la lista.
            if (consulta.medicamentos && consulta.medicamentos.length > 0) {
                medicamentosAniadidos = consulta.medicamentos;
                pintarListaMedicaciones();
            }
        })
        .catch(function (error) {
            console.log(error);
        });
}

// Valida los campos de posología y añade el medicamento a la lista de medicación de la consulta.
function aniadirMedicacion() {
    const errorLista = document.getElementById("errorListaMedicamentos");
    const errorCantidad = document.getElementById("errorCantidadMedicamento");
    const errorFrecuencia = document.getElementById("errorFrecuenciaMedicamento");
    const errorDias = document.getElementById("errorNumeroDiasMedicamento");

    // Limpia mensajes de error previos.
    if (errorLista) errorLista.innerText = "";
    if (errorCantidad) errorCantidad.innerText = "";
    if (errorFrecuencia) errorFrecuencia.innerText = "";
    if (errorDias) errorDias.innerText = "";

    const selectMed = document.getElementById("listaMedicamentos");
    const indice = selectMed.selectedIndex;
    const medicamento = indice > 0 ? selectMed.options[indice].value : "";

    const cantidad = document.getElementById("cantidadMedicamento").value;
    const frecuencia = document.getElementById("frecuenciaMedicamento").value;
    const diasTexto = document.getElementById("numeroDiasMedicamento").value;
    const esCronica = document.getElementById("cronicaMedicamento").checked;

    let valido = true;

    // Comprueba que se haya seleccionado un medicamento distinto de la opción por defecto.
    if (medicamento === "" || /^\s+$/.test(medicamento)) {
        if (errorLista) errorLista.innerText = "Seleccione un medicamento.";
        valido = false;
    }

    // Valida que cantidad tenga contenido y menos de 100 caracteres.
    if (cantidad === null || cantidad.length === 0 || /^\s+$/.test(cantidad)) {
        if (errorCantidad) errorCantidad.innerText = "La cantidad es obligatoria.";
        valido = false;
    } else if (cantidad.length >= 100) {
        if (errorCantidad) errorCantidad.innerText = "Debe tener menos de 100 caracteres.";
        valido = false;
    }

    // Valida que frecuencia tenga contenido y menos de 100 caracteres.
    if (frecuencia === null || frecuencia.length === 0 || /^\s+$/.test(frecuencia)) {
        if (errorFrecuencia) errorFrecuencia.innerText = "La frecuencia es obligatoria.";
        valido = false;
    } else if (frecuencia.length >= 100) {
        if (errorFrecuencia) errorFrecuencia.innerText = "Debe tener menos de 100 caracteres.";
        valido = false;
    }

    // Si es crónica asume 365 días; si no lo es, exige un número entero positivo menor de 100 caracteres.
    let dias = 365;
    if (!esCronica) {
        if (diasTexto === null || diasTexto.length === 0 || /^\s+$/.test(diasTexto) || isNaN(diasTexto)) {
            if (errorDias) errorDias.innerText = "Indique un número de días válido.";
            valido = false;
        } else if (diasTexto.length >= 100) {
            if (errorDias) errorDias.innerText = "Debe tener menos de 100 caracteres.";
            valido = false;
        } else {
            dias = parseInt(diasTexto, 10);
            if (dias <= 0) {
                if (errorDias) errorDias.innerText = "El número de días debe ser mayor que 0.";
                valido = false;
            }
        }
    }

    if (!valido) {
        return;
    }

    // Agrega el objeto de medicación al array y actualiza la lista visible.
    medicamentosAniadidos.push({
        nombre_medicamento: medicamento,
        cantidad: cantidad,
        frecuencia: frecuencia,
        dias: dias,
        cronica: esCronica
    });

    pintarListaMedicaciones();

    // Restablece los controles de medicación para introducir otra si hace falta.
    selectMed.selectedIndex = 0;
    document.getElementById("cantidadMedicamento").value = "";
    document.getElementById("frecuenciaMedicamento").value = "";
    document.getElementById("numeroDiasMedicamento").value = "";
    document.getElementById("numeroDiasMedicamento").disabled = false;
    document.getElementById("cronicaMedicamento").checked = false;
}

// Dibuja los elementos <li> dentro de #listaMedicacionesAniadidas con la posología de cada uno.
function pintarListaMedicaciones() {
    const listaUl = document.getElementById("listaMedicacionesAniadidas");
    if (!listaUl) return;

    listaUl.innerHTML = "";

    for (let i = 0; i < medicamentosAniadidos.length; i++) {
        const med = medicamentosAniadidos[i];
        const item = document.createElement("li");
        const tipoDuracion = med.cronica ? "Crónica (365 días)" : med.dias + " días";
        item.innerText =
            med.nombre_medicamento +
            " — " +
            med.cantidad +
            ", " +
            med.frecuencia +
            ", " +
            tipoDuracion;
        listaUl.appendChild(item);
    }
}

// Comprueba que existan síntomas y diagnóstico antes de registrar la consulta.
function validarConsultaFinal() {
    const errorDiagnostico = document.getElementById("errorDiagnostico");
    if (errorDiagnostico) errorDiagnostico.innerText = "";

    const sintomas = document.getElementById("sintomas").value;
    const diagnostico = document.getElementById("decision").value;

    if (sintomas === null || sintomas.length === 0 || /^\s+$/.test(sintomas)) {
        alert("Los síntomas son obligatorios.");
        return false;
    }

    if (diagnostico === null || diagnostico.length === 0 || /^\s+$/.test(diagnostico)) {
        if (errorDiagnostico) {
            errorDiagnostico.innerText = "El diagnóstico es obligatorio.";
        }
        return false;
    }

    return true;
}

// Rellena el <select> de derivación con el resto de médicos (acción "otros_medicos" de medico_POST.php).
function cargarMedicosDerivacion() {
    fetch("../../API/medico_POST.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({ accion: "otros_medicos" })
    })
        .then(function (respuesta) {
            return respuesta.json();
        })
        .then(function (datos) {
            const selectMedicos = document.getElementById("medicosSelect");
            if (!datos.ok || !selectMedicos) return;

            for (let i = 0; i < datos.datos.length; i++) {
                const medico = datos.datos[i];
                const opcion = document.createElement("option");
                opcion.value = medico.id;
                opcion.text = medico.nombre + " (" + medico.especialidad + ")";
                selectMedicos.appendChild(opcion);
            }
        })
        .catch(function (error) {
            console.log(error);
        });
}

// Div donde se muestra cada error que devuelve el servidor en "errores".
// Los de medicamentos llegan como "medicamentos.0.nombre": se usa la parte antes del punto.
const DIV_ERROR_SERVIDOR = {
    diagnostico: "errorDiagnostico",
    medicamentos: "errorMedicaciones",
    pdf: "errorPdf",
    derivarMedico: "errorMedico",
    derivarFecha: "errorFecha"
};

function limpiarErroresServidor() {
    Object.values(DIV_ERROR_SERVIDOR).forEach(function (idDiv) {
        document.getElementById(idDiv).innerText = "";
    });
}

function mostrarErroresServidor(errores) {
    for (const campo in errores) {
        const idDiv = DIV_ERROR_SERVIDOR[campo.split(".")[0]];
        if (idDiv) {
            document.getElementById(idDiv).innerText = errores[campo];
        }
    }
}

// Envía síntomas, diagnóstico, medicamentos, el PDF (opcional) y la derivación (opcional)
// a consulta_POST.php. Se usa FormData porque puede llevar un fichero; por eso la lista
// de medicamentos va como texto JSON.
function registrarConsultaFinal(idConsulta) {
    limpiarErroresServidor();

    if (!validarConsultaFinal()) {
        return;
    }

    const datosEnvio = new FormData();
    datosEnvio.append("idConsulta", idConsulta);
    datosEnvio.append("sintomatologia", document.getElementById("sintomas").value);
    datosEnvio.append("decision", document.getElementById("decision").value);
    datosEnvio.append("medicamentos", JSON.stringify(medicamentosAniadidos));
    datosEnvio.append("derivarMedico", document.getElementById("medicosSelect").value);
    datosEnvio.append("derivarFecha", document.getElementById("fecha").value);

    const pdf = document.getElementById("ficheroPdf").files[0];
    if (pdf) {
        datosEnvio.append("ficheroPdf", pdf);
    }

    fetch("../../API/consulta_POST.php", {
        method: "POST",
        body: datosEnvio
    })
        .then(function (respuesta) {
            // 401: sin sesión. 403: la sesión no es de un médico.
            if (respuesta.status === 401 || respuesta.status === 403) {
                location.href = "index.html";
                return null;
            }
            return respuesta.json();
        })
        .then(function (datos) {
            if (!datos) return;

            if (!datos.ok) {
                mostrarErroresServidor(datos.errores);
                alert(datos.mensaje);
                return;
            }

            // La consulta ya está realizada: se vuelve al panel del médico.
            sessionStorage.removeItem("idConsultaActual");
            alert("Consulta registrada correctamente.");
            location.href = "medico.html";
        })
        .catch(function (error) {
            console.log(error);
        });
}