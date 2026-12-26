
            (() => {
                const dialogo = document.getElementById('dialogoReasignarTarea');
                const tarea = document.getElementById('reasignarIdTarea');
                const personal = document.getElementById('reasignarIdPersonal');
                document.querySelectorAll('.abrir-reasignar-tarea').forEach(boton => {
                    boton.addEventListener('click', () => {
                        tarea.value = boton.dataset.tarea;
                        personal.value = boton.dataset.personal;
                        if (personal.selectedIndex === -1) personal.value = '';
                        dialogo.showModal();
                        personal.focus();
                    });
                });
                document.getElementById('cancelarReasignarTarea').addEventListener('click', () => dialogo.close());
                dialogo.addEventListener('keydown', evento => {
                    if (evento.key === 'Escape') {
                        evento.preventDefault();
                        dialogo.close();
                    }
                });
            })();
            