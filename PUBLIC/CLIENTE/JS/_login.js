// PUBLIC/CLIENTE/JS/_login.js
// Lógica de la página de inicio de sesión (index.html):
//   1. Al cargar, si ya hay una sesión activa, redirige a la página de su rol.
//   2. Valida el formulario en el cliente y envía las credenciales por POST,
//      en formato JSON, a _login.php.
//   3. Muestra debajo de cada campo los errores que devuelve el servidor.
//
// Todas las respuestas de la API tienen la forma:
//   { "ok": true|false, "mensaje": "...", "datos": {...}|null, "errores": {...} }

// Ruta de la API relativa a este HTML (PUBLIC/CLIENTE/HTML -> PUBLIC/API).
const URL_LOGIN = '../../API/_login.php';

// Página a la que va cada rol después de iniciar sesión.
const PAGINA_ROL = {
    medico: 'medico.html',
    paciente: 'paciente.html',
};

// Elementos del formulario.
const formLogin = document.getElementById('formLogin');
const campoUsuario = document.getElementById('usuario');
const campoContrasenia = document.getElementById('Contrasenia');
const campoRol = document.getElementById('rol');

// Div donde se pinta cada error. Las claves coinciden con los nombres de
// campo que usa _login.php en "errores" (identificador, password, rol).
const divError = {
    identificador: document.getElementById('errorUsuario'),
    password: document.getElementById('errorContrasenia'),
    rol: document.getElementById('errorRol'),
    general: document.getElementById('errorLogin'),
};

/**
 * Borra todos los mensajes de error de la página.
 */
function limpiarErrores() {
    Object.values(divError).forEach(div => div.textContent = '');
}

/**
 * Pinta cada error en el div de su campo.
 * Recibe un objeto { campo: 'mensaje' }, igual que "errores" del servidor.
 */
function mostrarErrores(errores) {
    for (const [campo, mensaje] of Object.entries(errores)) {
        if (divError[campo]) {
            divError[campo].textContent = mensaje;
        }
    }
}

/**
 * Lleva al usuario a la página que corresponde a su rol.
 */
function irAPaginaRol(rol) {
    location.href = PAGINA_ROL[rol];
}

/**
 * Validación en el cliente con las mismas reglas que _login.php.
 * Evita peticiones inútiles, pero el servidor vuelve a validar siempre.
 * Devuelve un objeto con los errores encontrados (vacío si todo es correcto).
 */
function validarFormulario() {
    const errores = {};

    // El usuario es el identificador numérico: un entero positivo (1, 2, 30...).
    if (!/^[1-9]\d*$/.test(campoUsuario.value.trim())) {
        errores.identificador = 'El usuario debe ser su número de identificador';
    }

    // La contraseña no se recorta: los espacios pueden formar parte de ella.
    if (campoContrasenia.value === '') {
        errores.password = 'La contraseña es obligatoria';
    }

    if (!Object.hasOwn(PAGINA_ROL, campoRol.value)) {
        errores.rol = 'Seleccione si es médico o paciente';
    }

    return errores;
}

/**
 * Pregunta al servidor (GET) si ya hay una sesión iniciada.
 * Si la hay, no hace falta volver a identificarse: se redirige directamente.
 */
async function comprobarSesionActiva() {
    try {
        const respuesta = await fetch(URL_LOGIN);
        const json = await respuesta.json();

        if (json.ok && json.datos.autenticado) {
            irAPaginaRol(json.datos.usuario.rol);
        }
    } catch (error) {
        // Si falla, el usuario simplemente se queda en el formulario.
        console.error('No se ha podido comprobar la sesión:', error);
    }
}

// Envío del formulario.
formLogin.addEventListener('submit', async (evento) => {
    // Se cancela el envío clásico (recargaría la página) y se usa fetch.
    evento.preventDefault();
    limpiarErrores();

    const errores = validarFormulario();
    if (Object.keys(errores).length > 0) {
        mostrarErrores(errores);
        return;
    }

    try {
        const respuesta = await fetch(URL_LOGIN, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                identificador: campoUsuario.value.trim(),
                password: campoContrasenia.value,
                rol: campoRol.value,
            }),
        });
        const json = await respuesta.json();

        if (json.ok) {
            irAPaginaRol(json.datos.usuario.rol);
            return;
        }

        // Error de validación (400) o credenciales incorrectas (401).
        mostrarErrores(json.errores);
        divError.general.textContent = json.mensaje;
    } catch (error) {
        // Fallo de red o respuesta que no es JSON (p. ej., un error de PHP).
        console.error(error);
        divError.general.textContent = 'No se ha podido conectar con el servidor. Inténtelo de nuevo.';
    }
});

comprobarSesionActiva();
