
    document.querySelectorAll('[data-dialogo]').forEach(boton => boton.addEventListener('click', () => {
        const dialogo = document.getElementById(boton.dataset.dialogo);
        dialogo.showModal();
    }));
    document.querySelectorAll('tbody tr').forEach(fila => fila.addEventListener('click', evento => {
        if (!evento.target.closest('button')) fila.querySelector('[data-dialogo]')?.click();
    }));
    document.querySelectorAll('tbody tr[tabindex]').forEach(fila => fila.addEventListener('keydown', evento => {
        if (evento.key === 'Enter' || evento.key === ' ') {
            evento.preventDefault();
            fila.querySelector('[data-dialogo]')?.click();
        }
    }));
    document.querySelectorAll('[data-copiar-vista-personal]:not([disabled])').forEach(boton => {
        boton.addEventListener('click', async () => {
            const dialogo = boton.closest('dialog');
            const estado = dialogo.querySelector('[data-estado-vista-personal]');
            const manual = dialogo.querySelector('[data-enlace-manual]');
            const campo = manual.querySelector('input');
            campo.value = new URL(boton.dataset.copiarVistaPersonal, window.location.href).href;
            try {
                await navigator.clipboard.writeText(campo.value);
                manual.hidden = true;
                estado.textContent = 'Enlace de la vista de personal copiado.';
            } catch (error) {
                manual.hidden = false;
                campo.select();
                estado.textContent = 'No se pudo copiar. Selecciona y copia el enlace manualmente.';
            }
        });
    });
