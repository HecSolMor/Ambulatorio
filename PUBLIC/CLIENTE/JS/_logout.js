
// PUBLIC/CLIENTE/JS/_logout.js
// Botón "Cerrar sesión" común a las páginas con sesión (medico, paciente y konsulta).
// Pide a _logout.php (POST) que cierre la sesión y vuelve a la página de inicio.

document.getElementById('btnCerrarSesion').addEventListener('click', async () => {
    try {
        await fetch('../../API/_logout.php', { method: 'POST' });
    } catch (error) {
        console.error('No se ha podido cerrar la sesión:', error);
    }
    location.href = 'index.html';
});
