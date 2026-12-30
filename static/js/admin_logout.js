function logout() {
    Swal.fire({
        title: '¿Cerrar Sesión?',
        text: '¿Estás seguro de que deseas cerrar sesión?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#ff0000',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Sí, cerrar sesión',
        cancelButtonText: 'Cancelar',
    }).then((result) => {
        if (result.isConfirmed) {
            // Cerrar también la sesión del servidor
            try { navigator.sendBeacon('/backend/php/auth/logout.php'); } catch (e) { }
            // Limpiar datos de sesión
            localStorage.removeItem('userData');
            sessionStorage.clear();
            
            // Reemplazar estado del historial para que no puedan volver atrás
            window.history.replaceState(null, null, window.location.origin + '/index.php');
            
            // Redireccionar usando replace para no dejar rastro en el historial
            window.location.replace(window.location.origin + '/index.php');
        }
    });
}
