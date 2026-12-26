
(() => {
    const dialogoAnular = document.getElementById('dialogo-anular-reserva');
    const marcoAnular = document.querySelector('iframe[name="marco-anular-reserva"]');
    if (dialogoAnular && marcoAnular && typeof dialogoAnular.showModal === 'function') {
        document.querySelectorAll('form[data-anular-reserva]').forEach(formulario => {
            formulario.addEventListener('submit', evento => {
                evento.preventDefault();
                const destino = new URL(formulario.action, window.location.href);
                destino.searchParams.set('modalAnular', '1');
                formulario.action = destino.href;
                formulario.target = marcoAnular.name;
                dialogoAnular.showModal();
                formulario.submit();
            });
        });
        dialogoAnular.addEventListener('cancel', evento => evento.preventDefault());
        dialogoAnular.addEventListener('close', () => { marcoAnular.src = 'about:blank'; });
        window.addEventListener('message', evento => {
            if (evento.origin !== window.location.origin || evento.source !== marcoAnular.contentWindow
                || !evento.data || evento.data.tipo !== 'gestalo-anular-reserva'
                || !['cancelada', 'completada', 'error'].includes(evento.data.resultado)) return;
            dialogoAnular.close();
            if (evento.data.resultado === 'completada') {
                window.location.reload();
            } else if (evento.data.resultado === 'error') {
                const aviso = document.getElementById('error-anular-reserva');
                aviso.textContent = evento.data.mensaje || 'No se pudo anular la reserva. Actualiza el Historial e inténtalo de nuevo.';
                aviso.hidden = false;
            }
        });
    }
})();
